<?php

declare(strict_types=1);

/**
 * TableBorder.php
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
 * Com\Tecnick\Pdf\HTML\TableBorder
 *
 * HTML table border models and the border widths that inset the table and cell content.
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
 * @phpstan-import-type THTMLEdgeWidths from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLTableCellBorder from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type BorderStyle from \Com\Tecnick\Pdf\CSS
 */
trait TableBorder
{
    /**
     * Returns the border model of a table: 'collapse' for border-collapse: collapse,
     * 'legacy' for a grid drawn by a positive border attribute with zero cell spacing
     * and no border-collapse declared on the table, 'separate' otherwise.
     *
     * @param THTMLAttrib $elm Table node with its pending cell spacing.
     *
     * @throws \Com\Tecnick\Pdf\Exception
     */
    protected function getHTMLTableBorderModel(array $elm): string
    {
        if ($elm['border-collapse'] === 'collapse') {
            return 'collapse';
        }

        if (
            ($elm['style']['border-collapse'] ?? '') !== ''
            || $this->getHTMLTableCellSpacingH($elm) > self::WIDTH_TOLERANCE
            || $this->getHTMLTableCellSpacingV($elm) > self::WIDTH_TOLERANCE
            || $this->getHTMLTableLegacyBorderWidth($elm) <= 0.0
        ) {
            return 'separate';
        }

        return 'legacy';
    }

    /**
     * Returns the line width set by the border attribute of a table, or 0.
     *
     * @param THTMLAttrib $elm Table node.
     *
     * @throws \Com\Tecnick\Pdf\Exception
     */
    protected function getHTMLTableLegacyBorderWidth(array $elm): float
    {
        $attr = $elm['attribute']['border'] ?? '';
        $attr = \is_string($attr) ? \trim($attr) : '';
        if (!\is_numeric($attr) || \floatval($attr) <= 0.0) {
            return 0.0;
        }

        return \max(0.0, $this->getCSSBorderStyle($attr . ' solid black')['lineWidth']);
    }

