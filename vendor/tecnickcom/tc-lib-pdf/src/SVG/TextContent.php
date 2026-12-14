<?php

declare(strict_types=1);

/**
 * TextContent.php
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

namespace Com\Tecnick\Pdf\SVG;

/**
 * Com\Tecnick\Pdf\SVG\TextContent
 *
 * SVG text, tspan and text attributes.
 *
 * @category  Library
 * @package   Pdf
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2002-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf
 *
 * @phpstan-require-extends \Com\Tecnick\Pdf\SVG
 *
 * @phpstan-import-type TSVGStyle from \Com\Tecnick\Pdf\SVG
 * @phpstan-import-type TSVGAttributes from \Com\Tecnick\Pdf\SVG
 * @phpstan-import-type TSVGObj from \Com\Tecnick\Pdf\SVG
 * @phpstan-import-type TSVGTextMode from \Com\Tecnick\Pdf\SVG
 */
trait TextContent
{
    /**
     * Returns the letter-spacing value.
     *
     * @param string $spacing letter-spacing value.
     * @param float $parent font spacing (tracking) value of the parent element.
     *
     * @return float Quantity to increases or decreases the space between characters in a text.
     *
     * @throws \Com\Tecnick\Pdf\Exception
     */
    protected function getTALetterSpacing(string $spacing, float $parent = 0.0): float
    {
        $spacing = \trim($spacing);
        return match ($spacing) {
            'normal' => 0.0,
            'inherit' => $parent,
            default => $this->svgUnitToPoints($spacing, -1, \array_merge(self::REFUNITVAL, ['parent' => $parent])),
        };
    }

    /**
     * Returns the percentage of font stretching.
     *
     * @param string $stretch stretch mode
     * @param float $parent stretch value of the parent element
     *
     * @return float font stretching percentage
     *
     * @throws \Com\Tecnick\Pdf\Exception
     */
    protected function getTAFontStretching(string $stretch, float $parent = 100): float
    {
        $stretch = \trim($stretch);
        return match ($stretch) {
            'ultra-condensed' => 40,
            'extra-condensed' => 55,
            'condensed' => 70,
            'semi-condensed' => 85,
            'normal' => 100,
            'semi-expanded' => 115,
            'expanded' => 130,
            'extra-expanded' => 145,
            'ultra-expanded' => 160,
            'wider' => $parent + 10,
            'narrower' => $parent - 10,
            'inherit' => $parent,
            default => $this->getUnitValuePoints($stretch, \array_merge(self::REFUNITVAL, ['parent' => $parent]), '%'),
        };
    }

    /**
     * Returns the font weight letter.
     *
     * @param string $weight Font weight Description.
     *
     * @return string Font weight Letter('B'|'').
     */
    protected function getTAFontWeight(string $weight): string
    {
        $weight = \trim($weight);
        return match ($weight) {
            'bold', 'bolder' => 'B',
            // default to 'normal'
            default => '',
        };
    }

    /**
     * Returns the font style letter.
     *
     * @param string $style Font style Description.
     *
     * @return string Font style Letter ('I'|'').
     */
    protected function getTAFontStyle(string $style): string
    {
        $style = \trim($style);
        return match ($style) {
            'italic', 'oblique' => 'I',
            // default to 'normal'
            default => '',
        };
    }

    /**
     * Returns the font decoration letter
     *
     * @param string $decoration Font decoration Description.
     *
     * @return string Font decoration Letter('U'|'O'|'D'|'').
     */
    protected function getTAFontDecoration(string $decoration): string
    {
        $decoration = \trim($decoration);
        return match ($decoration) {
            'underline' => 'U',
            'overline' => 'O',
            'line-through' => 'D',
            default => '',
        };
    }

