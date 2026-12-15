<?php

declare(strict_types=1);

/**
 * Transform.php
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

/**
 * Com\Tecnick\Pdf\SVG\Transform
 *
 * SVG units, lengths and transformation matrices.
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
 * @phpstan-import-type TTMatrix from \Com\Tecnick\Pdf\Graph\Base
 * @phpstan-import-type TRefUnitValues from \Com\Tecnick\Pdf\Base
 */
trait Transform
{
    /**
     * Convert value from SVG units to internal points.
     *
     * @param string|float|int $val Value to convert in user units.
     * @param int $soid SVG object ID.
     * @param ?TRefUnitValues $ref overrides the svg reference unit values.
     *
     * @throws \Com\Tecnick\Pdf\Exception
     */
    protected function svgUnitToPoints(string|float|int $val, int $soid = -1, ?array $ref = null): float
    {
        if ($ref === null) {
            if ($soid > 0 && isset($this->svgobjs[$soid]['refunitval'])) {
                $ref = $this->svgobjs[$soid]['refunitval'];
            } else {
                $ref = self::REFUNITVAL;
            }
        }
        return $this->getUnitValuePoints($val, $ref, self::SVGUNIT);
    }

    /**
     * Convert value from SVG units to user units.
     *
     * @param string|float|int $val Value to convert in user units.
     * @param int $soid SVG object ID.
     * @param ?TRefUnitValues $ref overrides the svg reference unit values.
     *
     * @throws \Com\Tecnick\Pdf\Exception
     */
    protected function svgUnitToUnit(string|float|int $val, int $soid = -1, ?array $ref = null): float
    {
        return $this->toUnit($this->svgUnitToPoints($val, $soid, $ref));
    }

    /**
     * Resolve an SVG length to SVG user units.
     *
     * Transformation matrices carry their translation in SVG user units, so a
     * value that may hold a unit suffix is converted back after resolution.
     *
     * @param string|float|int $val Value to convert.
     * @param int $soid SVG object ID.
     *
     * @throws \Com\Tecnick\Pdf\Exception
     */
    protected function svgLengthToSVGUnit(string|float|int $val, int $soid = -1): float
    {
        return $this->unitToSVGUnit($this->svgUnitToUnit($val, $soid), $soid);
    }

    /**
     * Convert a length from user units back to SVG user units.
     *
     * Inverse of svgUnitToUnit(): used where a value already converted to user
     * units has to be fed back into an SVG coordinate system.
     *
     * @param float $val Length in user units.
     * @param int $soid SVG object ID.
     *
     * @throws \Com\Tecnick\Pdf\Exception
     */
    protected function unitToSVGUnit(float $val, int $soid = -1): float
    {
        $ratio = $this->svgUnitToUnit(1.0, $soid);
        return $ratio > 0.0 ? $val / $ratio : $val;
    }

    /**
     * Parse the SVG transformation 'matrix'.
     *
     * @param string $val Transformation matrix string to parse.
     *
     * @return TTMatrix Transformation matrix.
     */
    protected function parseSVGTMmatrix(string $val): array
    {
        $tmb = $this->graph::IDMATRIX;
        $regs = [];
        if (\preg_match(
            '/([A-Za-z0-9\-\.]+)[\,\t\n\x0B\f\r ]+'
            . '([A-Za-z0-9\-\.]+)[\,\t\n\x0B\f\r ]+'
            . '([A-Za-z0-9\-\.]+)[\,\t\n\x0B\f\r ]+'
            . '([A-Za-z0-9\-\.]+)[\,\t\n\x0B\f\r ]+'
            . '([A-Za-z0-9\-\.]+)[\,\t\n\x0B\f\r ]+'
            . '([A-Za-z0-9\-\.]+)/s',
            $val,
            $regs,
        )) {
            $tmb[0] = \floatval($regs[1] ?? 0);
            $tmb[1] = \floatval($regs[2] ?? 0);
            $tmb[2] = \floatval($regs[3] ?? 0);
            $tmb[3] = \floatval($regs[4] ?? 0);
            $tmb[4] = \floatval($regs[5] ?? 0);
            $tmb[5] = \floatval($regs[6] ?? 0);
        }
        return $tmb;
    }