    /**
     * Returns the border layout of a table: the frame widths the cells are inset from
     * (the table border in the separate model, half of the outer collapsed edges in the
     * collapse model, none for a legacy grid) and, by cell DOM key, the border inset of the cell content,
     * the half widths of the collapsed edges around the cell, and the outer sides of the
     * cell resolved against the table border (null where the table frame paints them).
     * In the collapse and legacy models, the frame sides with a hidden cell edge
     * (frameoff) are painted by the cells, segment by segment.
     * A repeated table head (data-tcpdf-headreplay) has no bottom frame, and its bottom
     * cell edges are not resolved against the table border.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param int $tablekey DOM index of the opening table tag.
     * @param THTMLAttrib $elm Table node.
     * @param string $model Border model (see getHTMLTableBorderModel()).
     * @param array<int, array{0: int, 1: int}> $grid First column and column span of each cell.
     * @param int $cols Number of columns.
     *
     * @return array{frame: THTMLEdgeWidths, cells: array<int, THTMLTableCellBorder>, frameoff: list<int>}
     *
     * @throws \Com\Tecnick\Pdf\Exception
     */
    protected function getHTMLTableBorderLayout(
        array $dom,
        int $tablekey,
        array $elm,
        string $model,
        array $grid,
        int $cols,
    ): array {
        $zero = ['T' => 0.0, 'R' => 0.0, 'B' => 0.0, 'L' => 0.0];
        $tableSides = $this->getHTMLBorderSideMap($this->getHTMLDOMBorderStyles($dom, $tablekey));
        $layout = ['frame' => $zero, 'cells' => [], 'frameoff' => []];
        $headreplay = ($elm['attribute']['data-tcpdf-headreplay'] ?? '') === '1';
        // Cells with equal borders share one record.
        $shared = [];
        if ($model === 'separate') {
            $layout['frame'] = $this->getHTMLEdgeWidths($tableSides);
            if ($headreplay) {
                $layout['frame']['B'] = 0.0;
            }

            foreach (\array_keys($grid) as $ckey) {
                $sides = $this->getHTMLBorderSideMap($this->getHTMLDOMBorderStyles($dom, $ckey));
                $inset = $this->getHTMLEdgeWidths($sides);
                if ($inset !== $zero) {
                    $record = ['inset' => $inset, 'ext' => $zero, 'outer' => []];
                    $rkey = \serialize($record);
                    $shared[$rkey] ??= $record;
                    $layout['cells'][$ckey] = $shared[$rkey];
                }
            }

            return $layout;
        }

        if ($headreplay) {
            // The last head row continues into the body: its bottom edge is an inner edge.
            unset($tableSides[2]);
        }

        $rows = $this->getHTMLTableCellRows($dom, $tablekey);
        $nrows = $rows['rows'];
        $owner = [];
        $boxes = [];
        $sides = [];
        foreach ($grid as $ckey => [$col, $colspan]) {
            [$row, $rowspan] = $rows['cells'][$ckey] ?? [0, 1];
            $box = [
                $row,
                $col,
                \max($row, \min($nrows, $row + $rowspan) - 1),
                \max($col, \min($cols, $col + $colspan) - 1),
            ];
            $boxes[$ckey] = $box;
            $sides[$ckey] = $this->getHTMLBorderSideMap($this->getHTMLDOMBorderStyles($dom, $ckey));
            for ($rdx = $box[0]; $rdx <= $box[2]; ++$rdx) {
                for ($cdx = $box[1]; $cdx <= $box[3]; ++$cdx) {
                    $owner[$rdx][$cdx] ??= $ckey;
                }
            }
        }

        $legacy = $model === 'legacy' ? $this->getHTMLTableLegacyBorderWidth($elm) : 0.0;
        $frameoff = $this->getHTMLTableFrameOffSides($boxes, $sides, $tableSides, $cols, $nrows);
        $frame = $zero;
        foreach ($boxes as $ckey => $box) {
            $ext = $zero;
            $outer = [];
            foreach (['T' => 0, 'R' => 1, 'B' => 2, 'L' => 3] as $edge => $side) {
                $own = $sides[$ckey][$side] ?? null;
                if ($this->isHTMLTableOuterEdge($box, $side, $cols, $nrows)) {
                    $resolved = $this->getHTMLCollapsedEdgeStyle($own, $tableSides[$side] ?? null);
                    if (isset($tableSides[$side])) {
                        // The table frame paints the edges where the table border wins,
                        // except on the sides the cells paint.
                        $outer[$side] = $resolved === $tableSides[$side] && !\in_array($side, $frameoff, true)
                            ? null
                            : $resolved;
                    }

                    $ext[$edge] = $this->getHTMLRenderableBorderWidth($resolved) / 2;
                    continue;
                }

                $neighbours = $this->getHTMLTableEdgeNeighbours($owner, $box, $side);
                // An inner edge without neighbour cells keeps the cell border.
                $width = $neighbours === [] ? $this->getHTMLRenderableBorderWidth($own) : 0.0;
                foreach ($neighbours as $nkey) {
                    $resolved = $this->getHTMLCollapsedEdgeStyle($sides[$nkey][($side + 2) % 4] ?? null, $own);
                    $width = \max($width, $this->getHTMLRenderableBorderWidth($resolved));
                }

                $ext[$edge] = $width / 2;
            }

            $frame = $this->addHTMLCollapsedTableFrame($frame, $box, $ext, $cols, $nrows);
            if ($ext === $zero && $outer === []) {
                continue;
            }

            $inset = $ext;
            if ($legacy > 0.0) {
                foreach ($inset as $edge => $half) {
                    $inset[$edge] = \max(0.0, $half - ($legacy / 2));
                }
            }

            $record = ['inset' => $inset, 'ext' => $ext, 'outer' => $outer];
            $rkey = \serialize($record);
            $shared[$rkey] ??= $record;
            $layout['cells'][$ckey] = $shared[$rkey];
        }

        if ($model === 'collapse') {
            $layout['frame'] = $frame;
            if ($headreplay) {
                $layout['frame']['B'] = 0.0;
            }
        }

        $layout['frameoff'] = $frameoff;

        return $layout;
    }

