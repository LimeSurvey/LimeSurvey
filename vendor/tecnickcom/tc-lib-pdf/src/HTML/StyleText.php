<?php

declare(strict_types=1);

/**
 * StyleText.php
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
 * Com\Tecnick\Pdf\HTML\StyleText
 *
 * CSS style attribute parsing: display, position, font, list, text and spacing
 * properties.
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
 * @phpstan-import-type THTMLDOMNode from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type TRefUnitValues from \Com\Tecnick\Pdf\Base
 */
trait StyleText
{
    /**
     * Parse HTML DOM Style attributes.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param int $key key of the current HTML tag.
     * @param int $parentkey Key of the parent element.
     *
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws PdfException
     */
    public function parseHTMLStyleAttributes(array &$dom, int $key, int $parentkey): void
    {
        if (!isset($dom[$key]['attribute']['style']) || $dom[$key]['attribute']['style'] === '') {
            return;
        }

        if (!\is_string($dom[$key]['attribute']['style'])) {
            return;
        }

        $styles = $this->parseHTMLStyleDeclarationMap($dom[$key]['attribute']['style']);
        $styles = $this->dropHTMLStyleInvalidLengths($this->resolveHTMLStyleWideKeywords($styles));
        if ($styles === []) {
            return;
        }

        $dom[$key]['style'] = $styles;

        // Layout and list properties.
        $this->parseHTMLStyleDirectionProperty($dom, $key, $parentkey);
        $this->parseHTMLStyleDisplayProperty($dom, $key, $parentkey);
        $this->parseHTMLStyleFloatProperty($dom, $key, $parentkey);
        $this->parseHTMLStyleClearProperty($dom, $key, $parentkey);
        $this->parseHTMLStylePositionProperty($dom, $key, $parentkey);
        $this->parseHTMLStyleFontShorthandProperty($dom, $key);
        $this->parseHTMLStyleFontFamilyProperty($dom, $key, $parentkey);
        $this->parseHTMLStyleListStyleShorthandProperty($dom, $key, $parentkey);
        $this->parseHTMLStyleListStyleTypeProperty($dom, $key, $parentkey);
        $this->parseHTMLStyleListStylePositionProperty($dom, $key, $parentkey);
        $this->parseHTMLStyleListStyleImageProperty($dom, $key, $parentkey);

        // Text flow and font metrics.
        $this->parseHTMLStyleTextTransformProperty($dom, $key, $parentkey);
        $this->parseHTMLStyleWhiteSpaceProperty($dom, $key, $parentkey);
        $this->parseHTMLStyleOverflowWrapProperty($dom, $key, $parentkey);
        $this->parseHTMLStyleWordBreakProperty($dom, $key, $parentkey);
        $this->parseHTMLStyleFontSizeProperty($dom, $key, $parentkey);
        // Resolved after font-size: its font-relative units refer to the element font size.
        $this->parseHTMLStyleTextIndentProperty($dom, $key, $parentkey);
        $this->parseHTMLStyleFontSizeAdjustProperty($dom, $key, $parentkey);
        $this->parseHTMLStyleFontStretchProperty($dom, $key, $parentkey);
        $this->parseHTMLStyleLetterSpacingProperty($dom, $key, $parentkey);
        $this->parseHTMLStyleWordSpacingProperty($dom, $key, $parentkey);
        $this->parseHTMLStyleLineHeightProperty($dom, $key, $parentkey);
        $this->parseHTMLStyleFontWeightProperty($dom, $key, $parentkey);
        $this->parseHTMLStyleFontStyleProperty($dom, $key, $parentkey);
        $this->parseHTMLStyleFontVariantProperty($dom, $key, $parentkey);

        // Colors and text decoration.
        $this->parseHTMLStyleColorProperty($dom, $key, $parentkey);
        $this->parseHTMLStyleBackgroundProperty($dom, $key, $parentkey);
        $this->parseHTMLStyleTextDecorationProperty($dom, $key, $parentkey);

        // Dimensions and alignment.
        $this->parseHTMLStyleSizeProperty($dom, $key, $parentkey, 'width');
        $this->parseHTMLStyleMinMaxSizeProperties($dom, $key, 'width');
        $this->parseHTMLStyleSizeProperty($dom, $key, $parentkey, 'height');
        $this->parseHTMLStyleMinMaxSizeProperties($dom, $key, 'height');
        $this->parseHTMLStyleOverflowProperty($dom, $key, $parentkey);
        $this->parseHTMLStyleTextAlignProperty($dom, $key, $parentkey);
        $this->parseHTMLStyleVerticalAlignProperty($dom, $key, $parentkey);

        // Box model.
        foreach (['padding', 'margin'] as $box) {
            $this->parseHTMLStyleBoxProperty($dom, $key, $parentkey, $box);
            foreach (['T' => 'top', 'R' => 'right', 'B' => 'bottom', 'L' => 'left'] as $side => $sidename) {
                $this->parseHTMLStyleBoxSideOverrideProperty(
                    $dom,
                    $key,
                    $parentkey,
                    $box,
                    $box . '-' . $sidename,
                    $side,
                );
            }
        }
        $this->parseHTMLStylePositionOffsetProperties($dom, $key, $parentkey);

        // Borders and table border model.
        $this->parseHTMLStyleBorderProperties($dom, $key, $parentkey);
        $this->parseHTMLStyleBorderRadiusProperties($dom, $key, $parentkey);
        $this->parseHTMLStyleKeywordProperty($dom, $key, $parentkey, 'caption-side', ['top', 'bottom']);
        $this->parseHTMLStyleKeywordProperty($dom, $key, $parentkey, 'table-layout', ['auto', 'fixed']);
        $this->parseHTMLStyleKeywordProperty($dom, $key, $parentkey, 'empty-cells', ['show', 'hide']);
        $this->parseHTMLStyleKeywordProperty($dom, $key, $parentkey, 'border-collapse', ['collapse', 'separate']);
        $this->parseHTMLStyleBorderSpacingProperty($dom, $key, $parentkey);

        // Page break properties and modern break aliases.
        $this->parseHTMLStylePageBreakInsideProperty($dom, $key);
        $this->parseHTMLStyleBreakInsideAliasProperty($dom, $key);
        $this->parseHTMLStyleOrphansProperty($dom, $key, $parentkey);
        $this->parseHTMLStyleWidowsProperty($dom, $key, $parentkey);
        $this->parseHTMLStylePageProperty($dom, $key, $parentkey);
        $this->parseHTMLStyleQuotesProperty($dom, $key, $parentkey);
        $this->parseHTMLStyleBreakSideProperty($dom, $key, 'before');
        $this->parseHTMLStyleBreakSideProperty($dom, $key, 'after');
    }

