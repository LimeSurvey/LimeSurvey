<?php

declare(strict_types=1);

/**
 * Selector.php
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

/**
 * Com\Tecnick\Pdf\HTML\Selector
 *
 * CSS selector matching against the HTML DOM.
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
 * @phpstan-import-type THTMLCSSRuleIndex from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type TCSSData from \Com\Tecnick\Pdf\CSS
 */
trait Selector
{
    /**
     * Returns the styles array that apply for the selected HTML tag.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param array<string, string> $css
     * @param int $key Key of the current HTML tag.
     */
    public function getHTMLDOMCSSData(array &$dom, array $css, int $key): void
    {
        /** @var array<TCSSData> $ret */
        $ret = [];
        /** @var array<TCSSData> $pseudobefore */
        $pseudobefore = [];
        /** @var array<TCSSData> $pseudoafter */
        $pseudoafter = [];
        /** @var array<TCSSData> $pseudomarker */
        $pseudomarker = [];
        /** @var array<string> $selectors */
        $selectors = [];

        $parentkey = -1;
        if (isset($dom[$key]['parent'])) {
            $parentkey = (int) $dom[$key]['parent'];
        }

        // get all styles that apply, checking only the rules that can match the tag,
        // classes and id of the element, in stylesheet order
        $index = $this->getHTMLCSSRuleIndex($css);
        foreach ($this->getHTMLCSSCandidateRules($dom, $key, $index['buckets']) as $ruleidx) {
            $rule = $index['rules'][$ruleidx] ?? null;
            if ($rule === null || !$this->isValidCSSSelectorForTag($dom, $key, $rule['match'])) {
                continue;
            }

            $entry = [
                'k' => $rule['k'],
                's' => $rule['s'],
                'c' => $rule['c'],
            ];
            if ($rule['pseudo'] === '') {
                $ret[] = $entry;
                $selectors[] = $rule['k'];
            } elseif ($rule['pseudo'] === 'before') {
                $pseudobefore[] = $entry;
            } elseif ($rule['pseudo'] === 'after') {
                $pseudoafter[] = $entry;
            } elseif (($dom[$key]['value'] ?? '') === 'li') {
                // Only apply marker styles to li elements
                $pseudomarker[] = $entry;
            }
        }

        $inlineStyle = '';
        if (
            isset($dom[$key]['attribute'])
            && $dom[$key]['attribute'] !== []
            && isset($dom[$key]['attribute']['data-tcpdf-inline-style'])
        ) {
            $inlineStyle = $dom[$key]['attribute']['data-tcpdf-inline-style'];
        } elseif (
            isset($dom[$key]['attribute'])
            && $dom[$key]['attribute'] !== []
            && isset($dom[$key]['attribute']['style'])
        ) {
            $inlineStyle = $dom[$key]['attribute']['style'];
        }

        if ($inlineStyle !== '') {
            // attach inline style (latest properties have high priority)
            // Use maximum source order for inline styles to ensure they override stylesheet rules
            $ret[] = [
                'k' => '',
                's' => (string) \Com\Tecnick\Pdf\CSS\CascadeContext::getInlineStyleSourceOrder(),
                'c' => $inlineStyle,
            ];
        }
        // order the css array to account for specificity
        $cssordered = [];
        foreach ($ret as $idx => $val) {
            // If specificity already contains source order (new format with underscore),
            // use it directly; otherwise append the per-element index for backward compatibility
            if (\str_contains($val['s'], '_')) {
                // New format: specificity is already a sort key
                $skey = $val['s'];
            } else {
                // Backward compatibility: append per-element index
                $skey = \sprintf('%s_%04d', $val['s'], $idx);
            }
            $cssordered[$skey] = $val;
        }

        if (!\is_array($dom[$key] ?? null)) {
            return;
        }

        $node = &$dom[$key];
        if ($selectors !== []) {
            $node['csssel'] = $selectors;
        }
        if ($cssordered !== []) {
            // sort selectors alphabetically to account for specificity
            \ksort($cssordered, SORT_STRING);
            $node['cssdata'] = $cssordered;
        }

        if ($pseudobefore !== []) {
            $beforeordered = [];
            foreach ($pseudobefore as $idx => $val) {
                $beforeordered[\sprintf('%s_%04d', $val['s'], $idx)] = $val;
            }
            \ksort($beforeordered, SORT_STRING);

            $attributes = $node['attribute'] ?? [];
            $attributes['pseudo-before-style'] = $this->implodeCSSData($beforeordered);
            $node['attribute'] = $attributes;
        }

        if ($pseudoafter !== []) {
            $afterordered = [];
            foreach ($pseudoafter as $idx => $val) {
                $afterordered[\sprintf('%s_%04d', $val['s'], $idx)] = $val;
            }
            \ksort($afterordered, SORT_STRING);

            $attributes = $node['attribute'] ?? [];
            $attributes['pseudo-after-style'] = $this->implodeCSSData($afterordered);
            $node['attribute'] = $attributes;
        }

        if ($pseudomarker !== []) {
            $markerordered = [];
            foreach ($pseudomarker as $idx => $val) {
                $markerordered[\sprintf('%s_%04d', $val['s'], $idx)] = $val;
            }
            \ksort($markerordered, SORT_STRING);
            // Filter marker styles to only supported properties
            $mergedMarkerstyles = $this->implodeCSSData($markerordered);
            $parsedMarkerstyles = $this->parseHTMLStyleDeclarationMap($mergedMarkerstyles);
            $filtered = $this->filterHTMLMarkerStyles($parsedMarkerstyles);
            if ($filtered !== []) {
                $attributes = $node['attribute'] ?? [];
                $attributes['pseudo-marker-style'] = $filtered;
                $node['attribute'] = $attributes;
            }
        }
    }

