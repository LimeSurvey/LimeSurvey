<?php

declare(strict_types=1);

/**
 * StyleBox.php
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

use Com\Tecnick\Pdf\AsciiPattern;
use Com\Tecnick\Pdf\Exception as PdfException;

/**
 * Com\Tecnick\Pdf\HTML\StyleBox
 *
 * CSS style attribute parsing: background, size, alignment, box, border, table and
 * page break properties.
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
 * @phpstan-import-type THTMLTableCellContext from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLAttrib from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLDOMNode from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type BorderStyle from \Com\Tecnick\Pdf\CSS
 * @phpstan-import-type BorderStyleOpt from \Com\Tecnick\Pdf\CSS
 * @phpstan-import-type TRefUnitValues from \Com\Tecnick\Pdf\Base
 * @phpstan-import-type THTMLBorderRadius from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLRadiusCorner from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLRadiusLength from \Com\Tecnick\Pdf\HTML
 */
trait StyleBox
{
    /**
     * Return the background color inherited from the parent node, or null when it has none.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function getHTMLInheritedBackgroundColor(array &$dom, int $parentkey): ?string
    {
        if (
            isset($dom[$parentkey]['bgcolor'])
            && $dom[$parentkey]['bgcolor'] !== ''
            && \is_string($dom[$parentkey]['bgcolor'])
        ) {
            return $dom[$parentkey]['bgcolor'];
        }

        if (
            isset($dom[$parentkey]['style']['background-color'])
            && $dom[$parentkey]['style']['background-color'] !== ''
        ) {
            $parentBgColor = \trim($dom[$parentkey]['style']['background-color']);
            return \strtolower($parentBgColor) !== 'inherit' ? $this->getCSSColor($parentBgColor) : null;
        }

        if (isset($dom[$parentkey]['style']['background']) && $dom[$parentkey]['style']['background'] !== '') {
            $parentBackground = \trim($dom[$parentkey]['style']['background']);
            if (\strtolower($parentBackground) !== 'inherit') {
                return $this->getHTMLBackgroundShorthandColor($parentBackground);
            }
        }

        return null;
    }

    /**
     * Parse background and background-color style properties.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function parseHTMLStyleBackgroundProperty(array &$dom, int $key, int $parentkey): void
    {
        $keyStyle = isset($dom[$key]['style']) ? $dom[$key]['style'] : [];
        $hasBackgroundColor = isset($keyStyle['background-color']) && $keyStyle['background-color'] !== '';
        $hasBackground = isset($keyStyle['background']) && $keyStyle['background'] !== '';
        $resolvedBg = null;

        $prefBgColor = true;
        if ($hasBackgroundColor && $hasBackground) {
            $lastBgProp = $this->getLastHTMLStyleDeclarationProperty($dom, $key, ['background-color', 'background']);
            if ($lastBgProp === 'background') {
                $prefBgColor = false;
            }
        }

        if ($hasBackgroundColor && (!$hasBackground || $prefBgColor)) {
            $backgroundColor = \trim($keyStyle['background-color']);
            if (\strtolower($backgroundColor) === 'inherit') {
                $resolvedBg = $this->getHTMLInheritedBackgroundColor($dom, $parentkey);
            } else {
                $resolvedBg = $this->getCSSColor($backgroundColor);
            }
        } elseif ($hasBackground) {
            $backgroundRaw = $keyStyle['background'];
            $background = \trim($backgroundRaw);
            if (\strtolower($background) === 'inherit') {
                $resolvedBg = $this->getHTMLInheritedBackgroundColor($dom, $parentkey);
            } else {
                $resolvedBg = $this->getHTMLBackgroundShorthandColor($background);
            }
        }

        if (\is_string($resolvedBg)) {
            $dom[$key]['bgcolor'] = $resolvedBg;
        }
    }

    /**
     * Return the last declared property from the requested list in the element inline style string.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param array<int, string> $properties
     */
    protected function getLastHTMLStyleDeclarationProperty(array &$dom, int $key, array $properties): string
    {
        if (!isset($dom[$key]['attribute']['style']) || $dom[$key]['attribute']['style'] === '' || $properties === []) {
            return '';
        }

        if (!\is_string($dom[$key]['attribute']['style'])) {
            return '';
        }

        $quoted = [];
        foreach ($properties as $property) {
            $quoted[] = \preg_quote(\strtolower($property), '/');
        }

        $pattern = '/(?:^|;)[\t\n\x0B\f\r ]*(' . \implode('|', $quoted) . ')[\t\n\x0B\f\r ]*:/';
        $matches = [];
        \preg_match_all($pattern, \strtolower($dom[$key]['attribute']['style']), $matches, PREG_OFFSET_CAPTURE);

        $lastProperty = '';
        $lastOffset = -1;
        foreach ($matches[1] ?? [] as $entry) {
            $prop = $entry[0];
            $offset = (int) $entry[1];
            if ($offset >= $lastOffset) {
                $lastOffset = $offset;
                $lastProperty = $prop;
            }
        }

        return $lastProperty;
    }

    /**
     * Parse text-decoration style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function parseHTMLStyleTextDecorationProperty(array &$dom, int $key, int $parentkey): void
    {
        $node = $this->getHTMLDOMNode($dom, $key);
        if ($node === null) {
            return;
        }

        $fontstyle = $node['fontstyle'];
        $tagname = $node['value'];
        unset($node);
        if (isset($dom[$key]['style']['text-decoration']) && $dom[$key]['style']['text-decoration'] !== '') {
            $fontStyleNoDecor = \str_replace(['U', 'D', 'O'], '', $fontstyle);
            $decorations = '';
            $textDecoration = \strtolower(\trim($dom[$key]['style']['text-decoration']));

            if ($textDecoration === 'inherit') {
                $parentNode = $this->getHTMLDOMNode($dom, $parentkey);
                $parentStyle = \is_array($parentNode) ? $parentNode['fontstyle'] : '';
                foreach (['U', 'D', 'O'] as $flag) {
                    if (!\str_contains($parentStyle, $flag)) {
                        continue;
                    }

                    $decorations .= $flag;
                }
            } elseif ($textDecoration !== 'none') {
                $decors = \explode(' ', $textDecoration);
                foreach ($decors as $dec) {
                    $dec = \trim($dec);
                    if ($dec === '') {
                        continue;
                    }

                    $flag = match ($dec[0]) {
                        'u' => 'U',
                        'l' => 'D',
                        'o' => 'O',
                        default => '',
                    };
                    if ($flag !== '' && !\str_contains($decorations, $flag)) {
                        $decorations .= $flag;
                    }
                }
            }

            $dom[$key]['fontstyle'] = $fontStyleNoDecor . $decorations;
        } elseif ($tagname === 'a') {
            $dom[$key]['fontstyle'] = $fontstyle . 'U';
        }
    }

    /**
     * Parse the width or height style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param 'height'|'width' $axis Property name.
     *
     * @throws PdfException
     */
    protected function parseHTMLStyleSizeProperty(array &$dom, int $key, int $parentkey, string $axis): void
    {
        if (!isset($dom[$key]['style'][$axis]) || $dom[$key]['style'][$axis] === '') {
            return;
        }

        $size = \trim($dom[$key]['style'][$axis]);
        if (\strtolower($size) === 'inherit') {
            $parentValue = $dom[$parentkey][$axis] ?? null;
            if (\is_numeric($parentValue)) {
                $dom[$key][$axis] = $parentValue;
            } elseif (isset($dom[$parentkey]['style'][$axis]) && $dom[$parentkey]['style'][$axis] !== '') {
                $parentSize = \trim($dom[$parentkey]['style'][$axis]);
                if (\strtolower($parentSize) !== 'inherit') {
                    $ref = $this->getHTMLNodeUnitRef($dom, $parentkey);
                    $dom[$key][$axis] = $this->toUnit($this->getUnitValuePoints($parentSize, $ref));
                }
            }
        } elseif (\strtolower($size) === 'auto') {
            $dom[$key][$axis] = 0.0;
        } else {
            $ref = $this->getHTMLNodeUnitRef($dom, $key);
            $dom[$key][$axis] = $this->toUnit($this->getUnitValuePoints($size, $ref));
        }
    }

