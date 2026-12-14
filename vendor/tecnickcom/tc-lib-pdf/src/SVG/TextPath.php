<?php

declare(strict_types=1);

/**
 * TextPath.php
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
 * Com\Tecnick\Pdf\SVG\TextPath
 *
 * SVG textPath geometry and glyph layout along a path.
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
 * @phpstan-import-type TSVGTextPathState from \Com\Tecnick\Pdf\SVG
 */
trait TextPath
{
    /**
     * Resolve textPath reference to a sequence of points.
     *
     * @param int $soid ID of the current SVG object.
     * @param string $href Reference URI (typically '#id').
     *
     * @return array<int, array{0: float, 1: float}>|null
     *
     * @throws \Com\Tecnick\Pdf\Exception
     */
    protected function getTextPathPoints(int $soid, string $href): ?array
    {
        $pathDef = $this->resolveTextPathDef($soid, $href);
        if ($pathDef === null) {
            return null;
        }

        return $this->getTextPathPointsFromDef($soid, $pathDef['name'], $pathDef['attr']);
    }

    /**
     * Resolve textPath href to a defs entry.
     *
     * @param int $soid ID of the current SVG object.
     * @param string $href Reference URI (typically '#id').
     *
     * @return array{name: string, attr: TSVGAttributes}|null
     */
    protected function resolveTextPathDef(int $soid, string $href): ?array
    {
        if ($href === '' || $href[0] !== '#') {
            return null;
        }

        $pathId = \substr($href, 1);
        $defs = $this->svgobjs[$soid]['defs'] ?? [];
        if ($pathId === '' || !\array_key_exists($pathId, $defs)) {
            return null;
        }

        $def = null;
        foreach ($defs as $key => $value) {
            if ($key !== $pathId) {
                continue;
            }

            $def = $value;
            break;
        }

        if (!\is_array($def)) {
            return null;
        }

        if ($def['name'] === '' || $def['attr'] === []) {
            return null;
        }

        return [
            'name' => $def['name'],
            'attr' => $def['attr'],
        ];
    }

    /**
     * Resolve shape-specific points for textPath layout.
     *
     * @param int $soid ID of the current SVG object.
     * @param string $defName Defs element name.
     * @param TSVGAttributes $defAttr Defs element attributes.
     *
     * @return array<int, array{0: float, 1: float}>|null
     *
     * @throws \Com\Tecnick\Pdf\Exception
     */
    protected function getTextPathPointsFromDef(int $soid, string $defName, array $defAttr): ?array
    {
        if ($defName === 'line') {
            $startX = $this->svgUnitToUnit($defAttr['x1'] ?? '0', $soid);
            $startY = $this->svgUnitToUnit($defAttr['y1'] ?? '0', $soid);
            $endX = $this->svgUnitToUnit($defAttr['x2'] ?? '0', $soid);
            $endY = $this->svgUnitToUnit($defAttr['y2'] ?? '0', $soid);
            return [[$startX, $startY], [$endX, $endY]];
        }

        if ($defName === 'polyline' || $defName === 'polygon') {
            $attrPoints = $defAttr['points'] ?? '';
            $points = \preg_split('/[\,\t\n\x0B\f\r ]+/s', \trim($attrPoints), -1, \PREG_SPLIT_NO_EMPTY);
            if (!\is_array($points) || \count($points) < 4) {
                return null;
            }
            $ptlist = [];
            for ($idx = 0; ($idx + 1) < \count($points); $idx += 2) {
                $ptlist[] = [
                    $this->svgUnitToUnit($points[$idx] ?? '0', $soid),
                    $this->svgUnitToUnit($points[$idx + 1] ?? '0', $soid),
                ];
            }
            if ($defName === 'polygon') {
                $firstPoint = $ptlist[0] ?? [0.0, 0.0];
                $ptlist[] = [$firstPoint[0], $firstPoint[1]];
            }
            return \count($ptlist) >= 2 ? $ptlist : null;
        }

        if ($defName === 'path') {
            return $this->getTextPathPointsFromPathData($soid, $defAttr['d'] ?? '');
        }

        return null;
    }