    /**
     * Handler for the SVG character data.
     *
     * @param \XMLParser $_parser The XML parser calling the handler.
     * @param string $data Character data.
     * @param int $soid ID of the current SVG object.
     *
     * @return void
     *
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     *
     * @SuppressWarnings("PHPMD.UnusedFormalParameter")
     */
    protected function handlerSVGCharacter(\XMLParser $_parser, string $data, int $soid): void
    {
        if (!isset($this->svgobjs[$soid]['text'])) {
            return;
        }
        if ((int) $this->svgobjs[$soid]['styledepth'] > 0) {
            // Content of a <style> element: collected as a stylesheet, not drawn.
            $this->svgobjs[$soid]['cssbuffer'] .= $data;
            return;
        }
        if ((int) $this->svgobjs[$soid]['charskip'] > 0 || $this->svgobjs[$soid]['clipmode']) {
            // A clipping path is built from shapes only: its text is not drawn.
            return;
        }
        if ((int) $this->svgobjs[$soid]['textdepth'] < 1) {
            // Character data outside a text-content element is not rendered.
            return;
        }

        $this->svgobjs[$soid]['text'] .= $data;
    }

    /**
     * Apply the XML white space processing rules to a chunk of SVG text content.
     *
     * With the default xml:space handling the newlines are removed, the tabs are
     * turned into spaces, the leading and trailing spaces of the text element are
     * stripped and the remaining space runs are collapsed to a single space.
     * With xml:space='preserve' only the newlines and tabs become spaces.
     *
     * @param int $soid ID of the current SVG object.
     * @param string $txt Raw text content.
     * @param bool $atend True when the chunk ends the outermost text element.
     *
     * @return string
     */
    protected function normalizeSVGTextContent(int $soid, string $txt, bool $atend): string
    {
        if ($txt === '' || !isset($this->svgobjs[$soid])) {
            return $txt;
        }

        $svgobj = &$this->getSVGObjRef($soid);

        if ($svgobj['textmode']['spacepreserve'] ?? false) {
            $out = \strtr($txt, ["\r\n" => ' ', "\r" => ' ', "\n" => ' ', "\t" => ' ']);
        } else {
            $out = \strtr($txt, ["\r\n" => '', "\r" => '', "\n" => '', "\t" => ' ']);
            $out = (string) \preg_replace('/ {2,}/', ' ', $out);
            if (!($svgobj['textmode']['textstarted'] ?? false)) {
                $out = \ltrim($out, ' ');
            }
            if ($atend) {
                $out = \rtrim($out, ' ');
            }
        }

        if ($out !== '') {
            $svgobj['textmode']['textstarted'] = true;
        }

        return $out;
    }