    /**
     * Parse the min-/max-width or min-/max-height style properties.
     *
     * Conservative policy: clamp only when the width or height is explicitly
     * specified (or inherited) in the same declaration set.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param 'height'|'width' $axis Property name.
     *
     * @throws PdfException
     */
    protected function parseHTMLStyleMinMaxSizeProperties(array &$dom, int $key, string $axis): void
    {
        if (!isset($dom[$key]['style'][$axis]) || $dom[$key]['style'][$axis] === '') {
            return;
        }

        $min = null;
        $max = null;
        $ref = $this->getHTMLNodeUnitRef($dom, $key);

        $minValue = $dom[$key]['style']['min-' . $axis] ?? '';
        if ($minValue !== '') {
            $min = $this->getHTMLStyleLengthValue($minValue, $ref);
        }

        $maxValue = $dom[$key]['style']['max-' . $axis] ?? '';
        if ($maxValue !== '') {
            $maxRaw = \strtolower(\trim($maxValue));
            if ($maxRaw !== 'none') {
                $max = $this->getHTMLStyleLengthValue($maxValue, $ref);
            }
        }

        if ($min === null && $max === null) {
            return;
        }

        $node = $this->getHTMLDOMNode($dom, $key);
        if ($node === null) {
            return;
        }

        $size = $axis === 'width' ? $node['width'] : $node['height'];
        unset($node);
        if ($min !== null && $max !== null && $max < $min) {
            $max = $min;
        }
        if ($min !== null && $size < $min) {
            $size = $min;
        }
        if ($max !== null && $size > $max) {
            $size = $max;
        }

        $dom[$key][$axis] = $size;
    }

    /**
     * Parse overflow style properties and map to the engine clipping flag.
     *
     * Conservative policy: support visible/hidden/inherit using a single clip flag.
     * Axis-specific declarations override the shorthand when present.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function parseHTMLStyleOverflowProperty(array &$dom, int $key, int $parentkey): void
    {
        $hasOverflow = isset($dom[$key]['style']['overflow']) && $dom[$key]['style']['overflow'] !== '';
        $hasOverflowX = isset($dom[$key]['style']['overflow-x']) && $dom[$key]['style']['overflow-x'] !== '';
        $hasOverflowY = isset($dom[$key]['style']['overflow-y']) && $dom[$key]['style']['overflow-y'] !== '';
        if (!$hasOverflow && !$hasOverflowX && !$hasOverflowY) {
            return;
        }

        $clip = null;
        if ($hasOverflow) {
            $value = \strtolower(\trim($dom[$key]['style']['overflow']));
            $clip = $this->resolveHTMLOverflowValueToClip($dom, $parentkey, $value);
        }

        foreach (['overflow-x', 'overflow-y'] as $axisProp) {
            if (!isset($dom[$key]['style'][$axisProp]) || $dom[$key]['style'][$axisProp] === '') {
                continue;
            }

            $axisValue = \strtolower(\trim($dom[$key]['style'][$axisProp]));
            $axisClip = $this->resolveHTMLOverflowValueToClip($dom, $parentkey, $axisValue);
            if ($axisClip === null) {
                continue;
            }

            if ($axisClip) {
                $clip = true;
            } elseif ($clip === null) {
                $clip = false;
            }
        }

        if ($clip !== null) {
            $dom[$key]['clip'] = $clip;
        }
    }

    /**
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function resolveHTMLOverflowValueToClip(array &$dom, int $parentkey, string $value): ?bool
    {
        return match ($value) {
            'hidden' => true,
            'visible' => false,
            'inherit' => $dom[$parentkey]['clip'] ?? false,
            default => null,
        };
    }

    /**
     * Convert a CSS length-like token to user units for box constraints.
     *
     * @param ?TRefUnitValues $ref Reference values in internal points.
     *
     * @throws PdfException
     */
    protected function getHTMLStyleLengthValue(string $value, ?array $ref = null): ?float
    {
        $value = \trim($value);
        $normalized = \strtolower($value);
        if ($normalized === '' || $normalized === 'auto' || $normalized === 'none') {
            return null;
        }

        return $this->toUnit($this->getUnitValuePoints($value, $ref ?? self::REFUNITVAL));
    }

    /**
     * Parse text-align style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function parseHTMLStyleTextAlignProperty(array &$dom, int $key, int $parentkey): void
    {
        if (!isset($dom[$key]['style']['text-align']) || $dom[$key]['style']['text-align'] === '') {
            return;
        }

        $textAlign = \strtolower(\trim($dom[$key]['style']['text-align']));
        if ($textAlign === 'inherit') {
            if (
                isset($dom[$parentkey]['align'])
                && $dom[$parentkey]['align'] !== ''
                && \is_string($dom[$parentkey]['align'])
            ) {
                $dom[$key]['align'] = \strtoupper(\trim($dom[$parentkey]['align']));
            } elseif (
                isset($dom[$parentkey]['style']['text-align'])
                && $dom[$parentkey]['style']['text-align'] !== ''
            ) {
                $parentTextAlign = \strtolower(\trim($dom[$parentkey]['style']['text-align']));
                if ($parentTextAlign === 'left') {
                    $dom[$key]['align'] = 'L';
                } elseif ($parentTextAlign === 'right') {
                    $dom[$key]['align'] = 'R';
                } elseif ($parentTextAlign === 'center') {
                    $dom[$key]['align'] = 'C';
                } elseif ($parentTextAlign === 'justify') {
                    $dom[$key]['align'] = 'J';
                }
            }
        } elseif ($textAlign === 'left') {
            $dom[$key]['align'] = 'L';
        } elseif ($textAlign === 'right') {
            $dom[$key]['align'] = 'R';
        } elseif ($textAlign === 'center') {
            $dom[$key]['align'] = 'C';
        } elseif ($textAlign === 'justify') {
            $dom[$key]['align'] = 'J';
        }
    }

    /**
     * Parse vertical-align style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function parseHTMLStyleVerticalAlignProperty(array &$dom, int $key, int $parentkey): void
    {
        if (!isset($dom[$key]['style']['vertical-align']) || $dom[$key]['style']['vertical-align'] === '') {
            return;
        }

        $parentNode = $this->getHTMLDOMNode($dom, $parentkey);
        $valign = \strtolower(\trim($dom[$key]['style']['vertical-align']));
        if ($valign === 'inherit') {
            if (\is_array($parentNode) && $parentNode['valign'] !== '') {
                $dom[$key]['valign'] = \strtolower(\trim($parentNode['valign']));
            } elseif (
                \is_array($parentNode)
                && isset($parentNode['style']['vertical-align'])
                && $parentNode['style']['vertical-align'] !== ''
            ) {
                $parentValign = \strtolower(\trim($parentNode['style']['vertical-align']));
                if (\in_array($parentValign, ['top', 'middle', 'bottom'], true)) {
                    $dom[$key]['valign'] = $parentValign;
                }
            }
        } elseif (\in_array($valign, ['top', 'middle', 'bottom'], true)) {
            $dom[$key]['valign'] = $valign;
        }
    }

    /**
     * Parse the padding or margin shorthand property.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param 'margin'|'padding' $box Property name.
     *
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws PdfException
     */
    protected function parseHTMLStyleBoxProperty(array &$dom, int $key, int $parentkey, string $box): void
    {
        $value = $dom[$key]['style'][$box] ?? '';
        if ($value === '') {
            $dom[$key][$box] = self::ZEROCELLBOUND;
            return;
        }

        $parentNode = $this->getHTMLDOMNode($dom, $parentkey);
        $value = \trim($value);
        if (\strtolower($value) === 'inherit') {
            if (!\is_array($parentNode)) {
                $dom[$key][$box] = self::ZEROCELLBOUND;
            } else {
                $dom[$key][$box] = $box === 'padding' ? $parentNode['padding'] : $parentNode['margin'];
            }
        } elseif (\preg_match('/^0(?:[A-Za-z%]+)?$/', $value) === 1) {
            $dom[$key][$box] = self::ZEROCELLBOUND;
        } elseif ($box === 'padding') {
            $dom[$key][$box] = $this->getCSSPadding($value, 0.0, $this->getHTMLNodeUnitRef($dom, $key));
        } else {
            $dom[$key][$box] = $this->getCSSMargin($value, 0.0, $this->getHTMLNodeUnitRef($dom, $key));
        }
    }