    /**
     * Parse path data into sampled points for textPath layout.
     *
     * @param int $soid ID of the current SVG object.
     * @param string $pathData Path d attribute.
     *
     * @return array<int, array{0: float, 1: float}>|null
     *
     * @throws \Com\Tecnick\Pdf\Exception
     */
    protected function getTextPathPointsFromPathData(int $soid, string $pathData): ?array
    {
        $tokenMatch = [];
        \preg_match_all('/[MmLlHhVvCcSsQqTtAaZz]|-?(?:\d+\.?\d*|\.\d+)(?:[eE][-+]?\d+)?/', $pathData, $tokenMatch);
        $tokens = \array_values($tokenMatch[0] ?? []);
        if ($tokens === []) {
            return null;
        }

        $ptlist = [];
        $st = [
            'x' => 0.0,
            'y' => 0.0,
            'sx' => 0.0,
            'sy' => 0.0,
            'cx' => 0.0,
            'cy' => 0.0,
            'qx' => 0.0,
            'qy' => 0.0,
            'c' => false,
            'q' => false,
        ];
        $command = '';
        $tokCount = \count($tokens);
        $idx = 0;

        while ($idx < $tokCount) {
            $token = $tokens[$idx] ?? '';
            if (\preg_match('/^[A-Za-z]$/', $token) === 1) {
                $command = $token;
                ++$idx;
                if ($command === 'Z' || $command === 'z') {
                    if ($ptlist !== []) {
                        $ptlist[] = [$st['sx'], $st['sy']];
                        $st['x'] = $st['sx'];
                        $st['y'] = $st['sy'];
                        $st['c'] = false;
                        $st['q'] = false;
                    }
                }
                continue;
            }

            if ($command === '') {
                ++$idx;
                continue;
            }

            $isRel = AsciiPattern::isLower($command);
            $cmd = \strtolower($command);
            $used = match ($cmd) {
                'm', 'l', 't' => $this->addTextPathLine($soid, $cmd, $isRel, $tokens, $idx, $st, $ptlist),
                'h', 'v' => $this->addTextPathHV($soid, $cmd, $isRel, $tokens, $idx, $st, $ptlist),
                'c', 's' => $this->addTextPathCubic($soid, $cmd, $isRel, $tokens, $idx, $st, $ptlist),
                'q' => $this->addTextPathQuad($soid, $cmd, $isRel, $tokens, $idx, $st, $ptlist),
                'a' => $this->addTextPathArc($soid, $cmd, $isRel, $tokens, $idx, $st, $ptlist),
                default => $this->resetTextPathCtrl($st),
            };
            if ($used === 0) {
                break;
            }

            if ($cmd === 'm') {
                $command = $isRel ? 'l' : 'L';
            }

            $idx += $used;
        }

        return \count($ptlist) >= 2 ? $ptlist : null;
    }

    /**
     * Add a moveto, lineto or smooth quadratic segment to the sampled textPath points.
     * Returns the number of tokens used, or 0 when the arguments are missing.
     *
     * @param int $soid ID of the current SVG object.
     * @param string $cmd Lowercase path command.
     * @param bool $isRel True for a relative command.
     * @param array<int, string> $tokens Path data tokens.
     * @param int $idx Index of the first argument token.
     * @param TSVGTextPathState $st Path cursor state.
     * @param array<int, array{0: float, 1: float}> $ptlist Sampled points.
     * @throws \Com\Tecnick\Pdf\Exception
     */
    protected function addTextPathLine(
        int $soid,
        string $cmd,
        bool $isRel,
        array $tokens,
        int $idx,
        array &$st,
        array &$ptlist,
    ): int {
        if (($idx + 1) >= \count($tokens)) {
            return 0;
        }

        $endX = $this->svgUnitToUnit($tokens[$idx] ?? '', $soid);
        $endY = $this->svgUnitToUnit($tokens[$idx + 1] ?? '', $soid);
        if ($isRel) {
            $endX += $st['x'];
            $endY += $st['y'];
        }

        if ($cmd === 't') {
            $ctrlX = $st['x'];
            $ctrlY = $st['y'];
            if ($st['q']) {
                $ctrlX = (2.0 * $st['x']) - $st['qx'];
                $ctrlY = (2.0 * $st['y']) - $st['qy'];
            }

            $this->addTextPathQuadSamples($st, $ptlist, $ctrlX, $ctrlY, $endX, $endY);
        } else {
            $ptlist[] = [$endX, $endY];
            $st['c'] = false;
            $st['q'] = false;
            $st['x'] = $endX;
            $st['y'] = $endY;
        }

        if ($cmd === 'm') {
            $st['sx'] = $st['x'];
            $st['sy'] = $st['y'];
        }

        return 2;
    }

