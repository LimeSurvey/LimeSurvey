<?php

declare(strict_types=1);

/**
 * Document.php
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
use Com\Tecnick\Pdf\Exception as PdfException;

/**
 * Com\Tecnick\Pdf\SVG\Document
 *
 * SVG document loading, size, prescan and output.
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
 * @phpstan-import-type TSVGSize from \Com\Tecnick\Pdf\SVG
 * @phpstan-import-type TSVGStyle from \Com\Tecnick\Pdf\SVG
 * @phpstan-import-type TSVGAttributes from \Com\Tecnick\Pdf\SVG
 */
trait Document
{
    /**
     * Get the SVG data from a file or data string.
     *
     * @param string $img
     *
     * @return string
     *
     * @throws \Com\Tecnick\File\Exception
     */
    protected function getRawSVGData(string $img, bool $useMarkupResources = false): string
    {
        if ($img === '' || $img[0] === '@' && \strlen($img) === 1) {
            return '';
        }
        if ($img[0] === '@') { // image from string
            return \substr($img, 1);
        }

        $imgpath = \str_contains($img, '://') ? $img : $this->getSVGLocalPath($img);

        $fileHelper = $useMarkupResources ? $this->markupFile : $this->file;
        $data = $fileHelper->getFileData($imgpath);

        return \is_string($data) ? $data : '';
    }

    /**
     * Get the raw value of an attribute of the root SVG tag.
     *
     * @param string $attributes The raw attributes string of the root SVG tag.
     * @param string $name The attribute name.
     *
     * @return string The attribute value, or an empty string if not set.
     */
    protected function getSVGRootAttribute(string $attributes, string $name): string
    {
        $tmp = [];
        $pattern =
            '/[\t\n\x0B\f\r ]+'
            . \preg_quote(\strtolower($name), '/')
            . '[\t\n\x0B\f\r ]*=[\t\n\x0B\f\r ]*(["\'])(.*?)\1/s';
        if (AsciiPattern::matchFolded($pattern, $attributes, $tmp) !== 1) {
            return '';
        }

        return $tmp[2] ?? '';
    }

    /**
     * Convert a length attribute of the root SVG tag to user units.
     * Empty, 'auto', percentage and non-numeric values are returned as 0.0 (unspecified).
     *
     * @param string $val The raw attribute value.
     *
     * @return float The length in user units.
     */
    protected function getSVGRootLength(string $val): float
    {
        $raw = \trim($val);
        if ($raw === '' || \strcasecmp($raw, 'auto') === 0 || \str_ends_with($raw, '%')) {
            return 0.0;
        }

        try {
            return $this->svgUnitToUnit($raw);
        } catch (PdfException) {
            return 0.0;
        }
    }

    /**
     * Parse the viewBox attribute of the root SVG tag.
     *
     * @param string $val The raw attribute value: "min-x min-y width height",
     *                    separated by whitespace and/or commas.
     *
     * @return array{float, float, float, float}|null The four numbers in SVG user units,
     *         or null when the value is missing, malformed, or has a non-positive size.
     */
    protected function getSVGRootViewBox(string $val): ?array
    {
        $vals = \preg_split('/[\t\n\x0B\f\r ,]+/', \trim($val), -1, \PREG_SPLIT_NO_EMPTY);
        if (
            !\is_array($vals)
            || \count($vals) !== 4
            || !isset($vals[0], $vals[1], $vals[2], $vals[3])
            || !\is_numeric($vals[0])
            || !\is_numeric($vals[1])
            || !\is_numeric($vals[2])
            || !\is_numeric($vals[3])
        ) {
            return null;
        }

        $vbw = (float) $vals[2];
        $vbh = (float) $vals[3];
        if ($vbw <= 0.0 || $vbh <= 0.0) {
            return null;
        }

        return [(float) $vals[0], (float) $vals[1], $vbw, $vbh];
    }

    /**
     * Get the intrinsic size of the root SVG tag, using the viewBox to
     * resolve the width and height attributes that are not specified.
     *
     * @param float $width The width in user units, or 0.0 if not specified.
     * @param float $height The height in user units, or 0.0 if not specified.
     * @param float $vbw The viewBox width in user units.
     * @param float $vbh The viewBox height in user units.
     *
     * @return array{float, float} The width and height in user units.
     */
    protected function getSVGIntrinsicSize(float $width, float $height, float $vbw, float $vbh): array
    {
        if ($vbw <= 0.0 || $vbh <= 0.0) {
            return [$width, $height];
        }
        if ($width <= 0.0 && $height <= 0.0) {
            return [$vbw, $vbh];
        }
        if ($width <= 0.0) {
            return [($height * $vbw) / $vbh, $height];
        }
        if ($height <= 0.0) {
            return [$width, ($width * $vbh) / $vbw];
        }

        return [$width, $height];
    }

