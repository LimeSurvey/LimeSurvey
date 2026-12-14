<?php

declare(strict_types=1);

/**
 * TableLayout.php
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
 * Com\Tecnick\Pdf\HTML\TableLayout
 *
 * HTML table buffers, grid, column widths and cell rendering.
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
 * @phpstan-import-type THTMLTableState from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLAttrib from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLDOMNode from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLRenderContext from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLTableColHints from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLTableColTagHint from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLRadii from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLTableCellBorder from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLCaptureMark from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLCaptureRange from \Com\Tecnick\Pdf\HTML
 */
trait TableLayout
{
    /**
     * Append a rendered HTML fragment to the active table-cell buffer when needed.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     */
    protected function captureHTMLTableCellBuffer(array &$hrc, string $fragment): bool
    {
        if ($fragment === '' || $hrc['bcellctx'] === []) {
            return false;
        }

        $cellidx = \count($hrc['bcellctx']) - 1;
        if (!isset($hrc['bcellctx'][$cellidx]['buffer'])) {
            return false;
        }

        $cellctx = $hrc['bcellctx'][$cellidx];
        $cellctx['buffer'] .= $fragment;
        $hrc['bcellctx'][$cellidx] = $cellctx;

        return true;
    }

    /**
     * Advance to the next free table column, skipping active row spans.
     *
     * @param THTMLTableState $table
     */
    protected function getHTMLTableNextFreeColumn(array $table): int
    {
        $colindex = $table['colindex'];
        while ($colindex < $table['cols'] && isset($table['occupied'][$colindex]) && $table['occupied'][$colindex]) {
            ++$colindex;
        }

        return $colindex;
    }

    /**
     * Compute the x-position of a given column in a table, accounting for
     * the table frame, per-column widths and horizontal cellspacing.
     *
     * @param THTMLTableState $table
     */
    protected function getHTMLTableColX(array $table, int $colindex): float
    {
        $cellspacing = $table['cellspacingh'];
        $tox = $table['originx'] + ($table['frame']['L'] ?? 0.0) + $cellspacing;
        for ($i = 0; $i < $colindex; ++$i) {
            $tox += ($table['colwidths'][$i] ?? $table['colwidth']) + $cellspacing;
        }

        return $tox;
    }

    /**
     * Compute the rendered width of a (possibly spanning) table cell,
     * accounting for per-column widths and horizontal cellspacing between spanned columns.
     *
     * @param THTMLTableState $table
     */
    protected function getHTMLTableColSpanWidth(array $table, int $colindex, int $colspan): float
    {
        $tcw = 0.0;
        $cellspacing = $table['cellspacingh'];
        for ($i = 0; $i < $colspan; ++$i) {
            if ($i > 0) {
                $tcw += $cellspacing;
            }

            $tcw += $table['colwidths'][$colindex + $i] ?? $table['colwidth'];
        }

        return $tcw;
    }

    /**
     * Return the declared dimension fraction (e.g. 0.5 for '50%') when the element
     * specifies the given dimension as a percentage, or null otherwise.
     *
     * The CSS style declaration is checked first, then the HTML attribute.
     * Percentages refer to the containing block and are pre-parsed against the
     * default unit reference, so they are re-resolved at layout time.
     *
     * @param THTMLAttrib $elm
     * @param string      $dimension Dimension name ('width' or 'height').
     */
    protected function getHTMLPercentDimensionFraction(array $elm, string $dimension): ?float
    {
        $rawValue = '';
        if (isset($elm['style'][$dimension]) && $elm['style'][$dimension] !== '') {
            $rawValue = \trim($elm['style'][$dimension]);
        } elseif (
            isset($elm['attribute'][$dimension])
            && $elm['attribute'][$dimension] !== ''
            && \is_string($elm['attribute'][$dimension])
        ) {
            $rawValue = \trim($elm['attribute'][$dimension]);
        }

        $match = [];
        if ($rawValue !== '' && \preg_match('/^([0-9.+\-]+)[\t\n\x0B\f\r ]*%$/', $rawValue, $match) === 1) {
            $percent = $match[1] ?? null;
            if (\is_numeric($percent)) {
                return \floatval($percent) / 100.0;
            }
        }

        return null;
    }

    /**
     * Resolve the explicit width of an element in user units.
     *
     * Percentage widths are resolved against the given available width, not the
     * default unit reference used during early DOM parsing. Absolute lengths use
     * the pre-parsed numeric width value. Returns 0.0 when no usable explicit
     * width is declared.
     *
     * @param THTMLAttrib $elm
     */
    protected function getHTMLElementExplicitWidth(array $elm, float $availableWidth): float
    {
        if ($availableWidth > 0.0) {
            $fraction = $this->getHTMLPercentDimensionFraction($elm, 'width');
            if ($fraction !== null) {
                return \max(0.0, $availableWidth * $fraction);
            }
        }

        return $elm['width'] > 0 ? $elm['width'] : 0.0;
    }

    /**
     * Resolve an explicit width for generic block layout against available inner width.
     *
     * Percentage widths are resolved against the current block container width.
     * Absolute lengths use the pre-parsed numeric width value.
     *
     * @param THTMLAttrib $elm
     */
    protected function getHTMLResolvedExplicitWidth(array $elm, float $availableWidth): float
    {
        if ($availableWidth <= 0.0) {
            return 0.0;
        }

        return $this->getHTMLElementExplicitWidth($elm, $availableWidth);
    }

