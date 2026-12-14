<?php

declare(strict_types=1);

/**
 * Style.php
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
use Com\Tecnick\Pdf\CSS\SelectorMatcher;
use Com\Tecnick\Pdf\CSS\Specificity;

/**
 * Com\Tecnick\Pdf\SVG\Style
 *
 * SVG presentation attributes, style sheets and style properties.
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
 * @phpstan-import-type TSelNode from \Com\Tecnick\Pdf\CSS\SelectorMatcher
 */
trait Style
{
    /**
     * Normalize a CSS mix-blend-mode value to the PDF blend mode name.
     *
     * CSS uses kebab-case; PDF uses CamelCase. Unknown values fall back to 'Normal'.
     *
     * @param string $mode CSS blend mode value (e.g. 'multiply', 'color-dodge').
     *
     * @return string PDF blend mode name (e.g. 'Multiply', 'ColorDodge').
     */
    protected function normalizeSVGBlendMode(string $mode): string
    {
        $mode = \strtolower(\trim($mode));
        return isset(self::SVGBLENDMODE[$mode]) ? self::SVGBLENDMODE[$mode] : 'Normal';
    }

    /**
     * Normalize an SVG opacity value to the 0..1 range.
     *
     * Accepts a number or a percentage. A value that is neither is fully opaque.
     *
     * @param string|float|int $alpha Opacity value from parsed SVG style.
     */
    protected function normalizeSVGAlphaValue(string|float|int $alpha): float
    {
        if (\is_string($alpha)) {
            $alpha = \trim($alpha);
            if (\str_ends_with($alpha, '%')) {
                $pct = \trim(\substr($alpha, 0, -1));
                return \is_numeric($pct) ? \max(0.0, \min(1.0, (float) $pct / 100)) : 1.0;
            }

            if (!\is_numeric($alpha)) {
                return 1.0;
            }
        }

        return \max(0.0, \min(1.0, (float) $alpha));
    }

    /**
     * Normalize a generic style float value without implicit non-numeric casts.
     *
     * @param mixed $value Raw style value.
     * @param float $default Fallback value.
     */
    protected function normalizeSVGStyleFloatValue(mixed $value, float $default): float
    {
        if (\is_float($value) || \is_int($value)) {
            return (float) $value;
        }

        if (\is_string($value)) {
            $value = \trim($value);
            if ($value !== '' && \is_numeric($value)) {
                return (float) $value;
            }
        }

        return $default;
    }

    /**
     * Normalize an SVG style array to the strict TSVGStyle shape.
     *
     * @param array<string, mixed> $style Raw style array (normalized in place).
     */
    protected function normalizeSVGStyleArray(array &$style): void
    {
        $normalized = self::DEFSVGSTYLE;
        // Class constants are read once: in a trait each read is a runtime lookup.
        $alphaProps = \array_flip(self::SVGALPHAPROP);
        $lengthProps = \array_flip(self::SVGLENGTHPROP);

        foreach ($normalized as $key => $default) {
            /** @var mixed $value */
            $value = $style[$key] ?? null;
            if ($key === 'transfmatrix') {
                if (\is_array($value) && isset($value[0], $value[1], $value[2], $value[3], $value[4], $value[5])) {
                    $normalized[$key] = [
                        $this->normalizeSVGStyleFloatValue($value[0], self::TMXID[0]),
                        $this->normalizeSVGStyleFloatValue($value[1], self::TMXID[1]),
                        $this->normalizeSVGStyleFloatValue($value[2], self::TMXID[2]),
                        $this->normalizeSVGStyleFloatValue($value[3], self::TMXID[3]),
                        $this->normalizeSVGStyleFloatValue($value[4], self::TMXID[4]),
                        $this->normalizeSVGStyleFloatValue($value[5], self::TMXID[5]),
                    ];
                }

                continue;
            }

            if (isset($alphaProps[$key])) {
                $normalized[$key] = $default;
                if (\is_string($value) || \is_float($value) || \is_int($value)) {
                    $normalized[$key] = $this->normalizeSVGAlphaValue($value);
                }

                continue;
            }

            if (isset($lengthProps[$key])) {
                // A length keeps its unit suffix here and is resolved against the
                // SVG reference values where it is used.
                if (\is_string($value) && \preg_match(self::SVGLENGTHREGEX, \trim($value)) === 1) {
                    $normalized[$key] = \trim($value);
                    continue;
                }

                $normalized[$key] = $this->normalizeSVGStyleFloatValue($value, \is_float($default) ? $default : 0.0);
                continue;
            }

            if (\is_float($default)) {
                $normalized[$key] = $this->normalizeSVGStyleFloatValue($value ?? $default, $default);
                continue;
            }

            if (\is_string($value)) {
                $normalized[$key] = $value;
                continue;
            }

            if (\is_bool($value) || \is_int($value) || \is_float($value)) {
                $normalized[$key] = (string) $value;
            }
        }

        $style = $normalized;
    }

