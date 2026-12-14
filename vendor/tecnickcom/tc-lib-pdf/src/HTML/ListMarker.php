<?php

declare(strict_types=1);

/**
 * ListMarker.php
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
use Com\Tecnick\Pdf\CSS\ListStyle;
use Com\Tecnick\Pdf\Exception as PdfException;

/**
 * Com\Tecnick\Pdf\HTML\ListMarker
 *
 * HTML list stack, counters and markers.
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
 * @phpstan-import-type THTMLRenderContext from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type StyleDataOpt from \Com\Tecnick\Pdf\Graph\Base
 */
trait ListMarker
{
    /**
     * Sets the default symbol to be used as unordered-list (UL) list-item (LI) bullet.
     *
     * @param string $sym This can be one of the values in self::LIST_SYMBOL
     *                       or an image specified as:'img|type|width|height|image.ext').
     */
    public function setULLIDot(string $sym = '!'): void
    {
        if (\substr($sym, 0, 4) === 'img|') {
            // image type
            $this->ullidot = $sym;
            return;
        }

        $sym = ListStyle::resolveType($sym);
        $this->ullidot = \in_array($sym, self::LIST_SYMBOL, true) ? $sym : '!';
    }

    /**
     * Returns the Unicode glyph for an unordered list marker,
     * or an empty string when the current font cannot render it.
     *
     * @param string $type Type of list.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function getHTMLliBulletGlyph(string $type): string
    {
        $glyph = self::LIST_BULLET_GLYPH[$type] ?? '';
        if ($glyph === '' || !$this->isunicode || $this->font->isCurrentByteFont()) {
            return '';
        }

        return $this->isTextInCurrentFont($glyph) ? $glyph : '';
    }

    /**
     * Returns the abscissa of the left edge of the list marker box.
     * An outside marker hangs before the item text edge, an inside marker
     * starts at the item content edge.
     *
     * @param float $posx   Abscissa of the list item text edge for an outside
     *                      marker, of the item content edge for an inside one.
     * @param float $gap    Space between the marker box and the item text.
     * @param float $width  Marker box width.
     * @param bool  $inside True for a list-style-position: inside marker.
     */
    protected function getHTMLliMarkerX(float $posx, float $gap, float $width, bool $inside = false): float
    {
        if ($inside) {
            return $this->rtl ? $posx - $width : $posx;
        }

        return $this->rtl ? $posx + $gap : $posx - $gap - $width;
    }

    /**
     * Returns the abscissa of the left edge of the list marker box, and sets the
     * horizontal space the marker takes from the item content edge.
     *
     * @param float $posx    Abscissa of the list item text edge for an outside
     *                       marker, of the item content edge for an inside one.
     * @param float $gap     Space between the marker box and the item text.
     * @param float $width   Marker box width.
     * @param bool  $inside  True for a list-style-position: inside marker.
     * @param float $advance Set to the space the marker takes before the item text.
     */
    protected function placeHTMLliMarker(float $posx, float $gap, float $width, bool $inside, float &$advance): float
    {
        $advance = $width + $gap;

        return $this->getHTMLliMarkerX($posx, $gap, $width, $inside);
    }

    /**
     * Closes the marker style block of a graphic list marker and marks it as an Artifact.
     *
     * A vector or image marker carries no text, so in a tagged document it is decoration:
     * ISO 14289-1 clause 7.1 requires it to be marked as an Artifact instead of being left
     * as untagged content. Outside tagged modes the wrapping is a no-op.
     *
     * @param string               $result       Marker drawing operators.
     * @param string               $markerPrefix Marker style operators to prepend.
     * @param array<string, mixed> $markerState  Graphic state saved before the marker styles.
     * @param array<string, mixed> $markerStyles Marker style declarations from li::marker.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws PdfException
     */
    protected function finishHTMLliGraphicMarker(
        string $result,
        string $markerPrefix,
        array $markerState,
        array $markerStyles,
    ): string {
        if ($markerStyles !== []) {
            $result = $markerPrefix . $result . $this->getStopMarkerStyle($markerState);
        }

        return $this->tagPdfUaArtifactContent($result);
    }