    /**
     * Resolve the CSS-wide keywords of a declaration map.
     *
     * - `initial`: the value of HTML_STYLE_INITIAL_VALUE_MAP; a property without one is
     *   dropped, so the element keeps its default.
     * - `unset`: `inherit` for an inherited property, `initial` otherwise.
     * - `revert`, `revert-layer`: the declaration is dropped, so the element keeps the
     *   value of its tag defaults or of its parent.
     * - `inherit` is left to the property parsers.
     *
     * @param array<string, string> $styles
     *
     * @return array<string, string>
     */
    protected function resolveHTMLStyleWideKeywords(array $styles): array
    {
        if ($styles === []) {
            return [];
        }

        $resolved = $styles;
        if (isset($resolved['all']) && \trim(\strtolower($resolved['all'])) === 'initial') {
            foreach (self::HTML_STYLE_INITIAL_VALUE_MAP as $property => $default) {
                if (isset($resolved[$property])) {
                    continue;
                }

                $resolved[$property] = $default;
            }
            unset($resolved['all']);
        }

        foreach ($resolved as $property => $value) {
            $keyword = \trim(\strtolower($value));
            if ($keyword === 'unset') {
                $keyword = isset(self::HTML_STYLE_INHERITED_CSS_PROPERTIES[$property]) ? 'inherit' : 'initial';
                $resolved[$property] = $keyword;
            }

            if ($keyword === 'initial') {
                if (isset(self::HTML_STYLE_INITIAL_VALUE_MAP[$property])) {
                    $resolved[$property] = self::HTML_STYLE_INITIAL_VALUE_MAP[$property];
                } else {
                    unset($resolved[$property]);
                }
            } elseif ($keyword === 'revert' || $keyword === 'revert-layer') {
                unset($resolved[$property]);
            }
        }

        return $resolved;
    }

    /**
     * Split a CSS value into space separated tokens.
     *
     * A parenthesized group runs to the next ')' and is part of the token that
     * contains it. A '(' without a following ')' separates tokens.
     *
     * @param string $value CSS value.
     *
     * @return list<string>
     */
    protected function getHTMLStyleValueTokens(string $value): array
    {
        $tokens = [];
        $token = '';
        $len = \strlen($value);
        $pos = 0;
        $closepos = -1;
        while ($pos < $len) {
            $run = \strcspn($value, " \t\n\x0B\f\r(", $pos);
            if ($run > 0) {
                $token .= \substr($value, $pos, $run);
                $pos += $run;
                continue;
            }

            if ($value[$pos] === '(') {
                if ($closepos !== false && $closepos < $pos) {
                    $closepos = \strpos($value, ')', $pos);
                }

                if ($closepos !== false) {
                    $token .= \substr($value, $pos, $closepos - $pos + 1);
                    $pos = $closepos + 1;
                    continue;
                }
            }

            if ($token !== '') {
                $tokens[] = $token;
                $token = '';
            }

            ++$pos;
        }

        if ($token !== '') {
            $tokens[] = $token;
        }

        return $tokens;
    }

    /**
     * Drop the length declarations that hold a value the length parsers cannot read.
     *
     * Each space separated value must contain a digit or be a keyword the property
     * accepts (see HTML_STYLE_LENGTH_KEYWORDS); `inherit` is accepted by every property.
     * A parenthesized group such as calc(...) counts as one value. An invalid
     * declaration is ignored, as in CSS, and the element keeps its inherited or default
     * value.
     *
     * @param array<string, string> $styles
     *
     * @return array<string, string>
     */
    protected function dropHTMLStyleInvalidLengths(array $styles): array
    {
        foreach ($styles as $property => $value) {
            $rule = self::HTML_STYLE_LENGTH_KEYWORDS[$property] ?? null;
            if ($rule === null) {
                continue;
            }

            $value = \strtolower(\trim($value));
            if ($value === 'inherit') {
                continue;
            }

            $values = $this->getHTMLStyleValueTokens($value);
            $valid = $values !== [] && \count($values) <= $rule[1];
            foreach ($values as $token) {
                $valid = $valid && (\preg_match('/\d/', $token) === 1 || \in_array($token, $rule[0], true));
            }

            if (!$valid) {
                unset($styles[$property]);
            }
        }

        return $styles;
    }

    /**
     * Parse direction style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function parseHTMLStyleDirectionProperty(array &$dom, int $key, int $parentkey): void
    {
        if (
            !\is_array($dom[$key] ?? null)
            || !isset($dom[$key]['style']['direction'])
            || $dom[$key]['style']['direction'] === ''
        ) {
            return;
        }

        $node = &$dom[$key];
        $parentNode = $this->getHTMLDOMNode($dom, $parentkey);
        $direction = \strtolower(\trim($dom[$key]['style']['direction']));
        if ($direction === 'inherit') {
            if (\is_array($parentNode)) {
                $node['dir'] = $parentNode['dir'];
            }
        } elseif (\in_array($direction, ['ltr', 'rtl'], true)) {
            $node['dir'] = $direction;
        }
    }

    /**
     * Parse display style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function parseHTMLStyleDisplayProperty(array &$dom, int $key, int $parentkey): void
    {
        if (
            !\is_array($dom[$key] ?? null)
            || !isset($dom[$key]['style']['display'])
            || $dom[$key]['style']['display'] === ''
        ) {
            return;
        }

        $node = &$dom[$key];
        $parentNode = $this->getHTMLDOMNode($dom, $parentkey);
        $display = \strtolower(\trim($dom[$key]['style']['display']));
        if ($display === 'inherit') {
            if (\is_array($parentNode)) {
                $node['hide'] = $parentNode['hide'];
            }
            if (\is_array($parentNode) && $parentNode['display'] !== '') {
                $parentDisplay = \strtolower(\trim($parentNode['display']));
                if ($this->isSupportedHTMLDisplayValue($parentDisplay)) {
                    $node['display'] = $parentDisplay;
                    $node['block'] = $this->isHTMLDisplayBlockLike($parentDisplay);
                }
            }
            return;
        }

        if (!$this->isSupportedHTMLDisplayValue($display)) {
            return;
        }

        $node['display'] = $display;
        if ($display === 'none') {
            $node['hide'] = true;
        } else {
            $node['hide'] = false;
            $node['block'] = $this->isHTMLDisplayBlockLike($display);
        }
    }

    /**
     * Return true when the CSS display value is supported by the HTML renderer.
     *
     * @param string $display Normalized CSS display value.
     */
    protected function isSupportedHTMLDisplayValue(string $display): bool
    {
        return \in_array($display, self::HTML_SUPPORTED_DISPLAY_VALUES, true);
    }

    /**
     * Return true when the CSS display value produces a block-like box (not inline or none).
     *
     * @param string $display Normalized CSS display value.
     */
    protected function isHTMLDisplayBlockLike(string $display): bool
    {
        return !\in_array($display, ['inline', 'none'], true);
    }