    /**
     * Emit a partial graphics state update for SVG alpha/blend settings.
     *
     * @param ?float  $strokingAlpha    Stroked alpha (CA), when provided.
     * @param ?float  $nonstrokingAlpha Non-stroked alpha (ca), when provided.
     * @param string  $blendMode        PDF blend mode name.
     */
    protected function getSVGExtGState(
        ?float $strokingAlpha = null,
        ?float $nonstrokingAlpha = null,
        string $blendMode = 'Normal',
    ): string {
        if (!$this->isTransparencyAllowed()) {
            return '';
        }

        $parms = [];
        if ($strokingAlpha !== null) {
            $parms['CA'] = $strokingAlpha;
        }
        if ($nonstrokingAlpha !== null) {
            $parms['ca'] = $nonstrokingAlpha;
        }
        if ($blendMode !== '') {
            $parms['BM'] = '/' . $blendMode;
        }

        if ($parms === []) {
            return '';
        }

        return $this->graph->getExtGState($parms);
    }

    /**
     * Parse the SVG style font attributes.
     *
     * @param string $tag Font tag content.
     * @param string $attr Attribute name.
     * @param string $default Default value.
     *
     * @return string
     */
    protected function parseCSSAttrib(string $tag, string $attr, string $default = ''): string
    {
        $regs = [];
        if (
            AsciiPattern::matchFolded(
                '/' . \strtolower($attr) . '[\t\n\x0B\f\r ]*+:[\t\n\x0B\f\r ]*+([^\;\"]*+)/s',
                $tag,
                $regs,
            ) === 1
        ) {
            return \trim($regs[1] ?? '');
        }
        return $default;
    }

    /**
     * Parse the content of a <style> element and append its rules to the
     * stylesheet of the SVG object.
     *
     * A selector that SelectorMatcher cannot evaluate is skipped, so it applies
     * to nothing rather than applying wrongly.
     *
     * @param int $soid SVG object ID.
     * @param string $css Raw content of the style element.
     */
    protected function addSVGStyleSheet(int $soid, string $css): void
    {
        if (!isset($this->svgobjs[$soid])) {
            return;
        }

        // Drop comments and CDATA wrappers.
        $nocomment = '';
        $pos = 0;
        while (($start = \strpos($css, '/*', $pos)) !== false && ($end = \strpos($css, '*/', $start + 2)) !== false) {
            $nocomment .= \substr($css, $pos, $start - $pos) . ' ';
            $pos = $end + 2;
        }

        $css = $nocomment . \substr($css, $pos);
        $css = \str_replace(['<![CDATA[', ']]>'], ' ', $css);

        $svgobj = &$this->getSVGObjRef($soid);
        foreach (\explode('}', $css) as $block) {
            $parts = \explode('{', $block, 2);
            if (!isset($parts[1])) {
                continue;
            }

            $decl = \trim($parts[1]);
            if ($decl === '') {
                continue;
            }

            foreach (\explode(',', $parts[0]) as $selector) {
                $selector = \trim(\preg_replace('/[\t\n\x0B\f\r ]+/', ' ', $selector) ?? '');
                if ($selector === '' || $selector[0] === '@') {
                    // An at-rule prelude is not a selector.
                    continue;
                }

                $compiled = SelectorMatcher::compile($selector);
                if ($compiled === null) {
                    continue;
                }

                $svgobj['cssrules'][] = [
                    'parts' => $compiled,
                    // The property matcher expects a leading separator.
                    'decl' => ';' . $decl,
                    'sortkey' => Specificity::fromSelector($selector)->toSortKey(\count($svgobj['cssrules'])),
                ];
            }
        }
    }

