<?php

declare(strict_types=1);

/**
 * RtlInline.php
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

use Com\Tecnick\Unicode\Data\Constant as UnicodeConstant;

/**
 * Com\Tecnick\Pdf\HTML\RtlInline
 *
 * Right-to-left HTML inline run layout.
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
 * @phpstan-import-type THTMLRtlPiece from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLRtlSegment from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLRtlToken from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLRtlUnit from \Com\Tecnick\Pdf\HTML
 */
trait RtlInline
{
    /**
     * Collect a maximal inline run of uniform right-to-left text fragments starting
     * at $startKey, for the RTL inter-fragment layout engine.
     *
     * Returns the ordered logical pieces (each text piece carries the DOM key whose
     * baked-in font and color it renders with; each image piece carries its
     * resolved source and box) and the last consumed DOM key. Inline images are
     * accepted as atomic boxes. Returns null for runs this engine does not lay
     * out: mixed direction, links, inline-block and decorated spans, which stay
     * on the forward-cursor path.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     *
     * @return array{pieces: array<int, THTMLRtlPiece>, endkey: int}|null
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws \Throwable
     */
    protected function collectHTMLRtlInlineRun(array &$hrc, int $startKey): ?array
    {
        $dom = &$hrc['dom'];
        $numel = \count($dom);
        $start = $this->getHTMLDOMNode($dom, $startKey);
        if (!\is_array($start) || $start['dir'] !== 'rtl') {
            return null;
        }

        // The run starts at a text fragment or at a leading inline image; any other
        // tag (a block/span boundary) is not a run start this engine begins from.
        if ($start['tag'] && !($start['value'] === 'img' && $start['opening'])) {
            return null;
        }

        $pieces = [];
        $endkey = $startKey;
        for ($key = $startKey; $key < $numel; ++$key) {
            $node = $this->getHTMLDOMNode($dom, $key);
            if (!\is_array($node)) {
                continue;
            }

            if ($node['tag']) {
                $val = $node['value'];
                if ($val === 'img') {
                    if ($node['opening']) {
                        $imgPiece = $this->buildHTMLRtlImagePiece($hrc, $node, $key);
                        if ($imgPiece === null) {
                            // Missing source or non-positive size: defer the whole run to
                            // the forward-cursor path (alt-text fallback etc.).
                            return null;
                        }

                        $pieces[] = $imgPiece;
                    }

                    $endkey = $key;
                    continue;
                }

                if ($key > $startKey && ($node['block'] || $val === 'br')) {
                    break; // end of the inline run
                }

                if ($node['opening']) {
                    $disp = \strtolower(\trim($node['display']));
                    if ($val === 'a' || $disp === 'inline-block' || $node['bgcolor'] !== '' || $node['border'] !== []) {
                        // Links, inline-block and decorated spans keep the existing path.
                        return null;
                    }
                }

                $endkey = $key;
                continue;
            }

            // The whole run must share a single RTL base direction; a fragment of a
            // different direction means mixed bidi across fragments (needs full UBA).
            if ($node['dir'] !== 'rtl') {
                return null;
            }

            // Text of a decorated inline element keeps the existing path.
            if ($this->getHTMLInlineDecorationOwner($hrc, $node['parent']) >= 0) {
                return null;
            }

            $text = $this->normalizeHTMLText($hrc, $node['value'], $key);
            $endkey = $key;
            if ($text === '') {
                continue;
            }

            $pieces[] = [
                'key' => $key,
                'text' => $text,
                'image' => false,
                'src' => '',
                'width' => 0.0,
                'height' => 0.0,
                'valign' => '',
            ];
        }

        if (\count($pieces) < 2) {
            // A single fragment lays out through getTextCell.
            return null;
        }

        return ['pieces' => $pieces, 'endkey' => $endkey];
    }

    /**
     * Build an atomic image piece for the RTL inter-fragment run-list from an <img>
     * DOM node, or null when the image has no usable source or non-positive size (the
     * caller then defers the whole run to the forward-cursor renderer).
     *
     * @param THTMLRenderContext $hrc  HTML render context.
     * @param THTMLAttrib $node <img> DOM node.
     * @param int $key DOM array key.
     *
     * @return THTMLRtlPiece|null
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Throwable
     */
    protected function buildHTMLRtlImagePiece(array &$hrc, array $node, int $key): ?array
    {
        $attr = $node['attribute'];
        if (!isset($attr['src']) || !\is_string($attr['src']) || $attr['src'] === '') {
            return null;
        }

        $src = $this->resolveHTMLImageSource($attr['src']);
        $lineheight = $this->getHTMLLineAdvance($hrc, $key);
        $imgdim = $this->getHTMLResolvedImageDimensions($node, $lineheight, $hrc['cellctx']['maxwidth']);
        $width = $imgdim['width'];
        $height = $imgdim['height'];
        if ($width <= 0.0 || $height <= 0.0) {
            return null;
        }

        $valign = isset($attr['align']) && \is_string($attr['align']) ? \strtolower(\trim($attr['align'])) : 'bottom';

        return [
            'key' => $key,
            'text' => '',
            'image' => true,
            'src' => $src,
            'width' => $width,
            'height' => $height,
            'valign' => $valign,
        ];
    }