    /**
     * Add a horizontal or vertical lineto segment to the sampled textPath points.
     * Returns the number of tokens used.
     *
     * @param int $soid ID of the current SVG object.
     * @param string $cmd Lowercase path command.
     * @param bool $isRel True for a relative command.
     * @param array<int, string> $tokens Path data tokens.
     * @param int $idx Index of the first argument token.
     * @param TSVGTextPathState $st Path cursor state.
     * @param array<int, array{0: float, 1: float}> $ptlist Sampled points.
     * @throws \Com\Tecnick\Pdf\Exception
     */
    protected function addTextPathHV(
        int $soid,
        string $cmd,
        bool $isRel,
        array $tokens,
        int $idx,
        array &$st,
        array &$ptlist,
    ): int {
        $val = $this->svgUnitToUnit($tokens[$idx] ?? '', $soid);
        if ($cmd === 'h') {
            $st['x'] = $isRel ? $st['x'] + $val : $val;
        } else {
            $st['y'] = $isRel ? $st['y'] + $val : $val;
        }

        $ptlist[] = [$st['x'], $st['y']];
        $st['c'] = false;
        $st['q'] = false;

        return 1;
    }

    /**
     * Add a cubic or smooth cubic Bezier segment to the sampled textPath points.
     * Returns the number of tokens used, or 0 when the arguments are missing.
     *
     * @param int $soid ID of the current SVG object.
     * @param string $cmd Lowercase path command.
     * @param bool $isRel True for a relative command.
     * @param array<int, string> $tokens Path data tokens.
     * @param int $idx Index of the first argument token.
     * @param TSVGTextPathState $st Path cursor state.
     * @param array<int, array{0: float, 1: float}> $ptlist Sampled points.
     * @throws \Com\Tecnick\Pdf\Exception
     */
    protected function addTextPathCubic(
        int $soid,
        string $cmd,
        bool $isRel,
        array $tokens,
        int $idx,
        array &$st,
        array &$ptlist,
    ): int {
        $count = $cmd === 'c' ? 6 : 4;
        if (($idx + $count - 1) >= \count($tokens)) {
            return 0;
        }

        if ($cmd === 'c') {
            $ctrl1X = $this->svgUnitToUnit($tokens[$idx] ?? '', $soid);
            $ctrl1Y = $this->svgUnitToUnit($tokens[$idx + 1] ?? '', $soid);
            $idx += 2;
        } else {
            // The first control point reflects the second control point of the previous curve.
            $ctrl1X = $st['x'];
            $ctrl1Y = $st['y'];
            if ($st['c']) {
                $ctrl1X = (2.0 * $st['x']) - $st['cx'];
                $ctrl1Y = (2.0 * $st['y']) - $st['cy'];
            }
        }

        $ctrl2X = $this->svgUnitToUnit($tokens[$idx] ?? '', $soid);
        $ctrl2Y = $this->svgUnitToUnit($tokens[$idx + 1] ?? '', $soid);
        $endX = $this->svgUnitToUnit($tokens[$idx + 2] ?? '', $soid);
        $endY = $this->svgUnitToUnit($tokens[$idx + 3] ?? '', $soid);
        if ($isRel) {
            if ($cmd === 'c') {
                $ctrl1X += $st['x'];
                $ctrl1Y += $st['y'];
            }

            $ctrl2X += $st['x'];
            $ctrl2Y += $st['y'];
            $endX += $st['x'];
            $endY += $st['y'];
        }

        $samples = $this->sampleTextPathCubic($st['x'], $st['y'], $ctrl1X, $ctrl1Y, $ctrl2X, $ctrl2Y, $endX, $endY, 12);
        foreach ($samples as $point) {
            $ptlist[] = $point;
        }

        $st['x'] = $endX;
        $st['y'] = $endY;
        $st['cx'] = $ctrl2X;
        $st['cy'] = $ctrl2Y;
        $st['c'] = true;
        $st['q'] = false;

        return $count;
    }

