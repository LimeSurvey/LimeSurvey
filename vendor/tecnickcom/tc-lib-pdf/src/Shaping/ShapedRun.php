<?php

declare(strict_types=1);

/**
 * ShapedRun.php
 *
 * @category  Library
 * @package   Pdf
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2002-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf
 *
 * This file is part of tc-lib-pdf software library.
 */

namespace Com\Tecnick\Pdf\Shaping;

use Com\Tecnick\Pdf\Exception as PdfException;

/**
 * Com\Tecnick\Pdf\Shaping\ShapedRun
 *
 * A run of shaped glyphs drawn with one font, and the text each glyph extracts as.
 *
 * Glyphs are listed in drawing order, left to right on the page, for left-to-right and
 * right-to-left text, and are written to the content stream in reading order. Advances
 * and offsets are in run units: unitsPerEm run units make one em, and 0 means the units
 * per em of the font program.
 *
 * See doc/SHAPED_TEXT.md.
 *
 * @category  Library
 * @package   Pdf
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2002-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf
 */
final readonly class ShapedRun
{
    /**
     * @param non-empty-list<ShapedGlyph> $glyphs     Glyphs in drawing order.
     * @param non-empty-list<string>      $glyphTexts UTF-8 text of each glyph.
     * @param list<int>                   $order      Glyph positions in reading order.
     * @param string                      $text       Logical text of the run.
     * @param float                       $unitsPerEm Run units in one em (0 = font program value).
     */
    private function __construct(
        private array $glyphs,
        private array $glyphTexts,
        private array $order,
        private string $text,
        private float $unitsPerEm,
    ) {}

    /**
     * Returns a run whose glyphs carry their own text.
     *
     * Each glyph extracts as its text ('' for none). The run text, when given, is written
     * as the replacement text of the whole run. The reading order is the drawing order, or
     * its reverse for right-to-left text.
     *
     * @param array<ShapedGlyph> $glyphs     Glyphs in drawing order, each with text set and no cluster.
     * @param string            $text        Logical text of the run, in reading order ('' for none).
     * @param float             $unitsPerEm  Run units in one em (0 = font program value).
     * @param bool              $rightToLeft True when the glyphs are read from right to left.
     *
     * @throws PdfException if the glyph list is empty or a glyph or value is not valid.
     */
    public static function fromGlyphTexts(
        array $glyphs,
        string $text = '',
        float $unitsPerEm = 0,
        bool $rightToLeft = false,
    ): self {
        $glyphs = self::checkGlyphs($glyphs);
        ShapedGlyph::checkText($text);
        $glyphTexts = [];
        foreach ($glyphs as $idx => $glyph) {
            if ($glyph->text === null || $glyph->cluster !== null) {
                throw new PdfException(
                    'The glyph ' . $idx . ' of a run built from glyph texts needs a text and no cluster',
                );
            }

            $glyphTexts[] = $glyph->text;
        }

        $order = \array_keys($glyphs);

        return new self(
            $glyphs,
            $glyphTexts,
            $rightToLeft ? \array_reverse($order) : $order,
            $text,
            self::checkUnitsPerEm($unitsPerEm),
        );
    }

    /**
     * Returns a run whose glyph texts are derived from the cluster of each glyph.
     *
     * The cluster boundaries are the distinct cluster values. A cluster spans the text
     * from its value to the next boundary, or to the end of the text; the text before the
     * smallest boundary joins the first cluster. The whole cluster text goes to the first
     * glyph of the cluster in drawing order; the other glyphs of the cluster extract as ''.
     * The reading order is the order of the cluster values, then the drawing order.
     *
     * @param array<ShapedGlyph> $glyphs       Glyphs in drawing order, each with a cluster and no text.
     * @param string            $text          Logical text of the run, in reading order.
     * @param ClusterUnit       $unit          Unit of the cluster values.
     * @param float             $unitsPerEm    Run units in one em (0 = font program value).
     * @param int               $clusterOffset Position of the run text in the text given to the
     *                                         shaping engine, in the cluster unit. It is subtracted
     *                                         from every cluster value.
     *
     * @throws PdfException if the glyph list or the text is empty, or a glyph or value is not valid.
     */
    public static function fromClusters(
        array $glyphs,
        string $text,
        ClusterUnit $unit,
        float $unitsPerEm = 0,
        int $clusterOffset = 0,
    ): self {
        $glyphs = self::checkGlyphs($glyphs);
        if ($text === '') {
            throw new PdfException('A run built from clusters needs a text');
        }

        ShapedGlyph::checkText($text);
        if ($clusterOffset < 0) {
            throw new PdfException('The cluster offset is negative');
        }

        $bytepos = self::getBytePositions($text, $unit);
        $starts = [];
        foreach ($glyphs as $idx => $glyph) {
            if ($glyph->cluster === null || $glyph->text !== null) {
                throw new PdfException(
                    'The glyph ' . $idx . ' of a run built from clusters needs a cluster and no text',
                );
            }

            $pos = $glyph->cluster - $clusterOffset;
            if (!isset($bytepos[$pos])) {
                throw new PdfException(\sprintf(
                    'The cluster %d of the glyph %d is not the start of a character of the run text',
                    $glyph->cluster,
                    $idx,
                ));
            }

            $starts[] = $bytepos[$pos];
        }

        $sorted = $starts;
        \asort($sorted);

        return new self(
            $glyphs,
            self::getClusterTexts($text, $starts),
            \array_keys($sorted),
            $text,
            self::checkUnitsPerEm($unitsPerEm),
        );
    }

    /**
     * Returns the glyphs in drawing order.
     *
     * @return non-empty-list<ShapedGlyph>
     */
    public function getGlyphs(): array
    {
        return $this->glyphs;
    }

    /**
     * Returns the UTF-8 text each glyph extracts as, in drawing order.
     *
     * @return non-empty-list<string>
     */
    public function getGlyphTexts(): array
    {
        return $this->glyphTexts;
    }

    /**
     * Returns the positions of the glyphs in getGlyphs(), in reading order.
     *
     * The glyphs are written to the content stream in this order.
     *
     * @return list<int>
     */
    public function getReadingOrder(): array
    {
        return $this->order;
    }

    /**
     * Returns the logical text of the run ('' when not given).
     */
    public function getText(): string
    {
        return $this->text;
    }

    /**
     * Returns the run units in one em (0 = font program value).
     */
    public function getUnitsPerEm(): float
    {
        return $this->unitsPerEm;
    }

    /**
     * Returns the sum of the horizontal advances, in run units.
     */
    public function getAdvance(): float
    {
        $advance = 0.0;
        foreach ($this->glyphs as $glyph) {
            $advance += $glyph->xAdvance;
        }

        return $advance;
    }

    /**
     * Returns the glyphs as a list, in their array order.
     *
     * @param array<ShapedGlyph> $glyphs Glyphs in drawing order.
     *
     * @return non-empty-list<ShapedGlyph>
     *
     * @throws PdfException if the array is empty.
     */
    private static function checkGlyphs(array $glyphs): array
    {
        $list = \array_values($glyphs);
        if ($list === []) {
            throw new PdfException('A shaped run needs at least one glyph');
        }

        return $list;
    }

    /**
     * Check the run units in one em.
     *
     * @throws PdfException if the value is negative or not finite.
     */
    private static function checkUnitsPerEm(float $unitsPerEm): float
    {
        if (!\is_finite($unitsPerEm) || $unitsPerEm < 0) {
            throw new PdfException('The units per em of a shaped run must be 0 or a positive finite number');
        }

        return $unitsPerEm;
    }

    /**
     * Returns the UTF-8 byte offset of each character start of the text, keyed by its
     * position in the given unit.
     *
     * @param string      $text Valid UTF-8 text.
     * @param ClusterUnit $unit Unit of the positions.
     *
     * @return array<int, int>
     */
    private static function getBytePositions(string $text, ClusterUnit $unit): array
    {
        $map = [];
        $byte = 0;
        $pos = 0;
        $len = \strlen($text);
        while ($byte < $len) {
            $size = self::getCharSize(\ord($text[$byte]));
            $key = match ($unit) {
                ClusterUnit::Utf8Byte => $byte,
                default => $pos,
            };
            $map[$key] = $byte;
            $pos += $unit === ClusterUnit::Utf16CodeUnit && $size === 4 ? 2 : 1;
            $byte += $size;
        }

        return $map;
    }

    /**
     * Returns the byte length of a UTF-8 character from its first byte.
     */
    private static function getCharSize(int $lead): int
    {
        return match (true) {
            $lead >= 0xF0 => 4,
            $lead >= 0xE0 => 3,
            $lead >= 0xC0 => 2,
            default => 1,
        };
    }

    /**
     * Returns the text of each glyph from the byte offset of its cluster.
     *
     * @param string               $text   Run text.
     * @param non-empty-list<int>  $starts Byte offset of the cluster of each glyph, in drawing order.
     *
     * @return non-empty-list<string>
     */
    private static function getClusterTexts(string $text, array $starts): array
    {
        $first = \min($starts);
        $bounds = \array_unique($starts);
        \rsort($bounds);
        $clusters = [];
        $end = \strlen($text);
        foreach ($bounds as $bound) {
            $start = $bound === $first ? 0 : $bound;
            $clusters[$bound] = \substr($text, $start, $end - $start);
            $end = $bound;
        }

        $texts = [];
        foreach ($starts as $start) {
            $texts[] = $clusters[$start] ?? '';
            unset($clusters[$start]);
        }

        return $texts;
    }
}