    /**
     * Parse the SVG End tag 'tspan'.
     *
     * @param int $soid ID of the current SVG object.
     *
     * @return string
     *
     * @throws \Com\Tecnick\Pdf\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Graph\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function parseSVGTagENDtspan(int $soid): string
    {
        try {
            return $this->parseSVGTagENDtext($soid);
        } catch (\Com\Tecnick\Pdf\Page\Exception) {
            return '';
        }
    }

    /**
     * Render an SVG text run, optionally wrapped in a rotation transform.
     *
     * @param int $soid ID of the current SVG object.
     * @param string $text Text to render.
     * @param float $posx X coordinate.
     * @param float $posy Y coordinate.
     * @param float $width Forced text width.
     * @param float $strokeWidth Text stroke width.
     * @param string $txtanchor Text anchor mode.
     * @param float $rotate Rotation in degrees.
     *
     * @return string
     *
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function getSVGTextRunOutput(
        int $soid,
        string $text,
        float $posx,
        float $posy,
        float $width,
        float $strokeWidth,
        string $txtanchor,
        float $rotate = 0.0,
    ): string {
        $svgobjs = $this->svgobjs;
        if (!isset($svgobjs[$soid])) {
            return '';
        }
        $svgobj = $this->getSVGObjRef($soid);

        $out = '';
        if ($rotate !== 0.0) {
            $rad = \deg2rad(-$rotate);
            $cos = \cos($rad);
            $sin = \sin($rad);
            $out .= $this->graph->getStartTransform();
            $out .= $this->getOutSVGTransformation([$cos, $sin, -$sin, $cos, $posx, $posy], $soid);
            $posx = 0.0;
            $posy = 0.0;
        }

        $out .= $this->getTextLine(
            $text,
            $posx,
            $posy,
            $width,
            $strokeWidth,
            0,
            0,
            0,
            true,
            $strokeWidth > 0,
            false,
            false,
            false,
            false,
            $svgobj['textmode']['rtl'] ? 'R' : '',
            $txtanchor,
            null,
        );

        if ($rotate !== 0.0) {
            $out .= $this->graph->getStopTransform();
        }

        return $out;
    }

    /**
     * Parse the SVG End tag 'text'.
     *
     * @param int $soid ID of the current SVG object.
     *
     * @return string
     *
     * @throws \Com\Tecnick\Pdf\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Graph\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function parseSVGTagENDtext(int $soid): string
    {
        $svgobjs = &$this->svgobjs;
        if (!isset($svgobjs[$soid])) {
            return '';
        }
        $svgobj = &$this->getSVGObjRef($soid);

        // The nesting counter is decreased before this handler runs, so a zero
        // value marks the end of the outermost text element.
        $svgobj['text'] = $this->normalizeSVGTextContent($soid, $svgobj['text'], (int) $svgobj['textdepth'] === 0);

        if ($svgobj['textmode']['invisible']) {
            // Per SVG spec, visibility:hidden text is invisible but still consumes layout space.
            // Advance the cursor by the text width without emitting any drawing operators.
            $txt = $svgobj['text'];
            if ($txt !== '') {
                if ($svgobj['textmode']['vertical'] ?? false) {
                    $svgobj['y'] += $this->getStringWidth($txt);
                } else {
                    $svgobj['x'] += $this->getStringWidth($txt);
                }
            }

            $svgobj['text'] = '';
            if (!$svgobj['defsmode']) {
                \array_pop($svgobj['styles']);
            }

            return '';
        }

        $curx = $svgobj['x'];
        $cury = $svgobj['y'];

        $anchor = $svgobj['textmode']['text-anchor'];
        $txtanchor = match ($anchor) {
            'end' => 'E',
            'middle' => 'M',
            default => 'S',
        };

        // Compute the Y offset for dominant-baseline / alignment-baseline.
        $baselineOffset = $this->getSVGTextBaselineOffset($svgobj['textmode']['baseline'] ?? 'auto');

        // First-angle rotation for the text run.
        $rotate = $svgobj['textmode']['rotate'] ?? 0.0;

        // When a textPath is active, derive per-glyph x/y/angle lists
        // from the sampled path and glyph advances before rendering.
        $this->applyTextPathGlyphLayout($soid);

        // textLength adjustment.
        [$forcedWidth, $scaleX] = $this->getSVGTextLengthFit(
            $svgobj['text'],
            $svgobj['textmode']['textlength'] ?? 0.0,
            $svgobj['textmode']['lengthadjust'] ?? 'spacing',
        );

        // Multi-value x / y lists: emit one call per character when lists are present.
        $xlist = $svgobj['textmode']['xlist'] ?? [];
        $ylist = $svgobj['textmode']['ylist'] ?? [];
        $rotlist = $svgobj['textmode']['rotlist'] ?? [];
        $isVertical = $svgobj['textmode']['vertical'] ?? false;

        $out = '';

        if ($xlist !== [] || $ylist !== [] || $rotlist !== [] || $isVertical) {
            $out .= $this->getSVGTextGlyphsOutput(
                $soid,
                $svgobj['text'],
                $svgobj['textmode'],
                $curx,
                $cury,
                $baselineOffset,
                $txtanchor,
                $rotate,
            );
        } else {
            $out .= $this->getSVGTextRunLineOutput(
                $soid,
                $svgobj['text'],
                $curx,
                $cury + $baselineOffset,
                $forcedWidth,
                $svgobj['textmode']['stroke'],
                $txtanchor,
                $rotate,
                $scaleX,
            );
            // The vertical writing mode is handled by the branch above.
            $curx += $this->getStringWidth($svgobj['text']);
        }

        // Leave the cursor at the end of the rendered run so that the following
        // sibling text chunk starts where this one ends.
        $svgobj['x'] = $curx;
        $svgobj['y'] = $cury;

        $svgobj['text'] = ''; // reset text buffer
        $out .= $this->graph->getStopTransform();

        if (!$svgobj['defsmode']) {
            \array_pop($svgobj['styles']);
        }

        return $out;
    }

    /**
     * Returns the vertical offset of the text baseline for a dominant-baseline or
     * alignment-baseline keyword, from the current font ascent and descent.
     *
     * @param string $baselineKw Baseline keyword.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function getSVGTextBaselineOffset(string $baselineKw): float
    {
        $baselineOffset = 0.0;
        if ($baselineKw !== 'auto' && $baselineKw !== 'alphabetic') {
            $curfont = $this->font->getCurrentFont();
            $ascent = $this->toUnit($curfont['ascent']);
            $descent = $this->toUnit($curfont['descent']);
            $baselineOffset = match ($baselineKw) {
                'hanging' => -$ascent,
                'text-before-edge' => -$ascent,
                'middle', 'central' => -($ascent / 2.0),
                'mathematical' => -($ascent * 0.5),
                'ideographic', 'text-after-edge' => $descent,
                default => 0.0,
            };
        }

        return $baselineOffset;
    }

    /**
     * Returns the forced text width ('spacing') or the horizontal glyph scale
     * ('spacingAndGlyphs') that fits a text run to its textLength.
     *
     * @param string $text Text run.
     * @param float $textLengthTarget Target length, 0 for none.
     * @param string $lengthAdjust Length adjustment.
     *
     * @return array{0: float, 1: float}
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function getSVGTextLengthFit(string $text, float $textLengthTarget, string $lengthAdjust): array
    {
        $forcedWidth = 0.0; // passed to getTextLine for spacing-only adjust
        $scaleX = 1.0; // used for spacingAndGlyphs

        if ($textLengthTarget > 0.0) {
            $actualWidth = $this->getStringWidth($text);
            if ($actualWidth > 0.0) {
                if ($lengthAdjust === 'spacingAndGlyphs') {
                    $scaleX = $textLengthTarget / $actualWidth;
                } else {
                    // 'spacing': pass target width to getTextLine for word/letter spacing.
                    $forcedWidth = $textLengthTarget;
                }
            }
        }

        return [$forcedWidth, $scaleX];
    }

    /**
     * Returns the output of a text run drawn one glyph at a time: at the positions and
     * rotations of the coordinate lists, or stacked along the Y axis for a vertical
     * writing mode. The text cursor is moved after the last glyph.
     *
     * @param int $soid ID of the current SVG object.
     * @param string $text Text run.
     * @param TSVGTextMode $textmode Text mode.
     * @param float $curx Abscissa of the text cursor.
     * @param float $cury Ordinate of the text cursor.
     * @param float $baselineOffset Vertical offset of the baseline.
     * @param string $txtanchor Text anchor: 'S', 'M' or 'E'.
     * @param float $rotate Rotation of the glyphs without a rotate list entry.
     *
     * @throws \Com\Tecnick\Pdf\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Graph\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function getSVGTextGlyphsOutput(
        int $soid,
        string $text,
        array $textmode,
        float &$curx,
        float &$cury,
        float $baselineOffset,
        string $txtanchor,
        float $rotate,
    ): string {
        $xlist = $textmode['xlist'] ?? [];
        $ylist = $textmode['ylist'] ?? [];
        $rotlist = $textmode['rotlist'] ?? [];
        $isVertical = $textmode['vertical'] ?? false;
        $out = '';
        if ($xlist !== [] || $ylist !== [] || $rotlist !== []) {
            // Emit individual character positions for multi-value coordinate lists.
            $chars = \mb_str_split($text, 1, 'UTF-8');
            foreach ($chars as $idx => $ch) {
                $charX = $xlist[$idx] ?? $curx;
                $charY = ($ylist[$idx] ?? $cury) + $baselineOffset;
                $charRotate = $rotlist[$idx] ?? $rotate;
                $originX = $charX;
                $originY = $charY;
                $out .= $this->getSVGTextRunOutput(
                    $soid,
                    $ch,
                    $charX,
                    $charY,
                    0,
                    $textmode['stroke'],
                    $txtanchor,
                    $charRotate,
                );
                if ($isVertical) {
                    $cury = $originY + $this->getStringWidth($ch);
                } else {
                    $curx = $originX + $this->getStringWidth($ch);
                }
            }
        } elseif ($isVertical) {
            // Vertical writing mode: stack glyphs along the Y axis.
            $chars = \mb_str_split($text, 1, 'UTF-8');
            $strokeWidth = (float) $textmode['stroke'];
            foreach ($chars as $ch) {
                $charX = $curx;
                $charY = $cury + $baselineOffset;
                $out .= $this->getSVGTextRunOutput($soid, $ch, $charX, $charY, 0, $strokeWidth, $txtanchor, $rotate);
                $cury += $this->getStringWidth($ch);
            }
        }

        return $out;
    }

    /**
     * Returns the output of a text run drawn as one line, scaled horizontally for a
     * textLength with glyph adjustment.
     *
     * @param int $soid ID of the current SVG object.
     * @param string $text Text run.
     * @param float $curx Abscissa of the run.
     * @param float $renderY Baseline ordinate of the run.
     * @param float $forcedWidth Forced run width, 0 for the natural width.
     * @param float|int $stroke Stroke width.
     * @param string $txtanchor Text anchor: 'S', 'M' or 'E'.
     * @param float $rotate Rotation of the run.
     * @param float $scaleX Horizontal glyph scale.
     *
     * @throws \Com\Tecnick\Pdf\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Graph\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function getSVGTextRunLineOutput(
        int $soid,
        string $text,
        float $curx,
        float $renderY,
        float $forcedWidth,
        float|int $stroke,
        string $txtanchor,
        float $rotate,
        float $scaleX,
    ): string {
        $out = '';
        if ($scaleX !== 1.0) {
            $out .= $this->graph->getStartTransform();
            $out .= $this->getOutSVGTransformation([$scaleX, 0.0, 0.0, 1.0, 0.0, 0.0], $soid);
        }
        if ($rotate !== 0.0) {
            $out .= $this->getSVGTextRunOutput(
                $soid,
                $text,
                $curx,
                $renderY,
                $forcedWidth,
                $stroke,
                $txtanchor,
                $rotate,
            );
        } else {
            $out .= $this->getSVGTextRunOutput($soid, $text, $curx, $renderY, $forcedWidth, $stroke, $txtanchor);
        }
        if ($scaleX !== 1.0) {
            $out .= $this->graph->getStopTransform();
        }

        return $out;
    }

    /**
     * Parse the SVG Start tag 'text'.
     * Basic support only.
     *
     * @param \XMLParser $parser The XML parser.
     * @param int $soid ID of the current SVG object.
     * @param TSVGAttributes $attr SVG attributes.
     * @param TSVGStyle $svgstyle Current SVG style.
     * @param TSVGStyle $prev_svgstyle Previous SVG style.
     * @param bool $is_tspan True if the tag is 'tspan'.
     *
     * @return string
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Exception
     * @throws \Com\Tecnick\Pdf\Graph\Exception
     */
    protected function parseSVGTagSTARTtext(
        \XMLParser $parser,
        int $soid,
        array $attr,
        array $svgstyle,
        array $prev_svgstyle,
        bool $is_tspan = false,
    ): string {
        if (!isset($this->svgobjs[$soid])) {
            return '';
        }

        $svgobjs = &$this->svgobjs;
        $svgobj = &$this->getSVGObjRef($soid);

        $out = '';
        $svgobj['text'] = $this->normalizeSVGTextContent($soid, $svgobj['text'], false);
        if ($svgobj['text'] !== '' && !$this->font->hasCurrentFont()) {
            // Character data outside of any styled text element has no font to
            // be measured or drawn with.
            $svgobj['text'] = '';
        }

        $out .= $this->flushSVGNestedText($svgobj);

        if ($svgobj['textmode']['invisible']) {
            return $out;
        }

        $this->normalizeSVGStyleArray($svgstyle);
        $this->normalizeSVGStyleArray($prev_svgstyle);
        /** @var TSVGStyle $svgstyle */
        /** @var TSVGStyle $prev_svgstyle */

        \array_push($svgobj['styles'], $svgstyle);
        [$posx, $posy] = $this->getSVGTextStartPosition($svgobj, $attr, $soid, $is_tspan);
        $svgstyle['text-color'] = $svgstyle['fill'];
        $svgobj['text'] = '';
        $this->setSVGTextMode($svgobj, $attr, $svgstyle, $soid, $is_tspan);
        $this->setSVGTextModeLists($svgobj, $attr, $soid);
        $out .= $this->graph->getStartTransform();
        $out .= $this->getOutSVGTransformation($svgstyle['transfmatrix'], $soid);
        $out .= $this->parseSVGStyle($parser, $soid, $svgstyle, $prev_svgstyle, $posx, $posy, 1, 1);
        $svgobj['x'] = $posx;
        $svgobj['y'] = $posy;
        return $out;
    }

