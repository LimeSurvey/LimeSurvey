<?php

declare(strict_types=1);

/**
 * ImagickBackend.php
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
 * Com\Tecnick\Pdf\Image\Split\ImagickBackend
 *
 * Alpha split with the imagick extension. 16-bit images are not supported.
 *
 * @category  Library
 * @package   PdfImage
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2011-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf-image
 */
final class ImagickBackend implements BackendInterface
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
        if (\strlen($png) < 29 || \ord($png[24]) === 16) {
            throw new ImageException('Unsupported image for the imagick alpha split');
        }

        try {
            $img = new \Imagick();
            $img->readImageBlob($png);
            $width = $img->getImageWidth();
            $height = $img->getImageHeight();

            // an image without an alpha channel is opaque
            $samples = \str_repeat("\xFF", \max(0, $width * $height));
            if ($img->getImageAlphaChannel()) {
                $alpha = clone $img;
                $alpha->separateImageChannel(\Imagick::CHANNEL_ALPHA);
                $alpha->setImageDepth(8);
                $alpha->setImageFormat('GRAY');
                $samples = $alpha->getImageBlob();
                $alpha->clear();
            }

            // an 8-bit alpha below 2 is the fully transparent GD alpha: the colour becomes black
            $range = \Imagick::getQuantumRange();
            $quantum = \is_int($range['quantumRangeLong'] ?? null) ? (float) $range['quantumRangeLong'] : 65_535.0;
            $img->evaluateImage(\Imagick::EVALUATE_THRESHOLDBLACK, (1.5 * $quantum) / 255, \Imagick::CHANNEL_ALPHA);
            $img->setImageBackgroundColor('black');
            $img->setImageAlphaChannel(\Imagick::ALPHACHANNEL_BACKGROUND);
            $img->setImageAlphaChannel(\Imagick::ALPHACHANNEL_DEACTIVATE);
            $img->stripImage();
            $img->setImageFormat('PNG24');
            $img->setOption('png:compression-level', (string) $level);
            $img->setOption('png:compression-filter', '5');
            $plain = $img->getImageBlob();
            $img->clear();
        } catch (\ImagickException|\ImagickPixelException $exc) {
            throw new ImageException('Unable to split the alpha channel: ' . $exc->getMessage());
        }

        if (\strlen($samples) !== ($width * $height)) {
            throw new ImageException('Unable to split the alpha channel: invalid sample count');
        }

        return [
            'plain' => $plain,
            'mask' => \strtr($samples, AlphaMap::getIdentity(), AlphaMap::getTable()),
        ];
    }
}