    /**
     * Resolve horizontal margin values against available width when defined as percentages.
     *
     * @param THTMLAttrib $elm
     */
    protected function getHTMLResolvedMarginSide(array $elm, float $availableWidth, string $side): float
    {
        $fallback = 0.0;
        if ($side === 'L' && isset($elm['margin']['L']) && $elm['margin']['L'] > 0) {
            $fallback = $elm['margin']['L'];
        } elseif ($side === 'R' && isset($elm['margin']['R']) && $elm['margin']['R'] > 0) {
            $fallback = $elm['margin']['R'];
        }

        if ($availableWidth <= 0.0 || $elm['style'] === []) {
            return $fallback;
        }

        $styleKey = $side === 'L' ? 'margin-left' : 'margin-right';
        if (!isset($elm['style'][$styleKey]) || $elm['style'][$styleKey] === '') {
            return $fallback;
        }

        $rawMargin = \trim($elm['style'][$styleKey]);
        $match = [];
        if (\preg_match('/^([0-9.+\-]+)[\t\n\x0B\f\r ]*%$/', $rawMargin, $match) === 1) {
            $marginPercent = $match[1] ?? null;
            if (\is_numeric($marginPercent)) {
                return \max(0.0, ($availableWidth * \floatval($marginPercent)) / 100.0);
            }
        }

        return $fallback;
    }

    /**
     * Returns a table node with its column count and the pending layout used by
     * parseHTMLTagOPENtable() and the height estimates: cell grid, cell spacing,
     * cellpadding, border model, frame and cell border widths, and column widths for
     * the given container width.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param int $key DOM index of the opening <table> or <tablehead> tag.
     * @param THTMLAttrib $elm Table node.
     * @param float $tableWidth Width of the container of the table.
     * @param string $basefont Font family used when no family of a cell is available.
     *
     * @return THTMLAttrib
     *
     * @throws PdfException
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function getHTMLTableLayoutNode(
        array $dom,
        int $key,
        array $elm,
        float $tableWidth,
        string $basefont,
    ): array {
        $widthAttr = $elm['attribute']['width'] ?? '';
        $cellspacingAttr = $elm['attribute']['cellspacing'] ?? '';
        $cellpaddingAttr = $elm['attribute']['cellpadding'] ?? '';
        // The column count and the cell columns come from every row of the table.
        $grid = $this->getHTMLTableGrid($dom, $key);
        $tableCols = \max(1, (int) $elm['cols'], $grid['cols']);
        $elm['cols'] = $tableCols;
        $elm['pendinggrid'] = $grid['cells'];
        // Constrain $tableWidth to the table's own CSS width so that percentage-based
        // TD widths resolve against the table width, not the full container width.
        // Percentages are resolved against the current container; absolute values use elm['width'].
        $rawTblWidth = '';
        if (isset($elm['style']['width']) && $elm['style']['width'] !== '') {
            $rawTblWidth = \trim($elm['style']['width']);
        } elseif (\is_string($widthAttr) && $widthAttr !== '') {
            $rawTblWidth = \trim($widthAttr);
        }
        if ($rawTblWidth !== '') {
            $pctM = [];
            if (\preg_match('/^([0-9.+\-]+)[\t\n\x0B\f\r ]*%$/', $rawTblWidth, $pctM)) {
                $pct = $pctM[1] ?? null;
                if (\is_numeric($pct)) {
                    $tableWidth = \min($tableWidth, ($tableWidth * (float) $pct) / 100.0);
                }
            } elseif ($elm['width'] > 0.0) {
                $tableWidth = \min($tableWidth, $elm['width']);
            }
        }

        if ($cellspacingAttr !== '' && \is_numeric($cellspacingAttr)) {
            $elm['pendingcellspacingh'] = $this->toUnit($this->getUnitValuePoints($cellspacingAttr));
        } elseif (isset($elm['border-spacing'])) {
            $elm['pendingcellspacingh'] = $elm['border-spacing']['H'];
        } else {
            $elm['pendingcellspacingh'] = 0.0;
        }

        if ($cellspacingAttr !== '' && \is_numeric($cellspacingAttr)) {
            $elm['pendingcellspacingv'] = $this->toUnit($this->getUnitValuePoints($cellspacingAttr));
        } elseif (isset($elm['border-spacing'])) {
            $elm['pendingcellspacingv'] = $elm['border-spacing']['V'];
        } else {
            $elm['pendingcellspacingv'] = 0.0;
        }

        $elm['pendingcellpadding'] = \is_numeric($cellpaddingAttr) && (float) $cellpaddingAttr > 0
            ? $this->toUnit($this->getUnitValuePoints($cellpaddingAttr))
            : 0.0;
        $effectiveCellSpacing = $this->getHTMLTableCellSpacingH($elm);
        $model = $this->getHTMLTableBorderModel($elm);
        $borders = $this->getHTMLTableBorderLayout($dom, $key, $elm, $model, $grid['cells'], $tableCols);
        $elm['pendingbordermodel'] = $model;
        $elm['pendingframe'] = $borders['frame'];
        $elm['pendingcellborders'] = $borders['cells'];
        $elm['pendingframeoff'] = $borders['frameoff'];
        $availableForCols = \max(
            0.0,
            $tableWidth - ($effectiveCellSpacing * \max(0, $tableCols + 1)) - $borders['frame']['L']
            - $borders['frame']['R'],
        );

        $elm['pendingcolwidths'] = $this->getHTMLTableReplayColWidths(
            $dom,
            $key,
            $tableCols,
        ) ?? $this->computeHTMLTableColWidths(
            $dom,
            $key,
            $tableCols,
            $availableForCols,
            $grid['cells'],
            $elm['pendingcellpadding'],
            $basefont,
            $borders['cells'],
        );

        return $elm;
    }

    /**
     * Returns the column widths of a repeated table head: the COL widths of the colgroup
     * injected by injectHTMLTableHeadColWidths(), used as they are.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param int $tablekey DOM index of the opening <table> tag.
     * @param int $cols     Total number of columns.
     *
     * @return array<int, float>|null The widths, or null when the table is not a repeated
     *                                head or its colgroup does not give one width per column.
     */
    protected function getHTMLTableReplayColWidths(array $dom, int $tablekey, int $cols): ?array
    {
        if (($dom[$tablekey]['attribute']['data-tcpdf-headreplay'] ?? '') !== '1') {
            return null;
        }

        $widths = [];
        $numel = \count($dom);
        for ($key = $tablekey + 1; $key < $numel; ++$key) {
            $elm = $this->getHTMLDOMNode($dom, $key);
            if ($elm === null || !$elm['tag']) {
                continue;
            }

            if ($elm['value'] !== 'col' && $elm['value'] !== 'colgroup') {
                break;
            }

            if ($elm['value'] === 'col' && $elm['opening']) {
                $widths[] = $elm['width'];
            }
        }

        return \count($widths) === $cols ? $widths : null;
    }