    /**
     * Add a quadratic Bezier segment to the sampled textPath points.
     * Returns the number of tokens used, or 0 when the arguments are missing.
     *
     * @param int $soid ID of the current SVG object.
     * @param string $cmd Lowercase path command.
     * @param bool $isRel True for a relative command.
     * @param array<int, string> $tokens Path data tokens.
     * @param int $idx Index of the first argument token.
     * @param TSVGTextPathState $st Path cursor state.
     * @param array<int, array{0: float, 1: float}> $ptlist Sampled points.
     * @throws \Com\Tecnick\Pdf\Exception
     */
    protected function addTextPathQuad(
        int $soid,
        string $cmd,
        bool $isRel,
        array $tokens,
        int $idx,
        array &$st,
        array &$ptlist,
    ): int {
        unset($cmd);
        if (($idx + 3) >= \count($tokens)) {
            return 0;
        }

        $ctrlX = $this->svgUnitToUnit($tokens[$idx] ?? '', $soid);
        $ctrlY = $this->svgUnitToUnit($tokens[$idx + 1] ?? '', $soid);
        $endX = $this->svgUnitToUnit($tokens[$idx + 2] ?? '', $soid);
        $endY = $this->svgUnitToUnit($tokens[$idx + 3] ?? '', $soid);
        if ($isRel) {
            $ctrlX += $st['x'];
            $ctrlY += $st['y'];
            $endX += $st['x'];
            $endY += $st['y'];
        }

        $this->addTextPathQuadSamples($st, $ptlist, $ctrlX, $ctrlY, $endX, $endY);

        return 4;
    }

    /**
     * Add the samples of a quadratic Bezier from the cursor to the textPath points and
     * move the cursor to its end.
     *
     * @param TSVGTextPathState $st Path cursor state.
     * @param array<int, array{0: float, 1: float}> $ptlist Sampled points.
     */
    protected function addTextPathQuadSamples(
        array &$st,
        array &$ptlist,
        float $ctrlX,
        float $ctrlY,
        float $endX,
        float $endY,
    ): void {
        $samples = $this->sampleTextPathQuadratic($st['x'], $st['y'], $ctrlX, $ctrlY, $endX, $endY, 12);
        foreach ($samples as $point) {
            $ptlist[] = $point;
        }

        $st['x'] = $endX;
        $st['y'] = $endY;
        $st['qx'] = $ctrlX;
        $st['qy'] = $ctrlY;
        $st['q'] = true;
        $st['c'] = false;
    }

    /**
     * Add an elliptical arc segment to the sampled textPath points.
     * Returns the number of tokens used, or 0 when the arguments are missing.
     *
     * @param int $soid ID of the current SVG object.
     * @param string $cmd Lowercase path command.
     * @param bool $isRel True for a relative command.
     * @param array<int, string> $tokens Path data tokens.
     * @param int $idx Index of the first argument token.
     * @param TSVGTextPathState $st Path cursor state.
     * @param array<int, array{0: float, 1: float}> $ptlist Sampled points.
     * @throws \Com\Tecnick\Pdf\Exception
     */
    protected function addTextPathArc(
        int $soid,
        string $cmd,
        bool $isRel,
        array $tokens,
        int $idx,
        array &$st,
        array &$ptlist,
    ): int {
        unset($cmd);
        if (($idx + 6) >= \count($tokens)) {
            return 0;
        }

        $radiusX = $this->svgUnitToUnit($tokens[$idx] ?? '', $soid);
        $radiusY = $this->svgUnitToUnit($tokens[$idx + 1] ?? '', $soid);
        $t2 = $tokens[$idx + 2] ?? '';
        $t3 = $tokens[$idx + 3] ?? '';
        $t4 = $tokens[$idx + 4] ?? '';
        $xAxisRot = \is_numeric($t2) ? (float) $t2 : 0.0;
        $largeArcFlag = \is_numeric($t3) && (float) $t3 >= 0.5;
        $sweepFlag = \is_numeric($t4) && (float) $t4 >= 0.5;
        $endX = $this->svgUnitToUnit($tokens[$idx + 5] ?? '', $soid);
        $endY = $this->svgUnitToUnit($tokens[$idx + 6] ?? '', $soid);
        if ($isRel) {
            $endX += $st['x'];
            $endY += $st['y'];
        }

        $samples = $this->sampleTextPathArc(
            $st['x'],
            $st['y'],
            $radiusX,
            $radiusY,
            $xAxisRot,
            $largeArcFlag,
            $sweepFlag,
            $endX,
            $endY,
        );
        foreach ($samples as $point) {
            $ptlist[] = $point;
        }

        $st['x'] = $endX;
        $st['y'] = $endY;
        if ($samples === []) {
            $ptlist[] = [$st['x'], $st['y']];
        }

        $st['c'] = false;
        $st['q'] = false;

        return 7;
    }

