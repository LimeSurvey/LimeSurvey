<?php

declare(strict_types=1);

/**
 * FontText.php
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

namespace Com\Tecnick\Pdf\HTML;

use Com\Tecnick\Pdf\Exception as PdfException;
use Com\Tecnick\Unicode\Data\Constant as UnicodeConstant;
use Com\Tecnick\Unicode\Data\Type as UnicodeType;

/**
 * Com\Tecnick\Pdf\HTML\FontText
 *
 * HTML links, font selection and metrics, and text normalization.
 *
 * @category  Library
 * @package   Pdf
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2002-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf
 *
 * @phpstan-require-extends \Com\Tecnick\Pdf\HTML
 *
 * @phpstan-import-type THTMLAttrib from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLRenderContext from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type TTextDims from \Com\Tecnick\Pdf\Font\Stack
 * @phpstan-import-type TFontMetric from \Com\Tecnick\Pdf\Font\Stack
 * @phpstan-import-type TBidiLevels from \Com\Tecnick\Pdf\Text
 */
trait FontText
{
    /**
     * Whether every codepoint of the text has a glyph in the current font.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function isTextInCurrentFont(string $txt): bool
    {
        if (\preg_match('//u', $txt) !== 1) {
            // not a valid UTF-8 string: no font can render it
            return false;
        }

        foreach ($this->uniconv->strToOrdArr($txt) as $ord) {
            if (!$this->font->isCharDefined($ord)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Push a new active HTML link.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param string $href Link target.
     * @param string $desc Link description, written as the annotation /Contents.
     */
    protected function pushHTMLLink(array &$hrc, string $href, string $desc = ''): void
    {
        $hrc['linkstack'][] = ['href' => $href, 'desc' => $desc];
    }

    /**
     * Pop the current active HTML link.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     */
    protected function popHTMLLink(array &$hrc): void
    {
        if ($hrc['linkstack'] === []) {
            return;
        }

        \array_pop($hrc['linkstack']);
    }

    /**
     * Add a link annotation for the current active HTML link over the given area.
     * No annotation is added while the output is discarded.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws PdfException
     */
    protected function addHTMLLinkAnnotation(array &$hrc, float $posx, float $posy, float $width, float $height): void
    {
        $link = $this->getCurrentHTMLLink($hrc);
        if ($link === '' || $width <= 0.0 || $height <= 0.0 || $this->htmlDiscardDepth > 0) {
            return;
        }

        $lnkid = $this->setLink($posx, $posy, $width, $height, $link, $this->getCurrentHTMLLinkDesc($hrc));
        $this->page->addAnnotRef($lnkid, $this->page->getPageID());
        if ($this->isTaggedMode() && $lnkid > 0) {
            $this->registerPdfUaAnnotation($lnkid, $this->page->getPageID());
        }
    }

    /**
     * Get the current active HTML link.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     */
    protected function getCurrentHTMLLink(array &$hrc): string
    {
        if ($hrc['linkstack'] === []) {
            return '';
        }

        $hrefkey = \array_key_last($hrc['linkstack']);
        return $hrc['linkstack'][$hrefkey]['href'];
    }

    /**
     * Get the description of the current active HTML link.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     */
    protected function getCurrentHTMLLinkDesc(array &$hrc): string
    {
        if ($hrc['linkstack'] === []) {
            return '';
        }

        $hrefkey = \array_key_last($hrc['linkstack']);
        return $hrc['linkstack'][$hrefkey]['desc'];
    }

    /**
     * Return the directory of the executing script, or an empty string when
     * SCRIPT_FILENAME is not set.
     *
     * @param array<array-key, mixed> $server Server and execution environment variables.
     */
    protected function getHTMLScriptDir(array $server): string
    {
        return isset($server['SCRIPT_FILENAME']) && \is_string($server['SCRIPT_FILENAME'])
            ? \dirname($server['SCRIPT_FILENAME'])
            : '';
    }

    /**
     * Strip the font-key style suffix from the given font name.
     *
     * Font keys are the lowercase family name plus an optional uppercase 'B'
     * (bold) and/or 'I' (italic) suffix. Only trailing uppercase 'B'/'I'
     * characters are stripped, case-sensitively, so family names ending in 'b',
     * 'i', 'u', 'd' or 'o' (e.g. "dejavusanscondensed") are preserved.
     *
     * @param string $fontkey Font key or family name.
     *
     * @return string Font name without the style suffix (may be empty).
     */
    protected function stripHTMLFontKeyStyleSuffix(string $fontkey): string
    {
        return \rtrim($fontkey, 'BI');
    }

