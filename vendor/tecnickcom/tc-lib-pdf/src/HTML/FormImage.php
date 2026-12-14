<?php

declare(strict_types=1);

/**
 * FormImage.php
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
 * Com\Tecnick\Pdf\HTML\FormImage
 *
 * HTML form controls, labels and images.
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
 * @phpstan-import-type THTMLRenderContext from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type BorderStyleOpt from \Com\Tecnick\Pdf\CSS
 */
trait FormImage
{
    /**
     * Number of visible text rows of a textarea.
     *
     * @param array<string, mixed> $attr Element attributes.
     */
    protected function getHTMLTextareaRows(array $attr): int
    {
        return isset($attr['rows']) && \is_numeric($attr['rows']) ? \max(1, (int) $attr['rows']) : 3;
    }

    /**
     * Number of visible rows of a select element: 1 for a combo box.
     *
     * @param array<string, mixed> $attr Attributes of the select element.
     */
    protected function getHTMLSelectRows(array $attr): int
    {
        $size = isset($attr['size']) && \is_numeric($attr['size']) ? (int) $attr['size'] : 0;
        if (!$this->isHTMLBooleanAttributeEnabled($attr, 'multiple') && $size <= 1) {
            return 1;
        }

        return \max(1, $size);
    }

    /**
     * Height of a submit, reset or button input.
     *
     * @param THTMLAttrib $elm DOM element.
     * @param float $lineheight Current line advance.
     */
    protected function getHTMLInputButtonHeight(array $elm, float $lineheight): float
    {
        $padTop = isset($elm['padding']['T']) ? $elm['padding']['T'] : 0.0;
        $padBottom = isset($elm['padding']['B']) ? $elm['padding']['B'] : 0.0;
        return \max($lineheight, $lineheight + $padTop + $padBottom);
    }

    /**
     * Resolve display text for HTML input controls.
     *
     * @param THTMLAttrib $elm DOM array element.
     */
    protected function getHTMLInputDisplayValue(array $elm): string
    {
        $attr = $elm['attribute'];
        $typeRaw = $attr['type'] ?? '';
        $type = \is_scalar($typeRaw) ? \strtolower(\trim($typeRaw)) : '';

        if ($type === 'hidden') {
            return '';
        }

        if ($type === 'checkbox' || $type === 'radio') {
            return isset($attr['checked']) ? '[x]' : '[ ]';
        }

        if ($type === 'password') {
            $valueRaw = $attr['value'] ?? '';
            $value = \is_scalar($valueRaw) ? $valueRaw : '';
            return $value === '' ? '' : \str_repeat('*', \mb_strlen($value, $this->encoding));
        }

        if ($type === 'submit' || $type === 'button' || $type === 'reset') {
            $valueRaw = $attr['value'] ?? null;
            if (\is_scalar($valueRaw)) {
                return $valueRaw;
            }

            return $type;
        }

        $valueRaw = $attr['value'] ?? null;
        if (\is_scalar($valueRaw)) {
            return $valueRaw;
        }

        $placeholderRaw = $attr['placeholder'] ?? null;
        if (\is_scalar($placeholderRaw)) {
            return $placeholderRaw;
        }

        return '';
    }

    /**
     * Resolve fallback width for HTML input controls when no explicit CSS/HTML width is provided.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param array<string, mixed> $attr Input attributes.
     */
    protected function getHTMLInputFallbackWidth(
        array &$hrc,
        int $key,
        array $attr,
        float $lineheight,
        float $availableWidth,
    ): float {
        $type = '';
        if (isset($attr['type']) && \is_string($attr['type'])) {
            $type = \strtolower(\trim($attr['type']));
        }

        if ($type === 'checkbox' || $type === 'radio') {
            return $lineheight;
        }

        $defaultChars = 20;
        if (isset($attr['size']) && \is_numeric($attr['size'])) {
            $defaultChars = \max(1, (int) $attr['size']);
        }

        $domElm = $this->getHTMLDOMNode($hrc['dom'], $key);
        if ($domElm === null) {
            return $lineheight;
        }

        $display = $this->getHTMLInputDisplayValue($domElm);
        $displayChars = $display === '' ? 0 : \mb_strlen($display, $this->encoding);
        $targetChars = \max($defaultChars, \min(80, $displayChars));

        try {
            $fieldwidth = $this->getStringWidth(\str_repeat('0', \max(1, $targetChars))) + $lineheight;
        } catch (\Throwable) {
            return $lineheight;
        }

        if ($availableWidth > 0.0 && $fieldwidth > $availableWidth) {
            return $availableWidth;
        }

        return $fieldwidth;
    }

    /**
     * Update inline line metrics using the rendered bottom edge of a form control.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     */
    protected function updateHTMLInlineControlMetrics(
        array &$hrc,
        float $tpy,
        float $lineheight,
        float $controlBottom,
    ): void {
        $this->updateHTMLLineAdvance($hrc, \max($lineheight, $controlBottom - $tpy));
        if ($hrc['cellctx']['linebottom'] <= 0 || $controlBottom > $hrc['cellctx']['linebottom']) {
            $hrc['cellctx']['linebottom'] = $controlBottom;
        }
    }

