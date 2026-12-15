<?php

declare(strict_types=1);

/**
 * PhpBackend.php
 *
 * @category  Library
 * @package   PdfImage
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2011-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf-image
 *
 * This file is part of tc-lib-pdf-image software library.
 */

namespace Com\Tecnick\Pdf\Image\Split;

use Com\Tecnick\Pdf\Image\Exception as ImageException;

/**
 * Com\Tecnick\Pdf\Image\Split\PhpBackend
 *
 * Alpha split in plain PHP, for non-interlaced PNG images with an alpha channel
 * (8 or 16 bits) or a palette (1, 2, 4 or 8 bits).
 *
 * @category  Library
 * @package   PdfImage
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2011-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf-image
 *
 * @phpstan-type PngImage array{
 *          'width': int,
 *          'height': int,
 *          'bits': int,
 *          'ctype': int,
 *          'channels': int,
 *          'pal': string,
 *          'trns': string,
 *          'data': string,
 *      }
 */
final class PhpBackend implements BackendInterface
{
    /**
     * PNG file signature.
     */
    private const SIGNATURE = "\x89PNG\r\n\x1a\n";

    /**
     * Number of channels of each supported colour type, by bit depth.
     *
     * @var array<int, array<int, int>>
     */
    private const CHANNELS = [
        3 => [1 => 1, 2 => 1, 4 => 1, 8 => 1],
        4 => [8 => 2, 16 => 2],
        6 => [8 => 4, 16 => 4],
    ];

    /**
     * Split a PNG image with an alpha channel.
     *
     * @param string $png   PNG image data.
     * @param int    $level Flate compression level of the plain half, 0 to 9.
     *
     * @return array{plain: string, mask: string} Plain PNG image data and mask samples.
     *
     * @throws ImageException If the image cannot be split by this backend.
     */
    #[\Override]
    public function split(string $png, int $level): array
    {
        $img = $this->readPng($png);
        $width = $img['width'];
        $rowbytes = \intdiv(($width * $img['channels'] * $img['bits']) + 7, 8);
        $bpp = \max(1, \intdiv($img['channels'] * $img['bits'], 8));
        $palette = $img['ctype'] === 3 ? $this->getPaletteMap($img['pal'], $img['trns']) : [];
        $table = AlphaMap::getTable();

        $mask = '';
        $plain = '';
        $prev = \array_fill(1, \max(1, $rowbytes), 0);
        $prevrgb = \array_fill(0, \max(1, $width * 3), 0);
        for ($ypx = 0; $ypx < $img['height']; ++$ypx) {
            $pos = $ypx * ($rowbytes + 1);
            /** @var array<int, int> $cur */
            $cur = \unpack('C*', \substr($img['data'], $pos + 1, $rowbytes));
            $cur = $this->unfilter(\ord($img['data'][$pos]), $cur, $prev, $bpp, $rowbytes);
            $prev = $cur;

            [$rgb, $row] = match ($img['ctype']) {
                3 => $this->getIndexedRow($cur, $width, $img['bits'], $palette),
                default => $this->getAlphaRow($cur, $width, $img['ctype'], $img['bits'], $table),
            };

            $mask .= $row;
            $plain .= $this->filterRow($rgb, $prevrgb);
            $prevrgb = $rgb;
        }

        return [
            'plain' => $this->getRgbPng($plain, $width, $img['height'], $level),
            'mask' => $mask,
        ];
    }

    /**
     * Parse the chunks of a PNG image and inflate its samples.
     *
     * @param string $png PNG image data.
     *
     * @return PngImage
     *
     * @throws ImageException If the image is invalid or not supported.
     */
    private function readPng(string $png): array
    {
        $len = \strlen($png);
        if (!\str_starts_with($png, self::SIGNATURE)) {
            throw new ImageException('Not a PNG image');
        }

        $img = ['width' => 0, 'height' => 0, 'bits' => 0, 'ctype' => 0, 'channels' => 0, 'pal' => '', 'trns' => ''];
        $idat = '';
        $offset = 8;
        while (($offset + 12) <= $len) {
            /** @var array{1: int} $clen */
            $clen = \unpack('N', $png, $offset);
            $type = \substr($png, $offset + 4, 4);
            $body = \substr($png, $offset + 8, $clen[1]);
            if (\strlen($body) !== $clen[1]) {
                throw new ImageException('Invalid PNG image: truncated chunk');
            }

            $offset += 12 + $clen[1];
            if ($type === 'IHDR') {
                $img = $this->getHeader($body, $img);
            } elseif ($type === 'PLTE') {
                $img['pal'] = $body;
            } elseif ($type === 'tRNS') {
                $img['trns'] = $body;
            } elseif ($type === 'IDAT') {
                $idat .= $body;
            } elseif ($type === 'IEND') {
                break;
            }
        }

        if ($img['channels'] === 0 || $idat === '' || $img['ctype'] === 3 && $img['pal'] === '') {
            throw new ImageException('Invalid PNG image: missing chunks');
        }

        $size = $img['height'] * (\intdiv(($img['width'] * $img['channels'] * $img['bits']) + 7, 8) + 1);
        \set_error_handler(static fn(): bool => true);
        try {
            $data = \gzuncompress($idat, $size);
        } finally {
            \restore_error_handler();
        }

        if ($data === false || \strlen($data) !== $size) {
            throw new ImageException('Invalid PNG image: corrupted image data');
        }

        $img['data'] = $data;

        return $img;
    }

