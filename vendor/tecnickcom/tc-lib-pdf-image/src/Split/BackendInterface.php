<?php

declare(strict_types=1);

/**
 * BackendInterface.php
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
 * Com\Tecnick\Pdf\Image\Split\BackendInterface
 *
 * Splits a PNG image with an alpha channel into its colour samples and its soft mask.
 *
 * @category  Library
 * @package   PdfImage
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2011-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf-image
 */
interface BackendInterface
{
    /**
     * Split a PNG image with an alpha channel, or a palette with partial transparency.
     *
     * The plain half is an 8-bit RGB PNG image holding the colour of each pixel, black
     * where the 8-bit alpha is below 2. The mask holds one sample per pixel, mapped by
     * AlphaMap::getTable(). A 16-bit sample is reduced to its high byte.
     *
     * @param string $png   PNG image data.
     * @param int    $level Flate compression level of the plain half, 1 to 9.
     *
     * @return array{plain: string, mask: string} Plain PNG image data and mask samples.
     *
     * @throws \Com\Tecnick\Pdf\Image\Exception If the image cannot be split by this backend.
     */
    public function split(string $png, int $level): array;
}
