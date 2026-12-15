<?php

declare(strict_types=1);

/**
 * Block.php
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

use Com\Tecnick\Pdf\CSS\ListStyle;

/**
 * Com\Tecnick\Pdf\HTML\Block
 *
 * HTML block boxes, vertical spacing and PDF/UA structure elements.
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
 * @phpstan-import-type THTMLDOMNode from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLRenderContext from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLBlockBuf from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLRadii from \Com\Tecnick\Pdf\HTML
 */
trait Block
{
    /**
     * Open a simple block-level HTML element.
     *
     * @param THTMLRenderContext $hrc HTML render context
     * @param int    $key DOM array key.
     *
     * @throws \Throwable
     */
    protected function openHTMLBlock(array &$hrc, int $key, float &$tpx, float &$tpy, float &$tpw): string
    {
        if (!\array_key_exists($key, $hrc['dom'])) {
            return '';
        }

        $hrc['dom'][$key]['childblockbottom'] = 0.0;
        $node = $this->getHTMLDOMNode($hrc['dom'], $key);
        if ($node === null) {
            return '';
        }

        // The padding variables below hold padding plus border: the content box is
        // inset by both.
        $border = $this->getHTMLBlockBorderWidths($hrc, $key, $node);
        $paddingTop = ($node['padding']['T'] ?? 0.0) + $border['T'];
        $paddingLeft = ($node['padding']['L'] ?? 0.0) + $border['L'];
        $paddingRight = ($node['padding']['R'] ?? 0.0) + $border['R'];
        $display = \strtolower(\trim($node['display']));
        $isInlineBlock = $display === 'inline-block';
        $float = $node['float'] !== '' ? \strtolower(\trim($node['float'])) : 'none';
        $clear = $node['clear'] !== '' ? \strtolower(\trim($node['clear'])) : 'none';
        [$activeFloatRowLeft, $activeFloatRowRight] = $this->clearHTMLBlockFloats(
            $hrc,
            $key,
            $node,
            $float,
            $clear,
            $tpx,
            $tpy,
            $tpw,
        );

        $this->advanceHTMLBlockTop($hrc, $key, $node, $tpx, $tpy, $isInlineBlock, $float);

        $resolvedElm = $node;
        $resolvedElm['float'] = $float;
        $resolvedElm['clear'] = $clear;
        $marginLeft = $this->getHTMLResolvedMarginSide($resolvedElm, $hrc['cellctx']['maxwidth'], 'L');
        $marginRight = $this->getHTMLResolvedMarginSide($resolvedElm, $hrc['cellctx']['maxwidth'], 'R');

        $baseBlockX = $hrc['cellctx']['originx'] + $activeFloatRowLeft + $marginLeft;
        $baseBlockWidth = $hrc['cellctx']['maxwidth'] > 0
            ? \max(
                0.0,
                $hrc['cellctx']['maxwidth'] - $activeFloatRowLeft - $activeFloatRowRight - $marginLeft - $marginRight,
            )
            : 0.0;
        $baseInnerWidth = \max(0.0, $baseBlockWidth - $paddingLeft - $paddingRight);
        $requestedInnerWidth = $this->getHTMLResolvedExplicitWidth($resolvedElm, $baseInnerWidth);
        $explicitInnerWidth = 0.0;
        if ($float === 'none' && $requestedInnerWidth > 0.0 && $baseInnerWidth > 0.0) {
            $explicitInnerWidth = \min($requestedInnerWidth, $baseInnerWidth);
        }
        $floatInnerWidth = 0.0;
        $floatShift = 0.0;
        if (\in_array($float, ['left', 'right'], true)) {
            [$floatInnerWidth, $floatShift] = $this->placeHTMLFloatBlock(
                $hrc,
                $float,
                $tpy,
                $baseInnerWidth,
                $requestedInnerWidth,
                $paddingLeft + $paddingRight + $marginLeft + $marginRight,
            );
        }

        $blockX = $baseBlockX + $floatShift;
        if ($floatInnerWidth > 0.0) {
            $blockWidth = $floatInnerWidth + $paddingLeft + $paddingRight;
        } elseif ($explicitInnerWidth > 0.0) {
            $blockWidth = $explicitInnerWidth + $paddingLeft + $paddingRight;
        } else {
            $blockWidth = $baseBlockWidth;
        }

        if ($isInlineBlock && $float === 'none') {
            $blockX = $this->placeHTMLInlineBlock(
                $hrc,
                $key,
                $tpx,
                $tpy,
                $tpw,
                $activeFloatRowLeft,
                $activeFloatRowRight,
                $marginLeft,
                $marginRight,
                $blockWidth,
            );
        }

        $this->startHTMLBlockBuffer($hrc, $key, $node, $blockX, $tpy, $blockWidth);

        $tpy += $paddingTop;

        if ($isInlineBlock && $float === 'none') {
            $tpx = $blockX + $paddingLeft;
            $hrc['dom'][$key]['x'] = $tpx;
            $hrc['dom'][$key]['y'] = $tpy;
        } else {
            $tpx = $hrc['cellctx']['originx'] + $activeFloatRowLeft + $marginLeft + $paddingLeft + $floatShift;
        }
        // Start wrapped inline lines at this block's content origin,
        // not at the outer cell origin.
        $hrc['cellctx']['lineoriginx'] = $tpx;
        $tpw = $hrc['cellctx']['maxwidth'];
        $hrc['cellctx']['textindentapplied'] = false;
        $hrc['cellctx']['firstlineinset'] = 0.0;
        $this->htmlLeadWordSeparator = false;
        $this->htmlWordBreakWritten = false;
        if ($tpw > 0) {
            $tpw = \max(0.0, $tpw - $marginLeft - $marginRight - $paddingLeft - $paddingRight);
        }

        if ($floatInnerWidth > 0.0) {
            $tpw = \min($tpw, $floatInnerWidth);
        } elseif ($explicitInnerWidth > 0.0) {
            $tpw = \min($tpw, $explicitInnerWidth);
        }
        if ($isInlineBlock && $float === 'none') {
            $tpw = \max(0.0, $blockWidth - $paddingLeft - $paddingRight);
        }

        $this->scopeHTMLBlockLineFlow(
            $hrc,
            $key,
            $node,
            $float,
            $explicitInnerWidth,
            $tpx,
            $tpw,
            $blockX,
            $baseBlockWidth,
            [$paddingLeft, $paddingRight],
        );

        if ($isInlineBlock && $float === 'none') {
            // Keep the bottom of the outer line for closeHTMLInlineBlock().
            $hrc['dom'][$key]['inlineblocklinebottom'] = $hrc['cellctx']['linebottom'];
            $this->resetHTMLLineCursor($hrc, $tpx, $tpw);
        }

        $this->beginHTMLBlockStructElem($hrc['dom'], $key, $node);

        return '';
    }