    /**
     * Parse one padding/margin side override property.
     *
     * @param array<int, THTMLDOMNode> $dom
     *
     * @throws PdfException
     */
    protected function parseHTMLStyleBoxSideOverrideProperty(
        array &$dom,
        int $key,
        int $parentkey,
        string $box,
        string $prop,
        string $side,
    ): void {
        if (!\is_array($dom[$key] ?? null) || !isset($dom[$key]['style'][$prop]) || $dom[$key]['style'][$prop] === '') {
            return;
        }

        $node = &$dom[$key];
        $nodeBox = isset($node[$box]) && \is_array($node[$box]) ? $node[$box] : [];
        $pvalue = \trim($dom[$key]['style'][$prop]);
        $pvalueLower = \strtolower($pvalue);
        if ($pvalueLower === 'inherit') {
            $parentNode = $dom[$parentkey] ?? [];
            $parentBox = isset($parentNode[$box]) && \is_array($parentNode[$box]) ? $parentNode[$box] : [];
            foreach ($parentBox as $parentSide => $parentSideValue) {
                if ((string) $parentSide !== $side) {
                    continue;
                }

                $nodeBox[$side] = $parentSideValue;
                $node[$box] = $nodeBox;
                break;
            }

            return;
        }

        if ($pvalueLower === 'auto') {
            return;
        }

        if (\preg_match('/^0(?:[A-Za-z%]+)?$/', $pvalue) === 1) {
            $nodeBox[$side] = 0.0;
            $node[$box] = $nodeBox;
            return;
        }

        $nodeBox[$side] = $this->toUnit($this->getUnitValuePoints($pvalue, $this->getHTMLNodeUnitRef($dom, $key)));
        $node[$box] = $nodeBox;
    }

    /**
     * Parse border style properties and side-level overrides.
     *
     * @param array<int, THTMLDOMNode> $dom
     *
     * @throws PdfException
     */
    protected function parseHTMLStyleBorderProperties(array &$dom, int $key, int $parentkey): void
    {
        if (!isset($dom[$key]['border']['LTRB'])) {
            // The border attribute is the base the CSS border properties apply to.
            $attrBorder = $this->getHTMLBorderAttributeStyle($dom, $key);
            if ($attrBorder !== null) {
                $dom[$key]['border']['LTRB'] = $attrBorder;
            }
        }

        $this->parseHTMLStyleBorderShorthandProperty($dom, $key, $parentkey);
        $ctx = $this->getHTMLBorderParentContext($dom, $parentkey);
        $brdr = $this->getHTMLDefaultBorderSides($this->getHTMLBorderCurrentColor($dom, $key));
        $activeColor = $this->isActiveHTMLStyleBorderLonghand($dom, $key, 'border-color');
        $activeWidth = $this->isActiveHTMLStyleBorderLonghand($dom, $key, 'border-width');
        $activeStyle = $this->isActiveHTMLStyleBorderLonghand($dom, $key, 'border-style');
        $globalOverrides = $activeColor || $activeWidth || $activeStyle;
        if ($globalOverrides) {
            // Longhand overrides (border-width/style/color) cascade on top of
            // the element's own border shorthand.
            $this->seedHTMLBorderSidesFromShorthand($dom, $key, $brdr);
        }

        if ($activeColor) {
            $this->parseHTMLStyleBorderColorProperty($dom, $key, $brdr, $ctx['parentBorder'], $ctx['parentLTRB']);
        }

        if ($activeWidth) {
            $this->parseHTMLStyleBorderWidthProperty($dom, $key, $brdr, $ctx['parentBorder'], $ctx['parentLTRB']);
        }

        if ($activeStyle) {
            $this->parseHTMLStyleBorderStyleProperty($dom, $key, $brdr, $ctx['parentBorder'], $ctx['parentLTRB']);
        }

        $cellside = [
            'L' => 'left',
            'R' => 'right',
            'T' => 'top',
            'B' => 'bottom',
        ];
        $ref = $this->getHTMLNodeUnitRef($dom, $key);
        $this->parseHTMLStyleBorderSideProperties(
            $dom,
            $key,
            $parentkey,
            $brdr,
            $ctx['parentBorder'],
            $ctx['parentLTRB'],
            $cellside,
            $ref,
            $globalOverrides,
        );
    }

    /**
     * Check whether a border longhand property (border-width/style/color) is
     * declared and not overridden by a later border shorthand declaration.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function isActiveHTMLStyleBorderLonghand(array &$dom, int $key, string $property): bool
    {
        if (!isset($dom[$key]['style'][$property]) || $dom[$key]['style'][$property] === '') {
            return false;
        }

        $lastProperty = $this->getLastHTMLStyleDeclarationProperty($dom, $key, ['border', $property]);
        if ($lastProperty === '') {
            // Declaration order is unknown: apply the longhand on top of the
            // border shorthand.
            return true;
        }

        return $lastProperty === $property;
    }

    /**
     * Seed all per-side working styles from the element's own border
     * shorthand so longhand overrides cascade on top of it.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param array<string, BorderStyleOpt> $brdr
     */
    protected function seedHTMLBorderSidesFromShorthand(array &$dom, int $key, array &$brdr): void
    {
        $keyBorderLTRB = isset($dom[$key]['border']['LTRB']) ? $dom[$key]['border']['LTRB'] : [];
        if ($keyBorderLTRB === []) {
            return;
        }

        foreach (\array_keys($brdr) as $bsk) {
            if (isset($keyBorderLTRB['lineWidth'])) {
                $brdr[$bsk]['lineWidth'] = $keyBorderLTRB['lineWidth'];
            }

            if (isset($keyBorderLTRB['cssBorderStyle'])) {
                $sideBorder = $brdr[$bsk] ?? null;
                $sideStyle = \is_array($sideBorder) ? $sideBorder : [];
                $brdr[$bsk] = $this->applyCSSBorderStyleKeyword($sideStyle, $keyBorderLTRB['cssBorderStyle']);
            }

            if (isset($keyBorderLTRB['lineColor'])) {
                $brdr[$bsk]['lineColor'] = $keyBorderLTRB['lineColor'];
            }
        }
    }

    /**
     * Parse border shorthand style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     *
     * @throws PdfException
     */
    protected function parseHTMLStyleBorderShorthandProperty(array &$dom, int $key, int $parentkey): void
    {
        if (!isset($dom[$key]['style']['border']) || $dom[$key]['style']['border'] === '') {
            return;
        }

        $border = \trim($dom[$key]['style']['border']);
        if (\strtolower($border) === 'inherit') {
            $parentNode = $this->getHTMLDOMNode($dom, $parentkey);
            if (\is_array($parentNode)) {
                $dom[$key]['border'] = $parentNode['border'];
            }
        } else {
            $dom[$key]['border']['LTRB'] = $this->getHTMLBorderStyle($border, $this->getHTMLBorderCurrentColor(
                $dom,
                $key,
            ));
        }
    }

    /**
     * Return the border style of a CSS border shorthand value, cached per DOM build.
     *
     * @param string $border Trimmed border shorthand value.
     * @param string $color Current text color.
     *
     * @return BorderStyle
     *
     * @throws PdfException
     */
    protected function getHTMLBorderStyle(string $border, string $color): array
    {
        if ($this->htmlDOMBorderStyles === null) {
            return $this->getCSSBorderStyle($border, $color);
        }

        $ckey = $color . "\n" . $border;
        $this->htmlDOMBorderStyles[$ckey] ??= $this->getCSSBorderStyle($border, $color);

        return $this->htmlDOMBorderStyles[$ckey];
    }

    /**
     * Build parent border context used for inherit fallbacks.
     *
     * @param array<int, THTMLDOMNode> $dom
     *
     * @return array{parentBorder: array<string, BorderStyleOpt>, parentLTRB: BorderStyleOpt}
     */
    protected function getHTMLBorderParentContext(array &$dom, int $parentkey): array
    {
        /** @var array<string, BorderStyleOpt> $parentBorder */
        $parentBorder = isset($dom[$parentkey]['border']) ? $dom[$parentkey]['border'] : [];
        $parentLTRB = isset($parentBorder['LTRB']) ? $parentBorder['LTRB'] : [];

        return [
            'parentBorder' => $parentBorder,
            'parentLTRB' => $parentLTRB,
        ];
    }

    /**
     * Get the border style map of all sides with the CSS initial values: style none,
     * medium width and the current color.
     *
     * @param string $currentColor Current text color.
     *
     * @return array<string, BorderStyle>
     *
     * @throws PdfException
     */
    protected function getHTMLDefaultBorderSides(string $currentColor): array
    {
        $side = $this->getCSSDefaultBorderStyle();
        $side['lineWidth'] = $this->getCSSBorderWidth('medium');
        $side['lineColor'] = $currentColor;
        $side['cssBorderStyle'] = 'none';

        return [
            'L' => $side,
            'R' => $side,
            'T' => $side,
            'B' => $side,
        ];
    }

