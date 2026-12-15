<?php

declare(strict_types=1);

/**
 * PageFlow.php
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
 * Com\Tecnick\Pdf\HTML\PageFlow
 *
 * HTML page and region breaks, open block buffers and table row fragments.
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
 * @phpstan-import-type THTMLRowSegment from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLRenderContext from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLRadii from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLTableState from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type BorderStyle from \Com\Tecnick\Pdf\CSS
 */
trait PageFlow
{
    /**
     * Move to the next page region and returns the page ID.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function pageBreak(): int
    {
        $pid = (int) $this->page->getPageId();
        $this->page->getNextRegion($pid);
        $cpid = (int) $this->page->getPageId();
        if ($cpid > $pid) {
            $pid = $cpid;
            $this->setPageContext($pid);
        }
        return $pid;
    }

    /**
     * Return the remaining vertical space in the current region or explicit cell box.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     *
     * @throws \Com\Tecnick\Pdf\Page\Exception
     */
    protected function getHTMLRemainingHeight(array &$hrc, float $tpy): float
    {
        $region = $this->page->getRegion();
        $regionY = $region['RY'];
        $regionH = $region['RH'];
        $remaining = $regionY + $regionH - $tpy;

        $cellCtx = $hrc['cellctx'];
        if ($cellCtx['maxheight'] > 0.0) {
            $remaining = \min($remaining, $cellCtx['originy'] + $cellCtx['maxheight'] - $tpy);
        }

        $lastcell = \array_key_last($hrc['bcellctx']);
        if ($lastcell !== null && $this->isHTMLFragmentingCell($hrc)) {
            // The bottom padding of the cell stays on the page.
            $remaining -= ($hrc['bcellctx'][$lastcell] ?? ['padding' => ['B' => 0.0]])['padding']['B'];
        }

        return \max(0.0, $remaining);
    }

    /**
     * Returns the ordinate of the top of the current flow area: the content top of
     * the current part of a cell of a split table row, or the top of the region.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     *
     * @throws \Com\Tecnick\Pdf\Page\Exception
     */
    protected function getHTMLFlowTop(array $hrc): float
    {
        $regiontop = $this->page->getRegion()['RY'];
        if (!$this->isHTMLFragmentingCell($hrc)) {
            return $regiontop;
        }

        $cellidx = \array_key_last($hrc['bcellctx']);
        $cell = $cellidx === null ? null : $hrc['bcellctx'][$cellidx] ?? null;
        $frag = $hrc['tablestack'][$this->getHTMLFragmentingTableIndex($hrc)]['frag'] ?? null;
        $segment = $cell === null ? null : $frag['segments'][$cell['segindex'] ?? 0] ?? null;
        if ($cell === null || $segment === null) {
            return $regiontop;
        }

        return $segment['top'] + $cell['padding']['T'];
    }

    /**
     * Whether a region break would advance somewhere new: another writable
     * region on the current page, or, on the last region, a fresh page added by
     * the automatic page break.
     *
     * A paragraph taller than its region is split only when there is somewhere
     * for the remainder to go: the lines that fit render in place and the rest
     * continues in the next region or page. On the last region with automatic
     * page break disabled there is nowhere to advance and the paragraph flows
     * in place.
     *
     * @throws \Com\Tecnick\Pdf\Page\Exception
     */
    protected function htmlCanAdvanceRegion(): bool
    {
        if ($this->htmlSinglePage) {
            return false;
        }

        $page = $this->page->getPage();
        $current = (int) $page['currentRegion'];
        if (\array_key_exists($current + 1, $page['region'])) {
            return true;
        }

        return $this->page->isAutoPageBreakEnabled();
    }

    /**
     * Break to the next page region when the required height does not fit.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param string $thead Table header HTML replayed after the break.
     * @param int $tablekey DOM key of the table of the header, or -1 to keep the active font.
     *
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws \Throwable
     */
    protected function breakHTMLIfNeeded(
        array &$hrc,
        float $requiredh,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
        string $thead = '',
        int $tablekey = -1,
    ): string {
        if ($requiredh <= 0.0 || $this->htmlSinglePage) {
            return '';
        }

        if ($this->isHTMLFragmentingCell($hrc)) {
            if ($requiredh <= ($this->getHTMLRemainingHeight($hrc, $tpy) + self::WIDTH_TOLERANCE)) {
                return '';
            }

            $this->advanceHTMLTableCellSegment($hrc, $tpx, $tpy, $tpw, $tph);
            return '';
        }

        $region = $this->page->getRegion();
        $regiontop = $region['RY'];
        $remaining = $this->getHTMLRemainingHeight($hrc, $tpy);
        if ($requiredh <= ($remaining + self::WIDTH_TOLERANCE) || $tpy <= ($regiontop + self::WIDTH_TOLERANCE)) {
            return '';
        }

        $oldRX = $region['RX'];
        $oldRY = $region['RY'];
        $oldRW = $region['RW'];
        $oldpid = (int) $this->page->getPageId();
        $this->pageBreak();
        $region = $this->page->getRegion();
        $newpid = (int) $this->page->getPageId();
        $newRY = $region['RY'];

        // pageBreak() is a no-op when automatic page break is disabled and there
        // is no further region or page: getNextPage() returns the same page and
        // region, and the cursor is left where it is. A real break always changes
        // the page id or the region origin.
        if (
            $newpid === $oldpid
            && \abs($region['RX'] - $oldRX) <= self::WIDTH_TOLERANCE
            && \abs($newRY - $oldRY) <= self::WIDTH_TOLERANCE
        ) {
            return '';
        }

        $rxDelta = $region['RX'] - $oldRX;
        $rwDelta = $region['RW'] - $oldRW;

        $cellCtx = $hrc['cellctx'];
        $cellCtx['originy'] = $newRY;
        $cellCtx['originx'] += $rxDelta;
        $cellCtx['regionoffset'] = ($cellCtx['regionoffset'] ?? 0.0) + $rxDelta;
        // Adapt the writable width to the new region: regions of differing width
        // (no-write page regions) each carry their own RW. Equal-width layouts
        // (multi-column, plain page breaks) have rwDelta == 0 and are untouched.
        if ($cellCtx['maxwidth'] > 0.0 && \abs($rwDelta) > self::WIDTH_TOLERANCE) {
            $cellCtx['maxwidth'] = \max(0.0, $cellCtx['maxwidth'] + $rwDelta);
        }

        $hrc['cellctx'] = $cellCtx;

        $tpy = $newRY;
        $this->resetHTMLLineCursor($hrc, $tpx, $tpw);

        return $thead === '' ? '' : $this->replayHTMLTableHead($hrc, $thead, $tpx, $tpy, $tpw, $tph, $tablekey);
    }