    /**
     * Return the border widths that inset the content box of a block: none for a
     * table, whose frame is laid out by the table handlers.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     * @param THTMLAttrib $node Block node.
     *
     * @return array{T: float, R: float, B: float, L: float}
     */
    protected function getHTMLBlockBorderWidths(array &$hrc, int $key, array $node): array
    {
        if ($node['value'] === 'table' || $node['value'] === 'tablehead') {
            return ['T' => 0.0, 'R' => 0.0, 'B' => 0.0, 'L' => 0.0];
        }

        return $this->getHTMLBorderWidths($hrc, $key);
    }

    /**
     * Apply the clear property of a block and return the widths taken by the left and
     * right floats of the active float row that the block flows beside.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     * @param THTMLAttrib $node Block node.
     * @param string $float Resolved float value.
     * @param string $clear Resolved clear value.
     * @param float $tpx Abscissa of the cursor.
     * @param float $tpy Ordinate of the cursor.
     * @param float $tpw Width.
     *
     * @return array{0: float, 1: float}
     *
     * @throws \Throwable
     */
    protected function clearHTMLBlockFloats(
        array &$hrc,
        int $key,
        array $node,
        string $float,
        string $clear,
        float &$tpx,
        float &$tpy,
        float &$tpw,
    ): array {
        if ($this->hasActiveHTMLFloatRow($hrc, $tpy) && \in_array($clear, ['left', 'right', 'both'], true)) {
            $this->flushHTMLFloatRow($hrc, $tpx, $tpy, $tpw);
        }

        $activeFloatRowLeft = 0.0;
        $activeFloatRowRight = 0.0;
        if (
            $float === 'none'
            && !$this->hasHTMLFloatAncestor($hrc['dom'], $node['parent'])
            && $this->hasActiveHTMLFloatRow($hrc, $tpy)
        ) {
            // Let normal-flow blocks wrap beside active floats unless clear is requested.
            $activeFloatRowLeft = $hrc['cellctx']['floatrowleftw'];
            $activeFloatRowRight = $hrc['cellctx']['floatrowrightw'];
        }

        if (
            \in_array($clear, ['left', 'right', 'both'], true)
            && $tpx > ($hrc['cellctx']['originx'] + self::WIDTH_TOLERANCE)
        ) {
            // Conservative clear policy: force a new line when the cursor is mid-line.
            $this->moveHTMLToNextLine($hrc, $key, $tpx, $tpy, $tpw);
        }

        return [$activeFloatRowLeft, $activeFloatRowRight];
    }

    /**
     * Return true when an ancestor of a node is floated.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param int $parentKey DOM index of the node parent.
     */
    protected function hasHTMLFloatAncestor(array $dom, int $parentKey): bool
    {
        $scanParentKey = $parentKey;
        $scanGuard = 0;
        while ($scanParentKey >= 0 && $scanGuard < 256) {
            $scanNode = $this->getHTMLDOMNode($dom, $scanParentKey);
            if ($scanNode === null) {
                break;
            }

            $parentFloat = $scanNode['float'] !== '' ? \strtolower(\trim($scanNode['float'])) : 'none';
            if (\in_array($parentFloat, ['left', 'right'], true)) {
                return true;
            }

            $nextParentKey = $scanNode['parent'];
            if ($nextParentKey === $scanParentKey) {
                break;
            }

            $scanParentKey = $nextParentKey;
            ++$scanGuard;
        }

        return false;
    }

    /**
     * Return the advance below the current inline line, extended to the line bottom
     * unless a compact line height lets the line overlap it.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     * @param THTMLAttrib $node Node that sets the line-height policy.
     * @param bool $hasinlinecontent True when the current line has inline content.
     * @param float $linebottom Bottom of the current line content.
     * @param float $tpy Ordinate of the current line.
     *
     * @throws \Throwable
     */
    protected function getHTMLBlockLineAdvance(
        array &$hrc,
        int $key,
        array $node,
        bool $hasinlinecontent,
        float $linebottom,
        float $tpy,
    ): float {
        if (!$hasinlinecontent) {
            return 0.0;
        }

        $lineadvance = $this->getCurrentHTMLLineAdvance($hrc, $key);
        if ($this->isHTMLCompactLineHeightNode($node) && $linebottom > ($tpy + $lineadvance + self::WIDTH_TOLERANCE)) {
            return $lineadvance;
        }

        return \max($lineadvance, \max(0.0, $linebottom - $tpy));
    }