    /**
     * Pre-compute per-column content widths from the body rows of a table.
     *
     * COL/COLGROUP widths come first. The explicit `width` and the text length of the
     * TD/TH cells of the first body row size the columns they cover; later body rows
     * size only the columns the first row does not reach. Columns without a width
     * hint keep the equal default width. With the automatic table layout, the columns
     * narrower than their minimum content width are then widened (see
     * applyHTMLTableMinColWidths()).
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param int   $tablekey       DOM index of the opening <table> tag.
     * @param int   $cols           Total number of columns.
     * @param float $availableWidth Width available for column content (table width minus inter-column cellspacing).
     * @param array<int, array{0: int, 1: int}> $grid First column and column span of each cell,
     *                                                keyed by DOM index (see getHTMLTableGrid()).
     * @param float $cellpadding    Table cellpadding attribute (user units), the default cell padding.
     * @param string $basefont      Font family used when no family of a cell is available.
     * @param array<int, THTMLTableCellBorder> $cellborders Border layout of the cells, keyed by DOM index.
     *
     * @return array<int, float>
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function computeHTMLTableColWidths(
        array $dom,
        int $tablekey,
        int $cols,
        float $availableWidth,
        array $grid = [],
        float $cellpadding = 0.0,
        string $basefont = '',
        array $cellborders = [],
    ): array {
        $defaultWidth = $cols > 0 ? $availableWidth / $cols : $availableWidth;
        $tableLayout = isset($dom[$tablekey]['table-layout'])
            ? \strtolower(\trim($dom[$tablekey]['table-layout']))
            : 'auto';
        $hints = [
            'colwidths' => \array_fill(0, \max(0, $cols), $defaultWidth),
            // columns with an explicit width
            'explicit' => [],
            // columns sized by the first body row
            'firstrow' => [],
            'weights' => \array_fill(0, \max(0, $cols), 0.0),
            'hasexplicit' => false,
            'hascontent' => false,
        ];
        $colhint = ['hintcol' => 0, 'active' => false, 'hascols' => false, 'start' => 0, 'span' => 1, 'width' => 0.0];

        $numel = \count($dom);
        $depth = 0; // nesting depth for sub-tables
        $rowidx = -1; // index of the current body row
        $inBodyRow = false;
        $colid = 0;

        for ($key = $tablekey + 1; $key < $numel; ++$key) {
            $raw = $dom[$key] ?? null;
            if (!\is_array($raw) || !$raw['tag']) {
                continue;
            }

            $val = $raw['value'];
            // Closing tags are matched by name only.
            $elm = $raw['opening'] ? $this->getHTMLDOMNode($dom, $key) : null;

            // Track nested table depth so we don't accidentally read inner cells.
            if ($elm !== null && $val === 'table') {
                if ($depth === 0 && isset($raw['closekey'])) {
                    // skip a nested table; nothing after an unmatched one is counted
                    if ($raw['closekey'] <= $key) {
                        break;
                    }

                    $key = $raw['closekey'];
                    continue;
                }

                ++$depth;
                continue;
            }

            if ($elm === null && $val === 'table') {
                if ($depth > 0) {
                    --$depth;
                    continue;
                }

                break; // end of the table we're scanning
            }

            if ($depth > 0) {
                continue;
            }

            // Resolve COLGROUP/COL width hints before first-row TD/TH fallback.
            if ($val === 'colgroup' || $val === 'col') {
                if ($rowidx < 0) {
                    $this->applyHTMLTableColTagHint($hints, $colhint, $elm, $val, $cols, $availableWidth);
                }

                continue;
            }

            // Body rows (header rows carry the 'thead' property).
            if ($val === 'tr') {
                $inBodyRow = $elm !== null && $elm['thead'] === '';
                if ($inBodyRow) {
                    ++$rowidx;
                    $colid = 0;
                }

                continue;
            }

            if (!$inBodyRow || $elm === null || $val !== 'td' && $val !== 'th') {
                continue;
            }

            $colspan = $this->getHTMLTableCellSpanAttr($elm, 'colspan');
            if (isset($grid[$key])) {
                [$colid, $colspan] = $grid[$key];
            }

            $colspan = \min($colspan, $cols - $colid);
            if ($colspan < 1) {
                // The cell maps past the last column and must not be sized
                // (a zero $colspan would divide by zero).
                $colid += 1;
                continue;
            }

            $this->applyHTMLTableCellWidthHint(
                $hints,
                $elm,
                $colid,
                $colspan,
                $rowidx === 0,
                $availableWidth,
                $tableLayout,
            );
            $colid += $colspan;
        }

        $colwidths = $hints['colwidths'];
        if ($hints['hasexplicit'] || $hints['hascontent']) {
            $colwidths = $this->shareHTMLTableFreeWidth(
                $colwidths,
                $hints['explicit'],
                $hints['weights'],
                $availableWidth,
            );
        }

        if ($tableLayout !== 'auto') {
            return $colwidths;
        }

        return $this->applyHTMLTableMinColWidths(
            $colwidths,
            $this->getHTMLTableMinColWidths($dom, $tablekey, $cols, $grid, $cellpadding, $basefont, $cellborders),
            $hints['explicit'],
        );
    }

    /**
     * Apply the width hint of a COLGROUP or COL tag of a table. A COLGROUP width
     * applies only when the group has no COL tags.
     *
     * @param THTMLTableColHints $hints Column width hints.
     * @param THTMLTableColTagHint $colhint COLGROUP/COL scan state.
     * @param ?THTMLAttrib $elm Opening node, or null for a closing tag.
     * @param string $val Tag name: 'colgroup' or 'col'.
     * @param int $cols Total number of columns.
     * @param float $availableWidth Width available for column content.
     */
    protected function applyHTMLTableColTagHint(
        array &$hints,
        array &$colhint,
        ?array $elm,
        string $val,
        int $cols,
        float $availableWidth,
    ): void {
        if ($val === 'colgroup' && $elm !== null) {
            $colhint['active'] = true;
            $colhint['hascols'] = false;
            $colhint['start'] = $colhint['hintcol'];
            $colhint['span'] = \max(1, \min($this->getHTMLTableColTagSpan($elm), $cols - $colhint['start']));
            $colhint['width'] = $this->getHTMLElementExplicitWidth($elm, $availableWidth);
            return;
        }

        if ($val === 'colgroup') {
            if (!$colhint['active']) {
                return;
            }

            if (!$colhint['hascols']) {
                if ($colhint['width'] > 0.0) {
                    $percol = $colhint['width'] / $colhint['span'];
                    $this->setHTMLTableExplicitColWidths($hints, $colhint['start'], $colhint['span'], $percol, $cols);
                }

                $colhint['hintcol'] = \min($cols, $colhint['start'] + $colhint['span']);
            }

            $colhint['active'] = false;
            $colhint['hascols'] = false;
            $colhint['start'] = $colhint['hintcol'];
            $colhint['span'] = 1;
            $colhint['width'] = 0.0;
            return;
        }

        if ($elm === null) {
            return;
        }

        if ($colhint['active']) {
            $colhint['hascols'] = true;
        }

        $colspan = \max(1, \min($this->getHTMLTableColTagSpan($elm), $cols - $colhint['hintcol']));
        $colw = $this->getHTMLElementExplicitWidth($elm, $availableWidth);
        if ($colw > 0.0) {
            $this->setHTMLTableExplicitColWidths($hints, $colhint['hintcol'], $colspan, $colw / $colspan, $cols);
        }

        $colhint['hintcol'] = \min($cols, $colhint['hintcol'] + $colspan);
    }