    /**
     * Parse the SVG transformation 'translate'.
     *
     * @param string $val Transformation matrix string to parse.
     *
     * @return TTMatrix Transformation matrix.
     */
    protected function parseSVGTMtranslate(string $val): array
    {
        $tmb = $this->graph::IDMATRIX;
        $regs = [];
        if (\preg_match('/([A-Za-z0-9\-\.]+)[\,\t\n\x0B\f\r ]+([A-Za-z0-9\-\.]+)/s', $val, $regs)) {
            $tmb[4] = \floatval($regs[1] ?? 0);
            $tmb[5] = \floatval($regs[2] ?? 0);
            return $tmb;
        }
        if (\preg_match('/([A-Za-z0-9\-\.]+)/s', $val, $regs)) {
            $tmb[4] = \floatval($regs[1] ?? 0);
        }
        return $tmb;
    }

    /**
     * Parse the SVG transformation 'scale'.
     *
     * @param string $val Transformation matrix string to parse.
     *
     * @return TTMatrix Transformation matrix.
     */
    protected function parseSVGTMscale(string $val): array
    {
        $tmb = $this->graph::IDMATRIX;
        $regs = [];
        if (\preg_match('/([A-Za-z0-9\-\.]+)[\,\t\n\x0B\f\r ]+([A-Za-z0-9\-\.]+)/s', $val, $regs)) {
            $tmb[0] = \floatval($regs[1] ?? 0);
            $tmb[3] = \floatval($regs[2] ?? 0);
            return $tmb;
        }
        if (\preg_match('/([A-Za-z0-9\-\.]+)/s', $val, $regs)) {
            $tmb[0] = \floatval($regs[1] ?? 0);
            $tmb[3] = $tmb[0];
        }
        return $tmb;
    }

    /**
     * Parse the SVG transformation 'rotate'.
     *
     * @param string $val Transformation matrix string to parse.
     *
     * @return TTMatrix Transformation matrix.
     */
    protected function parseSVGTMrotate(string $val): array
    {
        $tmb = $this->graph::IDMATRIX;
        $regs = [];
        if (\preg_match(
            '/([0-9\-\.]+)[\,\t\n\x0B\f\r ]+([A-Za-z0-9\-\.]+)[\,\t\n\x0B\f\r ]+([A-Za-z0-9\-\.]+)/s',
            $val,
            $regs,
        )) {
            $ang = \deg2rad(\floatval($regs[1] ?? 0));
            $trx = \floatval($regs[2] ?? 0);
            $try = \floatval($regs[3] ?? 0);
            $tmb[0] = \cos($ang);
            $tmb[1] = \sin($ang);
            $tmb[2] = -$tmb[1];
            $tmb[3] = $tmb[0];
            $tm0 = $tmb[0];
            $tm1 = $tmb[1];
            $tm2 = $tmb[2];
            $tm3 = $tmb[3];
            $tmb[4] = ($trx * (1 - $tm0)) - ($try * $tm2);
            $tmb[5] = ($try * (1 - $tm3)) - ($trx * $tm1);
            return $tmb;
        }
        if (\preg_match('/([0-9\-\.]+)/s', $val, $regs)) {
            $ang = \deg2rad(\floatval($regs[1] ?? 0));
            $tmb[0] = \cos($ang);
            $tmb[1] = \sin($ang);
            $tmb[2] = -$tmb[1];
            $tmb[3] = $tmb[0];
            $tmb[4] = 0.0;
            $tmb[5] = 0.0;
        }
        return $tmb;
    }

    /**
     * Parse the SVG transformation 'skewX'.
     *
     * @param string $val Transformation matrix string to parse.
     *
     * @return TTMatrix Transformation matrix.
     */
    protected function parseSVGTMskewX(string $val): array
    {
        $tmb = $this->graph::IDMATRIX;
        $regs = [];
        if (\preg_match('/([0-9\-\.]+)/s', $val, $regs)) {
            $tmb[2] = \tan(\deg2rad(\floatval($regs[1] ?? 0)));
        }
        return $tmb;
    }

    /**
     * Parse the SVG transformation 'skewY'.
     *
     * @param string $val Transformation matrix string to parse.
     *
     * @return TTMatrix Transformation matrix.
     */
    protected function parseSVGTMskewY(string $val): array
    {
        $tmb = $this->graph::IDMATRIX;
        $regs = [];
        if (\preg_match('/([0-9\-\.]+)/s', $val, $regs)) {
            $tmb[1] = \tan(\deg2rad(\floatval($regs[1] ?? 0)));
        }
        return $tmb;
    }