    /**
     * Lay out and render a uniform-RTL multi-fragment inline run right-to-left,
     * wrapping across fragment boundaries and stacking lines top-down: on each line
     * the first logical fragment hugs the right edge and each subsequent fragment is
     * placed to its left. Text fragments render in a box of their own width through
     * getTextCell() with forcedir 'R', keeping their internal glyph order and their
     * baked-in font and color. Inline images are placed as atomic boxes on the line.
     *
     * Returns ['out' => PDF code, 'endkey' => last consumed DOM key], or null to fall
     * back to the forward-cursor renderer: LTR, single fragment, mid-line start,
     * tables/links/PDF-UA, a single word or image wider than the line, or a run
     * taller than the remaining region with no way to continue (see $appendFragment).
     *
     * When the run overflows the current region and a per-page fragment sink is
     * available (addHTMLCell), the remaining right-to-left lines flow into the next
     * region/page: the lines that fit are emitted to the current page through
     * $appendFragment and the final region's lines are returned in 'out'.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param ?callable(string):void $appendFragment Per-page sink for the lines that
     *        fit before a region/page break; null disables region/page continuation.
     *
     * @return array{out: string, endkey: int}|null
     *
     * @throws \Throwable
     */
    protected function renderHTMLRtlInlineRun(
        array &$hrc,
        int $startKey,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
        ?callable $appendFragment = null,
    ): ?array {
        $availableWidth = $this->getHTMLRtlInlineRunWidth($hrc, $tpx, $tpw);
        if ($availableWidth <= 0.0) {
            return null;
        }

        $lineOriginX = $hrc['cellctx']['lineoriginx'];
        $run = $this->collectHTMLRtlInlineRun($hrc, $startKey);
        if ($run === null) {
            return null;
        }

        // Inline space already taken at the start of the first line (an inside list
        // marker), which shortens that line only.
        $firstLineInset = $hrc['cellctx']['firstlineinset'];

        $built = $this->buildHTMLRtlRunLines($hrc, $run['pieces'], $availableWidth, $firstLineInset);
        if ($built === null) {
            return null;
        }

        $hrc['cellctx']['firstlineinset'] = 0.0;

        $lines = $built['lines'];
        $lineascent = $built['ascent'];
        $lineAdvance = $built['advance'];
        $numLines = \count($lines);

        // A run taller than the space left in the current region flows into the
        // next region/page when there is a per-page fragment sink (addHTMLCell),
        // no fixed cell height, no open styled block buffer and a region or page
        // to advance to. Otherwise it falls back to the forward-cursor path.
        $runHeight = $numLines * $lineAdvance;
        $fitsInRegion = $runHeight <= ($this->getHTMLRemainingHeight($hrc, $tpy) + self::WIDTH_TOLERANCE);
        $canContinue =
            $appendFragment !== null
            && $hrc['cellctx']['maxheight'] <= 0.0
            && $hrc['blockbuf'] === []
            && $this->htmlCanAdvanceRegion();
        if (!$fitsInRegion && !$canContinue) {
            return null;
        }

        // Place each line right-to-left, stacking top-down: the first logical
        // fragment of a line hugs the right edge, each subsequent fragment to its
        // left; lines advance downward in logical (reading) order. When the run
        // overflows the region, the lines that fit are emitted to the current page
        // and the cursor breaks into the next region/page for the remainder.
        $lineRight = $lineOriginX + $availableWidth;
        $align = $this->getHTMLRtlRunAlign($hrc, $startKey);
        $out = '';
        $lastLineTop = $tpy;
        $prevSoftHyphen = $this->htmlRenderSoftHyphen;
        $this->htmlRenderSoftHyphen = true;
        try {
            $y = $tpy;
            $idx = 0;
            while ($idx < $numLines) {
                // How many of the remaining lines fit in the current region from $y?
                // At least one always renders so a single line taller than the region
                // makes progress instead of looping.
                $maxFit = (int) \floor(
                    ($this->getHTMLRemainingHeight($hrc, $y) + self::WIDTH_TOLERANCE) / $lineAdvance,
                );
                if ($maxFit < 1) {
                    $maxFit = 1;
                }

                $regionEnd = \min($numLines, $idx + $maxFit);
                for ($j = $idx; $j < $regionEnd; ++$j) {
                    $line = $lines[$j] ?? null;
                    if (!\is_array($line)) {
                        continue;
                    }

                    $lastLineTop = $y + (($j - $idx) * $lineAdvance);
                    // The first line starts left of the run's right edge by the inset.
                    $out .= $this->renderHTMLRtlRunLine(
                        $hrc,
                        $line,
                        $align,
                        $j === 0 ? $lineRight - $firstLineInset : $lineRight,
                        $j === 0 ? $availableWidth - $firstLineInset : $availableWidth,
                        $j < ($numLines - 1),
                        $lastLineTop,
                        $lineascent,
                        $lineAdvance,
                    );
                }

                $idx = $regionEnd;
                if ($idx >= $numLines || $appendFragment === null) {
                    // All lines placed, or (unreachable: overflow continuation requires
                    // a sink) no per-page sink to flush into.
                    break;
                }

                // More lines remain: flush this region's output onto the current page
                // ($canContinue guarantees a per-page sink) and break to the next
                // region/page. resetHTMLLineCursor (inside breakHTMLIfNeeded) moves the
                // origin, so re-derive the right edge for the (possibly resized) region.
                $breakY = $lastLineTop + $lineAdvance;
                $appendFragment($out);
                $out = '';
                $forceH = $this->getHTMLRemainingHeight($hrc, $breakY) + $lineAdvance + 1.0;
                $this->breakHTMLIfNeeded($hrc, $forceH, $tpx, $breakY, $tpw, $tph);
                $lineOriginX = $hrc['cellctx']['lineoriginx'];
                $availableWidth = $hrc['cellctx']['maxwidth'] > 0 ? $hrc['cellctx']['maxwidth'] : $tpw;
                $lineRight = $lineOriginX + $availableWidth;
                $y = $breakY;
                $lastLineTop = $breakY;
            }
        } finally {
            $this->htmlRenderSoftHyphen = $prevSoftHyphen;
        }

        // Leave the cursor at the last visual line of the final region, so the
        // following block/break flows below the run.
        $this->finishHTMLRtlInlineRun($hrc, $lastLineTop, $lineAdvance, $lineRight, $numLines > 1, $tpx, $tpy, $tpw);

        return ['out' => $out, 'endkey' => $run['endkey']];
    }

