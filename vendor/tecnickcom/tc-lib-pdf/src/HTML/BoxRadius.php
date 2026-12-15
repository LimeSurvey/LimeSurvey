<?php

declare(strict_types=1);

/**
 * BoxRadius.php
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
 * Com\Tecnick\Pdf\HTML\BoxRadius
 *
 * CSS border-radius rules for HTML boxes: corner radii resolution and box drawing
 * through the rounded rectangle methods of the graph library.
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
 * @phpstan-import-type THTMLBorderRadius from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLRadii from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLCornerMask from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type StyleDataOpt from \Com\Tecnick\Pdf\Cell
 */
trait BoxRadius
{
    /**
     * Return the corner radii of a box in user units, or an empty array when no corner is
     * rounded. Percentages refer to the box width (horizontal) and height (vertical).
     * Corners off in the mask, and corners with a zero radius on one axis, are square.
     * Overlapping radii are scaled down when the box is drawn.
     *
     * @param THTMLBorderRadius $spec   Border radius of the element.
     * @param float             $width  Box width.
     * @param float             $height Box height.
     * @param THTMLCornerMask   $mask   Corners that may be rounded.
     *
     * @return THTMLRadii
     */
    protected function resolveHTMLBorderRadii(array $spec, float $width, float $height, array $mask): array
    {
        if ($width <= 0.0 || $height <= 0.0) {
            return [];
        }

        $radii = [];
        foreach ($mask as $corner => $enabled) {
            if (!$enabled) {
                continue;
            }

            $hlen = $spec[$corner][0];
            $vlen = $spec[$corner][1];
            $hrad = $hlen['pct'] ? $hlen['v'] * $width : $hlen['v'];
            $vrad = $vlen['pct'] ? $vlen['v'] * $height : $vlen['v'];
            if ($hrad <= 0.0 || $vrad <= 0.0) {
                continue;
            }

            $radii[$corner] = [$hrad, $vrad];
        }

        return $radii;
    }

    /**
     * Return the corner radii of one part of a box split over pages: the top corners unless
     * the part continues the box from a previous page, the bottom corners unless the box
     * continues on the next page.
     *
     * @param ?THTMLBorderRadius $radius Border radius of the element.
     *
     * @return THTMLRadii
     */
    protected function getHTMLSlicedRadii(
        ?array $radius,
        float $width,
        float $height,
        bool $continued,
        bool $continues,
    ): array {
        if ($radius === null) {
            return [];
        }

        return $this->resolveHTMLBorderRadii(
            $radius,
            $width,
            $height,
            $this->getHTMLCornerMask(!$continued, !$continues),
        );
    }

    /**
     * Return a corner mask with the top corners and the bottom corners set as requested.
     *
     * @return THTMLCornerMask
     */
    protected function getHTMLCornerMask(bool $top, bool $bottom): array
    {
        return ['TL' => $top, 'TR' => $top, 'BR' => $bottom, 'BL' => $bottom];
    }

    /**
     * Return a corner mask with the corners of the start edge and of the end edge set as
     * requested. The start edge is the left edge, or the right edge for right-to-left text.
     *
     * @return THTMLCornerMask
     */
    protected function getHTMLEdgeCornerMask(bool $start, bool $end, bool $rtl): array
    {
        $left = $rtl ? $end : $start;
        $right = $rtl ? $start : $end;

        return ['TL' => $left, 'TR' => $right, 'BR' => $right, 'BL' => $left];
    }

    /**
     * Return the PDF code of a box painted with the given mode and style: a plain rectangle
     * when no corner is rounded, otherwise a closed outline with rounded corners.
     *
     * @param THTMLRadii   $radii Corner radii.
     * @param string       $mode  Path paint mode (see \Com\Tecnick\Pdf\Graph\Style::getPathPaintOp()).
     * @param StyleDataOpt $style Graphic style.
     */
    protected function getHTMLBoxRect(
        float $posx,
        float $posy,
        float $width,
        float $height,
        array $radii,
        string $mode,
        array $style,
    ): string {
        if ($radii === []) {
            return $this->graph->getBasicRect($posx, $posy, $width, $height, $mode, $style);
        }

        return $this->graph->getRoundedRectCorners($posx, $posy, $width, $height, $radii, $mode, $style);
    }
}