    /**
     * Returns the current color of an element for its borders: the color attribute,
     * else the computed text color, else black.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function getHTMLBorderCurrentColor(array &$dom, int $key): string
    {
        $attr = $dom[$key]['attribute']['color'] ?? '';
        if (\is_string($attr) && $attr !== '') {
            $color = $this->getCSSColor($attr);
            if ($color !== '') {
                return $color;
            }
        }

        $fgcolor = $dom[$key]['fgcolor'] ?? '';

        return $fgcolor !== '' ? $fgcolor : 'black';
    }

    /**
     * Expand CSS border quad-value syntax to explicit T/R/B/L values.
     *
     * @return array{T: string, R: string, B: string, L: string}|array{}
     */
    protected function expandHTMLBorderQuadValues(string $value): array
    {
        $tokens = \preg_split('/[\t\n\x0B\f\r ]+/', \trim($value));
        if ($tokens === false || $tokens === []) {
            return [];
        }

        $tokens = \array_values($tokens);

        $count = \count($tokens);
        if ($count === 1) {
            $t0 = $tokens[0];
            return [
                'T' => $t0,
                'R' => $t0,
                'B' => $t0,
                'L' => $t0,
            ];
        }

        if ($count === 2) {
            $t0 = $tokens[0];
            $t1 = $tokens[1] ?? '';
            return [
                'T' => $t0,
                'R' => $t1,
                'B' => $t0,
                'L' => $t1,
            ];
        }

        if ($count === 3) {
            $t0 = $tokens[0];
            $t1 = $tokens[1] ?? '';
            $t2 = $tokens[2] ?? '';
            return [
                'T' => $t0,
                'R' => $t1,
                'B' => $t2,
                'L' => $t1,
            ];
        }

        $t0 = $tokens[0];
        $t1 = $tokens[1] ?? '';
        $t2 = $tokens[2] ?? '';
        $t3 = $tokens[3] ?? '';
        return [
            'T' => $t0,
            'R' => $t1,
            'B' => $t2,
            'L' => $t3,
        ];
    }

    /**
     * Parse border-color style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param array<string, BorderStyleOpt> $brdr
     * @param array<string, BorderStyleOpt> $parentBorder
     * @param BorderStyleOpt $parentLTRB
     */
    protected function parseHTMLStyleBorderColorProperty(
        array &$dom,
        int $key,
        array &$brdr,
        array $parentBorder,
        array $parentLTRB,
    ): void {
        if (!isset($dom[$key]['style']['border-color']) || $dom[$key]['style']['border-color'] === '') {
            return;
        }

        $borderColor = \trim($dom[$key]['style']['border-color']);
        if (\strtolower($borderColor) === 'inherit') {
            foreach (['L', 'R', 'T', 'B'] as $bkey) {
                if (isset($parentBorder[$bkey]['lineColor'])) {
                    $brdr[$bkey]['lineColor'] = $parentBorder[$bkey]['lineColor'];
                } elseif (isset($parentLTRB['lineColor'])) {
                    $brdr[$bkey]['lineColor'] = $parentLTRB['lineColor'];
                }
            }
        } else {
            $colors = $this->expandHTMLBorderQuadValues($borderColor);
            $current = $this->getHTMLBorderCurrentColor($dom, $key);
            foreach ($colors as $bkey => $color) {
                $brdr[$bkey]['lineColor'] = $this->getCSSBorderColor(
                    $color,
                    $current,
                    $brdr[$bkey]['lineColor'] ?? $current,
                );
            }
        }
    }

    /**
     * Parse border-width style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param array<string, BorderStyleOpt> $brdr
     * @param array<string, BorderStyleOpt> $parentBorder
     * @param BorderStyleOpt $parentLTRB
     *
     * @throws PdfException
     */
    protected function parseHTMLStyleBorderWidthProperty(
        array &$dom,
        int $key,
        array &$brdr,
        array $parentBorder,
        array $parentLTRB,
    ): void {
        if (!isset($dom[$key]['style']['border-width']) || $dom[$key]['style']['border-width'] === '') {
            return;
        }

        $borderWidth = \trim($dom[$key]['style']['border-width']);
        if (\strtolower($borderWidth) === 'inherit') {
            foreach (['L', 'R', 'T', 'B'] as $bkey) {
                if (isset($parentBorder[$bkey]['lineWidth'])) {
                    $brdr[$bkey]['lineWidth'] = $parentBorder[$bkey]['lineWidth'];
                } elseif (isset($parentLTRB['lineWidth'])) {
                    $brdr[$bkey]['lineWidth'] = $parentLTRB['lineWidth'];
                }
            }
        } else {
            $widths = $this->expandHTMLBorderQuadValues($borderWidth);
            if ($widths !== []) {
                $brdr['L']['lineWidth'] = $this->getCSSBorderWidth($widths['L']);
                $brdr['R']['lineWidth'] = $this->getCSSBorderWidth($widths['R']);
                $brdr['T']['lineWidth'] = $this->getCSSBorderWidth($widths['T']);
                $brdr['B']['lineWidth'] = $this->getCSSBorderWidth($widths['B']);
            }
        }
    }

    /**
     * Parse border-style style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param array<string, BorderStyleOpt> $brdr
     * @param array<string, BorderStyleOpt> $parentBorder
     * @param BorderStyleOpt $parentLTRB
     */
    protected function parseHTMLStyleBorderStyleProperty(
        array &$dom,
        int $key,
        array &$brdr,
        array $parentBorder,
        array $parentLTRB,
    ): void {
        if (!isset($dom[$key]['style']['border-style']) || $dom[$key]['style']['border-style'] === '') {
            return;
        }

        $borderStyle = \trim($dom[$key]['style']['border-style']);
        if (\strtolower($borderStyle) === 'inherit') {
            foreach (['L', 'R', 'T', 'B'] as $bkey) {
                $sideStyle = $brdr[$bkey] ?? $this->getCSSDefaultBorderStyle();
                if (isset($parentBorder[$bkey]['cssBorderStyle'])) {
                    $brdr[$bkey] = $this->applyCSSBorderStyleKeyword(
                        $sideStyle,
                        $parentBorder[$bkey]['cssBorderStyle'],
                    );
                } elseif (isset($parentLTRB['cssBorderStyle'])) {
                    $brdr[$bkey] = $this->applyCSSBorderStyleKeyword($sideStyle, $parentLTRB['cssBorderStyle']);
                }
            }
        } else {
            $styles = $this->expandHTMLBorderQuadValues($borderStyle);
            if ($styles !== []) {
                $brdr['L'] = $this->applyCSSBorderStyleKeyword(
                    $brdr['L'] ?? $this->getCSSDefaultBorderStyle(),
                    $styles['L'],
                );
                $brdr['R'] = $this->applyCSSBorderStyleKeyword(
                    $brdr['R'] ?? $this->getCSSDefaultBorderStyle(),
                    $styles['R'],
                );
                $brdr['T'] = $this->applyCSSBorderStyleKeyword(
                    $brdr['T'] ?? $this->getCSSDefaultBorderStyle(),
                    $styles['T'],
                );
                $brdr['B'] = $this->applyCSSBorderStyleKeyword(
                    $brdr['B'] ?? $this->getCSSDefaultBorderStyle(),
                    $styles['B'],
                );
            }
        }
    }