    /**
     * Returns the rules of a stylesheet and the keys of the rules grouped by the class,
     * id or tag an element needs to match them ('c:', 'i:' and 't:' prefixes; '*' for
     * the rules that every element can match). The index of the last stylesheet is
     * kept.
     *
     * @param array<string, string> $css
     *
     * @return THTMLCSSRuleIndex
     */
    protected function getHTMLCSSRuleIndex(array $css): array
    {
        if ($this->htmlCSSRuleIndex !== null && $this->htmlCSSRuleIndex['css'] === $css) {
            return $this->htmlCSSRuleIndex;
        }

        $rules = [];
        $buckets = [];
        foreach ($css as $selector => $style) {
            $pos = \strpos($selector, ' ');
            if ($pos === false) {
                continue;
            }

            $specificity = \substr($selector, 0, $pos);
            $selector = \substr($selector, $pos);
            $match = $selector;
            $pseudo = '';
            $pseudomatch = [];
            if (
                AsciiPattern::matchFolded('/^(.*)::(before|after|marker)[\t\n\x0B\f\r ]*$/', $selector, $pseudomatch)
                === 1
            ) {
                $match = isset($pseudomatch[1]) ? \trim($pseudomatch[1]) : '';
                $pseudo = isset($pseudomatch[2]) ? \strtolower($pseudomatch[2]) : '';
                if ($match === '') {
                    continue;
                }
            }

            $buckets[$this->getHTMLCSSRuleBucket($match)][] = \count($rules);
            $rules[] = ['k' => $selector, 's' => $specificity, 'c' => $style, 'match' => $match, 'pseudo' => $pseudo];
        }

        $this->htmlCSSRuleIndex = ['css' => $css, 'rules' => $rules, 'buckets' => $buckets];

        return $this->htmlCSSRuleIndex;
    }

    /**
     * Returns the bucket of a selector in the rule index: the first class or the id of
     * its last compound, else its tag name, else '*'. A selector whose last compound
     * cannot be parsed goes to '*'.
     */
    protected function getHTMLCSSRuleBucket(string $selector): string
    {
        $parsed = $this->parseHTMLSelectorLastCompound($selector);
        if ($parsed === null) {
            return '*';
        }

        $attrib = $parsed['attrib'];
        $tokens = [];
        $count = $attrib === '' ? 0 : \preg_match_all(self::HTML_SELECTOR_TOKEN_PATTERN, $attrib, $tokens);
        $tokenList = $count !== false && $count > 0 ? $tokens[0] ?? [] : [];
        if ($tokenList !== [] && \implode('', $tokenList) === $attrib) {
            $classname = '';
            $selectorid = '';
            foreach ($tokenList as $token) {
                if ($classname === '' && $token[0] === '.') {
                    $classname = \strtolower($this->decodeHTMLCSSIdentifier(\substr($token, 1)));
                } elseif ($selectorid === '' && $token[0] === '#') {
                    $selectorid = \strtolower($this->decodeHTMLCSSIdentifier(\substr($token, 1)));
                }
            }

            if ($classname !== '') {
                return 'c:' . $classname;
            }

            if ($selectorid !== '') {
                return 'i:' . $selectorid;
            }
        }

        return $parsed['tag'] === '*' ? '*' : 't:' . $parsed['tag'];
    }