    /**
     * Parse float style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function parseHTMLStyleFloatProperty(array &$dom, int $key, int $parentkey): void
    {
        if (!isset($dom[$key]['style']['float']) || $dom[$key]['style']['float'] === '') {
            return;
        }

        $float = \strtolower(\trim($dom[$key]['style']['float']));
        if ($float === 'inherit') {
            if (isset($dom[$parentkey]['float']) && $dom[$parentkey]['float'] !== '') {
                $dom[$key]['float'] = $dom[$parentkey]['float'];
            } elseif (isset($dom[$parentkey]['style']['float']) && $dom[$parentkey]['style']['float'] !== '') {
                $parentFloat = \strtolower(\trim($dom[$parentkey]['style']['float']));
                if (\in_array($parentFloat, ['left', 'right', 'none'], true)) {
                    $dom[$key]['float'] = $parentFloat;
                }
            }

            return;
        }

        if (\in_array($float, ['left', 'right', 'none'], true)) {
            $dom[$key]['float'] = $float;
        }
    }

    /**
     * Parse clear style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function parseHTMLStyleClearProperty(array &$dom, int $key, int $parentkey): void
    {
        if (!isset($dom[$key]['style']['clear']) || $dom[$key]['style']['clear'] === '') {
            return;
        }

        $clear = \strtolower(\trim($dom[$key]['style']['clear']));
        if ($clear === 'inherit') {
            if (isset($dom[$parentkey]['clear']) && $dom[$parentkey]['clear'] !== '') {
                $dom[$key]['clear'] = $dom[$parentkey]['clear'];
            } elseif (isset($dom[$parentkey]['style']['clear']) && $dom[$parentkey]['style']['clear'] !== '') {
                $parentClear = \strtolower(\trim($dom[$parentkey]['style']['clear']));
                if (\in_array($parentClear, ['left', 'right', 'both', 'none'], true)) {
                    $dom[$key]['clear'] = $parentClear;
                }
            }

            return;
        }

        if (\in_array($clear, ['left', 'right', 'both', 'none'], true)) {
            $dom[$key]['clear'] = $clear;
        }
    }

    /**
     * Parse position style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function parseHTMLStylePositionProperty(array &$dom, int $key, int $parentkey): void
    {
        if (!isset($dom[$key]['style']['position']) || $dom[$key]['style']['position'] === '') {
            return;
        }

        $position = \strtolower(\trim($dom[$key]['style']['position']));
        if ($position === 'inherit') {
            if (isset($dom[$parentkey]['position']) && $dom[$parentkey]['position'] !== '') {
                $dom[$key]['position'] = $dom[$parentkey]['position'];
            } elseif (isset($dom[$parentkey]['style']['position']) && $dom[$parentkey]['style']['position'] !== '') {
                $parentPosition = \strtolower(\trim($dom[$parentkey]['style']['position']));
                if (\in_array($parentPosition, ['static', 'relative', 'absolute', 'fixed'], true)) {
                    $dom[$key]['position'] = $parentPosition;
                }
            }
            return;
        }

        if (\in_array($position, ['static', 'relative', 'absolute', 'fixed'], true)) {
            $dom[$key]['position'] = $position;
        }
    }

    /**
     * Parse top/left offsets for positioned elements using conservative flow emulation.
     *
     * @param array<int, THTMLDOMNode> $dom
     *
     * @throws PdfException
     */
    protected function parseHTMLStylePositionOffsetProperties(array &$dom, int $key, int $parentkey): void
    {
        $node = $this->getHTMLDOMNode($dom, $key);
        if ($node === null) {
            return;
        }

        $position = $node['position'] !== '' ? \strtolower(\trim($node['position'])) : 'static';
        if (!\in_array($position, ['relative', 'absolute', 'fixed'], true)) {
            return;
        }

        // The vertical offset of a relative inline element moves its baseline (see parseHTMLAttributesBaselineOffset).
        $inlineRelative = $position === 'relative' && $node['display'] === 'inline';
        $keyMargin = $node['margin'];
        unset($node);
        $offsetL = $this->getHTMLStylePositionOffsetValue($dom, $key, $parentkey, 'left');
        $offsetT = $inlineRelative ? 0.0 : $this->getHTMLStylePositionOffsetValue($dom, $key, $parentkey, 'top');

        if ($offsetL !== 0.0) {
            $keyMargin['L'] = ($keyMargin['L'] ?? 0.0) + $offsetL;
        }

        if ($offsetT !== 0.0) {
            $keyMargin['T'] = ($keyMargin['T'] ?? 0.0) + $offsetT;
        }

        if (isset($dom[$key])) {
            $node = &$dom[$key];
            $node['margin'] = $keyMargin;
        }
    }

    /**
     * Resolve a position offset style value in user units.
     *
     * @param array<int, THTMLDOMNode> $dom
     *
     * @throws PdfException
     */
    protected function getHTMLStylePositionOffsetValue(array &$dom, int $key, int $parentkey, string $prop): float
    {
        $points = $this->getHTMLStylePositionOffsetPoints($dom, $key, $parentkey, $prop);

        return $points === null ? 0.0 : $this->toUnit($points);
    }

    /**
     * Resolve a position offset style value in points, or null when it is not set, auto or invalid.
     *
     * @param array<int, THTMLDOMNode> $dom
     *
     * @throws PdfException
     */
    protected function getHTMLStylePositionOffsetPoints(array $dom, int $key, int $parentkey, string $prop): ?float
    {
        if (!isset($dom[$key]['style'][$prop]) || $dom[$key]['style'][$prop] === '') {
            return null;
        }

        $raw = \strtolower(\trim($dom[$key]['style'][$prop]));
        $refkey = $key;
        if ($raw === 'inherit') {
            if (!isset($dom[$parentkey]['style'][$prop]) || $dom[$parentkey]['style'][$prop] === '') {
                return null;
            }

            $raw = \strtolower(\trim($dom[$parentkey]['style'][$prop]));
            if ($raw === 'inherit') {
                return null;
            }

            $refkey = $parentkey;
        }

        if ($raw === '' || $raw === 'auto') {
            return null;
        }

        return $this->getUnitValuePoints($raw, $this->getHTMLNodeUnitRef($dom, $refkey));
    }