    /**
     * Render the partial styled rectangles for all currently-open block-level
     * buffers up to the given vertical position, reset their accumulated
     * content, and return the concatenated PDF code for the caller to emit onto
     * the current page before the page break.
     *
     * Buffers are rendered innermost-first, so nested blocks stay wrapped inside
     * their outer block's rectangle. The caller updates each remaining buffer's
     * `by` to the new region top after the page break. Only the buffers opened at a
     * table cell depth from $mindepth to $maxdepth are flushed.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     *
     * @throws \Com\Tecnick\Pdf\Page\Exception
     */
    protected function flushOpenBlockBuffers(
        array &$hrc,
        float $tpy,
        int $mindepth = 0,
        int $maxdepth = \PHP_INT_MAX,
    ): string {
        if ($hrc['blockbuf'] === []) {
            return '';
        }

        // Extend the partial rectangle bottom to the page region bottom so the
        // styled block (background/border) is continuous across the page break.
        // Each buffer's `by` is reset to the new region top after the break, so
        // the next page's rectangle abuts this one.
        $pageBottom = $tpy + $this->getHTMLRemainingHeight($hrc, $tpy);

        $rendered = '';
        for ($i = \count($hrc['blockbuf']) - 1; $i >= 0; --$i) {
            $blk = $hrc['blockbuf'][$i] ?? null;
            if (!\is_array($blk)) {
                continue;
            }

            $celldepth = $blk['celldepth'];
            if ($celldepth < $mindepth || $celldepth > $maxdepth) {
                continue;
            }

            if ($blk['row'] ?? false) {
                $blk['buffer'] = $this->alignHTMLFlushedInlineBlockRow($hrc, $i, $blk['buffer']);
            }

            $openkey = (int) $blk['openkey'];
            // For <table> blocks the outer border ends at the last rendered
            // row's bottom rather than the page region bottom: row borders draw
            // their own horizontals and the next page replays the head with its
            // own top border.
            $isTable = $openkey >= 0 && ($hrc['dom'][$openkey]['value'] ?? '') === 'table';
            $blockBottom = $isTable ? $tpy : $pageBottom;
            $partialHeight = $blockBottom - $blk['by'];
            $content = $blk['buffer'] . $rendered;
            if ($blk['bw'] > 0.0 && $partialHeight > 0.0) {
                // Height-only buffers (decorate=false) carry no own
                // background/border to paint on the split rectangle.
                $decorate = $blk['decorate'];
                $bstyles = $decorate && $openkey >= 0 ? $this->getHTMLTableCellBorderStyles($hrc, $openkey) : [];
                $fillstyle = $decorate && $openkey >= 0 ? $this->getHTMLTableCellFillStyle($hrc, $openkey) : null;
                if ($isTable) {
                    // Keep table border ownership in parseHTMLTagCLOSEtable();
                    // page-split block flush must paint only the background.
                    $bstyles = [];
                }
                $rendered = $this->renderHTMLTableCell(
                    $blk['bx'],
                    $blk['by'],
                    $blk['bw'],
                    $partialHeight,
                    $partialHeight,
                    'top',
                    $this->sliceHTMLCellBorderStyles($bstyles, $blk['split'] ?? false, true),
                    $fillstyle,
                    $content,
                    $this->getHTMLBlockBufferRadii($blk, $partialHeight, false),
                );
                $blk['split'] = true;
            } else {
                $rendered = $content;
            }

            $blk['buffer'] = '';
            $hrc['blockbuf'][$i] = $blk;
        }

        return $rendered;
    }

    /**
     * After a page break with one or more HTML tables open, reset each open
     * table's per-page top references (`originy`, `rowtop`) to the new region
     * top.
     *
     * The cells of the outermost table spanning rows that continue on the new page,
     * painted on the previous page by renderHTMLOpenTableFramesBeforeBreak(), continue
     * from the new row top. The other in-progress rowspan cells are dropped.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     */
    protected function resetHTMLTableStackOnPageBreak(array &$hrc, float $tpy): void
    {
        // In a fragmenting row the tables are moved by advanceHTMLTableCellSegment().
        if ($hrc['tablestack'] === [] || $this->isHTMLFragmentingCell($hrc)) {
            return;
        }

        // Account for region offset changes (e.g., multi-column layout shifts).
        $currentOffset = $hrc['cellctx']['regionoffset'] ?? 0.0;

        $tableStack = &$hrc['tablestack'];
        foreach ($tableStack as $tidx => $table) {
            $cellspacing = $table['cellspacingv'];
            $table['originy'] = $tpy;
            $table['framecontinued'] = true;
            $table['captiontopy'] = $tpy;
            $table['rowtop'] = $tpy + $cellspacing;
            $table['rowheight'] = 0.0;
            $table['cells'] = [];
            $rowspans = [];
            foreach ($tidx === 0 ? $table['rowspans'] : [] as $cell) {
                if (!($cell['continued'] ?? false)) {
                    continue;
                }

                $cell['rowtop'] = $table['rowtop'];
                $cell['usedheight'] = 0.0;
                $cell['contenth'] = 0.0;
                $rowspans[] = $cell;
            }

            $table['rowspans'] = $rowspans;

            // Adjust table originx if region offset has changed since table opened.
            // This handles multi-column/multi-page layouts where content shifts horizontally.
            $table += ['regionoffset' => $currentOffset];
            $savedOffset = $table['regionoffset'];
            $offsetDelta = $currentOffset - $savedOffset;
            if ($offsetDelta !== 0.0) {
                $table['originx'] += $offsetDelta;
                $table['regionoffset'] = $currentOffset;
            }

            $tableStack[$tidx] = $table;
        }
    }

    /**
     * Sets the top of the open block buffers to the given ordinate after a page or
     * region break. In a split table row they are moved by
     * advanceHTMLTableCellSegment() and createHTMLRowSegment().
     *
     * @param THTMLRenderContext $hrc HTML render context.
     */
    protected function rebaseHTMLBlockBuffers(array &$hrc, float $tpy): void
    {
        if ($this->isHTMLFragmentingCell($hrc)) {
            return;
        }

        foreach ($hrc['blockbuf'] as $bidx => $blkEntry) {
            $blkEntry['by'] = $tpy;
            $hrc['blockbuf'][$bidx] = $blkEntry;
        }
    }

    /**
     * Returns the height an empty region leaves to a table row: the region height less
     * the repeated table head.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $tablekey DOM key of the table node, or -1 to keep the active font.
     *
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Throwable
     */
    protected function getHTMLTableRowRegionHeight(array &$hrc, string $thead, int $tablekey = -1): float
    {
        $region = $this->page->getRegion();
        $height = $region['RH'];
        if ($thead !== '') {
            $height -= $this->estimateHTMLTableHeadHeight($hrc, $thead, $tablekey);
        }

        return \max(0.0, $height);
    }