    /**
     * Returns the line width available to the right-to-left inline run engine, or 0
     * when the engine does not apply: tagged mode, tables, nested block cells, links,
     * or a cursor that is not at the line start.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param float $tpx Abscissa of the cursor.
     * @param float $tpw Width.
     */
    protected function getHTMLRtlInlineRunWidth(array &$hrc, float $tpx, float $tpw): float
    {
        // Engine guards: only a plain inline flow at a fresh line start, no tables,
        // nested block cells, links, or PDF/UA tagging (handled by later increments).
        if (
            $this->isTaggedMode()
            || $hrc['tablestack'] !== []
            || $hrc['bcellctx'] !== []
            || $this->getCurrentHTMLLink($hrc) !== ''
        ) {
            return 0.0;
        }

        $lineOriginX = $hrc['cellctx']['lineoriginx'];
        if ($tpx > ($lineOriginX + self::WIDTH_TOLERANCE)) {
            return 0.0; // mid-line interception is not supported yet
        }

        return $hrc['cellctx']['maxwidth'] > 0 ? $hrc['cellctx']['maxwidth'] : $tpw;
    }

    /**
     * Render one line of a right-to-left inline run, aligned in its line box and
     * justified with the word spacing that fills the box.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param array<int, THTMLRtlSegment> $line Logical-order line segments.
     * @param string $align Run alignment ('L', 'C', 'R' or 'J').
     * @param float $rowRight Right edge of the line box.
     * @param float $rowWidth Width of the line box.
     * @param bool $justify False for the last line of the run.
     * @param float $top Ordinate of the line top.
     * @param float $lineascent Line ascent.
     * @param float $lineAdvance Line advance.
     *
     * @throws \Throwable
     */
    protected function renderHTMLRtlRunLine(
        array &$hrc,
        array $line,
        string $align,
        float $rowRight,
        float $rowWidth,
        bool $justify,
        float $top,
        float $lineascent,
        float $lineAdvance,
    ): string {
        $natural = $align === 'R' ? 0.0 : $this->measureHTMLRtlLineWidth($hrc, $line);
        $placement = $this->getHTMLRtlLinePlacement($line, $align, $rowRight, $rowWidth, $natural, $justify);
        $lineLeft = $rowRight;
        $lineOut = $this->renderHTMLRtlLine(
            $hrc,
            $line,
            $placement['right'],
            $top,
            $lineascent,
            $lineAdvance,
            $placement['wordspacing'],
            $lineLeft,
        );
        $spread = $rowRight - $lineLeft - $natural;
        if (
            $placement['wordspacing'] > 0.0
            && $spread > self::WIDTH_TOLERANCE
            && \abs($rowRight - $lineLeft - $rowWidth) > self::WIDTH_TOLERANCE
        ) {
            // The width grows linearly with the word spacing: correct it by
            // the number of spaces that received it.
            $lineOut = $this->renderHTMLRtlLine(
                $hrc,
                $line,
                $placement['right'],
                $top,
                $lineascent,
                $lineAdvance,
                ($rowWidth - $natural) / ($spread / $placement['wordspacing']),
            );
        }

        return $lineOut;
    }

    /**
     * Leave the cursor at the last line of a right-to-left inline run and update the
     * line metrics.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param float $lastLineTop Ordinate of the last line top.
     * @param float $lineAdvance Line advance.
     * @param float $lineRight Right edge of the last line box.
     * @param bool $wrapped True when the run has more than one line.
     * @param float $tpx Abscissa of the cursor.
     * @param float $tpy Ordinate of the cursor.
     * @param float $tpw Width.
     *
     * @throws \Throwable
     */
    protected function finishHTMLRtlInlineRun(
        array &$hrc,
        float $lastLineTop,
        float $lineAdvance,
        float $lineRight,
        bool $wrapped,
        float &$tpx,
        float &$tpy,
        float &$tpw,
    ): void {
        $this->updateHTMLLineAdvance($hrc, $lineAdvance);
        $linebottom = $lastLineTop + $lineAdvance;
        if ($hrc['cellctx']['linebottom'] <= 0 || $linebottom > $hrc['cellctx']['linebottom']) {
            $hrc['cellctx']['linebottom'] = $linebottom;
        }

        $tpy = $lastLineTop;
        $tpx = $lineRight;
        if ($hrc['cellctx']['maxwidth'] > 0) {
            $tpw = \max(0.0, $hrc['cellctx']['maxwidth'] - ($tpx - $hrc['cellctx']['originx']));
        }

        $hrc['cellctx']['linewrapped'] = $wrapped;
    }