    /**
     * Returns the keys of the rules an element can match, in stylesheet order.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param array<string, list<int>> $buckets Rule keys by bucket (see getHTMLCSSRuleIndex()).
     *
     * @return list<int>
     */
    protected function getHTMLCSSCandidateRules(array &$dom, int $key, array $buckets): array
    {
        $names = ['*', 't:' . \strtolower($dom[$key]['value'] ?? '')];
        $attr = $dom[$key]['attribute'] ?? [];
        if (isset($attr['id']) && \is_string($attr['id']) && $attr['id'] !== '') {
            $names[] = 'i:' . \strtolower($attr['id']);
        }

        if (isset($attr['class']) && \is_string($attr['class']) && $attr['class'] !== '') {
            foreach (\explode(' ', \strtolower($attr['class'])) as $classname) {
                $names[] = 'c:' . $classname;
            }
        }

        $candidates = [];
        foreach (\array_unique($names) as $name) {
            foreach ($buckets[$name] ?? [] as $ruleidx) {
                $candidates[$ruleidx] = true;
            }
        }

        \ksort($candidates);

        return \array_keys($candidates);
    }

    /**
     * Splits a CSS selector into its last compound selector and the part before it.
     * Results are kept in a bounded cache by selector string.
     *
     * @return ?array{selector: string, operator: string, tag: string, attrib: string, offset: int}
     *     The normalized selector, the combinator before the last compound, its tag
     *     name ('*' for any), its lowercase suffix (classes, id, attributes and
     *     pseudo-classes) and the length of the part before it; null when the
     *     selector has no compound.
     */
    protected function parseHTMLSelectorLastCompound(string $selector): ?array
    {
        if (\array_key_exists($selector, $this->htmlSelectorParseCache)) {
            return $this->htmlSelectorParseCache[$selector];
        }

        if (\count($this->htmlSelectorParseCache) >= self::HTML_SELECTOR_PARSE_CACHE_SIZE) {
            $this->htmlSelectorParseCache = [];
        }

        $parsed = null;
        $sel = \trim($selector);
        if ($sel !== '') {
            $sel = \preg_replace('/\\\\(?:\r\n|\r|\n|\f)/', '', $sel) ?? $sel;
            $sel = $this->escapeHTMLSelectorFunctionalOperators($sel);
            $sel = \preg_replace('/[\t\n\x0B\f\r ]*([>+~])[\t\n\x0B\f\r ]*/', '\\1', $sel) ?? '';
            $sel = ' ' . \ltrim($sel);
            $sel =
                \preg_replace('/([\>\+\~\t\n\x0B\f\r ]{1})([\.]{1})([^\>\+\~\t\n\x0B\f\r ]*)/s', '\\1*.\\3', $sel)
                ?? '';
            $sel =
                \preg_replace('/([\>\+\~\t\n\x0B\f\r ]{1})([\#]{1})([^\>\+\~\t\n\x0B\f\r ]*)/s', '\\1*#\\3', $sel)
                ?? '';
            $sel = \preg_replace('/([\>\+\~\t\n\x0B\f\r ]{1})(\[)/s', '\\1*\\2', $sel) ?? '';
            $matches = [];
            $count = \preg_match_all(
                '/([\>\+\~\s]{1})(\*|(?:\\\\.|[\p{L}\p{N}_-])+)([^\>\+\~\s]*)/su',
                $sel,
                $matches,
                PREG_PATTERN_ORDER,
            );
            if ($count !== false && $count > 0) {
                $operators = isset($matches[1]) ? $matches[1] : [];
                $lasttags = isset($matches[2]) ? $matches[2] : [];
                $attribs = isset($matches[3]) ? $matches[3] : [];
                $operator = \array_pop($operators) ?? '';
                $lasttagRaw = \array_pop($lasttags) ?? '';
                $attribRaw = \array_pop($attribs) ?? '';
                $attrib = $this->unescapeHTMLSelectorFunctionalOperators(\strtolower(\trim($attribRaw)));
                $parsed = [
                    'selector' => $sel,
                    'operator' => $operator,
                    'tag' => \strtolower($this->decodeHTMLCSSIdentifier(\trim($lasttagRaw))),
                    'attrib' => $attrib,
                    'offset' => \strlen($sel) - \strlen($operator . $lasttagRaw . $attribRaw),
                ];
            }
        }

        $this->htmlSelectorParseCache[$selector] = $parsed;

        return $parsed;
    }

