<?php

declare(strict_types=1);

/**
 * InlineBlockRow.php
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
 * Com\Tecnick\Pdf\HTML\InlineBlockRow
 *
 * Vertical alignment of the inline-blocks of a line. When a parent has an inline-block
 * child with vertical-align middle or bottom, its output from the first inline-block
 * child onward is buffered until the line ends, a block-level box opens, the parent
 * closes or a page break writes the buffer; each box is then moved down to the middle
 * or the bottom of the tallest margin box of its line.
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
 * @phpstan-import-type THTMLAttrib from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLInlineBlockRow from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLInlineBlockRowItem from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLCaptureMark from \Com\Tecnick\Pdf\HTML
 */
trait InlineBlockRow
{
    /**
     * Returns true when a node has a direct child that is an inline-block, not floated,
     * with vertical-align middle or bottom. The result is cached by node.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $parent DOM index of the parent node.
     */
    protected function hasHTMLAlignedInlineBlockChild(array &$hrc, int $parent): bool
    {
        if (isset($hrc['ibaligned'][$parent])) {
            return $hrc['ibaligned'][$parent];
        }

        $found = false;
        $end = $parent >= 0 ? $this->findHTMLClosingTagIndex($hrc['dom'], $parent) : \count($hrc['dom']);
        if ($end <= $parent) {
            $end = \count($hrc['dom']);
        }

        for ($key = $parent + 1; $key < $end; ++$key) {
            $raw = $hrc['dom'][$key] ?? null;
            if ($raw === null || !$raw['tag'] || !$raw['opening'] || $raw['parent'] !== $parent) {
                continue;
            }

            $node = $this->getHTMLDOMNode($hrc['dom'], $key);
            if ($node !== null && $this->isHTMLAlignedInlineBlock($node)) {
                $found = true;
                break;
            }
        }

        $hrc['ibaligned'][$parent] = $found;

        return $found;
    }

    /**
     * Returns true for a node displayed as an inline-block, not floated, with
     * vertical-align middle or bottom.
     *
     * @param THTMLAttrib $node DOM node.
     */
    protected function isHTMLAlignedInlineBlock(array $node): bool
    {
        if (\strtolower(\trim($node['display'])) !== 'inline-block') {
            return false;
        }

        $float = \strtolower(\trim($node['float']));
        if ($float !== '' && $float !== 'none') {
            return false;
        }

        return \in_array(\strtolower(\trim($node['valign'])), ['middle', 'bottom'], true);
    }

    /**
     * Starts an inline-block of a parent with aligned inline-blocks: opens the row
     * buffer of the parent when needed and records the start of the box content.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM index of the inline-block.
     * @param float $top Top of the margin box.
     */
    protected function startHTMLInlineBlockRowItem(array &$hrc, int $key, float $top): void
    {
        $node = $this->getHTMLDOMNode($hrc['dom'], $key);
        if ($node === null || !$this->hasHTMLAlignedInlineBlockChild($hrc, $node['parent'])) {
            return;
        }

        $rows = $hrc['ibrows'] ?? [];
        $ridx = \array_key_last($rows);
        if ($ridx === null || $rows[$ridx]['parent'] !== $node['parent']) {
            $hrc['blockbuf'][] = [
                'openkey' => -2,
                'bx' => 0.0,
                'by' => $top,
                'bw' => 0.0,
                'buffer' => '',
                'celldepth' => \count($hrc['bcellctx']),
                'decorate' => false,
                'row' => true,
            ];
            $rows[] = ['parent' => $node['parent'], 'items' => []];
            $ridx = \array_key_last($rows);
        }

        $rows[$ridx]['items'][$key] = [
            'start' => \strlen($this->getHTMLInlineBlockRowBuffer($hrc)),
            'end' => -1,
            'top' => $top,
            'pid' => (int) $this->page->getPageId(),
            'bottom' => $top,
            'valign' => \strtolower(\trim($node['valign'])),
            'mark' => $this->getHTMLInlineBlockRowItemMark($node),
            'range' => null,
        ];
        $hrc['ibrows'] = $rows;
    }

    /**
     * Returns the capture mark of an inline-block row item. The named destination of
     * the inline-block id, set before the box opens, is part of the item.
     *
     * @param THTMLAttrib $node Inline-block node.
     *
     * @return THTMLCaptureMark
     */
    protected function getHTMLInlineBlockRowItemMark(array $node): array
    {
        $mark = $this->getHTMLCaptureMark();
        $idAttr = $node['attribute']['id'] ?? '';
        if (\is_string($idAttr) && \trim($idAttr) !== '' && $this->htmlDiscardDepth === 0 && $mark[2] > 0) {
            --$mark[2];
        }

        return $mark;
    }