    /**
     * Parse per-side border, padding and margin style overrides.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param array<string, BorderStyleOpt> $brdr
     * @param array<string, BorderStyleOpt> $parentBorder
     * @param BorderStyleOpt $parentLTRB
     * @param array<string, string> $cellside
     * @param array{
     *     parent: float,
     *     font: array{rootsize: float, size: float, xheight: float, zerowidth: float},
     *     viewport: array{width: float, height: float},
     *     page: array{width: float, height: float}
     * } $ref
     * @param bool $globalOverrides Whether active border-width/style/color longhands already seeded the sides.
     *
     * @throws PdfException
     */
    protected function parseHTMLStyleBorderSideProperties(
        array &$dom,
        int $key,
        int $parentkey,
        array &$brdr,
        array $parentBorder,
        array $parentLTRB,
        array $cellside,
        array $ref,
        bool $globalOverrides = false,
    ): void {
        foreach ($cellside as $bsk => $bsv) {
            $keyStyle = isset($dom[$key]['style']) ? $dom[$key]['style'] : [];
            $side = $bsv;
            $borderSide = $keyStyle['border-' . $side] ?? '';
            $borderSideColor = $keyStyle['border-' . $side . '-color'] ?? '';
            $borderSideWidth = $keyStyle['border-' . $side . '-width'] ?? '';
            $borderSideStyle = $keyStyle['border-' . $side . '-style'] ?? '';
            $hasSideDecl =
                $borderSide !== '' || $borderSideColor !== '' || $borderSideWidth !== '' || $borderSideStyle !== '';

            // Side-only overrides (e.g. border-right-color) stay renderable when
            // the border shorthand supplies width/style. Skip when the sides were
            // already seeded for global longhand overrides.
            if ($hasSideDecl && !$globalOverrides) {
                $keyBorderLTRB = isset($dom[$key]['border']['LTRB']) ? $dom[$key]['border']['LTRB'] : [];
                if (isset($keyBorderLTRB['lineWidth'])) {
                    $brdr[$bsk]['lineWidth'] = $keyBorderLTRB['lineWidth'];
                }

                if (isset($keyBorderLTRB['cssBorderStyle'])) {
                    if (!isset($brdr[$bsk])) {
                        $brdr[$bsk] = [];
                    }
                    $brdr[$bsk] = $this->applyCSSBorderStyleKeyword($brdr[$bsk], $keyBorderLTRB['cssBorderStyle']);
                }

                if (isset($keyBorderLTRB['lineColor'])) {
                    $brdr[$bsk]['lineColor'] = $keyBorderLTRB['lineColor'];
                }
            }
            $this->parseHTMLStyleBorderSideShorthandProperty($dom, $key, $brdr, $parentBorder, $parentLTRB, $bsk, $bsv);
            $this->parseHTMLStyleBorderSideColorProperty($dom, $key, $brdr, $parentBorder, $parentLTRB, $bsk, $bsv);
            $this->parseHTMLStyleBorderSideWidthProperty($dom, $key, $brdr, $parentBorder, $parentLTRB, $bsk, $bsv);
            $this->parseHTMLStyleBorderSideStyleProperty($dom, $key, $brdr, $parentBorder, $parentLTRB, $bsk, $bsv);
            $this->commitHTMLRenderableBorderSide($dom, $key, $brdr, $bsk, $hasSideDecl || $globalOverrides);
            $this->parseHTMLStylePaddingSideProperty($dom, $key, $parentkey, $ref, $bsk, $bsv);
            $this->parseHTMLStyleMarginSideProperty($dom, $key, $parentkey, $ref, $bsk, $bsv);
        }
    }

    /**
     * Parse border-<side> style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param array<string, BorderStyleOpt> $brdr
     * @param array<string, BorderStyleOpt> $parentBorder
     * @param BorderStyleOpt $parentLTRB
     *
     * @throws PdfException
     */
    protected function parseHTMLStyleBorderSideShorthandProperty(
        array &$dom,
        int $key,
        array &$brdr,
        array $parentBorder,
        array $parentLTRB,
        string $bsk,
        string $bsv,
    ): void {
        $keyStyle = isset($dom[$key]['style']) ? $dom[$key]['style'] : [];
        $borderVal = $keyStyle['border-' . $bsv] ?? '';
        if ($borderVal === '') {
            return;
        }

        // If border shorthand appears after border-<side> in declaration order,
        // the border shorthand wins and we should not apply the border-<side> override.
        $lastProperty = $this->getLastHTMLStyleDeclarationProperty($dom, $key, ['border', 'border-' . $bsv]);
        if ($lastProperty !== 'border-' . $bsv) {
            return;
        }

        $sideBorder = \trim($borderVal);
        if (\strtolower($sideBorder) === 'inherit') {
            if (isset($parentBorder[$bsk])) {
                $parentSideBorder = $parentBorder[$bsk];

                $brdr[$bsk] = $parentSideBorder;
            } elseif ($parentLTRB !== []) {
                /** @var BorderStyleOpt $parentSideBorder */
                $parentSideBorder = $parentLTRB;

                $brdr[$bsk] = $parentSideBorder;
            }
        } else {
            $brdr[$bsk] = $this->getHTMLBorderStyle($sideBorder, $this->getHTMLBorderCurrentColor($dom, $key));
        }
    }

    /**
     * Return the trimmed value of a border-<side>-<sub> longhand, or null when it is empty
     * or a border or border-<side> shorthand declared after it wins.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param string $bsv Side name: top, right, bottom or left.
     * @param string $sub Longhand name: color, width or style.
     */
    protected function getHTMLStyleBorderSideLonghand(array &$dom, int $key, string $bsv, string $sub): ?string
    {
        $keyStyle = isset($dom[$key]['style']) ? $dom[$key]['style'] : [];
        $prop = 'border-' . $bsv . '-' . $sub;
        $value = $keyStyle[$prop] ?? '';
        if ($value === '') {
            return null;
        }

        $lastProperty = $this->getLastHTMLStyleDeclarationProperty($dom, $key, ['border', 'border-' . $bsv, $prop]);
        if ($lastProperty !== $prop) {
            return null;
        }

        return \trim($value);
    }

    /**
     * Parse border-<side>-color style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param array<string, BorderStyleOpt> $brdr
     * @param array<string, BorderStyleOpt> $parentBorder
     * @param BorderStyleOpt $parentLTRB
     */
    protected function parseHTMLStyleBorderSideColorProperty(
        array &$dom,
        int $key,
        array &$brdr,
        array $parentBorder,
        array $parentLTRB,
        string $bsk,
        string $bsv,
    ): void {
        $sideColor = $this->getHTMLStyleBorderSideLonghand($dom, $key, $bsv, 'color');
        if ($sideColor === null) {
            return;
        }

        if (\strtolower($sideColor) === 'inherit') {
            if (isset($parentBorder[$bsk]['lineColor'])) {
                $brdr[$bsk]['lineColor'] = $parentBorder[$bsk]['lineColor'];
            } elseif (isset($parentLTRB['lineColor'])) {
                $brdr[$bsk]['lineColor'] = $parentLTRB['lineColor'];
            }
        } else {
            $current = $this->getHTMLBorderCurrentColor($dom, $key);
            $brdr[$bsk]['lineColor'] = $this->getCSSBorderColor(
                $sideColor,
                $current,
                $brdr[$bsk]['lineColor'] ?? $current,
            );
        }
    }

    /**
     * Parse border-<side>-width style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param array<string, BorderStyleOpt> $brdr
     * @param array<string, BorderStyleOpt> $parentBorder
     * @param BorderStyleOpt $parentLTRB
     *
     * @throws PdfException
     */
    protected function parseHTMLStyleBorderSideWidthProperty(
        array &$dom,
        int $key,
        array &$brdr,
        array $parentBorder,
        array $parentLTRB,
        string $bsk,
        string $bsv,
    ): void {
        $sideWidth = $this->getHTMLStyleBorderSideLonghand($dom, $key, $bsv, 'width');
        if ($sideWidth === null) {
            return;
        }

        if (\strtolower($sideWidth) === 'inherit') {
            if (isset($parentBorder[$bsk]['lineWidth'])) {
                $brdr[$bsk]['lineWidth'] = $parentBorder[$bsk]['lineWidth'];
            } elseif (isset($parentLTRB['lineWidth'])) {
                $brdr[$bsk]['lineWidth'] = $parentLTRB['lineWidth'];
            }
        } else {
            $brdr[$bsk]['lineWidth'] = $this->getCSSBorderWidth($sideWidth);
        }
    }