    /**
     * Draw the text accumulated between an outer <text> start and a nested <text> or
     * <tspan> start, and move the text cursor after it. The outer transform and the
     * styles stack are left to the matching </text> end handler.
     *
     * @param TSVGObj $svgobj SVG object.
     *
     * @throws \Com\Tecnick\Pdf\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function flushSVGNestedText(array &$svgobj): string
    {
        if ($svgobj['text'] === '') {
            return '';
        }

        $out = '';
        // Flush the text accumulated between an outer <text> start and this
        // nested <text>/<tspan> start: emit the text-line operator and clear
        // the buffer. The outer transform and the styles stack are left to
        // the matching </text> end handler.
        $anchor = $svgobj['textmode']['text-anchor'];
        $txtanchor = match ($anchor) {
            'end' => 'E',
            'middle' => 'M',
            default => 'S',
        };
        if (!$svgobj['textmode']['invisible']) {
            $out .= $this->getTextLine(
                $svgobj['text'],
                $svgobj['x'],
                $svgobj['y'],
                0,
                $svgobj['textmode']['stroke'],
                0,
                0,
                0,
                true,
                $svgobj['textmode']['stroke'] > 0,
                false,
                false,
                false,
                false,
                $svgobj['textmode']['rtl'] ? 'R' : '',
                $txtanchor,
                null,
            );
        }

        // Advance the cursor by the text width: invisible text also
        // consumes layout space.
        if ($svgobj['textmode']['vertical'] ?? false) {
            $svgobj['y'] += $this->getStringWidth($svgobj['text']);
        } else {
            $svgobj['x'] += $this->getStringWidth($svgobj['text']);
        }

        $svgobj['text'] = '';

        return $out;
    }

    /**
     * Returns the start position of a text element: its x and y, or the text cursor
     * for a tspan without them, shifted by dx and dy.
     *
     * @param TSVGObj $svgobj SVG object.
     * @param TSVGAttributes $attr Element attributes.
     * @param int $soid ID of the current SVG object.
     * @param bool $is_tspan True for a tspan.
     *
     * @return array{0: float, 1: float}
     *
     * @throws \Com\Tecnick\Pdf\Exception
     */
    protected function getSVGTextStartPosition(array $svgobj, array $attr, int $soid, bool $is_tspan): array
    {
        $posx = 0.0;
        $posy = 0.0;
        if (isset($attr['x'])) {
            $posx = $this->svgUnitToUnit($attr['x'], $soid);
        } elseif ($is_tspan) {
            $posx = $svgobj['x'];
        }
        if (isset($attr['dx'])) {
            $posx += $this->svgUnitToUnit($attr['dx'], $soid);
        }
        if (isset($attr['y'])) {
            $posy = $this->svgUnitToUnit($attr['y'], $soid);
        } elseif ($is_tspan) {
            $posy = $svgobj['y'];
        }
        if (isset($attr['dy'])) {
            $posy += $this->svgUnitToUnit($attr['dy'], $soid);
        }

        return [$posx, $posy];
    }

