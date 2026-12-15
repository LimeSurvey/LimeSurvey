<?php

declare(strict_types=1);

/**
 * BorderPaint.php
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
 * Com\Tecnick\Pdf\HTML\BorderPaint
 *
 * CSS borders of HTML boxes painted inside the border box: each side fills the band
 * between the outer edge and the edge inset by the side width, and adjacent sides
 * meet along the line from the outer corner to the inner corner.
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
 * @phpstan-import-type BorderStyleOpt from \Com\Tecnick\Pdf\CSS
 * @phpstan-import-type THTMLRadii from \Com\Tecnick\Pdf\HTML
 *
 * @phpstan-type THTMLBorderWidths array{0: float, 1: float, 2: float, 3: float}
 * @phpstan-type THTMLFullRadii array{
 *     TL: array{0: float, 1: float},
 *     TR: array{0: float, 1: float},
 *     BR: array{0: float, 1: float},
 *     BL: array{0: float, 1: float}
 * }
 */
trait BorderPaint
{
    /**
     * Return the renderable border styles by side (0 top, 1 right, 2 bottom, 3 left),
     * with an 'all' entry applied to the sides without their own style.
     *
     * @param array<int|string, mixed> $styles Border styles by side.
     *
     * @return array<int, BorderStyleOpt>
     */
    protected function getHTMLBorderSideStyles(array $styles): array
    {
        $all = isset($styles['all']) && \is_array($styles['all']) ? $styles['all'] : null;
        $sides = [];
        foreach ([0, 1, 2, 3] as $side) {
            $style = isset($styles[$side]) && \is_array($styles[$side]) ? $styles[$side] : $all;
            if ($style === null) {
                continue;
            }

            /** @var BorderStyleOpt $style */
            if ($this->isHTMLRenderableBorderStyle($style)) {
                $sides[$side] = $style;
            }
        }

        return $sides;
    }

    /**
     * Return the PDF code of the borders of a box, painted inside the box.
     *
     * @param array<int|string, mixed> $styles Border styles by side.
     * @param THTMLRadii $radii Outer corner radii.
     */
    protected function getHTMLBorderBoxPaint(
        float $posx,
        float $posy,
        float $width,
        float $height,
        array $styles,
        array $radii = [],
    ): string {
        $sides = $this->getHTMLBorderSideStyles($styles);
        if ($sides === [] || $width <= 0.0 || $height <= 0.0) {
            return '';
        }

        $wid = $this->fitHTMLBorderWidths(
            [
                $sides[0]['lineWidth'] ?? 0.0,
                $sides[1]['lineWidth'] ?? 0.0,
                $sides[2]['lineWidth'] ?? 0.0,
                $sides[3]['lineWidth'] ?? 0.0,
            ],
            $width,
            $height,
        );
        $full = $this->getHTMLBorderOuterRadii($radii, $width, $height);
        $box = [$posx, $posy, $width, $height];
        if (\count($sides) === 4 && $this->isHTMLUniformBorder($sides)) {
            return $this->getHTMLBorderSideFill($box, $wid, $full, $sides[0] ?? [], 0);
        }

        $square = $full['TL'][0] <= 0.0 && $full['TR'][0] <= 0.0 && $full['BR'][0] <= 0.0 && $full['BL'][0] <= 0.0;
        $solid = $square ? $this->getHTMLSolidBorderColors($sides) : [];
        $out = '';
        $paths = [];
        foreach ($sides as $side => $style) {
            $color = $solid[$side] ?? null;
            if ($color !== null) {
                $squarea = ($solid[($side + 3) % 4] ?? null) === $color;
                $squareb = ($solid[($side + 1) % 4] ?? null) === $color;
                $paths[$color] ??= ['style' => $style, 'path' => ''];
                $paths[$color]['path'] .= $this->getHTMLBorderSidePath($this->getHTMLBorderSideQuad(
                    $box,
                    $wid,
                    $side,
                    $squarea,
                    $squareb,
                ));
                continue;
            }

            if ($square && ($style['dashArray'] ?? []) === []) {
                $out .= $this->getHTMLBorderSideBands($box, $wid, $style, $side);
                continue;
            }

            $out .=
                $this->graph->getStartTransform()
                . $this->graph->getBasicPolygon($this->getHTMLBorderSideWedge($box, $wid, $side), 'CNZ', [])
                . $this->getHTMLBorderSideFill($box, $wid, $full, $style, $side)
                . $this->graph->getStopTransform();
        }

        foreach ($paths as $color => $group) {
            $out .=
                $this->getHTMLStrokeAlphaCmd($group['style'])
                . $this->graph->getStyleCmd(['fillColor' => $color])
                . $group['path']
                . $this->graph->getPathPaintOp('f');
        }

        return $out;
    }

