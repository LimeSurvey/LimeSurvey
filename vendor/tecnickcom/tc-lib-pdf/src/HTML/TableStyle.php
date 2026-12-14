<?php

declare(strict_types=1);

/**
 * TableStyle.php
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
 * Com\Tecnick\Pdf\HTML\TableStyle
 *
 * HTML table cell borders, fill styles and transparency.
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
 * @phpstan-import-type THTMLDOMNode from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type BorderStyle from \Com\Tecnick\Pdf\CSS
 * @phpstan-import-type BorderStyleOpt from \Com\Tecnick\Pdf\CSS
 * @phpstan-import-type THTMLRadii from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLTableState from \Com\Tecnick\Pdf\HTML
 */
trait TableStyle
{
    /**
     * Build border styles for HTML table cells.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     *
     * @return array<int|string, BorderStyle>
     */
    protected function getHTMLTableCellBorderStyles(array &$hrc, int $key): array
    {
        return $this->getHTMLDOMBorderStyles($hrc['dom'], $key);
    }

    /**
     * Build the border styles of a DOM node by side.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param int $key DOM array key.
     *
     * @return array<int|string, BorderStyle>
     */
    protected function getHTMLDOMBorderStyles(array $dom, int $key): array
    {
        if ($key < 0) {
            return [];
        }

        $elm = $this->getHTMLDOMNode($dom, $key);
        if (!\is_array($elm)) {
            return [];
        }

        if ($elm['border'] === []) {
            return [];
        }

        /** @var array<string, BorderStyle> $border */
        $border = $elm['border'];
        $styles = [];

        $hasSideOverrides = isset($border['T']) || isset($border['R']) || isset($border['B']) || isset($border['L']);

        if (isset($border['LTRB']) && !$hasSideOverrides) {
            $styles['all'] = $border['LTRB'];
            return $styles;
        }

        $fallback = isset($border['LTRB']) ? $border['LTRB'] : null;

        if (isset($border['T'])) {
            $styles[0] = $border['T'];
        } elseif ($fallback !== null) {
            $styles[0] = $fallback;
        }
        if (isset($border['R'])) {
            $styles[1] = $border['R'];
        } elseif ($fallback !== null) {
            $styles[1] = $fallback;
        }
        if (isset($border['B'])) {
            $styles[2] = $border['B'];
        } elseif ($fallback !== null) {
            $styles[2] = $fallback;
        }
        if (isset($border['L'])) {
            $styles[3] = $border['L'];
        } elseif ($fallback !== null) {
            $styles[3] = $fallback;
        }

        return $styles;
    }

    /**
     * Return the width of each painted side of the own border of a node: zero for
     * sides without a renderable border and for a border equal to the parent one.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     *
     * @return array{T: float, R: float, B: float, L: float}
     */
    protected function getHTMLBorderWidths(array &$hrc, int $key): array
    {
        return $this->getHTMLDOMBorderWidths($hrc['dom'], $key);
    }

    /**
     * Return the width of each painted side of the own border of a DOM node (see
     * getHTMLBorderWidths()).
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param int $key DOM array key.
     *
     * @return array{T: float, R: float, B: float, L: float}
     */
    protected function getHTMLDOMBorderWidths(array $dom, int $key): array
    {
        $none = ['T' => 0.0, 'R' => 0.0, 'B' => 0.0, 'L' => 0.0];
        $node = $this->getHTMLDOMNode($dom, $key);
        if ($node === null || $node['border'] === []) {
            return $none;
        }

        $parentkey = $node['parent'];
        $parent = $parentkey >= 0 ? $this->getHTMLDOMNode($dom, $parentkey) : null;
        if ($parent !== null && $parent['border'] === $node['border']) {
            return $none;
        }

        $sides = $this->getHTMLBorderSideStyles($this->getHTMLDOMBorderStyles($dom, $key));

        return [
            'T' => $sides[0]['lineWidth'] ?? 0.0,
            'R' => $sides[1]['lineWidth'] ?? 0.0,
            'B' => $sides[2]['lineWidth'] ?? 0.0,
            'L' => $sides[3]['lineWidth'] ?? 0.0,
        ];
    }