    /**
     * Parse the CSS font shorthand and map supported tokens to longhands.
     *
     * Conservative policy: only fill missing longhands so explicit longhand
     * declarations remain authoritative.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function parseHTMLStyleFontShorthandProperty(array &$dom, int $key): void
    {
        if (!isset($dom[$key]['style']['font']) || $dom[$key]['style']['font'] === '') {
            return;
        }

        $font = \trim($dom[$key]['style']['font']);
        if ($font === '') {
            return;
        }

        $fontLower = \strtolower($font);
        if ($fontLower === 'inherit') {
            foreach ([
                'font-family',
                'font-size',
                'font-style',
                'font-weight',
                'line-height',
                'font-stretch',
            ] as $prop) {
                if (isset($dom[$key]['style'][$prop]) && $dom[$key]['style'][$prop] !== '') {
                    continue;
                }

                $dom[$key]['style'][$prop] = 'inherit';
            }

            return;
        }

        if (\in_array($fontLower, ['caption', 'icon', 'menu', 'message-box', 'small-caption', 'status-bar'], true)) {
            return;
        }

        $matches = [];
        $pattern =
            '/^(.+?[\t\n\x0B\f\r ])?'
            . '(xx-small|x-small|small|medium|large|x-large|xx-large|smaller|larger|'
            . '(?:[0-9]*+\.)?[0-9]++(?:px|pt|pc|mm|cm|in|em|rem|ex|%))'
            . '(?:[\t\n\x0B\f\r ]*\/[\t\n\x0B\f\r ]*([^\t\n\x0B\f\r ]+))?[\t\n\x0B\f\r ]+(.+)$/';
        if (AsciiPattern::matchFolded($pattern, $font, $matches) !== 1) {
            return;
        }

        $prefix = isset($matches[1]) ? \trim($matches[1]) : '';
        $size = isset($matches[2]) ? \trim($matches[2]) : '';
        $lineHeight = isset($matches[3]) ? \trim($matches[3]) : '';
        $family = isset($matches[4]) ? \trim($matches[4]) : '';

        if ($size !== '' && (!isset($dom[$key]['style']['font-size']) || $dom[$key]['style']['font-size'] === '')) {
            $dom[$key]['style']['font-size'] = $size;
        }
        if (
            $lineHeight !== ''
            && (!isset($dom[$key]['style']['line-height']) || $dom[$key]['style']['line-height'] === '')
        ) {
            $dom[$key]['style']['line-height'] = $lineHeight;
        }
        if (
            $family !== ''
            && (!isset($dom[$key]['style']['font-family']) || $dom[$key]['style']['font-family'] === '')
        ) {
            $dom[$key]['style']['font-family'] = $family;
        }

        if ($prefix === '') {
            return;
        }

        $prefixTokens = \preg_split('/[\t\n\x0B\f\r ]+/', \strtolower($prefix));
        if ($prefixTokens === false) {
            return;
        }

        foreach ($prefixTokens as $token) {
            if (
                (!isset($dom[$key]['style']['font-style']) || $dom[$key]['style']['font-style'] === '')
                && \in_array($token, ['italic', 'oblique'], true)
            ) {
                $dom[$key]['style']['font-style'] = $token;
                continue;
            }

            if (
                (!isset($dom[$key]['style']['font-weight']) || $dom[$key]['style']['font-weight'] === '')
                && (\in_array($token, ['bold', 'bolder', 'lighter'], true) || \preg_match('/^[1-9]00$/', $token) === 1)
            ) {
                $dom[$key]['style']['font-weight'] = $token;
                continue;
            }

            if (
                (!isset($dom[$key]['style']['font-stretch']) || $dom[$key]['style']['font-stretch'] === '')
                && \in_array(
                    $token,
                    [
                        'ultra-condensed',
                        'extra-condensed',
                        'condensed',
                        'semi-condensed',
                        'semi-expanded',
                        'expanded',
                        'extra-expanded',
                        'ultra-expanded',
                    ],
                    true,
                )
            ) {
                $dom[$key]['style']['font-stretch'] = $token;
            }
        }
    }

    /**
     * Parse font-family style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function parseHTMLStyleFontFamilyProperty(array &$dom, int $key, int $parentkey): void
    {
        if (
            !\is_array($dom[$key] ?? null)
            || !isset($dom[$key]['style']['font-family'])
            || $dom[$key]['style']['font-family'] === ''
        ) {
            return;
        }

        $node = &$dom[$key];
        $parentNode = $this->getHTMLDOMNode($dom, $parentkey);
        $fontFamily = \trim($dom[$key]['style']['font-family']);
        if (\strtolower($fontFamily) === 'inherit') {
            if (\is_array($parentNode)) {
                $node['fontname'] = $parentNode['fontname'];
            }
        } else {
            // Keep the raw CSS family list and defer font resolution to insert().
            $node['fontname'] = $fontFamily;
        }
    }

    /**
     * Parse list-style shorthand property.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function parseHTMLStyleListStyleShorthandProperty(array &$dom, int $key, int $parentkey): void
    {
        if (!isset($dom[$key]['style']['list-style']) || $dom[$key]['style']['list-style'] === '') {
            return;
        }

        $listStyle = \strtolower(\trim($dom[$key]['style']['list-style']));
        if ($listStyle === 'inherit') {
            $parentListType = '';
            if (isset($dom[$parentkey]['listtype']) && $dom[$parentkey]['listtype'] !== '') {
                $parentListType = \trim(\strtolower($dom[$parentkey]['listtype']));
            } elseif (
                isset($dom[$parentkey]['style']['list-style-type'])
                && $dom[$parentkey]['style']['list-style-type'] !== ''
            ) {
                $styleListType = \trim(\strtolower($dom[$parentkey]['style']['list-style-type']));
                if ($styleListType !== 'inherit') {
                    $parentListType = $styleListType;
                }
            }
            if ($parentListType !== '') {
                $dom[$key]['listtype'] = $parentListType;
                $dom[$key]['listtypeset'] = true;
            }

            $parentListPosition = '';
            if (isset($dom[$parentkey]['list-style-position']) && $dom[$parentkey]['list-style-position'] !== '') {
                $parentListPosition = \trim(\strtolower($dom[$parentkey]['list-style-position']));
            } elseif (
                isset($dom[$parentkey]['style']['list-style-position'])
                && $dom[$parentkey]['style']['list-style-position'] !== ''
            ) {
                $styleListPosition = \trim(\strtolower($dom[$parentkey]['style']['list-style-position']));
                if (\in_array($styleListPosition, ['inside', 'outside'], true)) {
                    $parentListPosition = $styleListPosition;
                }
            }
            if ($parentListPosition !== '') {
                $dom[$key]['list-style-position'] = $parentListPosition;
            }

            $parentImage = '';
            if (
                isset($dom[$parentkey]['style']['list-style-image'])
                && $dom[$parentkey]['style']['list-style-image'] !== ''
            ) {
                $parentImage = \trim($dom[$parentkey]['style']['list-style-image']);
            } elseif (isset($dom[$parentkey]['list-style-image']) && $dom[$parentkey]['list-style-image'] !== '') {
                $parentImage = \trim($dom[$parentkey]['list-style-image']);
            }

            if ($parentImage !== '') {
                $dom[$key]['list-style-image'] = $parentImage;
                $dom[$key]['style']['list-style-image'] = $parentImage;
            }
        }
    }

    /**
     * Parse list-style-type property.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function parseHTMLStyleListStyleTypeProperty(array &$dom, int $key, int $parentkey): void
    {
        if (!isset($dom[$key]['style']['list-style-type']) || $dom[$key]['style']['list-style-type'] === '') {
            return;
        }

        $dom[$key]['listtype'] = \trim(\strtolower($dom[$key]['style']['list-style-type']));
        $dom[$key]['listtypeset'] = true;
        if ($dom[$key]['listtype'] === 'inherit') {
            if (isset($dom[$parentkey]['listtype']) && $dom[$parentkey]['listtype'] !== '') {
                $dom[$key]['listtype'] = \trim(\strtolower($dom[$parentkey]['listtype']));
            } elseif (
                isset($dom[$parentkey]['style']['list-style-type'])
                && $dom[$parentkey]['style']['list-style-type'] !== ''
            ) {
                $parentListType = \trim(\strtolower($dom[$parentkey]['style']['list-style-type']));
                if ($parentListType !== 'inherit') {
                    $dom[$key]['listtype'] = $parentListType;
                }
            }
        }
    }

    /**
     * Parse list-style-position property.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function parseHTMLStyleListStylePositionProperty(array &$dom, int $key, int $parentkey): void
    {
        if (!isset($dom[$key]['style']['list-style-position']) || $dom[$key]['style']['list-style-position'] === '') {
            return;
        }

        $position = \trim(\strtolower($dom[$key]['style']['list-style-position']));
        if ($position === 'inherit') {
            if (isset($dom[$parentkey]['list-style-position']) && $dom[$parentkey]['list-style-position'] !== '') {
                $dom[$key]['list-style-position'] = \trim(\strtolower($dom[$parentkey]['list-style-position']));
            } elseif (
                isset($dom[$parentkey]['style']['list-style-position'])
                && $dom[$parentkey]['style']['list-style-position'] !== ''
            ) {
                $parentPosition = \trim(\strtolower($dom[$parentkey]['style']['list-style-position']));
                if (\in_array($parentPosition, ['inside', 'outside'], true)) {
                    $dom[$key]['list-style-position'] = $parentPosition;
                }
            }
        } elseif (\in_array($position, ['inside', 'outside'], true)) {
            $dom[$key]['list-style-position'] = $position;
        }
    }

    /**
     * Parse list-style-image property.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function parseHTMLStyleListStyleImageProperty(array &$dom, int $key, int $parentkey): void
    {
        if (!isset($dom[$key]['style']['list-style-image']) || $dom[$key]['style']['list-style-image'] === '') {
            return;
        }

        $listImage = \trim($dom[$key]['style']['list-style-image']);
        if (\strtolower($listImage) === 'inherit') {
            $parentImage = '';
            if (
                isset($dom[$parentkey]['style']['list-style-image'])
                && $dom[$parentkey]['style']['list-style-image'] !== ''
            ) {
                $parentImage = \trim($dom[$parentkey]['style']['list-style-image']);
            } elseif (isset($dom[$parentkey]['list-style-image']) && $dom[$parentkey]['list-style-image'] !== '') {
                $parentImage = \trim($dom[$parentkey]['list-style-image']);
            }

            $dom[$key]['list-style-image'] = $parentImage;
            if ($parentImage === '') {
                unset($dom[$key]['style']['list-style-image']);
            } else {
                $dom[$key]['style']['list-style-image'] = $parentImage;
            }
        } else {
            $dom[$key]['list-style-image'] = $listImage;
        }
    }

    /**
     * Parse text-indent style property.
     *
     * The value is a length or percentage, optionally followed or preceded by the
     * each-line keyword, which also indents the first line after each forced line break.
     * A declaration with an unknown token, or with the hanging keyword, is ignored.
     *
     * @param array<int, THTMLDOMNode> $dom
     *
     * @throws PdfException
     */
    protected function parseHTMLStyleTextIndentProperty(array &$dom, int $key, int $parentkey): void
    {
        if (!isset($dom[$key]['style']['text-indent']) || $dom[$key]['style']['text-indent'] === '') {
            return;
        }

        $textIndent = \strtolower(\trim($dom[$key]['style']['text-indent']));
        if ($textIndent !== 'inherit') {
            $parsed = $this->parseHTMLTextIndentValue($textIndent, $this->getHTMLNodeUnitRef($dom, $key));
            if ($parsed !== null) {
                [$dom[$key]['text-indent'], $dom[$key]['text-indent-each-line']] = $parsed;
            }

            return;
        }

        $parentTextIndent = $dom[$parentkey]['text-indent'] ?? null;
        if (\is_float($parentTextIndent)) {
            $dom[$key]['text-indent'] = $parentTextIndent;
            $dom[$key]['text-indent-each-line'] = $dom[$parentkey]['text-indent-each-line'] ?? false;
            return;
        }

        $parentStyle = \strtolower(\trim($dom[$parentkey]['style']['text-indent'] ?? ''));
        if ($parentStyle === '' || $parentStyle === 'inherit') {
            return;
        }

        $parsed = $this->parseHTMLTextIndentValue($parentStyle, $this->getHTMLNodeUnitRef($dom, $parentkey));
        if ($parsed !== null) {
            [$dom[$key]['text-indent'], $dom[$key]['text-indent-each-line']] = $parsed;
        }
    }

