<?php

declare(strict_types=1);

/**
 * GlyphMetrics.php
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

use Com\Tecnick\File\Byte;
use Com\Tecnick\File\File as ObjFile;
use Com\Tecnick\Pdf\Font\Exception as FontException;

/**
 * Com\Tecnick\Pdf\Font\GlyphMetrics
 *
 * Horizontal metrics of the glyphs of an sfnt font program (TrueType or OpenType), by glyph
 * index: units per em (head), glyph count (maxp) and advance widths (hhea, hmtx).
 *
 * The program is read, and inflated when it is a zlib stream, only up to the end of the
 * last of these tables. The advances are scaled to 1000 units per em and rounded as the
 * TrueType importer does, so they match the widths of the definition files.
 *
 * @category  Library
 * @package   PdfFont
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2011-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf-font
 */
final class GlyphMetrics
{
    /**
     * Ratio from font units to 1000 units per em.
     */
    private readonly float $urk;

    /**
     * Number of long horizontal metrics in the hmtx table.
     */
    private readonly int $numHMetrics;

    /**
     * @param int  $unitsPerEm Units per em of the program.
     * @param int  $numGlyphs  Glyph count of the program.
     * @param Byte $hmtx       Long horizontal metrics: 4 bytes each, advance then left side bearing.
     */
    private function __construct(
        private readonly int $unitsPerEm,
        private readonly int $numGlyphs,
        private readonly Byte $hmtx,
    ) {
        $this->urk = 1000 / $unitsPerEm;
        $this->numHMetrics = \intdiv($hmtx->getLength(), 4);
    }

    /**
     * Returns the metrics of an sfnt font program, or null when they cannot be read.
     *
     * @param string $program    Font program.
     * @param bool   $compressed True when the program is a zlib stream.
     * @param int    $length     Size of the uncompressed program, or 0 when unknown.
     */
    public static function read(string $program, bool $compressed, int $length = 0): ?self
    {
        return self::fromStream(SfntStream::fromString($program, $compressed, $length));
    }

    /**
     * Returns the metrics of an sfnt font program file, or null when they cannot be read.
     *
     * The file is opened through the file helper, so it must be in one of its allowed paths.
     *
     * @param ObjFile $fileHelper File helper.
     * @param string  $file       Font program file.
     * @param bool    $compressed True when the program is a zlib stream.
     * @param int     $length     Size of the uncompressed program, or 0 when unknown.
     */
    public static function readFile(ObjFile $fileHelper, string $file, bool $compressed, int $length = 0): ?self
    {
        $stream = SfntStream::fromFile($fileHelper, $file, $compressed, $length);
        if ($stream === null) {
            return null;
        }

        try {
            return self::fromStream($stream);
        } finally {
            $stream->close();
        }
    }

    /**
     * Returns the units per em of the program, in the 16..16384 range.
     */
    public function getUnitsPerEm(): int
    {
        return $this->unitsPerEm;
    }

    /**
     * Returns the glyph count of the program.
     */
    public function getNumGlyphs(): int
    {
        return $this->numGlyphs;
    }

    /**
     * Returns the advance width of a glyph, scaled to 1000 units per em and rounded.
     *
     * A glyph past the last long metric takes the advance of the last one.
     *
     * @param int $gid Glyph index, in the 0..numGlyphs-1 range.
     *
     * @throws FontException when the glyph index is out of range.
     */
    public function getAdvance(int $gid): int
    {
        if ($gid < 0 || $gid >= $this->numGlyphs) {
            throw new FontException(
                'The glyph index ' . $gid . ' is outside the 0..' . ($this->numGlyphs - 1) . ' range of the font',
            );
        }

        return (int) \round($this->hmtx->getUFWord(\min($gid, $this->numHMetrics - 1) * 4) * $this->urk);
    }

    /**
     * Returns the metrics read from a program stream, or null when they cannot be read.
     *
     * The program is invalid when unitsPerEm is outside the 16..16384 range, the glyph count
     * is 0, or the hmtx table holds no long metric.
     *
     * @param SfntStream $stream Program stream.
     */
    private static function fromStream(SfntStream $stream): ?self
    {
        $tables = $stream->getTables();
        if (!isset($tables['head'], $tables['hhea'], $tables['maxp'], $tables['hmtx'])) {
            return null;
        }

        $head = $stream->getTableBytes($tables['head'], 20);
        $hhea = $stream->getTableBytes($tables['hhea'], 36);
        $maxp = $stream->getTableBytes($tables['maxp'], 6);
        if ($head === null || $hhea === null || $maxp === null) {
            return null;
        }

        $unitsPerEm = $head->getUShort(18);
        $numGlyphs = $maxp->getUShort(4);
        // bounded by the declared length of the hmtx table, as the importer does
        $numHMetrics = \min($hhea->getUShort(34), \intdiv($tables['hmtx']['length'], 4));
        if ($unitsPerEm < 16 || $unitsPerEm > 16_384 || $numGlyphs < 1 || $numHMetrics < 1) {
            return null;
        }

        $hmtx = $stream->getTableBytes($tables['hmtx'], $numHMetrics * 4);
        return $hmtx === null ? null : new self($unitsPerEm, $numGlyphs, $hmtx);
    }
}
