<?php

declare(strict_types=1);

/**
 * InlineBox.php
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

/**
 * Com\Tecnick\Pdf\HTML\InlineBox
 *
 * Box model of decorated inline elements: the element that decorates a text
 * fragment, the start and end edges of its box, and the slices painted per line.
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
 * @phpstan-import-type THTMLBorderRadius from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLRadii from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type TBBox from \Com\Tecnick\Pdf\Base
 */
trait InlineBox
{
    /**
     * Tags of inline content that is not text.
     *
     * @var array<int, string>
     */
    protected const HTML_INLINE_CONTENT_TAGS = ['br', 'button', 'img', 'input', 'select', 'textarea'];

    /**
     * Return the DOM key of the nearest inline element, starting at $key and walking up
     * through inline ancestors, that has its own background, padding or border.
     * Returns -1 when a non-inline element is reached first.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM key of the parent element of a text node.
     */
    protected function getHTMLInlineDecorationOwner(array &$hrc, int $key): int
    {
        while ($key >= 0) {
            $node = $this->getHTMLDOMNode($hrc['dom'], $key);
            if (
                $node === null
                || !$node['tag']
                || !$node['opening']
                || \strtolower(\trim($node['display'])) !== 'inline'
            ) {
                return -1;
            }

            $parent = $node['parent'] === $key ? null : $this->getHTMLDOMNode($hrc['dom'], $node['parent']);
            if ($this->hasHTMLInlineOwnDecoration($node, $parent)) {
                return $key;
            }

            if ($parent === null) {
                return -1;
            }

            $key = $node['parent'];
        }

        return -1;
    }

    /**
     * Returns true when an element has a background, padding or border that is not
     * inherited from its parent element.
     *
     * @param THTMLAttrib  $node   Element.
     * @param ?THTMLAttrib $parent Parent element.
     */
    protected function hasHTMLInlineOwnDecoration(array $node, ?array $parent): bool
    {
        $bgcolor = \is_string($node['bgcolor']) ? $node['bgcolor'] : '';
        $padding = $this->getHTMLInlinePadding($node);
        $parentPadding = $parent === null
            ? ['T' => 0.0, 'R' => 0.0, 'B' => 0.0, 'L' => 0.0]
            : $this->getHTMLInlinePadding($parent);
        $hasPadding = false;
        $hasOwnPadding = false;
        foreach ($padding as $side => $value) {
            if ($value <= 0.0) {
                continue;
            }

            $hasPadding = true;
            if ($value > ($parentPadding[$side] + self::WIDTH_TOLERANCE)) {
                $hasOwnPadding = true;
            }
        }

        if ($bgcolor === '' && !$hasPadding && $node['border'] === []) {
            return false;
        }

        $hasOwnBg = $parent === null || $parent['bgcolor'] === '' || $parent['bgcolor'] !== $node['bgcolor'];

        return $hasOwnBg || $hasOwnPadding || $this->hasHTMLInlineOwnBorder($node, $parent);
    }

    /**
     * Returns true when an element has a border that is not inherited from its parent.
     *
     * @param THTMLAttrib  $node   Element.
     * @param ?THTMLAttrib $parent Parent element.
     */
    protected function hasHTMLInlineOwnBorder(array $node, ?array $parent): bool
    {
        if ($node['border'] === []) {
            return false;
        }

        return $parent === null || $parent['border'] === [] || $parent['border'] !== $node['border'];
    }

    /**
     * Return the padding of an element by side.
     *
     * @param THTMLAttrib $node Element.
     *
     * @return array{T: float, R: float, B: float, L: float}
     */
    protected function getHTMLInlinePadding(array $node): array
    {
        $padding = $node['padding'];

        return [
            'T' => $padding['T'] ?? 0.0,
            'R' => $padding['R'] ?? 0.0,
            'B' => $padding['B'] ?? 0.0,
            'L' => $padding['L'] ?? 0.0,
        ];
    }