    /**
     * Get the SVG size from the SVG data.
     *
     * @param string $data The string containing the SVG image data.
     *
     * @return TSVGSize Associative array with dimensions.
     *
     * @throws \Com\Tecnick\Pdf\Exception
     */
    protected function getSVGSize(string $data): array
    {
        $out = [
            'width' => 0.0,
            'height' => 0.0,
            'viewBox' => [0.0, 0.0, 0.0, 0.0],
            'ar_align' => 'xMidYMid',
            'ar_ms' => 'meet',
        ];

        $regs = [];
        AsciiPattern::matchFolded('/<svg([^\>]*)>/s', $data, $regs);
        if (!isset($regs[1]) || $regs[1] === '') {
            return $out;
        }

        $out['width'] = \max(0.0, $this->getSVGRootLength($this->getSVGRootAttribute($regs[1], 'width')));
        $out['height'] = \max(0.0, $this->getSVGRootLength($this->getSVGRootAttribute($regs[1], 'height')));

        $viewBox = $this->getSVGRootViewBox($this->getSVGRootAttribute($regs[1], 'viewBox'));
        if ($viewBox === null) {
            return $out;
        }

        $out['viewBox'] = [
            0 => $this->svgUnitToUnit($viewBox[0]),
            1 => $this->svgUnitToUnit($viewBox[1]),
            2 => $this->svgUnitToUnit($viewBox[2]),
            3 => $this->svgUnitToUnit($viewBox[3]),
        ];
        [$out['width'], $out['height']] = $this->getSVGIntrinsicSize(
            $out['width'],
            $out['height'],
            $out['viewBox'][2],
            $out['viewBox'][3],
        );

        // get aspect ratio
        $aspectRatio = \trim($this->getSVGRootAttribute($regs[1], 'preserveAspectRatio'));
        if ($aspectRatio === '') {
            return $out;
        }

        $asr = \preg_split('/[\t\n\x0B\f\r ]+/s', $aspectRatio);
        if (!\is_array($asr) || \count($asr) < 1) {
            return $out;
        }
        switch (\count($asr)) {
            case 3:
                if (isset($asr[1], $asr[2])) {
                    $out['ar_align'] = $asr[1];
                    $out['ar_ms'] = $asr[2];
                }
                break;
            case 2:
                if (isset($asr[0], $asr[1])) {
                    $out['ar_align'] = $asr[0];
                    $out['ar_ms'] = $asr[1];
                }
                break;
            case 1:
                $out['ar_align'] = $asr[0];
                $out['ar_ms'] = 'meet';
                break;
        }

        return $out;
    }

    /**
     * Pre-scan SVG data to collect gradient definitions before the main parse.
     *
     * SVG allows forward references to gradients defined later in <defs>, while
     * the main parser generates PDF commands in a single pass. This scan extracts
     * <linearGradient>, <radialGradient> and <stop> elements and feeds them
     * through the tag handlers to populate the gradient arrays first.
     *
     * @param string $data Raw SVG XML string.
     * @param int    $soid SVG object ID.
     */
    protected function prescanSVGGradients(string $data, int $soid): void
    {
        $gradientDepth = 0;
        $startHandler = function (\XMLParser $xmlParser, string $name, array $attr) use ($soid, &$gradientDepth): void {
            unset($xmlParser);
            $attr = $this->getSVGPrescanAttributes($attr);
            $name = $this->removeTagNamespace($name);
            try {
                switch ($name) {
                    case 'linearGradient':
                        $this->parseSVGTagSTARTlinearGradient($soid, $attr);
                        $gradientDepth = 1;
                        break;
                    case 'radialGradient':
                        $this->parseSVGTagSTARTradialGradient($soid, $attr);
                        $gradientDepth = 1;
                        break;
                    case 'stop':
                        if ($gradientDepth === 0) {
                            break;
                        }
                        $svgstyle = $this->getSVGPrescanStopStyle($attr);
                        $this->parseSVGTagSTARTstop($soid, $attr, $svgstyle);
                        break;
                }
            } catch (\Com\Tecnick\Color\Exception|PdfException $exc) {
                // Prescan is only an optimization for forward gradient references.
                // If it fails, keep parsing the SVG with the regular parser.
                unset($exc);
            }
        };
        $endHandler = function (\XMLParser $xmlParser, string $name) use (&$gradientDepth): void {
            unset($xmlParser);
            $name = $this->removeTagNamespace($name);
            if ($name === 'linearGradient' || $name === 'radialGradient') {
                $gradientDepth = 0;
            }
        };

        $scanner = \xml_parser_create('UTF-8');
        \xml_parser_set_option($scanner, XML_OPTION_CASE_FOLDING, 0);
        \xml_set_element_handler($scanner, $startHandler, $endHandler);
        \xml_parse($scanner, $data);
        unset($scanner);
    }

