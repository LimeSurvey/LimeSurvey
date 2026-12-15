<?php

declare(strict_types=1);

/**
 * CSS.php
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

namespace Com\Tecnick\Pdf;

use Com\Tecnick\Color\Exception as ColorException;
use Com\Tecnick\Pdf\CSS\CascadeContext;
use Com\Tecnick\Pdf\CSS\ImportanceNormalizer;
use Com\Tecnick\Pdf\CSS\Specificity;

/**
 * Com\Tecnick\Pdf\CSS
 *
 * CSS PDF class
 *
 * @category  Library
 * @package   Pdf
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2002-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf
 *
 * @phpstan-import-type TCellBound from \Com\Tecnick\Pdf\Base
 * @phpstan-import-type TRefUnitValues from \Com\Tecnick\Pdf\Base
 * @phpstan-type THTMLElementBlock array{
 *     start: int,
 *     end: int,
 *     attr: string,
 *     body: string,
 * }
 * @phpstan-type BorderStyle array{
 *     lineWidth: float,
 *     lineCap: string,
 *     lineJoin: string,
 *     miterLimit: float,
 *     dashArray: array<int>,
 *     dashPhase: float,
 *     lineColor: string,
 *     fillColor: string,
 *     cssBorderStyle?: string,
 * }
 * @phpstan-type BorderStyleOpt array{
 *     lineWidth?: float,
 *     lineCap?: string,
 *     lineJoin?: string,
 *     miterLimit?: float,
 *     dashArray?: array<int>,
 *     dashPhase?: float,
 *     lineColor?: string,
 *     fillColor?: string,
 *     cssBorderStyle?: string,
 * }
 *
 * @phpstan-type TCSSBorderSpacing array{
 *     'H': float,
 *     'V': float,
 * }
 *
 * @phpstan-type TCSSData array{
 *     'k': string,
 *     'c': string,
 *     's': string,
 * }
 *
 * @SuppressWarnings("PHPMD.DepthOfInheritance")
 */
abstract class CSS extends \Com\Tecnick\Pdf\SVG
{
    /**
     * Default values for cell boundaries.
     *
     * @var TCSSBorderSpacing
     */
    protected const ZEROBORDERSPACE = [
        'H' => 0,
        'V' => 0,
    ];

    /**
     * CSS border-style keywords.
     *
     * @var array<int, string>
     */
    protected const CSS_BORDER_STYLE_KEYWORDS = [
        'none',
        'hidden',
        'dotted',
        'dashed',
        'solid',
        'double',
        'groove',
        'ridge',
        'inset',
        'outset',
    ];

    /**
     * Default CSS margin.
     *
     * @var TCellBound
     */
    protected array $defCSSCellMargin = self::ZEROCELLBOUND;

    /**
     * Default CSS padding.
     *
     * @var TCellBound
     */
    protected array $defCSSCellPadding = self::ZEROCELLBOUND;

    /**
     * Default CSS border space.
     *
     * @var TCSSBorderSpacing
     */
    protected array $defCSSBorderSpacing = self::ZEROBORDERSPACE;

    /**
     * User-defined global CSS injected into every HTML rendering call as a
     * base (lowest-priority) author stylesheet.
     */
    protected string $globalCSS = '';

    /**
     * Non-print CSS media types.
     *
     * @var list<string>
     */
    protected const NON_PRINT_MEDIA_TYPES = [
        'screen',
        'aural',
        'braille',
        'embossed',
        'handheld',
        'projection',
        'speech',
        'tty',
        'tv',
    ];

    /**
     * Internal canonical format for CSS spot color tokens.
     */
    protected const CSS_SPOT_PREFIX = 'spot(';

    /**
     * Set the default CSS margin in user units.
     *
     * @param float $top    Top.
     * @param float $right  Right.
     * @param float $bottom Bottom.
     * @param float $left   Left.
     */
    public function setDefaultCSSMargin(float $top, float $right, float $bottom, float $left): void
    {
        $this->defCSSCellMargin['T'] = $this->toPoints($top);
        $this->defCSSCellMargin['R'] = $this->toPoints($right);
        $this->defCSSCellMargin['B'] = $this->toPoints($bottom);
        $this->defCSSCellMargin['L'] = $this->toPoints($left);
    }

    /**
     * Set the default CSS padding in user units.
     *
     * @param float $top    Top.
     * @param float $right  Right.
     * @param float $bottom Bottom.
     * @param float $left   Left.
     */
    public function setDefaultCSSPadding(float $top, float $right, float $bottom, float $left): void
    {
        $this->defCSSCellPadding['T'] = $this->toPoints($top);
        $this->defCSSCellPadding['R'] = $this->toPoints($right);
        $this->defCSSCellPadding['B'] = $this->toPoints($bottom);
        $this->defCSSCellPadding['L'] = $this->toPoints($left);
    }

    /**
     * Set the default CSS border spacing in user units.
     *
     * @param float $vert  Vertical space.
     * @param float $horiz Horizontal space.
     */
    public function setDefaultCSSBorderSpacing(float $vert, float $horiz): void
    {
        $this->defCSSBorderSpacing['V'] = $this->toPoints($vert);
        $this->defCSSBorderSpacing['H'] = $this->toPoints($horiz);
    }

    /**
     * Set the global CSS content applied as a base stylesheet to all HTML rendering calls.
     *
     * The global CSS is injected as the lowest-priority author source, so any matching
     * rule defined in the HTML document (inline style, embedded <style> or linked
     * stylesheet) overrides it on equal specificity. Use !important within the global
     * CSS to force precedence. The content is parsed with the same engine as document
     * CSS, so @import, @media and @spot rules are supported.
     *
     * @param string $css CSS content without surrounding <style> tags.
     *                     Replaces any previously defined global CSS.
     */
    public function setGlobalCSS(string $css): void
    {
        $this->globalCSS = $css;
    }

    /**
     * Append CSS content to the global CSS applied as a base stylesheet to all HTML rendering calls.
     *
     * @param string $css CSS content without surrounding <style> tags,
     *                     appended after the current global CSS.
     */
    public function addGlobalCSS(string $css): void
    {
        if ($css === '') {
            return;
        }

        $this->globalCSS = $this->globalCSS === '' ? $css : "{$this->globalCSS}\n{$css}";
    }

    /**
     * Reset (clear) the global CSS so no base stylesheet is applied to HTML rendering calls.
     */
    public function resetGlobalCSS(): void
    {
        $this->globalCSS = '';
    }