    /**
     * Clear the previous control points of the textPath cursor for an unsupported
     * token, and return the number of tokens used.
     *
     * @param TSVGTextPathState $st Path cursor state.
     */
    protected function resetTextPathCtrl(array &$st): int
    {
        $st['c'] = false;
        $st['q'] = false;

        return 1;
    }

    /**
     * Sample a quadratic bezier into a sequence of points.
     *
     * @return array<int, array{0: float, 1: float}>
     */
    protected function sampleTextPathQuadratic(
        float $startX,
        float $startY,
        float $ctrlX,
        float $ctrlY,
        float $endX,
        float $endY,
        int $steps,
    ): array {
        $points = [];
        $stepCount = \max(2, $steps);
        for ($step = 1; $step <= $stepCount; ++$step) {
            $param = (float) $step / (float) $stepCount;
            $inv = 1.0 - $param;
            $pointX = ($inv * $inv * $startX) + (2.0 * $inv * $param * $ctrlX) + ($param * $param * $endX);
            $pointY = ($inv * $inv * $startY) + (2.0 * $inv * $param * $ctrlY) + ($param * $param * $endY);
            $points[] = [$pointX, $pointY];
        }
        return $points;
    }

    /**
     * Sample a cubic bezier into a sequence of points.
     *
     * @return array<int, array{0: float, 1: float}>
     */
    protected function sampleTextPathCubic(
        float $startX,
        float $startY,
        float $ctrl1X,
        float $ctrl1Y,
        float $ctrl2X,
        float $ctrl2Y,
        float $endX,
        float $endY,
        int $steps,
    ): array {
        $points = [];
        $stepCount = \max(2, $steps);
        for ($step = 1; $step <= $stepCount; ++$step) {
            $param = (float) $step / (float) $stepCount;
            $inv = 1.0 - $param;
            $inv2 = $inv * $inv;
            $inv3 = $inv2 * $inv;
            $par2 = $param * $param;
            $par3 = $par2 * $param;
            $pointX =
                ($inv3 * $startX) + (3.0 * $inv2 * $param * $ctrl1X) + (3.0 * $inv * $par2 * $ctrl2X) + ($par3 * $endX);
            $pointY =
                ($inv3 * $startY) + (3.0 * $inv2 * $param * $ctrl1Y) + (3.0 * $inv * $par2 * $ctrl2Y) + ($par3 * $endY);
            $points[] = [$pointX, $pointY];
        }
        return $points;
    }