    /**
     * Pre-scan SVG data to collect the stylesheets before the main parse.
     *
     * A CSS rule applies to the whole document, while the main parser matches the
     * rules as it emits the elements, so the stylesheets are collected first and
     * the <style> content is discarded during the main parse.
     *
     * @param string $data Raw SVG XML string.
     * @param int    $soid SVG object ID.
     */
    protected function prescanSVGStyleSheets(string $data, int $soid): void
    {
        $styledepth = 0;
        $buffer = '';
        $startHandler = function (\XMLParser $xmlParser, string $name, array $attr) use (&$styledepth): void {
            unset($xmlParser, $attr);
            if ($this->removeTagNamespace($name) === 'style') {
                ++$styledepth;
            }
        };
        $endHandler = function (\XMLParser $xmlParser, string $name) use ($soid, &$styledepth, &$buffer): void {
            unset($xmlParser);
            if ($this->removeTagNamespace($name) !== 'style' || $styledepth <= 0) {
                return;
            }

            --$styledepth;
            $this->addSVGStyleSheet($soid, $buffer);
            $buffer = '';
        };
        $dataHandler = static function (\XMLParser $xmlParser, string $text) use (&$styledepth, &$buffer): void {
            unset($xmlParser);
            if ($styledepth > 0) {
                $buffer .= $text;
            }
        };

        $scanner = \xml_parser_create('UTF-8');
        \xml_parser_set_option($scanner, XML_OPTION_CASE_FOLDING, 0);
        \xml_set_element_handler($scanner, $startHandler, $endHandler);
        \xml_set_character_data_handler($scanner, $dataHandler);
        \xml_parse($scanner, $data);
        unset($scanner);
    }

    /**
     * Normalize XML parser callback attributes for gradient prescan handlers.
     *
     * @param array<int|string, mixed> $xmlAttr Raw XML callback attributes.
     *
     * @return TSVGAttributes
     */
    protected function getSVGPrescanAttributes(array $xmlAttr): array
    {
        /** @var TSVGAttributes $attr */
        $attr = [];

        foreach (self::SVGGRADIENTATTRIB as $key) {
            if (!isset($xmlAttr[$key])) {
                continue;
            }

            if (!\is_scalar($xmlAttr[$key])) {
                continue;
            }

            $value = (string) $xmlAttr[$key];
            switch ($key) {
                case 'id':
                case 'x1':
                case 'y1':
                case 'x2':
                case 'y2':
                case 'cx':
                case 'cy':
                case 'fx':
                case 'fy':
                case 'r':
                case 'offset':
                case 'gradientUnits':
                case 'gradientTransform':
                case 'xlink:href':
                case 'href':
                case 'stop-color':
                case 'stop-opacity':
                case 'style':
                    $attr[$key] = $value;
                    break;
            }
        }

        return $attr;
    }

    /**
     * Build the minimal typed style array needed to parse a gradient stop.
     *
     * @param TSVGAttributes $attr Prescanned stop tag attributes.
     *
     * @return TSVGStyle
     */
    protected function getSVGPrescanStopStyle(array $attr): array
    {
        $svgstyle = self::DEFSVGSTYLE;

        if (isset($attr['stop-color'])) {
            $svgstyle['stop-color'] = $attr['stop-color'];
        }
        if (isset($attr['stop-opacity'])) {
            $svgstyle['stop-opacity'] = $this->normalizeSVGAlphaValue($attr['stop-opacity']);
        }

        // Check inline style attribute for stop-color / stop-opacity.
        if (isset($attr['style'])) {
            $matches = [];
            if (
                AsciiPattern::matchFolded(
                    '/stop-color[\t\n\x0B\f\r ]*:[\t\n\x0B\f\r ]*([^;]+)/',
                    $attr['style'],
                    $matches,
                ) === 1
            ) {
                if (isset($matches[1])) {
                    $svgstyle['stop-color'] = \trim($matches[1]);
                }
            }
            if (
                AsciiPattern::matchFolded(
                    '/stop-opacity[\t\n\x0B\f\r ]*:[\t\n\x0B\f\r ]*([^;]+)/',
                    $attr['style'],
                    $matches,
                ) === 1
            ) {
                if (isset($matches[1])) {
                    $svgstyle['stop-opacity'] = $this->normalizeSVGAlphaValue($matches[1]);
                }
            }
        }

        return $svgstyle;
    }

