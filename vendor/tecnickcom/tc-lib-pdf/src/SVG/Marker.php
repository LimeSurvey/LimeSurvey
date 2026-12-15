<?php

declare(strict_types=1);

/**
 * Marker.php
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

namespace Com\Tecnick\Pdf\SVG;

use Com\Tecnick\Pdf\AsciiPattern;

/**
 * Com\Tecnick\Pdf\SVG\Marker
 *
 * SVG markers on path, line and polyline vertices.
 *
 * @category  Library
 * @package   Pdf
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2002-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf
 *
 * @phpstan-require-extends \Com\Tecnick\Pdf\SVG
 *
 * @phpstan-import-type TSVGStyle from \Com\Tecnick\Pdf\SVG
 * @phpstan-import-type TSVGAttributes from \Com\Tecnick\Pdf\SVG
 * @phpstan-import-type TSVGAttribChild from \Com\Tecnick\Pdf\SVG
 * @phpstan-import-type TSVGMarkerSegment from \Com\Tecnick\Pdf\SVG
 * @phpstan-import-type TSVGMarkerPathState from \Com\Tecnick\Pdf\SVG
 */
trait Marker
{
    /**
     * Parse marker URLs and render start/end markers for a straight line segment.
     *
     * @param \XMLParser $parser The XML parser.
     * @param int $soid ID of the current SVG object.
     * @param TSVGStyle $svgstyle Current SVG style.
     * @param float $startX Segment start X.
     * @param float $startY Segment start Y.
     * @param float $endX Segment end X.
     * @param float $endY Segment end Y.
     *
     * @return string
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Graph\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function parseSVGLineMarkers(
        \XMLParser $parser,
        int $soid,
        array $svgstyle,
        float $startX,
        float $startY,
        float $endX,
        float $endY,
    ): string {
        if ((int) ($this->svgobjs[$soid]['markermode'] ?? 0) > 0) {
            return '';
        }

        return $this->renderSVGMarkersForSegments($parser, $soid, $svgstyle, [[
            'x1' => $startX,
            'y1' => $startY,
            'x2' => $endX,
            'y2' => $endY,
            'angle' => \rad2deg(\atan2($endY - $startY, $endX - $startX)),
        ]]);
    }

    /**
     * Render marker-start/marker-mid/marker-end for an array of path segments.
     *
     * @param \XMLParser $parser The XML parser.
     * @param int $soid ID of the current SVG object.
     * @param TSVGStyle $svgstyle Current SVG style.
     * @param array<int, array{x1: float, y1: float, x2: float, y2: float, angle: float, startAngle?: float, endAngle?: float}> $segments
     *
     * @return string
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Graph\Exception
     * @throws \Com\Tecnick\Pdf\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function renderSVGMarkersForSegments(
        \XMLParser $parser,
        int $soid,
        array $svgstyle,
        array $segments,
    ): string {
        if (!isset($this->svgobjs[$soid])) {
            return '';
        }

        if ($segments === [] || (int) $this->svgobjs[$soid]['markermode'] > 0) {
            return '';
        }

        $strokeWidth = $this->svgStrokeUnitToUnit($svgstyle['stroke-width'], $soid);
        if ($strokeWidth <= 0.0) {
            $strokeWidth = 1.0;
        }

        $first = $segments[0] ?? null;
        $last = $segments[\count($segments) - 1] ?? null;
        if ($first === null || $last === null) {
            return '';
        }

        $markerAll = $svgstyle['marker'];
        $markerStartRaw = $svgstyle['marker-start'];
        $markerMidRaw = $svgstyle['marker-mid'];
        $markerEndRaw = $svgstyle['marker-end'];

        // If any specific marker anchor is explicitly set to a non-default
        // value, respect explicit 'none' on other anchors instead of falling
        // back from shorthand.
        $hasExplicitSpecific =
            $markerStartRaw !== '' && $markerStartRaw !== 'none'
            || $markerMidRaw !== '' && $markerMidRaw !== 'none'
            || $markerEndRaw !== '' && $markerEndRaw !== 'none';

        $markerStart = $this->getSVGResolvedMarker($markerStartRaw, $markerAll, !$hasExplicitSpecific);
        $markerMid = $this->getSVGResolvedMarker($markerMidRaw, $markerAll, !$hasExplicitSpecific);
        $markerEnd = $this->getSVGResolvedMarker($markerEndRaw, $markerAll, !$hasExplicitSpecific);

        $out = '';
        $out .= $this->renderSVGMarker(
            $parser,
            $soid,
            $markerStart,
            $first['x1'],
            $first['y1'],
            $first['angle'],
            $strokeWidth,
            true,
        );

        $midMarker = $markerMid;
        if ($midMarker !== '' && $midMarker !== 'none' && \count($segments) > 1) {
            for ($idx = 1, $max = \count($segments); $idx < $max; ++$idx) {
                $prev = $segments[$idx - 1] ?? [];
                $next = $segments[$idx] ?? [];
                $prevAngle = $prev['angle'] ?? 0.0;
                $nextAngle = $next['angle'] ?? 0.0;
                $prevAngleRad = \deg2rad($prevAngle);
                $nextAngleRad = \deg2rad($nextAngle);
                $vectorX = \cos($prevAngleRad) + \cos($nextAngleRad);
                $vectorY = \sin($prevAngleRad) + \sin($nextAngleRad);
                $midAngle =
                    \abs($vectorX) < self::SVGMINFLOATDIFF && \abs($vectorY) < self::SVGMINFLOATDIFF
                        ? $nextAngle
                        : \rad2deg(\atan2($vectorY, $vectorX));
                $nextX1 = $next['x1'] ?? 0.0;
                $nextY1 = $next['y1'] ?? 0.0;
                $out .= $this->renderSVGMarker(
                    $parser,
                    $soid,
                    $midMarker,
                    $nextX1,
                    $nextY1,
                    $midAngle,
                    $strokeWidth,
                    false,
                );
            }

            $closedPath =
                \abs($first['x1'] - $last['x2']) < self::SVGMINFLOATDIFF
                && \abs($first['y1'] - $last['y2']) < self::SVGMINFLOATDIFF;
            if ($closedPath) {
                $prevAngleRad = \deg2rad($last['angle']);
                $nextAngleRad = \deg2rad($first['angle']);
                $vectorX = \cos($prevAngleRad) + \cos($nextAngleRad);
                $vectorY = \sin($prevAngleRad) + \sin($nextAngleRad);
                $midAngle =
                    \abs($vectorX) < self::SVGMINFLOATDIFF && \abs($vectorY) < self::SVGMINFLOATDIFF
                        ? $first['angle']
                        : \rad2deg(\atan2($vectorY, $vectorX));
                $out .= $this->renderSVGMarker(
                    $parser,
                    $soid,
                    $midMarker,
                    $first['x1'],
                    $first['y1'],
                    $midAngle,
                    $strokeWidth,
                    false,
                );
            }
        }

        $out .= $this->renderSVGMarker(
            $parser,
            $soid,
            $markerEnd,
            $last['x2'],
            $last['y2'],
            $last['angle'],
            $strokeWidth,
            false,
        );

        return $out;
    }

    /**
     * Resolve marker shorthand fallback for marker-start/mid/end.
     *
     * @param string $specific Marker-specific value.
     * @param string $markerAll Shorthand marker value.
     * @param bool $fallbackFromNone If true, 'none' can fallback to shorthand.
     *
     * @return string
     */
    protected function getSVGResolvedMarker(string $specific, string $markerAll, bool $fallbackFromNone = true): string
    {
        if ($specific !== '') {
            if ($specific === 'none' && !$fallbackFromNone) {
                return 'none';
            }
            if ($specific !== 'none') {
                return $specific;
            }
        }

        if ($specific === 'none' && $fallbackFromNone && ($markerAll === '' || $markerAll === 'none')) {
            return $specific;
        }

        if ($markerAll !== '' && $markerAll !== 'none') {
            return $markerAll;
        }

        return $specific;
    }