    /**
     * Returns the width (user units) of a right-to-left line placed by
     * renderHTMLRtlLine() without word spacing: from its right edge to the left end of
     * the glyphs of its last text fragment.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param array<int, THTMLRtlSegment> $segments Logical-order line segments.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function measureHTMLRtlLineWidth(array &$hrc, array $segments): float
    {
        $groups = $this->groupHTMLRtlLineSegments($segments);
        $width = 0.0;
        $inkWidth = 0.0;
        foreach ($groups as $group) {
            if ($group['image'] || \trim($group['text']) === '') {
                $width += \max(0.0, $group['width']);
                continue;
            }

            $this->getHTMLFontMetric($hrc, $group['key']);
            $leadm = [];
            $lead = \preg_match('/^ +/u', $group['text'], $leadm) === 1 ? $leadm[0] ?? '' : '';
            $body = \substr($group['text'], \strlen($lead));
            $width += ($lead !== '' ? $this->getStringWidth($lead) : 0.0) + $this->getStringWidth($body);
            $inkWidth = $width - $this->getHTMLRtlVisualLeftSpaceWidth($body);
        }

        return $inkWidth;
    }

    /**
     * Returns the width (user units) of the spaces drawn at the left end of a text
     * rendered right-to-left, in the current font.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function getHTMLRtlVisualLeftSpaceWidth(string $text): float
    {
        $ordarr = [];
        $dim = self::DIM_DEFAULT;
        $baseRtl = false;
        $bidi = self::BIDI_NONE;
        $this->prepareText($text, $ordarr, $dim, 'R', $baseRtl, $bidi);
        $spaces = 0;
        $invisible = self::INVISIBLE_ORD;
        foreach ($this->reorderOrdArr($ordarr, $bidi) as $ord) {
            if (isset($invisible[$ord])) {
                continue;
            }

            if ($ord !== UnicodeConstant::SPACE) {
                break;
            }

            ++$spaces;
        }

        return $spaces > 0 ? $this->getStringWidth(\str_repeat(' ', $spaces)) : 0.0;
    }

    /**
     * Returns the text alignment of a right-to-left inline run: the CSS text-align of
     * its first node ('L', 'C', 'R' or 'J'), right when it is not set.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     */
    protected function getHTMLRtlRunAlign(array &$hrc, int $startKey): string
    {
        $align = \strtoupper((string) ($this->getHTMLDOMNode($hrc['dom'], $startKey)['align'] ?? ''));

        return \in_array($align, ['L', 'C', 'J'], true) ? $align : 'R';
    }

    /**
     * Returns the right edge and the word spacing of a right-to-left line for the run
     * alignment: 'C' and 'L' move the line left by half or all of its free width, 'J'
     * spreads the free width over the spaces of every line but the last one.
     *
     * @param array<int, THTMLRtlSegment> $segments Line segments.
     * @param string $align     Run alignment ('L', 'C', 'R' or 'J').
     * @param float  $right     Right edge of the line box.
     * @param float  $width     Width of the line box.
     * @param float  $lineWidth Width of the line placed at the right edge.
     * @param bool   $justify   False for the last line of the run.
     *
     * @return array{right: float, wordspacing: float}
     */
    protected function getHTMLRtlLinePlacement(
        array $segments,
        string $align,
        float $right,
        float $width,
        float $lineWidth,
        bool $justify,
    ): array {
        $text = '';
        foreach ($segments as $segment) {
            if ($segment['image']) {
                continue;
            }

            $text .= $segment['text'];
        }

        // The spaces at the end of the line (its left end) are not spread.
        $spaces = \substr_count(\rtrim($text, ' '), ' ');

        $free = \max(0.0, $width - $lineWidth);

        return match ($align) {
            'C' => ['right' => $right - ($free / 2.0), 'wordspacing' => 0.0],
            'L' => ['right' => $right - $free, 'wordspacing' => 0.0],
            'J' => ['right' => $right, 'wordspacing' => $justify && $spaces > 0 ? $free / $spaces : 0.0],
            default => ['right' => $right, 'wordspacing' => 0.0],
        };
    }