    /**
     * Set the text mode of a text element: white space, anchor, direction, writing
     * mode, glyph orientation, stroke, baseline and text length.
     *
     * @param TSVGObj $svgobj SVG object.
     * @param TSVGAttributes $attr Element attributes.
     * @param TSVGStyle $svgstyle Element style.
     * @param int $soid ID of the current SVG object.
     * @param bool $is_tspan True for a tspan.
     *
     * @throws \Com\Tecnick\Pdf\Exception
     */
    protected function setSVGTextMode(array &$svgobj, array $attr, array $svgstyle, int $soid, bool $is_tspan): void
    {
        if (isset($attr['xml:space'])) {
            $svgobj['textmode']['spacepreserve'] = \trim($attr['xml:space']) === 'preserve';
        } elseif (!$is_tspan) {
            // A tspan inherits the xml:space value of the enclosing text element.
            $svgobj['textmode']['spacepreserve'] = false;
        }
        if (!$is_tspan) {
            $svgobj['textmode']['textstarted'] = false;
        }
        $svgobj['textmode']['text-anchor'] = $svgstyle['text-anchor'];
        $direction = $svgstyle['direction'];
        $svgobj['textmode']['rtl'] = $direction === 'rtl';
        $wmode = $svgstyle['writing-mode'];
        $svgobj['textmode']['vertical'] = \str_starts_with($wmode, 'tb') || \str_starts_with($wmode, 'vertical');
        $svgobj['textmode']['rotate'] = $this->getSVGGlyphOrientationRotation(
            $svgstyle,
            $svgobj['textmode']['vertical'],
        );
        // A length that carries a unit is a string, so the width is resolved
        // before it is compared.
        $strokewidth = $svgstyle['stroke'] === 'none'
            ? 0.0
            : $this->svgStrokeUnitToUnit($svgstyle['stroke-width'], $soid);
        $svgobj['textmode']['stroke'] = \max(0.0, $strokewidth);

        // Dominant-baseline / alignment-baseline Y offset.
        $svgobj['textmode']['baseline'] = $svgstyle['dominant-baseline'];

        // textLength and lengthAdjust.
        $svgobj['textmode']['textlength'] = isset($attr['textLength'])
            ? $this->svgUnitToUnit($attr['textLength'], $soid)
            : 0.0;
        $svgobj['textmode']['lengthadjust'] = $attr['lengthAdjust'] ?? 'spacing';
    }