    /**
     * Parse a text-indent value: a length or percentage and the optional each-line keyword,
     * in any order.
     *
     * @param string $value Lower case value.
     * @param TRefUnitValues $ref Reference values for relative units.
     *
     * @return ?array{0: float, 1: bool} Indent in user units and each-line flag, or null
     *                                   when the value has an unknown token, the hanging
     *                                   keyword or no length.
     *
     * @throws PdfException
     */
    protected function parseHTMLTextIndentValue(string $value, array $ref): ?array
    {
        $length = '';
        $eachLine = false;
        $tokens = \preg_split('/[\t\n\x0B\f\r ]+/', $value);
        foreach ($tokens === false ? [] : $tokens as $token) {
            if ($token === 'each-line' && !$eachLine) {
                $eachLine = true;
                continue;
            }

            if ($length !== '' || \preg_match('/^[+-]?(\d+\.?\d*|\.\d+)([a-z%]*)$/', $token) !== 1) {
                return null;
            }

            $length = $token;
        }

        if ($length === '') {
            return null;
        }

        return [$this->toUnit($this->getUnitValuePoints($length, $ref)), $eachLine];
    }

    /**
     * Parse text-transform style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function parseHTMLStyleTextTransformProperty(array &$dom, int $key, int $parentkey): void
    {
        if (!isset($dom[$key]['style']['text-transform']) || $dom[$key]['style']['text-transform'] === '') {
            return;
        }

        $transform = \strtolower(\trim($dom[$key]['style']['text-transform']));
        if ($transform === 'inherit') {
            if (isset($dom[$parentkey]['text-transform']) && $dom[$parentkey]['text-transform'] !== '') {
                $dom[$key]['text-transform'] = \strtolower(\trim($dom[$parentkey]['text-transform']));
            } elseif (
                isset($dom[$parentkey]['style']['text-transform'])
                && $dom[$parentkey]['style']['text-transform'] !== ''
            ) {
                $parentTransform = \strtolower(\trim($dom[$parentkey]['style']['text-transform']));
                if (\in_array($parentTransform, ['uppercase', 'lowercase', 'capitalize'], true)) {
                    $dom[$key]['text-transform'] = $parentTransform;
                } elseif ($parentTransform === 'none') {
                    $dom[$key]['text-transform'] = '';
                }
            }
        } elseif ($transform === 'none') {
            $dom[$key]['text-transform'] = '';
        } elseif (\in_array($transform, ['uppercase', 'lowercase', 'capitalize'], true)) {
            $dom[$key]['text-transform'] = $transform;
        }
    }

    /**
     * Parse white-space style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function parseHTMLStyleWhiteSpaceProperty(array &$dom, int $key, int $parentkey): void
    {
        if (!isset($dom[$key]['style']['white-space']) || $dom[$key]['style']['white-space'] === '') {
            return;
        }

        $whitespace = \strtolower(\trim($dom[$key]['style']['white-space']));
        if ($whitespace === 'inherit') {
            if (isset($dom[$parentkey]['white-space']) && $dom[$parentkey]['white-space'] !== '') {
                $dom[$key]['white-space'] = \strtolower(\trim($dom[$parentkey]['white-space']));
            } elseif (
                isset($dom[$parentkey]['style']['white-space'])
                && $dom[$parentkey]['style']['white-space'] !== ''
            ) {
                $parentWhitespace = \strtolower(\trim($dom[$parentkey]['style']['white-space']));
                if (\in_array($parentWhitespace, ['normal', 'nowrap', 'pre', 'pre-wrap', 'pre-line'], true)) {
                    $dom[$key]['white-space'] = $parentWhitespace;
                }
            }
        } elseif (\in_array($whitespace, ['normal', 'nowrap', 'pre', 'pre-wrap', 'pre-line'], true)) {
            $dom[$key]['white-space'] = $whitespace;
        }
    }

    /**
     * Parse overflow-wrap style property.
     * Allows breaking long words to fit container width.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function parseHTMLStyleOverflowWrapProperty(array &$dom, int $key, int $parentkey): void
    {
        if (!isset($dom[$key]['style']['overflow-wrap']) || $dom[$key]['style']['overflow-wrap'] === '') {
            return;
        }

        $overflow = \strtolower(\trim($dom[$key]['style']['overflow-wrap']));
        if ($overflow === 'inherit') {
            if (isset($dom[$parentkey]['overflow-wrap']) && $dom[$parentkey]['overflow-wrap'] !== '') {
                $parentOverflowWrap = $dom[$parentkey]['overflow-wrap'];
                $dom[$key]['overflow-wrap'] = \strtolower(\trim($parentOverflowWrap));
            }
        } elseif (\in_array($overflow, ['normal', 'break-word'], true)) {
            $dom[$key]['overflow-wrap'] = $overflow;
        }
    }

    /**
     * Parse word-break style property.
     * Controls breaking behavior for words.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function parseHTMLStyleWordBreakProperty(array &$dom, int $key, int $parentkey): void
    {
        if (!isset($dom[$key]['style']['word-break']) || $dom[$key]['style']['word-break'] === '') {
            return;
        }

        $wordbreak = \strtolower(\trim($dom[$key]['style']['word-break']));
        if ($wordbreak === 'inherit') {
            if (isset($dom[$parentkey]['word-break']) && $dom[$parentkey]['word-break'] !== '') {
                $parentWordBreak = $dom[$parentkey]['word-break'];
                $dom[$key]['word-break'] = \strtolower(\trim($parentWordBreak));
            }
        } elseif (\in_array($wordbreak, ['normal', 'break-all', 'break-word', 'keep-all'], true)) {
            $dom[$key]['word-break'] = $wordbreak;
        }
    }

    /**
     * Reference values to resolve CSS units.
     *
     * The font-relative units em, ex and ch refer to $fontsize and rem to $rootsize.
     *
     * @param float $fontsize Font size in points the font-relative units refer to.
     * @param float $rootsize Root element font size in points the rem unit refers to.
     * @param float $parent Value the percentage unit refers to.
     *
     * @return TRefUnitValues
     */
    protected function getHTMLUnitRef(float $fontsize, float $rootsize = 0.0, float $parent = 0.0): array
    {
        $ref = self::REFUNITVAL;
        $ref['parent'] = $parent;
        if ($fontsize <= 0) {
            return $ref;
        }

        $ref['font']['size'] = $fontsize;
        $ref['font']['rootsize'] = $rootsize > 0 ? $rootsize : $fontsize;
        $ref['font']['xheight'] = $fontsize / 2;
        $ref['font']['zerowidth'] = $fontsize / 3;
        return $ref;
    }