    /**
     * Parse border-<side>-style style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param array<string, BorderStyleOpt> $brdr
     * @param array<string, BorderStyleOpt> $parentBorder
     * @param BorderStyleOpt $parentLTRB
     */
    protected function parseHTMLStyleBorderSideStyleProperty(
        array &$dom,
        int $key,
        array &$brdr,
        array $parentBorder,
        array $parentLTRB,
        string $bsk,
        string $bsv,
    ): void {
        $sideStyle = $this->getHTMLStyleBorderSideLonghand($dom, $key, $bsv, 'style');
        if ($sideStyle === null) {
            return;
        }

        if (\strtolower($sideStyle) === 'inherit') {
            if (isset($parentBorder[$bsk]['cssBorderStyle'])) {
                $brdr[$bsk] = $this->applyCSSBorderStyleKeyword(
                    $brdr[$bsk] ?? $this->getCSSDefaultBorderStyle(),
                    $parentBorder[$bsk]['cssBorderStyle'],
                );
            } elseif (isset($parentLTRB['cssBorderStyle'])) {
                $brdr[$bsk] = $this->applyCSSBorderStyleKeyword(
                    $brdr[$bsk] ?? $this->getCSSDefaultBorderStyle(),
                    $parentLTRB['cssBorderStyle'],
                );
            }
        } else {
            $brdr[$bsk] = $this->applyCSSBorderStyleKeyword(
                $brdr[$bsk] ?? $this->getCSSDefaultBorderStyle(),
                $sideStyle,
            );
        }
    }

    /**
     * Commit a border side when renderable or hidden.
     *
     * A hidden side is kept for the collapsed-border resolution. A side explicitly
     * declared non-renderable (e.g. border-width:0 or border-left:none) is also
     * committed when a border shorthand exists, so it shadows the renderable LTRB
     * fallback.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param array<string, BorderStyleOpt> $brdr
     */
    protected function commitHTMLRenderableBorderSide(
        array &$dom,
        int $key,
        array $brdr,
        string $bsk,
        bool $declared = false,
    ): void {
        if (!\is_array($dom[$key] ?? null)) {
            return;
        }

        $borderStyle = $brdr[$bsk] ?? $this->getCSSDefaultBorderStyle();
        if (
            !$this->isHTMLRenderableBorderStyle($borderStyle)
            && ($borderStyle['cssBorderStyle'] ?? '') !== 'hidden'
            && (!$declared || !isset($dom[$key]['border']['LTRB']))
        ) {
            return;
        }

        $node = &$dom[$key];
        $border = $node['border'] ?? [];
        $border[$bsk] = $borderStyle;
        $node['border'] = $border;
    }

    /**
     * Parse padding-<side> style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param array{
     *     parent: float,
     *     font: array{rootsize: float, size: float, xheight: float, zerowidth: float},
     *     viewport: array{width: float, height: float},
     *     page: array{width: float, height: float}
     * } $ref
     *
     * @throws PdfException
     */
    protected function parseHTMLStylePaddingSideProperty(
        array &$dom,
        int $key,
        int $parentkey,
        array $ref,
        string $bsk,
        string $bsv,
    ): void {
        if (!\is_array($dom[$key] ?? null)) {
            return;
        }

        $node = &$dom[$key];
        $keyStyle = $node['style'] ?? [];
        $paddingVal = $keyStyle['padding-' . $bsv] ?? '';
        if ($paddingVal === '') {
            return;
        }

        $padding = $node['padding'] ?? [];
        $paddingSide = \trim($paddingVal);
        $paddingSideLower = \strtolower($paddingSide);
        if ($paddingSideLower === 'inherit') {
            $parentPadding = isset($dom[$parentkey]['padding']) ? $dom[$parentkey]['padding'] : [];
            $inheritedPadding = $parentPadding[$bsk] ?? null;
            if (\is_numeric($inheritedPadding)) {
                $padding[$bsk] = $inheritedPadding;
            }
        } elseif ($paddingSideLower !== 'auto') {
            $padding[$bsk] = $this->toUnit($this->getUnitValuePoints($paddingSide, $ref));
        }

        $node['padding'] = $padding;
    }

    /**
     * Parse margin-<side> style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param array{
     *     parent: float,
     *     font: array{rootsize: float, size: float, xheight: float, zerowidth: float},
     *     viewport: array{width: float, height: float},
     *     page: array{width: float, height: float}
     * } $ref
     *
     * @throws PdfException
     */
    protected function parseHTMLStyleMarginSideProperty(
        array &$dom,
        int $key,
        int $parentkey,
        array $ref,
        string $bsk,
        string $bsv,
    ): void {
        if (!\is_array($dom[$key] ?? null)) {
            return;
        }

        $node = &$dom[$key];
        $keyStyle = $node['style'] ?? [];
        $marginVal = $keyStyle['margin-' . $bsv] ?? '';
        if ($marginVal === '') {
            return;
        }

        $margin = $node['margin'] ?? [];
        $marginSide = \trim($marginVal);
        $marginSideLower = \strtolower($marginSide);
        if ($marginSideLower === 'inherit') {
            $parentMargin = isset($dom[$parentkey]['margin']) ? $dom[$parentkey]['margin'] : [];
            $inheritedMargin = $parentMargin[$bsk] ?? null;
            if (\is_numeric($inheritedMargin)) {
                $margin[$bsk] = $inheritedMargin;
            }
        } else {
            $margin[$bsk] = $this->toUnit($this->getUnitValuePoints(\str_replace('auto', '0', $marginSide), $ref));
        }

        $node['margin'] = $margin;
    }

    /**
     * Parse a keyword style property that accepts the inherit keyword.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param 'border-collapse'|'caption-side'|'empty-cells'|'table-layout' $prop Property name.
     * @param list<string> $allowed Accepted keywords.
     */
    protected function parseHTMLStyleKeywordProperty(
        array &$dom,
        int $key,
        int $parentkey,
        string $prop,
        array $allowed,
    ): void {
        if (!isset($dom[$key]['style'][$prop]) || $dom[$key]['style'][$prop] === '') {
            return;
        }

        $value = \strtolower(\trim($dom[$key]['style'][$prop]));
        if ($value === 'inherit') {
            $inherited = $dom[$parentkey][$prop] ?? '';
            if ($inherited !== '') {
                $dom[$key][$prop] = $inherited;
            } elseif (isset($dom[$parentkey]['style'][$prop]) && $dom[$parentkey]['style'][$prop] !== '') {
                $parentValue = \strtolower(\trim($dom[$parentkey]['style'][$prop]));
                if (\in_array($parentValue, $allowed, true)) {
                    $dom[$key][$prop] = $parentValue;
                }
            }
        } elseif (\in_array($value, $allowed, true)) {
            $dom[$key][$prop] = $value;
        }
    }

    /**
     * Return true when empty-cells requires skipping cell paint operations.
     *
     * @param THTMLTableState $table
     * @param THTMLAttrib $elm
     * @param THTMLTableCellContext $cellctx
     */
    protected function shouldHideHTMLEmptyTableCell(array $table, array $elm, array $cellctx): bool
    {
        if ($table['collapse']) {
            return false;
        }

        $emptyCells = $elm['empty-cells'] !== '' ? \strtolower(\trim($elm['empty-cells'])) : 'show';
        if ($emptyCells !== 'hide') {
            return false;
        }

        if ($cellctx['buffer'] !== '') {
            return false;
        }

        return true;
    }

    /**
     * Parse border-spacing style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     *
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws PdfException
     */
    protected function parseHTMLStyleBorderSpacingProperty(array &$dom, int $key, int $parentkey): void
    {
        if (!isset($dom[$key]['style']['border-spacing']) || $dom[$key]['style']['border-spacing'] === '') {
            return;
        }

        $borderSpacing = \trim($dom[$key]['style']['border-spacing']);
        if (\preg_match('/^0(?:[A-Za-z%]+)?$/', $borderSpacing) === 1) {
            $dom[$key]['border-spacing'] = ['H' => 0.0, 'V' => 0.0];
            return;
        }

        if (\strtolower($borderSpacing) === 'inherit') {
            $parentBorderSpacing = $dom[$parentkey]['border-spacing'] ?? null;
            if (\is_array($parentBorderSpacing)) {
                $dom[$key]['border-spacing'] = $parentBorderSpacing;
            } elseif (
                isset($dom[$parentkey]['style']['border-spacing'])
                && $dom[$parentkey]['style']['border-spacing'] !== ''
            ) {
                $parentSpacing = \trim($dom[$parentkey]['style']['border-spacing']);
                if (\strtolower($parentSpacing) !== 'inherit') {
                    $dom[$key]['border-spacing'] = $this->getCSSBorderMargin(
                        $parentSpacing,
                        0.0,
                        $this->getHTMLNodeUnitRef($dom, $parentkey),
                    );
                }
            }
        } else {
            $dom[$key]['border-spacing'] = $this->getCSSBorderMargin(
                $borderSpacing,
                0.0,
                $this->getHTMLNodeUnitRef($dom, $key),
            );
        }
    }