    /**
     * Return the span attribute of a COLGROUP or COL tag, at least 1.
     *
     * @param THTMLAttrib $elm COLGROUP or COL node.
     */
    protected function getHTMLTableColTagSpan(array $elm): int
    {
        return isset($elm['attribute']['span'])
        && $elm['attribute']['span'] !== ''
        && \is_numeric($elm['attribute']['span'])
            ? \max(1, (int) $elm['attribute']['span'])
            : 1;
    }

    /**
     * Set an explicit width on the existing columns from $start to $start + $span - 1.
     *
     * @param THTMLTableColHints $hints Column width hints.
     * @param int $start First column.
     * @param int $span Number of columns.
     * @param float $width Width of each column.
     * @param int $cols Total number of columns.
     */
    protected function setHTMLTableExplicitColWidths(
        array &$hints,
        int $start,
        int $span,
        float $width,
        int $cols,
    ): void {
        for ($i = 0; $i < $span; ++$i) {
            $idx = $start + $i;
            if ($idx >= 0 && $idx < $cols) {
                $hints['colwidths'][$idx] = $width;
                $hints['explicit'][$idx] = true;
                $hints['hasexplicit'] = true;
            }
        }
    }

    /**
     * Apply the width hint of a body row cell: its explicit width, or else the length
     * of its text with the automatic table layout. The first body row sizes the
     * columns it covers; a later row sizes only the columns that no earlier hint of
     * the same kind reaches.
     *
     * @param THTMLTableColHints $hints Column width hints.
     * @param THTMLAttrib $elm TD or TH node.
     * @param int $colid First column of the cell.
     * @param int $colspan Number of columns of the cell.
     * @param bool $firstRow True for a cell of the first body row.
     * @param float $availableWidth Width available for column content.
     * @param string $tableLayout Table layout: 'auto' or 'fixed'.
     */
    protected function applyHTMLTableCellWidthHint(
        array &$hints,
        array $elm,
        int $colid,
        int $colspan,
        bool $firstRow,
        float $availableWidth,
        string $tableLayout,
    ): void {
        $spanned = \range($colid, $colid + $colspan - 1);
        $explicitHits = 0;
        $hintHits = 0;
        foreach ($spanned as $idx) {
            $explicitHits += isset($hints['explicit'][$idx]) ? 1 : 0;
            $hintHits += isset($hints['explicit'][$idx]) || isset($hints['firstrow'][$idx]) ? 1 : 0;
            if ($firstRow) {
                $hints['firstrow'][$idx] = true;
            }
        }

        $cellw = $this->getHTMLElementExplicitWidth($elm, $availableWidth);
        if ($cellw > 0.0 && ($firstRow || $explicitHits === 0)) {
            $percw = $cellw / $colspan;
            foreach ($spanned as $idx) {
                $hints['colwidths'][$idx] = $percw;
                $hints['explicit'][$idx] = true;
                $hints['hasexplicit'] = true;
            }
            return;
        }

        if (!($cellw <= 0.0 && ($firstRow || $hintHits === 0) && $tableLayout === 'auto' && $elm['content'] !== '')) {
            return;
        }

        $plain = \rtrim(\strip_tags($elm['content']));
        $plain = \preg_replace('/\s+/u', ' ', $plain) ?? $plain;
        // A cell weighs two characters more than its text, so short and
        // empty cells keep a share of the free width.
        $weight = \mb_strlen($plain, $this->encoding) + 2;
        $percol = (float) $weight / $colspan;
        foreach ($spanned as $idx) {
            // later rows keep the largest weight of each column
            $hints['weights'][$idx] = $firstRow
                ? ($hints['weights'][$idx] ?? 0.0) + $percol
                : \max($hints['weights'][$idx] ?? 0.0, $percol);
            $hints['hascontent'] = true;
        }
    }