    /**
     * Resolve display text for HTML select controls.
     *
     * @param THTMLAttrib $elm DOM array element.
     */
    protected function getHTMLSelectDisplayValue(array $elm): string
    {
        $attr = $elm['attribute'];
        if (!isset($attr['opt']) || !\is_string($attr['opt'])) {
            return '';
        }

        $selected = isset($attr['value']) && \is_string($attr['value']) ? $attr['value'] : '';

        $entries = \array_filter(\explode('#!NwL!#', $attr['opt']), static fn($opt): bool => $opt !== '');
        if ($entries === []) {
            return '';
        }

        $selectedvals = [];
        if ($selected !== '') {
            foreach (\explode(',', $selected) as $sel) {
                $sel = \trim($sel);
                if ($sel !== '') {
                    $selectedvals[] = $sel;
                }
            }
        }

        $fallback = '';
        $labels = [];
        $selectedlabels = [];
        foreach ($entries as $entry) {
            $isselected = false;
            if (\str_starts_with($entry, '#!SeL!#')) {
                $isselected = true;
                $entry = \substr($entry, 7);
            }

            if (\str_contains($entry, '#!TaB!#')) {
                $parts = \explode('#!TaB!#', $entry, 2);
                $value = $parts[0];
                $label = $parts[1] ?? '';
            } else {
                $value = $entry;
                $label = $entry;
            }

            if ($fallback === '' && $label !== '') {
                $fallback = $label;
            }

            if ($value !== '' && $label !== '') {
                $labels[$value] = $label;
            }

            if ($isselected && $label !== '') {
                $selectedlabels[] = $label;
            }
        }

        if ($selectedvals !== []) {
            $out = [];
            foreach ($selectedvals as $val) {
                if (!isset($labels[$val])) {
                    continue;
                }

                $out[] = $labels[$val];
            }

            if ($out !== []) {
                return \implode(', ', $out);
            }
        }

        if ($selectedlabels !== []) {
            return \implode(', ', $selectedlabels);
        }

        return $fallback;
    }

    /**
     * Enable or disable HTML raster image downscaling on import.
     *
     * When enabled, raster images rendered smaller than their intrinsic size
     * are imported at a reduced pixel size before placement.
     */
    public function setHtmlImageImportResize(bool $enabled): void
    {
        $this->htmlImageImportResize = $enabled;
    }

    /**
     * Normalize an HTML image source to a resolvable local/remote/data reference.
     *
     * A data URI is returned as its decoded bytes prefixed with '@'.
     */
    protected function resolveHTMLImageSource(string $src): string
    {
        if (\str_starts_with($src, 'tcpdfobj:')) {
            return $src;
        }

        $datauri = $this->decodeDataUri($src);
        if ($datauri !== null) {
            return '@' . $datauri['data'];
        }

        if ($src !== '' && $src[0] !== '@' && !\str_contains($src, '://')) {
            $baseDirs = [$this->getHTMLScriptDir($_SERVER)];

            $cwd = \getcwd();
            if (\is_string($cwd)) {
                $baseDirs[] = $cwd;
            }

            $src = $this->file->resolveLocalPath($src, $baseDirs);
        }

        return $src;
    }

    /**
     * Return true if the resolved image source is SVG: image data ('@' prefix) holding an
     * SVG document, or a path or URL with the .svg extension.
     */
    protected function isHTMLSvgImageSource(string $src): bool
    {
        if (\str_starts_with($src, '@')) {
            return $this->isSvgImageData(\substr($src, 1));
        }

        return AsciiPattern::matchFolded('/\.svg(?:[?#].*)?$/', $src) === 1;
    }