    /**
     * Record an element in the chain used to evaluate the stylesheet selectors.
     *
     * The chain is indexed by XML depth. Starting an element ends every element
     * below it, so the sibling lists of the deeper levels are cleared.
     *
     * @param int $soid SVG object ID.
     * @param string $name Element name.
     * @param TSVGAttributes $attr Element attributes.
     * @param int $depth XML depth of the element.
     */
    protected function pushSVGSelectorNode(int $soid, string $name, array $attr, int $depth): void
    {
        $svgobj = &$this->getSVGObjRef($soid);

        $classes = \preg_split('/[\t\n\x0B\f\r ]+/', \trim($attr['class'] ?? ''), -1, \PREG_SPLIT_NO_EMPTY);
        $level = \max(0, $depth - 1);

        foreach (\array_keys($svgobj['selchain']) as $deeper) {
            if ($deeper <= $level) {
                continue;
            }

            unset($svgobj['selchain'][$deeper]);
        }

        $prev = $svgobj['selchain'][$level]['prev'] ?? [];
        $node = [
            'name' => $name,
            'id' => $attr['id'] ?? '',
            'classes' => \is_array($classes) ? $classes : [],
            'attr' => $attr,
            'index' => \count($prev),
            'depth' => $level,
        ];

        $prev[] = $node;
        $svgobj['selchain'][$level] = [
            'node' => $node,
            'prev' => $prev,
        ];
    }

    /**
     * Return the element chain from the root to the element at a given depth.
     *
     * @param int $soid SVG object ID.
     * @param int $depth XML depth of the element.
     *
     * @return array<int, array{'node': TSelNode, 'prev': array<int, TSelNode>}>
     */
    protected function getSVGSelectorChain(int $soid, int $depth): array
    {
        $chain = [];
        $level = \max(0, $depth - 1);
        for ($idx = 0; $idx <= $level; $idx++) {
            if (!isset($this->svgobjs[$soid]['selchain'][$idx])) {
                return [];
            }

            $chain[] = $this->svgobjs[$soid]['selchain'][$idx];
        }

        return $chain;
    }

    /**
     * Return the declarations of the stylesheet rules matching an element,
     * ordered by specificity and then by source order.
     *
     * @param int $soid SVG object ID.
     * @param int $depth XML depth of the element.
     *
     * @return array<int, string> Declaration blocks, least specific first.
     */
    protected function getSVGMatchedRules(int $soid, int $depth): array
    {
        $rules = $this->svgobjs[$soid]['cssrules'] ?? [];
        if ($rules === []) {
            return [];
        }

        $chain = $this->getSVGSelectorChain($soid, $depth);
        if ($chain === []) {
            return [];
        }

        $matched = [];
        foreach ($rules as $rule) {
            if (!SelectorMatcher::matches($rule['parts'], $chain)) {
                continue;
            }

            $matched[$rule['sortkey']] = $rule['decl'];
        }

        \ksort($matched, \SORT_STRING);

        return \array_values($matched);
    }