    /**
     * Records the bottom of the margin box of an inline-block row item.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM index of the inline-block.
     * @param float $bottom Bottom of the margin box.
     */
    protected function setHTMLInlineBlockRowItemBottom(array &$hrc, int $key, float $bottom): void
    {
        $ridx = \array_key_last($hrc['ibrows'] ?? []);
        if ($ridx === null || !isset($hrc['ibrows'][$ridx]['items'][$key])) {
            return;
        }

        $hrc['ibrows'][$ridx]['items'][$key]['bottom'] = $bottom;
    }

    /**
     * Records the end of the content of an inline-block row item, after the output of
     * its closing tag reached the row buffer.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM index of the inline-block.
     */
    protected function endHTMLInlineBlockRowItem(array &$hrc, int $key): void
    {
        $ridx = \array_key_last($hrc['ibrows'] ?? []);
        if ($ridx === null || !isset($hrc['ibrows'][$ridx]['items'][$key])) {
            return;
        }

        $item = $hrc['ibrows'][$ridx]['items'][$key];
        $item['end'] = \strlen($this->getHTMLInlineBlockRowBuffer($hrc));
        $item['range'] = $this->getHTMLCaptureRange($item['mark']);
        if ((int) $this->page->getPageId() !== $item['pid']) {
            // A box split over pages stays where it is.
            $item['end'] = -1;
        }

        $hrc['ibrows'][$ridx]['items'][$key] = $item;
    }

    /**
     * Returns the content of the innermost row buffer.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     */
    protected function getHTMLInlineBlockRowBuffer(array $hrc): string
    {
        for ($idx = \count($hrc['blockbuf']) - 1; $idx >= 0; --$idx) {
            if ($hrc['blockbuf'][$idx]['row'] ?? false) {
                return $hrc['blockbuf'][$idx]['buffer'];
            }
        }

        return '';
    }

    /**
     * Closes the rows of the given parent: each middle or bottom item is moved down in
     * its line and the row buffer is returned.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $parent DOM index of the parent node, or -1 for every open row.
     */
    protected function settleHTMLInlineBlockRows(array &$hrc, int $parent): string
    {
        $out = '';
        while (true) {
            $row = $this->getHTMLLastInlineBlockRow($hrc);
            if ($row === null || $parent >= 0 && $row['parent'] !== $parent) {
                break;
            }

            $out .= $this->settleHTMLLastInlineBlockRow($hrc);
        }

        return $out;
    }

    /**
     * Closes the innermost rows whose line is finished before a node is rendered. A
     * row is finished when the cursor left its line or the node opens a block-level
     * box, its buffer is the innermost block buffer and all its boxes are closed.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param THTMLAttrib $elm Node about to be rendered.
     * @param float $tpy Ordinate of the cursor.
     */
    protected function settleHTMLFinishedInlineBlockRows(array &$hrc, array $elm, float $tpy): string
    {
        $out = '';
        $opensblock = $elm['tag'] && $elm['opening'] && $this->isHTMLBlockLevelNode($elm);
        while (true) {
            $row = $this->getHTMLLastInlineBlockRow($hrc);
            $bidx = \array_key_last($hrc['blockbuf']);
            if ($row === null || $bidx === null || !($hrc['blockbuf'][$bidx]['row'] ?? false)) {
                break;
            }

            $open = \array_filter($row['items'], static fn(array $item): bool => $item['range'] === null);
            if ($open !== [] || !$opensblock && !$this->isHTMLInlineBlockRowLineLeft($row, $tpy)) {
                break;
            }

            $out .= $this->settleHTMLLastInlineBlockRow($hrc);
        }

        return $out;
    }

    /**
     * Returns the innermost open row, or null.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     *
     * @return THTMLInlineBlockRow|null
     */
    protected function getHTMLLastInlineBlockRow(array $hrc): ?array
    {
        $rows = $hrc['ibrows'] ?? [];
        $ridx = \array_key_last($rows);

        return $ridx === null ? null : $rows[$ridx];
    }

    /**
     * Returns true when the cursor is no longer on the line of the last item of a row,
     * or the row has no items.
     *
     * @param THTMLInlineBlockRow $row Row.
     * @param float $tpy Ordinate of the cursor.
     */
    protected function isHTMLInlineBlockRowLineLeft(array $row, float $tpy): bool
    {
        $last = \end($row['items']);
        if ($last === false) {
            return true;
        }

        return $last['pid'] !== (int) $this->page->getPageId() || \abs($tpy - $last['top']) > self::WIDTH_TOLERANCE;
    }

