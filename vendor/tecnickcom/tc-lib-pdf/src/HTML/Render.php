<?php

declare(strict_types=1);

/**
 * Render.php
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

/**
 * Com\Tecnick\Pdf\HTML\Render
 *
 * HTML cell rendering driver.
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
 * @phpstan-import-type THTMLRenderContext from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type BorderStyle from \Com\Tecnick\Pdf\CSS
 * @phpstan-import-type TCellDef from \Com\Tecnick\Pdf\Base
 * @phpstan-import-type StyleDataOpt from \Com\Tecnick\Pdf\Cell
 * @phpstan-import-type THTMLAttrib from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLDOMNode from \Com\Tecnick\Pdf\HTML
 */
trait Render
{
    /**
     * Append rendered output to the top-most open block buffer.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     */
    protected function appendHTMLTopBlockBuffer(array &$hrc, string $fragment): bool
    {
        if ($fragment === '' || $hrc['blockbuf'] === []) {
            return false;
        }

        $blockidx = \array_key_last($hrc['blockbuf']);
        $blockbuf = $hrc['blockbuf'][$blockidx];
        $blockbuf['buffer'] .= $fragment;
        $hrc['blockbuf'][$blockidx] = $blockbuf;

        return true;
    }

    /**
     * Route a rendered fragment to the innermost open capture context
     * (table-cell buffer or block-level buffer).
     *
     * Capture contexts nest while the DOM is walked, so a fragment belongs to
     * the most recently opened one. A block buffer opened inside the current
     * table cell (e.g. a styled <div> inside a <td>) captures the fragment;
     * otherwise the cell buffer captures it.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     *
     * @return bool True when the fragment was captured by an open buffer.
     */
    protected function captureHTMLFragment(array &$hrc, string $fragment): bool
    {
        if ($fragment === '') {
            return false;
        }

        if ($hrc['blockbuf'] !== []) {
            $blockidx = \array_key_last($hrc['blockbuf']);
            $celldepth = $hrc['blockbuf'][$blockidx]['celldepth'];
            if ($celldepth >= \count($hrc['bcellctx'])) {
                return $this->appendHTMLTopBlockBuffer($hrc, $fragment);
            }
        }

        if ($this->captureHTMLTableCellBuffer($hrc, $fragment)) {
            return true;
        }

        return $this->appendHTMLTopBlockBuffer($hrc, $fragment);
    }