    /**
     * Append the base font to a CSS font family list, as the family used when no
     * listed family is available.
     *
     * @param string $fontname CSS font family list.
     * @param string $basefont Base font family.
     */
    protected function appendHTMLBaseFontFamily(string $fontname, string $basefont): string
    {
        if ($basefont === '' || $fontname === '' || $fontname === $basefont) {
            return $fontname;
        }

        return $fontname . ',' . $basefont;
    }

    /**
     * Return a stable base font family name for HTML rendering.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function getHTMLBaseFontName(): string
    {
        $curfont = $this->font->getCurrentFont();
        $fontname = $this->stripHTMLFontKeyStyleSuffix($curfont['key']);
        if ($fontname === '') {
            return 'helvetica';
        }

        $family = $this->font->getFontFamilyName($fontname);
        if ($family !== '' && $this->stripHTMLFontKeyStyleSuffix($family) === $family) {
            return $family;
        }

        return $fontname;
    }

    /**
     * Capture the active font state so HTML rendering can restore it afterwards.
     * The current font stack entry is not replaced by the font switches that follow,
     * until the state is restored.
     *
     * @return array{
     *     family: string,
     *     style: string,
     *     size: float,
     *     spacing: float,
     *     stretching: float,
     *     idx: int,
     *     switchidx: int,
     * }
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function captureHTMLCallerFontState(): array
    {
        $curfont = $this->font->getCurrentFont();
        $fontkey = $curfont['key'];
        $family = $this->font->getFontFamilyName($fontkey);
        // getFontFamilyName may return the full font key (e.g. "helveticaB")
        // instead of the base family name, because the bold variant is itself a
        // valid key in the buffer. Strip the style suffix so
        // restoreHTMLCallerFontState re-inserts (family, style) correctly.
        $family = $this->stripHTMLFontKeyStyleSuffix($family);
        if ($family === '') {
            $family = 'helvetica';
        }

        $style = '';
        if ($curfont['style'] !== '') {
            foreach (['B', 'I'] as $fontstyle) {
                if (!\str_contains($curfont['style'], $fontstyle)) {
                    continue;
                }

                $style .= $fontstyle;
            }
        }

        $size = $curfont['size'];
        $switchidx = $this->htmlFontSwitchIdx;
        $this->htmlFontSwitchIdx = -1;

        return [
            'family' => $family,
            'style' => $style,
            'size' => $size,
            'spacing' => $curfont['spacing'],
            'stretching' => $curfont['stretching'],
            'idx' => $curfont['idx'],
            'switchidx' => $switchidx,
        ];
    }

    /**
     * Restore the font state captured before HTML rendering started: the font stack
     * entries added since the capture are removed. The font is inserted again when
     * the captured entry is no longer on the stack.
     *
     * @param array{
     *     family: string,
     *     style: string,
     *     size: float,
     *     spacing: float,
     *     stretching: float,
     *     idx: int,
     *     switchidx: int,
     * } $fontstate Captured font state.
     *
     * @return string PDF code selecting the restored font.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function restoreHTMLCallerFontState(array $fontstate): string
    {
        $this->htmlFontSwitchIdx = $fontstate['switchidx'];
        $curidx = $this->font->getCurrentFont()['idx'];
        while ($curidx > $fontstate['idx']) {
            $this->font->popLastFont();
            $curidx = $this->font->getCurrentFont()['idx'];
        }

        if ($curidx === $fontstate['idx']) {
            return $this->font->getCurrentFont()['out'];
        }

        $this->htmlFontSwitchIdx = -1;
        $font = $this->font->insert(
            $this->pon,
            $fontstate['family'],
            $fontstate['style'],
            $fontstate['size'],
            $fontstate['spacing'],
            $fontstate['stretching'],
        );

        return $font['out'];
    }

    /**
     * Select a font for an HTML node. The font stack entry pushed by the previous
     * switch is replaced when it is still the current font.
     *
     * @return TFontMetric
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function insertHTMLFont(
        string $fontname,
        string $fontstyle,
        float $fontsize,
        float $spacing,
        float $stretching,
    ): array {
        if ($this->htmlFontSwitchIdx >= 0 && $this->font->getCurrentFont()['idx'] === $this->htmlFontSwitchIdx) {
            $this->font->popLastFont();
        }

        $metric = $this->font->insert($this->pon, $fontname, $fontstyle, $fontsize, $spacing, $stretching);
        $this->htmlFontSwitchIdx = $metric['idx'];

        return $metric;
    }

    /**
     * Return the metric for the specified HTML node font.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     *
     * @return array<string, mixed>
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function getHTMLFontMetric(array &$hrc, int $key): array
    {
        $elm = $this->getHTMLDOMNode($hrc['dom'], $key);
        if (!\is_array($elm)) {
            return [];
        }

        $curfont = $this->font->getCurrentFont();
        $basefont = $hrc['cellctx']['basefont'];
        $fontname = $elm['fontname'] === '' ? $basefont : $elm['fontname'];

        // The 'B'/'I' style suffix is applied separately via $fontstyle.
        $stripped = $this->stripHTMLFontKeyStyleSuffix($fontname);
        if ($stripped !== '') {
            $fontname = $stripped;
        }

        $fontname = $this->appendHTMLBaseFontFamily($fontname, $basefont);
        $fontsize = $elm['fontsize'] > 0 ? $elm['fontsize'] : $curfont['size'];
        $fontstyle = '';
        if ($elm['fontstyle'] !== '') {
            foreach (['B', 'I'] as $style) {
                if (!\str_contains($elm['fontstyle'], $style)) {
                    continue;
                }

                $fontstyle .= $style;
            }
        }

        $fontsize = $this->resolveHTMLFontSizeAdjust($elm, $fontname, $fontstyle, $fontsize);

        // CSS font-stretch is authored as a percentage but the font stack expects a
        // ratio (1.0 = 100%); CSS letter-spacing is already in points. A non-positive
        // stretch is treated as the neutral 100%.
        $stretchPercent = $elm['font-stretch'];
        $stretching = $stretchPercent > 0.0 ? $stretchPercent / 100.0 : 1.0;
        $spacing = $elm['letter-spacing'];

        $cachekey =
            $fontname
            . '|'
            . $fontstyle
            . '|'
            . (string) $fontsize
            . '|'
            . (string) $stretching
            . '|'
            . (string) $spacing;
        if (isset($hrc['fontcache'][$cachekey])) {
            // Re-insert when the active font differs from the cached one. The font key
            // and size alone are not enough because distinct stretching/spacing values
            // share the same key, and so do the styles a family does not ship and that
            // are synthesized from the one font it does; compare those too.
            $cursize = $curfont['size'];
            $curstretch = $curfont['stretching'];
            $curspacing = $curfont['spacing'];
            $curkey = $curfont['key'];
            $cachefontkey = '';
            if (isset($hrc['fontcache'][$cachekey]['key']) && \is_string($hrc['fontcache'][$cachekey]['key'])) {
                $cachefontkey = $hrc['fontcache'][$cachekey]['key'];
            }

            $cachefakestyle = '';
            if (
                isset($hrc['fontcache'][$cachekey]['fakestyle'])
                && \is_string($hrc['fontcache'][$cachekey]['fakestyle'])
            ) {
                $cachefakestyle = $hrc['fontcache'][$cachekey]['fakestyle'];
            }

            if (
                $curkey !== $cachefontkey
                || $curfont['fakestyle'] !== $cachefakestyle
                || \abs($cursize - $fontsize) > 0.0001
                || \abs($curstretch - $stretching) > 0.0001
                || \abs($curspacing - $spacing) > 0.0001
            ) {
                $this->insertHTMLFont($fontname, $fontstyle, $fontsize, $spacing, $stretching);
            }

            return $hrc['fontcache'][$cachekey];
        }

        $metric = $this->insertHTMLFont($fontname, $fontstyle, $fontsize, $spacing, $stretching);
        $hrc['fontcache'][$cachekey] = $metric;

        return $metric;
    }

    /**
     * Resolve effective font size when CSS font-size-adjust is provided.
     *
     * @param THTMLAttrib $elm
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function resolveHTMLFontSizeAdjust(
        array $elm,
        string $fontname,
        string $fontstyle,
        float $fontsize,
    ): float {
        $adjust = $elm['font-size-adjust'];
        if (!\is_float($adjust)) {
            return $fontsize;
        }

        $adjustValue = $adjust;
        if ($adjustValue <= 0.0 || $fontsize <= 0.0) {
            return $fontsize;
        }

        $probe = $this->font->insert($this->pon, $fontname, $fontstyle, $fontsize);
        $this->font->popLastFont();
        $probeSize = $probe['size'];
        $probeXHeight = $probe['xheight'];
        if ($probeSize <= 0.0 || $probeXHeight <= 0.0) {
            return $fontsize;
        }

        $actualRatio = $probeXHeight / $probeSize;
        if ($actualRatio <= 0.0) {
            return $fontsize;
        }

        return $fontsize * ($adjustValue / $actualRatio);
    }

    /**
     * Build the font and color prefix for a text fragment.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function getHTMLTextPrefix(array &$hrc, int $key): string
    {
        $elm = $this->getHTMLDOMNode($hrc['dom'], $key);
        if (!\is_array($elm)) {
            return '';
        }

        $font = $this->getHTMLFontMetric($hrc, $key);
        $color = $elm['fgcolor'] === '' ? 'black' : $elm['fgcolor'];
        $fontout = isset($font['out']) && \is_string($font['out']) ? $font['out'] : '';

        // Always set text alpha in transparency-capable modes to keep previous
        // translucent text states from affecting later opaque text fragments.
        $alphaCmd = $this->getHTMLColorAlphaCmd($color, true);

        $out = $fontout . $alphaCmd . $this->color->getPdfFillColor($color);

        // The glyphs are stroked when a stroke width is set and when a missing bold
        // variation is synthesized; without this the outline would keep the stroke
        // colour left by an earlier operation.
        $fakestyle = isset($font['fakestyle']) && \is_string($font['fakestyle']) ? $font['fakestyle'] : '';
        $strokecolor = '';
        if ($elm['stroke'] > 0) {
            $strokecolor = $elm['strokecolor'] === '' ? 'black' : $elm['strokecolor'];
        } elseif ($this->getSyntheticStyle($fakestyle)['bold']) {
            // A synthetic bold thickens the glyphs with their own colour.
            $strokecolor = $color;
        }

        if ($strokecolor !== '') {
            $out .= $this->color->getPdfStrokeColor($strokecolor);
        }

        return $out;
    }

    /**
     * Return the current HTML text advance for line-based layout.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function getHTMLLineAdvance(array &$hrc, int $key): float
    {
        $elm = $this->getHTMLDOMNode($hrc['dom'], $key);
        if (!\is_array($elm)) {
            return 0.0;
        }

        if (isset($elm['line-height-absolute'])) {
            $lineHeightPoints = $elm['line-height-absolute'];
            if ($lineHeightPoints > 0.0) {
                return $this->toUnit($lineHeightPoints);
            }
        }

        $font = $this->getHTMLFontMetric($hrc, $key);
        $ratio = $elm['line-height'] > 0 ? $elm['line-height'] : 1.0;
        $useFontSizeBasis = isset($elm['line-height-font-size-basis']) && $elm['line-height-font-size-basis'];

        if (!$useFontSizeBasis) {
            $fontheight = isset($font['height']) && \is_numeric($font['height']) ? (float) $font['height'] : 0.0;

            return $this->toUnit($fontheight * $ratio);
        }

        $fontsize = isset($font['size']) && \is_numeric($font['size']) ? (float) $font['size'] : 0.0;

        if ($fontsize <= 0.0) {
            $fontheight = isset($font['height']) && \is_numeric($font['height']) ? (float) $font['height'] : 0.0;

            return $this->toUnit($fontheight * $ratio);
        }

        return $this->toUnit($fontsize * $ratio);
    }

    /**
     * Return the additional word spacing for the specified HTML node.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     */
    protected function getHTMLWordSpacing(array &$hrc, int $key): float
    {
        if (!isset($hrc['dom'][$key])) {
            return 0.0;
        }

        $wordSpacing = $this->getHTMLDOMNode($hrc['dom'], $key)['word-spacing'] ?? 0.0;

        return \max(0.0, $wordSpacing);
    }