    /**
     * Returns true for a node that opens a block-level box: not inline, inline-block or
     * hidden, and not floated.
     *
     * @param THTMLAttrib $node DOM node.
     */
    protected function isHTMLBlockLevelNode(array $node): bool
    {
        $display = \strtolower(\trim($node['display']));
        if (\in_array($display, ['', 'inline', 'inline-block', 'none'], true)) {
            return false;
        }

        $float = \strtolower(\trim($node['float']));

        return $float === '' || $float === 'none';
    }

    /**
     * Closes the innermost row: its middle or bottom items are moved down in their
     * lines and the row buffer is passed to the enclosing capture context or returned.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     */
    protected function settleHTMLLastInlineBlockRow(array &$hrc): string
    {
        $rows = $hrc['ibrows'] ?? [];
        $row = \array_pop($rows);
        if ($row === null) {
            return '';
        }

        $hrc['ibrows'] = $rows;
        $buffer = '';
        for ($idx = \count($hrc['blockbuf']) - 1; $idx >= 0; --$idx) {
            if (!($hrc['blockbuf'][$idx]['row'] ?? false)) {
                continue;
            }

            $buffer = $hrc['blockbuf'][$idx]['buffer'];
            \array_splice($hrc['blockbuf'], $idx, 1);
            break;
        }

        $buffer = $this->alignHTMLInlineBlockRow($buffer, $row);

        return $this->captureHTMLFragment($hrc, $buffer) ? '' : $buffer;
    }

    /**
     * Returns a row buffer with each middle or bottom item moved down in its line. The
     * items of a line share the top of their margin boxes and the page.
     *
     * @param string $buffer Row buffer.
     * @param THTMLInlineBlockRow $row Row.
     */
    protected function alignHTMLInlineBlockRow(string $buffer, array $row): string
    {
        $linebottom = [];
        foreach ($row['items'] as $item) {
            if ($item['end'] < $item['start'] || $item['range'] === null) {
                // A box split over pages or still open does not size its line.
                continue;
            }

            $line = $this->getHTMLInlineBlockRowLineKey($item);
            $linebottom[$line] = \max($linebottom[$line] ?? $item['bottom'], $item['bottom']);
        }

        $items = \array_reverse($row['items'], true);
        foreach ($items as $item) {
            if ($item['end'] < $item['start'] || $item['range'] === null) {
                continue;
            }

            $line = $this->getHTMLInlineBlockRowLineKey($item);
            $gap = ($linebottom[$line] ?? $item['bottom']) - $item['bottom'];
            $offset = match ($item['valign']) {
                'middle' => $gap / 2,
                'bottom' => $gap,
                default => 0.0,
            };
            if ($offset <= self::WIDTH_TOLERANCE) {
                continue;
            }

            $segment = \substr($buffer, $item['start'], $item['end'] - $item['start']);
            $buffer =
                \substr($buffer, 0, $item['start'])
                . $this->getHTMLShiftedContent($segment, $offset)
                . \substr($buffer, $item['end']);
            $this->shiftHTMLCapturedGeometry($item['range'], $offset);
        }

        return $buffer;
    }

    /**
     * Returns the buffer of a row written at a page break, with the items of its
     * finished lines moved down in their lines, and drops the items of the row. The
     * boxes of a line with a box cut by the break stay at the top of the line.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $bufidx Index of the row buffer in the block buffer stack.
     * @param string $buffer Row buffer.
     */
    protected function alignHTMLFlushedInlineBlockRow(array &$hrc, int $bufidx, string $buffer): string
    {
        $ridx = -1;
        for ($idx = 0; $idx <= $bufidx; ++$idx) {
            $ridx += $hrc['blockbuf'][$idx]['row'] ?? false ? 1 : 0;
        }

        if (!isset($hrc['ibrows'][$ridx])) {
            return $buffer;
        }

        $row = $hrc['ibrows'][$ridx];
        $cut = [];
        foreach ($row['items'] as $item) {
            if ($item['range'] !== null) {
                continue;
            }

            $cut[$this->getHTMLInlineBlockRowLineKey($item)] = true;
        }

        $row['items'] = \array_filter(
            $row['items'],
            fn(array $item): bool => !isset($cut[$this->getHTMLInlineBlockRowLineKey($item)]),
        );
        $hrc['ibrows'][$ridx]['items'] = [];

        return $this->alignHTMLInlineBlockRow($buffer, $row);
    }

    /**
     * Returns the key of the line of a row item: its page and the top of its margin box.
     *
     * @param THTMLInlineBlockRowItem $item Row item.
     */
    protected function getHTMLInlineBlockRowLineKey(array $item): string
    {
        return \sprintf('%d:%.6F', $item['pid'], $item['top']);
    }
}