    /**
     * Returns true when a marker property of the style is set to a value other than
     * none.
     *
     * @param TSVGStyle $svgstyle SVG style.
     */
    protected function hasSVGMarker(array $svgstyle): bool
    {
        foreach (['marker', 'marker-start', 'marker-mid', 'marker-end'] as $key) {
            $value = $svgstyle[$key];
            if ($value !== '' && $value !== 'none') {
                return true;
            }
        }

        return false;
    }

    /**
     * Build drawable segment anchors from an SVG path string for marker placement.
     *
     * @param int $soid SVG object ID.
     * @param string $attrd Path data.
     *
     * @return array<
     *   int,
     *   array{x1: float, y1: float, x2: float, y2: float, angle: float, startAngle: float, endAngle: float}
     * >
     *
     * @throws \Com\Tecnick\Pdf\Exception
     */
    protected function getSVGPathMarkerSegments(int $soid, string $attrd): array
    {
        if ($attrd === '') {
            return [];
        }

        $paths = [];
        \preg_match_all(
            '/([ACHLMQSTVZachlmqstvz])[\t\n\x0B\f\r ]*+([^ACHLMQSTVZachlmqstvz\"]*+)/s',
            $attrd,
            $paths,
            PREG_SET_ORDER,
        );
        if ($paths === []) {
            return [];
        }

        $segments = [];
        $st = [
            'x' => 0.0,
            'y' => 0.0,
            'sx' => 0.0,
            'sy' => 0.0,
            'prev' => '',
            'c2x' => 0.0,
            'c2y' => 0.0,
            'q1x' => 0.0,
            'q1y' => 0.0,
        ];

        foreach ($paths as $path) {
            $cmd = \trim($path[1] ?? '');
            if ($cmd === '') {
                continue;
            }

            $upper = \strtoupper($cmd);
            $rel = \strtolower($cmd) === $cmd;
            $rawparams = $this->getSVGPathParams($cmd, \trim($path[2] ?? ''));
            $params = [];
            foreach ($rawparams as $prv) {
                $val = $this->svgUnitToUnit($prv, $soid);
                $params[] = \abs($val) < $this->svgminunitlen ? 0.0 : $val;
            }

            switch ($upper) {
                case 'M':
                case 'L':
                case 'H':
                case 'V':
                    $this->addSVGMarkerLineSegments($segments, $st, $upper, $rel, $params);
                    break;
                case 'C':
                case 'S':
                    $this->addSVGMarkerCubicSegments($segments, $st, $upper, $rel, $params);
                    break;
                case 'Q':
                case 'T':
                    $this->addSVGMarkerQuadSegments($segments, $st, $upper, $rel, $params);
                    break;
                case 'A':
                    $this->addSVGMarkerArcSegments($segments, $st, $rel, $params, $rawparams);
                    break;
                case 'Z':
                    $this->addSVGMarkerSegment($segments, $st['x'], $st['y'], $st['sx'], $st['sy']);
                    $st['x'] = $st['sx'];
                    $st['y'] = $st['sy'];
                    $st['prev'] = 'Z';
                    break;
            }
        }

        return $segments;
    }