    /**
     * Sample an elliptical arc segment into a sequence of points.
     *
     * @return array<int, array{0: float, 1: float}>
     */
    protected function sampleTextPathArc(
        float $startX,
        float $startY,
        float $radiusX,
        float $radiusY,
        float $xAxisRotation,
        bool $largeArcFlag,
        bool $sweepFlag,
        float $endX,
        float $endY,
    ): array {
        if (\abs($startX - $endX) < self::SVGMINFLOATDIFF && \abs($startY - $endY) < self::SVGMINFLOATDIFF) {
            return [];
        }

        $radiusX = \abs($radiusX);
        $radiusY = \abs($radiusY);
        if ($radiusX <= self::SVGMINFLOATDIFF || $radiusY <= self::SVGMINFLOATDIFF) {
            return [[$endX, $endY]];
        }

        $phi = \deg2rad(\fmod($xAxisRotation, 360.0));
        $cosPhi = \cos($phi);
        $sinPhi = \sin($phi);

        $deltaX = ($startX - $endX) / 2.0;
        $deltaY = ($startY - $endY) / 2.0;
        $xPrime = ($cosPhi * $deltaX) + ($sinPhi * $deltaY);
        $yPrime = (-$sinPhi * $deltaX) + ($cosPhi * $deltaY);

        $rx2 = $radiusX * $radiusX;
        $ry2 = $radiusY * $radiusY;
        $xp2 = $xPrime * $xPrime;
        $yp2 = $yPrime * $yPrime;

        $lambda = ($xp2 / $rx2) + ($yp2 / $ry2);
        if ($lambda > 1.0) {
            $scale = \sqrt($lambda);
            $radiusX *= $scale;
            $radiusY *= $scale;
            $rx2 = $radiusX * $radiusX;
            $ry2 = $radiusY * $radiusY;
        }

        $sign = $largeArcFlag === $sweepFlag ? -1.0 : 1.0;
        $numerator = ($rx2 * $ry2) - ($rx2 * $yp2) - ($ry2 * $xp2);
        $denominator = ($rx2 * $yp2) + ($ry2 * $xp2);
        $coef = 0.0;
        if ($denominator > self::SVGMINFLOATDIFF) {
            $coef = $sign * \sqrt(\max(0.0, $numerator / $denominator));
        }

        $centerPrimeX = $coef * (($radiusX * $yPrime) / $radiusY);
        $centerPrimeY = $coef * -(($radiusY * $xPrime) / $radiusX);

        $centerX = ($cosPhi * $centerPrimeX) - ($sinPhi * $centerPrimeY) + (($startX + $endX) / 2.0);
        $centerY = ($sinPhi * $centerPrimeX) + ($cosPhi * $centerPrimeY) + (($startY + $endY) / 2.0);

        $unitStartX = ($xPrime - $centerPrimeX) / $radiusX;
        $unitStartY = ($yPrime - $centerPrimeY) / $radiusY;
        $unitEndX = (-$xPrime - $centerPrimeX) / $radiusX;
        $unitEndY = (-$yPrime - $centerPrimeY) / $radiusY;

        $thetaStart = $this->getArcVectorAngle(1.0, 0.0, $unitStartX, $unitStartY);
        $thetaDelta = $this->getArcVectorAngle($unitStartX, $unitStartY, $unitEndX, $unitEndY);

        if (!$sweepFlag && $thetaDelta > 0.0) {
            $thetaDelta -= 2.0 * \M_PI;
        } elseif ($sweepFlag && $thetaDelta < 0.0) {
            $thetaDelta += 2.0 * \M_PI;
        }

        $segmentCount = \max(4, (int) \ceil(\abs($thetaDelta) / (\M_PI / 12.0)));
        $points = [];
        for ($seg = 1; $seg <= $segmentCount; ++$seg) {
            $ratio = (float) $seg / (float) $segmentCount;
            $theta = $thetaStart + ($thetaDelta * $ratio);
            $cosTheta = \cos($theta);
            $sinTheta = \sin($theta);
            $pointX = $centerX + ($cosPhi * $radiusX * $cosTheta) - ($sinPhi * $radiusY * $sinTheta);
            $pointY = $centerY + ($sinPhi * $radiusX * $cosTheta) + ($cosPhi * $radiusY * $sinTheta);
            $points[] = [$pointX, $pointY];
        }

        return $points;
    }

    /**
     * Return signed angle between two vectors.
     */
    protected function getArcVectorAngle(
        float $vectorStartX,
        float $vectorStartY,
        float $vectorEndX,
        float $vectorEndY,
    ): float {
        $dot = ($vectorStartX * $vectorEndX) + ($vectorStartY * $vectorEndY);
        $det = ($vectorStartX * $vectorEndY) - ($vectorStartY * $vectorEndX);
        return \atan2($det, $dot);
    }

    /**
     * Get total polyline length from point list.
     *
     * @param array<int, array{0: float, 1: float}> $points
     */
    protected function getTextPathLength(array $points): float
    {
        $length = 0.0;
        for ($idx = 1; $idx < \count($points); ++$idx) {
            $pt0 = $points[$idx - 1] ?? [0.0, 0.0];
            $pt1 = $points[$idx] ?? [0.0, 0.0];
            $deltaX = $pt1[0] - $pt0[0];
            $deltaY = $pt1[1] - $pt0[1];
            $length += \sqrt(($deltaX * $deltaX) + ($deltaY * $deltaY));
        }
        return $length;
    }