    /**
     * Returns true if the CSS selector is valid for the selected HTML tag.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param int $key key of the current HTML tag
     * @param string $selector CSS selector string
     *
     * @return bool True if the selector is valid, false otherwise
     */
    public function isValidCSSSelectorForTag(array &$dom, int $key, string $selector): bool
    {
        $ret = false;
        $parsed = $this->parseHTMLSelectorLastCompound($selector);
        if ($parsed === null) {
            return false;
        }

        $tag = \strtolower($dom[$key]['value'] ?? '');
        $operator = $parsed['operator'];
        $lasttag = $parsed['tag'];
        if ($lasttag !== '*' && $lasttag !== $tag) {
            return $ret;
        }
        $class = [];
        if (
            isset($dom[$key]['attribute']['class'])
            && \is_string($dom[$key]['attribute']['class'])
            && $dom[$key]['attribute']['class'] !== ''
        ) {
            $class = \explode(' ', \strtolower($dom[$key]['attribute']['class']));
        }
        $idattr = '';
        if (
            isset($dom[$key]['attribute']['id'])
            && \is_string($dom[$key]['attribute']['id'])
            && $dom[$key]['attribute']['id'] !== ''
        ) {
            $idattr = \strtolower($dom[$key]['attribute']['id']);
        }
        // the last element on selector is our tag or 'any tag'
        $attrib = $parsed['attrib'];
        $selector = $parsed['selector'];
        $offset = $parsed['offset'];
        if ($offset < 0) {
            return $ret;
        }
        if ($attrib === '') {
            $ret = true;
        } else {
            $ret = $this->matchesHTMLSelectorSuffix($dom, $key, $attrib, $class, $idattr);
        }

        if ($ret && $offset > 0) {
            $ret = false;
            // check remaining selector part
            $selector = \substr($selector, 0, $offset);
            $selector = $this->unescapeHTMLSelectorFunctionalOperators($selector);
            switch ($operator) {
                case ' ': // descendant of an element
                    while (true) {
                        $node = $this->getHTMLDOMNode($dom, $key);
                        if (!\is_array($node)) {
                            break;
                        }

                        $parent = $node['parent'];
                        if ($parent <= 0) {
                            break;
                        }

                        if ($this->isValidCSSSelectorForTag($dom, $parent, $selector)) {
                            $ret = true;
                            break;
                        } else {
                            $key = $parent;
                        }
                    }
                    break;
                case '>': // child of an element
                    $parent = $dom[$key]['parent'] ?? null;
                    if ($parent !== null) {
                        $ret = $this->isValidCSSSelectorForTag($dom, $parent, $selector);
                    }
                    break;
                case '+': // immediately preceded by an element
                    $sibling = $this->getHTMLPreviousOpeningSibling($dom, $key);
                    if ($sibling !== null) {
                        $ret = $this->isValidCSSSelectorForTag($dom, $sibling, $selector);
                    }
                    break;
                case '~': // preceded by an element
                    $ret = false;
                    foreach ($this->getHTMLOpeningSiblingKeys($dom, $key) as $sibling) {
                        if ($sibling >= $key) {
                            continue;
                        }

                        if ($this->isValidCSSSelectorForTag($dom, $sibling, $selector)) {
                            $ret = true;
                            break;
                        }
                    }
                    break;
            }
        }

        return $ret;
    }