    /**
     * In collapsed tables, shared borders should be owned by a single cell.
     * Keep the leading top/left edges on the first row/column and let the
     * neighboring preceding cells provide shared edges elsewhere.
     *
     * @param array<int|string, mixed> $styles
     * @return array<int|string, BorderStyle>
     */
    protected function getHTMLCollapsedTableCellBorderStyles(array $styles, bool $keepTop, bool $keepLeft): array
    {
        if ($styles === []) {
            return [];
        }

        if (isset($styles['all'])) {
            $styles = [0 => $styles['all'], 1 => $styles['all'], 2 => $styles['all'], 3 => $styles['all']];
        }

        $normalized = [];
        foreach (\array_keys($styles) as $side) {
            if (!isset($styles[$side]) || !\is_array($styles[$side])) {
                continue;
            }

            $resolved = $this->getCSSDefaultBorderStyle();
            if (isset($styles[$side]['lineWidth']) && \is_numeric($styles[$side]['lineWidth'])) {
                $resolved['lineWidth'] = (float) $styles[$side]['lineWidth'];
            }
            if (isset($styles[$side]['lineCap']) && \is_string($styles[$side]['lineCap'])) {
                $resolved['lineCap'] = $styles[$side]['lineCap'];
            }
            if (isset($styles[$side]['lineJoin']) && \is_string($styles[$side]['lineJoin'])) {
                $resolved['lineJoin'] = $styles[$side]['lineJoin'];
            }
            if (isset($styles[$side]['miterLimit']) && \is_numeric($styles[$side]['miterLimit'])) {
                $resolved['miterLimit'] = (float) $styles[$side]['miterLimit'];
            }
            if (isset($styles[$side]['dashArray']) && \is_array($styles[$side]['dashArray'])) {
                $dashArray = [];
                foreach (\array_keys($styles[$side]['dashArray']) as $dashkey) {
                    if (!\is_numeric($styles[$side]['dashArray'][$dashkey] ?? null)) {
                        continue;
                    }

                    $dashArray[] = (int) $styles[$side]['dashArray'][$dashkey];
                }

                $resolved['dashArray'] = $dashArray;
            }
            if (isset($styles[$side]['dashPhase']) && \is_numeric($styles[$side]['dashPhase'])) {
                $resolved['dashPhase'] = (float) $styles[$side]['dashPhase'];
            }
            if (isset($styles[$side]['lineColor']) && \is_string($styles[$side]['lineColor'])) {
                $resolved['lineColor'] = $styles[$side]['lineColor'];
            }
            if (isset($styles[$side]['fillColor']) && \is_string($styles[$side]['fillColor'])) {
                $resolved['fillColor'] = $styles[$side]['fillColor'];
            }
            if (isset($styles[$side]['cssBorderStyle']) && \is_string($styles[$side]['cssBorderStyle'])) {
                $resolved['cssBorderStyle'] = $styles[$side]['cssBorderStyle'];
            }

            $normalized[$side] = $resolved;
        }

        if (!$keepTop) {
            unset($normalized[0]);
        }
        if (!$keepLeft) {
            unset($normalized[3]);
        }

        return $normalized;
    }

    /**
     * Determine the CSS border-style keyword used for collapsed-border precedence.
     *
     * @param BorderStyleOpt $style
     */
    protected function getHTMLCollapsedBorderStyleName(array $style): string
    {
        if (isset($style['cssBorderStyle'])) {
            return \strtolower($style['cssBorderStyle']);
        }

        if (isset($style['dashArray']) && $style['dashArray'] !== []) {
            $dash = (int) ($style['dashArray'][0] ?? 0);
            if ($dash === 1) {
                return 'dotted';
            }

            return 'dashed';
        }

        $width = isset($style['lineWidth']) ? $style['lineWidth'] : 0.0;

        return $width > 0.0 ? 'solid' : 'none';
    }

    /**
     * Rank CSS border styles for collapsed-border conflict resolution.
     */
    protected function getHTMLCollapsedBorderStyleRank(string $style): int
    {
        return match ($style) {
            'hidden' => 100,
            'double' => 8,
            'solid' => 7,
            'dashed' => 6,
            'dotted' => 5,
            'ridge' => 4,
            'outset' => 3,
            'groove' => 2,
            'inset' => 1,
            'none' => 0,
            default => 7,
        };
    }

    /**
     * Check whether a parsed border style should render.
     *
     * @param BorderStyleOpt $style
     */
    protected function isHTMLRenderableBorderStyle(array $style): bool
    {
        $styleName = $this->getHTMLCollapsedBorderStyleName($style);
        if ($styleName === 'none' || $styleName === 'hidden') {
            return false;
        }

        return isset($style['lineWidth']) && $style['lineWidth'] > 0.0;
    }