    /**
     * Reference values to resolve CSS units of a DOM element from its own font size.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param int $key ID of the element providing the font-relative reference size.
     * @param float $parent Value the percentage unit refers to.
     *
     * @return TRefUnitValues
     */
    protected function getHTMLNodeUnitRef(array $dom, int $key, float $parent = 0.0): array
    {
        return $this->getHTMLUnitRef(
            isset($dom[$key]['fontsize']) ? \floatval($dom[$key]['fontsize']) : 0.0,
            isset($dom[0]['fontsize']) ? \floatval($dom[0]['fontsize']) : 0.0,
            $parent,
        );
    }

    /**
     * Parse font-size style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     *
     * @throws PdfException
     */
    protected function parseHTMLStyleFontSizeProperty(array &$dom, int $key, int $parentkey): void
    {
        if (!isset($dom[$key]['style']['font-size']) || $dom[$key]['style']['font-size'] === '') {
            return;
        }

        $fsize = \strtolower(\trim($dom[$key]['style']['font-size']));
        $parentNode = $this->getHTMLDOMNode($dom, $parentkey);
        if ($fsize === 'inherit') {
            if (\is_array($parentNode)) {
                $dom[$key]['fontsize'] = $parentNode['fontsize'];

                if (isset($parentNode['style']['font-size']) && $parentNode['style']['font-size'] !== '') {
                    $parentFontSize = \strtolower(\trim($parentNode['style']['font-size']));
                    if ($parentFontSize !== 'inherit') {
                        $rootNode = $this->getHTMLDOMNode($dom, 0);
                        $rootsize = \is_array($rootNode) ? \floatval($rootNode['fontsize']) : 0.0;
                        $ref = $this->getHTMLUnitRef($rootsize, $rootsize, $rootsize);
                        $dom[$key]['fontsize'] = $this->getFontValuePoints($parentFontSize, $ref, 'pt');
                    }
                }
            }
        } else {
            $parentsize = \is_array($parentNode) ? \floatval($parentNode['fontsize']) : 0.0;
            // The font-relative units of font-size refer to the parent font size.
            $ref = $this->getHTMLNodeUnitRef($dom, $parentkey, $parentsize);
            $dom[$key]['fontsize'] = $this->getFontValuePoints($fsize, $ref, 'pt');
        }
    }