    /**
     * Resolve the effective table cellspacing after CSS border-collapse rules.
     * Collapse mode suppresses inter-cell gutters in the current table engine.
     *
     * @param THTMLAttrib $elm Table element.
     */
    protected function getHTMLTableCellSpacingH(array $elm): float
    {
        $cellspacing = isset($elm['pendingcellspacingh']) ? $elm['pendingcellspacingh'] : 0.0;

        if ($elm['border-collapse'] === 'collapse') {
            return 0.0;
        }

        return $cellspacing;
    }

    /**
     * Resolve the effective vertical table spacing after CSS border-collapse rules.
     * Collapse mode suppresses inter-row gutters in the current table engine.
     *
     * @param THTMLAttrib $elm Table element.
     */
    protected function getHTMLTableCellSpacingV(array $elm): float
    {
        $cellspacing = isset($elm['pendingcellspacingv']) ? $elm['pendingcellspacingv'] : 0.0;

        if ($elm['border-collapse'] === 'collapse') {
            return 0.0;
        }

        return $cellspacing;
    }

    /**
     * Extract a background color token from the CSS background shorthand.
     * Unsupported image/position/repeat parts are ignored.
     */
    protected function getHTMLBackgroundShorthandColor(string $background): string
    {
        $background = \trim($background);
        if ($background === '') {
            return '';
        }

        // split at the whitespace runs that are not inside parentheses
        $parts = \preg_split('/(\s+)/u', $background, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return '';
        }

        $tokens = [];
        $token = '';
        $len = \strlen($background);
        $pos = 0;
        $parenpos = -1;
        foreach ($parts as $idx => $part) {
            $pos += \strlen($part);
            if (($idx % 2) === 0) {
                $token .= $part;
                continue;
            }

            if ($parenpos < $pos) {
                $parenpos = $pos + \strcspn($background, '()', $pos);
            }

            if ($parenpos < $len && $background[$parenpos] === ')') {
                $token .= $part;
                continue;
            }

            $tokens[] = $token;
            $token = '';
        }

        $tokens[] = $token;

        foreach ($tokens as $token) {
            $token = \trim($token);
            if ($token === '' || \str_contains($token, '/')) {
                continue;
            }

            try {
                $color = $this->getCSSColor($token);
            } catch (\Throwable) {
                $color = '';
            }
            if ($color !== '') {
                return $color;
            }
        }

        return '';
    }

