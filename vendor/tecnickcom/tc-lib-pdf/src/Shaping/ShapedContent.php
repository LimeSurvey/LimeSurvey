<?php

declare(strict_types=1);

/**
 * ShapedContent.php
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
 * Com\Tecnick\Pdf\Shaping\ShapedContent
 *
 * Builds the text showing operators of a shaped run for a font whose character codes
 * are 2-byte glyph codes.
 *
 * The glyphs are written in the reading order of the run. Horizontal positions are set
 * with the numbers of TJ arrays, vertical offsets with the text rise (Ts). The operators start with "0 Tc", and end with "0 Ts" when they change
 * the text rise.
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
final class ShapedContent
{
    /**
     * Smallest TJ adjustment written, in thousandths of an em.
     */
    private const MIN_ADJUST = 0.001;

    /**
     * Returns the text showing operators of a run.
     *
     * @param ShapedRun        $run        Shaped run.
     * @param list<int|null>   $codes      Character code of each glyph, in the 0..65535 range,
     *                                     or null for a glyph that is not shown (its advance is kept).
     * @param list<float>      $widths     Width of each glyph in the font, in thousandths of an em.
     * @param float            $unitsPerEm Run units in one em, greater than 0.
     * @param float            $fontSize   Font size in points.
     * @param float            $rise       Text rise of the run baseline, in points.
     *
     * @throws PdfException if the codes or widths do not match the glyphs or a value is not valid.
     */
    public static function getOperators(
        ShapedRun $run,
        array $codes,
        array $widths,
        float $unitsPerEm,
        float $fontSize,
        float $rise = 0,
    ): string {
        $glyphs = $run->getGlyphs();
        $num = \count($glyphs);
        if (\count($codes) !== $num || \count($widths) !== $num) {
            throw new PdfException('The codes and widths of a shaped run must match its glyphs');
        }

        if (!\is_finite($unitsPerEm) || $unitsPerEm <= 0 || !\is_finite($fontSize) || !\is_finite($rise)) {
            throw new PdfException('The units per em, font size and rise of a shaped run must be finite numbers');
        }

        $scale = 1000 / $unitsPerEm;
        $posx = [];
        $posy = [];
        $penx = 0.0;
        $peny = 0.0;
        foreach ($glyphs as $glyph) {
            $posx[] = ($penx + $glyph->xOffset) * $scale;
            $posy[] = ($peny + $glyph->yOffset) * $scale;
            $penx += $glyph->xAdvance;
            $peny += $glyph->yAdvance;
        }

        $out = '0 Tc';
        $items = [];
        $cursor = 0.0;
        $curRise = 0.0;
        foreach ($run->getReadingOrder() as $idx) {
            $code = $codes[$idx] ?? null;
            if ($code === null) {
                continue;
            }

            if ($code < 0 || $code > 0xFFFF) {
                throw new PdfException('The character code of the glyph ' . $idx . ' is outside the 0..65535 range');
            }

            $glyphRise = \round($rise + ((($posy[$idx] ?? 0.0) * $fontSize) / 1000), 3);
            if ($glyphRise !== $curRise) {
                $out .= self::getArray($items) . ' ' . self::formatNumber($glyphRise) . ' Ts';
                $items = [];
                $curRise = $glyphRise;
            }

            $adjust = \round($cursor - ($posx[$idx] ?? 0.0), 3);
            if (\abs($adjust) >= self::MIN_ADJUST) {
                $items[] = self::formatNumber($adjust);
                $cursor -= $adjust;
            }

            $items[] = \sprintf('<%04X>', $code);
            $cursor += $widths[$idx] ?? 0.0;
        }

        $out .= self::getArray($items);
        if ($curRise !== 0.0) {
            $out .= ' 0 Ts';
        }

        return $out;
    }

    /**
     * Returns a TJ operator with the given items, preceded by a space, or '' for no item.
     *
     * @param list<string> $items Hex strings and numbers.
     */
    private static function getArray(array $items): string
    {
        if ($items === []) {
            return '';
        }

        return ' [' . \implode(' ', $items) . '] TJ';
    }

    /**
     * Returns a number with up to 3 decimals and no trailing zeros.
     */
    private static function formatNumber(float $value): string
    {
        $str = \rtrim(\rtrim(\sprintf('%.3F', $value), '0'), '.');

        return $str === '-0' ? '0' : $str;
    }
}