    /**
     * Get intrinsic image dimensions from source data.
     *
     * @return array{width: float, height: float}|null
     */
    protected function getHTMLImageIntrinsicDimensions(string $src): ?array
    {
        if (\str_starts_with($src, 'tcpdfobj:')) {
            $obj = $this->htmlTcpdfObjects[$src] ?? null;
            return $obj === null ? null : ['width' => $obj['width'], 'height' => $obj['height']];
        }

        $cached = $this->htmlImageIntrinsicSizeCache[$src] ?? null;
        if (\is_array($cached)) {
            return $cached;
        }
        if (\array_key_exists($src, $this->htmlImageIntrinsicSizeCache)) {
            return null;
        }

        if ($this->isHTMLSvgImageSource($src)) {
            try {
                $svgraw = $this->getRawSVGData($src, true);
                if ($svgraw !== '') {
                    $svgsize = $this->getSVGSize($svgraw);
                    $svgwidth = $svgsize['viewBox'][2] > 0.0 ? $svgsize['viewBox'][2] : $svgsize['width'];
                    $svgheight = $svgsize['viewBox'][3] > 0.0 ? $svgsize['viewBox'][3] : $svgsize['height'];

                    if ($svgwidth > 0.0 && $svgheight > 0.0) {
                        $dims = ['width' => $svgwidth, 'height' => $svgheight];
                        $this->htmlImageIntrinsicSizeCache[$src] = $dims;
                        return $dims;
                    }
                }
            } catch (\Throwable) {
                $this->htmlImageIntrinsicSizeCache[$src] = null;
                return null;
            }

            $this->htmlImageIntrinsicSizeCache[$src] = null;
            return null;
        }

        $imgdata = '';
        if ($src !== '' && $src[0] === '@') {
            $imgdata = \substr($src, 1);
        } else {
            try {
                $filedata = $this->markupFile->getFileData($src);
                if (\is_string($filedata)) {
                    $imgdata = $filedata;
                }
            } catch (\Throwable) {
                $imgdata = '';
            }
        }

        if ($imgdata === '') {
            $this->htmlImageIntrinsicSizeCache[$src] = null;
            return null;
        }

        \set_error_handler(static fn(): bool => true);
        try {
            $imagesize = \getimagesizefromstring($imgdata);
        } finally {
            \restore_error_handler();
        }

        if (!\is_array($imagesize)) {
            $this->htmlImageIntrinsicSizeCache[$src] = null;
            return null;
        }

        $intrinsicwidth = (float) $imagesize[0];
        $intrinsicheight = (float) $imagesize[1];

        if ($intrinsicwidth <= 0.0 || $intrinsicheight <= 0.0) {
            $this->htmlImageIntrinsicSizeCache[$src] = null;
            return null;
        }

        $dims = ['width' => $intrinsicwidth, 'height' => $intrinsicheight];
        $this->htmlImageIntrinsicSizeCache[$src] = $dims;
        return $dims;
    }

    /**
     * Resolve raster import dimensions in pixels for HTML images.
     *
     * Downscaling is applied only when the rendered size is smaller than the
     * intrinsic size, so tc-lib-pdf-image resamples pixels without re-encoding
     * at equal or larger render sizes.
     *
     * @return array{width: int, height: int}|null
     */
    protected function getHTMLRasterImportDimensions(string $src, float $width, float $height): ?array
    {
        if (!$this->htmlImageImportResize || $width <= 0.0 || $height <= 0.0 || $this->isHTMLSvgImageSource($src)) {
            return null;
        }

        $intrinsic = $this->getHTMLImageIntrinsicDimensions($src);
        if ($intrinsic === null || $intrinsic['width'] <= 0.0 || $intrinsic['height'] <= 0.0) {
            return null;
        }

        $targetWidthPx = (int) \round($this->toPoints($width) / self::DPI_PIXEL_RATIO);
        $targetHeightPx = (int) \round($this->toPoints($height) / self::DPI_PIXEL_RATIO);
        $targetWidthPx = \max(1, $targetWidthPx);
        $targetHeightPx = \max(1, $targetHeightPx);

        if (
            $targetWidthPx >= (int) \round($intrinsic['width'])
            && $targetHeightPx >= (int) \round($intrinsic['height'])
        ) {
            return null;
        }

        return ['width' => $targetWidthPx, 'height' => $targetHeightPx];
    }

    /**
     * Import a raster markup image, downscaling it to its rendered pixel size when beneficial.
     *
     * @param string $src    Resolved image source.
     * @param float  $width  Rendered width in document units.
     * @param float  $height Rendered height in document units.
     *
     * @return int Image instance ID.
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws PdfException
     * @throws \Com\Tecnick\Pdf\Image\Exception
     */
    protected function addMarkupRasterImage(string $src, float $width, float $height): int
    {
        $importdim = $this->getHTMLRasterImportDimensions($src, $width, $height);
        if ($importdim === null) {
            return $this->addMarkupImage($src);
        }

        return $this->addMarkupImageResized($src, $importdim['width'], $importdim['height']);
    }