    /**
     * Returns the table head HTML replayed before the given row after a page break:
     * empty for a row of the table head, which is drawn itself.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $trkey DOM key of the opening <tr> tag.
     * @param array<int, string> $tabletheadmap Table head HTML keyed by the DOM key of its table.
     */
    protected function getHTMLTableRowReplayHead(array &$hrc, int $trkey, array $tabletheadmap): string
    {
        $row = $this->getHTMLDOMNode($hrc['dom'], $trkey);
        if ($row === null || $row['thead'] === 'true') {
            return '';
        }

        $parent = $row['parent'];
        $table = $this->getHTMLDOMNode($hrc['dom'], $parent);
        if ($table !== null && $table['thead'] !== '') {
            return $table['thead'];
        }

        return $tabletheadmap[$parent] ?? '';
    }

    /**
     * Returns the height that keeps the table head together with the first body row,
     * when the given row is the first row of the table head; 0 otherwise, or when the
     * head and the first body row do not fit an empty region together.
     *
     * The first body row counts with the rows its cells span, or with its first part
     * when it can be split over the pages.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $trkey DOM key of the opening <tr> tag.
     * @param int $tablekey DOM key of the table node.
     *
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Throwable
     */
    protected function estimateHTMLTableHeadKeepHeight(array &$hrc, int $trkey, int $tablekey): float
    {
        $row = $this->getHTMLDOMNode($hrc['dom'], $trkey);
        if ($row === null || $row['thead'] !== 'true') {
            return 0.0;
        }

        $rows = $this->getHTMLTableRowKeys($hrc, $tablekey);
        if (($rows[0] ?? -1) !== $trkey) {
            return 0.0;
        }

        $headh = 0.0;
        $bodykey = -1;
        foreach ($rows as $rowkey) {
            if (($hrc['dom'][$rowkey]['thead'] ?? '') !== 'true') {
                $bodykey = $rowkey;
                break;
            }

            $headh += $this->estimateHTMLTableRowCells($hrc, $rowkey)['height'];
        }

        if ($bodykey < 0) {
            return 0.0;
        }

        $regionh = $this->page->getRegion()['RH'];
        $keeph = $headh + $this->estimateHTMLTableRowStartHeight($hrc, $bodykey, $regionh - $headh);

        return $keeph > ($regionh + self::WIDTH_TOLERANCE) ? 0.0 : $keeph;
    }

    /**
     * Returns the height of the bottom caption of a table when the given row is the last
     * row of the table; 0 otherwise.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $trkey DOM key of the opening <tr> tag.
     * @param int $tablekey DOM key of the table node.
     *
     * @throws \Throwable
     */
    protected function estimateHTMLTableLastRowCaptionHeight(array &$hrc, int $trkey, int $tablekey): float
    {
        $caption = $this->getHTMLDOMNode($hrc['dom'], $tablekey)['caption-bottom-html'] ?? '';
        if ($caption === '') {
            return 0.0;
        }

        $rows = $this->getHTMLTableRowKeys($hrc, $tablekey);
        if (($rows[\count($rows) - 1] ?? -1) !== $trkey) {
            return 0.0;
        }

        $callerfont = $this->captureHTMLCallerFontState();
        try {
            return $this->estimateHTMLTableCaptionHeight($hrc, $caption, $tablekey);
        } finally {
            $this->restoreHTMLCallerFontState($callerfont);
        }
    }

    /**
     * Returns the height a table row needs where it starts: the row with the rows its
     * cells span, or its first part when it is taller than the given height and can be
     * split over the pages.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $trkey DOM key of the opening <tr> tag.
     * @param float $availh Height available to the row.
     *
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Throwable
     */
    protected function estimateHTMLTableRowStartHeight(array &$hrc, int $trkey, float $availh): float
    {
        $cells = $this->estimateHTMLTableRowCells($hrc, $trkey);
        $height = \max($cells['height'], $this->estimateHTMLTableRowGroupHeight($hrc, $trkey));
        if ($height > $availh && $this->canFragmentHTMLTableRow($hrc, $trkey)) {
            return \max(2.0 * $this->getHTMLLineAdvance($hrc, $trkey), $cells['firstpart']);
        }

        return $height;
    }

    /**
     * Returns the height that keeps the top caption of a table together with its first
     * row, or with its head and first body row; 0 for a table without a top caption.
     *
     * When they do not fit an empty region together, the caption is kept with the first
     * lines of the first row only.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $tablekey DOM key of the opening <table> tag.
     *
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Throwable
     */
    protected function estimateHTMLTableCaptionKeepHeight(array &$hrc, int $tablekey): float
    {
        $caption = $this->getHTMLDOMNode($hrc['dom'], $tablekey)['caption-top-html'] ?? '';
        if ($caption === '') {
            return 0.0;
        }

        $regionh = $this->page->getRegion()['RH'];
        $callerfont = $this->captureHTMLCallerFontState();
        try {
            $captionh = $this->estimateHTMLTableCaptionHeight($hrc, $caption, $tablekey);
            $first = $this->getHTMLTableRowKeys($hrc, $tablekey)[0] ?? -1;
            if ($first < 0) {
                return $captionh;
            }

            $rowh = $this->estimateHTMLTableHeadKeepHeight($hrc, $first, $tablekey);
            if ($rowh <= 0.0) {
                $rowh = $this->estimateHTMLTableRowStartHeight($hrc, $first, $regionh - $captionh);
            }

            if (($captionh + $rowh) > ($regionh + self::WIDTH_TOLERANCE)) {
                $rowh = \max(
                    2.0 * $this->getHTMLLineAdvance($hrc, $first),
                    $this->estimateHTMLTableRowCells($hrc, $first)['firstpart'],
                );
            }
        } finally {
            $this->restoreHTMLCallerFontState($callerfont);
        }

        return \min($captionh + $rowh, $regionh);
    }

    /**
     * Returns the DOM keys of the opening <tr> tags of a table, in document order,
     * excluding the rows of nested tables.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $tablekey DOM key of the opening <table> tag.
     *
     * @return list<int>
     */
    protected function getHTMLTableRowKeys(array &$hrc, int $tablekey): array
    {
        $rows = [];
        $depth = 0;
        $numel = \count($hrc['dom']);
        for ($key = $tablekey + 1; $key < $numel; ++$key) {
            $node = $hrc['dom'][$key] ?? null;
            if (!\is_array($node) || !$node['tag']) {
                continue;
            }

            if ($node['value'] === 'table') {
                if (!$node['opening'] && $depth === 0) {
                    break;
                }

                $depth += $node['opening'] ? 1 : -1;
                continue;
            }

            if ($depth === 0 && $node['opening'] && $node['value'] === 'tr') {
                $rows[] = $key;
            }
        }

        return $rows;
    }