    /**
     * Get the tranformation matrix from the SVG 'transform' attribute.
     *
     * @param string $attr Transformation attribute.
     *
     * @return TTMatrix Transformation matrix.
     */
    protected function getSVGTransformMatrix(string $attr): array
    {
        $transform = [];
        $tma = $this->graph::IDMATRIX;

        $matchCount = \preg_match_all(
            '/(matrix|translate|scale|rotate|skewX|skewY)[\t\n\x0B\f\r ]*+\(([^\)]+)\)/s',
            $attr,
            $transform,
            PREG_SET_ORDER,
        );
        if ($matchCount === false || $matchCount === 0) {
            return $tma;
        }

        foreach ($transform as $data) {
            if (!isset($data[2]) || $data[2] === '') {
                continue;
            }

            $val = $data[2];

            $tmb = match ($data[1]) {
                'matrix' => $this->parseSVGTMmatrix($val),
                'translate' => $this->parseSVGTMtranslate($val),
                'scale' => $this->parseSVGTMscale($val),
                'rotate' => $this->parseSVGTMrotate($val),
                'skewX' => $this->parseSVGTMskewX($val),
                'skewY' => $this->parseSVGTMskewY($val),
                default => $this->graph::IDMATRIX,
            };
            $tma = $this->graph->getCtmProduct($tma, $tmb);
        }

        return $tma;
    }

    /**
     * Convert SVG transformation matrix to PDF.
     *
     * @param TTMatrix $trm original SVG transformation matrix.
     * @param int $soid SVG object ID.
     *
     * @return TTMatrix Transformation matrix.
     *
     * @throws \Com\Tecnick\Pdf\Exception
     */
    protected function convertSVGMatrix(array $trm, int $soid = 0): array
    {
        $ref = $this->svgobjs[$soid]['refunitval'] ?? self::REFUNITVAL;
        $pheight = $ref['page']['height'];
        $tm1 = $trm[1];
        $tm2 = $trm[2];
        $tm3 = $trm[3];
        $tm4 = $trm[4];
        $tm5 = $trm[5];
        $trm[1] = -$tm1;
        $trm[2] = -$tm2;
        $trm[4] = $this->svgUnitToPoints($tm4, $soid) - ($pheight * $trm[2]);
        $trm[5] = ($pheight * (1 - $tm3)) - $this->svgUnitToPoints($tm5, $soid);
        return $trm;
    }

    /**
     * Get the SVG tranformation matrix (CTM) PDF string.
     *
     * @param TTMatrix $trm original SVG transformation matrix.
     * @param int $soid SVG object ID.
     *
     * @return string Transformation matrix (PDF string).
     */
    protected function getOutSVGTransformation(array $trm, int $soid = 0): string
    {
        try {
            return $this->graph->getTransformation($this->convertSVGMatrix($trm, $soid));
        } catch (\Com\Tecnick\Pdf\Exception) {
            return '';
        }
    }

    /**
     * Return the tag name without the namespace
     *
     * @param string $name Tag name
     *
     * @return string Tag name without the namespace
     */
    protected function removeTagNamespace(string $name): string
    {
        $parts = \explode(':', $name);
        return \end($parts);
    }

    /**
     * Coerce a raw style value to a transformation matrix.
     *
     * @param mixed $value Raw 'transfmatrix' style value.
     *
     * @return TTMatrix
     */
    protected function toSVGTransformMatrix(mixed $value): array
    {
        if (!\is_array($value) || !isset($value[0], $value[1], $value[2], $value[3], $value[4], $value[5])) {
            return self::TMXID;
        }

        return [
            $this->normalizeSVGStyleFloatValue($value[0], self::TMXID[0]),
            $this->normalizeSVGStyleFloatValue($value[1], self::TMXID[1]),
            $this->normalizeSVGStyleFloatValue($value[2], self::TMXID[2]),
            $this->normalizeSVGStyleFloatValue($value[3], self::TMXID[3]),
            $this->normalizeSVGStyleFloatValue($value[4], self::TMXID[4]),
            $this->normalizeSVGStyleFloatValue($value[5], self::TMXID[5]),
        ];
    }