    /**
     * Add a new SVG image and return its object ID.
     *
     * Relative image references resolve against the directory of the SVG file or URL;
     * SVG data ('@') has no base directory. Nested SVG images are limited by
     * SVGMAXIMAGEDEPTH, SVGMAXIMAGECOUNT and SVGMAXIMAGEBYTES per top-level call, and a
     * source already open in the chain of nested images is refused.
     *
     * @param string $img The path to the SVG file, or the SVG image data prefixed with '@'.
     * @param float $posx X position in user units.
     * @param float $posy Y position in user units.
     * @param float $width Width in user units.
     * @param float $height Height in user units.
     * @param float $pageheight Page height in user units.
     *
     * @return int The SVG object ID.
     *
     * @throws PdfException If SVG data is invalid, parsing fails, or a nested image limit is reached.
     * @throws \Com\Tecnick\File\Exception If the SVG file cannot be read.
     * @throws \Com\Tecnick\Pdf\Page\Exception If page dimensions cannot be read.
     */
    public function addSVG(
        string $img,
        float $posx = 0.0,
        float $posy = 0.0,
        float $width = 0.0,
        float $height = 0.0,
        float $pageheight = 0.0,
        bool $useMarkupResources = false,
    ): int {
        $nested = $this->svgnest['chain'] !== [];
        if ($nested) {
            if (\count($this->svgnest['chain']) > static::SVGMAXIMAGEDEPTH) {
                throw new PdfException(self::SVGNESTDEPTH);
            }
            ++$this->svgnest['count'];
            if ($this->svgnest['count'] > static::SVGMAXIMAGECOUNT) {
                throw new PdfException(self::SVGNESTCOUNT);
            }
        }

        $src = $this->getSVGSource($img, $useMarkupResources, $nested);

        if ($nested) {
            if (isset($this->svgnest['chain'][$src['key']])) {
                throw new PdfException(self::SVGNESTCYCLE);
            }
            $this->svgnest['bytes'] += \strlen($src['data']);
            if ($this->svgnest['bytes'] > static::SVGMAXIMAGEBYTES) {
                throw new PdfException(self::SVGNESTBYTES);
            }
        }

        $this->svgnest['chain'][$src['key']] = true;
        try {
            return $this->addSVGData(
                $src['data'],
                $src['dir'],
                $posx,
                $posy,
                $width,
                $height,
                $pageheight,
                $useMarkupResources,
            );
        } finally {
            unset($this->svgnest['chain'][$src['key']]);
            if (!$nested) {
                $this->svgnest = self::SVGNESTDEF;
            }
        }
    }

    /**
     * Return the data, the base directory and the source key of an SVG image.
     *
     * The key is the resolved path, the URL, or a hash of the SVG data. A nested local
     * reference must pass the file helper validation before it is resolved, and the data
     * of nested sources is read once per top-level addSVG() call.
     *
     * @param string $img The path to the SVG file, a URL, or the SVG image data prefixed with '@'.
     * @param bool $useMarkupResources True to read with the markup resource file helper.
     * @param bool $nested True for an SVG loaded by an <image> element of another SVG.
     *
     * @return array{data: string, dir: string, key: string}
     *
     * @throws PdfException If the source is refused, unreadable or empty.
     * @throws \Com\Tecnick\File\Exception If a remote transfer is aborted.
     */
    protected function getSVGSource(string $img, bool $useMarkupResources, bool $nested): array
    {
        if ($img === '' || $img === '@') {
            throw new PdfException('Invalid SVG');
        }

        if ($img[0] === '@') {
            $data = \substr($img, 1);
            return ['data' => $data, 'dir' => '', 'key' => 'data:' . \hash('xxh128', $data)];
        }

        $fileHelper = $useMarkupResources ? $this->markupFile : $this->file;
        if (\str_contains($img, '://')) {
            $key = $img;
        } elseif ($nested) {
            $key = $fileHelper->resolveLocalPath($img);
            if (!$fileHelper->isAllowedFile($key)) {
                throw new PdfException('Invalid SVG');
            }
        } else {
            $key = $this->getSVGLocalPath($img);
        }

        if ($nested && isset($this->svgnest['cache'][$key])) {
            $data = $this->svgnest['cache'][$key];
        } else {
            $data = $fileHelper->getFileData($key);
            $data = \is_string($data) ? $data : '';
            if ($nested) {
                $this->svgnest['cache'][$key] = $data;
            }
        }

        if ($data === '') {
            throw new PdfException('Invalid SVG');
        }

        return ['data' => $data, 'dir' => $this->getSVGBaseDir($key), 'key' => $key];
    }

    /**
     * Return the canonical path of a local SVG file, or the path unchanged when it does not resolve.
     */
    protected function getSVGLocalPath(string $img): string
    {
        $realPath = \realpath($img);
        return \is_string($realPath) && $realPath !== '' ? $realPath : $img;
    }

    /**
     * Return the directory that the relative image references of an SVG resolve against.
     *
     * SVG data ('@') has no base directory. For a URL the query and the fragment are
     * removed before the last path segment.
     *
     * @param string $source Resolved path, URL, or SVG data prefixed with '@'.
     */
    protected function getSVGBaseDir(string $source): string
    {
        if ($source === '' || $source[0] === '@') {
            return '';
        }

        $schemepos = \strpos($source, '://');
        if ($schemepos !== false) {
            $url = \explode('#', \explode('?', $source, 2)[0], 2)[0];
            $slashpos = \strrpos($url, '/');
            if ($slashpos === false || $slashpos < ($schemepos + 3)) {
                return $url;
            }

            return \substr($url, 0, $slashpos);
        }

        $dir = \dirname($source);
        return $dir === '.' ? '' : $dir;
    }