    /**
     * Reset HTML flow cursor after an explicit page break.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     *
     * @throws \Com\Tecnick\Pdf\Page\Exception
     */
    protected function resetHTMLCursorAfterPageBreak(array &$hrc, float &$tpx, float &$tpy, float &$tpw): void
    {
        $region = $this->page->getRegion();
        $regiontop = $region['RY'];
        $tpy = \max($regiontop, $hrc['cellctx']['originy']);
        $this->resetHTMLLineCursor($hrc, $tpx, $tpw);
        $hrc['cellctx']['floatrowleftw'] = 0.0;
        $hrc['cellctx']['floatrowrightw'] = 0.0;
        $hrc['cellctx']['floatrowtop'] = 0.0;
        $hrc['cellctx']['floatrowbottom'] = 0.0;
        $hrc['cellctx']['pendingblockmarginb'] = 0.0;
    }

    /**
     * Apply conservative named-page semantics for block-level HTML elements.
     *
     * Full @page templates are not implemented. A named page token is treated
     * as a section boundary: a break-before is forced when the requested page
     * name changes and the cursor is not already at the top of a fresh
     * page/region.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param THTMLAttrib $elm Current DOM element.
     *
     */
    protected function applyHTMLNamedPageSemantics(
        array &$hrc,
        array $elm,
        bool $hasExplicitBreakBefore,
        float $tpx,
        float $tpy,
    ): bool {
        $requestedPage = \strtolower(\trim($elm['page']));
        if ($requestedPage === '' || $requestedPage === 'auto') {
            return false;
        }

        $display = \strtolower(\trim($elm['display']));
        if ($display === 'none' || $display === 'inline' || $display === 'inline-block') {
            return false;
        }

        $isBlockLike = $elm['block'];
        if (!$isBlockLike && !\in_array($display, ['block', 'list-item', 'table', 'table-row'], true)) {
            return false;
        }

        $activePage = \strtolower(\trim($hrc['cellctx']['activepage'] ?? 'auto'));
        if ($activePage === $requestedPage) {
            return false;
        }

        $hrc['cellctx']['activepage'] = $requestedPage;

        if ($hasExplicitBreakBefore) {
            return false;
        }

        $atFlowStart =
            $tpy <= ($hrc['cellctx']['originy'] + self::WIDTH_TOLERANCE)
            && $tpx <= ($hrc['cellctx']['originx'] + self::WIDTH_TOLERANCE)
            && $hrc['cellctx']['lineadvance'] <= self::WIDTH_TOLERANCE
            && $hrc['cellctx']['linebottom'] <= ($tpy + self::WIDTH_TOLERANCE);
        if ($atFlowStart) {
            return false;
        }

        return true;
    }