    /**
     * Return the normalized diagonal of the viewport held by the reference values.
     *
     * Percentage lengths that are relative to neither axis resolve against it
     * (SVG 1.1 section 7.10).
     *
     * @param TRefUnitValues $ref SVG reference unit values.
     */
    protected function getSVGNormalizedDiagonal(array $ref): float
    {
        $width = $ref['viewport']['width'];
        $height = $ref['viewport']['height'];
        return \sqrt(($width * $width) + ($height * $height)) / \M_SQRT2;
    }

    /**
     * Convert a stroke length to user units.
     *
     * A percentage stroke length is relative to the normalized diagonal of the
     * current viewport (SVG 1.1 section 7.10).
     *
     * @param string|float|int $val Stroke length.
     * @param int $soid SVG object ID.
     *
     * @throws \Com\Tecnick\Pdf\Exception
     */
    protected function svgStrokeUnitToUnit(string|float|int $val, int $soid): float
    {
        $ref = $this->svgobjs[$soid]['refunitval'] ?? self::REFUNITVAL;
        $ref['parent'] = $this->getSVGNormalizedDiagonal($ref);

        return $this->svgUnitToUnit($val, -1, $ref);
    }

    /**
     * Parse a preserveAspectRatio value into its fit ('meet', 'slice' or 'none') and
     * its x and y alignments ('xMin', 'xMid', 'xMax', 'YMin', 'YMid', 'YMax').
     * The default is 'xMidYMid meet'; a leading 'defer' is ignored.
     *
     * @return array{0: string, 1: string, 2: string}
     */
    protected function parseSVGAspectRatio(string $aspectRaw): array
    {
        $aspectFit = 'meet';
        $aspectX = 'xMid';
        $aspectY = 'YMid';
        if (\trim($aspectRaw) === 'none') {
            return ['none', $aspectX, $aspectY];
        }

        $aspectMatches = [];
        \preg_match_all('/[a-zA-Z]+/', $aspectRaw, $aspectMatches);
        $tokens = \array_values($aspectMatches[0] ?? []);
        if ($tokens !== [] && \strtolower($tokens[0]) === 'defer') {
            \array_shift($tokens);
        }

        if ($tokens !== [] && \strlen($tokens[0]) === 8) {
            $alignToken = $tokens[0];
            $aspectX = \substr($alignToken, 0, 4);
            $aspectY = \substr($alignToken, 4, 4);
            if (isset($tokens[1]) && \in_array($tokens[1], ['meet', 'slice', 'none'], true)) {
                $aspectFit = $tokens[1];
            }
        } elseif ($tokens !== [] && \in_array($tokens[0], ['meet', 'slice', 'none'], true)) {
            $aspectFit = $tokens[0];
        }

        return [$aspectFit, $aspectX, $aspectY];
    }

    /**
     * Returns the scale factors and offsets that fit a viewBox of positive size into
     * a box, for a preserveAspectRatio fit and alignment.
     *
     * @param float $vbw ViewBox width.
     * @param float $vbh ViewBox height.
     * @param float $boxw Box width.
     * @param float $boxh Box height.
     * @param string $aspectFit Fit: 'meet', 'slice' or 'none'.
     * @param string $aspectX X alignment.
     * @param string $aspectY Y alignment.
     *
     * @return array{0: float, 1: float, 2: float, 3: float} X scale, Y scale, X offset, Y offset.
     */
    protected function getSVGViewBoxFit(
        float $vbw,
        float $vbh,
        float $boxw,
        float $boxh,
        string $aspectFit,
        string $aspectX,
        string $aspectY,
    ): array {
        if ($aspectFit === 'none') {
            return [$boxw / $vbw, $boxh / $vbh, 0.0, 0.0];
        }

        $scaleX = $boxw / $vbw;
        $scaleY = $boxh / $vbh;
        $scale = $aspectFit === 'slice' ? \max($scaleX, $scaleY) : \min($scaleX, $scaleY);
        $scaledW = $vbw * $scale;
        $scaledH = $vbh * $scale;
        $viewOffsetX = match ($aspectX) {
            'xMax' => $boxw - $scaledW,
            'xMid' => ($boxw - $scaledW) / 2.0,
            default => 0.0,
        };
        $viewOffsetY = match ($aspectY) {
            'YMax' => $boxh - $scaledH,
            'YMid' => ($boxh - $scaledH) / 2.0,
            default => 0.0,
        };

        return [$scale, $scale, $viewOffsetX, $viewOffsetY];
    }
}