    /**
     * Resolve rendered image dimensions.
     *
     * When only one side is specified, preserve image aspect ratio using intrinsic dimensions.
     * When no side is specified, fallback to current line height.
     * Percentage widths are resolved against the given available width (the
     * containing block); a percentage height behaves as 'auto' because the
     * containing block height is not tracked at this level.
     *
     * @param THTMLAttrib $elm
     * @param float $lineheight Current line height (fallback size) in user units.
     * @param float $availableWidth Containing block width in user units (0 = unknown).
     *
     * @return array{width: float, height: float}
     */
    protected function getHTMLResolvedImageDimensions(
        array &$elm,
        float $lineheight,
        float $availableWidth = 0.0,
    ): array {
        if ($availableWidth > 0.0) {
            $widthFraction = $this->getHTMLPercentDimensionFraction($elm, 'width');
            if ($widthFraction !== null) {
                $elm['width'] = \max(0.0, $availableWidth * $widthFraction);
            }
        }

        if ($this->getHTMLPercentDimensionFraction($elm, 'height') !== null) {
            $elm['height'] = 0.0;
        }

        $width = $elm['width'] > 0 ? $elm['width'] : 0.0;
        $height = $elm['height'] > 0 ? $elm['height'] : 0.0;

        $hasSingleExplicitSide = $width > 0.0 && $height <= 0.0 || $height > 0.0 && $width <= 0.0;
        if (
            $hasSingleExplicitSide
            && isset($elm['attribute']['src'])
            && \is_string($elm['attribute']['src'])
            && $elm['attribute']['src'] !== ''
        ) {
            $src = $this->resolveHTMLImageSource($elm['attribute']['src']);
            $intrinsic = $this->getHTMLImageIntrinsicDimensions($src);
            if ($intrinsic !== null && $intrinsic['width'] > 0.0 && $intrinsic['height'] > 0.0) {
                if ($width > 0.0 && $height <= 0.0) {
                    $height = ($width * $intrinsic['height']) / $intrinsic['width'];
                    $elm['height'] = $height;
                } elseif ($height > 0.0 && $width <= 0.0) {
                    $width = ($height * $intrinsic['width']) / $intrinsic['height'];
                    $elm['width'] = $width;
                }
            }
        }

        if ($width <= 0.0) {
            $width = $lineheight;
        }
        if ($height <= 0.0) {
            $height = $lineheight;
        }

        return ['width' => $width, 'height' => $height];
    }

    /**
     * Emit the PDF code that draws an image (raster or SVG) at the given box.
     *
     * Shared by the forward-cursor renderer (renderHTMLImage) and the RTL
     * inter-fragment engine (renderHTMLRtlInlineRun), so both place images
     * through the same XObject registration. The caller handles the cursor
     * advance, vertical alignment and any alt-text fallback on failure.
     *
     * @param string $src    Resolved image source.
     * @param float  $imagex Image left edge (user units).
     * @param float  $imagey Image top edge (user units).
     * @param float  $width  Image width (user units).
     * @param float  $height Image height (user units).
     *
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\File\Exception
     * @throws \Throwable
     */
    protected function buildHTMLImageXObject(
        string $src,
        float $imagex,
        float $imagey,
        float $width,
        float $height,
    ): string {
        if (\str_starts_with($src, 'tcpdfobj:')) {
            $obj = $this->htmlTcpdfObjects[$src] ?? null;
            if ($obj === null) {
                throw new PdfException('Unknown TCPDF tag object');
            }

            return $this->getXObjectTemplate($obj['tid'], $imagex, $imagey, $width, $height);
        }

        $pageheight = $this->page->getPage()['height'];
        if ($this->isHTMLSvgImageSource($src)) {
            $svgid = $this->addSVG($src, $imagex, $imagey, $width, $height, $pageheight, true);

            return $this->getSetSVG($svgid);
        }

        $imgid = $this->addMarkupRasterImage($src, $width, $height);

        return $this->image->getSetImage($imgid, $imagex, $imagey, $width, $height, $pageheight);
    }

