<?php

declare(strict_types=1);

/**
 * Dom.php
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
 * Com\Tecnick\Pdf\HTML\Dom
 *
 * HTML input cleanup and DOM array construction.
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
 * @phpstan-import-type THTMLAttrib from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLDOMNode from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLSharedArrays from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLRenderContext from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLElementBlock from \Com\Tecnick\Pdf\CSS
 */
trait Dom
{
    /**
     * Cleanup HTML code (requires HTML Tidy library).
     *
     * @param string $html htmlcode to fix.
     * @param string $defcss CSS to add.
     *
     * @return string XHTML code cleaned up.
     *
     * @throws PdfException If Tidy cannot parse the input HTML.
     */
    public function tidyHTML(string $html, string $defcss): string
    {
        $tidyopts = [
            'clean' => 1,
            'drop-empty-paras' => 0,
            'drop-proprietary-attributes' => 1,
            'fix-backslash' => 1,
            'hide-comments' => 1,
            'join-styles' => 1,
            'lower-literals' => 1,
            'merge-divs' => 1,
            'merge-spans' => 1,
            'output-xhtml' => 1,
            'word-2000' => 1,
            'wrap' => 0,
            'output-bom' => 0,
        ];
        // clean up the HTML code
        $tidy = \tidy_parse_string($html, $tidyopts);
        if ($tidy === false) {
            throw new PdfException('Unable to tidy the HTML');
        }
        // fix the HTML
        $tidy->cleanRepair();
        // get the CSS part
        $headnode = \tidy_get_head($tidy);
        $css = $headnode->value ?? '';
        $css = AsciiPattern::replaceFolded('/<style([^>]+)>/ms', static fn(): string => '<style>', $css) ?? '';
        $css = AsciiPattern::replaceFolded('/<\/style>(.*)<style>/ms', static fn(): string => "\n", $css) ?? '';
        $css = \str_replace('/*<![CDATA[*/', '', $css);
        $css = \str_replace('/*]]>*/', '', $css);
        $matches = [];
        if (AsciiPattern::matchFolded('/<style>(.*)<\/style>/ms', $css, $matches) === 1) {
            $css = !isset($matches[1]) || $matches[1] === '' ? '' : \strtolower($matches[1]);
        } else {
            $css = '';
        }
        // get the body part
        $bodynode = \tidy_get_body($tidy);
        $body = $bodynode->value ?? '';
        // fix some self-closing tags
        $body = \str_replace('<br>', '<br />', $body);
        // remove some empty tag blocks
        $body = \preg_replace('/<div([^\>]*)><\/div>/', '', $body) ?? '';
        $body = \preg_replace('/<p([^\>]*)><\/p>/', '', $body) ?? '';
        // return the cleaned XHTML code with CSS
        return '<style>' . $defcss . $css . '</style>' . $body;
    }

    /**
     * Left trim the input string.
     *
     * @param string $str string to trim.
     * @param string $replace string that replace spaces.
     *
     * @return string left trimmed string.
     */
    public function strTrimLeft(string $str, string $replace = ''): string
    {
        return \preg_replace('/^' . self::HTML_COLLAPSIBLE_SPACE . '+/u', $replace, $str) ?? '';
    }

    /**
     * Right trim the input string.
     *
     * @param string $str string to trim.
     * @param string $replace string that replace spaces.
     *
     * @return string right trimmed string.
     */
    public function strTrimRight(string $str, string $replace = ''): string
    {
        return \preg_replace('/' . self::HTML_COLLAPSIBLE_SPACE . '+$/u', $replace, $str) ?? '';
    }

    /**
     * Trim the input string.
     *
     * @param string $str string to trim.
     * @param string $replace string that replace spaces.
     *
     * @return string trimmed string.
     */
    public function strTrim(string $str, string $replace = ''): string
    {
        $str = $this->strTrimLeft($str, $replace);
        return $this->strTrimRight($str, $replace);
    }

    /**
     * Add the implicit html and body elements to an HTML fragment.
     *
     * Selectors targeting the document root elements match the whole
     * fragment, as they do when the markup is a complete document.
     *
     * @param string $html Sanitized HTML code.
     *
     * @return string HTML code containing the html and body elements.
     */
    protected function addHTMLImplicitBody(string $html): string
    {
        if (AsciiPattern::matchFolded('/<body[\t\n\x0B\f\r >\/]/', $html) !== 1) {
            $html = '<body>' . $html . '</body>';
        }

        if (AsciiPattern::matchFolded('/<html[\t\n\x0B\f\r >\/]/', $html) !== 1) {
            $html = '<html>' . $html . '</html>';
        }

        return $html;
    }

    /**
     * Apply a callback to the content of the HTML elements that end with $close.
     *
     * Each block runs from the previous $close to the next $close. The content
     * starts after the first '>' that follows the first case-insensitive $open of
     * the block and ends before $close.
     *
     * @param string                   $html  HTML code.
     * @param string                   $open  Opening tag prefix, e.g. '<textarea'.
     * @param string                   $close Closing tag, e.g. '</textarea>'.
     * @param callable(string): string $map   Returns the new content.
     *
     * @return string
     */
    protected function mapHTMLBlockContent(string $html, string $open, string $close, callable $map): string
    {
        $out = '';
        $pos = 0;
        $olen = \strlen($open);
        $clen = \strlen($close);
        $start = -1;
        while (($closepos = \strpos($html, $close, $pos)) !== false) {
            if ($start !== false && $start < $pos) {
                $start = \stripos($html, $open, $pos);
            }

            $gtpos = $start !== false && $start < $closepos ? \strpos($html, '>', $start + $olen) : false;
            if ($gtpos === false || $gtpos >= $closepos) {
                $out .= \substr($html, $pos, $closepos + $clen - $pos);
            } else {
                $out .=
                    \substr($html, $pos, $gtpos + 1 - $pos)
                    . $map(\substr($html, $gtpos + 1, $closepos - $gtpos - 1))
                    . $close;
            }

            $pos = $closepos + $clen;
        }

        return $out . \substr($html, $pos);
    }

    /**
     * Split the content of a <select> element into option and optgroup tokens.
     *
     * @param string $inner Content of the select element.
     *
     * @return list<array{0: string, 1: string, 2: string}> Token type ('optgroup', '/optgroup' or 'option'),
     *                                                     tag attributes and option label.
     */
    protected static function getHTMLSelectTokens(string $inner): array
    {
        $tokens = [];
        $pos = 0;
        $closepos = -1;
        while (($ltpos = \strpos($inner, '<', $pos)) !== false) {
            $pos = $ltpos + 1;
            if (\substr_compare($inner, '</optgroup>', $ltpos, 11, true) === 0) {
                $tokens[] = ['/optgroup', '', ''];
                $pos = $ltpos + 11;
                continue;
            }

            $taglen = \substr_compare($inner, '<optgroup', $ltpos, 9, true) === 0 ? 9 : 7;
            if ($taglen === 7 && \substr_compare($inner, '<option', $ltpos, 7, true) !== 0) {
                continue;
            }

            $gtpos = \strpos($inner, '>', $ltpos + $taglen);
            if ($gtpos === false) {
                continue;
            }

            $attrs = \substr($inner, $ltpos + $taglen, $gtpos - $ltpos - $taglen);
            if ($taglen === 9) {
                $tokens[] = ['optgroup', $attrs, ''];
                $pos = $gtpos + 1;
                continue;
            }

            if ($closepos !== false && $closepos <= $gtpos) {
                $closepos = \stripos($inner, '</option>', $gtpos + 1);
            }

            if ($closepos === false) {
                continue;
            }

            $tokens[] = ['option', $attrs, \substr($inner, $gtpos + 1, $closepos - $gtpos - 1)];
            $pos = $closepos + 9;
        }

        return $tokens;
    }

    /**
     * Value of an attribute in the attribute string of an HTML tag.
     *
     * Double-quoted, single-quoted and unquoted values are tried in this order.
     *
     * @param string $attrs Attribute string of the tag.
     * @param string $name  Attribute name.
     *
     * @return string|null Attribute value, or null when the attribute is not set.
     */
    protected static function getHTMLTagAttributeValue(string $attrs, string $name): ?string
    {
        $qname = \preg_quote(\strtolower($name), '/');
        foreach (['"([^"]*)"', '\'([^\']*)\'', '([^\t\n\x0B\f\r >]+)'] as $valpattern) {
            $match = [];
            $pattern =
                '/(?<![\t\n\x0B\f\r ])[\t\n\x0B\f\r ]+'
                . $qname
                . '[\t\n\x0B\f\r ]*=[\t\n\x0B\f\r ]*'
                . $valpattern
                . '/s';
            if (AsciiPattern::matchFolded($pattern, $attrs, $match) === 1) {
                return $match[1] ?? '';
            }
        }

        return null;
    }

    /**
     * Return the regex result, or the previous string and a warning when the regex failed.
     *
     * @param ?string $result Result of a preg_* replacement.
     * @param string $previous Input of the replacement.
     */
    protected function getHTMLRegexResult(?string $result, string $previous): string
    {
        if ($result !== null) {
            return $result;
        }

        $this->addWarning('HTML: regular expression error: ' . \preg_last_error_msg());

        return $previous;
    }