    /**
     * Render HTML fragments for a cell and dispatch each fragment to a consumer.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param callable(string):void    $appendFragment
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws PdfException
     * @throws \Throwable
     */
    protected function renderHTMLCellFragments(
        array &$hrc,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
        callable $appendFragment,
    ): void {
        $dom = &$hrc['dom'];
        $numel = \count($dom);
        $key = 0;
        $tabletheadmap = $this->getHTMLTableTheadMap($dom);
        $nobrstack = [];
        $prevLangStructKeys = $this->htmlLangStructKeys;
        $this->htmlLangStructKeys = [];

        while ($key < $numel) {
            $elm = $this->getHTMLDOMNode($dom, $key);
            if (!\is_array($elm)) {
                ++$key;
                continue;
            }

            $rowfragment = $this->settleHTMLFinishedInlineBlockRows($hrc, $elm, $tpy);
            if ($rowfragment !== '') {
                $appendFragment($rowfragment);
            }

            // RTL inter-fragment engine: a uniform-RTL multi-fragment inline run is
            // laid out right-to-left as a unit. It is dispatched before the per-node
            // tag/text handlers so a run that begins with an inline <img> is captured
            // whole. It returns null for every case it does not handle, leaving LTR,
            // single-fragment and mid-line starts on the forward-cursor path.
            if (!$elm['tag'] || $elm['value'] === 'img' && $elm['opening']) {
                $hrc['currentkey'] = $key;
                $rtlRun = $this->renderHTMLRtlInlineRun($hrc, $key, $tpx, $tpy, $tpw, $tph, $appendFragment);
                if ($rtlRun !== null) {
                    if (!$this->captureHTMLFragment($hrc, $rtlRun['out'])) {
                        $appendFragment($rtlRun['out']);
                    }

                    $key = $rtlRun['endkey'] + 1;
                    continue;
                }
            }

            if ($elm['tag']) { // HTML TAG
                if ($elm['opening']) { // opening tag
                    if ($elm['hide']) {
                        $key = $this->getHTMLHiddenNodeEnd($dom, $key, $numel, $elm['self']);
                        // The node after the hidden element is dispatched by its own type.
                        continue;
                    }

                    $this->applyHTMLOpeningPageBreaks(
                        $hrc,
                        $key,
                        $elm,
                        $tpx,
                        $tpy,
                        $tpw,
                        $tph,
                        $tabletheadmap,
                        $appendFragment,
                    );

                    // Skip automatic table-row pagination when the cell has an
                    // explicit max height: the caller bounded the HTML box and the
                    // table stays within it. The same guard applies to plain inline
                    // text and <li>.
                    if ($elm['value'] === 'tr' && $hrc['cellctx']['maxheight'] <= 0.0) {
                        $this->paginateHTMLTableRow(
                            $hrc,
                            $key,
                            $elm['parent'],
                            $tpx,
                            $tpy,
                            $tpw,
                            $tph,
                            $tabletheadmap,
                            $appendFragment,
                        );
                    }

                    $this->fitHTMLInlineBoxInRegion($hrc, $key, $elm['value'], $tpx, $tpy, $tpw, $tph, $appendFragment);

                    $idAttr = $elm['attribute']['id'] ?? '';
                    if (\is_string($idAttr) && $idAttr !== '') {
                        $name = \trim($idAttr);
                        if ($name !== '') {
                            $dest = $this->setNamedDestination($name, -1, $tpx, $tpy);
                            if ($this->htmlDiscardDepth === 0) {
                                $this->htmlDestLog[] = \substr($dest, 1);
                            }
                        }
                    }

                    // Pre-compute per-column widths and spacing for table tags
                    // and store them directly on the DOM node for parseHTMLTagOPENtable.
                    if ($elm['value'] === 'table' || $elm['value'] === 'tablehead') {
                        $elm = $this->prepareHTMLTableNode($hrc, $key, $elm, $tpw, $tabletheadmap);
                    }

                    // The keep-together estimate reads the table layout from the DOM node.
                    $dom[$key] = $elm;

                    $this->keepHTMLBlockTogether($hrc, $key, $elm, $tpx, $tpy, $tpw, $tph, $nobrstack, $appendFragment);

                    // Keep the DOM node in sync with local preprocessing updates.
                    $dom[$key] = $elm;

                    $fragment = $this->dispatchHTMLOpeningTag($hrc, $elm['value'], $key, $tpx, $tpy, $tpw, $tph);
                    if (!$this->captureHTMLFragment($hrc, $fragment)) {
                        $appendFragment($fragment);
                    }

                    $this->finishHTMLOpeningNode($hrc, $key, $elm, $tpx, $tpy, $tpw, $tph, $appendFragment);
                } else { // closing tag
                    $this->processHTMLClosingNode(
                        $hrc,
                        $key,
                        $elm,
                        $tpx,
                        $tpy,
                        $tpw,
                        $tph,
                        $nobrstack,
                        $appendFragment,
                    );
                }
            } else { // Text Content
                // The RTL inter-fragment engine was already offered this node at the
                // top of the loop; reaching here means it declined, so render the text
                // fragment through the forward-cursor path.
                $hrc['currentkey'] = $key;
                $fragment = $this->parseHTMLText($hrc, $key, $tpx, $tpy, $tpw, $tph, $appendFragment);
                if (!$this->captureHTMLFragment($hrc, $fragment)) {
                    $appendFragment($fragment);
                }
            }

            ++$key;
        }

        $rowfragment = $this->settleHTMLInlineBlockRows($hrc, -1);
        if ($rowfragment !== '') {
            $appendFragment($rowfragment);
        }

        if ($this->hasActiveHTMLFloatRow($hrc, $tpy)) {
            $this->flushHTMLFloatRow($hrc, $tpx, $tpy, $tpw);
        }

        $this->endHTMLLangStructElems();
        $this->htmlLangStructKeys = $prevLangStructKeys;
    }

    /**
     * Close the language structure elements of the tags left open.
     */
    protected function endHTMLLangStructElems(): void
    {
        while ($this->htmlLangStructKeys !== []) {
            \array_pop($this->htmlLangStructKeys);
            $this->endStructElem();
        }
    }

    /**
     * Return the THEAD HTML of each table, keyed by the DOM index of the table parent.
     *
     * @param array<int, THTMLDOMNode> $dom
     *
     * @return array<int, string>
     */
    protected function getHTMLTableTheadMap(array $dom): array
    {
        $tabletheadmap = [];
        foreach ($dom as $dkey => $dnode) {
            if (
                !$dnode['tag']
                || $dnode['opening']
                || $dnode['value'] === ''
                || $dnode['value'] !== 'table'
                || $dnode['parent'] <= 0
            ) {
                continue;
            }

            $thead = $this->getHTMLDOMNode($dom, $dkey)['thead'] ?? '';
            if ($thead === '') {
                continue;
            }

            $tabletheadmap[$dnode['parent']] = $thead;
        }

        return $tabletheadmap;
    }