    /**
     * Render an HTML image and advance the inline cursor.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws PdfException
     * @throws \Throwable
     */
    protected function renderHTMLImage(array &$hrc, int $key, float &$tpx, float &$tpy, float &$tpw): string
    {
        $elm = $this->getHTMLDOMNode($hrc['dom'], $key);
        if (!\is_array($elm)) {
            return '';
        }

        $attr = $elm['attribute'];
        $alt = isset($attr['alt']) && \is_string($attr['alt']) ? $attr['alt'] : '[img]';
        if (!isset($attr['src']) || !\is_string($attr['src']) || $attr['src'] === '') {
            $lineheight = $this->getHTMLLineAdvance($hrc, $key);
            return $this->renderHTMLLiteralText($hrc, $key, $alt, $tpx, $tpy, $tpw, $lineheight);
        }

        $src = $this->resolveHTMLImageSource($attr['src']);

        $lineheight = $this->getHTMLLineAdvance($hrc, $key);
        $availableWidth = $hrc['cellctx']['maxwidth'] > 0 ? $hrc['cellctx']['maxwidth'] : $tpw;
        $imgdim = $this->getHTMLResolvedImageDimensions($elm, $lineheight, $availableWidth);
        $width = $imgdim['width'];
        $height = $imgdim['height'];

        if ($width <= 0 || $height <= 0) {
            return '';
        }

        // The pending start edges of the elements opened before the image are placed ahead of it.
        $lead = $this->getHTMLInlinePendingStart($hrc);
        if ($lead > 0.0) {
            $tpx += $lead;
            $tpw = \max(0.0, $tpw - $lead);
            $this->startHTMLInlineBoxes($hrc, -1);
        }

        // Vertical alignment: top/middle/bottom (default)
        $valign = isset($attr['align']) && \is_string($attr['align']) ? \strtolower(\trim($attr['align'])) : 'bottom';
        $font = $this->getHTMLFontMetric($hrc, $key);
        $curAscent = isset($font['ascent']) && \is_numeric($font['ascent'])
            ? $this->toUnit((float) $font['ascent'])
            : 0.0;
        if ($hrc['cellctx']['lineascent'] <= 0) {
            $lineascent = $this->measureHTMLInlineRunMaxAscent($hrc, $key);
            if ($lineascent <= 0.0) {
                $lineascent = $curAscent;
            }

            $hrc['cellctx']['lineascent'] = $lineascent;
        }

        $lineascent = $hrc['cellctx']['lineascent'];
        if ($lineascent < $curAscent) {
            $lineascent = $curAscent;
            $hrc['cellctx']['lineascent'] = $lineascent;
        }

        $baseliney = $tpy + $lineascent;
        $imagey = match ($valign) {
            'top' => $tpy,
            'middle' => $tpy + (($lineheight - $height) / 2.0),
            default => $baseliney - $height,
        };
        $imagey += $this->getHTMLBaselineOffset($hrc, $key);

        // Horizontal alignment: inherit text-align for inline image runs.
        $lineOriginX = $hrc['cellctx']['lineoriginx'];
        $lineOffset = $tpx - $lineOriginX;
        if ($hrc['cellctx']['maxwidth'] > 0) {
            $remainingWidth = \max(0.0, $tpw);
        } elseif ($tpw > 0) {
            $remainingWidth = $tpw;
        } else {
            $remainingWidth = $availableWidth;
        }

        if ($elm['align'] === '') {
            $halign = $this->rtl ? 'R' : 'L';
        } else {
            $halign = (string) $elm['align'];
        }
        $imagex = $tpx;
        if (
            ($halign === 'C' || $halign === 'R')
            && $availableWidth > 0.0
            && ($lineOffset <= self::WIDTH_TOLERANCE || $this->isHTMLInlineRunFirstRenderableNode($hrc, $key))
            && $width <= ($remainingWidth + self::WIDTH_TOLERANCE)
        ) {
            $lineWidth = $this->measureHTMLInlineLineWidth($hrc, $key, $availableWidth);
            if ($lineWidth > 0.0 && $lineWidth <= ($availableWidth + self::WIDTH_TOLERANCE)) {
                $imagex = $lineOriginX
                + match ($halign) {
                    'R' => \max(0.0, $availableWidth - $lineWidth),
                    default => \max(0.0, ($availableWidth - $lineWidth) / 2.0),
                };
            }
        }

        $out = '';
        try {
            $out = $this->buildHTMLImageXObject($src, $imagex, $imagey, $width, $height);
        } catch (\Throwable) {
            return $this->renderHTMLLiteralText($hrc, $key, $alt, $tpx, $tpy, $tpw, $height);
        }

        $this->addHTMLLinkAnnotation($hrc, $imagex, $imagey, $width, $height);

        $tpx = $imagex + $width;
        $imagebottom = $imagey + $height;
        $this->updateHTMLLineAdvance($hrc, \max($lineheight, $imagebottom - $tpy));
        if ($hrc['cellctx']['linebottom'] <= 0 || $imagebottom > $hrc['cellctx']['linebottom']) {
            $hrc['cellctx']['linebottom'] = $imagebottom;
        }
        if ($hrc['cellctx']['maxwidth'] > 0) {
            $tpw = \max(0.0, $hrc['cellctx']['maxwidth'] - ($tpx - $hrc['cellctx']['originx']));
        }

        if ($this->isTaggedMode() && $this->isHTMLDecorativeImage($alt)) {
            return $this->tagPdfUaArtifactContent($out);
        }

        if ($this->isTaggedMode()) {
            // Flip the top-left image origin to the bottom-left PDF user space origin.
            $pageheight = $this->page->getPage()['height'];
            $out = $this->tagPdfUaFigureContent($out, $this->page->getPageId(), $alt, [
                $this->toPoints($imagex),
                $this->toPoints($pageheight - $imagey - $height),
                $this->toPoints($imagex + $width),
                $this->toPoints($pageheight - $imagey),
            ]);
        }

        return $out;
    }

    /**
     * Return true for an image marked as decorative by an empty alt attribute,
     * unless it is the content of an open Link or Figure structure element.
     *
     * @param string $alt Resolved alt text of the image.
     */
    protected function isHTMLDecorativeImage(string $alt): bool
    {
        if (\trim($alt) !== '') {
            return false;
        }

        foreach ($this->pdfuaStructStack as $entry) {
            if ($entry['role'] === 'Link' || $entry['role'] === 'Figure') {
                return false;
            }
        }

        return true;
    }