    /**
     * Return the graph style of a list marker shape.
     *
     * @param string    $markerColor Marker color, or empty for the current line and fill colors.
     * @param float|int $lineWidth   Line width.
     *
     * @return StyleDataOpt
     */
    protected function getHTMLliMarkerStyle(string $markerColor, float|int $lineWidth): array
    {
        return [
            'lineWidth' => $lineWidth,
            'lineCap' => 'butt',
            'lineJoin' => 'miter',
            'dashArray' => [],
            'dashPhase' => 0,
            'lineColor' => $markerColor !== ''
                ? $markerColor
                : (string) $this->graph->getLastStyleProperty('lineColor', 'black'),
            'fillColor' => $markerColor !== ''
                ? $markerColor
                : (string) $this->graph->getLastStyleProperty('fillColor', 'black'),
        ];
    }

    /**
     * Returns the PDF code for an HTML list bullet or ordered list item symbol.
     *
     * @param int    $depth  List nesting level.
     * @param int    $count  List entry position, starting form 1.
     * @param float  $posx   Abscissa of the list item text edge the marker is placed
     *                       against, of the item content edge for an inside marker.
     * @param float  $posy   Ordinate of upper-left corner.
     * @param string $type   Type of list.
     * @param array<string, mixed> $markerStyles Marker style declarations from li::marker.
     * @param bool   $inside True for a list-style-position: inside marker.
     * @param float  $advance Set to the horizontal space the marker takes from the
     *                        item content edge, including the gap before the text.
     *
     * @return string
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws PdfException
     */
    protected function getHTMLliBullet(
        int $depth,
        int $count,
        float $posx = 0,
        float $posy = 0,
        string $type = '',
        array $markerStyles = [],
        bool $inside = false,
        float &$advance = 0.0,
    ): string {
        $advance = 0.0;
        $markerState = [];
        $markerPrefix = '';
        $img = ['', '', '0', '0', ''];
        $markerColor = '';
        if (isset($markerStyles['color']) && \is_string($markerStyles['color'])) {
            $markerColor = \trim($markerStyles['color']);
        }
        if ($markerStyles !== []) {
            $markerPrefix = $this->getStartMarkerStyle($markerStyles, $markerState);
        }

        if ($type === '^') { // special symbol used for avoid justification of rect bullet
            if ($markerStyles !== []) {
                $this->getStopMarkerStyle($markerState);
            }
            return '';
        }

        $type = $this->resolveHTMLliMarkerType($depth, $type, $img);

        $font = $this->font->getCurrentFont();
        $size = $font['usize'];
        $lspace = $this->getStringWidth(' '); // width of one space in document units
        $fontheight = $this->toUnit($font['height']);
        $fontascent = $this->toUnit($font['ascent']);
        $fontTop = $posy - $fontascent;
        $txti = '';

        switch ($type) {
            // unordered types
            case 'none':
                break;
            case 'disc':
            case 'circle':
                $txti = $this->getHTMLliBulletGlyph($type);
                if ($txti !== '') {
                    break;
                }
                $rad = $size / 4;
                $markerx = $this->placeHTMLliMarker($posx, $lspace, 2 * $rad, $inside, $advance);
                $style = $this->getHTMLliMarkerStyle($markerColor, $type === 'disc' ? 0 : $rad / 3);
                $result =
                    $this->graph->getStartTransform()
                    . $this->graph->getCircle(
                        $markerx + $rad,
                        $fontTop + ($fontheight / 2),
                        $rad,
                        0,
                        360,
                        $type === 'disc' ? 'F' : 'D',
                        $style,
                        8,
                    )
                    . $this->graph->getStopTransform();
                return $this->finishHTMLliGraphicMarker($result, $markerPrefix, $markerState, $markerStyles);
            case 'square':
                $txti = $this->getHTMLliBulletGlyph($type);
                if ($txti !== '') {
                    break;
                }
                $len = $size / 2;
                $markerx = $this->placeHTMLliMarker($posx, $lspace, $len, $inside, $advance);
                $style = $this->getHTMLliMarkerStyle($markerColor, 0);
                $result =
                    $this->graph->getStartTransform()
                    . $this->graph->getBasicRect(
                        $markerx,
                        $fontTop + (($fontheight - $len) / 2),
                        $len,
                        $len,
                        'F',
                        $style,
                    )
                    . $this->graph->getStopTransform();
                return $this->finishHTMLliGraphicMarker($result, $markerPrefix, $markerState, $markerStyles);
            case 'img':
                // 1=>type, 2=>width, 3=>height, 4=>image.ext
                $imgWidthRaw = $img[2] ?? null;
                $imgw = \is_numeric($imgWidthRaw) ? \floatval($imgWidthRaw) : 0.0;
                $markerx = $this->placeHTMLliMarker($posx, $lspace, $imgw, $inside, $advance);
                $result = $this->getHTMLliImageMarker($img, $markerx, $imgw, $fontTop, $fontheight);
                return $this->finishHTMLliGraphicMarker($result, $markerPrefix, $markerState, $markerStyles);
            default:
                $txti = ListStyle::counterText($type, $count);
                break;
        }

        if ($txti === '') {
            if ($markerStyles !== []) {
                $this->getStopMarkerStyle($markerState);
            }
            return '';
        }

        $out = $this->getHTMLliTextMarker($txti, $count, $type, $posx, $posy, $lspace, $inside, $advance);

        if ($markerPrefix !== '') {
            $out = $markerPrefix . $out;
        }

        if ($markerStyles !== []) {
            $out .= $this->getStopMarkerStyle($markerState);
        }

        return $out;
    }