    /**
     * Return the DOM index of the node that follows a hidden element and its children.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param int  $key   DOM index of the hidden opening tag.
     * @param int  $numel Number of DOM nodes.
     * @param bool $self  True for a self-closing tag.
     */
    protected function getHTMLHiddenNodeEnd(array $dom, int $key, int $numel, bool $self): int
    {
        $hidden_node_key = $key;
        if ($self) {
            ++$key; // skip just this self-closing tag
        } else {
            // skip this and all children tags
            while ($key < $numel) {
                $hiddenElm = $this->getHTMLDOMNode($dom, $key);
                if (!\is_array($hiddenElm)) {
                    ++$key;
                    continue;
                }

                if ($hiddenElm['tag'] && !$hiddenElm['opening'] && $hiddenElm['parent'] === $hidden_node_key) {
                    break;
                }

                ++$key; // skip hidden objects
            }
            ++$key;
        }

        return $key;
    }

    /**
     * Apply the page breaks requested before an opening tag and replay the table head
     * when a table row starts on a new page.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param THTMLAttrib $elm DOM node.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     * @param array<int, string> $tabletheadmap THEAD HTML by table parent key.
     * @param callable(string):void $appendFragment
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws PdfException
     * @throws \Throwable
     */
    protected function applyHTMLOpeningPageBreaks(
        array &$hrc,
        int $key,
        array $elm,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
        array $tabletheadmap,
        callable $appendFragment,
    ): void {
        $didpagebreak = false;
        // The pagebreak attribute of a tcpdf tag is the mode of its own page break.
        $tcpdfBreakMode = $elm['value'] === 'tcpdf' ? $this->getHTMLTcpdfPageBreakMode($elm) : null;
        $hasExplicitBreakBefore = $elm['value'] !== 'tcpdf' && ($elm['attribute']['pagebreak'] ?? '') !== '';
        if ($tcpdfBreakMode !== null) {
            $didpagebreak = $this->breakHTMLPageWithOpenBlocks(
                $hrc,
                $tpx,
                $tpy,
                $tpw,
                $appendFragment,
                $tcpdfBreakMode,
            );
        }

        if ($this->applyHTMLNamedPageSemantics($hrc, $elm, $hasExplicitBreakBefore, $tpx, $tpy)) {
            $didpagebreak = $this->breakHTMLPageWithOpenBlocks($hrc, $tpx, $tpy, $tpw, $appendFragment, '');
        }

        if ($hasExplicitBreakBefore) {
            $rawPageBreakBefore = $elm['attribute']['pagebreak'] ?? '';
            $pagebreakbefore = \is_string($rawPageBreakBefore) ? $rawPageBreakBefore : '';
            $didpagebreak =
                $this->breakHTMLPageWithOpenBlocks($hrc, $tpx, $tpy, $tpw, $appendFragment, $pagebreakbefore)
                || $didpagebreak;
        }

        if ($didpagebreak && $elm['value'] === 'tr') {
            $parent = $elm['parent'];
            $theadhtml = $this->getHTMLTableRowReplayHead($hrc, $key, $tabletheadmap);
            if ($theadhtml !== '') {
                $appendFragment($this->replayHTMLTableHead($hrc, $theadhtml, $tpx, $tpy, $tpw, $tph, $parent));
            }
        }
    }