    /**
     * Build the default action for HTML button-like input elements.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param array<string, string> $attr Input attributes.
     *
     * @return string|array<string, mixed>
     */
    protected function getHTMLInputButtonAction(array &$hrc, int $key, string $type, array $attr): string|array
    {
        if (isset($attr['onclick']) && $attr['onclick'] !== '') {
            return $attr['onclick'];
        }

        if ($type === 'reset') {
            return ['S' => 'ResetForm'];
        }

        if ($type !== 'submit') {
            return '';
        }

        $formkey = $this->findHTMLAncestorOpeningTag($hrc, $key, 'form');
        $formattr = [];
        $formAttr = $formkey >= 0 && isset($hrc['dom'][$formkey]['attribute']);
        if ($formAttr) {
            $formattr = $hrc['dom'][$formkey]['attribute'];
        }

        $action = ['S' => 'SubmitForm'];
        $submitUrl = isset($attr['formaction']) ? \trim($attr['formaction']) : '';
        if ($submitUrl === '' && isset($formattr['action']) && \is_string($formattr['action'])) {
            $submitUrl = \trim($formattr['action']);
        }
        if ($submitUrl !== '') {
            $action['F'] = $submitUrl;
        }

        $method = isset($attr['formmethod']) ? \strtolower(\trim($attr['formmethod'])) : '';
        if ($method === '' && isset($formattr['method']) && \is_string($formattr['method'])) {
            $method = \strtolower(\trim($formattr['method']));
        }

        $flags = ['ExportFormat'];
        if ($method === 'get') {
            $flags[] = 'GetMethod';
        }
        $action['Flags'] = $flags;

        return $action;
    }

    /**
     * Determine whether a boolean HTML attribute is enabled.
     *
     * @param array<string, mixed> $attr
     */
    protected function isHTMLBooleanAttributeEnabled(array $attr, string $name): bool
    {
        $name = \strtolower($name);
        foreach (\array_keys($attr) as $akey) {
            if (\strtolower($akey) !== $name) {
                continue;
            }

            if (\is_bool($attr[$akey] ?? null)) {
                return $attr[$akey];
            }

            if (!\is_string($attr[$akey] ?? null)) {
                return true;
            }

            $value = \strtolower(\trim($attr[$akey]));
            return $value !== 'false' && $value !== '0' && $value !== 'off' && $value !== 'no';
        }

        return false;
    }

    /**
     * Return the attributes of a DOM node that have a string value.
     *
     * @param array<string, string|array<string, mixed>> $attr Node attributes.
     *
     * @return array<string, string>
     */
    protected function getHTMLStringAttributes(array $attr): array
    {
        $attrStr = [];
        foreach ($attr as $attrName => $attrValue) {
            if (!\is_string($attrValue)) {
                continue;
            }

            $attrStr[$attrName] = $attrValue;
        }

        return $attrStr;
    }

    /**
     * Convert HTML form attributes to JavaScript annotation properties.
     *
     * @param array<string, mixed> $attr
     * @param array<string, mixed> $elm
     *
     * @return array<string, mixed>
     */
    protected function getHTMLFormFieldJSProperties(array $attr, string $fieldkind, array $elm = []): array
    {
        $jsp = [];

        $readonly = $this->isHTMLBooleanAttributeEnabled($attr, 'readonly');
        $required = $this->isHTMLBooleanAttributeEnabled($attr, 'required');
        $disabled = $this->isHTMLBooleanAttributeEnabled($attr, 'disabled');
        if ($disabled) {
            // Disabled fields are represented conservatively as read-only widgets.
            $readonly = true;
            // HTML disabled controls do not participate in required validation.
            $required = false;
        }

        if ($readonly) {
            $jsp['readonly'] = 'true';
        }
        if ($required) {
            $jsp['required'] = 'true';
        }

        foreach (\array_keys($attr) as $akey) {
            if (\strtolower($akey) !== 'maxlength') {
                continue;
            }

            if (!\is_numeric($attr[$akey] ?? null)) {
                continue;
            }

            $maxlen = (int) $attr[$akey];
            if ($maxlen > 0) {
                $jsp['charLimit'] = $maxlen;
            }
            break;
        }

        // Conservative per-type defaults that improve generated AcroForm semantics.
        if (\in_array($fieldkind, ['email', 'url', 'tel', 'date', 'number'], true)) {
            $jsp['doNotSpellCheck'] = 'true';
        }
        if ($fieldkind === 'number') {
            $jsp['alignment'] = 'right';
        }

        $this->applyHTMLFormFieldStyleJSProperties($jsp, $elm);

        return $jsp;
    }