    /**
     * Add a marker segment between two points, unless they coincide.
     *
     * @param array<int, TSVGMarkerSegment> $segments Marker segments.
     */
    protected function addSVGMarkerSegment(
        array &$segments,
        float $startX,
        float $startY,
        float $endX,
        float $endY,
    ): void {
        if (\abs($endX - $startX) < self::SVGMINFLOATDIFF && \abs($endY - $startY) < self::SVGMINFLOATDIFF) {
            return;
        }
        $segments[] = [
            'x1' => $startX,
            'y1' => $startY,
            'x2' => $endX,
            'y2' => $endY,
            'angle' => \rad2deg(\atan2($endY - $startY, $endX - $startX)),
            'startAngle' => \rad2deg(\atan2($endY - $startY, $endX - $startX)),
            'endAngle' => \rad2deg(\atan2($endY - $startY, $endX - $startX)),
        ];
    }

    /**
     * Set the start and end tangent angles of the last marker segment.
     *
     * @param array<int, TSVGMarkerSegment> $segments Marker segments.
     */
    protected function setSVGMarkerSegmentAngles(array &$segments, float $startAngle, float $endAngle): void
    {
        $last = \array_key_last($segments);
        if (!\is_int($last)) {
            return;
        }

        $lastSegment = $segments[$last];
        $lastSegment['startAngle'] = $startAngle;
        $lastSegment['endAngle'] = $endAngle;
        $segments[$last] = $lastSegment;
    }