    /**
     * Move the cursor below the current inline line and the top margin of a block,
     * collapsing the top margin with the pending bottom margin of the previous block.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     * @param THTMLAttrib $node Block node.
     * @param float $tpx Abscissa of the cursor.
     * @param float $tpy Ordinate of the cursor.
     * @param bool $isInlineBlock True for an inline-block.
     * @param string $float Resolved float value.
     *
     * @throws \Throwable
     */
    protected function advanceHTMLBlockTop(
        array &$hrc,
        int $key,
        array $node,
        float $tpx,
        float &$tpy,
        bool $isInlineBlock,
        string $float,
    ): void {
        $marginTop = $node['margin']['T'] ?? 0.0;
        $lineadvancectx = $hrc['cellctx']['lineadvance'];
        $linebottomctx = $hrc['cellctx']['linebottom'];
        $hasinlinecontent =
            $tpx > ($hrc['cellctx']['originx'] + self::WIDTH_TOLERANCE)
            && ($lineadvancectx > self::WIDTH_TOLERANCE || $linebottomctx > ($tpy + self::WIDTH_TOLERANCE));
        $isFloatInActiveRow = $this->hasActiveHTMLFloatRow($hrc, $tpy) && \in_array($float, ['left', 'right'], true);
        $lineadvance = $this->getHTMLBlockLineAdvance($hrc, $key, $node, $hasinlinecontent, $linebottomctx, $tpy);
        $collapsed = 0.0;
        if (!$hasinlinecontent && $tpy > $hrc['cellctx']['originy']) {
            $pendingBottom = $hrc['cellctx']['pendingblockmarginb'];
            if ($pendingBottom > 0.0 && $marginTop > 0.0) {
                // Deterministic PDF policy: adjacent positive vertical margins collapse to max().
                $collapsed = \round(\min($pendingBottom, $marginTop), 6);
            }
        }

        if (!$isInlineBlock && !$isFloatInActiveRow && ($hasinlinecontent || $tpy > $hrc['cellctx']['originy'])) {
            $tpy += $lineadvance + $marginTop + $this->getHTMLTagVSpace($hrc, $key, 0) - $collapsed;
            // The cursor is now below the previous inline line: clear its
            // metrics so they do not leak into this block's first line
            // (a stale lineascent would misplace a leading inline image).
            $hrc['cellctx']['lineadvance'] = 0.0;
            $hrc['cellctx']['linebottom'] = 0.0;
            $hrc['cellctx']['lineascent'] = 0.0;
            $hrc['cellctx']['linewordspacing'] = 0.0;
            $hrc['cellctx']['linewrapped'] = false;
        }
        $hrc['cellctx']['pendingblockmarginb'] = 0.0;
    }

    /**
     * Reserve the width of a floated block in the active float row.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param string $float Float side: 'left' or 'right'.
     * @param float $tpy Ordinate of the block.
     * @param float $innerWidth Content width available to the block.
     * @param float $requestedWidth Requested content width, 0 for auto.
     * @param float $extras Horizontal padding and margins of the block.
     *
     * @return array{0: float, 1: float} Content width and horizontal shift of the float.
     */
    protected function placeHTMLFloatBlock(
        array &$hrc,
        string $float,
        float $tpy,
        float $innerWidth,
        float $requestedWidth,
        float $extras,
    ): array {
        if (!$this->hasActiveHTMLFloatRow($hrc, $tpy)) {
            $hrc['cellctx']['floatrowleftw'] = 0.0;
            $hrc['cellctx']['floatrowrightw'] = 0.0;
            $hrc['cellctx']['floatrowtop'] = $tpy;
            $hrc['cellctx']['floatrowbottom'] = $tpy;
        }

        $rowLeft = $hrc['cellctx']['floatrowleftw'];
        $rowRight = $hrc['cellctx']['floatrowrightw'];
        $remainingInner = \max(0.0, $innerWidth - $rowLeft - $rowRight);
        $maxFloatInner = \max(0.0, $remainingInner - $extras);
        if ($requestedWidth <= 0.0 || $maxFloatInner <= 0.0) {
            return [0.0, 0.0];
        }

        $floatInnerWidth = \min($requestedWidth, $maxFloatInner);
        $floatOuterWidth = $floatInnerWidth + $extras;
        if ($float === 'left') {
            $hrc['cellctx']['floatrowleftw'] = $rowLeft + $floatOuterWidth;
            return [$floatInnerWidth, $rowLeft];
        }

        $hrc['cellctx']['floatrowrightw'] = $rowRight + $floatOuterWidth;
        return [$floatInnerWidth, \max(0.0, $innerWidth - $rowRight - $floatOuterWidth)];
    }

    /**
     * Place an inline-block on the current line, or on the next line when it does not
     * fit, and return the abscissa of its border box.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     * @param float $tpx Abscissa of the cursor.
     * @param float $tpy Ordinate of the cursor.
     * @param float $tpw Width.
     * @param float $floatLeft Width taken by the left floats of the active float row.
     * @param float $floatRight Width taken by the right floats of the active float row.
     * @param float $marginLeft Left margin.
     * @param float $marginRight Right margin.
     * @param float $blockWidth Border box width.
     *
     * @throws \Throwable
     */
    protected function placeHTMLInlineBlock(
        array &$hrc,
        int $key,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float $floatLeft,
        float $floatRight,
        float $marginLeft,
        float $marginRight,
        float $blockWidth,
    ): float {
        $inlineRowStartX = $hrc['cellctx']['originx'] + $floatLeft;
        $cursorX = \max($tpx, $inlineRowStartX);
        $inlineNeededW = $marginLeft + $blockWidth + $marginRight;
        $availableRightX = $hrc['cellctx']['originx'] + $hrc['cellctx']['maxwidth'] - $floatRight;
        $remainingW = \max(0.0, $availableRightX - $cursorX);
        if (
            $inlineNeededW > ($remainingW + self::WIDTH_TOLERANCE)
            && $cursorX > ($inlineRowStartX + self::WIDTH_TOLERANCE)
        ) {
            $this->moveHTMLToNextLine($hrc, $key, $tpx, $tpy, $tpw);
            $cursorX = $hrc['cellctx']['originx'] + $floatLeft;
        }

        $blockX = $cursorX + $marginLeft;
        $hrc['dom'][$key]['inlineblockrowy'] = $tpy;
        $hrc['dom'][$key]['inlineblockpageid'] = (int) $this->page->getPageId();
        $hrc['dom'][$key]['inlineblocknextx'] = $blockX + $blockWidth + $marginRight;
        $this->startHTMLInlineBlockRowItem($hrc, $key, $tpy);

        return $blockX;
    }