    /**
     * Returns the border width from CSS property.
     *
     * @param string $width border width.
     *
     * @return float width in internal points.
     *
     * @throws \Com\Tecnick\Pdf\Exception
     */
    protected function getCSSBorderWidthPoints(string $width): float
    {
        // The keywords are 1px, 3px and 5px.
        return match ($width) {
            '' => 0.0,
            'thin' => 0.75,
            'medium' => 2.25,
            'thick' => 3.75,
            default => $this->getUnitValuePoints($width),
        };
    }

    /**
     * Returns the border width from CSS property.
     *
     * @param string $width border width.
     *
     * @return float width in user units.
     *
     * @throws \Com\Tecnick\Pdf\Exception
     */
    protected function getCSSBorderWidth(string $width): float
    {
        return $this->toUnit($this->getCSSBorderWidthPoints($width));
    }

    /**
     * Returns the border dash style from CSS property.
     *
     * @param string $style Border style to convert.
     *
     * @return int Border dash style (return -1 in case of none or hidden border).
     */
    protected function getCSSBorderDashStyle(string $style): int
    {
        return match (\strtolower($style)) {
            'none' => -1,
            'hidden' => -1,
            'dotted' => 1,
            'dashed' => 3,
            'double' => 0,
            'groove' => 0,
            'ridge' => 0,
            'inset' => 0,
            'outset' => 0,
            'solid' => 0,
            default => 0,
        };
    }

    /**
     * Apply a CSS border-style keyword to a border style array.
     *
     * @param BorderStyle|BorderStyleOpt $border Border style array.
     * @param string $style CSS border-style keyword.
     *
     * @return BorderStyle
     */
    protected function applyCSSBorderStyleKeyword(array $border, string $style): array
    {
        $border = \array_replace($this->getCSSDefaultBorderStyle(), $border);
        $style = \strtolower(\trim($style));
        $border['lineCap'] = 'square';
        $border['lineJoin'] = 'miter';
        $border['cssBorderStyle'] = $style;

        $dash = $this->getCSSBorderDashStyle($style);
        if ($dash < 0) {
            $border['dashArray'] = [];
            $border['dashPhase'] = 0;
            $border['lineWidth'] = 0;
            return $border;
        }

        $border['dashArray'] = $dash > 0 ? [$dash, $dash] : [];
        $border['dashPhase'] = $dash;

        return $border;
    }

    /**
     * Returns the default CSS border style.
     *
     * @return BorderStyle
     */
    protected function getCSSDefaultBorderStyle(): array
    {
        return [
            'lineWidth' => 0,
            'lineCap' => 'square',
            'lineJoin' => 'miter',
            'miterLimit' => 10.0,
            'dashArray' => [],
            'dashPhase' => 0,
            'lineColor' => 'black',
            'fillColor' => '',
        ];
    }

    /**
     * Returns the border style array from CSS border properties.
     *
     * @param string $cssborder border properties.
     * @param string $currentColor Color used for a missing, currentColor or unknown border color.
     *
     * @return BorderStyle border properties.
     *
     * @throws \Com\Tecnick\Pdf\Exception
     */
    protected function getCSSBorderStyle(string $cssborder, string $currentColor = 'black'): array
    {
        $border = $this->getCSSDefaultBorderStyle();
        $bprop = $this->splitCSSWhitespaceTokens($cssborder);

        // The CSS border shorthand accepts width, style and color in any order.
        $width = '';
        $style = '';
        $color = '';
        foreach ($bprop as $bpv) {
            if ($bpv === '' || $bpv === '!important') {
                continue;
            }

            $lbpv = \strtolower($bpv);
            if ($style === '' && \in_array($lbpv, self::CSS_BORDER_STYLE_KEYWORDS, true)) {
                $style = $lbpv;
                continue;
            }

            $isWidth =
                $lbpv === 'thin'
                || $lbpv === 'medium'
                || $lbpv === 'thick'
                || \preg_match('/^[+-]?[0-9.]/', $lbpv) === 1;
            if ($width === '' && $isWidth) {
                $width = $bpv;
                continue;
            }

            if ($color === '') {
                $color = $bpv;
            }
        }

        if ($width === '') {
            $width = 'medium';
        }

        if ($style === '') {
            // A missing border-style renders as solid.
            $style = 'solid';
        }

        $border = $this->applyCSSBorderStyleKeyword($border, $style);
        if (($border['cssBorderStyle'] ?? '') === 'none' || ($border['cssBorderStyle'] ?? '') === 'hidden') {
            return $border;
        }
        $border['lineWidth'] = $this->getCSSBorderWidth($width);
        $border['lineColor'] = $this->getCSSBorderColor($color, $currentColor, $currentColor);
        return $border;
    }

    /**
     * Returns a CSS border color: the current color for currentColor or an empty value,
     * the fallback for an unknown color.
     *
     * @param string $color CSS color value.
     * @param string $currentColor Current text color.
     * @param string $fallback Color returned for an unknown value.
     */
    protected function getCSSBorderColor(string $color, string $currentColor, string $fallback): string
    {
        $color = \trim($color);
        if ($color === '' || \strtolower($color) === 'currentcolor') {
            $resolved = $this->getCSSColor($currentColor);

            return $resolved === '' ? $currentColor : $resolved;
        }

        $resolved = $this->getCSSColor($color);

        return $resolved === '' ? $fallback : $resolved;
    }

    /**
     * Get the internal Cell padding from CSS attribute.
     *
     * @param string $csspadding padding properties.
     * @param float $width width of the containing element.
     * @param ?TRefUnitValues $ref Reference values in internal points.
     *
     * @return TCellBound cell paddings.
     *
     * @throws \Com\Tecnick\Pdf\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     */
    protected function getCSSPadding(string $csspadding, float $width = 0.0, ?array $ref = null): array
    {
        return $this->getCSSBoxSides($csspadding, $this->defCSSCellPadding, $width, $ref, false);
    }