    /**
     * Return the current HTML line advance, including previously rendered inline fragments.
     * For a closing tag the line is measured with the element itself, then the font of the
     * closing tag (the font after the element) is selected.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     *
     * @throws \Throwable
     */
    protected function getCurrentHTMLLineAdvance(array &$hrc, int $key): float
    {
        $lineadvance = 0.0;
        if ($hrc['cellctx']['lineadvance'] > 0) {
            $lineadvance = $hrc['cellctx']['lineadvance'];
        }

        $node = $hrc['dom'][$key] ?? null;
        if ($node !== null && $node['tag'] && !$node['opening'] && isset($hrc['dom'][$node['parent']])) {
            $advance = $this->getHTMLLineAdvance($hrc, $node['parent']);
            $this->getHTMLFontMetric($hrc, $key);

            return \max($lineadvance, $advance);
        }

        return \max($lineadvance, $this->getHTMLLineAdvance($hrc, $key));
    }

    /**
     * Track the tallest inline fragment rendered on the current HTML line.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     */
    protected function updateHTMLLineAdvance(array &$hrc, float $lineadvance): void
    {
        if ($lineadvance <= 0.0) {
            return;
        }

        if ($hrc['cellctx']['lineadvance'] <= 0 || $lineadvance > $hrc['cellctx']['lineadvance']) {
            $hrc['cellctx']['lineadvance'] = $lineadvance;
        }
    }