    /**
     * Add the marker segments of a moveto, lineto, horizontal or vertical lineto command.
     *
     * @param array<int, TSVGMarkerSegment> $segments Marker segments.
     * @param TSVGMarkerPathState $st Path cursor state.
     * @param string $upper Uppercase command: 'M', 'L', 'H' or 'V'.
     * @param bool $rel True for a relative command.
     * @param array<int, float> $params Command parameters.
     */
    protected function addSVGMarkerLineSegments(
        array &$segments,
        array &$st,
        string $upper,
        bool $rel,
        array $params,
    ): void {
        if ($upper === 'H' || $upper === 'V') {
            foreach ($params as $val) {
                if ($upper === 'H') {
                    $nextX = $val + ($rel ? $st['x'] : 0.0);
                    $this->addSVGMarkerSegment($segments, $st['x'], $st['y'], $nextX, $st['y']);
                    $st['x'] = $nextX;
                    continue;
                }

                $nextY = $val + ($rel ? $st['y'] : 0.0);
                $this->addSVGMarkerSegment($segments, $st['x'], $st['y'], $st['x'], $nextY);
                $st['y'] = $nextY;
            }

            $st['prev'] = $upper;
            return;
        }

        for ($i = 0; ($i + 1) < \count($params); $i += 2) {
            $nextX = ($params[$i] ?? 0.0) + ($rel ? $st['x'] : 0.0);
            $nextY = ($params[$i + 1] ?? 0.0) + ($rel ? $st['y'] : 0.0);
            if ($upper === 'M' && $i === 0) {
                $st['sx'] = $nextX;
                $st['sy'] = $nextY;
            } else {
                $this->addSVGMarkerSegment($segments, $st['x'], $st['y'], $nextX, $nextY);
            }

            $st['x'] = $nextX;
            $st['y'] = $nextY;
        }

        $st['prev'] = $upper;
    }

    /**
     * Add the marker segments of a cubic or smooth cubic Bezier command, with the
     * tangent angles at the curve ends.
     *
     * @param array<int, TSVGMarkerSegment> $segments Marker segments.
     * @param TSVGMarkerPathState $st Path cursor state.
     * @param string $upper Uppercase command: 'C' or 'S'.
     * @param bool $rel True for a relative command.
     * @param array<int, float> $params Command parameters.
     */
    protected function addSVGMarkerCubicSegments(
        array &$segments,
        array &$st,
        string $upper,
        bool $rel,
        array $params,
    ): void {
        $step = $upper === 'C' ? 6 : 4;
        for ($i = 0; ($i + $step - 1) < \count($params); $i += $step) {
            if ($upper === 'C') {
                $cp1x = ($params[$i] ?? 0.0) + ($rel ? $st['x'] : 0.0);
                $cp1y = ($params[$i + 1] ?? 0.0) + ($rel ? $st['y'] : 0.0);
                $k = $i + 2;
            } else {
                $cp1x = $st['x'];
                $cp1y = $st['y'];
                if ($st['prev'] === 'C' || $st['prev'] === 'S') {
                    $cp1x = (2 * $st['x']) - $st['c2x'];
                    $cp1y = (2 * $st['y']) - $st['c2y'];
                }
                $k = $i;
            }

            $st['c2x'] = ($params[$k] ?? 0.0) + ($rel ? $st['x'] : 0.0);
            $st['c2y'] = ($params[$k + 1] ?? 0.0) + ($rel ? $st['y'] : 0.0);
            $nextX = ($params[$k + 2] ?? 0.0) + ($rel ? $st['x'] : 0.0);
            $nextY = ($params[$k + 3] ?? 0.0) + ($rel ? $st['y'] : 0.0);
            $this->addSVGMarkerSegment($segments, $st['x'], $st['y'], $nextX, $nextY);
            $this->setSVGMarkerSegmentAngles(
                $segments,
                \rad2deg(\atan2($cp1y - $st['y'], $cp1x - $st['x'])),
                \rad2deg(\atan2($nextY - $st['c2y'], $nextX - $st['c2x'])),
            );
            $st['x'] = $nextX;
            $st['y'] = $nextY;
            if ($upper === 'S') {
                // Each further set of this command mirrors the previous one.
                $st['prev'] = 'S';
            }
        }

        $st['prev'] = $upper;
    }

