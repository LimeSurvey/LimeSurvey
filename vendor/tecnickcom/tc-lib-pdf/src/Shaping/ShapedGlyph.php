<?php

declare(strict_types=1);

/**
 * ShapedGlyph.php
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
 * Com\Tecnick\Pdf\Shaping\ShapedGlyph
 *
 * One glyph placed by a shaping engine.
 *
 * The glyph is drawn at the pen position plus its offset, then the pen moves by its advance.
 * Distances are in the units of the run (see ShapedRun), x to the right and y upwards.
 * A glyph carries either the text it extracts as (ShapedRun::fromGlyphTexts()) or the
 * position of its cluster in the run text (ShapedRun::fromClusters()).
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
final readonly class ShapedGlyph
{
    /**
     * @param int         $gid      Glyph index in the font program, in the 0..65535 range.
     * @param float       $xAdvance Horizontal pen advance after the glyph.
     * @param float       $xOffset  Horizontal offset of the glyph from the pen, right positive.
     * @param float       $yOffset  Vertical offset of the glyph from the pen, up positive.
     * @param float       $yAdvance Vertical pen advance after the glyph, up positive.
     * @param string|null $text     UTF-8 text the glyph extracts as, '' for none.
     * @param int|null    $cluster  Position of the first character of the glyph cluster in the
     *                              text given to the shaping engine, 0 or more.
     *
     * @throws PdfException if a value is out of range, not finite, or the text is not valid.
     */
    public function __construct(
        public int $gid,
        public float $xAdvance,
        public float $xOffset = 0.0,
        public float $yOffset = 0.0,
        public float $yAdvance = 0.0,
        public ?string $text = null,
        public ?int $cluster = null,
    ) {
        if ($gid < 0 || $gid > 0xFFFF) {
            throw new PdfException('The glyph index ' . $gid . ' is outside the 0..65535 range');
        }

        if (!\is_finite($xAdvance) || !\is_finite($xOffset) || !\is_finite($yOffset) || !\is_finite($yAdvance)) {
            throw new PdfException('The advances and offsets of the glyph ' . $gid . ' must be finite numbers');
        }

        if ($text !== null) {
            self::checkText($text);
        }

        if ($cluster !== null && $cluster < 0) {
            throw new PdfException('The cluster of the glyph ' . $gid . ' is negative');
        }
    }

    /**
     * Check that a text is valid UTF-8 without the codepoints U+0000, U+FEFF and U+FFFE,
     * which are not valid Unicode values of a glyph (ISO 19005-2 6.2.11.7.2).
     *
     * @param string $text UTF-8 text.
     *
     * @throws PdfException if the text is not valid.
     */
    public static function checkText(string $text): void
    {
        if (!\mb_check_encoding($text, 'UTF-8')) {
            throw new PdfException('The shaped text is not valid UTF-8');
        }

        if (\str_contains($text, "\0") || \str_contains($text, "\u{FEFF}") || \str_contains($text, "\u{FFFE}")) {
            throw new PdfException('The shaped text contains U+0000, U+FEFF or U+FFFE');
        }
    }
}