    /**
     * Interpolate the point and angle at a given offset along the polyline.
     *
     * @param array<int, array{0: float, 1: float}> $points
     * @return array{0: float, 1: float, 2: float}|null (x, y, angleDeg)
     */
    protected function getTextPathPointAtOffset(array $points, float $offset): ?array
    {
        if (\count($points) < 2) {
            return null;
        }

        $total = $this->getTextPathLength($points);
        if ($total <= 0.0) {
            return null;
        }

        $remaining = \max(0.0, \min($offset, $total));
        for ($idx = 1; $idx < \count($points); ++$idx) {
            $pt0 = $points[$idx - 1] ?? [0.0, 0.0];
            $pt1 = $points[$idx] ?? [0.0, 0.0];
            $startX = $pt0[0];
            $startY = $pt0[1];
            $endX = $pt1[0];
            $endY = $pt1[1];
            $deltaX = $endX - $startX;
            $deltaY = $endY - $startY;
            $segLength = \sqrt(($deltaX * $deltaX) + ($deltaY * $deltaY));
            if ($segLength <= 0.0) {
                continue;
            }
            if ($remaining <= $segLength) {
                $ratio = $remaining / $segLength;
                $pointX = $startX + ($deltaX * $ratio);
                $pointY = $startY + ($deltaY * $ratio);
                $angle = \rad2deg(\atan2($deltaY, $deltaX));
                return [$pointX, $pointY, $angle];
            }
            $remaining -= $segLength;
        }

        $last = $points[\count($points) - 1] ?? [0.0, 0.0];
        $prev = $points[\count($points) - 2] ?? [0.0, 0.0];
        $angle = \rad2deg(\atan2($last[1] - $prev[1], $last[0] - $prev[0]));
        return [$last[0], $last[1], $angle];
    }

    /**
     * Parse the SVG Start tag 'textPath'.
     *
     * @param \XMLParser $parser The XML parser.
     * @param int $soid ID of the current SVG object.
     * @param TSVGAttributes $attr SVG attributes.
     * @param TSVGStyle $svgstyle Current SVG style.
     * @param TSVGStyle $prev_svgstyle Previous SVG style.
     *
     * @return string
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws \Com\Tecnick\Pdf\Exception
     * @throws \Com\Tecnick\Pdf\Graph\Exception
     */
    protected function parseSVGTagSTARTtextPath(
        \XMLParser $parser,
        int $soid,
        array $attr,
        array $svgstyle,
        array $prev_svgstyle,
    ): string {
        $textPathAttr = $attr;
        $href = $attr['xlink:href'] ?? $attr['href'] ?? '';
        $startOffsetRaw = $attr['startOffset'] ?? '0';

        $points = $this->getTextPathPoints($soid, $href);
        if ($points !== null) {
            $pathLength = $this->getTextPathLength($points);
            $startOffset = 0.0;

            if (\str_contains($startOffsetRaw, '%')) {
                $startOffset = ($pathLength * \floatval(\str_replace('%', '', $startOffsetRaw))) / 100.0;
            } elseif ($startOffsetRaw !== '') {
                $startOffset = $this->svgUnitToUnit($startOffsetRaw, $soid);
            }

            if ($pathLength > 0.0) {
                $pathPoint = $this->getTextPathPointAtOffset($points, $startOffset);
                if ($pathPoint !== null) {
                    $textPathAttr['x'] = (string) $pathPoint[0];
                    $textPathAttr['y'] = (string) $pathPoint[1];
                    if (!isset($textPathAttr['rotate']) || $textPathAttr['rotate'] === '') {
                        $textPathAttr['rotate'] = (string) $pathPoint[2];
                    }
                }
            }
        }

        if (isset($textPathAttr['xlink:href'])) {
            unset($textPathAttr['xlink:href']);
        }
        if (isset($textPathAttr['href'])) {
            unset($textPathAttr['href']);
        }

        $out = $this->parseSVGTagSTARTtext($parser, $soid, $textPathAttr, $svgstyle, $prev_svgstyle, true);

        if ($points !== null) {
            $pathLength = $this->getTextPathLength($points);
            $startOffset = 0.0;
            if ($pathLength > 0.0) {
                if (\str_contains($startOffsetRaw, '%')) {
                    $startOffset = ($pathLength * \floatval(\str_replace('%', '', $startOffsetRaw))) / 100.0;
                } elseif ($startOffsetRaw !== '') {
                    $startOffset = $this->svgUnitToUnit($startOffsetRaw, $soid);
                }
            }

            $this->svgobjs[$soid]['textmode']['textpathpoints'] = $points;

            $this->svgobjs[$soid]['textmode']['textpathoffset'] = $startOffset;

            $this->svgobjs[$soid]['textmode']['textpathmethod'] = $attr['method'] ?? 'align';

            $this->svgobjs[$soid]['textmode']['textpathspacing'] = $attr['spacing'] ?? 'exact';
        }

        return $out;
    }

