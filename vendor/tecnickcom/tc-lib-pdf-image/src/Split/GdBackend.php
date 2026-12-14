<?php

declare(strict_types=1);

/**
 * GdBackend.php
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
 * Com\Tecnick\Pdf\Image\Split\GdBackend
 *
 * Alpha split with the gd extension.
 *
 * @category  Library
 * @package   PdfImage
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2011-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf-image
 */
final class GdBackend implements BackendInterface
{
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
        $img = \imagecreatefromstring($png);
        if ($img === false) {
            throw new ImageException('Unable to create alpha channel image from string');
        }

        if (!\imageistruecolor($img)) {
            \imagepalettetotruecolor($img);
        }

        // the colour key of a palette source is not carried over to the plain half
        \imagecolortransparent($img, -1);
        \imagealphablending($img, false);

        $chars = [];
        for ($gdalpha = 0; $gdalpha < 128; ++$gdalpha) {
            $chars[$gdalpha] = \chr(AlphaMap::getGdAlphaSample($gdalpha));
        }

        $width = \imagesx($img);
        $height = \imagesy($img);
        $mask = '';
        for ($ypx = 0; $ypx < $height; ++$ypx) {
            $row = '';
            for ($xpx = 0; $xpx < $width; ++$xpx) {
                $color = (int) \imagecolorat($img, $xpx, $ypx);
                $gdalpha = ($color >> 24) & 0x7F;
                $row .= $chars[$gdalpha] ?? '';
                if ($gdalpha === 127 && ($color & 0xFF_FFFF) !== 0) {
                    \imagesetpixel($img, $xpx, $ypx, 0x7F00_0000);
                }
            }

            $mask .= $row;
        }

        \imagesavealpha($img, false);
        \ob_start();
        \imagepng($img, null, $level, PNG_ALL_FILTERS);
        $plain = \ob_get_clean();
        if ($plain === false || $plain === '') {
            throw new ImageException('Unable to encode the plain image');
        }

        return [
            'plain' => $plain,
            'mask' => $mask,
        ];
    }
}