    /**
     * Move a table row to the next page, or split it over the pages, when it does not
     * fit the remaining region height.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param int    $parent DOM index of the row parent.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     * @param array<int, string> $tabletheadmap THEAD HTML by table parent key.
     * @param callable(string):void $appendFragment
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws PdfException
     * @throws \Throwable
     */
    protected function paginateHTMLTableRow(
        array &$hrc,
        int $key,
        int $parent,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
        array $tabletheadmap,
        callable $appendFragment,
    ): void {
        $theadhtml = $this->getHTMLTableRowReplayHead($hrc, $key, $tabletheadmap);
        $rowcells = $this->estimateHTMLTableRowCells($hrc, $key);
        $requiredh = \max($rowcells['height'], $this->estimateHTMLTableHeadKeepHeight($hrc, $key, $parent));
        // The rows covered by a cell spanning them move together when
        // they fit an empty region.
        $grouph = $this->estimateHTMLTableRowGroupHeight($hrc, $key);
        if ($grouph > $requiredh && $grouph <= $this->getHTMLTableRowRegionHeight($hrc, $theadhtml, $parent)) {
            $requiredh = $grouph;
        }

        // The last row moves together with the bottom caption when both
        // fit an empty region.
        $captionh = $this->estimateHTMLTableLastRowCaptionHeight($hrc, $key, $parent);
        if (
            $captionh > 0.0
            && ($requiredh + $captionh)
                <= ($this->getHTMLTableRowRegionHeight($hrc, $theadhtml, $parent) + self::WIDTH_TOLERANCE)
        ) {
            $requiredh += $captionh;
        }

        // Flush any open block-level buffers (e.g. <table border>)
        // onto the current page before this row's page break, so the
        // already rendered rows are committed to this page.
        $region = $this->page->getRegion();
        $regiontop = $region['RY'];
        $remaining = $this->getHTMLRemainingHeight($hrc, $tpy);
        // A row taller than an empty region is split over the pages:
        // it starts here unless too little room is left for its first
        // lines, as kept together by the orphans property.
        $fragmentRow = false;
        if (
            !$this->isHTMLFragmentingCell($hrc)
            && $requiredh > ($this->getHTMLTableRowRegionHeight($hrc, $theadhtml, $parent) + self::WIDTH_TOLERANCE)
            && $this->canFragmentHTMLTableRow($hrc, $key)
        ) {
            $fragmentRow = true;
        }

        $willBreak = false;
        if (
            $requiredh > 0.0
            && $requiredh > ($remaining + self::WIDTH_TOLERANCE)
            && $tpy > ($regiontop + self::WIDTH_TOLERANCE)
            && !$this->isHTMLFragmentingCell($hrc)
            && (!$fragmentRow || $remaining < \max(2.0 * $this->getHTMLLineAdvance($hrc, $key), $rowcells['firstpart']))
        ) {
            $willBreak = true;
        }

        if ($willBreak && $hrc['blockbuf'] !== []) {
            $flush = $this->flushOpenBlockBuffers($hrc, $tpy);
            if ($flush !== '') {
                $appendFragment($flush);
            }
        }

        if ($willBreak && $hrc['tablestack'] !== []) {
            // Frame the section left on this page before the
            // table origin is rebased to the next page's top.
            $tableFrames = $this->renderHTMLOpenTableFramesBeforeBreak($hrc, $tpy);
            if ($tableFrames !== '') {
                $appendFragment($tableFrames);
            }
        }

        // In a split row, a row of a nested table that does not fit moves
        // to the next part of the row.
        $breakout = '';
        if ($willBreak || !$fragmentRow) {
            $breakout = $this->breakHTMLIfNeeded($hrc, $requiredh, $tpx, $tpy, $tpw, $tph, $theadhtml, $parent);
        }

        if ($willBreak && $hrc['blockbuf'] !== []) {
            $this->rebaseHTMLBlockBuffers($hrc, $tpy);
        }

        if ($willBreak && $hrc['tablestack'] !== []) {
            $this->resetHTMLTableStackOnPageBreak($hrc, $tpy);
        }

        $appendFragment($breakout);
        if ($fragmentRow) {
            $this->startHTMLRowFragment($hrc, $theadhtml);
        }
    }

    /**
     * Move a list item, form control or image that does not fit the remaining region
     * height to the next region.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param string $tag Tag name.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     * @param callable(string):void $appendFragment
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws PdfException
     * @throws \Throwable
     */
    protected function fitHTMLInlineBoxInRegion(
        array &$hrc,
        int $key,
        string $tag,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
        callable $appendFragment,
    ): void {
        if (
            $tag === 'li'
            && ($hrc['tablestack'] === [] && $hrc['bcellctx'] === [] || $this->isHTMLFragmentingCell($hrc))
            && $hrc['cellctx']['maxheight'] <= 0.0
        ) {
            $liLineAdvance = $this->getHTMLLineAdvance($hrc, $key);
            if ($liLineAdvance > 0.0) {
                $liRequiredH = $liLineAdvance;
                if ($this->isHTMLListItemTextDeferred(
                    $hrc,
                    $key,
                    $tpy,
                    $hrc['cellctx']['maxwidth'] > 0.0 ? $hrc['cellctx']['maxwidth'] : $tpw,
                )) {
                    // Move the marker together with the text.
                    $liRequiredH = $this->getHTMLRemainingHeight($hrc, $tpy) + $liLineAdvance;
                }

                $appendFragment($this->breakHTMLIfHeightDoesNotFit(
                    $hrc,
                    $liRequiredH,
                    $tpx,
                    $tpy,
                    $tpw,
                    $tph,
                    $appendFragment,
                ));
            }
        }

        if (
            \in_array($tag, ['button', 'img', 'input', 'select', 'textarea'], true)
            && ($hrc['tablestack'] === [] && $hrc['bcellctx'] === [] || $this->isHTMLFragmentingCell($hrc))
            && $hrc['cellctx']['maxheight'] <= 0.0
        ) {
            // Move a form control or image that does not fit the
            // remaining region height to the next region.
            $boxH = $this->estimateHTMLInlineBoxHeight(
                $hrc,
                $key,
                $hrc['cellctx']['maxwidth'] > 0.0 ? $hrc['cellctx']['maxwidth'] : $tpw,
            );
            $appendFragment($this->breakHTMLIfHeightDoesNotFit($hrc, $boxH, $tpx, $tpy, $tpw, $tph, $appendFragment));
        }
    }