    /**
     * Set the per-glyph rotate, x and y lists of a text element, and reset its
     * textPath state.
     *
     * @param TSVGObj $svgobj SVG object.
     * @param TSVGAttributes $attr Element attributes.
     * @param int $soid ID of the current SVG object.
     *
     * @throws \Com\Tecnick\Pdf\Exception
     */
    protected function setSVGTextModeLists(array &$svgobj, array $attr, int $soid): void
    {
        // Parse the rotate list; the first angle is the run fallback.
        $svgobj['textmode']['rotlist'] = [];
        if (isset($attr['rotate']) && $attr['rotate'] !== '') {
            $rotvals = \preg_split('/[\t\n\x0B\f\r ,]+/', \trim($attr['rotate']), -1, \PREG_SPLIT_NO_EMPTY);
            if (\is_array($rotvals) && $rotvals !== []) {
                if (\is_numeric($rotvals[0])) {
                    $svgobj['textmode']['rotate'] = (float) $rotvals[0];
                }
                foreach ($rotvals as $rotval) {
                    if (!\is_numeric($rotval)) {
                        continue;
                    }

                    $svgobj['textmode']['rotlist'][] = (float) $rotval;
                }
            }
        }

        // Multi-value x / y coordinate lists.
        $svgobj['textmode']['xlist'] = [];
        $svgobj['textmode']['ylist'] = [];
        $svgobj['textmode']['textpathpoints'] = [];
        $svgobj['textmode']['textpathoffset'] = 0.0;
        $svgobj['textmode']['textpathmethod'] = 'align';
        $svgobj['textmode']['textpathspacing'] = 'exact';
        if (isset($attr['x']) && \str_contains($attr['x'], ' ')) {
            $xvals = \preg_split('/[\t\n\x0B\f\r ,]+/', \trim($attr['x']), -1, \PREG_SPLIT_NO_EMPTY);
            if (\is_array($xvals)) {
                foreach ($xvals as $xv) {
                    $svgobj['textmode']['xlist'][] = $this->svgUnitToUnit($xv, $soid);
                }
            }
        }
        if (isset($attr['y']) && \str_contains($attr['y'], ' ')) {
            $yvals = \preg_split('/[\t\n\x0B\f\r ,]+/', \trim($attr['y']), -1, \PREG_SPLIT_NO_EMPTY);
            if (\is_array($yvals)) {
                foreach ($yvals as $yv) {
                    $svgobj['textmode']['ylist'][] = $this->svgUnitToUnit($yv, $soid);
                }
            }
        }
    }
}
