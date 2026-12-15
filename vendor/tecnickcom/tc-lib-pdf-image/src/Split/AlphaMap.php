<?php

declare(strict_types=1);

/**
 * AlphaMap.php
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
 * Com\Tecnick\Pdf\Image\Split\AlphaMap
 *
 * Mapping of the alpha samples to the soft mask samples, shared by every backend.
 *
 * @category  Library
 * @package   PdfImage
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2011-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf-image
 */
final class AlphaMap
{
    /**
     * Gamma applied to the mask samples.
     */
    private const GAMMA = 2.2;

    /**
     * Mask sample of each 8-bit alpha sample, as a 256-byte string.
     */
    private static string $table = '';

    /**
     * The 256 byte values in ascending order.
     */
    private static string $identity = '';

    /**
     * Returns the 256-byte table that maps an 8-bit alpha sample to its mask sample.
     *
     * The alpha is reduced to the 7-bit alpha of the GD extension, 127 - (alpha >> 1),
     * and the opacity is gamma-corrected.
     */
    public static function getTable(): string
    {
        if (self::$table === '') {
            $table = '';
            for ($alpha = 0; $alpha < 256; ++$alpha) {
                $table .= \chr(self::getGdAlphaSample(127 - ($alpha >> 1)));
            }

            self::$table = $table;
        }

        return self::$table;
    }

    /**
     * Returns the 256 byte values in ascending order, the source set of strtr() with getTable().
     */
    public static function getIdentity(): string
    {
        if (self::$identity === '') {
            self::$identity = \implode('', \array_map(\chr(...), \range(0, 255)));
        }

        return self::$identity;
    }

    /**
     * Returns the mask sample of a 7-bit GD alpha value (0 = opaque, 127 = transparent).
     *
     * @param int $gdalpha GD alpha value, 0 to 127.
     */
    public static function getGdAlphaSample(int $gdalpha): int
    {
        return (int) ((((float) (127 - $gdalpha) / 127) ** self::GAMMA) * 255);
    }
}