    /**
     * Return a table node with its column widths and spacing resolved for the
     * opening tag handler.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param THTMLAttrib $elm Table node.
     * @param float  $tpw Width.
     * @param array<int, string> $tabletheadmap THEAD HTML by table parent key.
     *
     * @return THTMLAttrib
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws PdfException
     * @throws \Throwable
     */
    protected function prepareHTMLTableNode(array &$hrc, int $key, array $elm, float $tpw, array &$tabletheadmap): array
    {
        $elm = $this->getHTMLTableLayoutNode(
            $hrc['dom'],
            $key,
            $elm,
            $tpw > 0 ? $tpw : $hrc['cellctx']['maxwidth'],
            $hrc['cellctx']['basefont'],
        );

        // Ensure replayed THEAD fragments on page breaks keep
        // the exact per-column widths computed for this table.
        if ($elm['value'] === 'table' && $elm['thead'] !== '') {
            $elm['thead'] = $this->injectHTMLTableHeadColWidths($elm['thead'], $elm['pendingcolwidths'] ?? []);
            $tabletheadmap[$key] = $elm['thead'];
        }

        return $elm;
    }

    /**
     * Move a nobr block, or a top-level table with its top caption, to the next page
     * when it does not fit the remaining region height.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param THTMLAttrib $elm DOM node.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     * @param array<int, string> $nobrstack Tags of the open nobr blocks.
     * @param callable(string):void $appendFragment
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws PdfException
     * @throws \Throwable
     */
    protected function keepHTMLBlockTogether(
        array &$hrc,
        int $key,
        array &$elm,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
        array &$nobrstack,
        callable $appendFragment,
    ): void {
        if (($elm['attribute']['nobr'] ?? '') === 'true') {
            if ($nobrstack !== []) {
                $elm['attribute']['nobr'] = '';
            } elseif (!$elm['self']) {
                if ($elm['value'] !== 'tr') {
                    $requiredh = $this->estimateHTMLNobrHeight(
                        $hrc,
                        $key,
                        $tpw > 0.0 ? $tpw : $hrc['cellctx']['maxwidth'],
                    );
                    // A block taller than an empty region cannot be kept
                    // together: it starts where it is.
                    if ($requiredh <= ($this->page->getRegion()['RH'] + self::WIDTH_TOLERANCE)) {
                        $this->breakHTMLWithOpenBlockBuffers($hrc, $requiredh, $tpx, $tpy, $tpw, $tph, $appendFragment);
                    }
                }
                $nobrstack[] = $elm['value'];
            }
        }

        // A top-level table starts on the next page when its top caption
        // does not fit with the first row.
        if (
            $elm['value'] === 'table'
            && $hrc['tablestack'] === []
            && $hrc['bcellctx'] === []
            && $hrc['cellctx']['maxheight'] <= 0.0
        ) {
            $appendFragment($this->breakHTMLIfHeightDoesNotFit(
                $hrc,
                $this->estimateHTMLTableCaptionKeepHeight($hrc, $key),
                $tpx,
                $tpy,
                $tpw,
                $tph,
                $appendFragment,
            ));
        }
    }

    /**
     * Open the language structure element, render the ::before content and apply the
     * page break after a self-closing opening tag.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param THTMLAttrib $elm DOM node.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     * @param callable(string):void $appendFragment
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws PdfException
     * @throws \Throwable
     */
    protected function finishHTMLOpeningNode(
        array &$hrc,
        int $key,
        array $elm,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
        callable $appendFragment,
    ): void {
        if (!$elm['self']) {
            $this->openHTMLLangStructElem($hrc['dom'], $key);
        }

        $this->openHTMLInlineBox($hrc, $key);

        $beforefragment = $this->renderHTMLPseudoGeneratedText(
            $hrc,
            $key,
            'pseudo-before-style',
            $tpx,
            $tpy,
            $tpw,
            $tph,
            $appendFragment,
        );
        if (!$this->captureHTMLFragment($hrc, $beforefragment)) {
            $appendFragment($beforefragment);
        }

        if (
            $elm['self']
            && (isset($elm['attribute']['pagebreakafter']) && $elm['attribute']['pagebreakafter'] !== '')
        ) {
            $this->breakHTMLPageWithOpenBlocks(
                $hrc,
                $tpx,
                $tpy,
                $tpw,
                $appendFragment,
                \is_string($elm['attribute']['pagebreakafter']) ? $elm['attribute']['pagebreakafter'] : 'true',
            );
        }
    }