    /**
     * Build per-glyph layout arrays for an active textPath run.
     *
     * `method="stretch"` scales glyph advances to fill available path length.
     * `spacing="auto"` adjusts inter-glyph gaps to consume the available path.
     *
     * @param int $soid ID of the current SVG object.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function applyTextPathGlyphLayout(int $soid): void
    {
        $svgobjs = &$this->svgobjs;
        if (!isset($svgobjs[$soid])) {
            return;
        }
        $svgobj = &$this->getSVGObjRef($soid);

        $text = $svgobj['text'];
        if ($text === '') {
            return;
        }

        $textPathPoints = $svgobj['textmode']['textpathpoints'] ?? [];
        if (\count($textPathPoints) < 2) {
            return;
        }

        $textPathLength = $this->getTextPathLength($textPathPoints);
        $startOffset = $svgobj['textmode']['textpathoffset'] ?? 0.0;
        $availableLength = \max(0.0, $textPathLength - $startOffset);
        $pathMethod = $svgobj['textmode']['textpathmethod'] ?? 'align';
        $pathSpacing = $svgobj['textmode']['textpathspacing'] ?? 'exact';
        $chars = \mb_str_split($text, 1, 'UTF-8');
        $charCount = \count($chars);
        if ($charCount === 0) {
            return;
        }

        $advances = [];
        $baseAdvance = 0.0;
        foreach ($chars as $charGlyph) {
            $charAdvance = $this->getStringWidth($charGlyph);
            $advances[] = $charAdvance;
            $baseAdvance += $charAdvance;
        }

        if ($pathMethod === 'stretch' && $baseAdvance > 0.0 && $availableLength > 0.0) {
            $stretchScale = $availableLength / $baseAdvance;
            foreach ($advances as $key => $charAdvance) {
                $advances[$key] = $charAdvance * $stretchScale;
            }
            $baseAdvance = $availableLength;
        }

        $gapAdjust = 0.0;
        if ($pathSpacing === 'auto' && $charCount > 1 && $availableLength > 0.0) {
            $remainingGap = $availableLength - $baseAdvance;
            if ($remainingGap > 0.0) {
                $gapAdjust = $remainingGap / (float) ($charCount - 1);
            }
        }

        $xcoords = [];
        $ycoords = [];
        $angles = [];
        $pathOffset = $startOffset;

        foreach ($chars as $charIndex => $charGlyph) {
            $pathPoint = $this->getTextPathPointAtOffset($textPathPoints, $pathOffset);
            if ($pathPoint === null) {
                break;
            }
            $xcoords[] = $pathPoint[0];
            $ycoords[] = $pathPoint[1];
            $angles[] = $pathPoint[2];
            $pathOffset += $advances[$charIndex] ?? $this->getStringWidth($charGlyph);
            if ($charIndex < ($charCount - 1)) {
                $pathOffset += $gapAdjust;
            }
        }

        if ($xcoords !== [] && $ycoords !== []) {
            $svgobj['textmode']['xlist'] = $xcoords;

            $svgobj['textmode']['ylist'] = $ycoords;

            $svgobj['textmode']['rotlist'] = $angles;

            $svgobj['x'] = $xcoords[0];

            $svgobj['y'] = $ycoords[0];
            if ((!isset($svgobj['textmode']['rotate']) || $svgobj['textmode']['rotate'] === 0.0) && isset($angles[0])) {
                $svgobj['textmode']['rotate'] = $angles[0];
            }
        }
    }
}