    /**
     * Start buffering the content of a block with its own border or background, so the
     * fill is painted before the content and the border after it, or with an explicit
     * height that closeHTMLBlock() enforces.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     * @param THTMLAttrib $node Block node.
     * @param float $blockX Abscissa of the border box.
     * @param float $tpy Ordinate of the border box.
     * @param float $blockWidth Border box width.
     */
    protected function startHTMLBlockBuffer(
        array &$hrc,
        int $key,
        array $node,
        float $blockX,
        float $tpy,
        float $blockWidth,
    ): void {
        $hasBorder = $node['border'] !== [];
        $hasBgcolor = \is_string($node['bgcolor']) && $node['bgcolor'] !== '';
        // Exclude inherited values: if the value matches the parent, it was inherited.
        $parentkey = $node['parent'];
        $pelm = $parentkey >= 0 ? $this->getHTMLDOMNode($hrc['dom'], $parentkey) : null;
        if ($pelm !== null) {
            if ($hasBorder && $pelm['border'] === $node['border']) {
                $hasBorder = false;
            }
            if ($hasBgcolor && $pelm['bgcolor'] === $node['bgcolor']) {
                $hasBgcolor = false;
            }
        }
        if ($node['value'] === 'table' || $node['value'] === 'tablehead') {
            // Keep table border rendering in parseHTMLTagCLOSEtable() to avoid
            // double outer-frame painting, but still allow table background to
            // be painted by block buffering before cell content.
            $hasBorder = false;
        }
        // An explicit CSS height must reserve vertical space even when the
        // block has no own background or border; closeHTMLBlock() enforces
        // the minimum box height only through an open block buffer.
        $hasExplicitHeight = $node['height'] > 0.0 && $node['value'] !== 'table' && $node['value'] !== 'tablehead';
        if (!$hasBorder && !$hasBgcolor && !$hasExplicitHeight) {
            return;
        }

        $bstyles = $this->getHTMLTableCellBorderStyles($hrc, $key);
        $fillstyle = $this->getHTMLTableCellFillStyle($hrc, $key);
        $decorate = $hasBorder || $hasBgcolor;
        if ($bstyles !== [] || $fillstyle !== null || $hasExplicitHeight) {
            $entry = [
                'openkey' => $key,
                'bx' => $blockX,
                'by' => $tpy,
                'bw' => $blockWidth,
                'buffer' => '',
                'celldepth' => \count($hrc['bcellctx']),
                'decorate' => $decorate,
            ];
            $radius = $node['border-radius'] ?? null;
            if ($decorate && $radius !== null && $this->isHTMLBorderRadiusAllowed($node)) {
                $entry['radius'] = $radius;
                $entry['split'] = false;
            }

            $hrc['blockbuf'][] = $entry;
        }
    }

    /**
     * Scope the line flow to the content box of a floated block, a block with an
     * explicit width or a block with padding or border, and save the outer origin and width
     * on the node for closeHTMLBlock().
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     * @param THTMLAttrib $node Block node.
     * @param string $float Resolved float value.
     * @param float $explicitInnerWidth Explicit content width, 0 for auto.
     * @param float $tpx Abscissa of the content box.
     * @param float $tpw Content box width.
     * @param float $blockX Abscissa of the border box.
     * @param float $blockWidth Border box width without explicit width.
     * @param array{0: float, 1: float} $edges Left and right padding plus border.
     */
    protected function scopeHTMLBlockLineFlow(
        array &$hrc,
        int $key,
        array $node,
        string $float,
        float $explicitInnerWidth,
        float $tpx,
        float $tpw,
        float $blockX,
        float $blockWidth,
        array $edges,
    ): void {
        if (\in_array($float, ['left', 'right'], true) || $float === 'none' && $explicitInnerWidth > 0.0) {
            $originx = $tpx;
            $maxwidth = $tpw;
        } elseif ($float === 'none' && ($node['padding'] !== [] || $edges[0] > 0.0 || $edges[1] > 0.0)) {
            // For non-float, non-explicit-width blocks, adjust context for padding
            // and border so children render inside the content box.
            $originx = $blockX + $edges[0];
            $maxwidth = $blockWidth - $edges[0] - $edges[1];
        } else {
            return;
        }

        $hrc['dom'][$key]['ctxoriginx'] = $hrc['cellctx']['originx'];
        $hrc['dom'][$key]['ctxmaxwidth'] = $hrc['cellctx']['maxwidth'];
        $hrc['dom'][$key]['ctxregionoffset'] = $hrc['cellctx']['regionoffset'] ?? 0.0;
        $hrc['cellctx']['originx'] = $originx;
        $hrc['cellctx']['maxwidth'] = $maxwidth;
    }