    /**
     * Add a new SVG image from its data and return its object ID.
     *
     * The graphics state of the Graph object is restored to its level before the call:
     * levels left open by the SVG content are closed in the output.
     *
     * @param string $data SVG data.
     * @param string $imgdir Directory that the relative image references resolve against.
     * @param float $posx X position in user units.
     * @param float $posy Y position in user units.
     * @param float $width Width in user units.
     * @param float $height Height in user units.
     * @param float $pageheight Page height in user units.
     * @param bool $useMarkupResources True to resolve resources as markup resources.
     *
     * @return int The SVG object ID.
     *
     * @throws PdfException If SVG data is invalid or parsing fails.
     * @throws \Com\Tecnick\Pdf\Page\Exception If page dimensions cannot be read.
     */
    protected function addSVGData(
        string $data,
        string $imgdir,
        float $posx,
        float $posy,
        float $width,
        float $height,
        float $pageheight,
        bool $useMarkupResources,
    ): int {
        if ($pageheight <= 0.0) {
            $pageheight = $this->page->getPage()['height'];
        }
        $prevPageHeight = $this->graph->setPageHeight($pageheight);
        $level = $this->graph->getTransformIndex();
        try {
            return $this->addSVGDataObject(
                $data,
                $imgdir,
                $posx,
                $posy,
                $width,
                $height,
                $pageheight,
                $useMarkupResources,
                $level,
            );
        } finally {
            // An exception leaves no level of this image open.
            while ($this->graph->getTransformIndex() > $level) {
                $this->graph->getStopTransform();
            }
            $this->graph->setPageHeight($prevPageHeight);
        }
    }

    /**
     * Create the SVG object of an image from its data and return its object ID.
     *
     * A drawing placed again with the same aspect ratio is painted from a Form XObject
     * template built on its second placement (see getSVGTemplateKey()).
     *
     * @param string $data SVG data.
     * @param string $imgdir Directory that the relative image references resolve against.
     * @param float $posx X position in user units.
     * @param float $posy Y position in user units.
     * @param float $width Width in user units.
     * @param float $height Height in user units.
     * @param float $pageheight Page height in user units.
     * @param bool $useMarkupResources True to resolve resources as markup resources.
     * @param int $level Graph transformation index before the image.
     *
     * @return int The SVG object ID.
     *
     * @throws PdfException If SVG data is invalid or parsing fails.
     * @throws \Com\Tecnick\Pdf\Page\Exception If page dimensions cannot be read.
     */
    protected function addSVGDataObject(
        string $data,
        string $imgdir,
        float $posx,
        float $posy,
        float $width,
        float $height,
        float $pageheight,
        bool $useMarkupResources,
        int $level,
    ): int {
        $size = $this->getSVGSize($data);
        if ($size['width'] <= 0.0 || $size['height'] <= 0.0) {
            throw new PdfException('Invalid SVG size');
        }

        // calculate image width && height on document
        if ($width <= 0.0 && $height <= 0.0) {
            // convert image size to document unit
            $width = $size['width'];
            $height = $size['height'];
        } elseif ($width <= 0.0) {
            $width = ($height * $size['width']) / $size['height'];
        } elseif ($height <= 0.0) {
            $height = ($width * $size['height']) / $size['width'];
        }

        $tkey = $this->getSVGTemplateKey($data, $imgdir, $useMarkupResources, $width, $height);
        $tid = $tkey === '' ? null : $this->svgtemplates[$tkey] ?? null;
        if ($tid === null) {
            if ($tkey !== '') {
                if (\count($this->svgtemplates) >= self::SVGTEMPLATESIZE) {
                    $this->svgtemplates = [];
                }

                $this->svgtemplates[$tkey] = false;
            }

            return $this->addSVGDataPlacement(
                $data,
                $imgdir,
                $size,
                [$posx, $posy, $width, $height],
                $pageheight,
                $this->page->getPage()['width'],
                $useMarkupResources,
                $level,
            );
        }

        if ($tid === false) {
            $tid = $this->addSVGTemplate($data, $imgdir, $size, $width, $height, $useMarkupResources, $level);
            $this->svgtemplates[$tkey] = $tid;
        }

        return $this->addSVGTemplatePlacement($tid, $posx, $posy, $width, $height, $pageheight);
    }

    /**
     * Return the template key of an SVG drawing: the data, the image directory, the
     * resource mode and the aspect ratio of the placement.
     *
     * Returns an empty string for a drawing that is not painted from a template: a
     * drawing with links (annotations are placed on the page), a placement inside an
     * XObject template, or inside a transformation (this includes nested images).
     *
     * @param string $data SVG data.
     * @param string $imgdir Directory that the relative image references resolve against.
     * @param bool $useMarkupResources True to resolve resources as markup resources.
     * @param float $width Width in user units.
     * @param float $height Height in user units.
     */
    protected function getSVGTemplateKey(
        string $data,
        string $imgdir,
        bool $useMarkupResources,
        float $width,
        float $height,
    ): string {
        if ($this->xobjtid !== '') {
            return '';
        }

        foreach ($this->graph->getTransformStack() as $matrices) {
            if ($matrices !== []) {
                return '';
            }
        }

        if (\preg_match('/<(?:[A-Za-z_][A-Za-z0-9_.-]*:)?[aA][\t\n\r >\/]/', $data) === 1) {
            return '';
        }

        return \implode("\x1F", [
            \hash('xxh128', $data),
            $imgdir,
            $useMarkupResources ? 'M' : 'F',
            \sprintf('%.6F', $width / $height),
        ]);
    }