    /**
     * Render a closing tag with its ::after content and apply its page break after.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param THTMLAttrib $elm DOM node.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     * @param array<int, string> $nobrstack Tags of the open nobr blocks.
     * @param callable(string):void $appendFragment
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws PdfException
     * @throws \Throwable
     */
    protected function processHTMLClosingNode(
        array &$hrc,
        int $key,
        array $elm,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
        array &$nobrstack,
        callable $appendFragment,
    ): void {
        $rowfragment = $this->settleHTMLInlineBlockRows($hrc, $elm['parent']);
        if ($rowfragment !== '') {
            $appendFragment($rowfragment);
        }

        if ($nobrstack !== []) {
            $lastidx = \count($nobrstack) - 1;
            $lastnobr = $nobrstack[$lastidx] ?? null;
            if ($lastnobr === $elm['value']) {
                \array_pop($nobrstack);
            }
        }

        $pseudokey = $elm['parent'];
        $afterfragment = $this->renderHTMLPseudoGeneratedText(
            $hrc,
            $pseudokey,
            'pseudo-after-style',
            $tpx,
            $tpy,
            $tpw,
            $tph,
            $appendFragment,
        );
        if (!$this->captureHTMLFragment($hrc, $afterfragment)) {
            $appendFragment($afterfragment);
        }

        $boxfragment = $this->closeHTMLInlineBox($hrc, $pseudokey, $tpx, $tpy, $tpw);
        if (!$this->captureHTMLFragment($hrc, $boxfragment)) {
            $appendFragment($boxfragment);
        }

        $fragment = $this->dispatchHTMLClosingTag($hrc, $elm['value'], $key, $tpx, $tpy, $tpw, $tph);
        $this->flushHTMLPageOutput($hrc, $appendFragment);
        if (!$this->captureHTMLFragment($hrc, $fragment)) {
            $appendFragment($fragment);
        }

        $this->endHTMLInlineBlockRowItem($hrc, $elm['parent']);

        $this->closeHTMLLangStructElem($elm['parent']);

        if (isset($elm['attribute']['pagebreakafter']) && $elm['attribute']['pagebreakafter'] !== '') {
            $this->breakHTMLPageWithOpenBlocks(
                $hrc,
                $tpx,
                $tpy,
                $tpw,
                $appendFragment,
                \is_string($elm['attribute']['pagebreakafter']) ? $elm['attribute']['pagebreakafter'] : 'true',
            );
        }
    }

    /**
     * Returns the PDF code for the border and background box of an HTML cell.
     *
     * Shared by getHTMLCell() and addHTMLCell(): both derive the same box height
     * fallback when no explicit height is given and use the same point
     * conversions.
     *
     * @param float     $posx        Abscissa of upper-left corner.
     * @param float     $posy        Ordinate of upper-left corner.
     * @param float     $cellwidth   Cell width.
     * @param float     $height      Explicit cell height, or <= 0 to derive it.
     * @param float     $tpy         Current vertical pen position after rendering.
     * @param float     $contenty    Top ordinate of the content area.
     * @param float     $offseth     Vertical content offset (padding/border).
     * @param array<int|string, StyleDataOpt> $graphStyles Normalized cell border styles.
     * @param TCellDef  $cellctx     Cell parameters for padding, margin etc.
     *
     * @return string
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     */
    protected function buildHTMLCellBorderBox(
        float $posx,
        float $posy,
        float $cellwidth,
        float $height,
        float $tpy,
        float $contenty,
        float $offseth,
        array $graphStyles,
        array $cellctx,
    ): string {
        $boxheight = $height;
        if ($boxheight <= 0) {
            $curfont = $this->font->getCurrentFont();
            $fontHeight = $curfont['height'];
            $lineh = $this->toUnit($fontHeight);
            $boxheight = \max($lineh, $tpy - $contenty + $lineh + $offseth);
        }

        return $this->drawCell(
            $this->toPoints($posx),
            $this->toYPoints($posy),
            $this->toPoints($cellwidth),
            $this->toPoints($boxheight),
            $graphStyles,
            $cellctx,
        );
    }