    /**
     * Add the marker segments of a quadratic or smooth quadratic Bezier command, with
     * the tangent angles at the curve ends.
     *
     * @param array<int, TSVGMarkerSegment> $segments Marker segments.
     * @param TSVGMarkerPathState $st Path cursor state.
     * @param string $upper Uppercase command: 'Q' or 'T'.
     * @param bool $rel True for a relative command.
     * @param array<int, float> $params Command parameters.
     */
    protected function addSVGMarkerQuadSegments(
        array &$segments,
        array &$st,
        string $upper,
        bool $rel,
        array $params,
    ): void {
        $step = $upper === 'Q' ? 4 : 2;
        for ($i = 0; ($i + $step - 1) < \count($params); $i += $step) {
            if ($upper === 'Q') {
                $st['q1x'] = ($params[$i] ?? 0.0) + ($rel ? $st['x'] : 0.0);
                $st['q1y'] = ($params[$i + 1] ?? 0.0) + ($rel ? $st['y'] : 0.0);
                $k = $i + 2;
            } else {
                if ($st['prev'] === 'Q' || $st['prev'] === 'T') {
                    $st['q1x'] = (2 * $st['x']) - $st['q1x'];
                    $st['q1y'] = (2 * $st['y']) - $st['q1y'];
                } else {
                    $st['q1x'] = $st['x'];
                    $st['q1y'] = $st['y'];
                }
                $k = $i;
            }

            $nextX = ($params[$k] ?? 0.0) + ($rel ? $st['x'] : 0.0);
            $nextY = ($params[$k + 1] ?? 0.0) + ($rel ? $st['y'] : 0.0);
            $this->addSVGMarkerSegment($segments, $st['x'], $st['y'], $nextX, $nextY);
            $this->setSVGMarkerSegmentAngles(
                $segments,
                \rad2deg(\atan2($st['q1y'] - $st['y'], $st['q1x'] - $st['x'])),
                \rad2deg(\atan2($nextY - $st['q1y'], $nextX - $st['q1x'])),
            );
            $st['x'] = $nextX;
            $st['y'] = $nextY;
            if ($upper === 'T') {
                // Each further set of this command mirrors the previous one.
                $st['prev'] = 'T';
            }
        }

        $st['prev'] = $upper;
    }

    /**
     * Add the marker segments of an elliptical arc command, with the tangent angles
     * taken from the sampled arc ends.
     *
     * @param array<int, TSVGMarkerSegment> $segments Marker segments.
     * @param TSVGMarkerPathState $st Path cursor state.
     * @param bool $rel True for a relative command.
     * @param array<int, float> $params Command parameters.
     * @param array<int, string> $rawparams Command parameters as written.
     */
    protected function addSVGMarkerArcSegments(
        array &$segments,
        array &$st,
        bool $rel,
        array $params,
        array $rawparams,
    ): void {
        for ($i = 0; ($i + 6) < \count($params); $i += 7) {
            $startX0 = $st['x'];
            $startY0 = $st['y'];
            $radiusXValue = $params[$i] ?? 0.0;
            $radiusYValue = $params[$i + 1] ?? 0.0;
            $radiusX = \max(\abs($radiusXValue), .000_000_001);
            $radiusY = \max(\abs($radiusYValue), .000_000_001);
            $rawXAxisRot = $rawparams[$i + 2] ?? null;
            $xAxisRot = \is_numeric($rawXAxisRot) ? (float) $rawXAxisRot : 0.0;
            $rawLargeArc = $rawparams[$i + 3] ?? null;
            $largeArcFlag = \is_numeric($rawLargeArc) && (float) $rawLargeArc >= 0.5;
            $rawSweep = $rawparams[$i + 4] ?? null;
            $sweepFlag = \is_numeric($rawSweep) && (float) $rawSweep >= 0.5;
            $nextX = ($params[$i + 5] ?? 0.0) + ($rel ? $st['x'] : 0.0);
            $nextY = ($params[$i + 6] ?? 0.0) + ($rel ? $st['y'] : 0.0);
            $this->addSVGMarkerSegment($segments, $st['x'], $st['y'], $nextX, $nextY);
            $samples = $this->sampleTextPathArc(
                $startX0,
                $startY0,
                $radiusX,
                $radiusY,
                $xAxisRot,
                $largeArcFlag,
                $sweepFlag,
                $nextX,
                $nextY,
            );

            $startPx = $nextX;
            $startPy = $nextY;
            if ($samples !== []) {
                $firstSample = $samples[0] ?? null;
                if (\is_array($firstSample)) {
                    $startPx = $firstSample[0];
                    $startPy = $firstSample[1];
                }
            }
            $startDx = $startPx - $startX0;
            $startDy = $startPy - $startY0;
            if (\abs($startDx) < self::SVGMINFLOATDIFF && \abs($startDy) < self::SVGMINFLOATDIFF) {
                $startDx = $nextX - $startX0;
                $startDy = $nextY - $startY0;
            }

            $endAx = $startX0;
            $endAy = $startY0;
            if ($samples !== []) {
                $sampleCount = \count($samples);
                if ($sampleCount >= 2) {
                    $endSample = $samples[$sampleCount - 2] ?? null;
                    if (\is_array($endSample)) {
                        $endAx = $endSample[0];
                        $endAy = $endSample[1];
                    }
                }
            }

            $this->setSVGMarkerSegmentAngles(
                $segments,
                \rad2deg(\atan2($startDy, $startDx)),
                \rad2deg(\atan2($nextY - $endAy, $nextX - $endAx)),
            );
            $st['x'] = $nextX;
            $st['y'] = $nextY;
        }

        $st['prev'] = 'A';
    }