    /**
     * Returns true when the table row can be split over the pages: a row of a table
     * that is not inside a table cell, without cells spanning other rows, with a next
     * region or page to continue on.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $trkey DOM key of the opening <tr> tag.
     *
     * @throws \Com\Tecnick\Pdf\Page\Exception
     */
    protected function canFragmentHTMLTableRow(array &$hrc, int $trkey): bool
    {
        $table = $hrc['tablestack'][\array_key_last($hrc['tablestack']) ?? -1] ?? null;
        if (
            $table === null
            || $hrc['bcellctx'] !== []
            || $table['rowspans'] !== []
            || $this->htmlSinglePage
            || !$this->htmlCanAdvanceRegion()
        ) {
            return false;
        }

        $numel = \count($hrc['dom']);
        $depth = 0;
        for ($key = $trkey + 1; $key < $numel; ++$key) {
            $node = $this->getHTMLDOMNode($hrc['dom'], $key);
            if ($node === null || !$node['tag']) {
                continue;
            }

            if ($node['value'] === 'table') {
                $depth += $node['opening'] ? 1 : -1;
                continue;
            }

            if ($depth > 0) {
                continue;
            }

            if ($node['value'] === 'tr') {
                break;
            }

            if ($node['opening'] && ($node['value'] === 'td' || $node['value'] === 'th')) {
                if ($this->getHTMLTableCellSpanAttr($node, 'rowspan') > 1) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Returns the estimated height of the rows covered by the cells of a table row
     * that span more than one row, from that row; 0 when no cell spans rows.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $trkey DOM key of the opening <tr> tag.
     *
     * @throws \Throwable
     */
    protected function estimateHTMLTableRowGroupHeight(array &$hrc, int $trkey): float
    {
        $span = 1;
        $rows = [];
        $depth = 0;
        $numel = \count($hrc['dom']);
        for ($key = $trkey; $key < $numel; ++$key) {
            $node = $hrc['dom'][$key] ?? null;
            if (!\is_array($node) || !$node['tag']) {
                continue;
            }

            if ($node['value'] === 'table') {
                if (!$node['opening'] && $depth === 0) {
                    break;
                }

                $depth += $node['opening'] ? 1 : -1;
                continue;
            }

            if ($depth > 0 || !$node['opening']) {
                continue;
            }

            $node = $this->getHTMLDOMNode($hrc['dom'], $key);
            if ($node === null) {
                continue;
            }

            if ($node['value'] === 'tr') {
                if (\count($rows) >= $span) {
                    break;
                }

                $rows[] = $key;
                continue;
            }

            if (\count($rows) === 1 && ($node['value'] === 'td' || $node['value'] === 'th')) {
                $span = \max($span, $this->getHTMLTableCellSpanAttr($node, 'rowspan'));
            }
        }

        if ($span < 2) {
            return 0.0;
        }

        $tidx = \array_key_last($hrc['tablestack']);
        $spacing = $tidx === null ? 0.0 : $hrc['tablestack'][$tidx]['cellspacingv'] ?? 0.0;
        // Each row takes the height of its own cells; a cell spanning more rows adds
        // what exceeds the rows it covers to the last of them.
        $heights = [];
        $spans = [];
        foreach ($rows as $idx => $rowkey) {
            $cells = $this->estimateHTMLTableRowCells($hrc, $rowkey);
            $heights[$idx] = $cells['ownheight'];
            foreach ($cells['spans'] as $span) {
                $spans[] = ['first' => $idx, 'rows' => $span['rows'], 'height' => $span['height']];
            }
        }

        // Shorter spans first, so that a longer span covers the rows they extended.
        \usort($spans, static fn(array $sa, array $sb): int => $sa['rows'] <=> $sb['rows']);
        $last = \count($heights) - 1;
        foreach ($spans as $span) {
            $end = \min($last, $span['first'] + $span['rows'] - 1);
            $covered = ($end - $span['first']) * $spacing;
            for ($idx = $span['first']; $idx <= $end; ++$idx) {
                $covered += $heights[$idx] ?? 0.0;
            }

            if ($span['height'] > $covered) {
                $heights[$end] = ($heights[$end] ?? 0.0) + $span['height'] - $covered;
            }
        }

        return \array_sum($heights) + (\count($heights) * $spacing);
    }

    /**
     * Marks the row that starts at the current table row top as split over the pages:
     * its first part is the rest of the current region.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param string $thead Table head repeated at the top of the next parts.
     *
     * @throws \Com\Tecnick\Pdf\Page\Exception
     */
    protected function startHTMLRowFragment(array &$hrc, string $thead): void
    {
        $tidx = \array_key_last($hrc['tablestack']);
        $table = $tidx === null ? null : $hrc['tablestack'][$tidx] ?? null;
        if ($tidx === null || $table === null) {
            return;
        }

        $region = $this->page->getRegion();
        $table['frag'] = [
            'segments' => [
                0 => [
                    'pid' => (int) $this->page->getPageId(),
                    'region' => (int) $this->page->getPage()['currentRegion'],
                    'rx' => $region['RX'],
                    'tabletop' => $table['originy'],
                    'top' => $table['rowtop'],
                    'bottom' => $region['RY'] + $region['RH'],
                ],
            ],
            'thead' => $thead,
        ];
        $hrc['tablestack'][$tidx] = $table;
    }

    /**
     * Paints a table row split over the pages: each part of each cell with its fill,
     * its content and its borders, without the bottom edge before a break and the top
     * edge after it, and the table frame of the pages left. The table continues below
     * the last part.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     *
     * @return string PDF code of the last part.
     *
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Throwable
     */
    protected function closeHTMLFragmentedRow(array &$hrc, int $tableidx, float &$tpx, float &$tpy, float &$tpw): string
    {
        $table = $hrc['tablestack'][$tableidx] ?? null;
        $frag = $table['frag'] ?? null;
        if ($table === null || $frag === null) {
            return '';
        }

        $segments = $frag['segments'];
        $first = $segments[0] ?? null;
        if ($first === null) {
            return '';
        }

        $cellOffset = $hrc['cellctx']['regionoffset'] ?? 0.0;
        $last = 0;
        foreach ($table['cells'] as $cell) {
            $last = \max($last, $cell['lastseg'] ?? 0);
        }

        $lastseg = $segments[$last] ?? $first;
        $lastbottom = $last === 0 ? $table['rowtop'] : $lastseg['top'];
        foreach ($table['cells'] as $cell) {
            if (($cell['lastseg'] ?? 0) !== $last) {
                continue;
            }

            $lastbottom = \max($lastbottom, $cell['lastbottom'] ?? 0.0);
            if ($last === 0) {
                $lastbottom = \max($lastbottom, $table['rowtop'] + ($cell['minheight'] ?? 0.0));
            }
        }

        $out = '';
        for ($seg = 0; $seg <= $last; ++$seg) {
            $segment = $segments[$seg] ?? $first;
            $top = $seg === 0 ? $table['rowtop'] : $segment['top'];
            $bottom = $seg < $last ? $segment['bottom'] : $lastbottom;
            $height = \max(0.0, $bottom - $top);
            $dx = $segment['rx'] - $first['rx'];
            $fills = '';
            $borders = $seg === 0 || $seg === $last ? $table['borderbuf'] ?? [] : [];
            foreach ($table['cells'] as $cell) {
                $radii = $this->getHTMLSlicedRadii(
                    $cell['radius'] ?? null,
                    $cell['cellw'],
                    $height,
                    $seg > 0,
                    $seg < $last,
                );
                $fills .= $this->renderHTMLTableCell(
                    $cell['cellx'] + $dx,
                    $top,
                    $cell['cellw'],
                    $height,
                    $height,
                    'top',
                    [],
                    $cell['fillstyle'],
                    ($cell['segbuffers'] ?? [])[$seg] ?? '',
                    $radii,
                );
                $bstyles = $this->sliceHTMLCellBorderStyles($cell['bstyles'], $seg > 0, $seg < $last);
                $this->addHTMLBorderCode(
                    $borders,
                    $this->renderHTMLTableCellBorders(
                        $cell['cellx'] + $dx,
                        $top,
                        $cell['cellw'],
                        $height,
                        $bstyles,
                        $radii,
                        $cell['bordext'] ?? [],
                    ),
                    $bstyles,
                );
            }

            if ($seg === $last) {
                $out = $fills;
                $table['borderbuf'] = $borders;
                continue;
            }

            if ($seg === 0) {
                $table['borderbuf'] = [];
            }

            $hrc['tablestack'][$tableidx] = $table;
            $pageout =
                $fills
                . $this->getHTMLTableFrameBorderCode(
                    $hrc,
                    $table,
                    $table['domkey'],
                    $this->renderHTMLTableFrame(
                        $hrc,
                        $tableidx,
                        $bottom,
                        $dx,
                        $seg === 0 ? null : $segment['tabletop'],
                    ),
                    $borders,
                );
            $hrc['pageout'][] = ['pid' => $segment['pid'], 'out' => $pageout];
        }

        $this->setCurrentPage($lastseg['pid']);
        $this->page->selectRegion($lastseg['region']);
        if ($last > 0) {
            $dx = $lastseg['rx'] - $first['rx'];
            $table['originx'] += $dx;
            $table['originy'] = $lastseg['tabletop'];
            $table['framecontinued'] = true;
            $table['captiontopy'] = $lastseg['tabletop'];
            $table['regionoffset'] += $dx;
            $hrc['cellctx']['originx'] += $dx;
            $hrc['cellctx']['originy'] = $lastseg['tabletop'];
            $hrc['cellctx']['regionoffset'] = $cellOffset + $dx;
        }

        $prevRowBottom = [];
        foreach ($table['cells'] as $cell) {
            if (!isset($cell['bstyles'][2])) {
                continue;
            }

            for ($idx = $cell['colindex']; $idx < ($cell['colindex'] + $cell['colspan']); ++$idx) {
                $prevRowBottom[$idx] = $cell['bstyles'][2];
            }
        }

        $tpy = $lastbottom + $table['cellspacingv'];
        $table['rowtop'] = $tpy;
        $table['rowheight'] = 0.0;
        $table['colindex'] = 0;
        $table['cells'] = [];
        $table['prevrowbottom'] = $prevRowBottom;
        $table['frag'] = null;
        $hrc['tablestack'][$tableidx] = $table;
        $this->resetHTMLTableCursor($hrc, $tpx, $tpw, ['originx' => $table['originx'], 'width' => $table['width']]);

        if ($this->isTaggedMode()) {
            $this->endStructElem();
        }

        return $out;
    }

    /**
     * Returns true when the innermost open table cell belongs to a table row that is
     * split over more than one page or region (see advanceHTMLTableCellSegment()).
     *
     * @param THTMLRenderContext $hrc HTML render context.
     */
    protected function isHTMLFragmentingCell(array $hrc): bool
    {
        if ($hrc['bcellctx'] === []) {
            return false;
        }

        $cell = $hrc['bcellctx'][\array_key_last($hrc['bcellctx'])] ?? null;

        return $cell !== null && ($cell['frag'] ?? false);
    }

    /**
     * Returns the index in the table stack of the table whose row is split over more
     * than one page or region, or -1.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     */
    protected function getHTMLFragmentingTableIndex(array $hrc): int
    {
        $found = -1;
        foreach ($hrc['tablestack'] as $tidx => $table) {
            if (($table['frag'] ?? null) === null) {
                continue;
            }

            $found = $tidx;
        }

        return $found;
    }

    /**
     * Continues the content of a cell of a split table row in the next part of the
     * row: on the next page or region, which is created by the first cell that needs
     * it (the table head is then repeated at its top). The cell content written so
     * far is kept for the current part, the open blocks of the cell and the tables
     * nested in it are closed there and continue at the top of the next part.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     *
     * @return bool True when the content moved to the next part.
     *
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws \Throwable
     */
    protected function advanceHTMLTableCellSegment(
        array &$hrc,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
    ): bool {
        $cellidx = \array_key_last($hrc['bcellctx']);
        $fragidx = $this->getHTMLFragmentingTableIndex($hrc);
        $cell = $cellidx === null ? null : $hrc['bcellctx'][$cellidx] ?? null;
        $frag = $hrc['tablestack'][$fragidx]['frag'] ?? null;
        if ($cellidx === null || $cell === null || $frag === null) {
            return false;
        }

        $seg = $cell['segindex'] ?? 0;
        $segment = $frag['segments'][$seg] ?? null;
        if ($segment === null || $tpy <= ($segment['top'] + $cell['padding']['T'] + self::WIDTH_TOLERANCE)) {
            // Content taller than a whole part stays where it is.
            return false;
        }

        $region = $this->page->getRegion();
        $bottom = $region['RY'] + $region['RH'];
        $celldepth = \count($hrc['bcellctx']);

        // Close the open blocks of the cell and the tables nested in it on this part.
        $inner = $this->flushOpenBlockBuffers($hrc, $tpy, $celldepth);
        $numtables = \count($hrc['tablestack']);
        for ($tidx = $fragidx + 1; $tidx < $numtables; ++$tidx) {
            $inner .= $this->renderHTMLOpenTablePart($hrc, $tidx, $this->renderHTMLTableFrame($hrc, $tidx, $tpy));
        }

        $segbuffers = $cell['segbuffers'] ?? [];
        $segbuffers[$seg] = $cell['buffer'] . $inner;
        $cell['segbuffers'] = $segbuffers;
        $cell['buffer'] = '';

        $next = $seg + 1;
        $nextseg = $frag['segments'][$next] ?? null;
        if ($nextseg === null) {
            $nextseg = $this->createHTMLRowSegment($hrc, $fragidx, $bottom, $celldepth);
        } else {
            $this->setCurrentPage($nextseg['pid']);
            $this->page->selectRegion($nextseg['region']);
        }

        if ($nextseg === null) {
            $cell['buffer'] = $segbuffers[$seg];
            unset($segbuffers[$seg]);
            $cell['segbuffers'] = $segbuffers;
            $hrc['bcellctx'][$cellidx] = $cell;
            return false;
        }

        $cell['segindex'] = $next;
        $hrc['bcellctx'][$cellidx] = $cell;

        $dx = $nextseg['rx'] - $segment['rx'];
        $hrc['cellctx']['originx'] += $dx;
        $hrc['cellctx']['originy'] = $nextseg['top'] + $cell['padding']['T'];
        $hrc['cellctx']['regionoffset'] = ($hrc['cellctx']['regionoffset'] ?? 0.0) + $dx;
        $tpy = $hrc['cellctx']['originy'];
        $this->resetHTMLLineCursor($hrc, $tpx, $tpw);
        unset($tph);

        foreach ($hrc['blockbuf'] as $bidx => $blk) {
            if ($blk['celldepth'] < $celldepth) {
                continue;
            }

            $blk['by'] = $tpy;
            $blk['bx'] += $dx;
            $hrc['blockbuf'][$bidx] = $blk;
        }

        for ($tidx = $fragidx + 1; $tidx < $numtables; ++$tidx) {
            $table = $hrc['tablestack'][$tidx] ?? null;
            if ($table === null) {
                continue;
            }

            $table['originx'] += $dx;
            $table['originy'] = $tpy;
            $table['framecontinued'] = true;
            $table['captiontopy'] = $tpy;
            $table['rowtop'] = $tpy + $table['cellspacingv'];
            foreach ($table['rowspans'] as $sidx => $span) {
                $span['cellx'] += $dx;
                $span['rowtop'] = $table['rowtop'];
                $span['usedheight'] = 0.0;
                $span['contenth'] = 0.0;
                $table['rowspans'][$sidx] = $span;
            }

            $hrc['tablestack'][$tidx] = $table;
        }

        return true;
    }

    /**
     * Adds the next part of a split table row on the next page or region: the open
     * blocks around the table are closed on the current page, and the table head is
     * repeated at the top of the new part.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int   $fragidx   Index of the split table in the table stack.
     * @param float $bottom    Bottom of the current part.
     * @param int   $celldepth Table cell depth of the split row.
     *
     * @return THTMLRowSegment|null The new part, or null when there is no next page or region.
     *
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws \Throwable
     */
    protected function createHTMLRowSegment(array &$hrc, int $fragidx, float $bottom, int $celldepth): ?array
    {
        $table = $hrc['tablestack'][$fragidx] ?? null;
        $frag = $table['frag'] ?? null;
        $first = $frag['segments'][0] ?? null;
        if ($table === null || $frag === null || $first === null) {
            return null;
        }

        $oldpid = (int) $this->page->getPageId();
        $oldregion = $this->page->getRegion();
        $outer = $this->flushOpenBlockBuffers($hrc, $bottom, 0, $celldepth - 1);
        if ($outer !== '') {
            $hrc['pageout'][] = ['pid' => $oldpid, 'out' => $outer];
        }

        $this->pageBreak();
        $pid = (int) $this->page->getPageId();
        $region = $this->page->getRegion();
        if (
            $pid === $oldpid
            && \abs($region['RX'] - $oldregion['RX']) <= self::WIDTH_TOLERANCE
            && \abs($region['RY'] - $oldregion['RY']) <= self::WIDTH_TOLERANCE
        ) {
            return null;
        }

        $page = $this->page->getPage();
        $top = $region['RY'];
        $dx = $region['RX'] - $first['rx'];
        if ($frag['thead'] !== '') {
            $headx = $table['originx'] + $dx;
            $headw = $table['width'];
            $headh = 0.0;
            $head = $this->replayHTMLTableHead($hrc, $frag['thead'], $headx, $top, $headw, $headh, $table['domkey']);
            if ($head !== '') {
                $hrc['pageout'][] = ['pid' => $pid, 'out' => $head];
            }
        }

        $segment = [
            'pid' => $pid,
            'region' => (int) $page['currentRegion'],
            'rx' => $region['RX'],
            'tabletop' => $region['RY'],
            'top' => $top + $table['cellspacingv'],
            'bottom' => $region['RY'] + $region['RH'],
        ];
        $frag['segments'][] = $segment;
        $table['frag'] = $frag;
        $hrc['tablestack'][$fragidx] = $table;

        $olddx = $region['RX'] - $oldregion['RX'];
        foreach ($hrc['blockbuf'] as $bidx => $blk) {
            if ($blk['celldepth'] >= $celldepth) {
                continue;
            }

            $blk['by'] = $region['RY'];
            $blk['bx'] += $olddx;
            $hrc['blockbuf'][$bidx] = $blk;
        }

        return $segment;
    }

    /**
     * Returns the PDF code of the outer frame of an open table, from its top to the
     * given ordinate.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function renderHTMLTableFrame(
        array &$hrc,
        int $tidx,
        float $bottom,
        float $dx = 0.0,
        ?float $top = null,
    ): string {
        $table = $hrc['tablestack'][$tidx] ?? null;
        if ($table === null || $table['domkey'] < 0) {
            return '';
        }

        $continued = $top !== null || ($table['framecontinued'] ?? false);
        $top ??= $table['originy'];
        $height = \max(0.0, \max($bottom, $table['rowtop']) - $top);

        return $this->renderHTMLTablePartFrame($hrc, $table, $table['domkey'], $dx, $top, $height, $continued, false);
    }

    /**
     * Returns the PDF code of the frame of a table part. In the separate model the
     * frame is painted inside the table box, without the top side on a part that
     * continues the table and without the bottom side on a part the table continues
     * from. In the collapse and legacy models it is centered on the edges of the cell
     * grid, inset from the table box by the frame widths of the table, without the
     * sides the cells paint (frameoff).
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param THTMLTableState $table Table state.
     * @param int $tablekey DOM index of the opening table tag.
     * @param float $dx Horizontal offset of the part.
     * @param float $top Top of the part.
     * @param float $height Height of the part.
     * @param bool $continued True when the part continues the table from a previous page.
     * @param bool $closing True for the part that closes the table.
     */
    protected function renderHTMLTablePartFrame(
        array &$hrc,
        array $table,
        int $tablekey,
        float $dx,
        float $top,
        float $height,
        bool $continued,
        bool $closing,
    ): string {
        $styles = $this->getHTMLTableCellBorderStyles($hrc, $tablekey);
        if ($height <= 0.0 || $styles === []) {
            return '';
        }

        $radii = $this->getHTMLTableFrameRadii($hrc, $table, $height, $continued, $closing);
        $posx = $table['originx'] + $dx;
        $width = $table['width'];
        $outset = [];
        if (($table['bordermodel'] ?? 'separate') === 'separate') {
            $styles = $this->sliceHTMLCellBorderStyles($styles, $continued, !$closing);
        } else {
            $frame = $table['frame'] ?? ['T' => 0.0, 'R' => 0.0, 'B' => 0.0, 'L' => 0.0];
            $posx += $frame['L'];
            $width -= $frame['L'] + $frame['R'];
            $top += $continued ? 0.0 : $frame['T'];
            $height -= ($continued ? 0.0 : $frame['T']) + ($closing ? $frame['B'] : 0.0);
            $outset = $this->getHTMLEdgeWidths($this->getHTMLBorderSideMap($styles));
            foreach ($outset as $edge => $half) {
                $outset[$edge] = $half / 2;
            }

            $frameoff = $table['frameoff'] ?? [];
            if ($frameoff !== []) {
                // The cells paint these sides.
                $styles = \array_diff_key($this->getHTMLBorderSideMap($styles), \array_flip($frameoff));
            }
        }

        return $this->renderHTMLTableCellBorders($posx, $top, $width, $height, $styles, $radii, $outset);
    }

    /**
     * Return the corner radii of a part of a table frame: the top corners on the first
     * part, the bottom corners on the part that closes the table. Tables with collapsed
     * borders have square corners.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param THTMLTableState $table Table state.
     * @param float $height Frame part height.
     * @param bool $continued True when the part continues the table from a previous page.
     * @param bool $closing True for the part that closes the table.
     *
     * @return THTMLRadii
     */
    protected function getHTMLTableFrameRadii(
        array &$hrc,
        array $table,
        float $height,
        bool $continued,
        bool $closing,
    ): array {
        if ($table['collapse'] || $table['domkey'] < 0) {
            return [];
        }

        $node = $this->getHTMLDOMNode($hrc['dom'], $table['domkey']);
        if ($node === null) {
            return [];
        }

        return $this->getHTMLSlicedRadii(
            $node['border-radius'] ?? null,
            $table['width'],
            $height,
            $continued,
            !$closing,
        );
    }

    /**
     * Writes the PDF code queued for other pages by a split table row.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param callable(string):void $appendFragment Per-page sink.
     *
     * @throws \Com\Tecnick\Pdf\Page\Exception
     */
    protected function flushHTMLPageOutput(array &$hrc, callable $appendFragment): void
    {
        $queue = $hrc['pageout'] ?? [];
        if ($queue === []) {
            return;
        }

        $hrc['pageout'] = [];
        $pid = (int) $this->page->getPageId();
        $region = (int) $this->page->getPage()['currentRegion'];
        foreach ($queue as $entry) {
            $this->setCurrentPage($entry['pid']);
            $appendFragment($entry['out']);
        }

        $this->setCurrentPage($pid);
        $this->page->selectRegion($region);
    }

    /**
     * Returns the border styles of a cell part of a split row: no top edge after a
     * break and no bottom edge before one.
     *
     * @param array<int|string, BorderStyle> $styles Border styles by side.
     *
     * @return array<int|string, BorderStyle>
     */
    protected function sliceHTMLCellBorderStyles(array $styles, bool $continued, bool $continues): array
    {
        if (!$continued && !$continues) {
            return $styles;
        }

        $all = $styles['all'] ?? null;
        if ($all !== null) {
            unset($styles['all']);
            $styles += [0 => $all, 1 => $all, 2 => $all, 3 => $all];
        }

        if ($continued) {
            unset($styles[0]);
        }

        if ($continues) {
            unset($styles[2]);
        }

        return $styles;
    }

    /**
     * Breaks to the next region when the required height does not fit, as
     * breakHTMLIfNeeded(). Outside tables, the open block buffers are written on the
     * page being left and continue at the top of the next region.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param float $requiredh Required height.
     * @param float $tpx Abscissa of the cursor.
     * @param float $tpy Ordinate of the cursor.
     * @param float $tpw Width.
     * @param float $tph Height.
     * @param callable(string):void $appendFragment Per-page sink.
     *
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws \Throwable
     */
    protected function breakHTMLWithOpenBlockBuffers(
        array &$hrc,
        float $requiredh,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
        callable $appendFragment,
    ): void {
        if ($hrc['blockbuf'] === [] || $hrc['tablestack'] !== [] || $hrc['bcellctx'] !== []) {
            $appendFragment($this->breakHTMLIfNeeded($hrc, $requiredh, $tpx, $tpy, $tpw, $tph));
            return;
        }

        $remaining = $this->getHTMLRemainingHeight($hrc, $tpy);
        $regiontop = $this->page->getRegion()['RY'];
        $willBreak = $requiredh > ($remaining + self::WIDTH_TOLERANCE) && $tpy > ($regiontop + self::WIDTH_TOLERANCE);
        $willBreak = $willBreak && !$this->htmlSinglePage && $this->htmlCanAdvanceRegion();
        if ($willBreak) {
            $flush = $this->flushOpenBlockBuffers($hrc, $tpy);
            if ($flush !== '') {
                $appendFragment($flush);
            }
        }

        $appendFragment($this->breakHTMLIfNeeded($hrc, $requiredh, $tpx, $tpy, $tpw, $tph));
        if ($willBreak) {
            $this->rebaseHTMLBlockBuffers($hrc, $tpy);
        }
    }

    /**
     * Break to the next page for a page break requested by the content. The open
     * block buffers and the open tables are closed on the page being left and
     * continue at the top of the next one.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param callable(string):void $appendFragment Per-page sink.
     * @param string $mode 'left' or 'right' to continue on a page of that side,
     *                     any other value for the next page.
     *
     * @return bool True when the page changed (never while $htmlSinglePage is set).
     *
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws \Throwable
     */
    protected function breakHTMLPageWithOpenBlocks(
        array &$hrc,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        callable $appendFragment,
        string $mode,
    ): bool {
        if ($this->htmlSinglePage) {
            return false;
        }

        if ($this->isHTMLFragmentingCell($hrc)) {
            $tph = 0.0;
            return $this->advanceHTMLTableCellSegment($hrc, $tpx, $tpy, $tpw, $tph);
        }

        if ($hrc['blockbuf'] !== []) {
            $flush = $this->flushOpenBlockBuffers($hrc, $tpy);
            if ($flush !== '') {
                $appendFragment($flush);
            }
        }

        if ($hrc['tablestack'] !== []) {
            // Frame the section left on this page before the
            // table origin is rebased to the next page's top.
            $tableFrames = $this->renderHTMLOpenTableFramesBeforeBreak($hrc, $tpy);
            if ($tableFrames !== '') {
                $appendFragment($tableFrames);
            }
        }

        $oldregion = $this->page->getRegion();
        $pid = $this->pageBreak();
        if ($mode === 'left' || $mode === 'right') {
            $leftmode = $this->rtl ^ ($pid % 2) === 0;
            if ($mode === 'left' && $leftmode || $mode === 'right' && !$leftmode) {
                $this->pageBreak();
            }
        }

        // The content continues from the top of the new region, as after an
        // automatic break (see breakHTMLIfNeeded()).
        $region = $this->page->getRegion();
        $rxDelta = $region['RX'] - $oldregion['RX'];
        $rwDelta = $region['RW'] - $oldregion['RW'];
        $hrc['cellctx']['originy'] = $region['RY'];
        $hrc['cellctx']['originx'] += $rxDelta;
        $hrc['cellctx']['regionoffset'] = ($hrc['cellctx']['regionoffset'] ?? 0.0) + $rxDelta;
        if ($hrc['cellctx']['maxwidth'] > 0.0 && \abs($rwDelta) > self::WIDTH_TOLERANCE) {
            $hrc['cellctx']['maxwidth'] = \max(0.0, $hrc['cellctx']['maxwidth'] + $rwDelta);
        }

        $this->resetHTMLCursorAfterPageBreak($hrc, $tpx, $tpy, $tpw);

        if ($hrc['blockbuf'] !== []) {
            $this->rebaseHTMLBlockBuffers($hrc, $tpy);
        }

        if ($hrc['tablestack'] !== []) {
            $this->resetHTMLTableStackOnPageBreak($hrc, $tpy);
        }

        return true;
    }

    /**
     * Stroke the outer frame of every currently-open HTML table around the
     * section that was rendered on the page about to be left.
     *
     * The closing </table> handler frames only the final section, because
     * resetHTMLTableStackOnPageBreak() rebases each open table's originy/rowtop
     * to the new region top. This method must be called before that rebasing and
     * before the page break, so each continuation page keeps its own outer
     * border.
     *
     * The returned PDF code is dispatched onto the current page after the
     * section's cells, so the frame overlays the cell content as
     * parseHTMLTagCLOSEtable() does.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param float $tpy Vertical cursor at the bottom of the last rendered row.
     *
     * @return string PDF code.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function renderHTMLOpenTableFramesBeforeBreak(array &$hrc, float $tpy): string
    {
        if ($hrc['tablestack'] === []) {
            return '';
        }

        // The rows of the outermost table are already on the page; the rows of a
        // nested table are still in the buffer of the enclosing cell, so its cell
        // borders are kept for its closing tag. Each frame is written with the cell
        // borders of its part.
        $frames = [];
        foreach ($hrc['tablestack'] as $tidx => $table) {
            $domkey = $table['domkey'];
            if ($domkey < 0) {
                continue;
            }

            // Match parseHTMLTagCLOSEtable(): the frame ends at the last rendered
            // row's bottom, not the cursor, when a tall rowspan stretched lower.
            $tablebottom = \max($tpy, $table['rowtop']);
            $tableheight = \max(0.0, $tablebottom - $table['originy']);
            $frames[$tidx] = $this->renderHTMLTablePartFrame(
                $hrc,
                $table,
                $domkey,
                0.0,
                $table['originy'],
                $tableheight,
                $table['framecontinued'] ?? false,
                false,
            );
        }

        $out = $this->renderHTMLOpenTablePart($hrc, 0, $frames[0] ?? '');
        unset($frames[0]);

        return $out . \implode('', $frames);
    }

    /**
     * Returns the PDF code of the part of an open table on the page or region left
     * by a break: the cells spanning rows that continue after it, down to the last
     * row of the part and without their bottom edge, after the buffered cell borders.
     * The spanning cells continue with an empty buffer and no top edge.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $tidx Index of the table in the table stack.
     * @param string $frame PDF code of the table frame, written with the cell borders.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function renderHTMLOpenTablePart(array &$hrc, int $tidx, string $frame = ''): string
    {
        $table = $hrc['tablestack'][$tidx] ?? null;
        if ($table === null) {
            return '';
        }

        $parts = '';
        $partborders = $table['borderbuf'] ?? [];
        $partbottom = $table['rowtop'] - $table['cellspacingv'];
        foreach ($table['rowspans'] as $sidx => $cell) {
            $height = \max(0.0, $partbottom - $cell['rowtop']);
            $continued = $cell['continued'] ?? false;
            $radii = $this->getHTMLSlicedRadii($cell['radius'] ?? null, $cell['cellw'], $height, $continued, true);
            $parts .= $this->renderHTMLTableCell(
                $cell['cellx'],
                $cell['rowtop'],
                $cell['cellw'],
                $height,
                $height,
                'top',
                [],
                $cell['fillstyle'],
                $cell['buffer'],
                $radii,
            );
            $bstyles = $this->sliceHTMLCellBorderStyles($cell['bstyles'], $continued, true);
            $this->addHTMLBorderCode(
                $partborders,
                $this->renderHTMLTableCellBorders(
                    $cell['cellx'],
                    $cell['rowtop'],
                    $cell['cellw'],
                    $height,
                    $bstyles,
                    $radii,
                    $cell['bordext'] ?? [],
                ),
                $bstyles,
            );
            $cell['buffer'] = '';
            $cell['continued'] = true;
            $table['rowspans'][$sidx] = $cell;
        }

        $out = $parts . $this->getHTMLTableFrameBorderCode($hrc, $table, $table['domkey'], $frame, $partborders);
        $table['borderbuf'] = [];
        $hrc['tablestack'][$tidx] = $table;

        return $out;
    }
}