    /**
     * Match selector suffix (.class, #id, [attr], pseudo-class) for the current tag.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param array<string> $class
     */
    protected function matchesHTMLSelectorSuffix(
        array &$dom,
        int $key,
        string $attrib,
        array $class,
        string $idattr,
    ): bool {
        $tokens = [];
        if (\preg_match_all(self::HTML_SELECTOR_TOKEN_PATTERN, $attrib, $tokens) === 0) {
            return false;
        }

        $tokenList = isset($tokens[0]) ? \array_values($tokens[0]) : [];
        if ($tokenList === []) {
            return false;
        }

        $suffix = \implode('', $tokenList);
        if ($suffix !== $attrib) {
            // The suffix contains unsupported or malformed fragments.
            return false;
        }

        foreach ($tokenList as $token) {
            if ($token[0] === '.') {
                $classname = \strtolower($this->decodeHTMLCSSIdentifier(\substr($token, 1)));
                if (!\in_array($classname, $class, true)) {
                    return false;
                }

                continue;
            }

            if ($token[0] === '#') {
                $selectorid = \strtolower($this->decodeHTMLCSSIdentifier(\substr($token, 1)));
                if ($selectorid !== $idattr) {
                    return false;
                }

                continue;
            }

            if ($token[0] === '[') {
                if (!$this->matchesHTMLSelectorAttribute($dom, $key, $token)) {
                    return false;
                }

                continue;
            }

            if ($token[0] === ':') {
                if (!$this->matchesHTMLPseudoClass($dom, $key, $token)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Match attribute selector token against current tag attributes.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function matchesHTMLSelectorAttribute(array &$dom, int $key, #[\SensitiveParameter] string $token): bool
    {
        $attrmatch = [];
        if (
            \preg_match(
                '/\[([^\t\n\x0B\f\r \~\^\$\*\|\]=]+)[\t\n\x0B\f\r ]*([\~\^\$\*\|\=]*)[\t\n\x0B\f\r ]*(?:"([^"]*)"|\'([^\']*)\'|([^\]]*))?\]/',
                $token,
                $attrmatch,
            ) === 0
        ) {
            return false;
        }

        $attrName = isset($attrmatch[1]) ? $attrmatch[1] : '';
        $att = \strtolower($this->decodeHTMLCSSIdentifier($attrName));
        $val = '';
        if (isset($attrmatch[3]) && $attrmatch[3] !== '') {
            $val = $attrmatch[3];
        } elseif (isset($attrmatch[4]) && $attrmatch[4] !== '') {
            $val = $attrmatch[4];
        } elseif (isset($attrmatch[5])) {
            $val = \trim($attrmatch[5]);
        }
        $val = $this->decodeHTMLCSSIdentifier($val);
        if (!isset($dom[$key]['attribute'][$att]) || $dom[$key]['attribute'][$att] === '') {
            return false;
        }

        $current = $dom[$key]['attribute'][$att];
        if (!\is_string($current)) {
            return false;
        }

        $qval = \preg_quote(\strtolower($val), '/');
        $dashPrefixed = AsciiPattern::matchFolded('/^' . $qval . '-/', $current) === 1;
        $operator = isset($attrmatch[2]) ? $attrmatch[2] : '';

        return match ($operator) {
            '=' => $current === $val,
            '~=' => \in_array($val, \explode(' ', $current), true),
            '^=' => $val === \substr($current, 0, \strlen($val)),
            '$=' => $val === \substr($current, -\strlen($val)),
            '*=' => \str_contains($current, $val),
            '|=' => $current === $val || $dashPrefixed,
            default => true,
        };
    }

    /**
     * Decode CSS escaped sequences inside selector identifiers.
     */
    protected function decodeHTMLCSSIdentifier(string $value): string
    {
        if ($value === '' || !\str_contains($value, '\\')) {
            return $value;
        }

        $value = \preg_replace('/\\\\(?:\r\n|\r|\n|\f)/', '', $value) ?? $value;

        return \preg_replace_callback(
            '/\\\\([0-9a-fA-F]{1,6}\s?|.)/u',
            static function (array $match): string {
                $esc = $match[1] ?? '';
                if (\preg_match('/^[0-9a-fA-F]{1,6}[\t\n\x0B\f\r ]?$/', $esc) === 1) {
                    $hex = \trim($esc);
                    $codepoint = (int) \hexdec($hex);
                    if ($codepoint <= 0 || $codepoint > 0x10_FFFF) {
                        return '';
                    }

                    $chr = \mb_chr($codepoint, 'UTF-8');
                    return $chr === false ? '' : $chr;
                }

                return $esc;
            },
            $value,
        ) ?? $value;
    }

    /**
     * Match pseudo-class token against current element.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function matchesHTMLPseudoClass(array &$dom, int $key, #[\SensitiveParameter] string $token): bool
    {
        if (\str_starts_with($token, '::')) {
            return false;
        }

        $pseudo = [];
        if (!\preg_match('/^:([A-Za-z-]+)(?:\(([^\)]*)\))?$/', $token, $pseudo)) {
            return false;
        }

        $name = isset($pseudo[1]) ? \strtolower($pseudo[1]) : '';
        $arg = isset($pseudo[2]) ? \trim($pseudo[2]) : '';
        $node = $this->getHTMLDOMNode($dom, $key);
        if (!\is_array($node)) {
            return false;
        }

        $parent = $node['parent'];
        $siblings = $this->getHTMLOpeningChildKeys($dom, $parent);

        $firstSibling = $siblings[0] ?? null;
        $lastSibling = null;
        if ($siblings !== []) {
            $lastIndex = \count($siblings) - 1;
            $lastSibling = $siblings[$lastIndex] ?? null;
        }

        return match ($name) {
            'first-child' => $firstSibling !== null && $firstSibling === $key,
            'last-child' => $lastSibling !== null && $lastSibling === $key,
            'nth-child' => $this->matchesHTMLPseudoNthChild($siblings, $key, $arg),
            'nth-last-child' => $this->matchesHTMLPseudoNthLastChild($siblings, $key, $arg),
            'only-child' => \count($siblings) === 1 && $firstSibling === $key,
            'first-of-type' => $this->matchesHTMLPseudoFirstOfType($dom, $siblings, $key),
            'last-of-type' => $this->matchesHTMLPseudoLastOfType($dom, $siblings, $key),
            'nth-of-type' => $this->matchesHTMLPseudoNthOfType($dom, $siblings, $key, $arg),
            'empty' => $this->matchesHTMLPseudoEmpty($dom, $key),
            'lang' => $this->matchesHTMLPseudoLang($dom, $key, $arg),
            'link' => $node['value'] === 'a'
            && (isset($node['attribute']['href']) && $node['attribute']['href'] !== ''),
            'visited' => $node['value'] === 'a'
            && (isset($node['attribute']['href']) && $node['attribute']['href'] !== ''),
            'hover', 'focus', 'active' => $this->isHTMLStaticInteractivePseudoTarget($dom, $key),
            'disabled' => $this->hasHTMLBooleanAttribute($dom, $key, 'disabled'),
            'enabled' => $this->isHTMLFormControlTag($dom, $key)
                && !$this->hasHTMLBooleanAttribute($dom, $key, 'disabled'),
            'checked' => $this->hasHTMLBooleanAttribute($dom, $key, 'checked')
                || $this->hasHTMLBooleanAttribute($dom, $key, 'selected') && $node['value'] === 'option',
            default => false,
        };
    }

    /**
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function isHTMLStaticInteractivePseudoTarget(array &$dom, int $key): bool
    {
        if ($this->isHTMLFormControlTag($dom, $key)) {
            return true;
        }

        return (
            ($dom[$key]['value'] ?? '') === 'a'
            && (isset($dom[$key]['attribute']['href']) && $dom[$key]['attribute']['href'] !== '')
        );
    }

    /**
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function isHTMLFormControlTag(array &$dom, int $key): bool
    {
        $tag = $dom[$key]['value'] ?? '';
        return \in_array($tag, ['input', 'button', 'select', 'textarea', 'option'], true);
    }

    /**
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function hasHTMLBooleanAttribute(array &$dom, int $key, string $name): bool
    {
        $attr = $dom[$key]['attribute'] ?? null;
        if (!\is_array($attr) || !\array_key_exists($name, $attr)) {
            return false;
        }

        $attrValue = $attr[$name];
        if (!\is_string($attrValue)) {
            return false;
        }

        $raw = \strtolower(\trim($attrValue));
        if ($raw === '') {
            return true;
        }

        return !\in_array($raw, ['0', 'false', 'off', 'no'], true);
    }

    /**
     * Resolve the effective language for an element by traversing ancestors.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function getHTMLEffectiveLang(array &$dom, int $key): string
    {
        $current = $key;
        while (($node = $this->getHTMLDOMNode($dom, $current)) !== null) {
            $attr = $node['attribute'];
            $lang = $attr['lang'] ?? $attr['xml:lang'] ?? '';
            if (!\is_string($lang)) {
                $lang = '';
            }
            $lang = \strtolower(\trim($lang));
            if ($lang !== '') {
                return $lang;
            }
            $parent = $node['parent'];
            if ($parent === $current) {
                break;
            }
            $current = $parent;
        }

        return '';
    }

    /**
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function matchesHTMLPseudoLang(array &$dom, int $key, string $arg): bool
    {
        $arg = \strtolower(\trim($arg, " \t\n\r\0\x0B\"'"));
        if ($arg === '') {
            return false;
        }

        $lang = $this->getHTMLEffectiveLang($dom, $key);
        if ($lang === '') {
            return false;
        }

        return $lang === $arg || \str_starts_with($lang, $arg . '-');
    }

    /**
     * @param array<int> $siblings
     */
    protected function matchesHTMLPseudoNthLastChild(array $siblings, int $key, string $arg): bool
    {
        $reversed = \array_reverse($siblings);
        return $this->matchesHTMLPseudoNthChild($reversed, $key, $arg);
    }

    /**
     * @param array<int, THTMLDOMNode> $dom
     * @param array<int> $siblings
     *
     * @return array<int>
     */
    protected function getHTMLSiblingKeysByTagName(array &$dom, array $siblings, int $key): array
    {
        $tag = $dom[$key]['value'] ?? '';
        if ($tag === '') {
            return [];
        }

        $matched = [];
        foreach ($siblings as $sibling) {
            if (($dom[$sibling]['value'] ?? '') !== $tag) {
                continue;
            }

            $matched[] = $sibling;
        }

        return $matched;
    }

    /**
     * @param array<int, THTMLDOMNode> $dom
     * @param array<int> $siblings
     */
    protected function matchesHTMLPseudoFirstOfType(array &$dom, array $siblings, int $key): bool
    {
        $typed = $this->getHTMLSiblingKeysByTagName($dom, $siblings, $key);
        $firstTyped = $typed[0] ?? null;
        return $firstTyped !== null && $firstTyped === $key;
    }

    /**
     * @param array<int, THTMLDOMNode> $dom
     * @param array<int> $siblings
     */
    protected function matchesHTMLPseudoLastOfType(array &$dom, array $siblings, int $key): bool
    {
        $typed = $this->getHTMLSiblingKeysByTagName($dom, $siblings, $key);
        if ($typed === []) {
            return false;
        }

        $lastIndex = \count($typed) - 1;
        $lastTyped = $typed[$lastIndex] ?? null;
        return $lastTyped !== null && $lastTyped === $key;
    }

    /**
     * @param array<int, THTMLDOMNode> $dom
     * @param array<int> $siblings
     */
    protected function matchesHTMLPseudoNthOfType(array &$dom, array $siblings, int $key, string $arg): bool
    {
        $typed = $this->getHTMLSiblingKeysByTagName($dom, $siblings, $key);
        return $this->matchesHTMLPseudoNthChild($typed, $key, $arg);
    }

    /**
     * @param array<int> $siblings
     */
    protected function matchesHTMLPseudoNthChild(array $siblings, int $key, string $arg): bool
    {
        if ($arg === '') {
            return false;
        }

        $arg = \strtolower(\str_replace(' ', '', $arg));
        if ($arg === '') {
            return false;
        }

        $index = \array_search($key, $siblings, true);
        if ($index === false || !\is_int($index)) {
            return false;
        }

        $position = $index + 1;
        if ($position < 1) {
            return false;
        }

        if ($arg === 'odd') {
            return ($position % 2) === 1;
        }

        if ($arg === 'even') {
            return ($position % 2) === 0;
        }

        if (\preg_match('/^\d+$/', $arg)) {
            $nth = (int) $arg;
            if ($nth < 1) {
                return false;
            }

            return $position === $nth;
        }

        $matches = [];
        if (!\preg_match('/^([+\-]?\d*)n([+\-]\d+)?$/', $arg, $matches)) {
            return false;
        }

        $acoef = $matches[1] ?? '';
        $boffset = $matches[2] ?? '0';

        if ($acoef === '' || $acoef === '+') {
            $factor = 1;
        } elseif ($acoef === '-') {
            $factor = -1;
        } else {
            $factor = (int) $acoef;
        }

        $offset = (int) $boffset;
        $delta = $position - $offset;

        if ($factor === 0) {
            return $position === $offset;
        }

        if ($factor > 0) {
            return $delta >= 0 && ($delta % $factor) === 0;
        }

        $absFactor = \abs($factor);
        return $delta <= 0 && (-$delta % $absFactor) === 0;
    }

    /**
     * Escape combinator characters inside pseudo-function arguments and
     * attribute selector values/operators.
     */
    protected function escapeHTMLSelectorFunctionalOperators(string $selector): string
    {
        $out = '';
        $parenDepth = 0;
        $attrDepth = 0;
        $len = \strlen($selector);

        for ($idx = 0; $idx < $len; ++$idx) {
            $char = $selector[$idx];

            if ($char === '[') {
                ++$attrDepth;
                $out .= $char;
                continue;
            }

            if ($char === ']' && $attrDepth > 0) {
                --$attrDepth;
                $out .= $char;
                continue;
            }

            if ($char === '(') {
                ++$parenDepth;
                $out .= $char;
                continue;
            }

            if ($char === ')' && $parenDepth > 0) {
                --$parenDepth;
                $out .= $char;
                continue;
            }

            if ($parenDepth > 0 || $attrDepth > 0) {
                $out .= match ($char) {
                    '+' => "\x1D",
                    '>' => "\x1E",
                    '~' => "\x1F",
                    default => $char,
                };
                continue;
            }

            $out .= $char;
        }

        return $out;
    }

    /**
     * Restore escaped combinator characters in pseudo-function arguments.
     */
    protected function unescapeHTMLSelectorFunctionalOperators(string $selector): string
    {
        return \strtr($selector, [
            "\x1D" => '+',
            "\x1E" => '>',
            "\x1F" => '~',
        ]);
    }

    /**
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function matchesHTMLPseudoEmpty(array &$dom, int $key): bool
    {
        foreach ($dom as $idx => $node) {
            if ($idx === $key) {
                continue;
            }

            if ($node['parent'] !== $key) {
                continue;
            }

            if ($node['tag'] && $node['opening']) {
                return false;
            }

            if (!$node['tag'] && \trim($node['value']) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<int, THTMLDOMNode> $dom
     *
     * @return array<int>
     */
    protected function getHTMLOpeningChildKeys(array &$dom, int $parent): array
    {
        if ($this->htmlDOMChildKeys !== null) {
            return $this->htmlDOMChildKeys[$parent] ?? [];
        }

        $children = [];
        foreach ($dom as $idx => $node) {
            if (!($node['parent'] === $parent && $node['tag'] && $node['opening'])) {
                continue;
            }

            $children[] = $idx;
        }

        return $children;
    }

    /**
     * @param array<int, THTMLDOMNode> $dom
     *
     * @return array<int>
     */
    protected function getHTMLOpeningSiblingKeys(array &$dom, int $key): array
    {
        $parent = $dom[$key]['parent'] ?? null;
        if (!\is_int($parent)) {
            return [];
        }

        return $this->getHTMLOpeningChildKeys($dom, $parent);
    }

    /**
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function getHTMLPreviousOpeningSibling(array &$dom, int $key): ?int
    {
        $siblings = $this->getHTMLOpeningSiblingKeys($dom, $key);
        $prev = null;
        foreach ($siblings as $sibling) {
            if ($sibling >= $key) {
                break;
            }

            $prev = $sibling;
        }

        return $prev;
    }
}