    /**
     * Records the bottom of the HTML block just rendered: the cursor, the pending
     * inline line, the bottom padding and margin, and at least the explicit height
     * when the block ends on its first page.
     *
     * @param THTMLRenderContext $hrc     HTML render context.
     * @param TCellDef           $cellctx Cell parameters for padding, margin etc.
     *
     * @throws \Com\Tecnick\Pdf\Page\Exception
     */
    protected function setHTMLCellEnd(
        array &$hrc,
        float $tpx,
        float $tpy,
        array $cellctx,
        float $posy,
        float $height,
        int $startpid,
    ): void {
        $endy = $tpy;
        if ($tpx > ($hrc['cellctx']['originx'] + self::WIDTH_TOLERANCE)) {
            $endy += \max(0.0, $hrc['cellctx']['lineadvance']);
        }

        $endy += $this->toUnit($cellctx['margin']['B'] + $cellctx['padding']['B']);
        $endpid = (int) $this->page->getPageId();
        if ($height > 0.0 && $endpid === $startpid) {
            $endy = \max($endy, $posy + $height);
        }

        $this->htmlCellEnd = ['page' => $endpid, 'y' => $endy];
    }

    /**
     * Returns the page and the ordinate (user units) of the bottom of the last block
     * rendered by getHTMLCell() or addHTMLCell(). A following block placed at this
     * ordinate on this page starts right below it. The page is -1 before the first call.
     *
     * @return array{page: int, y: float}
     */
    public function getLastHTMLCellEnd(): array
    {
        return $this->htmlCellEnd;
    }

    /**
     * Returns the PDF code to render an HTML block inside a rectangular cell.
     * The content is laid out on the current page: content taller than the
     * remaining region continues below it. Use addHTMLCell() for content that
     * continues on the following pages.
     *
     * @param string      $html        HTML code to be processed.
     * @param float       $posx        Abscissa of upper-left corner.
     * @param float       $posy        Ordinate of upper-left corner.
     * @param float       $width       Width.
     * @param float       $height      Height.
     * @param ?TCellDef   $cell        Optional to overwrite cell parameters for padding, margin etc.
     *                                 The margin and padding values are in points.
     * @param array<int|string, BorderStyle> $styles Cell border styles (see: getCurrentStyleArray).
     *
     * @return string
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws PdfException
     * @throws \Throwable
     */
    public function getHTMLCell(
        string $html,
        float $posx = 0,
        float $posy = 0,
        float $width = 0,
        float $height = 0,
        ?array $cell = null,
        array $styles = [],
    ): string {
        $out = '';
        if ($this->htmlCellDepth === 0) {
            $this->htmlDestLog = [];
        }

        ++$this->htmlCellDepth;
        $callerfont = $this->captureHTMLCallerFontState();
        $this->htmlLeadWordSeparator = false;
        $this->htmlWordBreakWritten = false;

        $dom = $this->getHTMLDOM($html);

        $hrc = $this->newHTMLRenderContext($dom);

        $drawcell = $styles !== [];
        $graphStyles = $this->normalizeHTMLGraphStyleMap($styles);
        $cellctx = $this->adjustMinCellPadding($graphStyles, $cell);

        $cbox = $this->getHTMLCellContentBox($posx, $posy, $width, $height, $cellctx);
        $cellwidth = $cbox['cellwidth'];
        $offseth = $cbox['offseth'];
        $contentx = $cbox['contentx'];
        $contenty = $cbox['contenty'];
        $contentw = $cbox['contentw'];
        $contenth = $cbox['contenth'];

        $tpx = $contentx;
        $tpy = $contenty;
        $tpw = $contentw;
        $tph = $contenth;

        $startpid = (int) $this->page->getPageId();
        $this->initHTMLCellContext($hrc, $contentx, $contenty, $contentw, $contenth);
        $savedSinglePage = $this->htmlSinglePage;
        $this->htmlSinglePage = true;
        // The cell content is a q/Q group, so the caller graphics state is unchanged after it.
        $gsave = $this->graph->getStartTransform();
        try {
            $this->renderHTMLCellFragments($hrc, $tpx, $tpy, $tpw, $tph, static function (string $fragment) use (
                &$out,
            ): void {
                $out .= $fragment;
            });
            $this->setHTMLCellEnd($hrc, $tpx, $tpy, $cellctx, $posy, $height, $startpid);

            if ($drawcell) {
                $out =
                    $this->buildHTMLCellBorderBox(
                        $posx,
                        $posy,
                        $cellwidth,
                        $height,
                        $tpy,
                        $contenty,
                        $offseth,
                        $graphStyles,
                        $cellctx,
                    ) . $out;
            }
        } finally {
            $this->htmlSinglePage = $savedSinglePage;
            $grestore = $this->graph->getStopTransform();
            --$this->htmlCellDepth;
        }

        $this->clearHTMLCellContext($hrc);
        $out = $out === '' ? '' : $gsave . $out . $grestore;

        return $out . $this->restoreHTMLCallerFontState($callerfont);
    }