    /**
     * Parse an SVG drawing into a Form XObject template of the given size and return
     * the template ID. The drawing is parsed as placed at the origin of a page of the
     * template size.
     *
     * @param string $data SVG data.
     * @param string $imgdir Directory that the relative image references resolve against.
     * @param TSVGSize $size SVG size from getSVGSize().
     * @param float $width Width in user units.
     * @param float $height Height in user units.
     * @param bool $useMarkupResources True to resolve resources as markup resources.
     * @param int $level Graph transformation index before the image.
     *
     * @throws PdfException If SVG data is invalid or parsing fails.
     */
    protected function addSVGTemplate(
        string $data,
        string $imgdir,
        array $size,
        float $width,
        float $height,
        bool $useMarkupResources,
        int $level,
    ): string {
        $prevPageHeight = $this->graph->setPageHeight($height);
        try {
            $soid = $this->addSVGDataPlacement(
                $data,
                $imgdir,
                $size,
                [0.0, 0.0, $width, $height],
                $height,
                $width,
                $useMarkupResources,
                $level,
            );
        } finally {
            $this->graph->setPageHeight($prevPageHeight);
        }

        $svgobj = &$this->getSVGObjRef($soid);
        $stream = $svgobj['out'];
        $svgobj['out'] = '';
        unset($svgobj);
        return $this->addSVGFormXObject($stream, [0.0, 0.0, $width, $height], null);
    }

    /**
     * Create the SVG object of a placement of an SVG template and return its object ID.
     *
     * @param string $tid Template ID from addSVGTemplate().
     * @param float $posx X position in user units.
     * @param float $posy Y position in user units.
     * @param float $width Width in user units.
     * @param float $height Height in user units.
     * @param float $pageheight Page height in user units.
     */
    protected function addSVGTemplatePlacement(
        string $tid,
        float $posx,
        float $posy,
        float $width,
        float $height,
        float $pageheight,
    ): int {
        $twidth = $this->xobjects[$tid]['w'] ?? $width;
        $theight = $this->xobjects[$tid]['h'] ?? $height;
        $ctm = [
            0 => $twidth > 0.0 ? $width / $twidth : 1.0,
            1 => 0.0,
            2 => 0.0,
            3 => $theight > 0.0 ? $height / $theight : 1.0,
            4 => $this->toPoints($posx),
            5 => $this->toPoints($pageheight - $posy - $height),
        ];

        $soid = (int) \array_key_last($this->svgobjs);
        $soid++;
        $this->svgobjs[$soid] = self::SVGDEFOBJ;
        $this->svgobjs[$soid]['out'] =
            $this->graph->getStartTransform()
            . $this->graph->getTransformation($ctm)
            . '/'
            . $tid
            . ' Do'
            . "\n"
            . $this->graph->getStopTransform();

        return $soid;
    }

    /**
     * Parse an SVG drawing into the output of a new SVG object at the given box and
     * return the object ID.
     *
     * @param string $data SVG data.
     * @param string $imgdir Directory that the relative image references resolve against.
     * @param TSVGSize $size SVG size from getSVGSize().
     * @param array{0: float, 1: float, 2: float, 3: float} $box X, Y, width and height in user units.
     * @param float $pageheight Page height in user units.
     * @param float $pagewidth Page width in user units.
     * @param bool $useMarkupResources True to resolve resources as markup resources.
     * @param int $level Graph transformation index before the image.
     *
     * @throws PdfException If SVG data is invalid or parsing fails.
     */
    protected function addSVGDataPlacement(
        string $data,
        string $imgdir,
        array $size,
        array $box,
        float $pageheight,
        float $pagewidth,
        bool $useMarkupResources,
        int $level,
    ): int {
        [$posx, $posy, $width, $height] = $box;
        // The viewBox origin is mapped to the top-left corner of the image box.
        $originX = 0.0;
        $originY = 0.0;
        if ($size['viewBox'][2] > 0.0 && $size['viewBox'][3] > 0.0) {
            $originX = $size['viewBox'][0];
            $originY = $size['viewBox'][1];
            $size['width'] = $size['viewBox'][2];
            $size['height'] = $size['viewBox'][3];
        } else {
            if ($size['width'] <= 0) {
                $size['width'] = $width;
            }
            if ($size['height'] <= 0) {
                $size['height'] = $height;
            }
        }

        // SVG position && scale factors
        [$svgscale_x, $svgscale_y, $svgoffset_x, $svgoffset_y] = $this->getSVGViewBoxScale(
            $size,
            $posx,
            $posy,
            $width,
            $height,
            $originX,
            $originY,
        );

        $soid = (int) \array_key_last($this->svgobjs);
        $soid++;

        $this->initSVGObject(
            $soid,
            $imgdir,
            $useMarkupResources,
            $pageheight,
            $size['width'],
            $size['height'],
            $pagewidth,
        );

        $out = '';
        $out .= $this->graph->getStartTransform();
        $out .= $this->graph->getRawRect($posx, $posy, $width, $height, 'CNZ');

        // scale && translate
        $esx = $this->toPoints($originX * (1 - $svgscale_x));
        $fsy = $this->toPoints(($pageheight - $originY) * (1 - $svgscale_y));

        $ctm = [
            0 => $svgscale_x,
            1 => 0.0,
            2 => 0.0,
            3 => $svgscale_y,
            4 => $esx + $svgoffset_x,
            5 => $fsy + $svgoffset_y,
        ];

        // The group transparency groups are emitted inside this transform.
        $this->svgobjs[$soid]['placement'] = $ctm;

        $out .= $this->graph->getTransformation($ctm);

        $this->svgobjs[$soid]['out'] .= $out;

        $this->parseSVGData($data, $soid);

        $end = $this->graph->getStopTransform();
        $end .= $this->getSVGClosedGraphicState($level);
        if (!isset($this->svgobjs[$soid]['out'])) {
            $this->svgobjs[$soid]['out'] = '';
        }
        $this->svgobjs[$soid]['out'] .= $end;

        return $soid;
    }