    /**
     * Resolve a list marker type: the default type of unordered ('!') and ordered ('#')
     * lists, an image marker ('img|type|width|height|image.ext') or a list-style-type.
     *
     * @param int $depth List nesting level.
     * @param string $type Type of list.
     * @param array<int, string> $img Set to the image marker parts for an image marker.
     */
    protected function resolveHTMLliMarkerType(int $depth, string $type, array &$img): string
    {
        if ($type === '!') { // default list type for unordered list
            $typeidx = ($depth + 2) % 3;
            return self::LIST_DEF_ULTYPE[$typeidx] ?? 'disc';
        }

        if ($type === '#') { // default list type for ordered list
            return 'decimal';
        }

        if (\substr($type, 0, 4) === 'img|') {
            // custom image type ('img|type|width|height|image.ext')
            $img = \explode('|', $type, 5);
            return 'img';
        }

        return ListStyle::resolveType($type);
    }

    /**
     * Returns the PDF code of an image list marker, vertically centered on the font box.
     *
     * @param array<int, string> $img Image marker parts: 1 type, 2 width, 3 height, 4 source.
     * @param float $markerx Abscissa of the marker box.
     * @param float $imgwidth Image width.
     * @param float $fontTop Ordinate of the font box top.
     * @param float $fontheight Font box height.
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws PdfException
     */
    protected function getHTMLliImageMarker(
        array $img,
        float $markerx,
        float $imgwidth,
        float $fontTop,
        float $fontheight,
    ): string {
        $imgtype = strtolower($img[1] ?? '');
        $imgsrc = $img[4] ?? '';
        $datauri = $this->decodeDataUri($imgsrc);
        if ($datauri !== null) {
            $imgsrc = '@' . $datauri['data'];
        }

        if ($imgtype === 'svg+xml' || $this->isHTMLSvgImageSource($imgsrc)) {
            $imgtype = 'svg';
        }
        $imgHeightRaw = $img[3] ?? null;
        $imgheight = \is_numeric($imgHeightRaw) ? \floatval($imgHeightRaw) : 0.0;
        $imgposy = $fontTop + (($fontheight - $imgheight) / 2);
        $pageheight = $this->page->getPage()['height'];
        if ($imgtype === 'svg') {
            $svgid = $this->addSVG($imgsrc, $markerx, $imgposy, $imgwidth, $imgheight, $pageheight, true);
            return $this->getSetSVG($svgid);
        }

        $imgid = $this->addMarkupRasterImage($imgsrc, $imgwidth, $imgheight);
        return $this->image->getSetImage($imgid, $markerx, $imgposy, $imgwidth, $imgheight, $pageheight);
    }