    /**
     * Sanitize the HTML code for getHTMLDOM().
     *
     * @param string $html HTML code to parse.
     *
     * @return string
     */
    protected function sanitizeHTML(string $html): string
    {
        $html = $this->getValidUtf8($html);
        // remove head and style blocks
        $html = $this->replaceHTMLElementBlocks($html, $this->getHTMLElementBlocks($html, '<head', '</head>'));
        $html = $this->replaceHTMLElementBlocks($html, $this->getCSSStyleBlocks($html));
        // a word break opportunity is a zero width space
        $html = $this->getHTMLRegexResult(
            AsciiPattern::replaceFolded('/<wbr(?![0-9a-z_])[^>]*>/', static fn(): string => "\u{200B}", $html),
            $html,
        );
        // remove all unsupported
        $html = \strip_tags($html, self::HTML_VALID_TAGS);
        // preserve pre tag
        $html = $this->getHTMLRegexResult(\preg_replace('/<pre/', '<xre', $html), $html);
        //replace some blank characters
        $regexp_block_tags = \implode('|', self::HTML_BLOCK_TAGS);
        $html = $this->getHTMLRegexResult(
            \preg_replace('/<(' . $regexp_block_tags . ')([^\>]*)>[\n\r\t]+/', '<\\1\\2>', $html),
            $html,
        );
        // newlines
        $html = $this->getHTMLRegexResult(\preg_replace('@(\r\n|\r)@', "\n", $html), $html);
        // special chars
        $html = \strtr($html, self::HTML_REPLACEMENT_CHARS);

        // tag: pre (preserve newlines and spaces)
        $html = $this->mapHTMLBlockContent($html, '<xre', '</pre>', static function (string $text): string {
            $text = \str_replace("\n", '<br />', $text);
            return \preg_replace('/' . self::HTML_COLLAPSIBLE_SPACE . '/u', self::HTML_KEPT_SPACE, $text) ?? $text;
        });

        // tag: textarea (preserve newlines, replace double quotes)
        $html = $this->mapHTMLBlockContent(
            $html,
            '<textarea',
            '</textarea>',
            static fn(string $text): string => \str_replace(["\n", '"'], ['<TBR>', "''"], $text),
        );

        // tags: select / optgroup / option
        $html = $this->replaceHTMLElementBlocks(
            $html,
            $this->getHTMLElementBlocks($html, '<select', '</select>'),
            self::packHTMLSelectBlock(...),
        );

        // tag: button
        $html = $this->replaceHTMLElementBlocks(
            $html,
            $this->getHTMLElementBlocks($html, '<button', '</button>'),
            self::normalizeHTMLButtonBlock(...),
        );

        // newlines
        $html = \str_replace("\n", ' ', $html);
        // restore textarea newlines
        $html = \str_replace('<TBR>', "\n", $html);

        return $this->restoreHTMLSanitizedTags($this->trimHTMLTagSpaces($html));
    }

    /**
     * Replace a select element block with a self-closing select tag that carries its
     * options packed in the opt attribute (see parseHTMLSelectOptions()).
     *
     * @param THTMLElementBlock $block Select element block.
     */
    protected static function packHTMLSelectBlock(array $block): string
    {
        $packed = '';
        $groupLabel = '';
        foreach (self::getHTMLSelectTokens($block['body']) as [$toktype, $tokattrs, $label]) {
            if ($toktype === '/optgroup') {
                $groupLabel = '';
                continue;
            }

            if ($toktype === 'optgroup') {
                $groupLabel = self::getHTMLTagAttributeValue($tokattrs, 'label') ?? '';
                continue;
            }

            if ($groupLabel !== '') {
                $label = $groupLabel . ' - ' . $label;
            }

            $value = self::getHTMLTagAttributeValue($tokattrs, 'value') ?? '';
            $selPattern = '/(^|[\t\n\x0B\f\r ])selected([\t\n\x0B\f\r ]*=[\t\n\x0B\f\r ]*("[^"]*"|\'[^\']*\'|[^\t\n\x0B\f\r >]+))?([\t\n\x0B\f\r ]|$)/s';
            $selected = AsciiPattern::matchFolded($selPattern, $tokattrs) === 1;
            $prefix = $selected ? '#!SeL!#' : '';

            if ($value !== '') {
                $packed .= $prefix . $value . '#!TaB!#' . $label . '#!NwL!#';
            } else {
                $packed .= $prefix . $label . '#!NwL!#';
            }
        }

        if (\str_ends_with($packed, '#!NwL!#')) {
            $packed = \substr($packed, 0, -7);
        }

        return '<select' . $block['attr'] . ' opt="' . $packed . '" />';
    }

    /**
     * Replace a button element block with a self-closing button tag that carries its
     * normalized type and its text as value.
     *
     * @param THTMLElementBlock $block Button element block.
     */
    protected static function normalizeHTMLButtonBlock(array $block): string
    {
        $caption = \trim(\strip_tags($block['body']));

        $type = \strtolower(\trim(self::getHTMLTagAttributeValue($block['attr'], 'type') ?? 'button'));
        if (!\in_array($type, ['button', 'submit', 'reset'], true)) {
            $type = 'button';
        }

        // Keep all original attributes except type/value, then inject normalized ones.
        $btnattrs =
            AsciiPattern::replaceFolded(
                '/(?<![\t\n\x0B\f\r ])[\t\n\x0B\f\r ]+(?:type|value)[\t\n\x0B\f\r ]*=[\t\n\x0B\f\r ]*(?:"[^"]*"|\'[^\']*\'|[^\t\n\x0B\f\r >]+)/s',
                static fn(): string => '',
                $block['attr'],
            ) ?? $block['attr'];

        $safeCaption = \str_replace('"', '&quot;', $caption);
        return '<button' . $btnattrs . ' type="' . $type . '" value="' . $safeCaption . '" />';
    }

    /**
     * Remove the white space around the HTML block, table and list tags.
     *
     * @param string $html Sanitized HTML code.
     */
    protected function trimHTMLTagSpaces(string $html): string
    {
        // remove extra spaces
        $html = $this->getHTMLRegexResult(
            \preg_replace('/(?<![\t\n\x0B\f\r ])[\t\n\x0B\f\r ]+<\/(table|tr|ul|ol|dl)>/', '</\\1>', $html),
            $html,
        );
        $html = $this->getHTMLRegexResult(
            \preg_replace('/' . self::HTML_COLLAPSIBLE_SPACE_RUN . '<\/(td|th|li|dt|dd)>/u', '</\\1>', $html),
            $html,
        );
        $html = $this->getHTMLRegexResult(
            \preg_replace('/(?<![\t\n\x0B\f\r ])[\t\n\x0B\f\r ]+<(tr|td|th|li|dt|dd)/', '<\\1', $html),
            $html,
        );
        $html = $this->getHTMLRegexResult(
            \preg_replace('/' . self::HTML_COLLAPSIBLE_SPACE_RUN . '<(ul|ol|dl|br)/u', '<\\1', $html),
            $html,
        );
        $html = $this->getHTMLRegexResult(
            \preg_replace(
                '/<\/(table|tr|td|th|blockquote|dd|dt|dl|div|h1|h2|h3|h4|h5|h6|hr|li|ol|ul|p)>[\t\n\x0B\f\r ]+</',
                '</\\1><',
                $html,
            ),
            $html,
        );
        $html = $this->getHTMLRegexResult(
            \preg_replace('/' . self::HTML_COLLAPSIBLE_SPACE_RUN . '<img/u', chr(32) . '<img', $html),
            $html,
        );
        return $this->getHTMLRegexResult(
            AsciiPattern::replaceFolded(
                '/<img([^\>]*)>[\t\n\x0B\f\r ]+([^\<])/x',
                static fn(array $mtc): string => (
                    '<img' . ($mtc[1] ?? '') . '>' . self::HTML_KEPT_SPACE . ($mtc[2] ?? '')
                ),
                $html,
            ),
            $html,
        );
    }