    /**
     * Return the operators that close the graphics state levels left open above the given
     * Graph transformation index, and record a warning when there are any.
     *
     * @param int $level Graph transformation index before the SVG image.
     *
     * @throws PdfException If the SVG content closed a level opened before the image.
     */
    protected function getSVGClosedGraphicState(int $level): string
    {
        $index = $this->graph->getTransformIndex();
        if ($index < $level) {
            throw new PdfException('SVG: graphics state underflow');
        }

        if ($index === $level) {
            return '';
        }

        $out = '';
        while ($this->graph->getTransformIndex() > $level) {
            $out .= $this->graph->getStopTransform();
        }
        $this->addWarning('SVG: graphics state left open by the image content was closed');

        return $out;
    }

    /**
     * Returns the scale factors and the offsets in points that map the viewBox of an
     * SVG image to its box on the page, with the preserveAspectRatio alignment.
     *
     * @param TSVGSize $size SVG size, with the viewBox size as width and height.
     * @param float $posx X position in user units.
     * @param float $posy Y position in user units.
     * @param float $width Width in user units.
     * @param float $height Height in user units.
     * @param float $originX ViewBox min-x in user units.
     * @param float $originY ViewBox min-y in user units.
     *
     * @return array{0: float, 1: float, 2: float, 3: float} X scale, Y scale, X offset, Y offset.
     */
    protected function getSVGViewBoxScale(
        array $size,
        float $posx,
        float $posy,
        float $width,
        float $height,
        float $originX = 0.0,
        float $originY = 0.0,
    ): array {
        $sizeWidth = $size['width'];
        $sizeHeight = $size['height'];
        $svgoffset_x = $this->toPoints($posx - $originX);
        $svgoffset_y = $this->toPoints($originY - $posy);
        $svgscale_x = $width / $sizeWidth;
        $svgscale_y = $height / $sizeHeight;

        // scaling && alignment
        if ($size['ar_align'] !== 'none') {
            // force uniform scaling
            if ($size['ar_ms'] === 'slice') {
                // the entire viewport is covered by the viewBox
                if ($svgscale_x > $svgscale_y) {
                    $svgscale_y = $svgscale_x;
                } elseif ($svgscale_x < $svgscale_y) {
                    $svgscale_x = $svgscale_y;
                }
            } else { // meet
                // the entire viewBox is visible within the viewport
                if ($svgscale_x < $svgscale_y) {
                    $svgscale_y = $svgscale_x;
                } elseif ($svgscale_x > $svgscale_y) {
                    $svgscale_x = $svgscale_y;
                }
            }
            // correct X alignment
            switch (\substr($size['ar_align'], 1, 3)) {
                case 'Min':
                    // do nothing
                    break;
                case 'Max':
                    $svgoffset_x += $this->toPoints($width - ($size['width'] * $svgscale_x));
                    break;
                default:
                case 'Mid':
                    $svgoffset_x += $this->toPoints(($width - ($size['width'] * $svgscale_x)) / 2);
                    break;
            }
            // correct Y alignment
            switch (\substr($size['ar_align'], 5)) {
                case 'Min':
                    // do nothing
                    break;
                case 'Max':
                    $svgoffset_y -= $this->toPoints($height - ($size['height'] * $svgscale_y));
                    break;
                default:
                case 'Mid':
                    $svgoffset_y -= $this->toPoints(($height - ($size['height'] * $svgscale_y)) / 2);
                    break;
            }
        }

        return [$svgscale_x, $svgscale_y, $svgoffset_x, $svgoffset_y];
    }