    /**
     * Return the fill colour of each side painted as one solid band without dashes.
     * Adjacent sides with the same colour are painted in one path with square joins.
     *
     * @param array<int, BorderStyleOpt> $sides Border styles by side.
     *
     * @return array<int, string>
     */
    protected function getHTMLSolidBorderColors(array $sides): array
    {
        $colors = [];
        foreach ($sides as $side => $style) {
            if (($style['dashArray'] ?? []) !== [] || \count($this->getHTMLBorderBands($style)) !== 1) {
                continue;
            }

            $color = $style['lineColor'] ?? '';
            $colors[$side] = $color === '' ? 'black' : $color;
        }

        return $colors;
    }

    /**
     * Return the corners of one side of a box with square corners: the outer and inner
     * points at the start corner and at the end corner. At a square join the top and
     * bottom sides cover the corner and the left and right sides stop at them; otherwise
     * the sides meet on the corner diagonal.
     *
     * @param array{0: float, 1: float, 2: float, 3: float} $box Box abscissa, ordinate, width and height.
     * @param THTMLBorderWidths $wid Border widths by side.
     * @param int $side Side: 0 top, 1 right, 2 bottom, 3 left.
     * @param bool $squarea Square join at the start corner.
     * @param bool $squareb Square join at the end corner.
     *
     * @return array{0: array{0: float, 1: float}, 1: array{0: float, 1: float}, 2: array{0: float, 1: float}, 3: array{0: float, 1: float}}
     */
    protected function getHTMLBorderSideQuad(array $box, array $wid, int $side, bool $squarea, bool $squareb): array
    {
        $outer = $this->getHTMLBorderInsetCorners($box, $wid, 0.0);
        $inner = $this->getHTMLBorderInsetCorners($box, $wid, 1.0);
        $next = ($side + 1) % 4;
        $outa = $outer[$side] ?? [0.0, 0.0];
        $outb = $outer[$next] ?? [0.0, 0.0];
        $inb = $inner[$next] ?? [0.0, 0.0];
        $ina = $inner[$side] ?? [0.0, 0.0];
        if (($side % 2) === 0) {
            $ina[0] = $squarea ? $outa[0] : $ina[0];
            $inb[0] = $squareb ? $outb[0] : $inb[0];
        } else {
            $outa[1] = $squarea ? $ina[1] : $outa[1];
            $outb[1] = $squareb ? $inb[1] : $outb[1];
        }

        return [$outa, $outb, $inb, $ina];
    }

    /**
     * Return the PDF path of one side: a rectangle when the side has square ends, a
     * closed polygon otherwise.
     *
     * @param array{0: array{0: float, 1: float}, 1: array{0: float, 1: float}, 2: array{0: float, 1: float}, 3: array{0: float, 1: float}} $quad
     *        Outer and inner points of the side.
     */
    protected function getHTMLBorderSidePath(array $quad): string
    {
        [$outa, $outb, $inb, $ina] = $quad;
        $rect =
            $outa[0] === $ina[0] && $outb[0] === $inb[0] && $outa[1] === $outb[1] && $ina[1] === $inb[1]
            || $outa[1] === $ina[1] && $outb[1] === $inb[1] && $outa[0] === $outb[0] && $ina[0] === $inb[0];
        if ($rect) {
            $left = \min($outa[0], $outb[0], $inb[0], $ina[0]);
            $top = \min($outa[1], $outb[1], $inb[1], $ina[1]);
            $width = \max($outa[0], $outb[0], $inb[0], $ina[0]) - $left;
            $height = \max($outa[1], $outb[1], $inb[1], $ina[1]) - $top;

            return $width > 0.0 && $height > 0.0 ? $this->graph->getRawRect($left, $top, $width, $height) : '';
        }

        return (
            $this->graph->getRawPoint($outa[0], $outa[1])
            . $this->graph->getRawLine($outb[0], $outb[1])
            . $this->graph->getRawLine($inb[0], $inb[1])
            . $this->graph->getRawLine($ina[0], $ina[1])
            . 'h'
            . "\n"
        );
    }