    /**
     * Restore the pre and textarea tags of the sanitized HTML code, keep the significant
     * spaces, collapse the other ones and fix the list item, sub/sup and leading image
     * layout.
     *
     * @param string $html Sanitized HTML code.
     */
    protected function restoreHTMLSanitizedTags(string $html): string
    {
        // restore pre tag
        $html = $this->getHTMLRegexResult(\preg_replace('/<xre/', '<pre', $html), $html);
        $html = $this->getHTMLRegexResult(
            AsciiPattern::replaceFolded(
                '/<textarea([^\>]*)>([^\<]*)<\/textarea>/x',
                static fn(array $mtc): string => '<textarea' . ($mtc[1] ?? '') . ' value="' . ($mtc[2] ?? '') . '" />',
                $html,
            ),
            $html,
        );
        $html = $this->getHTMLRegexResult(
            \preg_replace('/<li([^\>]*)><\/li>/', '<li\\1>' . self::HTML_KEPT_SPACE . '</li>', $html),
            $html,
        );
        $html = $this->getHTMLRegexResult(
            \preg_replace(
                '/<li([^\>]*)>' . self::HTML_COLLAPSIBLE_SPACE . '*<img/u',
                '<li\\1><font size="1">' . self::HTML_KEPT_SPACE . '</font><img',
                $html,
            ),
            $html,
        );
        // preserve some spaces
        $html = $this->getHTMLRegexResult(
            \preg_replace('/<([^\>\/]*)>[\t\n\x0B\f\r ]/', '<\\1>' . self::HTML_KEPT_SPACE, $html),
            $html,
        );
        $html = $this->getHTMLRegexResult(
            \preg_replace('/[\t\n\x0B\f\r ]<\/([^\>]*)>/', self::HTML_KEPT_SPACE . '</\\1>', $html),
            $html,
        );
        // fix sub/sup alignment
        $html = $this->getHTMLRegexResult(\preg_replace('/<su([bp])/', '<zws/><su\\1', $html), $html);
        $html = $this->getHTMLRegexResult(\preg_replace('/<\/su([bp])>/', '</su\\1><zws/>', $html), $html);
        // replace multiple spaces with a single space
        $html = $this->getHTMLRegexResult(
            \preg_replace('/' . self::HTML_COLLAPSIBLE_SPACE . '+/u', chr(32), $html),
            $html,
        );

        // trim string
        $html = $this->strTrim($html);

        // fix br tag after li
        $html = $this->getHTMLRegexResult(\preg_replace('/<li><br([^\>]*)>/', '<li> <br\\1>', $html), $html);

        // fix first image tag alignment
        return $this->getHTMLRegexResult(
            \preg_replace('/^<img/', '<span style="font-size:0"><br /></span> <img', $html, 1),
            $html,
        );
    }

    /**
     * Returns the default properties for the root HTML element.
     *
     * @return THTMLAttrib
     */
    protected function getHTMLRootProperties(): array
    {
        $fontStack = $this->font;
        $fontkey = '';
        $fontstretch = 100.0;
        $fontsize = 0.0;
        $fontstyle = '';
        $fontspacing = 0.0;
        $fontname = '';

        try {
            /** @var array{key?: string, stretching?: numeric, size?: numeric, style?: string, spacing?: numeric} $font */
            $font = $fontStack->getCurrentFont();
            $fontkey = $font['key'] ?? '';
            if (isset($font['stretching'])) {
                // The font stack stores stretching as a ratio (1.0 = 100%), but every
                // parsed CSS font-stretch value is a percentage; normalise to percent.
                $fontstretch = (float) $font['stretching'] * 100.0;
            }
            if (isset($font['size'])) {
                $fontsize = (float) $font['size'];
            }
            $fontstyle = $font['style'] ?? '';
            if (isset($font['spacing'])) {
                $fontspacing = (float) $font['spacing'];
            }

            $fontname = $fontStack->getFontFamilyName($fontkey);
            if ($fontname === '') {
                $fontname = $fontkey;
            }
        } catch (\Com\Tecnick\Pdf\Font\Exception) {
            $fontname = $fontkey;
        }

        $defaultDir = $this->rtl ? 'rtl' : 'ltr';

        // CSS declarations are parsed into canonical engine fields
        // (for example: color -> fgcolor, direction -> dir, text-align -> align).
        // Aural properties (azimuth, speak, speak-header, volume) are ignored.

        return [
            'align' => '',
            'attribute' => [],
            //'azimuth' => '', // unsupported - incompatible
            'bgcolor' => '',
            'block' => false,
            'caption-side' => 'top',
            'border-collapse' => 'separate',
            'border-spacing' => ['H' => 0.0, 'V' => 0.0],
            'border' => [],
            'clip' => false,
            'clear' => 'none',
            //'color' => '', // mapped to fgcolor
            'cols' => 0,
            'content' => '',
            'cssdata' => [],
            'csssel' => [],
            //'cursor' => '', // unsupported - incompatible
            'dir' => $defaultDir,
            //'direction' => '', // mapped to dir
            'display' => 'inline',
            'elkey' => 0,
            'empty-cells' => 'show',
            'fgcolor' => 'black',
            'fill' => true,
            //'font' => '', // mapped via font-family/font-size/font-style/font-weight/line-height/font-stretch
            //'font-family' => '', // mapped to fontname
            //'font-size' => $font['size'], // mapped to fontsize
            'font-size-adjust' => 'none',
            'font-stretch' => $fontstretch,
            //'font-style' => $font['style'], // mapped to fontstyle
            'font-variant' => 'normal',
            //'font-weight' => '', // mapped to fontstyle (B flag)
            'fontname' => $fontname,
            'fontsize' => $fontsize,
            'fontstyle' => $fontstyle,
            'height' => 0.0,
            'hide' => false,
            'letter-spacing' => $fontspacing,
            'line-height' => 1.0,
            //'list-style' => '', // mapped to listtype/list-style-position/list-style-image
            'list-style-image' => '',
            'list-style-position' => 'outside',
            //'list-style-type' => '', // mapped to listtype
            'listtype' => '',
            'listtypeset' => false,
            'float' => 'none',
            'margin' => ['T' => 0.0, 'R' => 0.0, 'B' => 0.0, 'L' => 0.0],
            'opening' => false,
            'orphans' => 2,
            'padding' => ['T' => 0.0, 'R' => 0.0, 'B' => 0.0, 'L' => 0.0],
            'page' => 'auto',
            //'page-break-inside' => '', // mapped to attribute["nobr"]
            'parent' => 0,
            'position' => 'static',
            'quotes' => 'auto',
            'rows' => 0,
            'self' => false,
            //'speak' => '', // unsupported - incompatible
            //'speak-header' => '', // unsupported - incompatible
            'stroke' => 0.0,
            'strokecolor' => 'black',
            'table-layout' => 'auto',
            'style' => [],
            'tag' => false,
            //'text-align' => '', // mapped to align
            'text-indent' => 0.0,
            'text-indent-each-line' => false,
            'text-transform' => '',
            'thead' => '',
            'trids' => [],
            'valign' => 'top',
            'value' => '',
            //'volume' => '', // unsupported - incompatible
            'white-space' => 'normal',
            'widows' => 2,
            'word-spacing' => 0.0,
            'width' => 0.0,
            'x' => 0.0,
            'y' => 0.0,
        ];
    }

    /**
     * Returns the HTML DOM array of the markup, from the DOM cache when the same
     * markup was parsed in the same context (see storeHTMLDOMCache()).
     *
     * @param string $html HTML code to parse.
     *
     * @return array<int, THTMLDOMNode> HTML DOM Array
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws PdfException
     */
    protected function getHTMLDOM(string $html): array
    {
        $cachekey = $this->getHTMLDOMCacheKey($html);
        if ($cachekey === '') {
            return $this->buildHTMLDOM($html);
        }

        /** @var null|false|array<int, THTMLDOMNode> $cached */
        $cached = $this->htmlDOMCache[$cachekey] ?? null;
        if (\is_array($cached)) {
            $this->htmlDOMViewCache = [];
            return $cached;
        }

        $dom = $this->buildHTMLDOM($html);
        $this->storeHTMLDOMCache($cachekey, $dom, $cached === false);

        return $dom;
    }

    /**
     * Stores a false marker on the first parse of the markup and the DOM on the second
     * parse. The cache is emptied before it exceeds HTML_DOM_CACHE_SIZE entries or
     * HTML_DOM_CACHE_NODES nodes.
     *
     * @param string $cachekey DOM cache key.
     * @param array<int, THTMLDOMNode> $dom DOM array.
     * @param bool $seen True when the markup was parsed before.
     */
    protected function storeHTMLDOMCache(string $cachekey, array $dom, bool $seen): void
    {
        if (!$seen) {
            if (\count($this->htmlDOMCache) >= self::HTML_DOM_CACHE_SIZE) {
                $this->htmlDOMCache = [];
            }

            $this->htmlDOMCache[$cachekey] = false;
            return;
        }

        $nodes = \count($dom);
        foreach ($this->htmlDOMCache as $entry) {
            $nodes += \is_array($entry) ? \count($entry) : 0;
        }

        if ($nodes > self::HTML_DOM_CACHE_NODES) {
            $this->htmlDOMCache = [];
        }

        $this->htmlDOMCache[$cachekey] = $dom;
    }