    /**
     * Normalize plain HTML text before rendering it.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     */
    /**
     * @param THTMLRenderContext $hrc HTML render context.
     */
    protected function getHTMLWhiteSpaceMode(array &$hrc, int $key = -1): string
    {
        if ($hrc['prelevel'] > 0) {
            return 'pre';
        }

        $node = $key >= 0 ? $this->getHTMLDOMNode($hrc['dom'], $key) : null;
        if ($node !== null) {
            $mode = \strtolower(\trim($node['white-space']));
            if (\in_array($mode, ['normal', 'nowrap', 'pre', 'pre-wrap', 'pre-line'], true)) {
                return $mode;
            }
        }

        return 'normal';
    }

    /**
     * @param THTMLRenderContext $hrc HTML render context.
     */
    protected function isHTMLPreLikeWhiteSpaceMode(array &$hrc, int $key = -1): bool
    {
        $mode = $this->getHTMLWhiteSpaceMode($hrc, $key);
        return $mode === 'pre' || $mode === 'pre-wrap';
    }

    /**
     * Normalize the text of a node for layout: font variant, white space and the
     * line break controls of the word-break, overflow-wrap and white-space rules.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     *
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function normalizeHTMLText(array &$hrc, string $text, int $key = -1): string
    {
        return $this->applyHTMLWordBreakRules($hrc, $this->normalizeHTMLTextSpaces($hrc, $text, $key), $key);
    }

    /**
     * Apply the font variant and the white-space rules to the text of a node.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     */
    protected function normalizeHTMLTextSpaces(array &$hrc, string $text, int $key = -1): string
    {
        $text = $this->applyHTMLFontVariant($hrc, $text, $key);

        $mode = $this->getHTMLWhiteSpaceMode($hrc, $key);
        if ($mode === 'pre' || $mode === 'pre-wrap') {
            return $text;
        }

        if ($mode === 'pre-line') {
            $text = \str_replace(["\r\n", "\r", "\f"], "\n", $text);
            $lines = \explode("\n", $text);
            $count = \count($lines);
            for ($idx = 0; $idx < $count; ++$idx) {
                $lineText = $lines[$idx] ?? '';
                $normalizedLine = \preg_replace('/[^\S\n' . self::NO_BREAK_SPACE_CLASS . ']+/u', ' ', $lineText);
                $line = \is_string($normalizedLine) ? $normalizedLine : '';
                $lines[$idx] = \trim($line, ' ');
            }

            return \implode("\n", $lines);
        }

        $text = \preg_replace('/' . self::HTML_COLLAPSIBLE_SPACE . '+/u', ' ', $text) ?? '';
        if ($text === '') {
            return '';
        }

        if (\trim($text) === '') {
            return ' ';
        }

        if ($mode === 'nowrap') {
            // Keep collapsed spacing but remove wrap opportunities at spaces.
            return \str_replace(' ', "\u{00A0}", $text);
        }

        return $text;
    }

    /**
     * Apply font-variant transformations needed by the renderer.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     */
    protected function applyHTMLFontVariant(array &$hrc, string $text, int $key = -1): string
    {
        if ($key < 0) {
            return $text;
        }

        $elm = $this->getHTMLDOMNode($hrc['dom'], $key);
        if (!\is_array($elm)) {
            return $text;
        }

        $variant = \strtolower(\trim($elm['font-variant']));
        if ($variant !== 'small-caps') {
            return $text;
        }

        return \mb_convert_case($text, MB_CASE_UPPER, $this->encoding);
    }