    /**
     * Return whether a text fragment starts the box of its decoration owner (first
     * fragment) and whether it ends it (last fragment: the rest of its text node is not
     * pending, and no content follows it before the closing tag of the owner).
     * A fragment without owner is a whole box.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM key of the text node.
     * @param int $owner DOM key of the decoration owner, or -1.
     * @param ?string $lineBoxTail Text of the node left for the next line, or null.
     *
     * @return array{start: bool, end: bool}
     */
    protected function getHTMLInlineFragmentEdges(array &$hrc, int $key, int $owner, ?string $lineBoxTail): array
    {
        if ($owner < 0) {
            return ['start' => true, 'end' => true];
        }

        $start = !($hrc['inlinebox'][$owner]['started'] ?? false);
        if ($lineBoxTail !== null || $this->htmlTextHeadDepth > 0) {
            return ['start' => $start, 'end' => false];
        }

        $ownerElm = $this->getHTMLDOMNode($hrc['dom'], $owner);
        $closekey = $ownerElm['closekey'] ?? $owner;

        return ['start' => $start, 'end' => !$this->hasHTMLInlineContentBefore($hrc, $key + 1, $closekey)];
    }

    /**
     * Returns true when a DOM range holds content that is rendered: non-blank text,
     * inline images, line breaks, form controls, or generated content of a nested element.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $from First DOM key of the range.
     * @param int $to DOM key after the range.
     */
    protected function hasHTMLInlineContentBefore(array &$hrc, int $from, int $to): bool
    {
        $numel = \count($hrc['dom']);
        for ($idx = $from; $idx < $to; ++$idx) {
            $node = $this->getHTMLDOMNode($hrc['dom'], $idx);
            if ($node === null) {
                continue;
            }

            if (!$node['tag']) {
                if (\trim($node['value']) !== '') {
                    return true;
                }

                continue;
            }

            if (!$node['opening']) {
                $open = $this->getHTMLDOMNode($hrc['dom'], $node['parent']);
                if ($open !== null && isset($open['attribute']['pseudo-after-style'])) {
                    return true;
                }

                continue;
            }

            if ($node['hide']) {
                $idx = $this->getHTMLHiddenNodeEnd($hrc['dom'], $idx, $numel, $node['self']) - 1;
                continue;
            }

            if (
                \in_array($node['value'], self::HTML_INLINE_CONTENT_TAGS, true)
                || isset($node['attribute']['pseudo-before-style'])
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Return the widths of the start and end edges of an inline element box: the
     * padding plus the own border width on each side. The start edge is the left
     * one, or the right one for right-to-left text. Decorated inline elements and
     * inline-block spans have edges; an inline-block span with a width has no end
     * edge. Void or replaced elements and unclosed elements have no edges.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM key of the opening tag.
     *
     * @return array{start: float, end: float}
     */
    protected function getHTMLInlineEdgeWidths(array &$hrc, int $key): array
    {
        $none = ['start' => 0.0, 'end' => 0.0];
        $node = $this->getHTMLDOMNode($hrc['dom'], $key);
        if (
            $node === null
            || !$node['tag']
            || !$node['opening']
            || $node['self']
            || ($node['closekey'] ?? $key) <= $key
            || \in_array($node['value'], self::HTML_INLINE_CONTENT_TAGS, true)
        ) {
            return $none;
        }

        $display = \strtolower(\trim($node['display']));
        $inlineBlockSpan = $display === 'inline-block' && $node['value'] === 'span';
        if ($display !== 'inline' && !$inlineBlockSpan) {
            return $none;
        }

        $padding = $this->getHTMLInlinePadding($node);
        if ($padding['L'] <= 0.0 && $padding['R'] <= 0.0 && !isset($node['border']['LTRB'])) {
            return $none;
        }

        $parent = $node['parent'] === $key ? null : $this->getHTMLDOMNode($hrc['dom'], $node['parent']);
        if (!$this->hasHTMLInlineOwnDecoration($node, $parent)) {
            return $none;
        }

        $border = 0.0;
        if (isset($node['border']['LTRB']) && $this->hasHTMLInlineOwnBorder($node, $parent)) {
            $border = \max(0.0, $node['border']['LTRB']['lineWidth']);
        }

        $left = $padding['L'] + $border;
        $right = $padding['R'] + $border;
        $edges = $node['dir'] === 'rtl' ? ['start' => $right, 'end' => $left] : ['start' => $left, 'end' => $right];
        if ($inlineBlockSpan && $node['width'] > 0.0) {
            // The minimum width of the inline-block box places the content after it.
            $edges['end'] = 0.0;
        }

        return $edges;
    }

    /**
     * Return the inline width of a tag node: the start edge of a decorated inline
     * element at its opening tag, its end edge at its closing tag.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM key of the tag node.
     * @param THTMLAttrib $node Tag node.
     */
    protected function getHTMLInlineTagEdge(array &$hrc, int $key, array $node): float
    {
        if ($node['opening']) {
            return $this->getHTMLInlineEdgeWidths($hrc, $key)['start'];
        }

        return $this->getHTMLInlineEdgeWidths($hrc, $node['parent'])['end'];
    }

    /**
     * Reset the box state of an element at its opening tag. The start edge of a
     * decorated inline element is left pending for the next rendered fragment.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM key of the opening tag.
     */
    protected function openHTMLInlineBox(array &$hrc, int $key): void
    {
        unset($hrc['inlinebox'][$key]);
        $edges = $this->getHTMLInlineEdgeWidths($hrc, $key);
        if ($edges['start'] <= 0.0 && $edges['end'] <= 0.0) {
            return;
        }

        $hrc['inlinebox'][$key] = ['started' => false, 'pending' => $edges['start']];
    }

    /**
     * Return the width of the start edges still pending before the next fragment.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     */
    protected function getHTMLInlinePendingStart(array $hrc): float
    {
        $pending = 0.0;
        foreach ($hrc['inlinebox'] ?? [] as $box) {
            if ($box['started']) {
                continue;
            }

            $pending += $box['pending'];
        }

        return $pending;
    }

    /**
     * Record that a fragment was rendered: its decoration owner and every element
     * with a pending start edge are started.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $owner DOM key of the decoration owner, or -1.
     */
    protected function startHTMLInlineBoxes(array &$hrc, int $owner): void
    {
        foreach ($hrc['inlinebox'] ?? [] as $boxkey => $box) {
            if ($box['started']) {
                continue;
            }

            $hrc['inlinebox'][$boxkey] = ['started' => true, 'pending' => 0.0];
        }

        if ($owner >= 0) {
            $hrc['inlinebox'][$owner] = ['started' => true, 'pending' => 0.0];
        }
    }

    /**
     * Close the box of an element at its closing tag: advance the cursor by the end
     * edge, or paint an element without rendered content as a box as wide as its
     * two edges.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM key of the opening tag.
     * @param float $tpx Abscissa of the text cursor.
     * @param float $tpy Ordinate of the text cursor.
     * @param float $tpw Width.
     *
     * @return string PDF code.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws \Throwable
     */
    protected function closeHTMLInlineBox(array &$hrc, int $key, float &$tpx, float $tpy, float &$tpw): string
    {
        $box = $hrc['inlinebox'][$key] ?? null;
        unset($hrc['inlinebox'][$key]);
        if ($box === null) {
            return '';
        }

        $edges = $this->getHTMLInlineEdgeWidths($hrc, $key);
        $advance = $box['started'] ? $edges['end'] : $edges['start'] + $edges['end'];
        if ($advance <= 0.0) {
            return '';
        }

        $out = $box['started'] ? '' : $this->getHTMLEmptyInlineBox($hrc, $key, $tpx, $tpy, $advance);
        $tpx += $advance;
        if ($hrc['cellctx']['maxwidth'] > 0) {
            $tpw = \max(0.0, $hrc['cellctx']['maxwidth'] - ($tpx - $hrc['cellctx']['originx']));
        }

        return $out;
    }

    /**
     * Return the PDF code of the background and border of an inline element without
     * rendered content, placed at the cursor on the current line.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM key of the opening tag.
     * @param float $posx Abscissa of the box.
     * @param float $tpy Ordinate of the line top.
     * @param float $width Box width.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws \Throwable
     */
    protected function getHTMLEmptyInlineBox(array &$hrc, int $key, float $posx, float $tpy, float $width): string
    {
        $node = $this->getHTMLDOMNode($hrc['dom'], $key);
        if ($node === null) {
            return '';
        }

        $this->getHTMLFontMetric($hrc, $key);
        $curfont = $this->font->getCurrentFont();
        $ascent = $this->toUnit($curfont['ascent']);
        $padding = $this->getHTMLInlinePadding($node);
        $parent = $node['parent'] === $key ? null : $this->getHTMLDOMNode($hrc['dom'], $node['parent']);
        $bgcolor = \is_string($node['bgcolor']) ? $node['bgcolor'] : '';
        $border = $this->hasHTMLInlineOwnBorder($node, $parent) ? $node['border'] : [];
        $bwidth = $this->getHTMLInlinePaintedBorderWidth($hrc, $key, $border, false);
        $rect = [
            'x' => $posx,
            'y' => $tpy + \max(0.0, $hrc['cellctx']['lineascent'] - $ascent) - $padding['T'] - $bwidth,
            'w' => $width,
            'h' => $this->toUnit($curfont['height']) + $padding['T'] + $padding['B'] + (2.0 * $bwidth),
        ];
        $radii = $this->getHTMLInlineSliceRadii($node['border-radius'] ?? null, [$rect], true, true, false);

        return (
            $this->tagPdfUaArtifactContent($this->getHTMLInlineBoxFill($bgcolor, [$rect], $radii))
            . $this->tagPdfUaArtifactContent($this->buildHTMLInlineBorder(
                $hrc,
                $key,
                $border,
                [$rect],
                $radii,
                true,
                true,
                false,
                false,
            ))
        );
    }

    /**
     * Return the PDF code that fills inline box rectangles with a background color.
     *
     * @param string $bgcolor Background color.
     * @param list<TBBox> $rects Rectangles.
     * @param list<THTMLRadii> $radii Corner radii of each rectangle.
     */
    protected function getHTMLInlineBoxFill(string $bgcolor, array $rects, array $radii = []): string
    {
        if ($bgcolor === '') {
            return '';
        }

        $fillstyle = $this->getHTMLFillStyle($bgcolor);
        $graphFillStyle = $this->normalizeHTMLGraphStyleArray($fillstyle);
        $out = '';
        foreach ($rects as $idx => $rect) {
            if ($rect['w'] <= 0.0 || $rect['h'] <= 0.0 || $rect['x'] < 0.0) {
                continue;
            }

            $out .= $this->getHTMLBoxRect(
                $rect['x'],
                $rect['y'],
                $rect['w'],
                $rect['h'],
                $radii[$idx] ?? [],
                'f',
                $graphFillStyle,
            );
        }

        if ($out === '') {
            return '';
        }

        return (
            $this->graph->getStartTransform()
            . $this->getHTMLFillAlphaCmd($fillstyle)
            . $out
            . $this->graph->getStopTransform()
        );
    }

    /**
     * Return the corner radii of the boxes of the line slices of an inline element:
     * the start corners of the first box of a starting fragment and the end corners
     * of the last box of an ending fragment are rounded, the corners at line breaks
     * are square. Percentages refer to the size of each box.
     *
     * @param ?THTMLBorderRadius $radius Border radius of the element.
     * @param list<TBBox> $rects Boxes of the line slices.
     * @param bool $start Whether the fragment starts its element.
     * @param bool $end Whether the fragment ends its element.
     * @param bool $rtl Whether the start edge is the right edge.
     *
     * @return list<THTMLRadii>
     */
    protected function getHTMLInlineSliceRadii(?array $radius, array $rects, bool $start, bool $end, bool $rtl): array
    {
        if ($radius === null) {
            return [];
        }

        $last = \count($rects) - 1;
        $radii = [];
        foreach ($rects as $idx => $rect) {
            $mask = $this->getHTMLEdgeCornerMask($start && $idx === 0, $end && $idx === $last, $rtl);
            $radii[] = $this->resolveHTMLBorderRadii($radius, $rect['w'], $rect['h'], $mask);
        }

        return $radii;
    }

    /**
     * Return the line slices of a rendered text fragment: one per line of a wrapped
     * fragment, as wide as the text drawn on that line, or the fragment box.
     *
     * @param TBBox $bbox Bounding box of the fragment.
     * @param bool $wrapped True when the fragment wrapped.
     *
     * @return list<TBBox>
     */
    protected function getHTMLInlineSlices(array $bbox, bool $wrapped): array
    {
        $lines = $this->htmlTextLineBBoxes;
        if ($wrapped && \count($lines) > 1) {
            return $lines;
        }

        return [$bbox];
    }
}