    /**
     * Returns the DOM cache key of the markup: the markup and every document
     * setting the DOM build reads (current font, default direction, region width,
     * default cell spacing, global CSS and the DOM build options).
     *
     * Returns an empty string for markup that is not cached: longer than
     * HTML_DOM_CACHE_MAX_LENGTH, or holding <tcpdf> tags (per-instance payloads),
     * \@import rules (file reads) or spot colours (read from and added to the
     * document colour registry).
     *
     * @param string $html HTML code to parse.
     */
    protected function getHTMLDOMCacheKey(string $html): string
    {
        if (
            \strlen($html) > self::HTML_DOM_CACHE_MAX_LENGTH
            || \stripos($html, '<tcpdf') !== false
            || \stripos($html, '@import') !== false
            || \stripos($html, 'spot') !== false
        ) {
            return '';
        }

        try {
            $font = $this->font->getCurrentFont();
        } catch (\Com\Tecnick\Pdf\Font\Exception) {
            return '';
        }

        try {
            $regionWidth = (string) $this->page->getRegion()['RW'];
        } catch (\Com\Tecnick\Pdf\Page\Exception) {
            $regionWidth = '';
        }

        return \implode("\x1F", [
            $font['key'],
            $font['style'],
            (string) $font['size'],
            (string) $font['spacing'],
            (string) $font['stretching'],
            $this->rtl ? 'R' : 'L',
            $regionWidth,
            \implode(',', $this->defCSSCellMargin),
            \implode(',', $this->defCSSCellPadding),
            \implode(',', $this->defCSSBorderSpacing),
            $this->globalCSS === '' ? '' : \hash('xxh128', $this->globalCSS),
            $this->htmlSlimDOM ? 'S' : 'F',
            $this->htmlAlwaysRecomputeCSS ? 'A' : 'N',
            $this->monospaceFontName,
            $this->encoding,
            $html,
        ]);
    }

    /**
     * Parse and returs the HTML DOM array.
     *
     * @param string $html HTML code to parse.
     *
     * @return array<int, THTMLDOMNode> HTML DOM Array
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws PdfException
     */
    protected function buildHTMLDOM(string $html): array
    {
        $css = [];
        // Table captions and repeated headers are re-parsed as standalone
        // fragments carrying the resolved CSS map: they are already inside the
        // document body, so the implicit body element must not be added again.
        $nested = \str_contains($html, '<cssarray>');
        $rawCss = $this->getCSSArrayFromHTML($html);
        foreach ($rawCss as $selector => $declaration) {
            $css[$selector] = $declaration;
        }

        // create a custom tag to contain the encoded CSS data array (used for table captions and headers).
        $jcss = \json_encode($css);
        $cssarray = '';
        if ($jcss !== false) {
            $cssarray = '<cssarray>' . \htmlentities($jcss) . '</cssarray>';
        }

        $html = $this->sanitizeHTML($html);
        if (!$nested) {
            $html = $this->addHTMLImplicitBody($html);
        }

        $rootNode = $this->getHTMLRootProperties();
        /** @var array<int, THTMLDOMNode> $dom */
        $dom = [0 => $rootNode];
        $prevChildKeys = $this->htmlDOMChildKeys;
        $prevBorderStyles = $this->htmlDOMBorderStyles;
        $this->htmlDOMChildKeys = [];
        $this->htmlDOMBorderStyles = [];

        try {
            /** @var array<int> $level */
            $level = [0];

            $elm = \preg_split(self::HTML_TAG_PATTERN, $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
            if ($elm === false) {
                return $dom;
            }

            if (\stripos($html, '<tcpdf') !== false) {
                $elm = $this->expandHTMLTcpdfObjectTags($elm);
            }

            $maxel = \count($elm);
            $elkey = 0;
            $key = 1;
            $sharedArrays = $this->newHTMLDOMSharedArrays();
            $inthead = false;
            $tagPattern = self::HTML_TAG_PATTERN;
            $blockTags = self::HTML_BLOCK_TAGS;

            while ($elkey < $maxel) {
                $element = $elm[$elkey] ?? '';
                $parent = \intval(\end($level));
                if (!isset($dom[$parent])) {
                    $parent = 0;
                }
                $parentDir = ($this->getHTMLDOMNode($dom, $parent) ?? $rootNode)['dir'];

                // init new DOM element
                $node = $rootNode;
                $node['dir'] = $parentDir;
                $node['elkey'] = $elkey;
                $node['opening'] = false;
                $node['parent'] = $parent;
                $dom[$key] = $node;

                if (\preg_match($tagPattern, $element) === 1) {
                    $element = \substr($element, 1, -1);
                    $tag = [];
                    if (\preg_match('/[\/]?([a-zA-Z0-9]*)/', $element, $tag) !== 1) {
                        continue;
                    }
                    $tagname = isset($tag[1]) ? \strtolower($tag[1]) : '';
                    if ($tagname === 'thead') {
                        $inthead = !\str_starts_with($element, '/');
                        ++$elkey;
                        continue;
                    }
                    $node['tag'] = true;
                    $node['value'] = $tagname;
                    $node['block'] = \in_array($tagname, $blockTags, true);
                    $node['display'] = $node['block'] ? 'block' : 'inline';
                    $dom[$key] = $node;
                    if (\str_starts_with($element, '/')) { // closing tag
                        array_pop($level);

                        $this->processHTMLDOMClosingTag($dom, $elm, $key, $parent, $cssarray);
                        $this->slimHTMLDOMClosingNode($dom, $key);
                    } else { // opening or self-closing html tag
                        $this->processHTMLDOMOpeningTag($dom, $css, $level, $element, $key, $inthead);
                    }
                } else {
                    // content between tags (TEXT)
                    $this->processHTMLDOMText($dom, $element, $key, $parent);
                }

                $this->shareHTMLDOMNodeArrays($dom, $key, $sharedArrays);

                ++$elkey;
                ++$key;
            }

            if ($css !== [] && ($this->htmlAlwaysRecomputeCSS || $this->hasHTMLFinalTreeSelectors($css))) {
                $this->recomputeHTMLDOMCSSAgainstFinalTree($dom, $css);
            }

            $this->collapseHTMLDOMInlineSpaces($dom);
            $this->shareHTMLDOMArrays($dom);
            $this->setHTMLDOMClosingKeys($dom);
            $this->htmlDOMViewCache = [];

            return $dom;
        } finally {
            $this->htmlDOMChildKeys = $prevChildKeys;
            $this->htmlDOMBorderStyles = $prevBorderStyles;
        }
    }

    /**
     * Store in each opening tag node the key of its matching closing tag node.
     *
     * A closing tag matches the nearest unmatched opening tag with the same name
     * ('closekey'). The 'table' and 'tablehead' tags are also matched as one name
     * ('tableclosekey'). An unmatched opening tag stores its own key.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function setHTMLDOMClosingKeys(array &$dom): void
    {
        /** @var array<string, list<int>> $open */
        $open = [];
        /** @var list<int> $opentable */
        $opentable = [];
        /** @var array<int, int> $closekeys */
        $closekeys = [];
        /** @var array<int, int> $tablekeys */
        $tablekeys = [];
        $numel = \count($dom);
        for ($key = 0; $key < $numel; ++$key) {
            if (!isset($dom[$key]) || !$dom[$key]['tag'] || $dom[$key]['value'] === '') {
                continue;
            }

            $tag = $dom[$key]['value'];
            $istable = $tag === 'table' || $tag === 'tablehead';
            if ($dom[$key]['opening']) {
                $open[$tag][] = $key;
                $closekeys[$key] = $key;
                if ($istable) {
                    $opentable[] = $key;
                    $tablekeys[$key] = $key;
                }

                continue;
            }

            if (isset($open[$tag]) && $open[$tag] !== []) {
                $closekeys[\array_pop($open[$tag])] = $key;
            }

            if ($istable && $opentable !== []) {
                $tablekeys[\array_pop($opentable)] = $key;
            }
        }

        foreach ($closekeys as $start => $closekey) {
            if (isset($dom[$start]['slim'])) {
                continue;
            }

            $dom[$start]['closekey'] = $closekey;
            if (isset($tablekeys[$start])) {
                $dom[$start]['tableclosekey'] = $tablekeys[$start];
            }
        }
    }

    /**
     * Makes the DOM nodes with equal array values share one array, so that repeated
     * elements (for example the cells of a long table) do not keep a copy each.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function shareHTMLDOMArrays(array &$dom): void
    {
        $shared = $this->newHTMLDOMSharedArrays();
        foreach (\array_keys($dom) as $key) {
            $this->shareHTMLDOMNodeArrays($dom, $key, $shared);
        }
    }

    /**
     * Returns empty maps of shared DOM array values.
     *
     * @return THTMLSharedArrays
     */
    protected function newHTMLDOMSharedArrays(): array
    {
        return [
            'attribute' => [],
            'border' => [],
            'border-radius' => [],
            'border-spacing' => [],
            'cssdata' => [],
            'csssel' => [],
            'margin' => [],
            'padding' => [],
            'style' => [],
        ];
    }