    /**
     * Parse page-break-inside style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function parseHTMLStylePageBreakInsideProperty(array &$dom, int $key): void
    {
        if (
            isset($dom[$key]['style']['page-break-inside'])
            && $dom[$key]['style']['page-break-inside'] !== ''
            && \strtolower(\trim($dom[$key]['style']['page-break-inside'])) === 'avoid'
        ) {
            $dom[$key]['attribute']['nobr'] = 'true';
        }
    }

    /**
     * Parse break-inside alias style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function parseHTMLStyleBreakInsideAliasProperty(array &$dom, int $key): void
    {
        if (
            (!isset($dom[$key]['attribute']['nobr']) || $dom[$key]['attribute']['nobr'] === '')
            && isset($dom[$key]['style']['break-inside'])
            && $dom[$key]['style']['break-inside'] !== ''
            && \strtolower(\trim($dom[$key]['style']['break-inside'])) === 'avoid'
        ) {
            $dom[$key]['attribute']['nobr'] = 'true';
        }
    }

    /**
     * Parse orphans style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function parseHTMLStyleOrphansProperty(array &$dom, int $key, int $parentkey): void
    {
        if (!isset($dom[$key]['style']['orphans']) || $dom[$key]['style']['orphans'] === '') {
            return;
        }

        $orphans = \strtolower(\trim($dom[$key]['style']['orphans']));
        if ($orphans === 'inherit') {
            if (isset($dom[$parentkey]['orphans'])) {
                $dom[$key]['orphans'] = \max(1, (int) $dom[$parentkey]['orphans']);
            }
            return;
        }

        if (\preg_match('/^\d+$/', $orphans) === 1) {
            $dom[$key]['orphans'] = \max(1, (int) $orphans);
        }
    }

    /**
     * Parse widows style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function parseHTMLStyleWidowsProperty(array &$dom, int $key, int $parentkey): void
    {
        if (!isset($dom[$key]['style']['widows']) || $dom[$key]['style']['widows'] === '') {
            return;
        }

        $widows = \strtolower(\trim($dom[$key]['style']['widows']));
        if ($widows === 'inherit') {
            if (isset($dom[$parentkey]['widows'])) {
                $dom[$key]['widows'] = \max(1, (int) $dom[$parentkey]['widows']);
            }
            return;
        }

        if (\preg_match('/^\d+$/', $widows) === 1) {
            $dom[$key]['widows'] = \max(1, (int) $widows);
        }
    }

    /**
     * Parse page style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function parseHTMLStylePageProperty(array &$dom, int $key, int $parentkey): void
    {
        if (!isset($dom[$key]['style']['page']) || $dom[$key]['style']['page'] === '') {
            return;
        }

        $page = \strtolower(\trim($dom[$key]['style']['page']));
        if ($page === 'inherit') {
            if (isset($dom[$parentkey]['page']) && $dom[$parentkey]['page'] !== '') {
                $dom[$key]['page'] = $dom[$parentkey]['page'];
            }
            return;
        }

        if ($page === 'auto' || \preg_match('/^[-_A-Za-z][-_A-Za-z0-9]*$/', $page) === 1) {
            $dom[$key]['page'] = $page;
        }
    }

    /**
     * Parse quotes style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function parseHTMLStyleQuotesProperty(array &$dom, int $key, int $parentkey): void
    {
        if (!isset($dom[$key]['style']['quotes']) || $dom[$key]['style']['quotes'] === '') {
            return;
        }

        $quotes = \trim($dom[$key]['style']['quotes']);
        $quotesLower = \strtolower($quotes);
        if ($quotesLower === 'inherit') {
            if (isset($dom[$parentkey]['quotes']) && $dom[$parentkey]['quotes'] !== '') {
                $dom[$key]['quotes'] = $dom[$parentkey]['quotes'];
            }
            return;
        }

        if ($quotesLower === 'auto' || $quotesLower === 'none') {
            $dom[$key]['quotes'] = $quotesLower;
            return;
        }

        if (\preg_match('/^(?:"[^"]*"|\'[^\']*\')(?:[\t\n\x0B\f\r ]+(?:"[^"]*"|\'[^\']*\'))*$/', $quotes) === 1) {
            $dom[$key]['quotes'] = $quotes;
        }
    }

    /**
     * Parse the page-break-before or page-break-after style property, or its
     * break-before or break-after alias when the page-break form is not set.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param 'after'|'before' $side Break side.
     */
    protected function parseHTMLStyleBreakSideProperty(array &$dom, int $key, string $side): void
    {
        $value = $dom[$key]['style']['page-break-' . $side] ?? '';
        if ($value === '') {
            $value = $dom[$key]['style']['break-' . $side] ?? '';
        }

        $value = \strtolower(\trim($value));
        if ($value === '') {
            return;
        }

        $dom[$key]['attribute'][$side === 'before' ? 'pagebreak' : 'pagebreakafter'] = match ($value) {
            'always' => 'true',
            'page' => 'true',
            'left' => 'left',
            'right' => 'right',
            default => '',
        };
    }

    /**
     * Parse the border-radius shorthand and longhand properties into the 'border-radius'
     * node key. The key is removed when every corner is square. An invalid declaration
     * is ignored.
     *
     * @param array<int, THTMLDOMNode> $dom
     *
     * @throws PdfException
     */
    protected function parseHTMLStyleBorderRadiusProperties(array &$dom, int $key, int $parentkey): void
    {
        if (isset($dom[$key]['slim'])) {
            return;
        }

        $style = $dom[$key]['style'] ?? [];
        $shorthand = \trim($style['border-radius'] ?? '');
        $longhands = [];
        foreach (self::HTML_BORDER_RADIUS_LONGHANDS as $corner => $prop) {
            $value = \trim($style[$prop] ?? '');
            if ($value !== '') {
                $longhands[$corner] = $value;
            }
        }

        if ($shorthand === '' && $longhands === []) {
            return;
        }

        $parentRadius = self::HTML_ZERO_BORDER_RADIUS;
        if (!isset($dom[$parentkey]['slim']) && isset($dom[$parentkey]['border-radius'])) {
            $parentRadius = $dom[$parentkey]['border-radius'];
        }

        $ref = $this->getHTMLNodeUnitRef($dom, $key);
        $radius = null;
        if ($shorthand !== '') {
            $radius = \strtolower($shorthand) === 'inherit'
                ? $parentRadius
                : $this->parseHTMLBorderRadiusShorthand($shorthand, $ref);
        }

        $result = $radius ?? self::HTML_ZERO_BORDER_RADIUS;
        foreach ($longhands as $corner => $value) {
            $prop = self::HTML_BORDER_RADIUS_LONGHANDS[$corner];
            if ($radius !== null && !$this->isHTMLBorderRadiusLonghandActive($dom, $key, $prop)) {
                continue;
            }

            $parsed = \strtolower($value) === 'inherit'
                ? $parentRadius[$corner]
                : $this->parseHTMLBorderRadiusCorner($value, $ref);
            if ($parsed !== null) {
                $result[$corner] = $parsed;
            }
        }

        if ($this->isHTMLBorderRadiusSquare($result)) {
            unset($dom[$key]['border-radius']);
            return;
        }

        $dom[$key]['border-radius'] = $result;
    }

    /**
     * Return true when a border radius longhand overrides the border-radius shorthand:
     * it is declared after the shorthand, or it is !important and the shorthand is not.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function isHTMLBorderRadiusLonghandActive(array &$dom, int $key, string $prop): bool
    {
        $style = $dom[$key]['attribute']['style'] ?? '';
        if (!\is_string($style)) {
            return false;
        }

        $style = \strtolower($style);
        $longImportant = $this->isHTMLStyleDeclarationImportant($style, $prop);
        $shortImportant = $this->isHTMLStyleDeclarationImportant($style, 'border-radius');
        if ($longImportant !== $shortImportant) {
            return $longImportant;
        }

        return $this->getLastHTMLStyleDeclarationProperty($dom, $key, ['border-radius', $prop]) === $prop;
    }

    /**
     * Return true when the lower-case declaration list declares the property as !important.
     */
    protected function isHTMLStyleDeclarationImportant(string $style, string $prop): bool
    {
        $pattern =
            '/(?:^|;)[\t\n\x0B\f\r ]*'
            . \preg_quote($prop, '/')
            . '[\t\n\x0B\f\r ]*:[^;]*![\t\n\x0B\f\r ]*important[\t\n\x0B\f\r ]*(?:;|$)/';

        return \preg_match($pattern, $style) === 1;
    }