    /**
     * Returns the PDF code of a text list marker, with the dot separator of ordered
     * list types.
     *
     * @param string $txti    Marker text.
     * @param int    $count   List entry position, starting form 1.
     * @param string $type    Resolved list type.
     * @param float  $posx    Abscissa of the list item text edge, or of the item
     *                        content edge for an inside marker.
     * @param float  $posy    Ordinate of the text baseline.
     * @param float  $lspace  Space between the marker and the item text.
     * @param bool   $inside  True for a list-style-position: inside marker.
     * @param float  $advance Set to the space the marker takes before the item text.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws PdfException
     */
    protected function getHTMLliTextMarker(
        string $txti,
        int $count,
        string $type,
        float $posx,
        float $posy,
        float $lspace,
        bool $inside,
        float &$advance,
    ): string {
        if (!$this->isTextInCurrentFont($txti)) {
            // the current font has no glyph for this counter style: use the decimal counter
            $txti = \strval($count);
        }

        // append dot separator for ordered list types only
        if (!ListStyle::isUnordered($type)) {
            $txti = $this->rtl ? '.' . $txti : $txti . '.';
        }

        $itemWidth = $this->getStringWidth($txti);
        $markerx = $this->placeHTMLliMarker($posx, $lspace, $itemWidth, $inside, $advance);

        return $this->getTextLine($txti, $markerx, $posy);
    }