    /**
     * Begin the PDF/UA structure element of a block.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param int $key DOM array key.
     * @param THTMLAttrib $node Block node.
     */
    protected function beginHTMLBlockStructElem(array $dom, int $key, array $node): void
    {
        $role = $this->getHTMLStructRole($node);
        if ($role === '') {
            return;
        }

        if ($this->isTaggedMode()) {
            $role = $this->pdfuaClampHeadingRole($role);
        }
        $attr = [];
        if ($this->pdfuaMode === 'pdfua2' && $role === 'L') {
            $listNumbering = $this->getPdfUaListNumbering($node);
            if ($listNumbering !== '') {
                $attr = ['O' => 'List', 'ListNumbering' => $listNumbering];
            }
        }

        $this->beginStructElem(
            $role,
            $this->page->getPageId(),
            null,
            $attr,
            false,
            $this->getHTMLStructLang($dom, $key),
        );
    }

    /**
     * Clamp a heading structure role (H1-H6) to prevent skipped levels in PDF/UA mode.
     * Going back to a higher level (e.g. H3 then H1) is always allowed.
     * Non-heading roles are returned unchanged.
     */
    protected function pdfuaClampHeadingRole(string $role): string
    {
        $mtch = [];
        if (\preg_match('/^H([1-6])$/', $role, $mtch) !== 1) {
            return $role;
        }
        if (!isset($mtch[1])) {
            return $role;
        }

        $requested = (int) $mtch[1];
        $clamped = $requested > ($this->pdfuaHeadingLevel + 1) ? $this->pdfuaHeadingLevel + 1 : $requested;
        $this->pdfuaHeadingLevel = $clamped;
        return 'H' . $clamped;
    }

    /**
     * Map an HTML element to the corresponding PDF structure role, or return '' for non-semantic elements.
     *
     * @param array<string, mixed> $elm DOM element.
     */
    protected function getHTMLStructRole(array $elm): string
    {
        $tag = isset($elm['value']) && \is_string($elm['value']) ? $elm['value'] : '';
        return match ($tag) {
            'p' => 'P',
            'h1' => 'H1',
            'h2' => 'H2',
            'h3' => 'H3',
            'h4' => 'H4',
            'h5' => 'H5',
            'h6' => 'H6',
            'ul', 'ol' => 'L',
            'li' => 'LI',
            'table' => 'Table',
            'caption', 'figcaption' => 'Caption',
            'figure' => 'Figure',
            'blockquote' => 'BlockQuote',
            'pre' => 'Code',
            default => '',
        };
    }

    /**
     * Return a trimmed string HTML attribute from a DOM node, or '' when absent.
     *
     * @param array<string, mixed> $elm DOM element.
     */
    protected function getHTMLNodeStringAttr(array $elm, string $name): string
    {
        if (
            !isset($elm['attribute'])
            || !\is_array($elm['attribute'])
            || !isset($elm['attribute'][$name])
            || !\is_string($elm['attribute'][$name])
        ) {
            return '';
        }

        return \trim($elm['attribute'][$name]);
    }

    /**
     * Map an HTML th/td scope attribute to a PDF table header Scope value.
     * row/rowgroup map to Row; col/colgroup and any other value (including the
     * absent default) map to Column.
     *
     * @param array<string, mixed> $elm DOM element.
     */
    protected function getHTMLCellScope(array $elm): string
    {
        return match (\strtolower($this->getHTMLNodeStringAttr($elm, 'scope'))) {
            'row', 'rowgroup' => 'Row',
            default => 'Column',
        };
    }

    /**
     * Return the PDF/UA ListNumbering value for a UL/OL element.
     *
     * @param array<string, mixed> $elm DOM element.
     */
    protected function getPdfUaListNumbering(array $elm): string
    {
        $tag = isset($elm['value']) && \is_string($elm['value']) ? $elm['value'] : '';

        // the presentational type attribute takes precedence, as in getHTMLListMarkerType()
        $listtype = ListStyle::resolveType($this->getHTMLNodeStringAttr($elm, 'type'));
        if ($listtype === '' && isset($elm['listtype']) && \is_string($elm['listtype'])) {
            $listtype = ListStyle::resolveType($elm['listtype']);
        }

        return ListStyle::pdfUaNumbering($listtype, $tag);
    }