    /**
     * Build line segments from a polygon/polyline numeric point list.
     *
     * @param array<int, float> $pset Point list (x1,y1,x2,y2,...).
     * @param bool $closed Whether to close back to the first point.
     *
     * @return array<int, array{x1: float, y1: float, x2: float, y2: float, angle: float, startAngle: float, endAngle: float}>
     */
    protected function getSVGPolylineSegments(array $pset, bool $closed = false): array
    {
        $segments = [];
        $pointCount = (int) \floor(\count($pset) / 2);
        if ($pointCount < 2) {
            return $segments;
        }

        for ($i = 0; $i < ($pointCount - 1); ++$i) {
            $startX = $pset[2 * $i] ?? 0.0;
            $startY = $pset[(2 * $i) + 1] ?? 0.0;
            $endX = $pset[2 * ($i + 1)] ?? 0.0;
            $endY = $pset[(2 * ($i + 1)) + 1] ?? 0.0;
            if (\abs($endX - $startX) < self::SVGMINFLOATDIFF && \abs($endY - $startY) < self::SVGMINFLOATDIFF) {
                continue;
            }
            $segments[] = [
                'x1' => $startX,
                'y1' => $startY,
                'x2' => $endX,
                'y2' => $endY,
                'angle' => \rad2deg(\atan2($endY - $startY, $endX - $startX)),
                'startAngle' => \rad2deg(\atan2($endY - $startY, $endX - $startX)),
                'endAngle' => \rad2deg(\atan2($endY - $startY, $endX - $startX)),
            ];
        }

        if ($closed) {
            $startX = $pset[2 * ($pointCount - 1)] ?? 0.0;
            $startY = $pset[(2 * ($pointCount - 1)) + 1] ?? 0.0;
            $endX = $pset[0] ?? 0.0;
            $endY = $pset[1] ?? 0.0;
            if (\abs($endX - $startX) >= self::SVGMINFLOATDIFF || \abs($endY - $startY) >= self::SVGMINFLOATDIFF) {
                $segments[] = [
                    'x1' => $startX,
                    'y1' => $startY,
                    'x2' => $endX,
                    'y2' => $endY,
                    'angle' => \rad2deg(\atan2($endY - $startY, $endX - $startX)),
                    'startAngle' => \rad2deg(\atan2($endY - $startY, $endX - $startX)),
                    'endAngle' => \rad2deg(\atan2($endY - $startY, $endX - $startX)),
                ];
            }
        }

        return $segments;
    }

    /**
     * Extract marker definition ID from a marker style value.
     *
     * @param string $marker Marker style value.
     *
     * @return string
     */
    protected function getSVGMarkerId(string $marker): string
    {
        if ($marker === '' || $marker === 'none') {
            return '';
        }

        $matches = [];
        if (!\preg_match(
            '/^url\([\t\n\x0B\f\r ]*#([^)\t\n\x0B\f\r ]+)[\t\n\x0B\f\r ]*\)$/',
            \trim($marker),
            $matches,
        )) {
            return '';
        }

        return $matches[1] ?? '';
    }