    /**
     * Map parsed CSS style information to AcroForm widget JS properties.
     *
     * @param array<string, mixed> $jsp
     * @param array<string, mixed> $elm
     */
    protected function applyHTMLFormFieldStyleJSProperties(array &$jsp, array $elm): void
    {
        $isButtonTag = isset($elm['value']) && $elm['value'] === 'button';

        if (isset($elm['fgcolor']) && $elm['fgcolor'] !== '' && \is_string($elm['fgcolor'])) {
            $jsp['textColor'] = $elm['fgcolor'];
        }

        if (isset($elm['bgcolor']) && $elm['bgcolor'] !== '' && \is_string($elm['bgcolor'])) {
            $jsp['fillColor'] = $elm['bgcolor'];
        }

        if ($isButtonTag && isset($elm['cssdata']) && \is_array($elm['cssdata']) && $elm['cssdata'] !== []) {
            $textColor = isset($jsp['textColor']) && \is_string($jsp['textColor']) ? $jsp['textColor'] : 'black';
            $this->applyHTMLButtonCSSJSProperties($jsp, $elm['cssdata'], $textColor);
        }

        if (isset($elm['border']) && \is_array($elm['border']) && $elm['border'] !== []) {
            $this->applyHTMLFormFieldBorderJSProperties($jsp, $elm['border']);
        }

        if (
            (!isset($jsp['alignment']) || $jsp['alignment'] === '')
            && isset($elm['align'])
            && $elm['align'] !== ''
            && \is_string($elm['align'])
        ) {
            $align = \strtoupper(\trim($elm['align']));
            $jsp['alignment'] = match ($align) {
                'R' => 'right',
                'C' => 'center',
                default => 'left',
            };
        }
    }

    /**
     * Map the background and border of the most specific CSS rule of a button to
     * AcroForm widget JS properties. Among rules of equal specificity the first wins.
     *
     * @param array<string, mixed> $jsp
     * @param array<array-key, mixed> $cssdata CSS rules that apply to the button.
     * @param string $currentColor Text color of the button.
     */
    protected function applyHTMLButtonCSSJSProperties(array &$jsp, array $cssdata, string $currentColor = 'black'): void
    {
        $bestSpec = -1;
        $best = null;
        foreach (\array_keys($cssdata) as $csskey) {
            if (!isset($cssdata[$csskey]) || !\is_array($cssdata[$csskey])) {
                continue;
            }

            $cssentry = $cssdata[$csskey];
            if (!isset($cssentry['s']) || $cssentry['s'] === '' || !\is_string($cssentry['s'])) {
                continue;
            }

            $specPart = \explode('_', $cssentry['s'], 2)[0];
            $specificity = \is_numeric($specPart) ? (int) $specPart : 0;
            if ($specificity < $bestSpec) {
                continue;
            }

            if (!isset($cssentry['c']) || $cssentry['c'] === '' || !\is_string($cssentry['c'])) {
                continue;
            }

            $style = $this->getHTMLButtonCSSDeclStyle($cssentry['c'], $currentColor);
            if ($style !== null && $specificity > $bestSpec) {
                $bestSpec = $specificity;
                $best = $style;
            }
        }

        if ($best === null) {
            return;
        }

        [$bestBg, $bestLineColor, $bestLineWidth, $bestBorderStyle] = $best;
        if ($bestBg !== '') {
            $jsp['fillColor'] = $bestBg;
        }
        if ($bestLineColor !== '') {
            $jsp['strokeColor'] = $bestLineColor;
        }
        if ($bestLineWidth !== null) {
            $jsp['lineWidth'] = $bestLineWidth;
        }
        if ($bestBorderStyle !== '') {
            $jsp['borderStyle'] = $bestBorderStyle;
        }
    }

    /**
     * Returns the background color, border color, border width in points and border
     * style that a CSS declaration block sets on a button, or null when it sets none.
     *
     * @param string $css CSS declaration block.
     * @param string $currentColor Text color of the button.
     *
     * @return ?array{0: string, 1: string, 2: ?int, 3: string}
     */
    protected function getHTMLButtonCSSDeclStyle(string $css, string $currentColor = 'black'): ?array
    {
        $decl = $this->parseHTMLStyleDeclarationMap($css);
        if ($decl === []) {
            return null;
        }

        $entryBg = '';
        if (isset($decl['background-color']) && $decl['background-color'] !== '') {
            try {
                $entryBg = $this->getCSSColor(\trim($decl['background-color']));
            } catch (\Throwable) {
                $entryBg = '';
            }
        } elseif (isset($decl['background']) && $decl['background'] !== '') {
            $entryBg = $this->getHTMLBackgroundShorthandColor(\trim($decl['background']));
        }

        $entryLineColor = '';
        $entryLineWidth = null;
        $entryBorderStyle = '';

        if (isset($decl['border']) && $decl['border'] !== '') {
            try {
                $bstyle = $this->getCSSBorderStyle($decl['border'], $currentColor);
                if ($bstyle['lineColor'] !== '') {
                    $entryLineColor = $bstyle['lineColor'];
                }
                $entryLineWidth = (int) \max(1, \round($this->toPoints($bstyle['lineWidth'])));
                if (isset($bstyle['cssBorderStyle']) && $bstyle['cssBorderStyle'] !== '') {
                    $cssStyle = \strtolower(\trim($bstyle['cssBorderStyle']));
                    $entryBorderStyle = $cssStyle === 'dashed' || $cssStyle === 'dotted' ? 'dashed' : 'solid';
                }
            } catch (\Throwable) {
                $entryLineColor = '';
                $entryLineWidth = null;
                $entryBorderStyle = '';
            }
        }

        if ($entryBg === '' && $entryLineColor === '' && $entryLineWidth === null && $entryBorderStyle === '') {
            return null;
        }

        return [$entryBg, $entryLineColor, $entryLineWidth, $entryBorderStyle];
    }