    /**
     * Render one right-to-left visual line of a collected RTL inline run, returning
     * its PDF code. Segments are grouped per fragment (groupHTMLRtlLineSegments) so
     * each fragment renders through a single getTextCell (keeping its internal Bidi
     * context), and placed right-to-left: the first logical fragment hugs the line's
     * right edge ($lineRight) and the cursor advances leftward. Inline images are
     * placed as atomic boxes; whitespace-only groups advance the cursor without
     * drawing. See renderHTMLRtlInlineRun().
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param array<int, THTMLRtlSegment> $segments Logical-order line segments.
     * @param float $wordSpacing Word spacing added to each space (justified line).
     * @param float $lineLeft    Set to the left edge reached by the line.
     *
     * @throws \Throwable
     */
    protected function renderHTMLRtlLine(
        array &$hrc,
        array $segments,
        float $lineRight,
        float $lineTop,
        float $lineascent,
        float $lineAdvance,
        float $wordSpacing = 0.0,
        float &$lineLeft = 0.0,
    ): string {
        $out = '';
        $cursor = $lineRight;

        // Regroup consecutive segments from the same fragment so each fragment
        // renders through a single getTextCell, keeping its internal Bidi context
        // (bracket pairing, neutral resolution) while still allowing wraps between
        // fragments.
        $groups = $this->groupHTMLRtlLineSegments($segments);
        // The last text group ends the line at its left: its trailing spaces are
        // not part of the line width.
        $lastText = -1;
        foreach ($groups as $gidx => $group) {
            if ($group['image'] || \trim($group['text']) === '') {
                continue;
            }

            $lastText = $gidx;
        }

        $lineLeft = $cursor;
        foreach ($groups as $gidx => $group) {
            if ($group['image']) {
                $out .= $this->renderHTMLRtlLineImage($hrc, $group, $lineTop, $lineascent, $lineAdvance, $cursor);
                continue;
            }

            $groupText = $group['text'];
            if (\trim($groupText) === '') {
                // A whitespace-only group advances the cursor but draws nothing.
                $spacing = $gidx < $lastText ? $wordSpacing * \substr_count($groupText, ' ') : 0.0;
                $cursor -= $group['width'] + $spacing;
                continue;
            }

            $out .= $this->renderHTMLRtlLineText(
                $hrc,
                $group,
                $gidx === $lastText,
                $lineTop,
                $lineascent,
                $wordSpacing,
                $cursor,
                $lineLeft,
            );
        }

        if ($lastText < 0) {
            $lineLeft = $cursor;
        }

        return $out;
    }

    /**
     * Render an inline image box of a right-to-left line: its right edge sits at the
     * cursor, which then advances leftward by the box width.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param THTMLRtlSegment $group Image segment.
     * @param float $lineTop Ordinate of the line top.
     * @param float $lineascent Line ascent.
     * @param float $lineAdvance Line advance.
     * @param float $cursor Abscissa of the cursor.
     *
     * @throws \Throwable
     */
    protected function renderHTMLRtlLineImage(
        array &$hrc,
        array $group,
        float $lineTop,
        float $lineascent,
        float $lineAdvance,
        float &$cursor,
    ): string {
        $out = '';
        // Image box on the RTL line: its right edge sits at the cursor and the
        // cursor then advances leftward by the box width. Vertically it is
        // bottom-aligned to the line baseline (lineTop + lineascent) by
        // default, or top/middle.
        $imgWidth = $group['width'];
        if ($imgWidth <= 0.0) {
            return '';
        }

        $imgHeight = $group['height'];
        $imagex = $cursor - $imgWidth;
        if ($cursor > 0.0) {
            $imagey = match ($group['valign']) {
                'top' => $lineTop,
                'middle' => $lineTop + (($lineAdvance - $imgHeight) / 2.0),
                default => $lineTop + $lineascent - $imgHeight,
            };
            $imagey += $this->getHTMLBaselineOffset($hrc, $group['key']);
            try {
                $out = $this->buildHTMLImageXObject($group['src'], $imagex, $imagey, $imgWidth, $imgHeight);
                $cursor = $imagex;
            } catch (\Throwable) {
                // Broken image source: draw the image alt text in the reserved
                // slot and advance the cursor by the alt's extent, or by the
                // box width when there is no alt text.
                $fallback = $this->renderHTMLRtlImageAlt(
                    $hrc,
                    $group['key'],
                    $cursor,
                    $lineTop + $this->getHTMLBaselineOffset($hrc, $group['key']),
                    $imagex,
                );
                $out = $fallback['out'];
                $cursor = $fallback['cursor'];
            }
        } else {
            $cursor = $imagex;
        }

        return $out;
    }