    /**
     * Makes the array values of a DOM node share the array of an equal value seen
     * before, recorded in the given maps.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param THTMLSharedArrays $shared Shared values by property and serialized value.
     */
    protected function shareHTMLDOMNodeArrays(array &$dom, int $key, array &$shared): void
    {
        if (isset($dom[$key]['slim'])) {
            return;
        }

        $node = $this->getHTMLDOMNode($dom, $key);
        if ($node === null) {
            return;
        }

        $attribute = $this->getSharedHTMLDOMArray($node['attribute'], $shared['attribute']);
        $border = $this->getSharedHTMLDOMArray($node['border'], $shared['border']);
        $radius = isset($node['border-radius'])
            ? $this->getSharedHTMLDOMArray($node['border-radius'], $shared['border-radius'])
            : null;
        $spacing = isset($node['border-spacing'])
            ? $this->getSharedHTMLDOMArray($node['border-spacing'], $shared['border-spacing'])
            : null;
        $cssdata = $this->getSharedHTMLDOMArray($node['cssdata'], $shared['cssdata']);
        $csssel = $this->getSharedHTMLDOMArray($node['csssel'], $shared['csssel']);
        $margin = $this->getSharedHTMLDOMArray($node['margin'], $shared['margin']);
        $padding = $this->getSharedHTMLDOMArray($node['padding'], $shared['padding']);
        $style = $this->getSharedHTMLDOMArray($node['style'], $shared['style']);
        unset($node);

        if ($attribute !== null) {
            $dom[$key]['attribute'] = $attribute;
        }

        if ($border !== null) {
            $dom[$key]['border'] = $border;
        }

        if ($radius !== null) {
            $dom[$key]['border-radius'] = $radius;
        }

        if ($spacing !== null) {
            $dom[$key]['border-spacing'] = $spacing;
        }

        if ($cssdata !== null) {
            $dom[$key]['cssdata'] = $cssdata;
        }

        if ($csssel !== null) {
            $dom[$key]['csssel'] = $csssel;
        }

        if ($margin !== null) {
            $dom[$key]['margin'] = $margin;
        }

        if ($padding !== null) {
            $dom[$key]['padding'] = $padding;
        }

        if ($style !== null) {
            $dom[$key]['style'] = $style;
        }
    }

    /**
     * Returns the recorded array equal to the given non-empty value, or null after
     * recording the value when no equal one is recorded.
     *
     * @template T of array<array-key, mixed>
     *
     * @param T $value
     * @param array<string, T> $pool Recorded values by serialized value.
     *
     * @return ?T
     */
    protected function getSharedHTMLDOMArray(array $value, array &$pool): ?array
    {
        if ($value === []) {
            return null;
        }

        $hash = \serialize($value);
        if (isset($pool[$hash])) {
            return $pool[$hash];
        }

        $pool[$hash] = $value;
        return null;
    }

    /**
     * Removes the collapsible spaces that follow another collapsible space in the
     * same inline formatting context, across inline element boundaries.
     * Blocks, atomic inline elements and preserved white space end the sequence.
     * Hidden nodes are skipped.
     *
     * @param array<int, THTMLDOMNode> $dom DOM array.
     */
    protected function collapseHTMLDOMInlineSpaces(array &$dom): void
    {
        $afterspace = false;
        $atomicTags = self::HTML_ATOMIC_INLINE_TAGS;
        foreach (\array_keys($dom) as $key) {
            $raw = $dom[$key] ?? null;
            if ($key === 0 || !\is_array($raw)) {
                continue;
            }

            if ($raw['tag']) {
                if ($raw['hide'] ?? false) {
                    continue;
                }

                // A closing tag ends the box of the element opened by its parent node.
                $elm = $raw['opening'] ? null : $this->getHTMLDOMNode($dom, $raw['parent']);
                $elm ??= $this->getHTMLDOMNode($dom, $key);
                if ($elm === null || $elm['hide']) {
                    continue;
                }

                if ($elm['block'] || $elm['display'] !== 'inline' || \in_array($elm['value'], $atomicTags, true)) {
                    $afterspace = false;
                }

                continue;
            }

            $node = $this->getHTMLDOMNode($dom, $key);
            if ($node === null || $node['hide']) {
                continue;
            }

            if (!\in_array(\strtolower(\trim($node['white-space'])), ['', 'normal', 'nowrap'], true)) {
                $afterspace = false;
                continue;
            }

            $value = $node['value'];
            if ($afterspace) {
                $value = \preg_replace('/^' . self::HTML_COLLAPSIBLE_SPACE . '+/u', '', $value) ?? $value;
                $dom[$key]['value'] = $value;
            }

            if ($value !== '') {
                $afterspace = \preg_match('/' . self::HTML_COLLAPSIBLE_SPACE . '$/u', $value) === 1;
            }
        }
    }