    /**
     * Merge the inheritable presentation attributes and style declarations of an
     * element into the given style array.
     *
     * A declaration in the style attribute outranks the presentation attribute
     * for the same property (SVG 1.1 section 6.4).
     *
     * @param array<string, mixed> $style Style array updated in place.
     * @param TSVGAttributes $attr Element attributes.
     * @param string $styleTag Content of the style attribute, prefixed with ';'.
     */
    protected function mergeSVGInheritedStyle(array &$style, array $attr, string $styleTag): void
    {
        foreach (self::SVGINHPROP as $key) {
            if (isset($attr[$key]) && \is_string($attr[$key]) && $attr[$key] !== '') {
                $style[$key] = $attr[$key];
            }

            if ($styleTag === '') {
                continue;
            }

            $decl = $this->parseCSSAttrib($styleTag, $key);
            if ($decl !== '') {
                $style[$key] = $decl;
            }
        }
    }

    /**
     * Parse the SVG font style.
     *
     * @param TSVGStyle $svgstyle SVG style.
     * @param TSVGStyle $parent Parent SVG style.
     *
     * @return string the Raw PDF command to insert the font.
     *
     * @throws \Com\Tecnick\Pdf\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function parseSVGStyleFont(array &$svgstyle, array $parent = self::DEFSVGSTYLE): string
    {
        if ($svgstyle['font'] !== '') {
            // get font attributes from CSS style
            $font = $svgstyle['font'];
            $svgstyle['font-family'] = $this->parseCSSAttrib($font, 'font-family', $svgstyle['font-family']);
            $svgstyle['font-size-adjust'] = $this->parseCSSAttrib(
                $font,
                'font-size-adjust',
                $svgstyle['font-size-adjust'],
            );
            $svgstyle['font-size'] = $this->parseCSSAttrib($font, 'font-size', $svgstyle['font-size']);
            $svgstyle['font-stretch'] = $this->parseCSSAttrib($font, 'font-stretch', $svgstyle['font-stretch']);
            $svgstyle['font-style'] = $this->parseCSSAttrib($font, 'font-style', $svgstyle['font-style']);
            $svgstyle['font-variant'] = $this->parseCSSAttrib($font, 'font-variant', $svgstyle['font-variant']);
            $svgstyle['font-weight'] = $this->parseCSSAttrib($font, 'font-weight', $svgstyle['font-weight']);
            $svgstyle['letter-spacing'] = $this->parseCSSAttrib($font, 'letter-spacing', $svgstyle['letter-spacing']);
            $svgstyle['text-decoration'] = $this->parseCSSAttrib(
                $font,
                'text-decoration',
                $svgstyle['text-decoration'],
            );
        }

        if ($svgstyle['font-family'] === '') {
            $svgstyle['font-family'] = $parent['font-family'];
        } elseif ($this->font->hasCurrentFont()) {
            // Without a font on the stack there is no family to fall back to:
            // keep the requested one and let the insert() call below load it.
            $svgstyle['font-family'] = $this->font->getFontFamilyName($svgstyle['font-family']);
        }

        $svgstyle['letter-spacing-val'] = $this->getTALetterSpacing(
            $svgstyle['letter-spacing'],
            $parent['letter-spacing-val'],
        );
        $svgstyle['font-stretch-val'] = $this->getTAFontStretching(
            $svgstyle['font-stretch'],
            $parent['font-stretch-val'],
        );

        $ref = self::REFUNITVAL;
        $ref['parent'] = $parent['font-size-val'];
        $ref['font']['rootsize'] = $parent['font-size-val'];
        $ref['font']['size'] = $parent['font-size-val'];
        $ref['font']['xheight'] = $parent['font-size-val'] / 2;
        $ref['font']['zerowidth'] = $parent['font-size-val'] / 3;
        $svgstyle['font-size-val'] = $this->getFontValuePoints($svgstyle['font-size'], $ref);

        $svgstyle['font-mode'] = '';
        $svgstyle['font-mode'] .= $this->getTAFontWeight($svgstyle['font-weight']);
        $svgstyle['font-mode'] .= $this->getTAFontStyle($svgstyle['font-style']);
        $svgstyle['font-mode'] .= $this->getTAFontDecoration($svgstyle['text-decoration']);

        $fontmetric = $this->font->insert(
            $this->pon,
            $svgstyle['font-family'],
            $svgstyle['font-mode'],
            $svgstyle['font-size-val'],
        );

        return $fontmetric['out'];
    }

    /**
     * Parse the SVG stroke style.
     *
     * @param int $soid SVG object ID.
     * @param TSVGStyle $svgstyle SVG style.
     *
     * An unparseable stroke color leaves the shape unstroked.
     *
     * @return string the Raw PDF command to set the stroke.
     */
    protected function parseSVGStyleStroke(int $soid, array &$svgstyle): string
    {
        try {
            if ($svgstyle['stroke'] === '' || $svgstyle['stroke'] === 'none') {
                return '';
            }

            $strokestyle = $this->graph->getDefaultStyle();

            $col = $this->color->tryGetColorObj($svgstyle['stroke']);
            if ($col === null) {
                return '';
            }

            $out = '';
            $blendMode = $this->normalizeSVGBlendMode($svgstyle['mix-blend-mode']);
            $baseOpacity = $this->normalizeSVGAlphaValue($svgstyle['opacity']);
            $strokeOpacity = $this->normalizeSVGAlphaValue($svgstyle['stroke-opacity']);
            $strokeAlpha = $baseOpacity * $strokeOpacity;
            $rgba = $col->toRgbArray();
            $alpha = $rgba['alpha'] ?? null;
            if (\is_float($alpha) && $alpha < 1) {
                $strokeAlpha *= $this->normalizeSVGAlphaValue($alpha);
            }

            if (\abs($strokeAlpha - $baseOpacity) > self::SVGMINFLOATDIFF) {
                $out .= $this->getSVGExtGState($strokeAlpha, null, $blendMode);
            }

            if (!isset($this->svgobjs[$soid]['refunitval'])) {
                return '';
            }

            $strokestyle['lineWidth'] = $this->svgStrokeUnitToUnit($svgstyle['stroke-width'], $soid);

            $strokestyle['lineCap'] = $svgstyle['stroke-linecap'];
            $strokestyle['lineJoin'] = $svgstyle['stroke-linejoin'];
            // The miter limit is a ratio, with a legal minimum of 1.
            $strokestyle['miterLimit'] = \max(1.0, $this->normalizeSVGStyleFloatValue(
                $svgstyle['stroke-miterlimit'],
                4.0,
            ));
            if ($svgstyle['stroke-dasharray'] === '' || $svgstyle['stroke-dasharray'] === 'none') {
                $strokestyle['dashArray'] = [];
            } else {
                // Normalise each dash/gap token to user units so that values with
                // unit suffixes (px, pt, mm, %, …) produce correct dash lengths.
                $dashArray = [];
                $dashTokens = \preg_split(
                    '/[\t\n\x0B\f\r ,]+/',
                    \trim($svgstyle['stroke-dasharray']),
                    100,
                    \PREG_SPLIT_NO_EMPTY,
                );
                foreach (\is_array($dashTokens) ? $dashTokens : [] as $tok) {
                    $dashArray[] = $this->svgStrokeUnitToUnit($tok, $soid);
                }

                // An odd list is repeated to make the dash/gap pairs even.
                if ((\count($dashArray) % 2) === 1) {
                    $dashArray = \array_merge($dashArray, $dashArray);
                }

                $strokestyle['dashArray'] = $dashArray;
            }

            $strokestyle['dashPhase'] = $this->svgStrokeUnitToUnit($svgstyle['stroke-dashoffset'], $soid);
            $strokestyle['lineColor'] = $svgstyle['stroke'];
            unset($strokestyle['fillColor']);

            $out .= $this->graph->getStyleCmd($strokestyle);

            $objstyle = 'D';
            if (!\str_contains($svgstyle['objstyle'], $objstyle)) {
                $svgstyle['objstyle'] .= $objstyle;
            }

            return $out;
        } catch (\Com\Tecnick\Pdf\Exception) {
            return '';
        }
    }

