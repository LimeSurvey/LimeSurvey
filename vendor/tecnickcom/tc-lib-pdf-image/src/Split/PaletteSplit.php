<?php

declare(strict_types=1);

/**
 * PaletteSplit.php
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

/**
 * Com\Tecnick\Pdf\Image\Split\PaletteSplit
 *
 * Alpha split of an 8-bit palette image whose rows are not filtered: the indices
 * are kept as the plain image and mapped to the mask samples.
 *
 * @category  Library
 * @package   PdfImage
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2011-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf-image
 */
final class PaletteSplit
{
    /**
     * Split an 8-bit palette image with partial transparency.
     *
     * The palette entries with an alpha below 2 become black, as in the plain half of the
     * other backends. Returns null when the data is invalid or a row has a filter other than None.
     *
     * @param string          $data   Flate-compressed PNG image data (IDAT payload).
     * @param int             $width  Width in pixels.
     * @param int             $height Height in pixels.
     * @param string          $pal    Palette (PLTE payload).
     * @param array<int, int> $trns   Alpha of each palette entry.
     *
     * @return ?array{pal: string, mask: string} Palette of the plain image and mask samples.
     */
    public static function split(string $data, int $width, int $height, string $pal, array $trns): ?array
    {
        if ($width < 1 || $height < 1) {
            return null;
        }

        $rowlen = $width + 1;
        $size = $height * $rowlen;
        \set_error_handler(static fn(): bool => true);
        try {
            $rows = \gzuncompress($data, $size);
        } finally {
            \restore_error_handler();
        }

        if ($rows === false || \strlen($rows) !== $size) {
            return null;
        }

        $indices = '';
        for ($pos = 0; $pos < $size; $pos += $rowlen) {
            if ($rows[$pos] !== "\0") {
                return null;
            }

            $indices .= \substr($rows, $pos + 1, $width);
        }

        $table = AlphaMap::getTable();
        $map = '';
        for ($idx = 0; $idx < 256; ++$idx) {
            $alpha = $trns[$idx] ?? 255;
            $map .= $table[$alpha & 0xFF];
            if ($alpha < 2 && isset($pal[($idx * 3) + 2])) {
                $pal = \substr_replace($pal, "\0\0\0", $idx * 3, 3);
            }
        }

        return [
            'pal' => $pal,
            'mask' => \strtr($indices, AlphaMap::getIdentity(), $map),
        ];
    }
}