    /**
     * Render a text fragment of a right-to-left line that ends at the cursor, and
     * advance the cursor to its left edge.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param THTMLRtlSegment $group Text segment.
     * @param bool $isLast True for the last text fragment of the line.
     * @param float $lineTop Ordinate of the line top.
     * @param float $lineascent Line ascent.
     * @param float $wordSpacing Word spacing added to each space (justified line).
     * @param float $cursor Abscissa of the cursor.
     * @param float $lineLeft Set to the left edge reached by the line for the last fragment.
     *
     * @throws \Throwable
     */
    protected function renderHTMLRtlLineText(
        array &$hrc,
        array $group,
        bool $isLast,
        float $lineTop,
        float $lineascent,
        float $wordSpacing,
        float &$cursor,
        float &$lineLeft,
    ): string {
        $groupText = $group['text'];
        $key = $group['key'];
        $node = $this->getHTMLDOMNode($hrc['dom'], $key);
        if (!\is_array($node)) {
            return '';
        }

        $this->getHTMLFontMetric($hrc, $key);
        $renderY = $lineTop + ($lineascent - $group['ascent']);
        $renderY += $this->getHTMLBaselineOffset($hrc, $key);

        // getTextCell drops a fragment's leading collapsible space and keeps its
        // trailing one. Reserve the leading space as an explicit cursor gap to
        // preserve the inter-fragment spacing. The fragment is still rendered
        // whole, keeping its internal Bidi context.
        $leadm = [];
        $lead = \preg_match('/^ +/u', $groupText, $leadm) === 1 ? $leadm[0] ?? '' : '';
        if ($lead !== '') {
            $cursor -= $this->getStringWidth($lead) + ($wordSpacing * \strlen($lead));
        }

        if ($cursor <= 0.0) {
            return '';
        }

        if ($wordSpacing > 0.0) {
            // A justified line: the fragment fills a box widened by the word
            // spacing of its spaces, which ends at the cursor.
            $out = $this->renderHTMLRtlJustifiedText(
                $hrc,
                $key,
                $node,
                \substr($groupText, \strlen($lead)),
                $isLast,
                $renderY,
                $wordSpacing,
                $cursor,
            );
            $lineLeft = $isLast ? $cursor : $lineLeft;
            return $out;
        }

        // Render the fragment, without the leading space already reserved,
        // right-aligned in a box spanning from the page left edge (x = 0) to the
        // cursor. The box is wider than any fragment that fits on the line, so
        // getTextCell never wraps. The cursor then advances by the rendered left
        // edge taken from the bbox.
        $style = $node['fontstyle'];
        $strokeWidth = $node['stroke'];
        $textout = $this->getTextCell(
            \substr($groupText, \strlen($lead)),
            0.0,
            $renderY,
            $cursor,
            0,
            0,
            0,
            'T',
            'R',
            static::ZEROCELL,
            [],
            $strokeWidth,
            0,
            0,
            0,
            true,
            $node['fill'],
            $strokeWidth > 0,
            \str_contains($style, 'U'),
            \str_contains($style, 'D'),
            \str_contains($style, 'O'),
            $node['clip'],
            false,
            'R',
        );
        $out = $this->getHTMLTextPrefix($hrc, $key) . $textout;
        $bbox = $this->getLastBBox();
        $cursor = $bbox['x'];
        if ($isLast) {
            $lineLeft = $cursor + $this->getHTMLRtlVisualLeftSpaceWidth(\substr($groupText, \strlen($lead)));
        }

        return $out;
    }

    /**
     * Render a text fragment of a justified right-to-left line in a box widened by the
     * word spacing of its spaces, which ends at the cursor, and advance the cursor.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     * @param THTMLAttrib $node Text node.
     * @param string $body Fragment text without the leading spaces.
     * @param bool $isLast True for the last text fragment of the line.
     * @param float $renderY Ordinate of the text box.
     * @param float $wordSpacing Word spacing added to each space.
     * @param float $cursor Abscissa of the cursor.
     *
     * @throws \Throwable
     */
    protected function renderHTMLRtlJustifiedText(
        array &$hrc,
        int $key,
        array $node,
        string $body,
        bool $isLast,
        float $renderY,
        float $wordSpacing,
        float &$cursor,
    ): string {
        if ($isLast) {
            $body = \rtrim($body, ' ');
        }

        $boxWidth = $this->getStringWidth($body) + ($wordSpacing * \substr_count($body, ' '));
        $style = $node['fontstyle'];
        $strokeWidth = $node['stroke'];
        $out =
            $this->getHTMLTextPrefix($hrc, $key)
            . $this->getTextCell(
                $body,
                $cursor - $boxWidth,
                $renderY,
                $boxWidth + self::WIDTH_TOLERANCE,
                0,
                0,
                0,
                'T',
                'L',
                static::ZEROCELL,
                [],
                $strokeWidth,
                $wordSpacing,
                0,
                0,
                true,
                $node['fill'],
                $strokeWidth > 0,
                \str_contains($style, 'U'),
                \str_contains($style, 'D'),
                \str_contains($style, 'O'),
                $node['clip'],
                false,
                'R',
            );
        $cursor -= $boxWidth;

        return $out;
    }

    /**
     * Render the alt text of an inline image as a right-to-left fallback fragment,
     * used when the image source cannot be drawn. The text is right-aligned so it
     * ends at the image box's right edge ($boxRight) and grows leftward.
     *
     * Returns the emitted PDF code and the resulting (leftward) cursor: the alt
     * text's actual left edge when something was drawn, otherwise $fallbackCursor
     * (the bare image-box advance, used when there is no alt text).
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int   $key            <img> DOM array key.
     * @param float $boxRight        Right edge of the reserved image box (cursor position).
     * @param float $renderY         Top ordinate of the line.
     * @param float $fallbackCursor  Cursor to keep when no alt text is drawn.
     *
     * @return array{out: string, cursor: float}
     *
     * @throws \Throwable
     */
    protected function renderHTMLRtlImageAlt(
        array &$hrc,
        int $key,
        float $boxRight,
        float $renderY,
        float $fallbackCursor,
    ): array {
        if ($boxRight <= 0.0) {
            return ['out' => '', 'cursor' => $fallbackCursor];
        }

        $node = $this->getHTMLDOMNode($hrc['dom'], $key);
        if (!\is_array($node)) {
            return ['out' => '', 'cursor' => $fallbackCursor];
        }

        $attr = $node['attribute'];
        $alt = isset($attr['alt']) && \is_string($attr['alt']) ? $attr['alt'] : '[img]';
        if (\trim($alt) === '') {
            return ['out' => '', 'cursor' => $fallbackCursor];
        }

        $this->getHTMLFontMetric($hrc, $key);
        $textout = $this->getTextCell(
            $alt,
            0.0,
            $renderY,
            $boxRight,
            0,
            0,
            0,
            'T',
            'R',
            static::ZEROCELL,
            [],
            0.0,
            0,
            0,
            0,
            true,
            $node['fill'],
            false,
            false,
            false,
            false,
            $node['clip'],
            false,
            'R',
        );

        return ['out' => $this->getHTMLTextPrefix($hrc, $key) . $textout, 'cursor' => $this->getLastBBox()['x']];
    }