    /**
     * Parse the SVG opacity, color and text-color styles.
     *
     * @param TSVGStyle $svgstyle SVG style.
     *
     * @return string the Raw PDF command to set the stroke.
     */
    protected function parseSVGStyleColor(array &$svgstyle): string
    {
        $out = '';
        $blendMode = $this->normalizeSVGBlendMode($svgstyle['mix-blend-mode']);

        if ($this->isTransparencyAllowed() && ($svgstyle['opacity'] < 1 || $blendMode !== 'Normal')) {
            $out .= $this->graph->getAlpha($svgstyle['opacity'], $blendMode);
        }

        if ($svgstyle['color'] !== '') {
            $this->graph->add(['fillColor' => $svgstyle['color']], true);
        }

        if ($svgstyle['text-color'] !== '') {
            $out .= $this->color->getPdfFillColor($svgstyle['text-color']);
        }

        return $out;
    }

    /**
     * Parse an SVG glyph-orientation angle value.
     *
     * Accepts bare numbers (degrees) and explicit `deg`, `rad`, `grad` units.
     *
     * @param string $value Raw CSS value.
     * @param float $default Default angle in degrees when parsing fails.
     *
     * @return float Angle in degrees.
     */
    protected function parseSVGGlyphOrientationAngle(string $value, float $default): float
    {
        $val = \trim(\strtolower($value));
        if ($val === '') {
            return $default;
        }

        $regs = [];
        if (!\preg_match('/^([-+]?\d*\.?\d+)(deg|rad|grad)?$/', $val, $regs)) {
            return $default;
        }

        $angStr = $regs[1] ?? '';
        if (!\is_numeric($angStr)) {
            return $default;
        }

        $ang = (float) $angStr;
        $unit = $regs[2] ?? 'deg';

        return match ($unit) {
            'rad' => \rad2deg($ang),
            'grad' => $ang * 0.9,
            default => $ang,
        };
    }