    /**
     * Returns the sides of a collapsed table frame where a cell edge resolves to hidden
     * while the table side is painted.
     *
     * @param array<int, array{0: int, 1: int, 2: int, 3: int}> $boxes Cell boxes by DOM key.
     * @param array<int, array<int, BorderStyle>> $sides Cell border styles by DOM key and side.
     * @param array<int, BorderStyle> $tableSides Table border styles by side.
     * @param int $cols Number of columns.
     * @param int $nrows Number of rows.
     *
     * @return list<int>
     */
    protected function getHTMLTableFrameOffSides(
        array $boxes,
        array $sides,
        array $tableSides,
        int $cols,
        int $nrows,
    ): array {
        $frameoff = [];
        foreach ($tableSides as $side => $tableStyle) {
            if ($this->getHTMLRenderableBorderWidth($tableStyle) <= 0.0) {
                continue;
            }

            foreach ($boxes as $ckey => $box) {
                $own = $sides[$ckey][$side] ?? null;
                if (
                    $own === null
                    || $this->getHTMLCollapsedBorderStyleName($own) !== 'hidden'
                    || !$this->isHTMLTableOuterEdge($box, $side, $cols, $nrows)
                ) {
                    continue;
                }

                $frameoff[] = $side;
                break;
            }
        }

        \sort($frameoff);

        return $frameoff;
    }

    /**
     * Returns true when a side of a cell box lies on the table edge.
     *
     * @param array{0: int, 1: int, 2: int, 3: int} $box First row, first column, last row and last column.
     * @param int $side Side: 0 top, 1 right, 2 bottom, 3 left.
     * @param int $cols Number of columns.
     * @param int $nrows Number of rows.
     */
    protected function isHTMLTableOuterEdge(array $box, int $side, int $cols, int $nrows): bool
    {
        return match ($side) {
            0 => $box[0] === 0,
            1 => $box[3] >= ($cols - 1),
            2 => $box[2] >= ($nrows - 1),
            default => $box[1] === 0,
        };
    }

    /**
     * Return the border widths of a table with collapsed borders updated with one cell:
     * half of the left edge of the first cell and of the right edge of the last cell of
     * the first row, half of the widest top and bottom edges.
     *
     * @param THTMLEdgeWidths $frame Table border widths.
     * @param array{0: int, 1: int, 2: int, 3: int} $box First row, first column, last row and last column of the cell.
     * @param THTMLEdgeWidths $ext Half of the resolved edges of the cell.
     * @param int $cols Number of columns.
     * @param int $nrows Number of rows.
     *
     * @return THTMLEdgeWidths
     */
    protected function addHTMLCollapsedTableFrame(array $frame, array $box, array $ext, int $cols, int $nrows): array
    {
        if ($box[0] === 0) {
            $frame['T'] = \max($frame['T'], $ext['T']);
            $frame['L'] = $box[1] === 0 ? $ext['L'] : $frame['L'];
            $frame['R'] = $box[3] >= ($cols - 1) ? $ext['R'] : $frame['R'];
        }

        if ($box[2] >= ($nrows - 1)) {
            $frame['B'] = \max($frame['B'], $ext['B']);
        }

        return $frame;
    }

    /**
     * Returns the DOM keys of the cells across one side of a cell box, one per grid
     * slot, without duplicates.
     *
     * @param array<int, array<int, int>> $owner Cell DOM key by row and column.
     * @param array{0: int, 1: int, 2: int, 3: int} $box First row, first column, last row and last column.
     * @param int $side Side: 0 top, 1 right, 2 bottom, 3 left.
     *
     * @return array<int, int>
     */
    protected function getHTMLTableEdgeNeighbours(array $owner, array $box, int $side): array
    {
        $keys = [];
        if ($side === 0 || $side === 2) {
            $row = $side === 0 ? $box[0] - 1 : $box[2] + 1;
            for ($cdx = $box[1]; $cdx <= $box[3]; ++$cdx) {
                $nkey = $owner[$row][$cdx] ?? null;
                if ($nkey !== null) {
                    $keys[$nkey] = $nkey;
                }
            }

            return $keys;
        }

        $col = $side === 3 ? $box[1] - 1 : $box[3] + 1;
        for ($rdx = $box[0]; $rdx <= $box[2]; ++$rdx) {
            $nkey = $owner[$rdx][$col] ?? null;
            if ($nkey !== null) {
                $keys[$nkey] = $nkey;
            }
        }

        return $keys;
    }