    /**
     * Merge consecutive text segments belonging to the same fragment (DOM key) into
     * single placement groups, concatenating their text and summing their widths, so
     * the fragment renders through one getTextCell with its Bidi context intact. An
     * image segment is always kept standalone (never merged), so it renders as its
     * own atomic box on the line.
     *
     * @param array<int, THTMLRtlSegment> $segments
     *
     * @return array<int, THTMLRtlSegment>
     */
    protected function groupHTMLRtlLineSegments(array $segments): array
    {
        /** @var array<int, THTMLRtlSegment> $groups */
        $groups = [];
        /** @var THTMLRtlSegment|null $cur */
        $cur = null;
        foreach ($segments as $segment) {
            $isImage = $segment['image'];
            if ($cur !== null && !$isImage && !$cur['image'] && $segment['key'] === $cur['key']) {
                $cur['text'] .= $segment['text'];
                $cur['width'] += $segment['width'];
                if ($segment['ascent'] > $cur['ascent']) {
                    $cur['ascent'] = $segment['ascent'];
                }

                continue;
            }

            if ($cur !== null) {
                $groups[] = $cur;
            }

            $cur = $segment;
        }

        if ($cur !== null) {
            $groups[] = $cur;
        }

        return $groups;
    }

    /**
     * Break a collected RTL inline run into visual lines for right-to-left layout.
     *
     * Each text piece is tokenized (under its own baked-in font) into alternating
     * word / whitespace tokens, with the run's logical ends trimmed of collapsible
     * whitespace. A "word" is a maximal run of consecutive non-space tokens, which
     * may span fragment boundaries (for example an Arabic run immediately followed
     * by a Latin span, "الـ" + "PDF"); whitespace tokens are the break
     * opportunities. An image piece is an atomic, unbreakable word token whose width
     * is its rendered box width. The greedy fill returns the lines top-to-bottom in
     * logical (reading) order, each a list of placement segments in logical order.
     * Returns null when there are fewer than two pieces, when a single word or
     * image is wider than the line, or when the run has no measurable content.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param array<int, THTMLRtlPiece> $pieces Logical run pieces.
     * @param float $availableWidth Line width.
     * @param float $firstLineInset Inline space reserved at the start of the first line.
     *
     * @return array{
     *     lines: array<int, array<int, THTMLRtlSegment>>,
     *     ascent: float,
     *     advance: float
     * }|null
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function buildHTMLRtlRunLines(
        array &$hrc,
        array $pieces,
        float $availableWidth,
        float $firstLineInset = 0.0,
    ): ?array {
        if ($availableWidth <= 0.0) {
            return null;
        }

        $tokenized = $this->tokenizeHTMLRtlRunPieces($hrc, $pieces);
        if ($tokenized === null) {
            return null;
        }

        [$tokens, $maxAscent, $maxAdvance, $pieceCount] = $tokenized;
        if ($pieceCount < 2 || $tokens === [] || $maxAdvance <= 0.0) {
            return null;
        }

        $lines = $this->fillHTMLRtlRunLines($this->groupHTMLRtlRunTokens($tokens), $availableWidth, $firstLineInset);
        if ($lines === null || $lines === []) {
            return null;
        }

        return ['lines' => $lines, 'ascent' => $maxAscent, 'advance' => $maxAdvance];
    }

    /**
     * Tokenize the pieces of a right-to-left run into word, whitespace and image
     * tokens measured under the font of each piece, with the run ends trimmed of
     * collapsible whitespace.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param array<int, THTMLRtlPiece> $pieces Logical run pieces.
     *
     * @return array{0: array<int, THTMLRtlToken>, 1: float, 2: float, 3: int}|null
     *         Tokens, line ascent, line advance and number of non-empty pieces, or
     *         null when a piece cannot be split.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function tokenizeHTMLRtlRunPieces(array &$hrc, array $pieces): ?array
    {
        $count = \count($pieces);

        // Tokenize each piece into word / whitespace tokens measured under its font.
        /** @var array<int, THTMLRtlToken> $tokens */
        $tokens = [];
        $maxAscent = 0.0;
        $maxAdvance = 0.0;
        $pieceCount = 0;
        foreach ($pieces as $idx => $piece) {
            if ($piece['image']) {
                // An image is one atomic, unbreakable word token. It contributes its
                // height to both the line ascent (bottom edge aligns to the baseline)
                // and the line advance (so a tall image grows the line height).
                ++$pieceCount;
                $imgHeight = $piece['height'];
                if ($imgHeight > $maxAscent) {
                    $maxAscent = $imgHeight;
                }

                if ($imgHeight > $maxAdvance) {
                    $maxAdvance = $imgHeight;
                }

                $tokens[] = [
                    'key' => $piece['key'],
                    'text' => '',
                    'width' => $piece['width'],
                    'ascent' => $imgHeight,
                    'space' => false,
                    'image' => true,
                    'height' => $imgHeight,
                    'valign' => $piece['valign'],
                    'src' => $piece['src'],
                ];
                continue;
            }

            $text = $piece['text'];
            if ($idx === 0) {
                $text = \ltrim($text);
            }

            if ($idx === ($count - 1)) {
                $text = \rtrim($text);
            }

            if ($text === '') {
                continue;
            }

            ++$pieceCount;
            $key = $piece['key'];
            $this->getHTMLFontMetric($hrc, $key);
            $curfont = $this->font->getCurrentFont();
            $ascent = $this->toUnit($curfont['ascent']);
            $advance = $this->getHTMLLineAdvance($hrc, $key);
            if ($ascent > $maxAscent) {
                $maxAscent = $ascent;
            }

            if ($advance > $maxAdvance) {
                $maxAdvance = $advance;
            }

            $parts = \preg_split('/( +)/u', $text, -1, \PREG_SPLIT_DELIM_CAPTURE | \PREG_SPLIT_NO_EMPTY);
            if ($parts === false) {
                return null;
            }

            foreach ($parts as $part) {
                $tokens[] = [
                    'key' => $key,
                    'text' => $part,
                    'width' => $this->getStringWidth($part),
                    'ascent' => $ascent,
                    'space' => \trim($part) === '',
                    'image' => false,
                    'height' => 0.0,
                    'valign' => '',
                    'src' => '',
                ];
            }
        }