    /**
     * Resolve text rotation implied by writing-mode and glyph-orientation.
     *
     * @param TSVGStyle $svgstyle SVG style.
     * @param bool $isVertical True when writing-mode is vertical.
     *
     * @return float Rotation in degrees.
     */
    protected function getSVGGlyphOrientationRotation(array $svgstyle, bool $isVertical): float
    {
        if ($isVertical) {
            // Vertical writing stacks glyphs and rotates them 90°.
            $default = 90.0;
            $gvert = \strtolower($svgstyle['glyph-orientation-vertical']);
            if ($gvert === 'auto') {
                return $default;
            }

            return $this->parseSVGGlyphOrientationAngle($gvert, $default);
        }

        $default = 0.0;
        $ghorz = \strtolower($svgstyle['glyph-orientation-horizontal']);
        if ($ghorz === 'auto') {
            return $default;
        }

        return $this->parseSVGGlyphOrientationAngle($ghorz, $default);
    }

    /**
     * Map SVG rendering-hint properties to PDF rendering-intent operators.
     *
     * The SVG `color-rendering`, `image-rendering`, `shape-rendering` and
     * `text-rendering` hints map onto the PDF /ri operator:
     *
     *  - `optimizeQuality`  / `crispEdges`     → /RelativeColorimetric (default)
     *  - `optimizeSpeed`    / `pixelated`      → /AbsoluteColorimetric
     *  - `auto`             (any)              → no operator emitted
     *
     * The `color-interpolation` and `color-interpolation-filters` values
     * (`sRGB`, `linearRGB`) are accepted and not forwarded.
     *
     * @param TSVGStyle $svgstyle SVG style.
     *
     * @return string Raw PDF command or empty string.
     */
    protected function parseSVGStyleRenderingHints(array $svgstyle): string
    {
        // Collect the most-demanding rendering hint across the four properties.
        $hints = [
            $svgstyle['color-rendering'],
            $svgstyle['image-rendering'],
            $svgstyle['shape-rendering'],
            $svgstyle['text-rendering'],
        ];

        $intent = '';
        foreach ($hints as $h) {
            switch (\strtolower($h)) {
                case 'optimizequality':
                case 'crispedges':
                case 'geometricprecision':
                    // Quality-first hints → RelativeColorimetric (PDF default, but
                    // emit explicitly so the value is recorded in the content stream).
                    if ($intent === '') {
                        $intent = 'RelativeColorimetric';
                    }

                    break;
                case 'optimizespeed':
                case 'pixelated':
                    // Speed-first hints → AbsoluteColorimetric.
                    $intent = 'AbsoluteColorimetric';
                    break;
            }
        }

        if ($intent === '') {
            return '';
        }

        return '/' . $intent . ' ri' . "\n";
    }