    /**
     * Get the internal cell padding or margin from a CSS box shorthand value.
     *
     * @param string $css Box shorthand value with 1 to 4 parts.
     * @param TCellBound $default Values returned when the shorthand does not have 1 to 4 parts.
     * @param float $width width of the containing element.
     * @param ?TRefUnitValues $ref Reference values in internal points.
     * @param bool $autoZero Whether 'auto' is read as 0.
     *
     * @return TCellBound cell paddings or margins.
     *
     * @throws \Com\Tecnick\Pdf\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     */
    protected function getCSSBoxSides(string $css, array $default, float $width, ?array $ref, bool $autoZero): array
    {
        $sides = $default;
        $split = \preg_split('/[\t\n\x0B\f\r ]+/', \trim($css));
        $parts = $split === false ? [] : $split;

        switch (\count($parts)) {
            case 4:
                $sides['T'] = $parts[0] ?? '';
                $sides['R'] = $parts[1] ?? '';
                $sides['B'] = $parts[2] ?? '';
                $sides['L'] = $parts[3] ?? '';
                break;
            case 3:
                $sides['T'] = $parts[0] ?? '';
                $sides['R'] = $parts[1] ?? '';
                $sides['B'] = $parts[2] ?? '';
                $sides['L'] = $parts[1] ?? '';
                break;
            case 2:
                $sides['T'] = $parts[0] ?? '';
                $sides['R'] = $parts[1] ?? '';
                $sides['B'] = $parts[0] ?? '';
                $sides['L'] = $parts[1] ?? '';
                break;
            case 1:
                $sides['T'] = $parts[0] ?? '';
                $sides['R'] = $parts[0] ?? '';
                $sides['B'] = $parts[0] ?? '';
                $sides['L'] = $parts[0] ?? '';
                break;
            default:
                return $sides;
        }
        if ($width <= 0) {
            $region = $this->page->getRegion();
            $width = $region['RW'];
        }
        if ($autoZero) {
            $sides['T'] = \str_replace('auto', '0', $sides['T']);
            $sides['R'] = \str_replace('auto', '0', $sides['R']);
            $sides['B'] = \str_replace('auto', '0', $sides['B']);
            $sides['L'] = \str_replace('auto', '0', $sides['L']);
        }
        $ref ??= self::REFUNITVAL;
        $ref['parent'] = $width;
        $sides['T'] = $this->toUnit($this->getUnitValuePoints($sides['T'], $ref));
        $sides['R'] = $this->toUnit($this->getUnitValuePoints($sides['R'], $ref));
        $sides['B'] = $this->toUnit($this->getUnitValuePoints($sides['B'], $ref));
        $sides['L'] = $this->toUnit($this->getUnitValuePoints($sides['L'], $ref));
        return $sides;
    }

    /**
     * Get the internal Cell margin from CSS attribute.
     *
     * @param string $cssmargin margin properties.
     * @param float $width width of the containing element.
     * @param ?TRefUnitValues $ref Reference values in internal points.
     *
     * @return TCellBound cell margins.
     *
     * @throws \Com\Tecnick\Pdf\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     */
    protected function getCSSMargin(string $cssmargin, float $width = 0.0, ?array $ref = null): array
    {
        return $this->getCSSBoxSides($cssmargin, $this->defCSSCellMargin, $width, $ref, true);
    }

    /**
     * Get the border-spacing from CSS attribute.
     *
     * @param string $cssbspace border-spacing CSS properties.
     * @param float $width width of the containing element.
     * @param ?TRefUnitValues $ref Reference values in internal points.
     *
     * @return TCSSBorderSpacing of border spacings.
     *
     * @throws \Com\Tecnick\Pdf\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     */
    protected function getCSSBorderMargin(string $cssbspace, float $width = 0.0, ?array $ref = null): array
    {
        $bsp = $this->defCSSBorderSpacing;
        $spaceSplit = \preg_split('/[\t\n\x0B\f\r ]+/', \trim($cssbspace));
        $space = $spaceSplit === false ? [] : $spaceSplit;

        switch (\count($space)) {
            case 2:
                $bsp['H'] = $space[0] ?? '';
                $bsp['V'] = $space[1] ?? '';
                break;
            case 1:
                $bsp['H'] = $space[0] ?? '';
                $bsp['V'] = $space[0] ?? '';
                break;
            default:
                return $bsp;
        }
        if ($width <= 0) {
            $region = $this->page->getRegion();
            $width = $region['RW'];
        }
        $ref ??= self::REFUNITVAL;
        $ref['parent'] = $width;
        $bsp['H'] = $this->toUnit($this->getUnitValuePoints($bsp['H'], $ref));
        $bsp['V'] = $this->toUnit($this->getUnitValuePoints($bsp['V'], $ref));
        return $bsp;
    }

    /**
     * Implode CSS data array into a single string.
     *
     * @param array<string, TCSSData> $css array of CSS properties.
     *
     * @return string merged CSS properties.
     */
    protected function implodeCSSData(array $css): string
    {
        /** @var array<string, array{name: string, value: string, important: bool}> $decls */
        $decls = [];
        /** @var array<string, bool> $importantLonghands */
        $importantLonghands = [];
        /** @var list<string> $order */
        $order = [];

        foreach ($css as $style) {
            if ($style['c'] === '') {
                continue;
            }
            $csscmds = $this->splitCSSDeclarations($style['c']);
            foreach ($csscmds as $cmd) {
                $cmd = \trim($cmd);
                if ($cmd === '') {
                    continue;
                }
                $pos = \strpos($cmd, ':');
                if ($pos === false) {
                    continue;
                }

                $name = \trim(\substr($cmd, 0, $pos));
                if ($name === '') {
                    continue;
                }

                $value = \trim(\substr($cmd, $pos + 1));
                $important = AsciiPattern::matchFolded('/![\t\n\x0B\f\r ]*important[\t\n\x0B\f\r ]*$/', $value) === 1;
                if ($important) {
                    $value = \trim(
                        AsciiPattern::replaceFolded(
                            '/![\t\n\x0B\f\r ]*important[\t\n\x0B\f\r ]*$/',
                            static fn(): string => '',
                            $value,
                        ) ?? $value,
                    );
                }

                $key = \strtolower($name);
                if (!$important && isset($importantLonghands[$key])) {
                    continue;
                }

                if (!isset($decls[$key])) {
                    $order[] = $key;
                    $decls[$key] = [
                        'name' => $name,
                        'value' => $value,
                        'important' => $important,
                    ];
                    if ($important) {
                        foreach (ImportanceNormalizer::getAffectedLonghands($key) as $affectedKey) {
                            $importantLonghands[$affectedKey] = true;
                        }
                    }
                    continue;
                }

                $decl = $decls[$key];
                if ($decl['important'] && !$important) {
                    // Existing !important declaration wins over later non-important declaration.
                    continue;
                }

                // Keep declaration order aligned with the latest winning occurrence.
                // This preserves shorthand/longhand cascade behavior across merged rules.
                $orderIdx = \array_search($key, $order, true);
                if ($orderIdx !== false) {
                    unset($order[$orderIdx]);
                }
                $order[] = $key;

                $decls[$key] = [
                    'name' => $name,
                    'value' => $value,
                    'important' => $important,
                ];

                if ($important) {
                    foreach (ImportanceNormalizer::getAffectedLonghands($key) as $affectedKey) {
                        $importantLonghands[$affectedKey] = true;
                    }
                }
            }
        }

        $out = '';
        foreach ($order as $key) {
            $decl = $decls[$key] ?? null;
            if ($decl === null) {
                continue;
            }

            $out .= $decl['name'] . ':' . $decl['value'];
            if ($decl['important']) {
                $out .= '!important';
            }
            $out .= ';';
        }

        return $out;
    }

