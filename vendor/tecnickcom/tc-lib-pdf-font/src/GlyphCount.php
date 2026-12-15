<?php

declare(strict_types=1);

/**
 * GlyphCount.php
 *
 * @category  Library
 * @package   PdfFont
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2011-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf-font
 *
 * This file is part of tc-lib-pdf-font software library.
 */

namespace Com\Tecnick\Pdf\Font;

use Com\Tecnick\File\File as ObjFile;

/**
 * Com\Tecnick\Pdf\Font\GlyphCount
 *
 * Reads the glyph count of an sfnt font program (TrueType or OpenType) from its maxp table.
 *
 * The program is read, and inflated when it is a zlib stream, only up to the end of the
 * glyph count field.
 *
 * @category  Library
 * @package   PdfFont
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2011-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf-font
 */
final class GlyphCount
{
    /**
     * Returns the glyph count of an sfnt font program, or 0 when it cannot be read.
     *
     * @param string $program    Font program.
     * @param bool   $compressed True when the program is a zlib stream.
     * @param int    $length     Size of the uncompressed program, or 0 when unknown.
     */
    public static function read(string $program, bool $compressed, int $length = 0): int
    {
        return self::count(SfntStream::fromString($program, $compressed, $length));
    }

    /**
     * Returns the glyph count of an sfnt font program file, or 0 when it cannot be read.
     *
     * The file is opened through the file helper, so it must be in one of its allowed paths.
     *
     * @param ObjFile $fileHelper File helper.
     * @param string  $file       Font program file.
     * @param bool    $compressed True when the program is a zlib stream.
     * @param int     $length     Size of the uncompressed program, or 0 when unknown.
     */
    public static function readFile(ObjFile $fileHelper, string $file, bool $compressed, int $length = 0): int
    {
        $stream = SfntStream::fromFile($fileHelper, $file, $compressed, $length);
        if ($stream === null) {
            return 0;
        }

        try {
            return self::count($stream);
        } finally {
            $stream->close();
        }
    }

    /**
     * Returns the value of the maxp numGlyphs field, or 0 when it cannot be read.
     *
     * @param SfntStream $stream Program stream.
     */
    private static function count(SfntStream $stream): int
    {
        $maxp = $stream->getTables()['maxp'] ?? null;
        $data = $maxp === null ? null : $stream->getTableBytes($maxp, 6);

        return $data?->getUShort(4) ?? 0;
    }
}