    /**
     * Normalize scalar-like values into strict booleans.
     */
    protected function normalizeSVGBoolLike(mixed $value): bool
    {
        if (\is_bool($value)) {
            return $value;
        }

        if (\is_int($value) || \is_float($value)) {
            return (float) $value !== 0.0;
        }

        if (\is_string($value)) {
            return \in_array(\strtolower(\trim($value)), ['1', 'true', 'yes', 'on'], true);
        }

        return false;
    }

    /**
     * Parse the SVG style.
     *
     * @param \XMLParser $parser The XML parser.
     * @param int $soid SVG object ID.
     * @param TSVGStyle $svgstyle SVG style.
     * @param TSVGStyle $prev_svgstyle Previous SVG style.
     * @param float $posx X position in user units.
     * @param float $posy Y position in user units.
     * @param float $width Width in user units.
     * @param float $height Height in user units.
     * @param string $objstyle Style to return.
     * @param string $clip_fnc Optional clipping function name.
     * @param array<mixed> $clip_par Optional clipping function parameters.
     *
     * @return string the object style.
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Exception
     * @throws \Com\Tecnick\Pdf\Graph\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Graph\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     */
    protected function parseSVGStyle(
        \XMLParser $parser,
        int $soid,
        array $svgstyle,
        array $prev_svgstyle,
        float $posx = 0,
        float $posy = 0,
        float $width = 1,
        float $height = 1,
        string &$objstyle = '',
        string $clip_fnc = '',
        array $clip_par = [],
    ): string {
        try {
            $svgobj = $this->svgobjs[$soid] ?? null;
            if ($svgobj === null) {
                return '';
            }

            $gradients = $svgobj['gradients'];

            $svgstyle['opacity'] = $this->normalizeSVGAlphaValue($svgstyle['opacity']);
            if ($svgstyle['opacity'] <= 0.0) {
                return '';
            }

            $out = '';
            $clipref = $this->getSVGClipPathRef($svgstyle['clip-path']);
            if ($clipref !== '') {
                if (isset($svgobj['clippaths'][$clipref])) {
                    $out .= $this->parseSVGStyleClipPath($parser, $soid, $svgobj['clippaths'][$clipref]);
                } else {
                    $this->addWarning(
                        'SVG: the clip-path reference "#'
                        . $clipref
                        . '" does not resolve to a clipPath element;'
                        . ' the element is painted unclipped',
                    );
                }
            }

            $out .= $this->parseSVGStyleColor($svgstyle);
            $out .= $this->parseSVGStyleMask($soid, $svgstyle);
            $out .= $this->parseSVGStyleClip($svgstyle, $posx, $posy, $width, $height);
            $out .= $this->parseSVGStyleFill(
                $soid,
                $svgstyle,
                $gradients,
                $posx,
                $posy,
                $width,
                $height,
                $clip_fnc,
                $clip_par,
            );
            $out .= $this->parseSVGStyleStroke($soid, $svgstyle);
            // The font metrics are resolved for every element because the style
            // cascades, but only a text-content element paints with them.
            $fontout = $this->parseSVGStyleFont($svgstyle, $prev_svgstyle);
            if ((int) $svgobj['textdepth'] > 0) {
                $out .= $fontout;
            }
            $out .= $this->parseSVGStyleRenderingHints($svgstyle);

            $objstyle = $svgstyle['objstyle'];

            return $out;
        } catch (\Com\Tecnick\Pdf\Page\Exception|\Com\Tecnick\Unicode\Exception) {
            return '';
        }
    }
}