        return [$tokens, $maxAscent, $maxAdvance, $pieceCount];
    }

    /**
     * Group the tokens of a right-to-left run into word and space units.
     *
     * @param non-empty-array<int, THTMLRtlToken> $tokens Run tokens.
     *
     * @return array<int, THTMLRtlUnit>
     */
    protected function groupHTMLRtlRunTokens(array $tokens): array
    {
        // Group the tokens into units: a "word" (maximal run of non-space tokens,
        // possibly spanning fragments) or a "space" (maximal run of space tokens).
        // An image token is non-space, so it joins an adjacent word with no
        // intervening space (no break opportunity), exactly like glued text.
        /** @var array<int, THTMLRtlUnit> $units */
        $units = [];
        $curParts = [];
        $curWidth = 0.0;
        $curSpace = false;
        $curOpen = false;
        foreach ($tokens as $token) {
            $isSpace = $token['space'];
            if ($curOpen && $isSpace !== $curSpace) {
                $units[] = ['space' => $curSpace, 'width' => $curWidth, 'parts' => $curParts];
                $curParts = [];
                $curWidth = 0.0;
            }

            $curOpen = true;
            $curSpace = $isSpace;
            $curParts[] = [
                'key' => $token['key'],
                'text' => $token['text'],
                'width' => $token['width'],
                'ascent' => $token['ascent'],
                'image' => $token['image'],
                'height' => $token['height'],
                'valign' => $token['valign'],
                'src' => $token['src'],
            ];
            $curWidth += $token['width'];
        }

        // $tokens is non-empty, so a final unit is always pending.
        $units[] = ['space' => $curSpace, 'width' => $curWidth, 'parts' => $curParts];

        return $units;
    }

    /**
     * Fill the word and space units of a right-to-left run into lines. Returns the
     * lines in logical order, or null when a word is wider than the line.
     *
     * @param array<int, THTMLRtlUnit> $units Run units.
     * @param float $availableWidth Line width.
     * @param float $firstLineInset Inline space reserved at the start of the first line.
     *
     * @return array<int, array<int, THTMLRtlSegment>>|null
     */
    protected function fillHTMLRtlRunLines(array $units, float $availableWidth, float $firstLineInset): ?array
    {
        $tolerance = $availableWidth + self::WIDTH_TOLERANCE;
        // The inset is inline space already taken on the first line, so only that
        // line is measured against the shortened width.
        $firstTolerance = \max(0.0, $availableWidth - $firstLineInset) + self::WIDTH_TOLERANCE;

        // Greedy fill: a deferred space joins the next word or is dropped at a break.
        /** @var array<int, array<int, THTMLRtlSegment>> $lines */
        $lines = [];
        /** @var array<int, THTMLRtlSegment> $line */
        $line = [];
        $lineWidth = 0.0;
        /** @var array<int, THTMLRtlSegment> $pendingSpace */
        $pendingSpace = [];
        $pendingSpaceWidth = 0.0;
        foreach ($units as $unit) {
            if ($unit['space']) {
                $pendingSpace = $unit['parts'];
                $pendingSpaceWidth = $unit['width'];
                continue;
            }

            $wordWidth = $unit['width'];
            if ($wordWidth > $tolerance) {
                // A single word wider than the line needs word-/char-breaking; defer
                // the whole run to the forward-cursor path.
                return null;
            }

            $projected = $lineWidth + ($line === [] ? 0.0 : $pendingSpaceWidth) + $wordWidth;
            $linetolerance = $lines === [] ? $firstTolerance : $tolerance;
            if ($line !== [] && $projected > $linetolerance) {
                // Break: the deferred space sits at the line end and is dropped.
                $lines[] = $line;
                $line = $unit['parts'];
                $lineWidth = $wordWidth;
            } else {
                if ($line !== [] && $pendingSpace !== []) {
                    foreach ($pendingSpace as $space) {
                        $line[] = $space;
                    }

                    $lineWidth += $pendingSpaceWidth;
                }

                foreach ($unit['parts'] as $wpart) {
                    $line[] = $wpart;
                }

                $lineWidth += $wordWidth;
            }

            $pendingSpace = [];
            $pendingSpaceWidth = 0.0;
        }

        if ($line !== []) {
            $lines[] = $line;
        }

        return $lines;
    }
}