    /**
     * Render a marker definition at a given anchor point.
     *
     * @param \XMLParser $parser The XML parser.
     * @param int $soid ID of the current SVG object.
     * @param string $marker Marker style value.
     * @param float $anchorX Anchor X.
     * @param float $anchorY Anchor Y.
     * @param float $segmentAngle Segment angle in degrees.
     * @param float $strokeWidth Segment stroke width.
     * @param bool $isStart Whether this is a start marker.
     *
     * @return string
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Graph\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function renderSVGMarker(
        \XMLParser $parser,
        int $soid,
        string $marker,
        float $anchorX,
        float $anchorY,
        float $segmentAngle,
        float $strokeWidth,
        bool $isStart,
    ): string {
        $markerId = $this->getSVGMarkerId($marker);
        if ($markerId === '') {
            return '';
        }

        $svgObj = $this->svgobjs[$soid] ?? [];
        $defs = $svgObj['defs'] ?? [];
        $markerdef = $defs[$markerId] ?? null;
        if (!\is_array($markerdef)) {
            return '';
        }
        if ($markerdef['name'] !== 'marker') {
            return '';
        }

        $markerAttr = $markerdef['attr'];

        $mkw = isset($markerAttr['markerWidth']) ? $this->svgUnitToUnit($markerAttr['markerWidth'], $soid) : 3.0;
        $mkh = isset($markerAttr['markerHeight']) ? $this->svgUnitToUnit($markerAttr['markerHeight'], $soid) : 3.0;

        [$vbx, $vby, $vbw, $vbh] = $this->getSVGMarkerViewBox($markerAttr, $mkw, $mkh, $soid);

        $refX = $this->resolveSVGMarkerRefCoordinate($markerAttr['refX'] ?? '', $vbx, $vbw, $soid);
        $refY = $this->resolveSVGMarkerRefCoordinate($markerAttr['refY'] ?? '', $vby, $vbh, $soid);
        $markerUnits = $markerAttr['markerUnits'] ?? 'strokeWidth';
        // The stroke width is a scale factor here, so it is taken in the SVG
        // user space the marker viewport lives in.
        $markerScale = $markerUnits === 'userSpaceOnUse' ? 1.0 : $this->unitToSVGUnit($strokeWidth, $soid);

        $viewScaleX = 1.0;
        $viewScaleY = 1.0;
        $viewOffsetX = 0.0;
        $viewOffsetY = 0.0;
        [$aspectFit, $aspectX, $aspectY] = $this->parseSVGAspectRatio(
            $markerAttr['preserveAspectRatio'] ?? 'xMidYMid meet',
        );
        if ($vbw > 0.0 && $vbh > 0.0 && $mkw > 0.0 && $mkh > 0.0) {
            [$viewScaleX, $viewScaleY, $viewOffsetX, $viewOffsetY] = $this->getSVGViewBoxFit(
                $vbw,
                $vbh,
                $mkw,
                $mkh,
                $aspectFit,
                $aspectX,
                $aspectY,
            );
        }

        $angle = $this->getSVGMarkerAngle(\trim($markerAttr['orient'] ?? '0'), $segmentAngle, $isStart);
        $rad = \deg2rad($angle);
        $cos = \cos($rad);
        $sin = \sin($rad);

        $transformMatrix = $this->graph->getCtmProduct([1.0, 0.0, 0.0, 1.0, $anchorX, $anchorY], [
            $cos,
            $sin,
            -$sin,
            $cos,
            0.0,
            0.0,
        ]);
        $transformMatrix = $this->graph->getCtmProduct($transformMatrix, [
            1.0,
            0.0,
            0.0,
            1.0,
            $viewOffsetX,
            $viewOffsetY,
        ]);
        $transformMatrix = $this->graph->getCtmProduct($transformMatrix, [
            $markerScale * $viewScaleX,
            0.0,
            0.0,
            $markerScale * $viewScaleY,
            0.0,
            0.0,
        ]);
        $transformMatrix = $this->graph->getCtmProduct($transformMatrix, [1.0, 0.0, 0.0, 1.0, -$vbx, -$vby]);
        $transformMatrix = $this->graph->getCtmProduct($transformMatrix, [1.0, 0.0, 0.0, 1.0, -$refX, -$refY]);

        // The offsets above are lengths in user units while the emitted matrix
        // is read as SVG user units, so the translation is converted back.
        $transformMatrix[4] = $this->unitToSVGUnit($transformMatrix[4], $soid);
        $transformMatrix[5] = $this->unitToSVGUnit($transformMatrix[5], $soid);

        $out = $this->graph->getStartTransform();
        $out .= $this->getOutSVGTransformation($transformMatrix, $soid);

        $out .= $this->replaySVGMarkerChildren($parser, $soid, $markerdef['child'] ?? []);
        $out .= $this->graph->getStopTransform();
        return $out;
    }

    /**
     * Returns the viewBox of a marker, or the marker size at the origin when it has none.
     *
     * @param TSVGAttributes $markerAttr Marker attributes.
     * @param float $mkw Marker width.
     * @param float $mkh Marker height.
     * @param int $soid ID of the current SVG object.
     *
     * @return array{0: float, 1: float, 2: float, 3: float}
     *
     * @throws \Com\Tecnick\Pdf\Exception
     */
    protected function getSVGMarkerViewBox(array $markerAttr, float $mkw, float $mkh, int $soid): array
    {
        $vbx = 0.0;
        $vby = 0.0;
        $vbw = $mkw;
        $vbh = $mkh;
        if (isset($markerAttr['viewBox']) && $markerAttr['viewBox'] !== '') {
            $vals = \preg_split('/[\t\n\x0B\f\r ,]+/', \trim($markerAttr['viewBox']), -1, \PREG_SPLIT_NO_EMPTY);
            if (\is_array($vals) && \count($vals) >= 4) {
                $vbx = $this->svgUnitToUnit($vals[0], $soid);
                $vby = $this->svgUnitToUnit($vals[1] ?? '0', $soid);
                $vbw = \abs($this->svgUnitToUnit($vals[2] ?? '0', $soid));
                $vbh = \abs($this->svgUnitToUnit($vals[3] ?? '0', $soid));
            }
        }

        return [$vbx, $vby, $vbw, $vbh];
    }