    /**
     * Remove border styles that must not be stroked (zero width, none/hidden).
     *
     * @param array<int|string, mixed> $styles
     *
     * @return array<int|string, BorderStyleOpt>
     */
    protected function filterHTMLRenderableBorderStyles(array $styles): array
    {
        $renderable = [];
        foreach (\array_keys($styles) as $skey) {
            if (!isset($styles[$skey]) || !\is_array($styles[$skey])) {
                continue;
            }

            /** @var BorderStyleOpt $style */
            $style = $styles[$skey];
            if ($this->isHTMLRenderableBorderStyle($style)) {
                $renderable[$skey] = $style;
            }
        }

        return $renderable;
    }

    /**
     * Pick the preferred collapsed-border style between adjacent edges.
     * Prefer hidden, then greater width, then CSS style precedence.
     *
     * @param BorderStyle $leftStyle
     * @param BorderStyle $rightStyle
     *
     * @return BorderStyle
     */
    protected function getHTMLCollapsedPreferredBorderStyle(array $leftStyle, array $rightStyle): array
    {
        $leftKind = $this->getHTMLCollapsedBorderStyleName($leftStyle);
        $rightKind = $this->getHTMLCollapsedBorderStyleName($rightStyle);

        if ($leftKind === 'hidden') {
            return $leftStyle + ['lineWidth' => 0.0];
        }

        if ($rightKind === 'hidden') {
            return $rightStyle + ['lineWidth' => 0.0];
        }

        if ($leftKind === 'none') {
            return $rightStyle + ['lineWidth' => 0.0];
        }

        if ($rightKind === 'none') {
            return $leftStyle + ['lineWidth' => 0.0];
        }

        $leftWidth = $leftStyle['lineWidth'];
        $rightWidth = $rightStyle['lineWidth'];

        if ($rightWidth > $leftWidth) {
            return $rightStyle + ['lineWidth' => $rightWidth];
        }

        if ($leftWidth === $rightWidth) {
            $leftRank = $this->getHTMLCollapsedBorderStyleRank($leftKind);
            $rightRank = $this->getHTMLCollapsedBorderStyleRank($rightKind);

            if ($rightRank > $leftRank) {
                return $rightStyle + ['lineWidth' => $rightWidth];
            }
        }

        return $leftStyle + ['lineWidth' => $leftWidth];
    }

    /**
     * Pick the preferred collapsed shared vertical border style.
     * Equal-tie ownership follows table direction: left cell in LTR, right cell in RTL.
     *
     * @param BorderStyle $leftCellStyle
     * @param BorderStyle $rightCellStyle
     *
     * @return BorderStyle
     */
    protected function getHTMLCollapsedPreferredVerticalBorderStyle(
        array $leftCellStyle,
        array $rightCellStyle,
        string $dir = 'ltr',
    ): array {
        if (\strtolower(\trim($dir)) === 'rtl') {
            return $this->getHTMLCollapsedPreferredBorderStyle($rightCellStyle, $leftCellStyle);
        }

        return $this->getHTMLCollapsedPreferredBorderStyle($leftCellStyle, $rightCellStyle);
    }

    /**
     * Build fill style for HTML table cells.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     *
     * @return ?BorderStyle
     */
    protected function getHTMLTableCellFillStyle(array &$hrc, int $key): ?array
    {
        if ($key < 0) {
            return null;
        }

        $elm = $this->getHTMLDOMNode($hrc['dom'], $key);
        if (!\is_array($elm)) {
            return null;
        }

        if ($elm['bgcolor'] === '' || !\is_string($elm['bgcolor'])) {
            return null;
        }

        return $this->getHTMLFillStyle($elm['bgcolor']);
    }

    /**
     * Build fill style for HTML background painting.
     *
     * @return BorderStyle
     */
    protected function getHTMLFillStyle(string $fillcolor): array
    {
        return [
            'lineWidth' => 0,
            'lineCap' => 'butt',
            'lineJoin' => 'miter',
            'miterLimit' => 10,
            'dashArray' => [],
            'dashPhase' => 0,
            'lineColor' => '',
            'fillColor' => $fillcolor,
        ];
    }