    /**
     * Split whitespace-separated CSS tokens preserving quoted strings
     * and parenthesized function arguments.
     *
     * @return list<string>
     */
    protected function splitCSSWhitespaceTokens(string $value): array
    {
        $out = [];
        foreach ($this->splitCSSTopLevel($value, true) as $token) {
            $trimmed = \trim($token);
            if ($trimmed !== '') {
                $out[] = $trimmed;
            }
        }

        return $out;
    }

    /**
     * Split a CSS string on ASCII whitespace or on semicolons outside quoted strings
     * and parenthesized expressions.
     *
     * @param bool $onSpace True to split on ASCII whitespace, false to split on semicolons.
     *
     * @return non-empty-list<string> Pieces in order; the last one is included even when empty.
     */
    protected function splitCSSTopLevel(string $value, bool $onSpace): array
    {
        $out = [];
        $piece = '';
        $quote = '';
        $parenDepth = 0;
        $slen = \strlen($value);

        for ($idx = 0; $idx < $slen; ++$idx) {
            $chr = $value[$idx];

            if ($quote !== '') {
                $piece .= $chr;
                if ($chr === $quote && ($idx === 0 || $value[$idx - 1] !== '\\')) {
                    $quote = '';
                }

                continue;
            }

            if ($chr === '"' || $chr === "'") {
                $quote = $chr;
                $piece .= $chr;
                continue;
            }

            if ($chr === '(') {
                ++$parenDepth;
                $piece .= $chr;
                continue;
            }

            if ($chr === ')') {
                $parenDepth = \max(0, $parenDepth - 1);
                $piece .= $chr;
                continue;
            }

            if ($parenDepth === 0 && ($onSpace ? AsciiPattern::isSpace($chr) : $chr === ';')) {
                $out[] = $piece;
                $piece = '';
                continue;
            }

            $piece .= $chr;
        }

        $out[] = $piece;

        return $out;
    }

    /**
     * Split a CSS declaration list on semicolons while preserving quoted strings
     * and parenthesized expressions (for example data URIs inside url(...)).
     *
     * @return list<string>
     */
    protected function splitCSSDeclarations(string $style): array
    {
        $out = $this->splitCSSTopLevel($style, false);
        if (\end($out) === '') {
            \array_pop($out);
        }

        return $out;
    }

    /**
     * Maximum recursion depth for @import resolution.
     */
    private const CSS_IMPORT_MAX_DEPTH = 8;

    /**
     * Strip @charset declaration from a CSS string and transcode to UTF-8 if needed.
     *
     * The CSS spec requires @charset (if present) to be the very first rule.
     * The declaration is always stripped since this library processes CSS as UTF-8 strings.
     * When the declared charset is not UTF-8 or ASCII, the content is transcoded
     * using mb_convert_encoding so that subsequent regex operations work correctly.
     *
     * @param string $css Raw CSS string, possibly starting with @charset.
     * @return string CSS string with @charset removed and content in UTF-8.
     */
    protected function normalizeCharset(string $css): string
    {
        if (!\str_contains($css, '@charset')) {
            return $css;
        }
        // @charset must be the first rule; allow leading whitespace/BOM
        $charsetMatch = [];
        $charsetRule = '/^(?:\xEF\xBB\xBF)?[\t\n\x0B\f\r ]*@charset[\t\n\x0B\f\r ]+"([^"]+)"[\t\n\x0B\f\r ]*;/';
        if (AsciiPattern::matchFolded($charsetRule, $css, $charsetMatch) === 1) {
            $declared = $this->uniconv->getCanonicalEncoding(\trim($charsetMatch[1] ?? ''));
            // Strip the @charset declaration (and any leading BOM)
            $css = \substr($css, \strlen($charsetMatch[0] ?? ''));
            // Transcode to UTF-8 if charset is not already UTF-8 or ASCII
            if ($declared !== 'UTF-8' && $declared !== 'ASCII') {
                $converted = \mb_convert_encoding($css, 'UTF-8', $declared);
                if ($converted !== false) {
                    $css = $converted;
                }
            }
        }
        return $css;
    }

    /**
     * Extract and resolve @import rules from a CSS string.
     *
     * Fetches each imported file (local or remote, subject to the same security
     * policy as external stylesheets), recursively resolves its own @imports up
     * to CSS_IMPORT_MAX_DEPTH levels, and returns the imported content
     * prepended before the remaining CSS so that cascade source order is correct.
     *
     * @param string            $css   Raw CSS string that may contain @import rules.
     * @param int               $depth Current recursion depth (starts at 0).
     * @param array<string,bool> &$seen URLs already resolved in this import chain
     *                                 (prevents infinite loops and duplicate imports).
     *
     * @return string CSS string with @import rules replaced by fetched content.
     *
     * @throws \Com\Tecnick\File\Exception
     */
    protected function resolveImportRules(string $css, int $depth = 0, array &$seen = []): string
    {
        if ($depth >= self::CSS_IMPORT_MAX_DEPTH) {
            return $css;
        }

        // Match @import "url" [media]; or @import url('url') [media];
        // Capture: (1) url  (2) optional media list
        $pattern = '/@import[\t\n\x0B\f\r ]+(?:url\([\'"]?([^\'")\t\n\x0B\f\r ]+)[\'"]?\)|[\'"]([^\'"]+)[\'"])[\t\n\x0B\f\r ]*([^;]*);/';
        $imports = [];
        $matches = [];
        $matchCount = AsciiPattern::matchAllFolded($pattern, $css, $matches, \PREG_SET_ORDER);
        if ($matchCount !== false && $matchCount > 0) {
            foreach ($matches as $match) {
                $matchUrl = $match[1] ?? '';
                $url = $matchUrl !== '' ? \trim($matchUrl) : \trim($match[2] ?? '');
                $media = \strtolower(\trim($match[3] ?? ''));
                // Skip non-print media
                if ($media !== '' && $media !== 'all' && $media !== 'print') {
                    continue;
                }
                if ($url === '' || isset($seen[$url])) {
                    continue;
                }
                $seen[$url] = true;
                $imported = $this->markupFile->getFileData($url);
                if ($imported === false || $imported === '') {
                    continue;
                }
                $imported = $this->normalizeCharset($imported);
                // Recursively resolve imports in the fetched file
                $imports[] = $this->resolveImportRules($imported, $depth + 1, $seen);
            }
        }
        // Strip all @import rules from the current CSS regardless of media
        $css = (string) AsciiPattern::replaceFolded('/@import[\t\n\x0B\f\r ]+[^;]+;/', static fn(): string => '', $css);
        if ($imports === []) {
            return $css;
        }
        // Imported content comes first (CSS source order: imports precede the importing sheet)
        return \implode("\n", $imports) . "\n" . $css;
    }