    /**
     * Read the IHDR chunk.
     *
     * @param string $body IHDR chunk payload.
     * @param array{
     *          'width': int,
     *          'height': int,
     *          'bits': int,
     *          'ctype': int,
     *          'channels': int,
     *          'pal': string,
     *          'trns': string,
     *      } $img Image fields.
     *
     * @return array{
     *          'width': int,
     *          'height': int,
     *          'bits': int,
     *          'ctype': int,
     *          'channels': int,
     *          'pal': string,
     *          'trns': string,
     *      }
     *
     * @throws ImageException If the image is not supported.
     */
    private function getHeader(string $body, array $img): array
    {
        if (\strlen($body) !== 13) {
            throw new ImageException('Invalid PNG image: invalid header');
        }

        /** @var array{'width': int, 'height': int, 'bits': int, 'ctype': int, 'mode': int} $hdr */
        $hdr = \unpack('Nwidth/Nheight/Cbits/Cctype/Nmode', $body . "\0");
        $channels = self::CHANNELS[$hdr['ctype']][$hdr['bits']] ?? 0;
        // compression, filter and interlace methods are all zero
        if ($channels === 0 || ($hdr['mode'] >> 8) !== 0 || $hdr['width'] < 1 || $hdr['height'] < 1) {
            throw new ImageException('Unsupported PNG image for the alpha split');
        }

        $img['width'] = $hdr['width'];
        $img['height'] = $hdr['height'];
        $img['bits'] = $hdr['bits'];
        $img['ctype'] = $hdr['ctype'];
        $img['channels'] = $channels;

        return $img;
    }

    /**
     * Get the colour and mask sample of each palette index.
     *
     * @param string $pal  PLTE chunk payload.
     * @param string $trns tRNS chunk payload.
     *
     * @return array<int, array{0: int, 1: int, 2: int, 3: string}> RGB values and mask sample by index.
     */
    private function getPaletteMap(string $pal, string $trns): array
    {
        $table = AlphaMap::getTable();
        $map = [];
        for ($idx = 0; $idx < 256; ++$idx) {
            $alpha = isset($trns[$idx]) ? \ord($trns[$idx]) : 255;
            $pos = $idx * 3;
            if ($alpha < 2 || !isset($pal[$pos + 2])) {
                $map[$idx] = [0, 0, 0, $table[$alpha]];
                continue;
            }

            $map[$idx] = [\ord($pal[$pos]), \ord($pal[$pos + 1]), \ord($pal[$pos + 2]), $table[$alpha]];
        }

        return $map;
    }

    /**
     * Reverse the filter of a row of samples.
     *
     * @param int             $type     Filter type.
     * @param array<int, int> $cur      Filtered row bytes, 1-based.
     * @param array<int, int> $prev     Previous unfiltered row bytes, 1-based.
     * @param int             $bpp      Bytes per complete pixel, at least 1.
     * @param int             $rowbytes Number of bytes in the row.
     *
     * @return array<int, int> Unfiltered row bytes, 1-based.
     *
     * @throws ImageException If the filter type is unknown.
     */
    private function unfilter(int $type, array $cur, array $prev, int $bpp, int $rowbytes): array
    {
        return match ($type) {
            0 => $cur,
            1 => $this->unfilterSub($cur, $bpp, $rowbytes),
            2 => $this->unfilterUp($cur, $prev, $rowbytes),
            3 => $this->unfilterAverage($cur, $prev, $bpp, $rowbytes),
            4 => $this->unfilterPaeth($cur, $prev, $bpp, $rowbytes),
            default => throw new ImageException('Invalid PNG image: unknown filter type'),
        };
    }