    /**
     * Apply the word-break and white-space CSS rules to the line break opportunities
     * of the text.
     *
     * - white-space: nowrap keeps the whole text together (a WORD JOINER is inserted
     *   between any two characters);
     * - word-break: keep-all keeps CJK text together (a WORD JOINER is inserted between
     *   any two characters when one of them is a CJK character);
     * - word-break: break-all allows a line break between any two characters.
     *
     * A word wider than the line is broken between two characters by the text layer
     * (see enableWordBreakFallback()), which provides overflow-wrap: break-word and
     * anywhere and word-break: break-word. The rules can be applied twice to the same
     * text: no control is inserted next to another one.
     *
     * @param THTMLRenderContext $hrc HTML render context
     * @param string $text Normalized text to process
     * @param int $key Element key in DOM
     * @return string Text with the line break controls inserted where needed
     *
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function applyHTMLWordBreakRules(array &$hrc, string $text, int $key = -1): string
    {
        if ($text === '' || \trim($text) === '') {
            return $text;
        }

        if ($this->getHTMLWhiteSpaceMode($hrc, $key) === 'nowrap') {
            return $this->insertHTMLBetweenChars($text, self::WORD_JOINER, false);
        }

        $wordBreak = $this->getHTMLInheritedTextProperty($hrc, $key, 'word-break');
        if ($wordBreak === 'keep-all') {
            return $this->insertHTMLBetweenChars($text, self::WORD_JOINER, true);
        }

        if ($wordBreak === 'break-all') {
            return $this->insertHTMLBetweenChars($text, UnicodeConstant::ZERO_WIDTH_SPACE, false);
        }

        return $text;
    }

    /**
     * Returns the value of an inherited text property of the element or of its closest
     * ancestor that sets it, or 'normal'.
     *
     * The result for each visited node is stored in $hrc['inheritcache'].
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param string $prop Property name: 'word-break' or 'overflow-wrap'.
     */
    protected function getHTMLInheritedTextProperty(array &$hrc, int $key, string $prop): string
    {
        $current = $key;
        $visited = [];
        $result = 'normal';
        while ($current >= 0 && isset($hrc['dom'][$current])) {
            if (isset($hrc['inheritcache'][$prop][$current])) {
                $result = $hrc['inheritcache'][$prop][$current];
                break;
            }

            $visited[] = $current;
            $value = $prop === 'word-break'
                ? $hrc['dom'][$current]['word-break'] ?? ''
                : $hrc['dom'][$current]['overflow-wrap'] ?? '';
            if ($value !== '') {
                $result = \strtolower($value);
                break;
            }

            $parent = $hrc['dom'][$current]['parent'];
            if ($parent === $current) {
                break;
            }

            $current = $parent;
        }

        foreach ($visited as $node) {
            $hrc['inheritcache'][$prop][$node] = $result;
        }

        return $result;
    }