    /**
     * Returns the minimum content width (user units) of the columns of a table: the
     * widest text segment that cannot be broken in its single-column cells, measured in
     * the font of the cell, plus the horizontal cell padding and border inset. A segment ends at a space,
     * after a hyphen joining two letters and around a CJK character; the text of a cell
     * with white-space: nowrap is a single segment.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param array<int, array{0: int, 1: int}> $grid First column and column span of each cell.
     * @param string $basefont Font family used when no family of a cell is available.
     * @param array<int, THTMLTableCellBorder> $cellborders Border layout of the cells, keyed by DOM index.
     *
     * @return array<int, float>
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function getHTMLTableMinColWidths(
        array $dom,
        int $tablekey,
        int $cols,
        array $grid,
        float $cellpadding,
        string $basefont = '',
        array $cellborders = [],
    ): array {
        // The longest segment, by number of characters, of each column and font.
        /** @var array<int, array<string, array{len: int, txt: string, elm: THTMLAttrib, border: float}>> $longest */
        $longest = [];
        foreach ($this->getHTMLTableOwnTagNodes($dom, $tablekey) as $key => $elm) {
            $val = $elm['value'];
            if (!$elm['opening'] || $val !== 'td' && $val !== 'th' || !isset($grid[$key])) {
                continue;
            }

            $elm = $this->getHTMLDOMNode($dom, $key);
            if ($elm === null) {
                continue;
            }

            [$col, $colspan] = $grid[$key];
            if ($colspan !== 1 || $col < 0 || $col >= $cols || $elm['content'] === '') {
                continue;
            }

            $txt = $this->getHTMLTableCellLongestSegment($elm);
            $len = \mb_strlen($txt, 'UTF-8');
            if ($len === 0) {
                continue;
            }

            $sig = $elm['fontname'] . '|' . $elm['fontstyle'] . '|' . (string) $elm['fontsize'];
            if (isset($longest[$col][$sig]) && $longest[$col][$sig]['len'] >= $len) {
                continue;
            }

            $inset = $cellborders[$key]['inset'] ?? null;
            $longest[$col][$sig] = [
                'len' => $len,
                'txt' => $txt,
                'elm' => $elm,
                'border' => ($inset['L'] ?? 0.0) + ($inset['R'] ?? 0.0),
            ];
        }

        $minwidths = [];
        foreach ($longest as $col => $segments) {
            foreach ($segments as $segment) {
                $elm = $segment['elm'];
                $padding =
                    \max(($elm['padding']['L'] ?? 0.0) + ($elm['padding']['R'] ?? 0.0), 2 * $cellpadding)
                    + $segment['border'];
                $width = $this->getHTMLTextWidthInFont($segment['txt'], $elm, $basefont) + $padding;
                $minwidths[$col] = \max($minwidths[$col] ?? 0.0, $width);
            }
        }