    /**
     * Reverse the Sub filter of a row.
     *
     * @param array<int, int> $cur      Filtered row bytes, 1-based.
     * @param int             $bpp      Bytes per complete pixel, at least 1.
     * @param int             $rowbytes Number of bytes in the row.
     *
     * @return array<int, int> Unfiltered row bytes, 1-based.
     */
    private function unfilterSub(array $cur, int $bpp, int $rowbytes): array
    {
        for ($idx = $bpp + 1; $idx <= $rowbytes; ++$idx) {
            $cur[$idx] = (($cur[$idx] ?? 0) + ($cur[$idx - $bpp] ?? 0)) & 0xFF;
        }

        return $cur;
    }

    /**
     * Reverse the Up filter of a row.
     *
     * @param array<int, int> $cur      Filtered row bytes, 1-based.
     * @param array<int, int> $prev     Previous unfiltered row bytes, 1-based.
     * @param int             $rowbytes Number of bytes in the row.
     *
     * @return array<int, int> Unfiltered row bytes, 1-based.
     */
    private function unfilterUp(array $cur, array $prev, int $rowbytes): array
    {
        for ($idx = 1; $idx <= $rowbytes; ++$idx) {
            $cur[$idx] = (($cur[$idx] ?? 0) + ($prev[$idx] ?? 0)) & 0xFF;
        }

        return $cur;
    }

    /**
     * Reverse the Average filter of a row.
     *
     * @param array<int, int> $cur      Filtered row bytes, 1-based.
     * @param array<int, int> $prev     Previous unfiltered row bytes, 1-based.
     * @param int             $bpp      Bytes per complete pixel, at least 1.
     * @param int             $rowbytes Number of bytes in the row.
     *
     * @return array<int, int> Unfiltered row bytes, 1-based.
     */
    private function unfilterAverage(array $cur, array $prev, int $bpp, int $rowbytes): array
    {
        for ($idx = 1; $idx <= $rowbytes; ++$idx) {
            $left = $idx > $bpp ? $cur[$idx - $bpp] ?? 0 : 0;
            $cur[$idx] = (($cur[$idx] ?? 0) + (($left + ($prev[$idx] ?? 0)) >> 1)) & 0xFF;
        }

        return $cur;
    }

    /**
     * Reverse the Paeth filter of a row.
     *
     * @param array<int, int> $cur      Filtered row bytes, 1-based.
     * @param array<int, int> $prev     Previous unfiltered row bytes, 1-based.
     * @param int             $bpp      Bytes per complete pixel, at least 1.
     * @param int             $rowbytes Number of bytes in the row.
     *
     * @return array<int, int> Unfiltered row bytes, 1-based.
     */
    private function unfilterPaeth(array $cur, array $prev, int $bpp, int $rowbytes): array
    {
        for ($idx = 1; $idx <= $rowbytes; ++$idx) {
            $left = $idx > $bpp ? $cur[$idx - $bpp] ?? 0 : 0;
            $upleft = $idx > $bpp ? $prev[$idx - $bpp] ?? 0 : 0;
            $pred = $this->getPaethPredictor($left, $prev[$idx] ?? 0, $upleft);
            $cur[$idx] = (($cur[$idx] ?? 0) + $pred) & 0xFF;
        }

        return $cur;
    }

    /**
     * Returns the Paeth predictor of a sample.
     *
     * @param int $left    Sample on the left.
     * @param int $up      Sample above.
     * @param int $upleft  Sample above on the left.
     */
    private function getPaethPredictor(int $left, int $up, int $upleft): int
    {
        $dleft = \abs($up - $upleft);
        $dup = \abs($left - $upleft);
        $dupleft = \abs($left + $up - (2 * $upleft));
        if ($dleft <= $dup && $dleft <= $dupleft) {
            return $left;
        }

        return $dup <= $dupleft ? $up : $upleft;
    }

    /**
     * Get the RGB values and the mask samples of a row with an alpha channel.
     *
     * @param array<int, int> $cur   Unfiltered row bytes, 1-based.
     * @param int             $width Number of pixels.
     * @param int             $ctype PNG colour type (4 or 6).
     * @param int             $bits  Bits per sample (8 or 16).
     * @param string          $table Mask sample of each 8-bit alpha.
     *
     * @return array{0: list<int>, 1: string} RGB values and mask samples.
     */
    private function getAlphaRow(array $cur, int $width, int $ctype, int $bits, string $table): array
    {
        $step = $bits >> 3;
        $alphapos = $ctype === 6 ? 3 * $step : $step;
        $pixbytes = $alphapos + $step;
        $green = $ctype === 6 ? $step : 0;
        $blue = $ctype === 6 ? 2 * $step : 0;
        $rgb = [];
        $mask = '';
        for ($pos = 1, $end = $width * $pixbytes; $pos <= $end; $pos += $pixbytes) {
            $alpha = $cur[$pos + $alphapos] ?? 0;
            $mask .= $table[$alpha] ?? '';
            if ($alpha < 2) {
                \array_push($rgb, 0, 0, 0);
                continue;
            }

            \array_push($rgb, $cur[$pos] ?? 0, $cur[$pos + $green] ?? 0, $cur[$pos + $blue] ?? 0);
        }

        return [$rgb, $mask];
    }