    /**
     * Return the code points of a text without the characters prepareText() drops
     * from the layout (see getLayoutOrdArr()). No warning is recorded.
     *
     * @return array<int, int>
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function getHTMLLayoutOrdArr(string $text): array
    {
        $ordarr = \array_values($this->uniconv->strToOrdArr($text));
        if (!$this->dropsUnmappedOrds()) {
            return $ordarr;
        }

        $kept = [];
        foreach ($ordarr as $ord) {
            if ($this->isDroppedLayoutOrd($ord)) {
                continue;
            }

            $kept[] = $ord;
        }

        return $kept;
    }

    /**
     * Insert a code point between two adjacent characters of the text that are not
     * spaces, line break controls or combining marks; when $cjk is true, only where
     * one of them is a CJK character (U+2E80 or above).
     *
     * @param string $text Text to process.
     * @param int    $insert Code point to insert.
     * @param bool   $cjk True to insert only next to the CJK characters.
     *
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function insertHTMLBetweenChars(string $text, int $insert, bool $cjk): string
    {
        $ordarr = $this->uniconv->strToOrdArr($text);
        $out = [];
        $prev = -1;
        $firstCjk = self::FIRST_CJK_ORD;
        foreach ($ordarr as $ord) {
            if ($prev >= 0 && UnicodeType::getType($ord) === 'NSM') {
                // a combining mark belongs to the character before it
                $out[] = $ord;
                continue;
            }

            if (
                $prev >= 0
                && (!$cjk || $prev >= $firstCjk || $ord >= $firstCjk)
                && $this->isHTMLCharBreak($prev, $ord)
            ) {
                $out[] = $insert;
            }

            $out[] = $ord;
            $prev = $ord;
        }

        return \count($out) === \count($ordarr) ? $text : \implode('', $this->uniconv->ordArrToChrArr($out));
    }

    /**
     * Returns true when word-break: break-all allows a line break between two characters.
     */
    protected function isHTMLCharBreak(int $prev, int $ord): bool
    {
        $invisible = self::INVISIBLE_ORD;
        $noBreak = self::NO_BREAK_ORD;
        $joiner = self::JOINER_ORD;
        $noIdeographic = self::NO_IDEOGRAPHIC_BREAK_TYPES;
        foreach ([$prev, $ord] as $code) {
            if (
                isset($invisible[$code])
                || isset($noBreak[$code])
                || isset($joiner[$code])
                || isset($noIdeographic[UnicodeType::getType($code)])
            ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Return a typed default text-dimension structure for HTML text helpers.
     *
     * @return TTextDims
     */
    protected function getHTMLDefaultTextDims(): array
    {
        return self::DIM_DEFAULT;
    }

    /**
     * Prepare HTML text preserving explicit soft hyphen characters.
     *
     * @param string $txt Input text to normalize and convert.
     * @param array<int, int> $ordarr Output array of UTF-8 code points.
     * @param TTextDims $dim Output measured text dimensions.
     * @param string $forcedir If 'R' forces RTL, if 'L' forces LTR.
     * @param bool $baseRtl Out-param: true when the fragment base direction is RTL.
     * @param TBidiLevels $bidi Out-param: Bidi levels of $ordarr (see prepareText()).
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function prepareHTMLText(
        string &$txt,
        array &$ordarr,
        array &$dim,
        string $forcedir = '',
        bool &$baseRtl = false,
        array &$bidi = self::BIDI_NONE,
    ): void {
        $prevSoftHyphen = $this->htmlRenderSoftHyphen;
        $this->htmlRenderSoftHyphen = true;
        try {
            $this->prepareText($txt, $ordarr, $dim, $forcedir, $baseRtl, $bidi);
        } finally {
            $this->htmlRenderSoftHyphen = $prevSoftHyphen;
        }
    }

    /**
     * Returns a key of the state that changes the output of cleanupText().
     */
    protected function getTextCleanupKey(): string
    {
        return $this->htmlRenderSoftHyphen ? '1' : '0';
    }

    /**
     * HTML rendering can opt in to preserve SOFT HYPHEN for discretionary wraps.
     *
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function cleanupText(string $txt): string
    {
        $txt = \str_replace("\r", ' ', $txt);
        $txt = \str_replace(self::HTML_KEPT_SPACE, ' ', $txt);

        if (!$this->htmlRenderSoftHyphen) {
            return \str_replace($this->uniconv->chr(UnicodeConstant::SOFT_HYPHEN), '', $txt);
        }

        return $txt;
    }

    /**
     * Reset the cursor to the current HTML block origin.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     */
    protected function resetHTMLLineCursor(array &$hrc, float &$tpx, float &$tpw): void
    {
        $tpx = $hrc['cellctx']['originx'];
        $tpw = $hrc['cellctx']['maxwidth'];
        $hrc['cellctx']['lineoriginx'] = $hrc['cellctx']['originx'];
        $hrc['cellctx']['lineadvance'] = 0.0;
        $hrc['cellctx']['linebottom'] = 0.0;
        $hrc['cellctx']['lineascent'] = 0.0;
        $hrc['cellctx']['linewordspacing'] = 0.0;
        $hrc['cellctx']['linewrapped'] = false;
    }

    /**
     * Reset the cursor to the current table origin.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param array{originx: float, width: float} $table Active table cursor state.
     */
    protected function resetHTMLTableCursor(array &$hrc, float &$tpx, float &$tpw, array $table): void
    {
        $tpx = $table['originx'];
        $tpw = $table['width'];
        $hrc['cellctx']['lineoriginx'] = $table['originx'];
        $hrc['cellctx']['lineadvance'] = 0.0;
        $hrc['cellctx']['linebottom'] = 0.0;
        $hrc['cellctx']['lineascent'] = 0.0;
        $hrc['cellctx']['linewordspacing'] = 0.0;
        $hrc['cellctx']['linewrapped'] = false;
    }

    /**
     * Return true when there is an active float row intersecting the current cursor.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     */
    protected function hasActiveHTMLFloatRow(array &$hrc, float $tpy): bool
    {
        $bottom = $hrc['cellctx']['floatrowbottom'];

        // Treat near-equal coordinates as active so the next block is placed
        // safely below float borders/strokes instead of touching/overlapping.
        return $bottom > ($tpy - self::WIDTH_TOLERANCE);
    }

    /**
     * Move the cursor below the active float row and clear float occupancy state.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     */
    protected function flushHTMLFloatRow(array &$hrc, float &$tpx, float &$tpy, float &$tpw): void
    {
        $bottom = $hrc['cellctx']['floatrowbottom'];
        if ($bottom > $tpy) {
            $tpy = $bottom;
        }

        $hrc['cellctx']['floatrowleftw'] = 0.0;
        $hrc['cellctx']['floatrowrightw'] = 0.0;
        $hrc['cellctx']['floatrowtop'] = 0.0;
        $hrc['cellctx']['floatrowbottom'] = 0.0;
        $this->resetHTMLLineCursor($hrc, $tpx, $tpw);
    }
}