        return $minwidths;
    }

    /**
     * Returns the longest text segment of a table cell that cannot be broken (see
     * getHTMLTableMinColWidths()).
     *
     * @param THTMLAttrib $elm Table cell DOM node.
     */
    protected function getHTMLTableCellLongestSegment(array $elm): string
    {
        $plain = \trim(\html_entity_decode(\strip_tags($elm['content']), ENT_QUOTES, 'UTF-8'));
        if ($plain === '') {
            return '';
        }

        if (\strtolower($elm['white-space']) === 'nowrap') {
            return \preg_replace('/\s+/u', ' ', $plain) ?? $plain;
        }

        $segments = $this->splitHTMLTextParts('/\s+/u', [$plain]);
        if ($this->ideographicbreaks) {
            $segments = $this->splitHTMLTextParts(
                '/(?<=[\x{2E80}-\x{FFEF}\x{20000}-\x{3FFFF}])|(?=[\x{2E80}-\x{FFEF}\x{20000}-\x{3FFFF}])/u',
                $segments,
            );
        }

        if ($this->hyphenbreaks) {
            $segments = $this->splitHTMLTextParts(
                '/(?<=\p{L}[\x{2D}\x{58A}\x{2010}\x{2012}\x{2013}])(?=\p{L})/u',
                $segments,
            );
        }

        $longest = '';
        $longestlen = 0;
        foreach ($segments as $segment) {
            $len = \mb_strlen($segment, 'UTF-8');
            if ($len > $longestlen) {
                $longest = $segment;
                $longestlen = $len;
            }
        }

        return $longest;
    }

    /**
     * Splits each text at the matches of a pattern, dropping the empty parts.
     *
     * @param list<string> $parts Texts to split.
     *
     * @return list<string>
     */
    protected function splitHTMLTextParts(string $pattern, array $parts): array
    {
        $out = [];
        foreach ($parts as $part) {
            $split = \preg_split($pattern, $part);
            if ($split === false) {
                $out[] = $part;
                continue;
            }

            foreach ($split as $piece) {
                if ($piece === '') {
                    continue;
                }

                $out[] = $piece;
            }
        }

        return $out;
    }

    /**
     * Returns the width (user units) of a text in the font of a DOM node. The font
     * stack is left unchanged.
     *
     * @param THTMLAttrib $elm DOM node.
     * @param string $basefont Font family used when no family of the node is available.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function getHTMLTextWidthInFont(string $txt, array $elm, string $basefont = ''): float
    {
        $curfont = $this->font->getCurrentFont();
        $fontname = $elm['fontname'] === ''
            ? $curfont['key']
            : $this->appendHTMLBaseFontFamily($this->stripHTMLFontKeyStyleSuffix($elm['fontname']), $basefont);
        $fontsize = $elm['fontsize'] > 0.0 ? $elm['fontsize'] : $curfont['size'];
        $fontstyle = '';
        foreach (['B', 'I'] as $style) {
            if (!\str_contains($elm['fontstyle'], $style)) {
                continue;
            }

            $fontstyle .= $style;
        }

        try {
            $this->font->insert($this->pon, $fontname, $fontstyle, $fontsize);
        } catch (\Com\Tecnick\Pdf\Font\Exception) {
            return $this->getStringWidth($txt);
        }

        try {
            return $this->getStringWidth($txt);
        } finally {
            $this->font->popLastFont();
        }
    }

    /**
     * Widen the columns narrower than their minimum content width, taking the width
     * from the columns wider than theirs. The columns with an explicit width keep it,
     * and the sum of the widths is unchanged.
     *
     * @param array<int, float> $colwidths    Column widths.
     * @param array<int, float> $minwidths    Minimum content width of each column.
     * @param array<int, bool>  $explicitCols Columns with an explicit width.
     *
     * @return array<int, float>
     */
    protected function applyHTMLTableMinColWidths(array $colwidths, array $minwidths, array $explicitCols): array
    {
        $deficit = 0.0;
        $slack = 0.0;
        $tolerance = self::WIDTH_TOLERANCE;
        foreach ($colwidths as $col => $width) {
            if (isset($explicitCols[$col])) {
                continue;
            }

            $min = $minwidths[$col] ?? 0.0;
            if ($min > ($width + $tolerance)) {
                $deficit += $min - $width;
                continue;
            }

            $slack += \max(0.0, $width - $min);
        }

        if ($deficit <= $tolerance || $slack <= $tolerance) {
            return $colwidths;
        }

        $moved = \min($deficit, $slack);
        foreach ($colwidths as $col => $width) {
            if (isset($explicitCols[$col])) {
                continue;
            }

            $min = $minwidths[$col] ?? 0.0;
            if ($min > ($width + $tolerance)) {
                $colwidths[$col] = $width + ((($min - $width) * $moved) / $deficit);
                continue;
            }

            $colwidths[$col] = $width - ((\max(0.0, $width - $min) * $moved) / $slack);
        }

        return $colwidths;
    }

    /**
     * Share the width left by the explicitly sized columns among the other columns.
     *
     * Columns with content share it by content weight, after each column without content
     * has received its equal default share. Without content weights the columns share it
     * equally. Widths are kept as they are when the explicit widths leave no room.
     *
     * @param array<int, float> $colwidths      Column widths.
     * @param array<int, bool>  $explicitCols   Columns with an explicit width.
     * @param array<int, float> $contentWeights Content weight of each column.
     * @param float             $availableWidth Width available for the columns.
     *
     * @return array<int, float>
     */
    protected function shareHTMLTableFreeWidth(
        array $colwidths,
        array $explicitCols,
        array $contentWeights,
        float $availableWidth,
    ): array {
        $free = [];
        $freeWidth = $availableWidth;
        foreach ($colwidths as $idx => $width) {
            if (isset($explicitCols[$idx])) {
                $freeWidth -= $width;
                continue;
            }

            $free[] = $idx;
        }

        if ($free === [] || $freeWidth <= 0.0) {
            return $colwidths;
        }

        $share = $freeWidth / \count($free);
        $weighted = [];
        $sum = 0.0;
        foreach ($free as $idx) {
            $weight = $contentWeights[$idx] ?? 0.0;
            if ($weight <= 0.0) {
                continue;
            }

            $weighted[] = $idx;
            $sum += $weight;
        }

        // Columns without content take the equal share, the others share the rest.
        $weightedWidth = $freeWidth - ((\count($free) - \count($weighted)) * $share);
        foreach ($free as $idx) {
            $weight = $contentWeights[$idx] ?? 0.0;
            $colwidths[$idx] = $weight > 0.0 && $sum > 0.0 ? $weightedWidth * ($weight / $sum) : $share;
        }

        return $colwidths;
    }

    /**
     * Return the tag nodes of a table, keyed by DOM index, without the nodes of nested tables.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param int $tablekey DOM index of the opening <table> tag.
     *
     * @return array<int, THTMLDOMNode>
     */
    protected function getHTMLTableOwnTagNodes(array $dom, int $tablekey): array
    {
        $nodes = [];
        $depth = 0;
        $numel = \count($dom);
        for ($key = $tablekey + 1; $key < $numel; ++$key) {
            $elm = $dom[$key] ?? null;
            if (!\is_array($elm) || !$elm['tag']) {
                continue;
            }

            $val = $elm['value'];
            if ($val === 'table' || $val === 'tablehead') {
                if ($elm['opening']) {
                    if ($depth === 0 && isset($elm['tableclosekey'])) {
                        // skip a nested table; nothing after an unmatched one is counted
                        if ($elm['tableclosekey'] <= $key) {
                            break;
                        }

                        $key = $elm['tableclosekey'];
                        continue;
                    }

                    ++$depth;
                    continue;
                }

                if ($depth === 0) {
                    break;
                }

                --$depth;
                continue;
            }

            if ($depth > 0) {
                continue;
            }

            $nodes[$key] = $elm;
        }

        return $nodes;
    }

    /**
     * Place the cells of a table on its column grid.
     *
     * Every row of the table is scanned, nested tables excluded. A cell starts at the
     * first column of its row that is not covered by a row span of a previous row.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param int $tablekey DOM index of the opening <table> tag.
     *
     * @return array{cols: int, cells: array<int, array{0: int, 1: int}>} Number of columns,
     *         and the first column and the column span of each cell, keyed by DOM index.
     */
    protected function getHTMLTableGrid(array $dom, int $tablekey): array
    {
        $cells = [];
        $cols = 0;
        /** @var array<int, int> $covered column => number of rows still covered, the current one included */
        $covered = [];
        $col = 0;
        foreach ($this->getHTMLTableOwnTagNodes($dom, $tablekey) as $key => $elm) {
            $val = $elm['value'];
            if ($val === 'tr') {
                if ($elm['opening']) {
                    $col = 0;
                    continue;
                }

                // the row ends: each span covers one row less
                foreach ($covered as $idx => $rows) {
                    if ($rows <= 1) {
                        unset($covered[$idx]);
                        continue;
                    }

                    $covered[$idx] = $rows - 1;
                }

                continue;
            }

            if (!$elm['opening'] || $val !== 'td' && $val !== 'th') {
                continue;
            }

            while (isset($covered[$col])) {
                ++$col;
            }

            $cell = $this->getHTMLDOMNode($dom, $key);
            if ($cell === null) {
                continue;
            }

            $colspan = $this->getHTMLTableCellSpanAttr($cell, 'colspan');
            $rowspan = $this->getHTMLTableCellSpanAttr($cell, 'rowspan');
            $cells[$key] = [$col, $colspan];
            for ($idx = $col; $idx < ($col + $colspan); ++$idx) {
                $covered[$idx] = $rowspan;
            }

            $col += $colspan;
            $cols = \max($cols, $col);
        }

        return ['cols' => $cols, 'cells' => $cells];
    }

    /**
     * Return the colspan or rowspan of a table cell, between 1 and HTML_TABLE_MAX_SPAN.
     *
     * @param THTMLAttrib $elm  Table cell DOM node.
     * @param string      $name Attribute name: 'colspan' or 'rowspan'.
     */
    protected function getHTMLTableCellSpanAttr(array $elm, string $name): int
    {
        $value = $elm['attribute'][$name] ?? '';
        if (!\is_string($value) || !\is_numeric($value)) {
            return 1;
        }

        return \max(1, \min(self::HTML_TABLE_MAX_SPAN, (int) $value));
    }

    /**
     * Returns the PDF code of a table cell: fill, content aligned in the cell height and
     * borders. The annotations and structure element boxes recorded in the given capture
     * range move with the content.
     *
     * @param array<int|string, mixed> $styles
     * @param array<array-key, mixed>|null $fillstyle
     * @param THTMLRadii $radii Corner radii of the fill and border.
     * @param THTMLCaptureRange|null $range Capture range of the cell content.
     */
    protected function renderHTMLTableCell(
        float $cellx,
        float $rowtop,
        float $cellw,
        float $cellh,
        float $contenth,
        string $valign,
        array $styles,
        ?array $fillstyle,
        string $buffer,
        array $radii = [],
        ?array $range = null,
    ): string {
        $out = '';
        $decor = '';

        if ($fillstyle !== null) {
            $graphFillStyle = $this->normalizeHTMLGraphStyleArray($fillstyle);
            $alphaCmd = $this->getHTMLFillAlphaCmd($fillstyle);
            $decor .=
                $this->graph->getStartTransform()
                . $alphaCmd
                . $this->getHTMLBoxRect($cellx, $rowtop, $cellw, $cellh, $radii, 'f', $graphFillStyle)
                . $this->graph->getStopTransform();
        }

        $contenth = \max(0.0, $contenth);
        $gap = \max(0.0, $cellh - $contenth);
        $offset = match (\strtolower(\trim($valign))) {
            'middle' => $gap / 2.0,
            'bottom' => $gap,
            default => 0.0,
        };
        if ($offset > self::WIDTH_TOLERANCE && $buffer !== '') {
            $buffer = $this->getHTMLShiftedContent($buffer, $offset);
            if ($range !== null) {
                $this->shiftHTMLCapturedGeometry($range, $offset);
            }
        }

        if ($decor !== '' && $this->isTaggedMode()) {
            $out .= $this->tagPdfUaArtifactContent($decor);
        } else {
            $out .= $decor;
        }

        $out .= $buffer;

        return $out . $this->renderHTMLTableCellBorders($cellx, $rowtop, $cellw, $cellh, $styles, $radii);
    }

    /**
     * Returns PDF content moved down by the given offset.
     *
     * @param string $buffer PDF content.
     * @param float $offset Vertical offset in user units.
     */
    protected function getHTMLShiftedContent(string $buffer, float $offset): string
    {
        return \sprintf(
            "%s1 0 0 1 0 %F cm\n%s%s",
            $this->graph->getStartTransform(),
            -$this->toPoints($offset),
            $buffer,
            $this->graph->getStopTransform(),
        );
    }

    /**
     * Returns the current capture mark: the last object number, the number of
     * completed structure elements and the number of named destinations set from HTML.
     *
     * @return THTMLCaptureMark
     */
    protected function getHTMLCaptureMark(): array
    {
        return [$this->pon, \count($this->pdfuaStructLog), \count($this->htmlDestLog)];
    }

    /**
     * Returns the capture range from a mark to the current capture mark.
     *
     * @param THTMLCaptureMark $mark Start mark.
     *
     * @return THTMLCaptureRange
     */
    protected function getHTMLCaptureRange(array $mark): array
    {
        $end = $this->getHTMLCaptureMark();

        return [$mark[0], $mark[1], $end[0], $end[1], $mark[2], $end[2]];
    }

    /**
     * Moves down by the given offset the annotations created, the structure element
     * boxes completed and the named destinations set in a capture range. Nothing moves
     * while the output is discarded.
     *
     * @param THTMLCaptureRange $range Capture range.
     * @param float $offset Vertical offset in user units.
     */
    protected function shiftHTMLCapturedGeometry(array $range, float $offset): void
    {
        if ($this->htmlDiscardDepth > 0) {
            return;
        }

        if ($range[2] > $range[0]) {
            $this->moveAnnotationsDown($range[0], $range[2], $offset);
        }

        $offsetPt = $this->toPoints($offset);
        for ($idx = $range[1]; $idx < $range[3]; ++$idx) {
            $bbox = $this->pdfuaStructLog[$idx]['bbox'] ?? null;
            if ($bbox === null) {
                continue;
            }

            $bbox[1] -= $offsetPt;
            $bbox[3] -= $offsetPt;
            $this->pdfuaStructLog[$idx]['bbox'] = $bbox;
        }

        $names = \array_unique(\array_slice($this->htmlDestLog, $range[4], \max(0, $range[5] - $range[4])));
        foreach ($names as $name) {
            if (!isset($this->dests[$name])) {
                continue;
            }

            $this->dests[$name]['y'] += $offset;
        }
    }

    /**
     * Resolve the effective padding of a table cell, applying the table
     * cellpadding attribute as a per-side default.
     *
     * The HTML cellpadding attribute provides the default padding for every
     * side of the cell; each side explicitly set via CSS (padding shorthand or
     * padding-<side>) keeps its CSS value.
     *
     * @param THTMLAttrib $elm         DOM element (td/th).
     * @param float       $cellpadding Table cellpadding value in user units.
     *
     * @return array{'T': float, 'R': float, 'B': float, 'L': float}
     */
    protected function getHTMLTableCellPaddingWithDefault(array $elm, float $cellpadding): array
    {
        $padding = [
            'T' => isset($elm['padding']['T']) ? $elm['padding']['T'] : 0.0,
            'R' => isset($elm['padding']['R']) ? $elm['padding']['R'] : 0.0,
            'B' => isset($elm['padding']['B']) ? $elm['padding']['B'] : 0.0,
            'L' => isset($elm['padding']['L']) ? $elm['padding']['L'] : 0.0,
        ];
        if ($cellpadding <= 0.0) {
            return $padding;
        }

        $style = $elm['style'];
        $hasShorthand = isset($style['padding']) && \trim($style['padding']) !== '';
        $sides = ['T' => 'padding-top', 'R' => 'padding-right', 'B' => 'padding-bottom', 'L' => 'padding-left'];
        foreach ($sides as $side => $prop) {
            if ($hasShorthand || isset($style[$prop]) && \trim($style[$prop]) !== '') {
                continue;
            }

            $padding[$side] = $cellpadding;
        }

        return $padding;
    }
}