    /**
     * Create the SVG object of an image, with the page and viewport sizes that the
     * relative units resolve against.
     *
     * @param int $soid SVG object ID.
     * @param string $imgdir Directory of the SVG file.
     * @param bool $useMarkupResources True to resolve resources as markup resources.
     * @param float $pageheight Page height in user units.
     * @param float $vbw ViewBox width.
     * @param float $vbh ViewBox height.
     * @param float $pagewidth Page width in user units.
     */
    protected function initSVGObject(
        int $soid,
        string $imgdir,
        bool $useMarkupResources,
        float $pageheight,
        float $vbw,
        float $vbh,
        float $pagewidth,
    ): void {
        $this->svgobjs[$soid] = self::SVGDEFOBJ;
        $this->svgobjs[$soid]['dir'] = $imgdir;
        $this->svgobjs[$soid]['markupresources'] = $useMarkupResources;
        $this->svgobjs[$soid]['pageheight'] = $pageheight;
        $this->svgobjs[$soid]['refunitval']['page']['width'] = $this->toPoints($pagewidth);
        $this->svgobjs[$soid]['refunitval']['page']['height'] = $this->toPoints($pageheight);
        // The viewBox is the viewport the relative units resolve against.
        $this->svgobjs[$soid]['refunitval']['viewport']['width'] = $this->toPoints($vbw);
        $this->svgobjs[$soid]['refunitval']['viewport']['height'] = $this->toPoints($vbh);
    }

    /**
     * Parse the SVG data into the output of an SVG object, after a prescan of its
     * gradients and stylesheets.
     *
     * @param string $data SVG data.
     * @param int $soid SVG object ID.
     *
     * @throws PdfException If the XML cannot be parsed.
     */
    protected function parseSVGData(string $data, int $soid): void
    {
        // Pre-scan SVG to collect gradient definitions so that forward
        // references (e.g. <defs> at the end of the file) are available
        // when elements that use them are processed during the main parse.
        $this->prescanSVGGradients($data, $soid);

        // Pre-scan the stylesheets so that the rules also reach the elements
        // that precede their <style> element.
        $this->prescanSVGStyleSheets($data, $soid);

        // creates a new XML parser to be used by the other XML functions
        $parser = \xml_parser_create('UTF-8');
        // disable case-folding for this XML parser
        \xml_parser_set_option($parser, XML_OPTION_CASE_FOLDING, 0);
        // sets the element and character data handlers of this SVG object
        \xml_set_element_handler(
            $parser,
            /**
             * @param TSVGAttributes $attr
             *
             * @throws \Com\Tecnick\File\Exception
             * @throws \Com\Tecnick\Pdf\Exception
             * @throws \Com\Tecnick\Pdf\Font\Exception
             * @throws \Com\Tecnick\Pdf\Graph\Exception
             * @throws \Com\Tecnick\Pdf\Image\Exception
             * @throws \Com\Tecnick\Pdf\Page\Exception
             * @throws \Com\Tecnick\Unicode\Exception
             */
            fn(\XMLParser $prs, string $name, array $attr) => $this->handleSVGTagStart($prs, $name, $attr, $soid),
            /**
             * @throws \Com\Tecnick\Pdf\Exception
             * @throws \Com\Tecnick\Pdf\Font\Exception
             * @throws \Com\Tecnick\Pdf\Graph\Exception
             * @throws \Com\Tecnick\Pdf\Page\Exception
             * @throws \Com\Tecnick\Unicode\Exception
             */
            fn(\XMLParser $prs, string $name) => $this->handleSVGTagEnd($prs, $name, $soid),
        );
        \xml_set_character_data_handler(
            $parser,
            /**
             * @throws \Com\Tecnick\File\Exception
             * @throws \Com\Tecnick\Pdf\Font\Exception
             * @throws \Com\Tecnick\Pdf\Image\Exception
             * @throws \Com\Tecnick\Pdf\Page\Exception
             * @throws \Com\Tecnick\Unicode\Exception
             */
            fn(\XMLParser $prs, string $data) => $this->handlerSVGCharacter($prs, $data, $soid),
        );

        // start parsing an XML document
        if (!\xml_parse($parser, $data)) {
            throw new PdfException(\sprintf(
                'SVG Error: %s at line %d',
                \xml_error_string(\xml_get_error_code($parser)),
                \xml_get_current_line_number($parser),
            ));
        }

        // >= PHP 7.0.0 "explicitly unset the reference to parser to avoid memory leaks"
        unset($parser);
    }

    /**
     * Get the PDF output string to print the specified SVG object.
     *
     * @param int   $soid       SVG Object ID (as returned by addSVG).
     *
     * @return string Image PDF page content.
     *
     * @throws PdfException If the SVG object ID is unknown.
     */
    public function getSetSVG(int $soid): string
    {
        if (!isset($this->svgobjs[$soid])) {
            throw new PdfException('Unknownn SVG ID: ' . $soid);
        }

        return $this->svgobjs[$soid]['out'];
    }
}