    /**
     * Map the border of a form field node to AcroForm widget JS properties.
     *
     * @param array<string, mixed> $jsp
     * @param array<array-key, mixed> $border Border styles of the node.
     */
    protected function applyHTMLFormFieldBorderJSProperties(array &$jsp, array $border): void
    {
        $lineColor = '';
        $lineWidth = null;
        $borderStyle = '';
        $candidate = [];

        if (isset($border['LTRB']) && $border['LTRB'] !== '' && \is_array($border['LTRB'])) {
            $candidate = $border['LTRB'];
        } else {
            // The first renderable side, or the first side when none is renderable.
            foreach (['L', 'R', 'T', 'B'] as $side) {
                if (!(isset($border[$side]) && \is_array($border[$side]) && $border[$side] !== [])) {
                    continue;
                }

                /** @var BorderStyleOpt $sideStyle */
                $sideStyle = $border[$side];
                if ($candidate === []) {
                    $candidate = $sideStyle;
                }

                if ($this->isHTMLRenderableBorderStyle($sideStyle)) {
                    $candidate = $sideStyle;
                    break;
                }
            }
        }

        if (isset($candidate['lineColor']) && \is_string($candidate['lineColor']) && $candidate['lineColor'] !== '') {
            $lineColor = $candidate['lineColor'];
        }
        if (isset($candidate['lineWidth']) && \is_numeric($candidate['lineWidth'])) {
            $points = $this->toPoints((float) $candidate['lineWidth']);
            $lineWidth = (int) \max(1, \round($points));
        }
        if (
            isset($candidate['cssBorderStyle'])
            && \is_string($candidate['cssBorderStyle'])
            && $candidate['cssBorderStyle'] !== ''
        ) {
            $cssStyle = \strtolower(\trim($candidate['cssBorderStyle']));
            $borderStyle = match ($cssStyle) {
                'dashed', 'dotted' => 'dashed',
                'none', 'hidden' => 'solid',
                default => 'solid',
            };
            if ($cssStyle === 'none' || $cssStyle === 'hidden') {
                $lineWidth = 0;
            }
        }

        if ($lineColor !== '') {
            $jsp['strokeColor'] = $lineColor;
        }
        if ($lineWidth !== null) {
            $jsp['lineWidth'] = $lineWidth;
        }
        if ($borderStyle !== '') {
            $jsp['borderStyle'] = $borderStyle;
        }
    }

    /**
     * Resolve the human-readable label text for an HTML form control.
     *
     * Priority:
     * 1) Explicit <label for="control-id"> association.
     * 2) Enclosing <label> ancestor around the control.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     */
    protected function getHTMLLabelTextForControl(array &$hrc, int $key): string
    {
        if ($key < 0) {
            return '';
        }

        $elm = $this->getHTMLDOMNode($hrc['dom'], $key);
        if (!\is_array($elm)) {
            return '';
        }

        $controlid = isset($elm['attribute']['id']) && \is_string($elm['attribute']['id'])
            ? \trim($elm['attribute']['id'])
            : '';

        if ($controlid !== '') {
            if (!isset($hrc['labelforcache'])) {
                $hrc['labelforcache'] = $this->getHTMLLabelForKeys($hrc['dom']);
            }

            foreach ($hrc['labelforcache'][$controlid] ?? [] as $lkey) {
                $label = $this->getHTMLNodeTextContent($hrc['dom'], $lkey);
                if ($label !== '') {
                    return $label;
                }
            }
        }

        $labelkey = $this->findHTMLAncestorOpeningTag($hrc, $key, 'label');
        if ($labelkey < 0) {
            return '';
        }

        return $this->getHTMLNodeTextContent($hrc['dom'], $labelkey);
    }

    /**
     * Map each non-empty 'for' attribute value of the <label> elements to their DOM keys.
     *
     * @param array<int, THTMLDOMNode> $dom DOM array.
     *
     * @return array<string, list<int>>
     */
    protected function getHTMLLabelForKeys(array $dom): array
    {
        $keys = [];
        foreach ($dom as $lkey => $lnode) {
            if (!$lnode['tag'] || !$lnode['opening'] || $lnode['value'] !== 'label') {
                continue;
            }

            $node = $this->getHTMLDOMNode($dom, $lkey);
            if ($node === null) {
                continue;
            }

            $target = isset($node['attribute']['for']) && \is_string($node['attribute']['for'])
                ? \trim($node['attribute']['for'])
                : '';
            if ($target !== '') {
                $keys[$target][] = $lkey;
            }
        }

        return $keys;
    }
}