    /**
     * Parse a border-radius shorthand value: one to four horizontal radii, optionally
     * followed by a slash and one to four vertical radii. Returns null when invalid.
     *
     * @param TRefUnitValues $ref Reference values in internal points.
     *
     * @return ?THTMLBorderRadius
     *
     * @throws PdfException
     */
    protected function parseHTMLBorderRadiusShorthand(string $value, array $ref): ?array
    {
        $parts = \explode('/', $value);
        if (\count($parts) > 2) {
            return null;
        }

        $horiz = $this->parseHTMLBorderRadiusList($parts[0], 4, $ref);
        $vert = isset($parts[1]) ? $this->parseHTMLBorderRadiusList($parts[1], 4, $ref) : $horiz;
        if ($horiz === null || $vert === null) {
            return null;
        }

        $horiz = $this->expandHTMLBorderRadiusList($horiz);
        $vert = $this->expandHTMLBorderRadiusList($vert);

        return [
            'TL' => [$horiz[0], $vert[0]],
            'TR' => [$horiz[1], $vert[1]],
            'BR' => [$horiz[2], $vert[2]],
            'BL' => [$horiz[3], $vert[3]],
        ];
    }

    /**
     * Parse a border radius longhand value: a horizontal radius optionally followed by a
     * vertical radius. Returns null when invalid.
     *
     * @param TRefUnitValues $ref Reference values in internal points.
     *
     * @return ?THTMLRadiusCorner
     *
     * @throws PdfException
     */
    protected function parseHTMLBorderRadiusCorner(string $value, array $ref): ?array
    {
        $list = $this->parseHTMLBorderRadiusList($value, 2, $ref);
        if ($list === null) {
            return null;
        }

        return [$list[0], $list[1] ?? $list[0]];
    }

    /**
     * Parse a space-separated list of up to $max non-negative radius lengths.
     * Returns null when the list is empty, too long or has an invalid token.
     *
     * @param TRefUnitValues $ref Reference values in internal points.
     *
     * @return ?non-empty-list<THTMLRadiusLength>
     *
     * @throws PdfException
     */
    protected function parseHTMLBorderRadiusList(string $value, int $max, array $ref): ?array
    {
        $tokens = \preg_split('/[\t\n\x0B\f\r ]+/', \strtolower(\trim($value)), -1, PREG_SPLIT_NO_EMPTY);
        if ($tokens === false || $tokens === [] || \count($tokens) > $max) {
            return null;
        }

        $list = [];
        foreach ($tokens as $token) {
            $length = $this->parseHTMLBorderRadiusLength($token, $ref);
            if ($length === null) {
                return null;
            }

            $list[] = $length;
        }

        return $list;
    }

    /**
     * Parse one non-negative radius length or percentage. Returns null when invalid.
     *
     * @param TRefUnitValues $ref Reference values in internal points.
     *
     * @return ?THTMLRadiusLength
     *
     * @throws PdfException
     */
    protected function parseHTMLBorderRadiusLength(string $length, array $ref): ?array
    {
        $match = [];
        if (\preg_match('/^\+?([0-9]+(?:\.[0-9]*)?|\.[0-9]+)([a-z]{0,4}|%)$/', $length, $match) !== 1) {
            return null;
        }

        $number = \floatval($match[1] ?? '0');
        $unit = $match[2] ?? '';
        if ($unit === '%') {
            return ['v' => $number / 100.0, 'pct' => true];
        }

        if ($unit !== '' && !\in_array($unit, self::VALIDUNITS, true)) {
            return null;
        }

        return ['v' => $this->toUnit($this->getUnitValuePoints($length, $ref)), 'pct' => false];
    }

    /**
     * Expand a list of one to four radii to the four corners (TL, TR, BR, BL), as the
     * margin shorthand expands its values.
     *
     * @param non-empty-list<THTMLRadiusLength> $list
     *
     * @return array{0: THTMLRadiusLength, 1: THTMLRadiusLength, 2: THTMLRadiusLength, 3: THTMLRadiusLength}
     */
    protected function expandHTMLBorderRadiusList(array $list): array
    {
        $top = $list[0];
        $right = $list[1] ?? $top;
        $bottom = $list[2] ?? $top;
        $left = $list[3] ?? $right;

        return [$top, $right, $bottom, $left];
    }

    /**
     * Return true when every corner of a border radius has a zero radius on at least one axis.
     *
     * @param THTMLBorderRadius $radius
     */
    protected function isHTMLBorderRadiusSquare(array $radius): bool
    {
        foreach ($radius as $corner) {
            if ($corner[0]['v'] > 0.0 && $corner[1]['v'] > 0.0) {
                return false;
            }
        }

        return true;
    }

    /**
     * Parse a CSS declaration list into a property map.
     *
     * This parser keeps semicolons and colons inside quoted strings and
     * parenthesized expressions (for example `url(data:image/...;base64,...)`).
     * Maps are cached by list (see storeHTMLStyleDeclarationMap()).
     *
     * @return array<string, string>
     */
    protected function parseHTMLStyleDeclarationMap(string $style): array
    {
        $cached = $this->htmlStyleDeclarationCache[$style] ?? null;
        if ($cached !== null) {
            return $cached;
        }

        $out = [];
        foreach ($this->splitCSSDeclarations($style) as $decl) {
            $this->addHTMLStyleDeclaration($out, $decl);
        }

        $this->storeHTMLStyleDeclarationMap($style, $out);

        return $out;
    }

    /**
     * Store the property map of a declaration list. Lists longer than
     * HTML_STYLE_DECLARATION_CACHE_MAX_LENGTH are not stored; the cache is emptied before
     * it exceeds HTML_STYLE_DECLARATION_CACHE_SIZE entries or
     * HTML_STYLE_DECLARATION_CACHE_BYTES list bytes.
     *
     * @param string $style CSS declaration list.
     * @param array<string, string> $map Property map.
     */
    protected function storeHTMLStyleDeclarationMap(string $style, array $map): void
    {
        $size = \strlen($style);
        if ($size > self::HTML_STYLE_DECLARATION_CACHE_MAX_LENGTH) {
            return;
        }

        if (
            \count($this->htmlStyleDeclarationCache) >= self::HTML_STYLE_DECLARATION_CACHE_SIZE
            || ($this->htmlStyleDeclarationBytes + $size) > self::HTML_STYLE_DECLARATION_CACHE_BYTES
        ) {
            $this->htmlStyleDeclarationCache = [];
            $this->htmlStyleDeclarationBytes = 0;
        }

        $this->htmlStyleDeclarationCache[$style] = $map;
        $this->htmlStyleDeclarationBytes += $size;
    }

    /**
     * Add one CSS declaration to the parsed map if valid.
     *
     * @param array<string, string> $out
     */
    protected function addHTMLStyleDeclaration(array &$out, string $decl): void
    {
        $decl = \trim($decl);
        if ($decl === '') {
            return;
        }

        $quote = '';
        $parenDepth = 0;
        $dlen = \strlen($decl);
        $split = -1;

        for ($idx = 0; $idx < $dlen; ++$idx) {
            $chr = $decl[$idx];
            if ($quote !== '') {
                if ($chr === $quote && ($idx === 0 || $decl[$idx - 1] !== '\\')) {
                    $quote = '';
                }

                continue;
            }

            if ($chr === '"' || $chr === "'") {
                $quote = $chr;
                continue;
            }

            if ($chr === '(') {
                ++$parenDepth;
                continue;
            }

            if ($chr === ')') {
                $parenDepth = \max(0, $parenDepth - 1);
                continue;
            }

            if ($chr === ':' && $parenDepth === 0) {
                $split = $idx;
                break;
            }
        }

        if ($split < 1) {
            return;
        }

        $name = \strtolower(\trim(\substr($decl, 0, $split)));
        if ($name === '') {
            return;
        }

        $value = \trim(\substr($decl, $split + 1));
        // Keep the declaration value content while dropping CSS priority marker.
        // Priority is handled by the cascade layer before inline declaration parsing.
        $value = \trim(
            AsciiPattern::replaceFolded(
                '/[\t\n\x0B\f\r ]*!important[\t\n\x0B\f\r ]*$/',
                static fn(): string => '',
                $value,
            ) ?? $value,
        );
        $out[$name] = $value;
    }
}