    /**
     * Close a simple block-level HTML element.
     *
     * @param THTMLRenderContext $hrc HTML render context
     * @param int    $key DOM array key.
     *
     * @throws \Throwable
     */
    protected function closeHTMLBlock(array &$hrc, int $key, float &$tpx, float &$tpy, float &$tpw): string
    {
        $elm = $this->getHTMLDOMNode($hrc['dom'], $key);
        if ($elm === null) {
            return '';
        }
        $openkey = $elm['parent'];
        $openelm = ($openkey >= 0 ? $this->getHTMLDOMNode($hrc['dom'], $openkey) : null) ?? $elm;
        // The bottom tag space is measured with the line height of the element, then
        // the font of the closing tag is selected again.
        $vspacekey = $openkey >= 0 && isset($hrc['dom'][$openkey]) ? $openkey : $key;
        $bottomvspace = $this->getHTMLTagVSpace($hrc, $vspacekey, 1);
        if ($vspacekey !== $key && isset($this->tagvspaces[$openelm['value']][1])) {
            $this->getHTMLFontMetric($hrc, $key);
        }
        $openMargin = $openelm['margin'];
        $openPadding = $openelm['padding'];
        $marginB = $openMargin['B'] ?? 0.0;
        $marginR = $openMargin['R'] ?? 0.0;
        $openBorder = $openkey >= 0 ? $this->getHTMLBlockBorderWidths($hrc, $openkey, $openelm) : null;
        $borderT = $openBorder['T'] ?? 0.0;
        // Bottom padding plus border.
        $paddingB = ($openPadding['B'] ?? 0.0) + ($openBorder['B'] ?? 0.0);
        $openDisplay = \strtolower(\trim($openelm['display']));
        $isInlineBlock = $openDisplay === 'inline-block';
        $float = $openelm['float'] !== '' ? \strtolower(\trim($openelm['float'])) : 'none';
        // When a block closes on the same line where inline text was rendered,
        // advance by one line height before applying bottom spacing.
        $lineadvancectx = $hrc['cellctx']['lineadvance'];
        $linebottomctx = $hrc['cellctx']['linebottom'];
        $childblockbottom = $openelm['childblockbottom'] ?? 0.0;
        if ($childblockbottom > $linebottomctx) {
            $linebottomctx = $childblockbottom;
        }
        $hasinlinecontent =
            $tpx > ($hrc['cellctx']['originx'] + self::WIDTH_TOLERANCE)
            || $lineadvancectx > self::WIDTH_TOLERANCE
            || $linebottomctx > ($tpy + self::WIDTH_TOLERANCE);
        $lineadvance = $this->getHTMLBlockLineAdvance($hrc, $key, $openelm, $hasinlinecontent, $linebottomctx, $tpy);
        $minBlockHeight = 0.0;
        if ($openelm['height'] > 0.0) {
            $paddingT = ($openPadding['T'] ?? 0.0) + $borderT;
            $minBlockHeight = $openelm['height'] + $paddingT + $paddingB;
        }

        [$restoreOriginX, $restoreMaxWidth] = $this->getHTMLBlockRestoreContext($hrc, $openelm);
        $blockHeightExtra = 0.0;
        $out = $this->closeHTMLBlockBuffer(
            $hrc,
            $openkey,
            $tpy + $lineadvance + $paddingB,
            $minBlockHeight,
            $blockHeightExtra,
        );

        if (\in_array($float, ['left', 'right'], true)) {
            $this->closeHTMLFloatBlock(
                $hrc,
                $tpx,
                $tpy,
                $tpw,
                $tpy + $lineadvance + $blockHeightExtra + $marginB + $paddingB + $bottomvspace,
                $restoreOriginX,
                $restoreMaxWidth,
            );
        } elseif ($isInlineBlock) {
            $this->closeHTMLInlineBlock(
                $hrc,
                $openkey,
                $openelm,
                $tpx,
                $tpy,
                $tpw,
                $tpy + $lineadvance + $blockHeightExtra + $paddingB + $marginB + $bottomvspace,
                $marginR,
                $restoreOriginX,
                $restoreMaxWidth,
            );
        } else {
            $hrc['cellctx']['originx'] = $restoreOriginX;
            $hrc['cellctx']['maxwidth'] = $restoreMaxWidth;
            $this->resetHTMLLineCursor($hrc, $tpx, $tpw);
            $tpy += $lineadvance + $blockHeightExtra + $marginB + $paddingB + $bottomvspace;
            $hrc['cellctx']['pendingblockmarginb'] = $marginB;
        }

        $roleElm = $hrc['dom'][$key] ?? [];
        $role = $this->getHTMLStructRole($roleElm);
        if ($role !== '') {
            $this->endStructElem();
        }

        return $out;
    }

    /**
     * Return the line-flow origin and width to restore when a block closes. The saved
     * origin is shifted by the region offset change made while the block was open, so
     * a block closed after a region or page break keeps the current column.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param THTMLAttrib $openelm Opening node of the block.
     *
     * @return array{0: float, 1: float}
     */
    protected function getHTMLBlockRestoreContext(array $hrc, array $openelm): array
    {
        $restoreOriginX = $hrc['cellctx']['originx'];
        $restoreMaxWidth = $hrc['cellctx']['maxwidth'];
        if (isset($openelm['ctxoriginx'])) {
            $currentOffset = $hrc['cellctx']['regionoffset'] ?? 0.0;
            $savedOffset = $openelm['ctxregionoffset'] ?? $currentOffset;
            $restoreOriginX = $openelm['ctxoriginx'] + ($currentOffset - $savedOffset);
        }
        if (isset($openelm['ctxmaxwidth'])) {
            $restoreMaxWidth = $openelm['ctxmaxwidth'];
        }

        return [$restoreOriginX, $restoreMaxWidth];
    }

    /**
     * Remove the block buffer of an opening node and return its content painted with
     * the block background and border.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $openkey DOM index of the opening node.
     * @param float $bottom Bottom of the padding box at the cursor.
     * @param float $minHeight Minimum border box height, 0 for none.
     * @param float $extra Set to the height added to reach the minimum height.
     *
     * @throws \Throwable
     */
    protected function closeHTMLBlockBuffer(
        array &$hrc,
        int $openkey,
        float $bottom,
        float $minHeight,
        float &$extra,
    ): string {
        if ($hrc['blockbuf'] === []) {
            return '';
        }

        $idx = \array_key_last($hrc['blockbuf']);
        if ($hrc['blockbuf'][$idx]['openkey'] !== $openkey) {
            return '';
        }

        $blk = $hrc['blockbuf'][$idx];
        \array_pop($hrc['blockbuf']);
        $blockHeight = $bottom - $blk['by'];
        if ($minHeight > 0.0 && $blockHeight < $minHeight) {
            $extra = $minHeight - $blockHeight;
            $blockHeight = $minHeight;
        }
        if (!($blk['bw'] > 0.0 && $blockHeight > 0.0)) {
            return $blk['buffer'];
        }

        // Buffers opened only to enforce an explicit CSS height
        // must not paint inherited backgrounds or borders.
        $decorate = $blk['decorate'];
        $bstyles = $decorate && $openkey >= 0 ? $this->getHTMLTableCellBorderStyles($hrc, $openkey) : [];
        $fillstyle = $decorate && $openkey >= 0 ? $this->getHTMLTableCellFillStyle($hrc, $openkey) : null;
        $openTag = $openkey >= 0 && isset($hrc['dom'][$openkey]['value']) ? $hrc['dom'][$openkey]['value'] : '';
        if ($openkey >= 0 && ($openTag === 'table' || $openTag === 'tablehead')) {
            // Table border is rendered by parseHTMLTagCLOSEtable().
            // Block buffer is used only for pre-content background paint.
            $bstyles = [];
        }

        return $this->renderHTMLTableCell(
            $blk['bx'],
            $blk['by'],
            $blk['bw'],
            $blockHeight,
            $blockHeight,
            'top',
            $this->sliceHTMLCellBorderStyles($bstyles, $blk['split'] ?? false, false),
            $fillstyle,
            $blk['buffer'],
            $this->getHTMLBlockBufferRadii($blk, $blockHeight, true),
        );
    }