    /**
     * Return the PDF code that fills one side of a box with square corners: one
     * trapezoid per band, between the box outlines inset by two fractions of the
     * border widths.
     *
     * @param array{0: float, 1: float, 2: float, 3: float} $box Box abscissa, ordinate, width and height.
     * @param THTMLBorderWidths $wid Border widths by side.
     * @param BorderStyleOpt $style Border style.
     * @param int $side Side: 0 top, 1 right, 2 bottom, 3 left.
     */
    protected function getHTMLBorderSideBands(array $box, array $wid, array $style, int $side): string
    {
        $color = $style['lineColor'] ?? '';
        $out = $this->getHTMLStrokeAlphaCmd($style);
        foreach ($this->getHTMLBorderBands($style) as [$from, $to]) {
            $outer = $this->getHTMLBorderInsetCorners($box, $wid, $from);
            $inner = $this->getHTMLBorderInsetCorners($box, $wid, $to);
            $next = ($side + 1) % 4;
            $outa = $outer[$side] ?? [0.0, 0.0];
            $outb = $outer[$next] ?? [0.0, 0.0];
            $ina = $inner[$side] ?? [0.0, 0.0];
            $inb = $inner[$next] ?? [0.0, 0.0];
            $out .= $this->graph->getBasicPolygon(
                [$outa[0], $outa[1], $outb[0], $outb[1], $inb[0], $inb[1], $ina[0], $ina[1]],
                'f',
                ['fillColor' => $color === '' ? 'black' : $color],
            );
        }

        return $out;
    }

    /**
     * Return the inset fractions of the bands painted for a border style.
     *
     * @param BorderStyleOpt $style Border style.
     *
     * @return list<array{0: float, 1: float}>
     */
    protected function getHTMLBorderBands(array $style): array
    {
        if ($this->getHTMLCollapsedBorderStyleName($style) === 'double') {
            return [[0.0, 1.0 / 3.0], [2.0 / 3.0, 1.0]];
        }

        return [[0.0, 1.0]];
    }

    /**
     * Return the corners (top-left, top-right, bottom-right, bottom-left) of a box
     * inset by a fraction of each border width.
     *
     * @param array{0: float, 1: float, 2: float, 3: float} $box Box abscissa, ordinate, width and height.
     * @param THTMLBorderWidths $wid Border widths by side.
     *
     * @return array{0: array{0: float, 1: float}, 1: array{0: float, 1: float}, 2: array{0: float, 1: float}, 3: array{0: float, 1: float}}
     */
    protected function getHTMLBorderInsetCorners(array $box, array $wid, float $frac): array
    {
        [$posx, $posy, $width, $height] = $box;
        $left = $posx + ($frac * $wid[3]);
        $top = $posy + ($frac * $wid[0]);
        $right = $posx + $width - ($frac * $wid[1]);
        $bottom = $posy + $height - ($frac * $wid[2]);

        return [[$left, $top], [$right, $top], [$right, $bottom], [$left, $bottom]];
    }

    /**
     * Scale the border widths down so opposite sides fit in the box.
     *
     * @param THTMLBorderWidths $wid Border widths by side.
     *
     * @return THTMLBorderWidths
     */
    protected function fitHTMLBorderWidths(array $wid, float $width, float $height): array
    {
        $horiz = $wid[1] + $wid[3];
        if ($horiz > $width) {
            $scale = $width / $horiz;
            $wid[1] *= $scale;
            $wid[3] *= $scale;
        }

        $vert = $wid[0] + $wid[2];
        if ($vert > $height) {
            $scale = $height / $vert;
            $wid[0] *= $scale;
            $wid[2] *= $scale;
        }

        return $wid;
    }

    /**
     * Return true when all four sides have the same width, colour and style.
     *
     * @param array<int, BorderStyleOpt> $sides Border styles by side.
     */
    protected function isHTMLUniformBorder(array $sides): bool
    {
        $first = $this->getHTMLBorderPaintKey($sides[0] ?? []);
        foreach ($sides as $style) {
            if ($this->getHTMLBorderPaintKey($style) !== $first) {
                return false;
            }
        }

        return true;
    }