    /**
     * Return a PDF alpha (ExtGState) command derived from a CSS color value.
     *
     * When $resetOpaque is true, an alpha command is always emitted in
     * transparency-capable modes.
     */
    protected function getHTMLColorAlphaCmd(string $color, bool $resetOpaque = false): string
    {
        if (!$this->isTransparencyAllowed() || $color === '') {
            return '';
        }

        try {
            $col = $this->color->getColorObj($color);
            if ($col === null) {
                return '';
            }

            $rgb = $col->toRgbArray();
            $alpha = $rgb['alpha'] ?? 1.0;
            if ($alpha < 0.0) {
                $alpha = 0.0;
            } elseif ($alpha > 1.0) {
                $alpha = 1.0;
            }
            if (!$resetOpaque && $alpha >= 1.0) {
                return '';
            }

            return $this->graph->getAlpha($alpha, 'Normal', $alpha);
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * Return a PDF alpha (ExtGState) command for a fill style when the fill color
     * carries an alpha channel (RGBA/HSLA) and transparency is allowed.
     *
     * Returns an empty string when no alpha override is needed (alpha == 1.0,
     * transparency is disallowed for the active PDF mode, or color parsing fails).
     *
     * @param array<array-key, mixed> $fillstyle Fill style array with optional 'fillColor' key.
     */
    protected function getHTMLFillAlphaCmd(array $fillstyle): string
    {
        $fillColor = isset($fillstyle['fillColor']) && \is_string($fillstyle['fillColor'])
            ? $fillstyle['fillColor']
            : '';

        return $this->getHTMLColorAlphaCmd($fillColor);
    }

    /**
     * Return a PDF alpha (ExtGState) command for a border stroke derived from
     * its line color.
     *
     * Border strokes are emitted after the cell content, where a translucent
     * state (e.g. an RGBA text or fill color) may still be current. An alpha
     * command is always emitted in transparency-capable modes, so an opaque
     * border is painted at full opacity and a border color carrying its own
     * alpha channel is honored.
     *
     * @param array<array-key, mixed> $strokestyle Stroke style array with optional 'lineColor' key.
     */
    protected function getHTMLStrokeAlphaCmd(array $strokestyle): string
    {
        if (!$this->isTransparencyAllowed()) {
            return '';
        }

        $lineColor = isset($strokestyle['lineColor']) && \is_string($strokestyle['lineColor'])
            ? $strokestyle['lineColor']
            : '';

        if ($lineColor === '') {
            // No explicit border color: reset to fully opaque so a previously
            // active translucent state does not leak into the stroke.
            return $this->graph->getAlpha(1.0, 'Normal', 1.0);
        }

        return $this->getHTMLColorAlphaCmd($lineColor, true);
    }

    /**
     * Normalize a border style array to the graph style dictionary accepted by drawing methods.
     *
     * @param array<array-key, mixed> $style
     *
     * @return array{
     *     dashArray?: array<array-key, int>,
     *     dashPhase?: float,
     *     fillColor?: string,
     *     lineCap?: string,
     *     lineColor?: string,
     *     lineJoin?: string,
     *     lineWidth?: float,
     *     miterLimit?: float
     * }
     */
    protected function normalizeHTMLGraphStyleArray(array $style): array
    {
        $normalized = [];

        if (isset($style['lineWidth']) && \is_numeric($style['lineWidth'])) {
            $normalized['lineWidth'] = (float) $style['lineWidth'];
        }

        if (isset($style['lineCap']) && \is_string($style['lineCap'])) {
            $normalized['lineCap'] = $style['lineCap'];
        }

        if (isset($style['lineJoin']) && \is_string($style['lineJoin'])) {
            $normalized['lineJoin'] = $style['lineJoin'];
        }

        if (isset($style['miterLimit']) && \is_numeric($style['miterLimit'])) {
            $normalized['miterLimit'] = (float) $style['miterLimit'];
        }

        if (isset($style['dashArray']) && \is_array($style['dashArray'])) {
            $dashArray = [];
            foreach (\array_keys($style['dashArray']) as $dashkey) {
                if (!\is_numeric($style['dashArray'][$dashkey] ?? null)) {
                    continue;
                }

                $dashArray[] = (int) $style['dashArray'][$dashkey];
            }

            $normalized['dashArray'] = $dashArray;
        }

        if (isset($style['dashPhase']) && \is_numeric($style['dashPhase'])) {
            $normalized['dashPhase'] = (float) $style['dashPhase'];
        }

        if (isset($style['lineColor']) && \is_string($style['lineColor'])) {
            $normalized['lineColor'] = $style['lineColor'];
        }

        if (isset($style['fillColor']) && \is_string($style['fillColor'])) {
            $normalized['fillColor'] = $style['fillColor'];
        }

        return $normalized;
    }

    /**
     * Normalize a border-style map to graph style dictionaries accepted by Cell/Graph APIs.
     *
     * @param array<int|string, mixed> $styles
     *
     * @return array<int|string, array{
     *     dashArray?: array<array-key, int>,
     *     dashPhase?: float,
     *     fillColor?: string,
     *     lineCap?: string,
     *     lineColor?: string,
     *     lineJoin?: string,
     *     lineWidth?: float,
     *     miterLimit?: float
     * }>
     */
    protected function normalizeHTMLGraphStyleMap(array $styles): array
    {
        $normalized = [];
        foreach (\array_keys($styles) as $key) {
            if (!isset($styles[$key]) || !\is_array($styles[$key])) {
                continue;
            }

            $normalized[$key] = $this->normalizeHTMLGraphStyleArray($styles[$key]);
        }

        return $normalized;
    }

    /**
     * Returns the PDF code of the borders of a box, painted inside the box grown by the
     * given outset, as an Artifact in tagged mode.
     *
     * @param array<int|string, mixed> $styles Border styles by side.
     * @param THTMLRadii $radii Corner radii.
     * @param array{T?: float, R?: float, B?: float, L?: float} $outset Outset of each side.
     */
    protected function renderHTMLTableCellBorders(
        float $cellx,
        float $rowtop,
        float $cellw,
        float $cellh,
        array $styles,
        array $radii = [],
        array $outset = [],
    ): string {
        // Zero-width borders (e.g. border="0" or border-width:0) are not painted.
        $styles = $this->filterHTMLRenderableBorderStyles($styles);

        if ($styles === []) {
            return '';
        }

        $paint = $this->getHTMLBorderBoxPaint(
            $cellx - ($outset['L'] ?? 0.0),
            $rowtop - ($outset['T'] ?? 0.0),
            $cellw + ($outset['L'] ?? 0.0) + ($outset['R'] ?? 0.0),
            $cellh + ($outset['T'] ?? 0.0) + ($outset['B'] ?? 0.0),
            $styles,
            $radii,
        );
        if ($paint === '') {
            return '';
        }

        $decor = $this->graph->getStartTransform() . $paint . $this->graph->getStopTransform();
        if ($this->isTaggedMode()) {
            return $this->tagPdfUaArtifactContent($decor);
        }

        return $decor;
    }

    /**
     * Appends the PDF code of the borders of a cell to a border list, with the widest
     * painted side of the cell.
     *
     * @param array<int, array{0: float, 1: string}> $list Border list.
     * @param string $code PDF code of the cell borders.
     * @param array<int|string, mixed> $styles Painted border styles by side.
     */
    protected function addHTMLBorderCode(array &$list, string $code, array $styles): void
    {
        if ($code === '') {
            return;
        }

        $width = 0.0;
        foreach ($this->getHTMLBorderSideStyles($styles) as $style) {
            $width = \max($width, $style['lineWidth'] ?? 0.0);
        }

        $list[] = [$width, $code];
    }

    /**
     * Returns the PDF code of a border list, the narrower borders first, so that the
     * wider borders cover the junctions.
     *
     * @param array<int, array{0: float, 1: string}> $list Border list.
     */
    protected function getHTMLSortedBorderCode(array $list): string
    {
        \usort($list, static fn(array $first, array $second): int => $first[0] <=> $second[0]);

        return \implode('', \array_column($list, 1));
    }

    /**
     * Returns the PDF code of a table frame followed by a cell border list. In the
     * collapse and legacy models the frame is sorted with the cell borders by its widest
     * painted side, before the cell borders of the same width.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param THTMLTableState $table Table state.
     * @param int $tablekey DOM index of the opening table tag.
     * @param string $frame PDF code of the table frame.
     * @param array<int, array{0: float, 1: string}> $list Cell border list.
     */
    protected function getHTMLTableFrameBorderCode(
        array &$hrc,
        array $table,
        int $tablekey,
        string $frame,
        array $list,
    ): string {
        if ($frame === '' || ($table['bordermodel'] ?? 'separate') === 'separate') {
            return $frame . $this->getHTMLSortedBorderCode($list);
        }

        $frameoff = $table['frameoff'] ?? [];
        $width = 0.0;
        foreach ($this->getHTMLBorderSideMap($this->getHTMLTableCellBorderStyles($hrc, $tablekey)) as $side => $style) {
            if (\in_array($side, $frameoff, true) || !$this->isHTMLRenderableBorderStyle($style)) {
                continue;
            }

            $width = \max($width, $style['lineWidth']);
        }

        \array_unshift($list, [$width, $frame]);

        return $this->getHTMLSortedBorderCode($list);
    }
}