    /**
     * Return the corner radii of a block buffer part: the top corners on the first part of
     * the block and the bottom corners on the part that closes it.
     *
     * @param THTMLBlockBuf $blk Block buffer.
     * @param float $height Part height.
     * @param bool $closing True for the part that closes the block.
     *
     * @return THTMLRadii
     */
    protected function getHTMLBlockBufferRadii(array $blk, float $height, bool $closing): array
    {
        return $this->getHTMLSlicedRadii(
            $blk['radius'] ?? null,
            $blk['bw'],
            $height,
            $blk['split'] ?? false,
            !$closing,
        );
    }

    /**
     * Return true when a border radius applies to the box of a block node: always, except on
     * a table with collapsed borders.
     *
     * @param THTMLAttrib $node Block node.
     */
    protected function isHTMLBorderRadiusAllowed(array $node): bool
    {
        if ($node['value'] === 'table' || $node['value'] === 'tablehead') {
            return \strtolower(\trim($node['border-collapse'])) !== 'collapse';
        }

        return true;
    }

    /**
     * Close a floated block: extend the float row bottom and move the cursor back to
     * the top of the float row.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param float $tpx Abscissa of the cursor.
     * @param float $tpy Ordinate of the cursor.
     * @param float $tpw Width.
     * @param float $bottom Bottom of the margin box.
     * @param float $originx Line-flow origin to restore.
     * @param float $maxwidth Line-flow width to restore.
     */
    protected function closeHTMLFloatBlock(
        array &$hrc,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float $bottom,
        float $originx,
        float $maxwidth,
    ): void {
        $currentBottom = $hrc['cellctx']['floatrowbottom'];
        $hrc['cellctx']['floatrowbottom'] = \max($currentBottom, $bottom);
        $tpy = $hrc['cellctx']['floatrowtop'];
        $this->resetHTMLLineCursor($hrc, $tpx, $tpw);
        $hrc['cellctx']['originx'] = $originx;
        $hrc['cellctx']['maxwidth'] = $maxwidth;
        $hrc['cellctx']['pendingblockmarginb'] = 0.0;
    }

    /**
     * Close an inline-block: extend the line bottom and move the cursor after the
     * block on the line where it opened.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $openkey DOM index of the opening node.
     * @param THTMLAttrib $openelm Opening node.
     * @param float $tpx Abscissa of the cursor.
     * @param float $tpy Ordinate of the cursor.
     * @param float $tpw Width.
     * @param float $bottom Bottom of the margin box.
     * @param float $marginR Right margin.
     * @param float $originx Line-flow origin to restore.
     * @param float $maxwidth Line-flow width to restore.
     */
    protected function closeHTMLInlineBlock(
        array &$hrc,
        int $openkey,
        array $openelm,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float $bottom,
        float $marginR,
        float $originx,
        float $maxwidth,
    ): void {
        $inlineNextX = isset($openelm['inlineblocknextx']) ? $openelm['inlineblocknextx'] : $tpx + $marginR;
        $samePage = ($openelm['inlineblockpageid'] ?? -1) === (int) $this->page->getPageId();
        $outerbottom = $samePage ? $openelm['inlineblocklinebottom'] ?? 0.0 : 0.0;
        $hrc['cellctx']['linebottom'] = \max($hrc['cellctx']['linebottom'], $outerbottom, $bottom);
        $this->updateHTMLParentBlockBottom($hrc, $openkey, $bottom);
        $this->setHTMLInlineBlockRowItemBottom($hrc, $openkey, $bottom);

        $hrc['cellctx']['originx'] = $originx;
        $hrc['cellctx']['maxwidth'] = $maxwidth;
        $tpx = \max($tpx + $marginR, $inlineNextX);
        if (isset($openelm['inlineblockrowy'])) {
            // Restore tpy to the opening position only on the same page: after a
            // page break the stored inlineblockrowy belongs to a different page.
            $storedPageId = $openelm['inlineblockpageid'] ?? -1;
            $currentPageId = (int) $this->page->getPageId();
            if ($storedPageId === $currentPageId) {
                $tpy = $openelm['inlineblockrowy'];
            }
        }
        if ($hrc['cellctx']['maxwidth'] > 0) {
            $tpw = \max(0.0, $hrc['cellctx']['maxwidth'] - ($tpx - $hrc['cellctx']['originx']));
        }
        $hrc['cellctx']['pendingblockmarginb'] = 0.0;
    }