    /**
     * Returns the row index and the row span of each cell of a table, keyed by DOM
     * index, and the number of rows. Nested tables are excluded.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param int $tablekey DOM index of the opening table tag.
     *
     * @return array{rows: int, cells: array<int, array{0: int, 1: int}>}
     */
    protected function getHTMLTableCellRows(array $dom, int $tablekey): array
    {
        $cells = [];
        $row = -1;
        foreach ($this->getHTMLTableOwnTagNodes($dom, $tablekey) as $key => $elm) {
            $val = $elm['value'];
            if ($val === 'tr' && $elm['opening']) {
                ++$row;
                continue;
            }

            if (!$elm['opening'] || $val !== 'td' && $val !== 'th') {
                continue;
            }

            $cell = $this->getHTMLDOMNode($dom, $key);
            if ($cell !== null) {
                $cells[$key] = [\max(0, $row), $this->getHTMLTableCellSpanAttr($cell, 'rowspan')];
            }
        }

        return ['rows' => \max(1, $row + 1), 'cells' => $cells];
    }

    /**
     * Returns the border styles of the four sides (0 top, 1 right, 2 bottom, 3 left),
     * with an 'all' entry applied to the sides without their own style.
     *
     * @param array<int|string, BorderStyle> $styles Border styles by side.
     *
     * @return array<int, BorderStyle>
     */
    protected function getHTMLBorderSideMap(array $styles): array
    {
        $sides = [];
        foreach ([0, 1, 2, 3] as $side) {
            $style = $styles[$side] ?? $styles['all'] ?? null;
            if ($style !== null) {
                $sides[$side] = $style;
            }
        }

        return $sides;
    }

    /**
     * Returns the painted width of each side.
     *
     * @param array<int, BorderStyle> $sides Border styles by side.
     *
     * @return THTMLEdgeWidths
     */
    protected function getHTMLEdgeWidths(array $sides): array
    {
        return [
            'T' => $this->getHTMLRenderableBorderWidth($sides[0] ?? null),
            'R' => $this->getHTMLRenderableBorderWidth($sides[1] ?? null),
            'B' => $this->getHTMLRenderableBorderWidth($sides[2] ?? null),
            'L' => $this->getHTMLRenderableBorderWidth($sides[3] ?? null),
        ];
    }

    /**
     * Returns the painted width of a border style: 0 when it is missing or not rendered.
     *
     * @param ?BorderStyle $style
     */
    protected function getHTMLRenderableBorderWidth(?array $style): float
    {
        if ($style === null || !$this->isHTMLRenderableBorderStyle($style)) {
            return 0.0;
        }

        return $style['lineWidth'];
    }

    /**
     * Returns the collapsed style of an edge shared by two borders; the first one wins
     * ties, a missing border yields the other one.
     *
     * @param ?BorderStyle $first
     * @param ?BorderStyle $second
     *
     * @return ?BorderStyle
     */
    protected function getHTMLCollapsedEdgeStyle(?array $first, ?array $second): ?array
    {
        if ($first === null) {
            return $second;
        }

        if ($second === null) {
            return $first;
        }

        return $this->getHTMLCollapsedPreferredBorderStyle($first, $second);
    }

    /**
     * Returns the border styles of a collapsed table cell with its outer sides
     * replaced by the styles resolved against the table border.
     *
     * @param array<int|string, BorderStyle> $styles Cell border styles.
     * @param array<int, ?BorderStyle> $outer Resolved outer sides.
     *
     * @return array<int|string, BorderStyle>
     */
    protected function applyHTMLTableOuterBorders(array $styles, array $outer): array
    {
        if ($outer === []) {
            return $styles;
        }

        $sides = $this->getHTMLBorderSideMap($styles);
        foreach ($outer as $side => $style) {
            if ($style === null) {
                unset($sides[$side]);
                continue;
            }

            $sides[$side] = $style;
        }

        return $sides;
    }

    /**
     * Returns padding widths grown by border widths.
     *
     * @param array{T: float, R: float, B: float, L: float} $padding
     * @param ?THTMLEdgeWidths $border
     *
     * @return array{T: float, R: float, B: float, L: float}
     */
    protected function addHTMLEdgeWidths(array $padding, ?array $border): array
    {
        if ($border === null) {
            return $padding;
        }

        return [
            'T' => $padding['T'] + $border['T'],
            'R' => $padding['R'] + $border['R'],
            'B' => $padding['B'] + $border['B'],
            'L' => $padding['L'] + $border['L'],
        ];
    }
}