    /**
     * Parse font-size-adjust style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function parseHTMLStyleFontSizeAdjustProperty(array &$dom, int $key, int $parentkey): void
    {
        if (!isset($dom[$key]['style']['font-size-adjust']) || $dom[$key]['style']['font-size-adjust'] === '') {
            return;
        }

        $adjustRaw = \trim($dom[$key]['style']['font-size-adjust']);
        $adjust = \strtolower($adjustRaw);
        if ($adjust === 'inherit') {
            if (isset($dom[$parentkey]['font-size-adjust'])) {
                $dom[$key]['font-size-adjust'] = $dom[$parentkey]['font-size-adjust'];
            }
            return;
        }

        if ($adjust === 'none') {
            $dom[$key]['font-size-adjust'] = 'none';
            return;
        }

        if (\preg_match('/^[+\-]?(?:\d+\.?\d*|\d*\.\d+)$/', $adjustRaw) === 1) {
            $adjustValue = \filter_var($adjustRaw, FILTER_VALIDATE_FLOAT);
            if ($adjustValue !== false && $adjustValue >= 0.0) {
                $dom[$key]['font-size-adjust'] = $adjustValue;
            }
        }
    }

    /**
     * Parse font-stretch style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     *
     * @throws PdfException
     */
    protected function parseHTMLStyleFontStretchProperty(array &$dom, int $key, int $parentkey): void
    {
        if (!isset($dom[$key]['style']['font-stretch']) || $dom[$key]['style']['font-stretch'] === '') {
            return;
        }

        $fontStretch = \strtolower(\trim($dom[$key]['style']['font-stretch']));
        $parentNode = $this->getHTMLDOMNode($dom, $parentkey);
        $parentStretch = 100.0;
        if (\is_array($parentNode)) {
            $parentStretch = \floatval($parentNode['font-stretch']);
            if (isset($parentNode['style']['font-stretch']) && $parentNode['style']['font-stretch'] !== '') {
                $parentStretchStyle = \strtolower(\trim($parentNode['style']['font-stretch']));
                if ($parentStretchStyle !== 'inherit') {
                    $parentStretch = $this->getTAFontStretching($parentStretchStyle, 100.0);
                }
            }
        }
        $dom[$key]['font-stretch'] = $this->getTAFontStretching($fontStretch, $parentStretch);
    }

    /**
     * Parse letter-spacing style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     *
     * @throws PdfException
     */
    protected function parseHTMLStyleLetterSpacingProperty(array &$dom, int $key, int $parentkey): void
    {
        if (!isset($dom[$key]['style']['letter-spacing']) || $dom[$key]['style']['letter-spacing'] === '') {
            return;
        }

        $letterSpacing = \strtolower(\trim($dom[$key]['style']['letter-spacing']));
        $parentNode = $dom[$parentkey] ?? [];
        $parentStyle = isset($parentNode['style']) ? $parentNode['style'] : [];

        $parentLetterSpacing = 0.0;
        if (isset($parentNode['letter-spacing'])) {
            $parentSpacingValue = $parentNode['letter-spacing'];
            $parentLetterSpacing = \floatval($parentSpacingValue);
        }

        if (
            $parentLetterSpacing === 0.0
            && isset($parentStyle['letter-spacing'])
            && $parentStyle['letter-spacing'] !== ''
        ) {
            $parentSpacingStyle = \strtolower(\trim($parentStyle['letter-spacing']));
            if ($parentSpacingStyle !== 'inherit') {
                $parentLetterSpacing = $this->getTALetterSpacing($parentSpacingStyle, 0.0);
            }
        }
        $dom[$key]['letter-spacing'] = $this->getTALetterSpacing($letterSpacing, $parentLetterSpacing);
    }

    /**
     * Parse word-spacing style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     *
     * @throws PdfException
     */
    protected function parseHTMLStyleWordSpacingProperty(array &$dom, int $key, int $parentkey): void
    {
        if (!isset($dom[$key]['style']['word-spacing']) || $dom[$key]['style']['word-spacing'] === '') {
            return;
        }

        $spacing = \strtolower(\trim($dom[$key]['style']['word-spacing']));
        $parentNode = $dom[$parentkey] ?? [];
        $parentStyle = isset($parentNode['style']) ? $parentNode['style'] : [];

        $parentWordSpacing = 0.0;
        if (isset($parentNode['word-spacing'])) {
            $parentSpacingValue = $parentNode['word-spacing'];
            $parentWordSpacing = \floatval($parentSpacingValue);
        }

        if ($parentWordSpacing === 0.0 && isset($parentStyle['word-spacing']) && $parentStyle['word-spacing'] !== '') {
            $parentSpacingStyle = \strtolower(\trim($parentStyle['word-spacing']));
            if ($parentSpacingStyle !== 'inherit') {
                if ($parentSpacingStyle === 'normal') {
                    $parentWordSpacing = 0.0;
                } else {
                    $parentWordSpacing = $this->toUnit($this->getUnitValuePoints($parentSpacingStyle, $this->getHTMLNodeUnitRef(
                        $dom,
                        $parentkey,
                    )));
                }
            }
        }
        if ($spacing === 'inherit') {
            $dom[$key]['word-spacing'] = $parentWordSpacing;
        } elseif ($spacing === 'normal') {
            $dom[$key]['word-spacing'] = 0.0;
        } else {
            $dom[$key]['word-spacing'] = $this->toUnit($this->getUnitValuePoints($spacing, $this->getHTMLNodeUnitRef(
                $dom,
                $key,
                $parentWordSpacing,
            )));
        }
    }

    /**
     * Parse line-height style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     *
     * @throws PdfException
     */
    protected function parseHTMLStyleLineHeightProperty(array &$dom, int $key, int $parentkey): void
    {
        if (
            !\is_array($dom[$key] ?? null)
            || !isset($dom[$key]['style']['line-height'])
            || $dom[$key]['style']['line-height'] === ''
        ) {
            return;
        }

        $node = &$dom[$key];
        $lineheight = \strtolower(\trim($dom[$key]['style']['line-height']));
        $rootLineHeight = isset($dom[0]['line-height']) ? $dom[0]['line-height'] : 1.0;
        $rootsize = \floatval($this->getHTMLDOMNode($dom, 0)['fontsize'] ?? 0.0);
        $parentLineHeight = isset($dom[$parentkey]['line-height']) ? $dom[$parentkey]['line-height'] : $rootLineHeight;
        $parentLineHeightAbsolute = isset($dom[$parentkey]['line-height-absolute'])
            ? $dom[$parentkey]['line-height-absolute']
            : null;
        $parentLineHeightFontSizeBasis = isset($dom[$parentkey]['line-height-font-size-basis'])
            ? $dom[$parentkey]['line-height-font-size-basis']
            : null;

        switch ($lineheight) {
            // A normal line height. This is default
            case 'normal':
                $node['line-height'] = $rootLineHeight;
                if (isset($node['line-height-absolute'])) {
                    unset($node['line-height-absolute']);
                }
                if (isset($node['line-height-font-size-basis'])) {
                    unset($node['line-height-font-size-basis']);
                }
                break;
            case 'inherit':
                $node['line-height'] = $parentLineHeight;
                if (\is_float($parentLineHeightAbsolute)) {
                    $node['line-height-absolute'] = $parentLineHeightAbsolute;
                } elseif (isset($node['line-height-absolute'])) {
                    unset($node['line-height-absolute']);
                }
                if (\is_bool($parentLineHeightFontSizeBasis)) {
                    $node['line-height-font-size-basis'] = $parentLineHeightFontSizeBasis;
                } elseif (isset($node['line-height-font-size-basis'])) {
                    unset($node['line-height-font-size-basis']);
                }
                break;
            default:
                if (\is_numeric($lineheight)) {
                    // Unitless number: multiplier applied to the effective font size.
                    $node['line-height'] = \floatval($lineheight);
                    $node['line-height-font-size-basis'] = true;
                    if (isset($node['line-height-absolute'])) {
                        unset($node['line-height-absolute']);
                    }

                    /** @var array<int, THTMLDOMNode> $dom */
                } elseif (\substr($lineheight, -1) === '%') {
                    // Percentage: store as a dimensionless ratio (150% -> 1.5).
                    $pctMatch = [];
                    if (
                        \preg_match('/^([0-9.+\-]+)[\t\n\x0B\f\r ]*%$/', $lineheight, $pctMatch) === 1
                        && isset($pctMatch[1])
                    ) {
                        $node['line-height'] = \floatval($pctMatch[1]) / 100.0;
                        $node['line-height-font-size-basis'] = true;
                    }
                    if (isset($node['line-height-absolute'])) {
                        unset($node['line-height-absolute']);
                    }

                    /** @var array<int, THTMLDOMNode> $dom */
                } else {
                    // Absolute unit (pt, mm, ...): keep explicit length in points.
                    $fontsize = isset($node['fontsize']) ? \floatval($node['fontsize']) : 0.0;
                    $lhpts = $this->getUnitValuePoints($lineheight, $this->getHTMLUnitRef($fontsize, $rootsize));
                    $node['line-height'] = $fontsize > 0 ? $lhpts / $fontsize : 1.0;
                    $node['line-height-absolute'] = $lhpts;
                    if (isset($node['line-height-font-size-basis'])) {
                        unset($node['line-height-font-size-basis']);
                    }

                    /** @var array<int, THTMLDOMNode> $dom */
                }
        }
    }