    /**
     * Adds an HTML block inside a rectangular cell.
     * Accounts for automatic page and region breaks while appending
     * page-specific content directly to each affected page stream.
     *
     * @param string      $html        HTML code to be processed.
     * @param float       $posx        Abscissa of upper-left corner.
     * @param float       $posy        Ordinate of upper-left corner.
     * @param float       $width       Width.
     * @param float       $height      Height.
     * @param ?TCellDef   $cell        Optional to overwrite cell parameters for padding, margin etc.
     *                                 The margin and padding values are in points.
     * @param array<int|string, BorderStyle> $styles Cell border styles (see: getCurrentStyleArray).
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws PdfException
     * @throws \Throwable
     */
    public function addHTMLCell(
        string $html,
        float $posx = 0,
        float $posy = 0,
        float $width = 0,
        float $height = 0,
        ?array $cell = null,
        array $styles = [],
    ): void {
        if ($this->htmlCellDepth === 0) {
            $this->htmlDestLog = [];
        }

        ++$this->htmlCellDepth;
        $callerfont = $this->captureHTMLCallerFontState();
        $this->htmlLeadWordSeparator = false;
        $this->htmlWordBreakWritten = false;
        $dom = $this->getHTMLDOM($html);
        $hrc = $this->newHTMLRenderContext($dom);
        $outbypage = [];
        $startpid = $this->page->getPageId();

        $appendFragment = function (string $fragment) use (&$outbypage): void {
            if ($fragment === '') {
                return;
            }

            $pid = (int) $this->page->getPageId();
            // The closure appends to the same page bucket on every call, so the
            // accumulated value must be preserved.
            $outbypage[$pid] = ($outbypage[$pid] ?? '') . $fragment;
        };

        $drawcell = $styles !== [];
        $graphStyles = $this->normalizeHTMLGraphStyleMap($styles);
        $cellctx = $this->adjustMinCellPadding($graphStyles, $cell);

        $cbox = $this->getHTMLCellContentBox($posx, $posy, $width, $height, $cellctx);
        $cellwidth = $cbox['cellwidth'];
        $offseth = $cbox['offseth'];
        $contentx = $cbox['contentx'];
        $contenty = $cbox['contenty'];
        $contentw = $cbox['contentw'];
        $contenth = $cbox['contenth'];

        $tpx = $contentx;
        $tpy = $contenty;
        $tpw = $contentw;
        $tph = $contenth;

        $this->initHTMLCellContext($hrc, $contentx, $contenty, $contentw, $contenth);
        // The cell content of each page is a q/Q group, so the caller graphics state is unchanged after it.
        $gsave = $this->graph->getStartTransform();
        try {
            $this->renderHTMLCellFragments($hrc, $tpx, $tpy, $tpw, $tph, $appendFragment);
            $this->setHTMLCellEnd($hrc, $tpx, $tpy, $cellctx, $posy, $height, $startpid);

            $multipage = \count($outbypage) > 1;
            if ($drawcell && !($multipage && $height <= 0)) {
                $cellout = $this->buildHTMLCellBorderBox(
                    $posx,
                    $posy,
                    $cellwidth,
                    $height,
                    $tpy,
                    $contenty,
                    $offseth,
                    $graphStyles,
                    $cellctx,
                );

                $outbypage[$startpid] = $cellout . ($outbypage[$startpid] ?? '');
            }
        } finally {
            $grestore = $this->graph->getStopTransform();
            --$this->htmlCellDepth;
        }

        $this->clearHTMLCellContext($hrc);
        foreach ($outbypage as $pid => $pageout) {
            if ($pageout === '') {
                continue;
            }

            $outbypage[$pid] = $gsave . $pageout . $grestore;
        }

        $restorefontout = $this->restoreHTMLCallerFontState($callerfont);
        if ($restorefontout !== '') {
            $endpid = $this->page->getPageId();
            $outbypage[$endpid] = ($outbypage[$endpid] ?? '') . $restorefontout;
        }

        foreach ($outbypage as $pid => $pageout) {
            $this->page->addContent($pageout, (int) $pid);
        }
    }
}