    /**
     * Determines whether a CSS @media query condition applies to print output.
     *
     * Handles comma-separated media lists, complex conditions with 'and',
     * negated conditions with 'not', and feature-only queries (no explicit media type).
     *
     * @param string $query The @media query string (content between @media and {).
     * @return bool True if the query applies to print; false otherwise.
     */
    protected function isMediaPrintRelevant(string $query): bool
    {
        foreach (\explode(',', $query) as $condition) {
            $condition = \strtolower(\trim($condition));
            if ($condition === '') {
                continue;
            }
            // Check for 'not' negation prefix
            $negated = false;
            if (\str_starts_with($condition, 'not ') || $condition === 'not') {
                $negated = true;
                $condition = \ltrim(\substr($condition, 3));
            }
            // Extract media type: everything before the first 'and' keyword or feature '('
            $parts = \preg_split('/(?<![0-9A-Za-z_])and(?![0-9A-Za-z_])/', $condition, 2);
            $mediaType = \trim($parts[0] ?? '');
            // Feature-only query (starts with '('): no media type means 'all'
            if ($mediaType === '' || $mediaType[0] === '(') {
                if (!$negated) {
                    return true;
                }
                continue;
            }
            $isPrintOrAll = $mediaType === 'print' || $mediaType === 'all';
            if ($negated) {
                // 'not print' / 'not all' → does not apply to print
                // 'not screen' / 'not tv' → applies to all non-screen, including print
                if (!$isPrintOrAll && \in_array($mediaType, self::NON_PRINT_MEDIA_TYPES, true)) {
                    return true;
                }
            } else {
                if ($isPrintOrAll) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Tidy up the CSS string by removing unsupported properties.
     *
     * @param string $css string containing CSS definitions.
     *
     * @return string
     */
    protected function tidyCSS(string $css): string
    {
        if ($css === '') {
            return '';
        }
        // remove comments
        $css = \preg_replace('/\/\*[^\*]*\*\//', '', $css) ?? '';
        // remove newlines and multiple spaces
        $css = \preg_replace('/[\t\n\x0B\f\r ]+/', ' ', $css) ?? '';
        // remove some spaces
        $css = \preg_replace('/[\t\n\x0B\f\r ]*([;:\{\}]{1})[\t\n\x0B\f\r ]*/', '\\1', $css) ?? '';
        // remove empty blocks
        $css = \preg_replace('/([^\}\{]+)\{\}/', '', $css) ?? '';
        // replace media type parenthesis
        $css =
            AsciiPattern::replaceFolded(
                '/@media[\t\n\x0B\f\r ]+([^\{]*)\{/',
                static fn(array $mtc): string => '@media ' . ($mtc[1] ?? '') . '§',
                $css,
            ) ?? '';
        $css = \preg_replace('/\}\}/s', '}§', $css) ?? '';
        // find media blocks (all, braille, embossed, handheld, print, projection, screen, speech, tty, tv)
        $blk = [];
        $matches = [];
        $matchCount = \preg_match_all('/@media[\t\n\x0B\f\r ]+([^\§]*)§([^§]*)§/', $css, $matches);
        if ($matchCount !== false && $matchCount > 0) {
            $mediaTypes = $matches[1] ?? [];
            $mediaContent = $matches[2] ?? [];
            foreach ($mediaTypes as $key => $type) {
                $content = $mediaContent[$key] ?? '';
                if ($content === '') {
                    continue;
                }

                $blk[$type] = $content;
            }
            // remove media blocks
            $css = \preg_replace('/@media[\t\n\x0B\f\r ]+([^\§]*)§([^§]*)§/', '', $css) ?? '';
        }
        // keep print-relevant media blocks; discard screen-only and other non-print types
        foreach ($blk as $type => $content) {
            if (!$this->isMediaPrintRelevant($type)) {
                continue;
            }

            $css .= $content;
        }
        return \trim($css);
    }

    /**
     * Extract CSS properties from a CSS data string and return as a sorted array.
     *
     * When CascadeContext is provided, maintains global source order across all CSS sources
     * for deterministic cascade behavior. When null, falls back to per-stylesheet source order.
     *
     * @param string $css CSS data string
     * @param CascadeContext|null $context Optional cascade context for global source order tracking
     * @return array<string, string> Array of parsed CSS selectors with properties
     *
     * @throws \Com\Tecnick\File\Exception
     */
    protected function extractCSSproperties(string $css, ?CascadeContext $context = null): array
    {
        $css = $this->normalizeCharset($css);
        $seen = [];
        $css = $this->resolveImportRules($css, 0, $seen);
        $css = $this->stripAndRegisterCSSSpotRules($css);
        $css = $this->tidyCSS($css);
        if ($css === '') {
            return [];
        }
        $blk = [];
        $matches = [];
        // explode css data string into array
        if (\substr($css, -1) === '}') {
            // remove last parenthesis
            $css = \substr($css, 0, -1);
        }
        $matches = \explode('}', $css);
        foreach ($matches as $key => $block) {
            // index 0 contains the CSS selector, index 1 contains CSS properties
            $blk[$key] = \explode('{', $block);
            if (!isset($blk[$key][1])) {
                // remove empty definitions
                unset($blk[$key]);
            }
        }
        // split groups of selectors (comma-separated list of selectors)
        foreach ($blk as $key => $block) {
            $selectorList = $block[0];
            $commaPos = \strpos($selectorList, ',');
            if ($commaPos === false || $commaPos <= 0) {
                continue;
            }

            $selectors = \explode(',', $selectorList);
            $blockProperties = $block[1] ?? '';
            foreach ($selectors as $sel) {
                $blk[] = [0 => \trim($sel), 1 => $blockProperties];
            }
            unset($blk[$key]);
        }
        // convert array to selector => properties
        $out = [];
        $sourceOrder = 0;
        foreach ($blk as $block) {
            $selector = $block[0];
            // calculate selector's specificity using CSS 2.1 tuple scoring
            $specificity = Specificity::fromSelector($selector);
            // Get global or per-stylesheet source order
            if ($context !== null) {
                $sourceOrder = $context->getNextNormalSourceOrder();
            } else {
                ++$sourceOrder;
            }
            // create sortable key: "{a:04d}{b:04d}{c:04d}_{index:06d} {selector}"
            $sortKey = $specificity->toSortKey($sourceOrder);
            // store with specificity key for proper ordering
            $out["{$sortKey} {$selector}"] = $block[1] ?? '';
        }
        // sort selectors alphabetically to account for specificity and source order
        \ksort($out, SORT_STRING);
        return $out;
    }

    /**
     * Reverse function for htmlentities.
     *
     * @param string $text_to_convert Text to convert.
     *
     * @return string converted text string
     */
    protected function unhtmlentities(string $text_to_convert): string
    {
        return \html_entity_decode($text_to_convert, ENT_QUOTES, $this->encoding);
    }

    /**
     * Decode a serialized CSS map and keep only string selector/value pairs.
     *
     * @return array<string, string>
     */
    protected function decodeCSSMap(string $payload): array
    {
        /** @var mixed $decoded */
        $decoded = \json_decode($this->unhtmlentities($payload), true);
        if (!\is_array($decoded)) {
            return [];
        }

        $css = [];
        foreach (\array_keys($decoded) as $selector) {
            if (!\is_string($selector)) {
                continue;
            }

            if (!\is_string($decoded[$selector] ?? null)) {
                continue;
            }

            $properties = $decoded[$selector];
            $css[$selector] = $properties;
        }

        return $css;
    }

    /**
     * Find the embedded <style> elements of an HTML string.
     *
     * An element starts at a case-insensitive '<style' and its attributes run to
     * the next '>'. The content runs to the first '</style' followed by a non-word
     * character; the element ends there only if a '>' follows, otherwise the next
     * '<style' is tried.
     *
     * @param string $html HTML string to scan.
     *
     * @return list<THTMLElementBlock>
     */
    protected function getCSSStyleBlocks(string $html): array
    {
        $blocks = [];
        $pos = 0;
        $gtpos = -1;
        $closepos = -1;
        while (($start = \stripos($html, '<style', $pos)) !== false) {
            if ($gtpos < ($start + 6)) {
                $gtpos = \strpos($html, '>', $start + 6);
                if ($gtpos === false) {
                    break;
                }
            }

            if ($closepos <= $gtpos) {
                $closepos = $this->findCSSStyleClosingTag($html, $gtpos + 1);
                if ($closepos < 0) {
                    break;
                }
            }

            if (($html[$closepos + 7] ?? '') !== '>') {
                $pos = $start + 1;
                continue;
            }

            $blocks[] = [
                'start' => $start,
                'end' => $closepos + 8,
                'attr' => \substr($html, $start + 6, $gtpos - $start - 6),
                'body' => \substr($html, $gtpos + 1, $closepos - $gtpos - 1),
            ];
            $pos = $closepos + 8;
        }

        return $blocks;
    }

    /**
     * Position of the first case-insensitive '</style' followed by a non-word
     * character or by the end of the string.
     *
     * @param string $html   HTML string to scan.
     * @param int    $offset Start position.
     *
     * @return int Position, or -1 when not found.
     */
    protected function findCSSStyleClosingTag(string $html, int $offset): int
    {
        $len = \strlen($html);
        while (($pos = \stripos($html, '</style', $offset)) !== false) {
            $next = $pos + 7;
            if ($next >= $len || \preg_match('/[0-9A-Za-z_]/', $html[$next]) !== 1) {
                return $pos;
            }

            $offset = $pos + 1;
        }

        return -1;
    }

    /**
     * Find the elements of an HTML string that start with $open and end with $close.
     *
     * Both delimiters are case-insensitive. When $open does not end with '>', the
     * attributes run to the next '>'. The content runs to the first $close.
     *
     * @param string $html  HTML string to scan.
     * @param string $open  Opening delimiter, e.g. '<head' or '<cssarray>'.
     * @param string $close Closing delimiter, e.g. '</head>'.
     *
     * @return list<THTMLElementBlock>
     */
    protected function getHTMLElementBlocks(string $html, string $open, string $close): array
    {
        $blocks = [];
        $olen = \strlen($open);
        $clen = \strlen($close);
        $hasattr = !\str_ends_with($open, '>');
        $pos = 0;
        while (($start = \stripos($html, $open, $pos)) !== false) {
            $gtpos = $hasattr ? \strpos($html, '>', $start + $olen) : $start + $olen - 1;
            if ($gtpos === false) {
                break;
            }

            $closepos = \stripos($html, $close, $gtpos + 1);
            if ($closepos === false) {
                break;
            }

            $attrstart = $start + ($hasattr ? $olen : $olen - 1);
            $blocks[] = [
                'start' => $start,
                'end' => $closepos + $clen,
                'attr' => \substr($html, $attrstart, $gtpos - $attrstart),
                'body' => \substr($html, $gtpos + 1, $closepos - $gtpos - 1),
            ];
            $pos = $closepos + $clen;
        }

        return $blocks;
    }

    /**
     * Replace the given element blocks of an HTML string.
     *
     * @param string                                      $html    HTML string.
     * @param list<THTMLElementBlock>                     $blocks  Blocks found in $html, in order.
     * @param (callable(THTMLElementBlock): string)|null $replace Replacement of a block; null removes the blocks.
     *
     * @return string
     */
    protected function replaceHTMLElementBlocks(string $html, array $blocks, ?callable $replace = null): string
    {
        if ($blocks === []) {
            return $html;
        }

        $out = '';
        $pos = 0;
        foreach ($blocks as $block) {
            $out .= \substr($html, $pos, $block['start'] - $pos);
            if ($replace !== null) {
                $out .= $replace($block);
            }

            $pos = $block['end'];
        }

        return $out . \substr($html, $pos);
    }

    /**
     * Extract CSS styles from an HTML string.
     *
     * @param string $html HTML string to parse.
     *
     * @return array<string, string> CSS styles (selector => properties).
     *
     * @throws \Com\Tecnick\File\Exception
     */
    protected function getCSSArrayFromHTML(string &$html): array
    {
        /** @var array<string, string> $css */
        $css = [];

        // Create cascade context to track global source order across all CSS sources
        $cascadeCtx = new CascadeContext();

        $matches = [];
        $matchCount = AsciiPattern::matchAllFolded('/<cssarray>([^\<]*?)<\/cssarray>/s', $html, $matches);
        $hasCssArray = $matchCount !== false && $matchCount > 0;
        if ($hasCssArray) {
            $cssArrayPayload = $matches[1][0] ?? null;
            if (\is_string($cssArrayPayload)) {
                $css = \array_merge($css, $this->decodeCSSMap($cssArrayPayload));
            }
            $html = $this->replaceHTMLElementBlocks($html, $this->getHTMLElementBlocks(
                $html,
                '<cssarray>',
                '</cssarray>',
            ));
        }

        // Inject the user-defined global CSS as the lowest-priority author source so
        // document-level styles (inline, <style>, linked) override it on equal
        // specificity. Skipped during nested table re-processing, where the resolved
        // CSS map carried in the <cssarray> tag already includes the global CSS.
        if (!$hasCssArray && $this->globalCSS !== '') {
            $cascadeCtx->setCurrentSourceType('embedded');
            $css = \array_merge($css, $this->extractCSSproperties($this->globalCSS, $cascadeCtx));
        }

        // extract external CSS files
        $matches = [];
        $matchCount = AsciiPattern::matchAllFolded('/<link([^\>]*?)>/s', $html, $matches);
        if ($matchCount !== false && $matchCount > 0) {
            $cascadeCtx->setCurrentSourceType('external');
            $linkTags = $matches[1] ?? [];
            foreach ($linkTags as $link) {
                $type = [];
                if (\preg_match('/type[\t\n\x0B\f\r ]*=[\t\n\x0B\f\r ]*"text\/css"/', $link, $type) === 1) {
                    $type = [];
                    if (\preg_match('/media[\t\n\x0B\f\r ]*=[\t\n\x0B\f\r ]*"([^"]*)"/', $link, $type) === 1) {
                        // get 'all' and 'print' media, other media types are discarded
                        // (all, braille, embossed, handheld, print, projection, screen, speech, tty, tv)
                        if (isset($type[1]) && $type[1] !== '' && ($type[1] === 'all' || $type[1] === 'print')) {
                            $type = [];
                            if (\preg_match('/href[\t\n\x0B\f\r ]*=[\t\n\x0B\f\r ]*"([^"]*)"/', $link, $type) === 1) {
                                // read CSS data file
                                $cssdata = $this->markupFile->getFileData(\trim($type[1] ?? ''));
                                if ($cssdata !== false && \strlen($cssdata) > 0) {
                                    $css = \array_merge($css, $this->extractCSSproperties($cssdata, $cascadeCtx));
                                }
                            }
                        }
                    } else {
                        // no media attribute defaults to "all"
                        $type = [];
                        if (\preg_match('/href[\t\n\x0B\f\r ]*=[\t\n\x0B\f\r ]*"([^"]*)"/', $link, $type) === 1) {
                            $cssdata = $this->markupFile->getFileData(\trim($type[1] ?? ''));
                            if ($cssdata !== false && \strlen($cssdata) > 0) {
                                $css = \array_merge($css, $this->extractCSSproperties($cssdata, $cascadeCtx));
                            }
                        }
                    }
                }
            }
        }

        // extract style tags
        $styleBlocks = $this->getCSSStyleBlocks($html);
        if ($styleBlocks !== []) {
            $cascadeCtx->setCurrentSourceType('embedded');
            foreach ($styleBlocks as $block) {
                // SGML comment delimiters around the content are not part of the CSS
                $cssdata = \str_replace(['<!--', '-->'], '', $block['body']);
                $type = [];
                if (\preg_match('/media[\t\n\x0B\f\r ]*=[\t\n\x0B\f\r ]*"([^"]*)"/', $block['attr'], $type) === 1) {
                    // get 'all' and 'print' media, other media types are discarded
                    // (all, braille, embossed, handheld, print, projection, screen, speech, tty, tv)
                    if (isset($type[1]) && $type[1] !== '' && ($type[1] === 'all' || $type[1] === 'print')) {
                        $css = \array_merge($css, $this->extractCSSproperties($cssdata, $cascadeCtx));
                    }
                } else {
                    // no media attribute defaults to "all"
                    $css = \array_merge($css, $this->extractCSSproperties($cssdata, $cascadeCtx));
                }
            }
        }

        return $css;
    }

    /**
     * Parse and normalize CSS color.
     *
     * An unparseable value yields an empty string, so the declaration is
     * dropped instead of aborting the rendering of the document.
     *
     * @param string $color CSS color string to parse.
     *
     * @return string CSS color representation.
     */
    protected function getCSSColor(string $color): string
    {
        $spot = $this->parseSpotCssColorFunction($color);
        if ($spot !== null) {
            return $spot;
        }

        $colobj = $this->color->tryGetColorObj($color);
        if ($colobj === null) {
            return '';
        }
        return $colobj->getCssColor();
    }

    /**
     * Register custom @spot rules and remove them from the CSS source.
     */
    protected function stripAndRegisterCSSSpotRules(string $css): string
    {
        if (!\str_contains(\strtolower($css), '@spot')) {
            return $css;
        }

        $pattern = '/@spot[\t\n\x0B\f\r ]+("(?:[^"\\\\]++|\\\\.)*+"|\'(?:[^\'\\\\]++|\\\\.)*+\'|[a-z0-9_.-]+)[\t\n\x0B\f\r ]*\{([^}]*)\}/';
        $matches = [];
        $matchCount = AsciiPattern::matchAllFolded($pattern, $css, $matches, \PREG_SET_ORDER);
        if ($matchCount !== false && $matchCount > 0) {
            foreach ($matches as $match) {
                $nameToken = \trim($match[1] ?? '');
                $ruleBody = \trim($match[2] ?? '');
                $name = $this->parseSpotColorNameToken($nameToken);
                if ($name === '' || $ruleBody === '') {
                    continue;
                }

                try {
                    $this->registerCSSSpotRule($name, $ruleBody);
                } catch (ColorException $colorException) {
                    // Skip a rule the color engine rejects, as for a malformed body.
                    unset($colorException);
                }
            }
        }

        return \preg_replace($pattern, '', $css) ?? $css;
    }

    /**
     * Register a single @spot rule body against the color engine.
     *
     * @throws ColorException if the color engine rejects the name
     */
    protected function registerCSSSpotRule(string $name, string $ruleBody): void
    {
        $declMap = [];
        foreach ($this->splitCSSDeclarations($ruleBody) as $cmd) {
            $cmd = \trim($cmd);
            if ($cmd === '') {
                continue;
            }

            $sepPos = \strpos($cmd, ':');
            if ($sepPos === false) {
                continue;
            }

            $propName = \strtolower(\trim(\substr($cmd, 0, $sepPos)));
            $propValue = \trim(\substr($cmd, $sepPos + 1));
            if ($propName === '' || $propValue === '') {
                continue;
            }

            $declMap[$propName] = $propValue;
        }

        $cmykValue = $declMap['cmyk'] ?? '';
        if ($cmykValue !== '') {
            $parts = $this->parseSpotComponentList($cmykValue);
            if ($parts !== null) {
                $this->color->addSpotColorFromArray($name, [
                    'cyan' => $parts[0],
                    'magenta' => $parts[1],
                    'yellow' => $parts[2],
                    'key' => $parts[3],
                ]);
            }

            return;
        }

        $labValue = $declMap['lab'] ?? '';
        if ($labValue !== '') {
            $parts = $this->parseLabComponentList($labValue);
            if ($parts !== null) {
                $this->color->addSpotLabColor($name, $parts[0], $parts[1], $parts[2]);
            }

            return;
        }

        if (!isset($declMap['cyan'], $declMap['magenta'], $declMap['yellow'], $declMap['key'])) {
            return;
        }

        $cyan = $this->parseSpotTintValue($declMap['cyan']);
        $magenta = $this->parseSpotTintValue($declMap['magenta']);
        $yellow = $this->parseSpotTintValue($declMap['yellow']);
        $key = $this->parseSpotTintValue($declMap['key']);
        if ($cyan === null || $magenta === null || $yellow === null || $key === null) {
            return;
        }

        $this->color->addSpotColorFromArray($name, [
            'cyan' => $cyan,
            'magenta' => $magenta,
            'yellow' => $yellow,
            'key' => $key,
        ]);
    }

    /**
     * Parse CSS spot(name[, tint]) function and return canonical token.
     */
    protected function parseSpotCssColorFunction(string $color): ?string
    {
        $trimmed = \trim($color);
        if (!\str_starts_with(\strtolower($trimmed), self::CSS_SPOT_PREFIX)) {
            return null;
        }

        $match = [];
        $ok = AsciiPattern::matchFolded(
            '/^spot\([\t\n\x0B\f\r ]*("(?:[^"\\\\]++|\\\\.)*+"|\'(?:[^\'\\\\]++|\\\\.)*+\'|[^,\)]+?)[\t\n\x0B\f\r ]*(?:,[\t\n\x0B\f\r ]*([^\)]+?)[\t\n\x0B\f\r ]*)?\)$/',
            $trimmed,
            $match,
        );
        if ($ok !== 1) {
            return null;
        }

        $name = $this->parseSpotColorNameToken($match[1] ?? '');
        if ($name === '') {
            return null;
        }

        $tintToken = \trim($match[2] ?? '');
        $tint = $tintToken === '' ? 1.0 : $this->parseSpotTintValue($tintToken);
        if ($tint === null) {
            return null;
        }

        $quotedName = $this->formatSpotColorNameToken($name);
        return \sprintf('spot(%s,%F)', $quotedName, $tint);
    }

    protected function parseSpotColorNameToken(#[\SensitiveParameter] string $token): string
    {
        $token = \trim($token);
        if ($token === '') {
            return '';
        }

        $first = $token[0];
        $last = $token[\strlen($token) - 1];
        if ($first === '"' && $last === '"' || $first === '\'' && $last === '\'') {
            $token = \substr($token, 1, -1);
            $token = \stripcslashes($token);
        }

        return \trim($token);
    }

    protected function formatSpotColorNameToken(string $name): string
    {
        if (\preg_match('/^[A-Za-z0-9_.-]+$/', $name) === 1) {
            return $name;
        }

        return '"' . \addcslashes($name, '"\\') . '"';
    }

    /**
     * @return array{0: float, 1: float, 2: float, 3: float}|null
     */
    protected function parseSpotComponentList(string $value): ?array
    {
        $parts = \preg_split('/[\t\n\x0B\f\r ,\/]+/', \trim($value));
        if ($parts === false || \count($parts) !== 4) {
            return null;
        }

        if (!isset($parts[0], $parts[1], $parts[2], $parts[3])) {
            return null;
        }

        $part0 = $parts[0];
        $part1 = $parts[1];
        $part2 = $parts[2];
        $part3 = $parts[3];

        $v0 = $this->parseSpotTintValue($part0);
        $v1 = $this->parseSpotTintValue($part1);
        $v2 = $this->parseSpotTintValue($part2);
        $v3 = $this->parseSpotTintValue($part3);
        if ($v0 === null || $v1 === null || $v2 === null || $v3 === null) {
            return null;
        }

        return [$v0, $v1, $v2, $v3];
    }

    /**
     * @return array{0: float, 1: float, 2: float}|null
     */
    protected function parseLabComponentList(string $value): ?array
    {
        $parts = \preg_split('/[\t\n\x0B\f\r ,\/]+/', \trim($value));
        if ($parts === false || \count($parts) !== 3) {
            return null;
        }

        if (!isset($parts[0], $parts[1], $parts[2])) {
            return null;
        }

        $part0 = $parts[0];
        $part1 = $parts[1];
        $part2 = $parts[2];

        $lstar = $this->parseLabLstarValue($part0);
        $astar = $this->parseLabAxisValue($part1);
        $bstar = $this->parseLabAxisValue($part2);
        if ($lstar === null || $astar === null || $bstar === null) {
            return null;
        }

        return [$lstar, $astar, $bstar];
    }

    protected function parseSpotTintValue(string $value): ?float
    {
        $value = \trim($value);
        if ($value === '') {
            return null;
        }

        $percent = \str_ends_with($value, '%');
        $num = $percent ? \substr($value, 0, -1) : $value;
        if (!\is_numeric($num)) {
            return null;
        }

        $flt = (float) $num;
        if ($percent) {
            $flt /= 100.0;
        } elseif ($flt > 1.0 && $flt <= 100.0) {
            $flt /= 100.0;
        }

        return \max(0.0, \min(1.0, $flt));
    }

    protected function parseLabLstarValue(string $value): ?float
    {
        $value = \trim($value);
        if ($value === '') {
            return null;
        }

        $percent = \str_ends_with($value, '%');
        $num = $percent ? \substr($value, 0, -1) : $value;
        if (!\is_numeric($num)) {
            return null;
        }

        $flt = (float) $num;
        if ($percent) {
            return \max(0.0, \min(100.0, $flt));
        }

        return \max(0.0, \min(100.0, $flt));
    }

    protected function parseLabAxisValue(string $value): ?float
    {
        $value = \trim($value);
        if (!\is_numeric($value)) {
            return null;
        }

        $flt = (float) $value;
        return \max(-128.0, \min(127.0, $flt));
    }
}