    /**
     * Parse font-weight style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function parseHTMLStyleFontWeightProperty(array &$dom, int $key, int $parentkey): void
    {
        if (!isset($dom[$key]['style']['font-weight']) || $dom[$key]['style']['font-weight'] === '') {
            return;
        }

        $node = $this->getHTMLDOMNode($dom, $key);
        if ($node === null) {
            return;
        }

        $fontstyle = $node['fontstyle'];
        unset($node);
        $fontWeight = \strtolower(\trim($dom[$key]['style']['font-weight']));
        if ($fontWeight === 'inherit') {
            $parentNode = $dom[$parentkey] ?? [];
            $parentStyle = isset($parentNode['style']) ? $parentNode['style'] : [];

            $parentBold = isset($parentNode['fontstyle']) && \str_contains($parentNode['fontstyle'], 'B');
            if (!$parentBold && isset($parentStyle['font-weight']) && $parentStyle['font-weight'] !== '') {
                $parentWeight = \strtolower(\trim($parentStyle['font-weight']));
                $parentBold =
                    \is_numeric($parentWeight) && (int) $parentWeight >= 600
                    || $parentWeight !== '' && $parentWeight[0] === 'b';
            }
            if ($parentBold) {
                if (!\str_contains($fontstyle, 'B')) {
                    $fontstyle .= 'B';
                }
            } elseif (\str_contains($fontstyle, 'B')) {
                $fontstyle = \str_replace('B', '', $fontstyle);
            }
        } elseif (\is_numeric($fontWeight)) {
            if ((int) $fontWeight >= 600) {
                $fontstyle .= 'B';
            } else {
                $fontstyle = \str_replace('B', '', $fontstyle);
            }
        } elseif ($fontWeight !== '' && $fontWeight[0] === 'n') {
            if (\str_contains($fontstyle, 'B')) {
                $fontstyle = \str_replace('B', '', $fontstyle);
            }
        } elseif ($fontWeight !== '' && $fontWeight[0] === 'b') {
            $fontstyle .= 'B';
        }

        $dom[$key]['fontstyle'] = $fontstyle;
    }

    /**
     * Parse font-style style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function parseHTMLStyleFontStyleProperty(array &$dom, int $key, int $parentkey): void
    {
        if (!isset($dom[$key]['style']['font-style']) || $dom[$key]['style']['font-style'] === '') {
            return;
        }

        $node = $this->getHTMLDOMNode($dom, $key);
        if ($node === null) {
            return;
        }

        $fontstyle = $node['fontstyle'];
        unset($node);
        $fontStyle = \strtolower(\trim($dom[$key]['style']['font-style']));
        if ($fontStyle === 'inherit') {
            if (isset($dom[$parentkey]['fontstyle']) && $dom[$parentkey]['fontstyle'] !== '') {
                $fontstyle = $dom[$parentkey]['fontstyle'];
            } elseif (
                isset($dom[$parentkey]['style']['font-style'])
                && $dom[$parentkey]['style']['font-style'] !== ''
            ) {
                $parentFontStyle = \strtolower(\trim($dom[$parentkey]['style']['font-style']));
                if ($parentFontStyle === 'normal') {
                    $fontstyle = \str_replace('I', '', $fontstyle);
                } elseif ($parentFontStyle !== '' && ($parentFontStyle[0] === 'i' || $parentFontStyle[0] === 'o')) {
                    if (!\str_contains($fontstyle, 'I')) {
                        $fontstyle .= 'I';
                    }
                }
            }
        } elseif ($fontStyle === 'normal') {
            $fontstyle = \str_replace('I', '', $fontstyle);
        } elseif ($fontStyle !== '' && ($fontStyle[0] === 'i' || $fontStyle[0] === 'o')) {
            if (!\str_contains($fontstyle, 'I')) {
                $fontstyle .= 'I';
            }
        }

        $dom[$key]['fontstyle'] = $fontstyle;
    }

    /**
     * Parse font-variant style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function parseHTMLStyleFontVariantProperty(array &$dom, int $key, int $parentkey): void
    {
        if (!isset($dom[$key]['style']['font-variant']) || $dom[$key]['style']['font-variant'] === '') {
            return;
        }

        $variant = \strtolower(\trim($dom[$key]['style']['font-variant']));
        if ($variant === 'inherit') {
            if (isset($dom[$parentkey]['font-variant']) && $dom[$parentkey]['font-variant'] !== '') {
                $dom[$key]['font-variant'] = $dom[$parentkey]['font-variant'];
            }
            return;
        }

        if (\in_array($variant, ['normal', 'small-caps'], true)) {
            $dom[$key]['font-variant'] = $variant;
        }
    }

    /**
     * Parse color style property.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function parseHTMLStyleColorProperty(array &$dom, int $key, int $parentkey): void
    {
        if (isset($dom[$key]['style']['color']) && $dom[$key]['style']['color'] !== '') {
            $fontColor = \trim($dom[$key]['style']['color']);
            if (\strtolower($fontColor) === 'inherit') {
                if (isset($dom[$parentkey]['fgcolor']) && $dom[$parentkey]['fgcolor'] !== '') {
                    $dom[$key]['fgcolor'] = $dom[$parentkey]['fgcolor'];
                } elseif (isset($dom[$parentkey]['style']['color']) && $dom[$parentkey]['style']['color'] !== '') {
                    $parentColor = \trim($dom[$parentkey]['style']['color']);
                    if (\strtolower($parentColor) !== 'inherit') {
                        $dom[$key]['fgcolor'] = $this->getCSSColor($parentColor);
                    }
                }
            } else {
                $dom[$key]['fgcolor'] = $this->getCSSColor($fontColor);
            }
        } elseif ($dom[$key]['value'] === 'a') {
            $dom[$key]['fgcolor'] = 'blue';
        }
    }
}