    /**
     * Set custom vertical spacing for HTML block tags.
     *
     * Each tag entry has two positions:
     *   [0] = space added before the opening tag (top margin)
     *   [1] = space added after the closing tag (bottom margin)
     *
     * Each position is an array with optional keys:
     *   'h' => float (fixed height in user units)
     *   'n' => int   (number of line-heights to add)
     *
     * Example:
     *   $pdf->setHtmlVSpace(['p' => [['h' => 0, 'n' => 1], ['h' => 0, 'n' => 0]]]);
     *
     * @param array<string, array<int, array{h?: float|int, n?: int}>> $tagvs
     */
    public function setHtmlVSpace(array $tagvs): void
    {
        $this->tagvspaces = $tagvs;
    }

    /**
     * Return the extra vertical space (in user units) for the given tag at a specific position.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     * @param int $position 0 = before open, 1 = after close.
     *
     * @throws \Throwable
     */
    protected function getHTMLTagVSpace(array &$hrc, int $key, int $position): float
    {
        if ($key < 0) {
            return 0.0;
        }

        $elm = $this->getHTMLDOMNode($hrc['dom'], $key);
        if (!\is_array($elm)) {
            return 0.0;
        }

        $tag = $elm['value'];
        $tagvspace = $this->tagvspaces[$tag] ?? null;
        if (!\is_array($tagvspace)) {
            return 0.0;
        }

        $tvs = $tagvspace[$position] ?? null;
        if (!\is_array($tvs)) {
            return 0.0;
        }

        $lineheight = $this->getHTMLLineAdvance($hrc, $key);
        $height = isset($tvs['h']) ? (float) $tvs['h'] : 0.0;
        $lines = isset($tvs['n']) ? (int) $tvs['n'] : 0;
        return $height + ($lineheight * $lines);
    }

    /**
     * Determine whether a text background color comes from a block-level ancestor.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     */
    protected function hasBlockLvBgAncestor(array &$hrc, int $key): bool
    {
        if ($key < 0) {
            return false;
        }

        $elm = $this->getHTMLDOMNode($hrc['dom'], $key);
        if (!\is_array($elm)) {
            return false;
        }

        if ($elm['bgcolor'] === '' || !\is_string($elm['bgcolor'])) {
            return false;
        }

        $dom = &$hrc['dom'];
        $parent = $elm['parent'];

        while ($parent >= 0) {
            $ancestor = $this->getHTMLDOMNode($dom, $parent);
            if ($ancestor === null) {
                break;
            }

            $parent = $ancestor['parent'];

            if (!$ancestor['tag'] || !$ancestor['opening']) {
                continue;
            }

            if ($ancestor['bgcolor'] === '' || !\is_string($ancestor['bgcolor'])) {
                continue;
            }

            if ($ancestor['bgcolor'] !== $elm['bgcolor']) {
                return false;
            }

            return $ancestor['block'];
        }

        return false;
    }

    /**
     * Returns the language declared by the element (lang or xml:lang attribute), or null.
     * An empty or valueless attribute, which declares an unknown language, returns 'und'.
     *
     * @param THTMLAttrib $elm DOM element.
     */
    protected function getHTMLOwnLang(array $elm): ?string
    {
        $lang = $elm['attribute']['lang'] ?? $elm['attribute']['xml:lang'] ?? null;
        if (!\is_string($lang)) {
            return null;
        }

        $lang = \trim($lang);

        // a valueless attribute is parsed as 'true'
        return $lang === '' || $lang === 'true' ? 'und' : $lang;
    }

    /**
     * Returns the language declared by the element or by its closest ancestor that
     * declares one, or null when none does.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function getHTMLDeclaredLang(array $dom, int $key): ?string
    {
        $current = $key;
        while (($node = $this->getHTMLDOMNode($dom, $current)) !== null) {
            $lang = $this->getHTMLOwnLang($node);
            if ($lang !== null) {
                return $lang;
            }

            $parent = $node['parent'];
            if ($parent === $current) {
                break;
            }

            $current = $parent;
        }

        return null;
    }

    /**
     * Returns the language to set on the structure element opened for an element:
     * its declared language when it differs from the language in effect, or null.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function getHTMLStructLang(array $dom, int $key): ?string
    {
        if (!$this->isTaggedMode()) {
            return null;
        }

        $lang = $this->getHTMLDeclaredLang($dom, $key);
        if ($lang === null || \strcasecmp($lang, $this->getPdfUaLangInEffect()) === 0) {
            return null;
        }

        return $lang;
    }

    /**
     * Open a Span (inline) or Div (block) structure element for an element without a
     * structure role of its own that declares a language different from the one in effect.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function openHTMLLangStructElem(array $dom, int $key): void
    {
        $elm = $this->getHTMLDOMNode($dom, $key);
        if (
            $elm === null
            || !$this->isTaggedMode()
            || $this->getHTMLStructRole($elm) !== ''
            || \in_array($elm['value'], self::HTML_LANG_OWN_STRUCT_TAGS, true)
        ) {
            return;
        }

        $lang = $this->getHTMLOwnLang($elm);
        if ($lang === null || \strcasecmp($lang, $this->getPdfUaLangInEffect()) === 0) {
            return;
        }

        $this->beginStructElem($elm['block'] ? 'Div' : 'Span', $this->page->getPageId(), null, [], false, $lang);
        $this->htmlLangStructKeys[] = $key;
    }

    /**
     * Close the language structure element opened for the element with the given DOM key.
     */
    protected function closeHTMLLangStructElem(int $openkey): void
    {
        if ($this->htmlLangStructKeys === [] || \end($this->htmlLangStructKeys) !== $openkey) {
            return;
        }

        \array_pop($this->htmlLangStructKeys);
        $this->endStructElem();
    }
}