    /**
     * Returns true when a selector of the stylesheet depends on the content after the
     * element it applies to (following siblings or children), which the streaming DOM
     * pass cannot see.
     *
     * @param array<string, string> $css
     */
    protected function hasHTMLFinalTreeSelectors(array $css): bool
    {
        foreach (\array_keys($css) as $selector) {
            if (AsciiPattern::matchFolded(self::HTML_FINAL_TREE_PSEUDO_PATTERN, $selector) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Recompute selector matching against the fully built DOM tree.
     *
     * Structural pseudo-classes (for example :last-child) require complete
     * sibling sets and can be mis-evaluated during streaming DOM construction.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param array<string, string> $css
     *
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws PdfException
     */
    protected function recomputeHTMLDOMCSSAgainstFinalTree(array &$dom, array $css): void
    {
        $defaults = $this->getHTMLDOMNode($dom, 0);
        if ($defaults === null) {
            return;
        }

        $shared = $this->newHTMLDOMSharedArrays();
        $inheritedProps = self::HTML_INHERITED_PROPERTIES;

        $domLen = \count($dom);

        // The streaming DOM pass serializes table header rows into each table
        // node's 'thead' slot for replay on continuation pages. The re-cascade
        // below clears that slot without rebuilding it, so snapshot the stored
        // headers here and restore them afterwards.
        $savedThead = [];
        for ($key = 1; $key < $domLen; ++$key) {
            if (isset($dom[$key]['slim'])) {
                continue;
            }

            $node = $this->getHTMLDOMNode($dom, $key);
            if ($node === null || $node['value'] !== 'table' || $node['thead'] === '') {
                continue;
            }

            $savedThead[$key] = $node['thead'];
        }

        for ($key = 1; $key < $domLen; ++$key) {
            if (!\is_array($dom[$key] ?? null)) {
                continue;
            }

            if (isset($dom[$key]['slim'])) {
                $this->recomputeHTMLDOMSlimNode($dom, $key);
                continue;
            }

            $node = &$dom[$key];

            foreach ($defaults as $prop => $defaultValue) {
                if (!\in_array($prop, $inheritedProps, true) || !\array_key_exists($prop, $node)) {
                    continue;
                }

                $node[$prop] = $defaultValue;
            }

            $node['border'] = $defaults['border'];
            unset($node['border-radius'], $node);

            $elm = $this->getHTMLDOMNode($dom, $key);
            if ($elm === null) {
                continue;
            }

            $parentkey = $elm['parent'];
            if ($elm['tag'] && !$elm['opening']) {
                $this->recomputeHTMLDOMClosingNode($dom, $key, $parentkey);
                continue;
            }

            $this->inheritHTMLProperties($dom, $key, $parentkey);

            if (!$elm['tag']) {
                continue;
            }

            // Structural pseudo-classes (e.g. :empty) can mis-match during
            // streaming DOM construction, before children are parsed. Reset the
            // non-inherited style-derived geometry so the final-tree cascade
            // re-derives it below.
            if (!\is_array($dom[$key] ?? null)) {
                continue;
            }

            $node = &$dom[$key];
            $node['style'] = $defaults['style'];
            $node['height'] = $defaults['height'];
            $node['width'] = $defaults['width'];

            $node['cssdata'] = [];
            $node['csssel'] = [];

            $attributes = [];
            foreach ($elm['attribute'] as $name => $value) {
                if (!\is_string($value)) {
                    continue;
                }

                $attributes[$name] = $value;
            }

            unset($attributes['pseudo-before-style']);
            unset($attributes['pseudo-after-style']);
            unset($attributes['pseudo-marker-style']);

            $rawInlineStyle = $attributes['data-tcpdf-inline-style'] ?? '';
            if ($rawInlineStyle !== '') {
                $attributes['style'] = $rawInlineStyle;
            } else {
                unset($attributes['style']);
            }

            $node['attribute'] = $attributes;
            unset($node);
            $this->getHTMLDOMCSSData($dom, $css, $key);

            $cssData = ($this->getHTMLDOMNode($dom, $key) ?? $elm)['cssdata'];
            if ($cssData !== [] && \is_array($dom[$key] ?? null)) {
                $node = &$dom[$key];
                $node['attribute']['style'] = $this->implodeCSSData($cssData);
                unset($node);
            }

            $this->parseHTMLStyleAttributes($dom, $key, $parentkey);
            $this->parseHTMLAttributes($dom, $key, $this->isHTMLNodeInsideThead($dom, $key));
            $this->shareHTMLDOMNodeArrays($dom, $key, $shared);
        }

        // Restore the serialized table headers cleared by the re-cascade above.
        foreach ($savedThead as $key => $thead) {
            if (!\is_array($dom[$key] ?? null)) {
                continue;
            }

            $dom[$key]['thead'] = $thead;
        }
    }

    /**
     * Applies the final-tree cascade to a full closing-tag node: it takes the style
     * of its grandparent and the direction and visibility of its element.
     *
     * @param array<int, THTMLDOMNode> $dom DOM array.
     * @param int $key Closing-tag node key.
     * @param int $parentkey Key of the opening tag of the element.
     */
    protected function recomputeHTMLDOMClosingNode(array &$dom, int $key, int $parentkey): void
    {
        $parent = $this->getHTMLDOMNode($dom, $parentkey);
        if ($parent === null) {
            $this->inheritHTMLProperties($dom, $key, $parentkey);
            return;
        }

        $this->inheritHTMLProperties($dom, $key, $parent['parent']);
        if (!\is_array($dom[$key] ?? null)) {
            return;
        }

        $dom[$key]['dir'] = $parent['dir'];
        $dom[$key]['hide'] = $parent['hide'];
    }

    /**
     * Applies the final-tree cascade to a slim DOM node: a closing tag takes the
     * style of its grandparent, the style that applies after the element.
     *
     * @param array<int, THTMLDOMNode> $dom DOM array.
     * @param int $key Slim node key.
     */
    protected function recomputeHTMLDOMSlimNode(array &$dom, int $key): void
    {
        $node = $this->getHTMLDOMNode($dom, $key);
        if ($node === null || !$node['tag']) {
            return;
        }

        $parent = $this->getHTMLDOMNode($dom, $node['parent']);
        if ($parent === null) {
            return;
        }

        $dom[$key]['stylesrc'] = $parent['parent'];
        $dom[$key]['dir'] = $parent['dir'];
        $dom[$key]['hide'] = $parent['hide'];
    }

    /**
     * Returns true when the specified node is inside a THEAD section.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function isHTMLNodeInsideThead(array &$dom, int $key): bool
    {
        if (!isset($dom[$key])) {
            return false;
        }

        $node = $key;
        while ($node > 0) {
            $elm = $this->getHTMLDOMNode($dom, $node);
            if ($elm === null) {
                break;
            }

            // The <thead> wrapper is never materialized as a DOM node: its rows
            // carry thead === 'true' from the streaming pass. Match on that
            // marker, on the row itself or on an ancestor row.
            if ($elm['value'] === 'tr' && $elm['thead'] === 'true') {
                return true;
            }

            if ($elm['tag'] && $elm['opening'] && $elm['value'] === 'thead') {
                return true;
            }

            $next = $elm['parent'];
            if ($next === $node) {
                break;
            }

            $node = $next;
        }

        return false;
    }

    /**
     * Process the content between tags (text).
     *
     * @param array<int, THTMLDOMNode> $dom DOM array.
     * @param string $element Element data.
     * @param int $key Current element ID.
     * @param int $parent ID of the parent element.
     *
     * @return void
     */
    protected function processHTMLDOMText(array &$dom, string $element, int $key, int $parent): void
    {
        $node = $this->getHTMLDOMNode($dom, $key);
        if ($node === null) {
            return;
        }

        if (!$this->htmlSlimDOM) {
            $this->inheritHTMLProperties($dom, $key, $parent);
        }

        $encoding = $this->encoding;

        $parentNode = $this->getHTMLDOMNode($dom, $parent);
        $transform = $parentNode['text-transform'] ?? '';

        if ($transform !== '') {
            $transformMode = self::HTML_TEXT_TRANSFORM[$transform] ?? null;
            if ($transformMode !== null) {
                $element = \mb_convert_case($element, $transformMode, $encoding);
            }
            $element = \str_ireplace('&nbsp;', '&nbsp;', $element);
        }

        $decoded = \html_entity_decode($element, ENT_QUOTES, $encoding);
        $decoded = \str_replace(self::HTML_KEPT_SPACE, ' ', $decoded);
        $value = \stripslashes($decoded);
        if (!$this->htmlSlimDOM) {
            $dom[$key]['value'] = $value;
            return;
        }

        $dom[$key] = [
            'slim' => true,
            'tag' => false,
            'opening' => false,
            'value' => $value,
            'parent' => $parent,
            'elkey' => $node['elkey'],
        ];
    }

    /**
     * Replaces a processed closing-tag node with a slim node that takes the
     * inherited properties of its grandparent.
     *
     * @param array<int, THTMLDOMNode> $dom DOM array.
     * @param int $key Closing-tag node key.
     */
    protected function slimHTMLDOMClosingNode(array &$dom, int $key): void
    {
        if (!$this->htmlSlimDOM || isset($dom[$key]['slim'])) {
            return;
        }

        $node = $this->getHTMLDOMNode($dom, $key);
        if ($node === null) {
            return;
        }

        $parent = $this->getHTMLDOMNode($dom, $node['parent']);
        if ($parent === null) {
            return;
        }

        $dom[$key] = [
            'slim' => true,
            'tag' => $node['tag'],
            'opening' => false,
            'value' => $node['value'],
            'parent' => $node['parent'],
            'elkey' => $node['elkey'],
            'stylesrc' => $parent['parent'],
            'dir' => $node['dir'],
            'hide' => $node['hide'],
            'block' => $node['block'],
            'display' => $node['display'],
            'margin' => $node['margin'],
            'padding' => $node['padding'],
        ];
    }

    /**
     * Returns a DOM node with all its properties. A slim node (text or closing tag)
     * takes the root properties, the inherited properties of its style source (the
     * 'stylesrc' key, or else the parent) and the keys stored on it.
     *
     * @param array<int, THTMLDOMNode> $dom DOM array.
     * @param int $key DOM node key.
     *
     * @return ?THTMLAttrib
     */
    protected function getHTMLDOMNode(array $dom, int $key): ?array
    {
        $node = $dom[$key] ?? null;
        if (!\is_array($node)) {
            return null;
        }

        if (!isset($node['slim'])) {
            /** @var THTMLAttrib $node */
            return $node;
        }

        /** @var THTMLAttrib $root */
        $root = $dom[0] ?? $this->getHTMLRootProperties();
        $source = $dom[$node['stylesrc'] ?? $node['parent']] ?? $root;
        $cache = $this->htmlDOMViewCache[$key] ?? null;
        if ($cache !== null && $cache['node'] === $node && $cache['source'] === $source && $cache['root'] === $root) {
            return $cache['view'];
        }

        if (self::$htmlInheritedKeys === []) {
            self::$htmlInheritedKeys = \array_fill_keys(self::HTML_INHERITED_PROPERTIES, true);
        }

        $view = \array_replace(
            $root,
            \array_intersect_key($source, self::$htmlInheritedKeys, $root),
            \array_intersect_key($source, self::HTML_LINE_HEIGHT_EXTRA_KEYS),
            \array_diff_key($node, self::HTML_SLIM_ONLY_KEYS),
        );

        /** @var THTMLAttrib $view */
        if (\count($this->htmlDOMViewCache) >= self::HTML_DOM_VIEW_CACHE_SIZE) {
            unset($this->htmlDOMViewCache[\array_key_first($this->htmlDOMViewCache)]);
        }

        $this->htmlDOMViewCache[$key] = ['node' => $node, 'source' => $source, 'root' => $root, 'view' => $view];

        return $view;
    }

    /**
     * Inherit HTML properties from a parent element.
     *
     * @param array<int, THTMLDOMNode> $dom DOM array.
     * @param int $key ID of the current HTML element.
     * @param int $parent ID of the parent element from which to inherit properties.
     *
     * @return void
     */
    protected function inheritHTMLProperties(array &$dom, int $key, int $parent): void
    {
        if (!\is_array($dom[$key] ?? null)) {
            return;
        }

        $defaults = $dom[0] ?? [];
        $parentNode = $dom[$parent] ?? [];

        $node = &$dom[$key];
        foreach (self::HTML_INHERITED_PROPERTIES as $prop) {
            if (!\array_key_exists($prop, $parentNode) || !\array_key_exists($prop, $defaults)) {
                continue;
            }

            $defaultValue = $defaults[$prop];
            $parentValue = $parentNode[$prop];

            if (!isset($node[$prop]) || $node[$prop] === $defaultValue) {
                $node[$prop] = $parentValue;
            }
        }

        // Keep inherited absolute line-height when no explicit declaration is present.
        $nodeStyle = $node['style'] ?? [];
        $styleLineHeight = isset($nodeStyle['line-height']) && \is_string($nodeStyle['line-height'])
            ? $nodeStyle['line-height']
            : '';
        if ($styleLineHeight === '') {
            if (isset($parentNode['line-height-absolute'])) {
                $node['line-height-absolute'] = $parentNode['line-height-absolute'];
            } elseif (isset($node['line-height-absolute'])) {
                unset($node['line-height-absolute']);
            }

            if (isset($parentNode['line-height-font-size-basis'])) {
                $node['line-height-font-size-basis'] = $parentNode['line-height-font-size-basis'];
            } elseif (isset($node['line-height-font-size-basis'])) {
                unset($node['line-height-font-size-basis']);
            }
        }
    }

    /**
     * Process the HTML DOM closing tag.
     *
     * @param array<int, THTMLDOMNode> $dom DOM array.
     * @param array<int, string> $elm Current element.
     * @param int $key Current element ID.
     * @param int $parent ID of the parent element.
     * @param string $cssarray.
     *
     * @return void
     */
    protected function processHTMLDOMClosingTag(array &$dom, array $elm, int $key, int $parent, string $cssarray): void
    {
        $parentNode = $this->getHTMLDOMNode($dom, $parent);
        if ($parentNode === null) {
            return;
        }

        $granparent = $parentNode['parent'];
        $tableparent = $granparent;
        while ($tableparent >= 0) {
            $tableNode = $this->getHTMLDOMNode($dom, $tableparent);
            if ($tableNode === null) {
                break;
            }

            $tableValue = $tableNode['value'];
            if (\in_array($tableValue, ['table', 'tablehead'], true)) {
                break;
            }

            $nextParent = $tableNode['parent'];
            if ($nextParent === $tableparent) {
                break;
            }

            $tableparent = $nextParent;
        }

        if (!isset($dom[$tableparent], $dom[$key])) {
            return;
        }

        $this->inheritHTMLProperties($dom, $key, $granparent);
        if (!isset($dom[$key], $dom[$parent], $dom[$tableparent])) {
            return;
        }

        $keyValue = $dom[$key]['value'];

        // Carry margin and padding from the opening tag so that closeHTMLBlock
        // can correctly apply bottom spacing (e.g. CSS margin-bottom, heading defaults).
        $node = &$dom[$key];
        if ($parentNode['margin'] !== []) {
            $node['margin'] = $parentNode['margin'];
        }
        if ($parentNode['padding'] !== []) {
            $node['padding'] = $parentNode['padding'];
        }
        unset($node);

        // set the number of columns in table tag
        $tableparentNode = $this->getHTMLDOMNode($dom, $tableparent);
        $tablenode = &$dom[$tableparent];
        if ($keyValue === 'tr' && ($tableparentNode === null || $tableparentNode['cols'] === 0)) {
            $tablenode['cols'] = $parentNode['cols'];
        }
        $content = '';
        if ($keyValue === 'td' || $keyValue === 'th') {
            for ($idx = $parent + 1; $idx < $key; ++$idx) {
                $elidx = $dom[$idx]['elkey'] ?? null;
                if ($elidx === null || !isset($elm[$elidx])) {
                    continue;
                }

                $content .= \stripslashes($elm[$elidx]);
            }
            $key = $idx;
            // The end tag of the cell makes the content of a closed cell non-empty.
            $content .= $elm[$dom[$key]['elkey'] ?? -1] ?? '';
            // mark nested tables
            $content = \str_replace('<table', '<table nested="true"', $content);
            // remove thead sections from nested tables
            $content = \str_replace('<thead>', '', $content);
            $content = \str_replace('</thead>', '', $content);
        }

        $parentref = &$dom[$parent];
        $parentref['content'] = $content;
        // store header rows on a new table
        if ($keyValue === 'tr' && $parentNode['thead'] !== '') {
            if ($tableparentNode === null || $tableparentNode['thead'] === '') {
                $tableelkey = $tableparentNode['elkey'] ?? null;

                $tablenode['thead'] =
                    $cssarray . ($tableelkey !== null && isset($elm[$tableelkey]) ? $elm[$tableelkey] : '');
            }
            for ($idx = $parent; $idx <= $key; ++$idx) {
                $elidx = $dom[$idx]['elkey'] ?? null;
                if ($elidx === null) {
                    continue;
                }

                $elhtml = $elm[$elidx] ?? null;
                if ($elhtml === null) {
                    continue;
                }

                $tablenode['thead'] = ($tablenode['thead'] ?? '') . $elhtml;
            }
            // header elements must be always contained in a single page

            $parentref['attribute']['nobr'] = 'true';
        }
        if ($keyValue === 'table' && $parentNode['thead'] !== '') {
            // remove the nobr attributes from the table header

            $parentref['thead'] = \str_replace(' nobr="true"', '', $parentref['thead'] ?? '');

            $parentref['thead'] .= '</tablehead>';
        }
        unset($parentref);

        if ($keyValue === 'caption' && $tableparent > 0) {
            $captionSide = $parentNode['caption-side'] !== '' ? \strtolower(\trim($parentNode['caption-side'])) : 'top';
            $captionhtml = $cssarray;
            for ($idx = $parent; $idx <= $key; ++$idx) {
                // Suppress in-flow rendering of the full caption subtree; it
                // will be replayed deterministically at table open/close.
                if (!isset($dom[$idx])) {
                    continue;
                }

                // A slim text node takes 'hide' from its parent.
                if (!isset($dom[$idx]['slim']) || $dom[$idx]['tag']) {
                    $hidden = &$dom[$idx];
                    $hidden['hide'] = true;
                    unset($hidden);
                }

                $elkey = $dom[$idx]['elkey'];
                if (isset($elm[$elkey])) {
                    $captionhtml .= $elm[$elkey];
                }
            }

            if ($captionSide === 'bottom') {
                $tablenode['caption-bottom-html'] = $captionhtml;
            } else {
                $tablenode['caption-top-html'] = $captionhtml;
            }
        }
        unset($tablenode);
    }

    /**
     * Parse the attributes of a tag (the tag text without the angle brackets).
     *
     * Values may be quoted or unquoted; valueless boolean attributes (e.g. readonly,
     * required, disabled) are set to "true". Character references are decoded in
     * every value except href, which is decoded when the link annotation is written.
     *
     * @param string $element Tag text without the angle brackets.
     * @param string $tagname Lowercase tag name (not parsed as an attribute).
     *
     * @return array<string, string>
     */
    protected function parseHTMLTagAttributeValues(string $element, string $tagname): array
    {
        $attributes = [];
        $attr_array = [];
        \preg_match_all(
            '/([a-zA-Z_:][a-zA-Z0-9_:\-\.]*)[\t\n\x0B\f\r ]*(?:=[\t\n\x0B\f\r ]*(?:"([^"]*)"|\'([^\']*)\'|([^\t\n\x0B\f\r "\'`=<>]+)))?/',
            $element,
            $attr_array,
            PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL,
        );
        foreach ($attr_array as $attrm) {
            $name = isset($attrm[1]) ? \strtolower($attrm[1]) : '';
            if ($name === '' || $tagname !== '' && $name === $tagname) {
                continue;
            }

            // An unmatched value group is null, so an empty quoted value stays empty.
            $value = $attrm[2] ?? $attrm[3] ?? $attrm[4] ?? 'true';
            if ($name !== 'href') {
                $value = \html_entity_decode($value, ENT_QUOTES, $this->encoding);
            }

            $attributes[$name] = $value;
        }

        return $attributes;
    }

    /**
     * Process HTML DOM Opening Tag.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param array<string, string> $css
     * @param array<int> $level
     * @param string $element
     * @param int $key
     * @param bool $thead
     *
     * @return void
     *
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws PdfException
     */
    protected function processHTMLDOMOpeningTag(
        array &$dom,
        array $css,
        array &$level,
        string $element,
        int $key,
        bool $thead,
    ): void {
        $dom[$key]['opening'] = true;
        if ($this->htmlDOMChildKeys !== null) {
            $this->htmlDOMChildKeys[$dom[$key]['parent']][] = $key;
        }

        $selfClosing = self::HTML_SELF_CLOSING_TAGS;
        $dom[$key]['self'] = \substr($element, -1, 1) === '/' || \in_array($dom[$key]['value'], $selfClosing, true);
        if (!$dom[$key]['self']) {
            \array_push($level, $key);
        }
        $parentkey = 0;
        if ($key > 0) {
            $parentkey = (int) $dom[$key]['parent'];

            $this->inheritHTMLProperties($dom, $key, $parentkey);
        }

        $dom[$key]['attribute'] = [];
        $tagname = $dom[$key]['value'];
        foreach ($this->parseHTMLTagAttributeValues($element, $tagname) as $name => $value) {
            $dom[$key]['attribute'][$name] = $value;
        }

        // Keep the author-provided inline style separate from merged CSS so
        // selector recomputation against the final DOM can remain idempotent.
        if (!isset($dom[$key]['attribute']['data-tcpdf-inline-style'])) {
            $dom[$key]['attribute']['data-tcpdf-inline-style'] = isset($dom[$key]['attribute']['style'])
                ? $dom[$key]['attribute']['style']
                : '';
        }

        if ($css !== []) {
            // merge CSS style to current style
            $this->getHTMLDOMCSSData($dom, $css, $key);
            if (isset($dom[$key]['cssdata']) && $dom[$key]['cssdata'] !== []) {
                $dom[$key]['attribute']['style'] = $this->implodeCSSData($dom[$key]['cssdata']);
            }
        }
        $this->parseHTMLStyleAttributes($dom, $key, $parentkey);
        $this->parseHTMLAttributes($dom, $key, $thead);
    }

    /**
     * Find the matching closing tag index for an opening DOM tag.
     *
     * @param array<int, THTMLDOMNode> $dom
     */
    protected function findHTMLClosingTagIndex(array $dom, int $startkey): int
    {
        $node = $dom[$startkey] ?? null;
        if ($node === null || !$node['tag'] || !$node['opening'] || $node['value'] === '') {
            return $startkey;
        }

        if (isset($node['closekey'])) {
            return $node['closekey'];
        }

        $tag = $node['value'];
        $depth = 0;
        $numel = \count($dom);
        for ($key = $startkey + 1; $key < $numel; ++$key) {
            $elm = $dom[$key] ?? null;
            if (!\is_array($elm)) {
                continue;
            }

            if (!$elm['tag'] || $elm['value'] === '' || $elm['value'] !== $tag) {
                continue;
            }

            if ($elm['opening']) {
                ++$depth;
                continue;
            }

            if ($depth === 0) {
                return $key;
            }

            --$depth;
        }

        return $startkey;
    }

    /**
     * Find the nearest opening ancestor tag with the given name.
     *
     * The result for each visited node is stored in $hrc['ancestorcache'].
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param string $tagname Lowercase HTML tag name.
     *
     * @return int DOM key or -1 when not found.
     */
    protected function findHTMLAncestorOpeningTag(array &$hrc, int $key, string $tagname): int
    {
        if ($key < 0 || !isset($hrc['dom'][$key])) {
            return -1;
        }

        $parent = $hrc['dom'][$key]['parent'];
        $visited = [];
        $found = -1;

        while ($parent >= 0 && isset($hrc['dom'][$parent])) {
            if (isset($hrc['ancestorcache'][$tagname][$parent])) {
                $found = $hrc['ancestorcache'][$tagname][$parent];
                break;
            }

            if (isset($visited[$parent])) {
                break;
            }
            $visited[$parent] = true;

            $ancestor = $hrc['dom'][$parent];
            if ($ancestor['tag'] && $ancestor['opening'] && $ancestor['value'] === $tagname) {
                $found = $parent;
                break;
            }

            $parent = $ancestor['parent'];
        }

        // each visited node has the same nearest matching node, itself included
        foreach (\array_keys($visited) as $node) {
            $hrc['ancestorcache'][$tagname][$node] = $found;
        }

        if ($found >= 0) {
            $hrc['ancestorcache'][$tagname][$found] = $found;
        }

        return $found;
    }

    /**
     * Extract plain text content for a DOM node, including nested text children.
     *
     * @param array<int, THTMLDOMNode> $dom DOM array.
     */
    protected function getHTMLNodeTextContent(array $dom, int $startkey): string
    {
        $node = $dom[$startkey] ?? null;
        if ($node === null || !$node['tag'] || !$node['opening']) {
            return '';
        }

        $endkey = $this->findHTMLClosingTagIndex($dom, $startkey);
        if ($endkey <= $startkey) {
            return '';
        }

        $text = '';
        for ($idx = $startkey + 1; $idx < $endkey; ++$idx) {
            $node = $dom[$idx] ?? [];
            if (($node['tag'] ?? false) || !isset($node['value']) || $node['value'] === '') {
                continue;
            }

            $text .= $node['value'];
        }

        $text = \preg_replace('/\s+/u', ' ', $text) ?? '';
        return \trim($text);
    }

    /**
     * Return the accessible name of a link, in the order used for HTML links:
     * aria-labelledby, aria-label, the name from content, then title.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param-out THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM key of the opening link tag.
     *
     * @return array{string, bool} The whitespace-collapsed name, and true when it
     *         comes from aria-labelledby or aria-label.
     */
    protected function getHTMLLinkName(array &$hrc, int $key): array
    {
        $dom = $hrc['dom'];
        $ids = $this->getHTMLNodeAttribute($dom, $key, 'aria-labelledby');
        if (\trim($ids) !== '') {
            if (!isset($hrc['idcache'])) {
                $hrc['idcache'] = $this->getHTMLIdKeys($dom);
            }

            $name = $this->getHTMLLabelledByName($dom, $hrc['idcache'], $ids);
            if ($name !== '') {
                return [$name, true];
            }
        }

        $name = $this->collapseHTMLName($this->getHTMLNodeAttribute($dom, $key, 'aria-label'));
        if ($name !== '') {
            return [$name, true];
        }

        $name = $this->getHTMLNameFromContent($dom, $key);
        if ($name !== '') {
            return [$name, false];
        }

        return [$this->collapseHTMLName($this->getHTMLNodeAttribute($dom, $key, 'title')), false];
    }

    /**
     * Return the string value of an attribute of an opening tag, or an empty string.
     *
     * @param array<int, THTMLDOMNode> $dom DOM array.
     */
    protected function getHTMLNodeAttribute(array $dom, int $key, string $name): string
    {
        $node = $dom[$key] ?? null;
        if ($node === null || isset($node['slim'])) {
            return '';
        }

        $val = $node['attribute'][$name] ?? '';
        return \is_string($val) ? $val : '';
    }

    /**
     * Return the name of the elements referenced by an aria-labelledby value: the
     * name of each element with one of the space-separated ids, joined with a space.
     * Ids that are not found are skipped.
     *
     * @param array<int, THTMLDOMNode> $dom DOM array.
     * @param array<string, int> $idkeys DOM key of the first element with each id.
     * @param string $ids Space-separated element ids.
     */
    protected function getHTMLLabelledByName(array $dom, array $idkeys, string $ids): string
    {
        $idlist = \preg_split('/[\t\n\x0B\f\r ]+/', \trim($ids), -1, \PREG_SPLIT_NO_EMPTY);
        if (!\is_array($idlist) || $idlist === []) {
            return '';
        }

        $parts = [];
        foreach ($idlist as $id) {
            $key = $idkeys[$id] ?? -1;
            if ($key < 0) {
                continue;
            }

            $parts[] = $this->getHTMLNodeOwnName($dom, $key) ?? $this->getHTMLNameFromContent($dom, $key);
        }

        return $this->collapseHTMLName(\implode(' ', $parts));
    }

    /**
     * Return the DOM key of the first opening tag with each id attribute value.
     *
     * @param array<int, THTMLDOMNode> $dom DOM array.
     *
     * @return array<string, int>
     */
    protected function getHTMLIdKeys(array $dom): array
    {
        $idkeys = [];
        foreach ($dom as $key => $node) {
            if (isset($node['slim']) || !$node['tag'] || !$node['opening']) {
                continue;
            }

            $id = $node['attribute']['id'] ?? '';
            if (\is_string($id) && $id !== '' && !isset($idkeys[$id])) {
                $idkeys[$id] = $key;
            }
        }

        return $idkeys;
    }

    /**
     * Return the name an element provides in place of its content: a non-empty
     * aria-label, or the alt (else title) of an image. Returns null when the
     * name comes from the content.
     *
     * @param array<int, THTMLDOMNode> $dom DOM array.
     */
    protected function getHTMLNodeOwnName(array $dom, int $key): ?string
    {
        $label = $this->collapseHTMLName($this->getHTMLNodeAttribute($dom, $key, 'aria-label'));
        if ($label !== '') {
            return $label;
        }

        $node = $dom[$key] ?? null;
        if ($node === null || isset($node['slim']) || $node['value'] !== 'img') {
            return null;
        }

        if (isset($node['attribute']['alt'])) {
            return $this->collapseHTMLName($this->getHTMLNodeAttribute($dom, $key, 'alt'));
        }

        return $this->collapseHTMLName($this->getHTMLNodeAttribute($dom, $key, 'title'));
    }

    /**
     * Return the name from content of an element: its text, with the own name of
     * descendants that have one, and without hidden descendants (hidden or
     * aria-hidden="true" attribute, or display: none). Block elements separate words.
     *
     * @param array<int, THTMLDOMNode> $dom DOM array.
     * @param int $startkey DOM key of the opening tag.
     */
    protected function getHTMLNameFromContent(array $dom, int $startkey): string
    {
        $endkey = $this->findHTMLClosingTagIndex($dom, $startkey);
        $text = '';
        for ($idx = $startkey + 1; $idx < $endkey; ++$idx) {
            $node = $dom[$idx] ?? null;
            if ($node === null) {
                continue;
            }

            if (!$node['tag']) {
                $text .= $node['value'];
                continue;
            }

            $block = \in_array($node['value'], self::HTML_BLOCK_TAGS, true);
            if (isset($node['slim']) || !$node['opening']) {
                $text .= $block ? ' ' : '';
                continue;
            }

            $closekey = $node['self'] ?? false ? $idx : \max($idx, $this->findHTMLClosingTagIndex($dom, $idx));
            if (
                ($node['hide'] ?? false)
                || isset($node['attribute']['hidden'])
                || $this->getHTMLNodeAttribute($dom, $idx, 'aria-hidden') === 'true'
            ) {
                $idx = $closekey;
                continue;
            }

            $own = $this->getHTMLNodeOwnName($dom, $idx);
            if ($own !== null) {
                $text .= $block ? ' ' . $own . ' ' : $own;
                $idx = $closekey;
                continue;
            }

            $text .= $block ? ' ' : '';
        }

        return $this->collapseHTMLName($text);
    }

    /**
     * Collapse white space runs to one space and trim.
     */
    protected function collapseHTMLName(string $name): string
    {
        return \trim(\preg_replace('/\s+/u', ' ', $name) ?? '');
    }
}