    /**
     * Returns the indentation width used by HTML lists.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function getHTMLListIndentWidth(): float
    {
        return $this->getStringWidth('000000');
    }

    /**
     * Returns true when the element explicitly defines list indentation via CSS.
     *
     * @param THTMLAttrib $elm
     */
    protected function hasHTMLListIndentOverride(array $elm): bool
    {
        if ($elm['style'] === []) {
            return false;
        }

        foreach (['padding-left', 'margin-left', 'padding', 'margin'] as $prop) {
            if (isset($elm['style'][$prop]) && $elm['style'][$prop] !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns the CSS-driven list indentation value for one element.
     *
     * @param THTMLAttrib $elm
     */
    protected function getHTMLListIndentFromElement(array $elm): float
    {
        $padding = isset($elm['padding']['L']) ? $elm['padding']['L'] : 0.0;
        $margin = isset($elm['margin']['L']) ? $elm['margin']['L'] : 0.0;

        return \max(0.0, $padding + $margin);
    }

    /**
     * Returns the explicit CSS list indent override for a DOM node.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     */
    protected function getHTMLListIndentOverrideByKey(array &$hrc, int $key): float
    {
        if ($key < 0) {
            return 0.0;
        }

        $elm = $this->getHTMLDOMNode($hrc['dom'], $key);
        if (!\is_array($elm)) {
            return 0.0;
        }

        if (!$this->hasHTMLListIndentOverride($elm)) {
            return 0.0;
        }

        return $this->getHTMLListIndentFromElement($elm);
    }

    /**
     * Resolve a CSS url(...) list-style-image value to a list marker type.
     *
     * @param string $listImage CSS list-style-image value.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function getHTMLListImageMarkerType(string $listImage): string
    {
        if ($listImage === '') {
            return '';
        }

        $match = [];
        if (AsciiPattern::matchFolded('/^url\((.*)\)$/', \trim($listImage), $match) !== 1) {
            return '';
        }

        $sourceMatch = $match[1] ?? '';
        $source = \trim($sourceMatch);
        $source = \trim($source, " \t\n\r\0\x0B\"'");
        if ($source === '') {
            return '';
        }

        $imgtype = '';
        if (\str_starts_with(\strtolower($source), 'data:')) {
            $datauri = $this->decodeDataUri($source);
            if ($datauri === null) {
                return '';
            }

            $source = '@' . $datauri['data'];
            if ($this->isSvgImageData($datauri['data'])) {
                $imgtype = 'svg';
            } elseif (\str_starts_with($datauri['mime'], 'image/')) {
                $imgtype = \substr($datauri['mime'], 6);
            }
        }

        if ($imgtype === '') {
            if (AsciiPattern::matchFolded('/\.svg([?#].*)?$/', $source) === 1) {
                $imgtype = 'svg';
            } else {
                $extMatch = [];
                if (\preg_match('/\.([A-Za-z0-9]+)([?#].*)?$/', $source, $extMatch)) {
                    $extTypeMatch = $extMatch[1] ?? '';
                    $imgtype = \strtolower($extTypeMatch);
                }
            }
        }

        if ($imgtype === '') {
            $imgtype = 'png';
        }

        if ($source[0] !== '@' && !\str_contains($source, '://')) {
            $baseDirs = [$this->getHTMLScriptDir($_SERVER)];

            $cwd = \getcwd();
            if (\is_string($cwd)) {
                $baseDirs[] = $cwd;
            }

            $source = $this->file->resolveLocalPath($source, $baseDirs);
        }

        $curfont = $this->font->getCurrentFont();
        $fontsize = $curfont['usize'];
        if ($fontsize <= 0.0) {
            $fontsize = $this->toUnit(8.0);
        }
        $imgsize = \max(1.0, \round($fontsize * 0.5, 3));

        return 'img|' . $imgtype . '|' . (string) $imgsize . '|' . (string) $imgsize . '|' . $source;
    }

    /**
     * Resolve the list marker style for UL/OL elements.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function getHTMLListMarkerType(array &$hrc, int $key, bool $ordered): string
    {
        $elm = $this->getHTMLDOMNode($hrc['dom'], $key);
        if ($key < 0 || !\is_array($elm)) {
            return $ordered ? '#' : $this->ullidot;
        }

        $default = $ordered ? '#' : $this->ullidot;

        if (isset($elm['style']['list-style-image']) && $elm['style']['list-style-image'] !== '') {
            $imagetype = \trim($elm['style']['list-style-image']);
            if ($imagetype !== '' && \strtolower($imagetype) !== 'none') {
                $imgmarker = $this->getHTMLListImageMarkerType($imagetype);
                if ($imgmarker !== '') {
                    return $imgmarker;
                }
            }
        } elseif (isset($elm['list-style-image']) && $elm['list-style-image'] !== '') {
            $imagetype = \trim($elm['list-style-image']);
            if ($imagetype !== '' && \strtolower($imagetype) !== 'none') {
                $imgmarker = $this->getHTMLListImageMarkerType($imagetype);
                if ($imgmarker !== '') {
                    return $imgmarker;
                }
            }
        }

        $inheritsListStyle =
            isset($elm['style']['list-style'])
            && $elm['style']['list-style'] !== ''
            && \strtolower(\trim($elm['style']['list-style'])) === 'inherit';
        $inheritsLStyType =
            isset($elm['style']['list-style-type'])
            && $elm['style']['list-style-type'] !== ''
            && \strtolower(\trim($elm['style']['list-style-type'])) === 'inherit';
        if (($inheritsListStyle || $inheritsLStyType) && $hrc['liststack'] !== []) {
            $parentidx = \count($hrc['liststack']) - 1;
            if (isset($hrc['liststack'][$parentidx]['type'])) {
                $parenttype = $hrc['liststack'][$parentidx]['type'];
                if (!$ordered && $parenttype === '!') {
                    $parentDepth = \count($hrc['liststack']);
                    $typeidx = ($parentDepth + 2) % 3;

                    return self::LIST_DEF_ULTYPE[$typeidx] ?? 'disc';
                }
                if ($ordered && $parenttype === '#') {
                    return 'decimal';
                }

                if ($parenttype !== '') {
                    return $parenttype;
                }

                return $default;
            }
        }

        // A list-style-type declared on this element wins over the presentational
        // type attribute, an inherited one does not. Unsupported values are ignored,
        // as an unknown type would otherwise render as a decimal counter.
        if ($elm['listtypeset']) {
            $declared = ListStyle::resolveKnownType($elm['listtype']);
            if ($declared !== '') {
                return $declared;
            }
        }

        if (isset($elm['attribute']['type']) && \is_string($elm['attribute']['type'])) {
            $attrtype = ListStyle::resolveKnownType($elm['attribute']['type']);
            if ($attrtype !== '') {
                return $attrtype;
            }
        }

        $csstype = ListStyle::resolveKnownType($elm['listtype']);
        if ($csstype !== '') {
            return $csstype;
        }

        return $default;
    }

    /**
     * Push a new list level onto the rendering stack.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     *
     * @throws \Throwable
     */
    protected function pushHTMLList(array &$hrc, int $key, bool $ordered): void
    {
        $elm = $this->getHTMLDOMNode($hrc['dom'], $key);
        if ($key < 0 || !\is_array($elm)) {
            $hrc['liststack'][] = [
                'type' => $ordered ? '#' : $this->ullidot,
                'count' => 0,
                'indent' => 0.0,
            ];
            return;
        }
        // The start attribute sets the first counter, including zero and negative
        // values: those fall back to the decimal counter when rendered.
        $start = 0;
        if ($ordered && isset($elm['attribute']['start']) && \is_numeric($elm['attribute']['start'])) {
            $start = $this->clampHTMLListCounter((int) $elm['attribute']['start']) - 1;
        }

        $indent = $this->getHTMLListIndentOverrideByKey($hrc, $key);

        $hrc['liststack'][] = [
            'type' => $this->getHTMLListMarkerType($hrc, $key, $ordered),
            'count' => $start,
            'indent' => $indent,
        ];
    }

    /**
     * Remove the current list level from the rendering stack.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     */
    protected function popHTMLList(array &$hrc): void
    {
        if ($hrc['liststack'] !== []) {
            \array_pop($hrc['liststack']);
        }
    }

    /**
     * Returns the current list depth.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     */
    protected function getHTMLListDepth(array &$hrc): int
    {
        return \count($hrc['liststack']);
    }

    /**
     * Returns the next list marker counter for the current list level.
     * The counter belongs to the list, so every item advances it whatever the
     * list element is: the marker type selects how the counter is rendered, and
     * a bullet or image marker ignores its value. The value attribute of the
     * item sets the counter for that item and for the ones that follow it.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     */
    protected function getHTMLListItemCounter(array &$hrc, int $key): int
    {
        $depth = $this->getHTMLListDepth($hrc);
        if ($depth < 1) {
            return 1;
        }

        $idx = $depth - 1;
        $current = \is_int($hrc['liststack'][$idx]['count'] ?? null) ? $hrc['liststack'][$idx]['count'] : 0;
        $count = $current >= self::LIST_COUNTER_MAX ? self::LIST_COUNTER_MAX : $current + 1;

        $value = $hrc['dom'][$key]['attribute']['value'] ?? null;
        if ($key >= 0 && \is_numeric($value)) {
            $count = $this->clampHTMLListCounter((int) $value);
        }

        $hrc['liststack'][$idx]['count'] = $count;

        return $count;
    }

    /**
     * Clamps a list counter to the range the counter arithmetic can represent.
     *
     * @param int $count List counter value.
     */
    protected function clampHTMLListCounter(int $count): int
    {
        return \max(self::LIST_COUNTER_MIN, \min(self::LIST_COUNTER_MAX, $count));
    }

    /**
     * Returns the marker type for the current list level.
     * The type attribute of the list item overrides the list type for that item only.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key of the list item, or -1 to ignore it.
     */
    protected function getCurrentHTMLListMarkerType(array &$hrc, int $key = -1): string
    {
        $elm = $this->getHTMLDOMNode($hrc['dom'], $key);
        if ($key >= 0 && \is_array($elm) && \is_string($elm['attribute']['type'] ?? null)) {
            $itemtype = ListStyle::resolveKnownType($elm['attribute']['type']);
            if ($itemtype !== '') {
                return $itemtype;
            }
        }

        $depth = $this->getHTMLListDepth($hrc);
        if ($depth < 1) {
            return '#';
        }

        $listEntry = $hrc['liststack'][$depth - 1] ?? [];
        return $listEntry['type'] ?? '#';
    }

    /**
     * Filter CSS data to only include supported li::marker properties.
     * Supported properties: color, font-weight, font-style, font-size.
     *
     * @param array<string, mixed> $cssdata CSS data array with property keys.
     *
     * @return array<string, mixed> Filtered CSS data containing only supported marker properties.
     */
    protected function filterHTMLMarkerStyles(array $cssdata): array
    {
        /** @var array<string, mixed> $filtered */
        $filtered = [];
        /** @var array<string> $supportedProperties */
        $supportedProperties = ['color', 'font-weight', 'font-style', 'font-size'];

        foreach ($supportedProperties as $prop) {
            if (!isset($cssdata[$prop])) {
                continue;
            }

            $filtered[$prop] = $cssdata[$prop];
        }

        return $filtered;
    }

    /**
     * Apply marker styles by pushing them to the style stack.
     *
     * @param array<string, mixed> $markerStyles Marker-specific CSS styles.
     * @param array<string, mixed> $markerState Previous style state captured before applying marker styles.
     *
     * @return string PDF prefix commands for marker style activation.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws PdfException
     */
    protected function getStartMarkerStyle(array $markerStyles, array &$markerState): string
    {
        $markerState['lineColor'] = (string) $this->graph->getLastStyleProperty('lineColor', 'black');
        $markerState['fillColor'] = (string) $this->graph->getLastStyleProperty('fillColor', 'black');
        $markerState['font'] = $this->captureHTMLCallerFontState();

        $out = '';

        if (isset($markerStyles['color']) && \is_string($markerStyles['color'])) {
            $color = \trim($markerStyles['color']);
            if ($color !== '') {
                $out .= $this->color->getPdfFillColor($color);
            }
        }

        $fontstate = $markerState['font'];
        $fontstyle = $fontstate['style'];
        if (isset($markerStyles['font-weight']) && \is_string($markerStyles['font-weight'])) {
            $weight = \strtolower(\trim($markerStyles['font-weight']));
            if (\in_array($weight, ['bold', 'bolder', '600', '700', '800', '900'], true)) {
                if (!\str_contains($fontstyle, 'B')) {
                    $fontstyle .= 'B';
                }
            } elseif (\in_array($weight, ['normal', '100', '200', '300', '400', '500'], true)) {
                $fontstyle = \str_replace('B', '', $fontstyle);
            }
        }

        if (isset($markerStyles['font-style']) && \is_string($markerStyles['font-style'])) {
            $style = \strtolower(\trim($markerStyles['font-style']));
            if (\in_array($style, ['italic', 'oblique'], true)) {
                if (!\str_contains($fontstyle, 'I')) {
                    $fontstyle .= 'I';
                }
            } elseif ($style === 'normal') {
                $fontstyle = \str_replace('I', '', $fontstyle);
            }
        }

        $fontsize = $fontstate['size'];
        if (isset($markerStyles['font-size']) && \is_string($markerStyles['font-size'])) {
            $fsize = \trim($markerStyles['font-size']);
            // a value without a number is not a length and is ignored
            if (\preg_match('/\d/', $fsize) === 1) {
                $ref = $this->getHTMLUnitRef($fontsize, $fontsize, $fontsize);
                $csssize = $this->getUnitValuePoints($fsize, $ref);
                if ($csssize > 0.0) {
                    $fontsize = $csssize;
                }
            }
        }

        $metric = $this->font->insert(
            $this->pon,
            $fontstate['family'],
            $fontstyle,
            $fontsize,
            $fontstate['spacing'],
            $fontstate['stretching'],
        );
        if ($metric['out'] !== '') {
            $out .= $metric['out'];
        }

        return $out;
    }

    /**
     * Restore marker styles by popping them from the style stack.
     *
     * @param array<string, mixed> $markerState Previous style state captured before marker styles.
     *
     * @return string PDF suffix commands for marker style restore.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws PdfException
     */
    protected function getStopMarkerStyle(array $markerState): string
    {
        $fillColor = 'black';
        if (
            isset($markerState['fillColor'])
            && \is_string($markerState['fillColor'])
            && $markerState['fillColor'] !== ''
        ) {
            $fillColor = $markerState['fillColor'];
        }

        $out = $this->color->getPdfFillColor($fillColor);
        if (
            isset($markerState['font'])
            && \is_array($markerState['font'])
            && isset($markerState['font']['family'], $markerState['font']['style'], $markerState['font']['size'])
            && \is_string($markerState['font']['family'])
            && \is_string($markerState['font']['style'])
            && \is_numeric($markerState['font']['size'])
        ) {
            if (\is_int($markerState['font']['idx'] ?? null) && \is_int($markerState['font']['switchidx'] ?? null)) {
                $fontout = $this->restoreHTMLCallerFontState([
                    'family' => $markerState['font']['family'],
                    'style' => $markerState['font']['style'],
                    'size' => \floatval($markerState['font']['size']),
                    'spacing' => \floatval($markerState['font']['spacing'] ?? 0.0),
                    'stretching' => \floatval($markerState['font']['stretching'] ?? 1.0),
                    'idx' => $markerState['font']['idx'],
                    'switchidx' => $markerState['font']['switchidx'],
                ]);

                return $fontout . $out;
            }

            $markerSpacing = isset($markerState['font']['spacing']) && \is_numeric($markerState['font']['spacing'])
                ? (float) $markerState['font']['spacing']
                : 0.0;
            $markerStretching = isset($markerState['font']['stretching'])
            && \is_numeric($markerState['font']['stretching'])
                ? (float) $markerState['font']['stretching']
                : 1.0;
            $metric = $this->font->insert(
                $this->pon,
                $markerState['font']['family'],
                $markerState['font']['style'],
                (float) $markerState['font']['size'],
                $markerSpacing,
                $markerStretching,
            );
            if ($metric['out'] !== '') {
                $out = $metric['out'] . $out;
            }
        }

        return $out;
    }
}