    /**
     * Return the properties of a border style that change how it is painted.
     *
     * @param BorderStyleOpt $style Border style.
     */
    protected function getHTMLBorderPaintKey(array $style): string
    {
        return \serialize([
            $style['lineWidth'] ?? 0.0,
            $style['lineColor'] ?? '',
            $this->getHTMLCollapsedBorderStyleName($style),
            $style['dashArray'] ?? [],
        ]);
    }

    /**
     * Return the outer corner radii of a box, scaled down so the curves of each side
     * fit its length.
     *
     * @param THTMLRadii $radii Corner radii.
     *
     * @return THTMLFullRadii
     */
    protected function getHTMLBorderOuterRadii(array $radii, float $width, float $height): array
    {
        $full = [
            'TL' => [0.0, 0.0],
            'TR' => [0.0, 0.0],
            'BR' => [0.0, 0.0],
            'BL' => [0.0, 0.0],
        ];
        foreach (\array_keys($full) as $corner) {
            $hrad = $radii[$corner][0] ?? 0.0;
            $vrad = $radii[$corner][1] ?? 0.0;
            if ($hrad > 0.0 && $vrad > 0.0) {
                $full[$corner] = [$hrad, $vrad];
            }
        }

        $scale = 1.0;
        foreach ([
            [$full['TL'][0] + $full['TR'][0], $width],
            [$full['BL'][0] + $full['BR'][0], $width],
            [$full['TL'][1] + $full['BL'][1], $height],
            [$full['TR'][1] + $full['BR'][1], $height],
        ] as [$sum, $length]) {
            if ($sum <= $length) {
                continue;
            }

            $scale = \min($scale, $length / $sum);
        }

        if ($scale < 1.0) {
            foreach ($full as $corner => $rad) {
                $full[$corner] = [$rad[0] * $scale, $rad[1] * $scale];
            }
        }

        return $full;
    }

    /**
     * Return the clip polygon of one border side: the part of the box between the
     * side, the two lines from its outer corners through the inner corners, and the
     * box centre.
     *
     * @param array{0: float, 1: float, 2: float, 3: float} $box Box abscissa, ordinate, width and height.
     * @param THTMLBorderWidths $wid Border widths by side.
     * @param int $side Side: 0 top, 1 right, 2 bottom, 3 left.
     *
     * @return list<float> Polygon points as a flat list of coordinates.
     */
    protected function getHTMLBorderSideWedge(array $box, array $wid, int $side): array
    {
        [$posx, $posy, $width, $height] = $box;
        $right = $posx + $width;
        $bottom = $posy + $height;
        $cpx = $posx + ($width / 2.0);
        $cpy = $posy + ($height / 2.0);
        $corners = [
            'TL' => [$posx, $posy, $wid[3], $wid[0]],
            'TR' => [$right, $posy, -$wid[1], $wid[0]],
            'BR' => [$right, $bottom, -$wid[1], -$wid[2]],
            'BL' => [$posx, $bottom, $wid[3], -$wid[2]],
        ];
        $ends = [];
        foreach ($corners as $corner => [$cx, $cy, $dirx, $diry]) {
            if ($dirx === 0.0 && $diry === 0.0) {
                $dirx = $cx < $cpx ? 1.0 : -1.0;
                $diry = $cy < $cpy ? 1.0 : -1.0;
            }

            $tmax = \PHP_FLOAT_MAX;
            if ($dirx !== 0.0) {
                $tmax = \min($tmax, \abs(($cpx - $cx) / $dirx));
            }

            if ($diry !== 0.0) {
                $tmax = \min($tmax, \abs(($cpy - $cy) / $diry));
            }

            $ends[$corner] = [$cx, $cy, $cx + ($dirx * $tmax), $cy + ($diry * $tmax)];
        }

        [$first, $second] = match ($side) {
            0 => ['TL', 'TR'],
            1 => ['TR', 'BR'],
            2 => ['BR', 'BL'],
            default => ['BL', 'TL'],
        };

        return [
            $ends[$first][0],
            $ends[$first][1],
            $ends[$second][0],
            $ends[$second][1],
            $ends[$second][2],
            $ends[$second][3],
            $cpx,
            $cpy,
            $ends[$first][2],
            $ends[$first][3],
        ];
    }