    /**
     * Returns the rotation of a marker in degrees: the segment angle for an automatic
     * orientation (reversed at the start for 'auto-start-reverse'), or the given angle.
     *
     * @param string $orient Marker orient attribute.
     * @param float $segmentAngle Segment angle in degrees.
     * @param bool $isStart True for a start marker.
     */
    protected function getSVGMarkerAngle(string $orient, float $segmentAngle, bool $isStart): float
    {
        $angle = 0.0;
        if ($orient === 'auto' || $orient === 'auto-start-reverse') {
            $angle = $segmentAngle;
            if ($isStart && $orient === 'auto-start-reverse') {
                $angle += 180.0;
            }
        } else {
            $omatch = [];
            if (AsciiPattern::matchFolded('/^([+-]?\d+(?:\.\d+)?)(deg)?$/', $orient, $omatch) === 1) {
                if (isset($omatch[1]) && \is_numeric($omatch[1])) {
                    $angle = (float) $omatch[1];
                }
            }
        }

        return $angle;
    }

    /**
     * Replay the children of a marker and return their output. Markers inside the
     * marker content are not drawn.
     *
     * @param \XMLParser $parser The XML parser.
     * @param int $soid ID of the current SVG object.
     * @param array<array-key, TSVGAttribChild> $children Marker children.
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Graph\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function replaySVGMarkerChildren(\XMLParser $parser, int $soid, array $children): string
    {
        $out = '';
        // Prevent marker content from recursively emitting nested markers.

        $svgobj = &$this->getSVGObjRef($soid);
        $svgobj['markermode'] = (int) $svgobj['markermode'] + 1;
        $xmldepth = $svgobj['xmldepth'];
        $selchain = $svgobj['selchain'];

        // The replayed children append to the object output buffer, so their
        // stream is moved here to keep it inside the marker transform.
        $prevOut = $svgobj['out'];
        $prevLen = \strlen($prevOut);

        try {
            foreach ($children as $child) {
                $this->replaySVGDefsChild($parser, $soid, $child);
            }
        } finally {
            $svgobj['markermode'] = \max(0, (int) $svgobj['markermode'] - 1);
            $svgobj['xmldepth'] = $xmldepth;
            $svgobj['selchain'] = $selchain;
        }

        $currOut = $svgobj['out'];
        if (\strlen($currOut) > $prevLen) {
            $out .= \substr($currOut, $prevLen);
            $svgobj['out'] = $prevOut;
        }

        return $out;
    }

    /**
     * Resolve marker refX/refY values, including percentage coordinates.
     *
     * @param string $raw Ref attribute value.
     * @param float $viewBoxMin ViewBox minimum coordinate (x or y).
     * @param float $viewBoxSize ViewBox size (width or height).
     * @param int $soid SVG object ID.
     *
     * @return float
     *
     * @throws \Com\Tecnick\Pdf\Exception
     */
    protected function resolveSVGMarkerRefCoordinate(
        string $raw,
        float $viewBoxMin,
        float $viewBoxSize,
        int $soid,
    ): float {
        $raw = \trim($raw);
        if ($raw === '') {
            return 0.0;
        }

        if (\str_ends_with($raw, '%')) {
            $pct = \substr($raw, 0, -1);
            if (!\is_numeric($pct)) {
                return 0.0;
            }
            $pct = (float) $pct;
            return $viewBoxMin + (($pct / 100.0) * $viewBoxSize);
        }

        return $this->svgUnitToUnit($raw, $soid);
    }
}