    /**
     * Get the RGB values and the mask samples of a palette row.
     *
     * @param array<int, int>                                         $cur     Unfiltered row bytes, 1-based.
     * @param int                                                     $width   Number of pixels.
     * @param int                                                     $bits    Bits per index (1, 2, 4 or 8).
     * @param array<int, array{0: int, 1: int, 2: int, 3: string}> $palette RGB values and mask sample by index.
     *
     * @return array{0: list<int>, 1: string} RGB values and mask samples.
     */
    private function getIndexedRow(array $cur, int $width, int $bits, array $palette): array
    {
        $rgb = [];
        $mask = '';
        $perbyte = \intdiv(8, $bits);
        $idxmask = (1 << $bits) - 1;
        for ($xpx = 0; $xpx < $width; ++$xpx) {
            $byte = $cur[\intdiv($xpx, $perbyte) + 1] ?? 0;
            $shift = 8 - ((($xpx % $perbyte) + 1) * $bits);
            $entry = $palette[($byte >> $shift) & $idxmask] ?? [0, 0, 0, "\xFF"];
            \array_push($rgb, $entry[0], $entry[1], $entry[2]);
            $mask .= $entry[3];
        }

        return [$rgb, $mask];
    }

    /**
     * Filter a row of RGB values with the filter type of lowest sum of absolute differences.
     *
     * @param list<int> $cur  RGB values of the row.
     * @param list<int> $prev RGB values of the previous row (zeros for the first row).
     *
     * @return string Filter type byte followed by the filtered row.
     */
    private function filterRow(array $cur, array $prev): string
    {
        $none = [];
        $sub = [];
        $up = [];
        $avg = [];
        $paeth = [];
        $sums = [0, 0, 0, 0, 0];
        foreach ($cur as $idx => $val) {
            $above = $prev[$idx] ?? 0;
            $left = $idx > 2 ? $cur[$idx - 3] ?? 0 : 0;
            $upleft = $idx > 2 ? $prev[$idx - 3] ?? 0 : 0;

            $none[] = $val;
            $sums[0] += $val < 128 ? $val : 256 - $val;
            $fval = ($val - $left) & 0xFF;
            $sub[] = $fval;
            $sums[1] += $fval < 128 ? $fval : 256 - $fval;
            $fval = ($val - $above) & 0xFF;
            $up[] = $fval;
            $sums[2] += $fval < 128 ? $fval : 256 - $fval;
            $fval = ($val - (($left + $above) >> 1)) & 0xFF;
            $avg[] = $fval;
            $sums[3] += $fval < 128 ? $fval : 256 - $fval;
            $fval = ($val - $this->getPaethPredictor($left, $above, $upleft)) & 0xFF;
            $paeth[] = $fval;
            $sums[4] += $fval < 128 ? $fval : 256 - $fval;
        }

        $best = (int) \array_search(\min($sums), $sums, true);
        $rows = [$none, $sub, $up, $avg, $paeth];

        return \pack('C*', $best, ...$rows[$best] ?? $none);
    }

    /**
     * Build an 8-bit RGB PNG image from filtered rows.
     *
     * @param string $rows   Filtered rows.
     * @param int    $width  Width in pixels.
     * @param int    $height Height in pixels.
     * @param int    $level  Flate compression level, 0 to 9.
     *
     * @throws ImageException If the rows cannot be compressed.
     */
    private function getRgbPng(string $rows, int $width, int $height, int $level): string
    {
        $data = \gzcompress($rows, $level);
        if ($data === false) {
            throw new ImageException('Unable to compress the plain image');
        }

        return (
            self::SIGNATURE
            . $this->getChunk('IHDR', \pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0))
            . $this->getChunk('IDAT', $data)
            . $this->getChunk('IEND', '')
        );
    }

    /**
     * Build a PNG chunk.
     *
     * @param string $type Chunk type.
     * @param string $body Chunk payload.
     */
    private function getChunk(string $type, string $body): string
    {
        return \pack('N', \strlen($body)) . $type . $body . \pack('N', \crc32($type . $body));
    }
}