    /**
     * Return the PDF code that paints one border style over the band of the box:
     * filled bands for solid and double borders, a clipped dash stroke along the
     * band centre for dashed and dotted borders.
     *
     * @param array{0: float, 1: float, 2: float, 3: float} $box Box abscissa, ordinate, width and height.
     * @param THTMLBorderWidths $wid Border widths by side.
     * @param THTMLFullRadii $radii Outer corner radii.
     * @param BorderStyleOpt $style Border style.
     * @param int $side Side whose width is used for the dash stroke.
     */
    protected function getHTMLBorderSideFill(array $box, array $wid, array $radii, array $style, int $side): string
    {
        $color = $style['lineColor'] ?? '';
        if ($color === '') {
            $color = 'black';
        }

        $out = $this->getHTMLStrokeAlphaCmd($style);
        if (($style['dashArray'] ?? []) !== []) {
            $stroke = $this->normalizeHTMLGraphStyleArray($style);
            $stroke['lineWidth'] = $wid[$side] ?? 0.0;
            $stroke['lineColor'] = $color;
            unset($stroke['fillColor']);

            return (
                $out
                . $this->getHTMLBorderBandPath($box, $wid, $radii, 0.0, 1.0)
                . $this->graph->getPathPaintOp('CEO')
                . $this->graph->getStyleCmd($stroke)
                . $this->getHTMLBorderInsetPath($box, $wid, $radii, 0.5)
                . $this->graph->getPathPaintOp('S')
            );
        }

        $out .= $this->graph->getStyleCmd(['fillColor' => $color]);
        foreach ($this->getHTMLBorderBands($style) as [$from, $to]) {
            $path = $this->getHTMLBorderBandPath($box, $wid, $radii, $from, $to);
            if ($path !== '') {
                $out .= $path . $this->graph->getPathPaintOp('f*');
            }
        }

        return $out;
    }

    /**
     * Return the path operators of the band between two inset fractions of the
     * border widths: the outer outline followed by the inner outline.
     *
     * @param array{0: float, 1: float, 2: float, 3: float} $box Box abscissa, ordinate, width and height.
     * @param THTMLBorderWidths $wid Border widths by side.
     * @param THTMLFullRadii $radii Outer corner radii.
     */
    protected function getHTMLBorderBandPath(array $box, array $wid, array $radii, float $from, float $to): string
    {
        $outer = $this->getHTMLBorderInsetPath($box, $wid, $radii, $from);
        if ($outer === '') {
            return '';
        }

        return $outer . $this->getHTMLBorderInsetPath($box, $wid, $radii, $to);
    }

    /**
     * Return the path operators (without paint operator) of the box outline inset by
     * a fraction of each border width, with the corner radii reduced by the same
     * amounts. Returns an empty string when nothing is left of the box.
     *
     * @param array{0: float, 1: float, 2: float, 3: float} $box Box abscissa, ordinate, width and height.
     * @param THTMLBorderWidths $wid Border widths by side.
     * @param THTMLFullRadii $radii Outer corner radii.
     */
    protected function getHTMLBorderInsetPath(array $box, array $wid, array $radii, float $frac): string
    {
        [$posx, $posy, $width, $height] = $box;
        $top = $frac * $wid[0];
        $right = $frac * $wid[1];
        $bottom = $frac * $wid[2];
        $left = $frac * $wid[3];
        $insw = $width - $left - $right;
        $insh = $height - $top - $bottom;
        if ($insw <= 0.0 || $insh <= 0.0) {
            return '';
        }

        $inset = [
            'TL' => [\max(0.0, $radii['TL'][0] - $left), \max(0.0, $radii['TL'][1] - $top)],
            'TR' => [\max(0.0, $radii['TR'][0] - $right), \max(0.0, $radii['TR'][1] - $top)],
            'BR' => [\max(0.0, $radii['BR'][0] - $right), \max(0.0, $radii['BR'][1] - $bottom)],
            'BL' => [\max(0.0, $radii['BL'][0] - $left), \max(0.0, $radii['BL'][1] - $bottom)],
        ];
        $rounded = [];
        foreach ($inset as $corner => $rad) {
            if ($rad[0] <= 0.0 || $rad[1] <= 0.0) {
                continue;
            }

            $rounded[$corner] = $rad;
        }

        if ($rounded === []) {
            return $this->graph->getBasicRect($posx + $left, $posy + $top, $insw, $insh, 'h', []);
        }

        return $this->graph->getRoundedRectCorners($posx + $left, $posy + $top, $insw, $insh, $rounded, 'h', []);
    }
}
