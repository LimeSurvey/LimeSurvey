<?php

declare(strict_types=1);

/**
 * TagOpen.php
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

use Com\Tecnick\Pdf\Exception as PdfException;

/**
 * Com\Tecnick\Pdf\HTML\TagOpen
 *
 * HTML opening tag handlers.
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
 * @phpstan-import-type THTMLRenderContext from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLAttrib from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLDOMNode from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLTableState from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLEdgeWidths from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type BorderStyle from \Com\Tecnick\Pdf\CSS
 * @phpstan-import-type TAnnotOpts from \Com\Tecnick\Pdf\Base
 */
trait TagOpen
{
    /**
     * Process an HTML opening tag with the handler of its tag name.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param string $tag Tag name.
     * @param int    $key DOM array key.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     *
     * @return string PDF code.
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws PdfException
     * @throws \Com\Tecnick\Pdf\Encrypt\Exception
     * @throws \Throwable
     */
    protected function dispatchHTMLOpeningTag(
        array &$hrc,
        string $tag,
        int $key,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
    ): string {
        return match ($tag) {
            'b',
            'code',
            'col',
            'colgroup',
            'del',
            'em',
            'font',
            'i',
            'label',
            'marker',
            'optgroup',
            's',
            'small',
            'strike',
            'strong',
            'sub',
            'sup',
            'tfoot',
            'tt',
            'u',
                => '',
            'a' => $this->parseHTMLTagOPENa($hrc, $key, $tpx, $tpy, $tpw, $tph),
            'button' => $this->parseHTMLTagOPENbutton($hrc, $key, $tpx, $tpy, $tpw, $tph),
            'blockquote' => $this->parseHTMLTagOPENblockquote($hrc, $key, $tpx, $tpy, $tpw, $tph),
            'body', 'html' => $this->parseHTMLTagOPENbody($hrc, $key, $tpx, $tpy, $tpw, $tph),
            'br' => $this->parseHTMLTagOPENbr($hrc, $key, $tpx, $tpy, $tpw, $tph),
            'caption' => $this->parseHTMLTagOPENcaption($hrc, $key, $tpx, $tpy, $tpw, $tph),
            'dd' => $this->parseHTMLTagOPENdd($hrc, $key, $tpx, $tpy, $tpw, $tph),
            'div' => $this->parseHTMLTagOPENdiv($hrc, $key, $tpx, $tpy, $tpw, $tph),
            'dl' => $this->parseHTMLTagOPENdl($hrc, $key, $tpx, $tpy, $tpw, $tph),
            'figure' => $this->parseHTMLTagOPENfigure($hrc, $key, $tpx, $tpy, $tpw, $tph),
            'figcaption' => $this->parseHTMLTagOPENfigcaption($hrc, $key, $tpx, $tpy, $tpw, $tph),
            'dt' => $this->parseHTMLTagOPENdt($hrc, $key, $tpx, $tpy, $tpw, $tph),
            'form' => $this->parseHTMLTagOPENform($hrc, $key, $tpx, $tpy, $tpw, $tph),
            'h1', 'h2', 'h3', 'h4', 'h5', 'h6' => $this->parseHTMLTagOPENh1($hrc, $key, $tpx, $tpy, $tpw, $tph),
            'hr' => $this->parseHTMLTagOPENhr($hrc, $key, $tpx, $tpy, $tpw, $tph),
            'img' => $this->parseHTMLTagOPENimg($hrc, $key, $tpx, $tpy, $tpw, $tph),
            'input' => $this->parseHTMLTagOPENinput($hrc, $key, $tpx, $tpy, $tpw, $tph),
            'li' => $this->parseHTMLTagOPENli($hrc, $key, $tpx, $tpy, $tpw, $tph),
            'ol' => $this->parseHTMLTagOPENol($hrc, $key, $tpx, $tpy, $tpw, $tph),
            'option', 'output' => $this->parseHTMLTagOPENoption($hrc, $key, $tpx, $tpy, $tpw, $tph),
            'p' => $this->parseHTMLTagOPENp($hrc, $key, $tpx, $tpy, $tpw, $tph),
            'pre' => $this->parseHTMLTagOPENpre($hrc, $key, $tpx, $tpy, $tpw, $tph),
            'select' => $this->parseHTMLTagOPENselect($hrc, $key, $tpx, $tpy, $tpw, $tph),
            'span' => $this->parseHTMLTagOPENspan($hrc, $key, $tpx, $tpy, $tpw, $tph),
            'table', 'tablehead', 'thead' => $this->parseHTMLTagOPENtable($hrc, $key, $tpx, $tpy, $tpw, $tph),
            'tcpdf' => $this->parseHTMLTagOPENtcpdf($hrc, $key, $tpx, $tpy, $tpw, $tph),
            'td' => $this->parseHTMLTagOPENtd($hrc, $key, $tpx, $tpy, $tpw, $tph),
            'textarea' => $this->parseHTMLTagOPENtextarea($hrc, $key, $tpx, $tpy, $tpw, $tph),
            'th' => $this->parseHTMLTagOPENth($hrc, $key, $tpx, $tpy, $tpw, $tph),
            'tr' => $this->parseHTMLTagOPENtr($hrc, $key, $tpx, $tpy, $tpw, $tph),
            'ul' => $this->parseHTMLTagOPENul($hrc, $key, $tpx, $tpy, $tpw, $tph),
            default => '',
        };
    }

    /**
     * Process HTML opening tag <a>.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     *
     * @SuppressWarnings("PHPMD.UnusedFormalParameter")
     *
     * @return string PDF code.
     * @throws \Throwable
     */
    protected function parseHTMLTagOPENa(
        array &$hrc,
        int $key,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
    ): string {
        $elm = $this->getHTMLDOMNode($hrc['dom'], $key);
        if ($elm === null) {
            return '';
        }
        $href =
            isset($elm['attribute']['href'])
            && \is_string($elm['attribute']['href'])
            && $elm['attribute']['href'] !== ''
                ? $elm['attribute']['href']
                : '';

        $desc = '';
        if ($this->isTaggedMode() && $href !== '') {
            // aria-labelledby and aria-label replace the link content, so they are also the /Alt.
            [$desc, $explicit] = $this->getHTMLLinkName($hrc, $key);
            $this->beginStructElem(
                'Link',
                $this->page->getPageId(),
                $explicit ? $desc : null,
                [],
                false,
                $this->getHTMLStructLang($hrc['dom'], $key),
            );
        }

        $this->pushHTMLLink($hrc, $href, $desc);

        return '';
    }

    /**
     * Process HTML opening tag <button>.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     *
     * @return string PDF code.
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws PdfException
     * @throws \Throwable
     */
    protected function parseHTMLTagOPENbutton(
        array &$hrc,
        int $key,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
    ): string {
        if (!\is_array($hrc['dom'][$key] ?? null)) {
            return '';
        }

        $elm = &$hrc['dom'][$key];

        if (!isset($elm['attribute']['type']) || $elm['attribute']['type'] === '') {
            $elm['attribute']['type'] = 'button';
        }

        // When button text was normalized into a value attribute, reuse it as caption.
        if (!isset($elm['attribute']['value']) || $elm['attribute']['value'] === '') {
            $elm['attribute']['value'] = '';
        }

        return $this->parseHTMLTagOPENinput($hrc, $key, $tpx, $tpy, $tpw, $tph);
    }

    /**
     * Process HTML opening tag <blockquote>.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     *
     * @return string PDF code.
     * @throws \Throwable
     */
    protected function parseHTMLTagOPENblockquote(
        array &$hrc,
        int $key,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
    ): string {
        unset($tph);
        return $this->openHTMLBlock($hrc, $key, $tpx, $tpy, $tpw);
    }

    /**
     * Process HTML opening tag <body>.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     *
     * @return string PDF code.
     * @throws \Throwable
     */
    protected function parseHTMLTagOPENbody(
        array &$hrc,
        int $key,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
    ): string {
        unset($tph);
        return $this->openHTMLBlock($hrc, $key, $tpx, $tpy, $tpw);
    }

    /**
     * Process HTML opening tag <br>.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     *
     * @return string PDF code.
     * @throws \Throwable
     */
    protected function parseHTMLTagOPENbr(
        array &$hrc,
        int $key,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
    ): string {
        unset($tph);
        // with text-indent each-line the line after a forced break is indented again
        if ($hrc['dom'][$key]['text-indent-each-line'] ?? false) {
            $hrc['cellctx']['textindentapplied'] = false;
        }

        if ($this->shouldSkipHTMLBrAdvance($hrc, $key, $tpx)) {
            $hrc['cellctx']['linewrapped'] = false;
            return '';
        }

        $this->moveHTMLToNextLine($hrc, $key, $tpx, $tpy, $tpw);
        return '';
    }

    /**
     * Process HTML opening tag <caption>.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     *
     * @return string PDF code.
     * @throws \Throwable
     */
    protected function parseHTMLTagOPENcaption(
        array &$hrc,
        int $key,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
    ): string {
        unset($tph);
        return $this->openHTMLBlock($hrc, $key, $tpx, $tpy, $tpw);
    }

    /**
     * Process HTML opening tag <dd>.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     *
     * @return string PDF code.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws \Throwable
     */
    protected function parseHTMLTagOPENdd(
        array &$hrc,
        int $key,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
    ): string {
        unset($tph);
        $out = $this->openHTMLBlock($hrc, $key, $tpx, $tpy, $tpw);
        $indent = $this->getHTMLListIndentWidth();
        $tpx += $indent;
        if ($tpw > 0) {
            $tpw = \max(0.0, $tpw - $indent);
        }

        return $out;
    }

    /**
     * Process HTML opening tag <figure>.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     *
     * @return string PDF code.
     * @throws \Throwable
     */
    protected function parseHTMLTagOPENfigure(
        array &$hrc,
        int $key,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
    ): string {
        unset($tph);
        return $this->openHTMLBlock($hrc, $key, $tpx, $tpy, $tpw);
    }

    /**
     * Process HTML opening tag <figcaption>.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     *
     * @return string PDF code.
     * @throws \Throwable
     */
    protected function parseHTMLTagOPENfigcaption(
        array &$hrc,
        int $key,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
    ): string {
        unset($tph);
        return $this->openHTMLBlock($hrc, $key, $tpx, $tpy, $tpw);
    }

    /**
     * Process HTML opening tag <div>.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     *
     * @return string PDF code.
     * @throws \Throwable
     */
    protected function parseHTMLTagOPENdiv(
        array &$hrc,
        int $key,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
    ): string {
        unset($tph);
        return $this->openHTMLBlock($hrc, $key, $tpx, $tpy, $tpw);
    }

    /**
     * Process HTML opening tag <dl>.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     *
     * @return string PDF code.
     * @throws \Throwable
     */
    protected function parseHTMLTagOPENdl(
        array &$hrc,
        int $key,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
    ): string {
        unset($tph);
        return $this->openHTMLBlock($hrc, $key, $tpx, $tpy, $tpw);
    }

    /**
     * Process HTML opening tag <dt>.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     *
     * @return string PDF code.
     * @throws \Throwable
     */
    protected function parseHTMLTagOPENdt(
        array &$hrc,
        int $key,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
    ): string {
        unset($tph);
        return $this->openHTMLBlock($hrc, $key, $tpx, $tpy, $tpw);
    }

    /**
     * Process HTML opening tag <form>.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     *
     * @return string PDF code.
     * @throws \Throwable
     */
    protected function parseHTMLTagOPENform(
        array &$hrc,
        int $key,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
    ): string {
        unset($tph);
        return $this->openHTMLBlock($hrc, $key, $tpx, $tpy, $tpw);
    }

    /**
     * Process HTML opening tag <h1>.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     *
     * @return string PDF code.
     * @throws \Throwable
     */
    protected function parseHTMLTagOPENh1(
        array &$hrc,
        int $key,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
    ): string {
        unset($tph);
        return $this->openHTMLBlock($hrc, $key, $tpx, $tpy, $tpw);
    }

    /**
     * Process HTML opening tag <hr>.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     *
     * @return string PDF code.
     * @throws \Throwable
     */
    protected function parseHTMLTagOPENhr(
        array &$hrc,
        int $key,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
    ): string {
        if (!\is_array($hrc['dom'][$key] ?? null)) {
            return '';
        }

        unset($tph);
        $out = $this->openHTMLBlock($hrc, $key, $tpx, $tpy, $tpw);
        $elm = $this->getHTMLDOMNode($hrc['dom'], $key);
        if ($elm === null) {
            return $out;
        }

        $availableWidth = $tpw > 0 ? $tpw : $hrc['cellctx']['maxwidth'];
        $width = $availableWidth;
        // A percentage width has already been resolved into the block inner
        // width by openHTMLBlock(); the pre-parsed numeric width only applies
        // to absolute lengths.
        if ($elm['width'] > 0 && $this->getHTMLPercentDimensionFraction($elm, 'width') === null) {
            $width = \min($elm['width'], $availableWidth);
        }

        $strokeWidth = $elm['stroke'] > 0 ? $elm['stroke'] : 0.2;
        if ($elm['height'] > 0) {
            $strokeWidth = $elm['height'];
        }

        $lineY = $tpy + ($this->getHTMLLineAdvance($hrc, $key) / 2);
        $lineStyle = [
            'lineWidth' => $strokeWidth,
            'lineCap' => 'butt',
            'lineJoin' => 'miter',
            'dashArray' => [],
            'dashPhase' => 0,
            'lineColor' => $elm['fgcolor'] === '' ? 'black' : $elm['fgcolor'],
        ];
        $outLine = $this->graph->getLine($tpx, $lineY, $tpx + $width, $lineY, $lineStyle);
        // A horizontal rule carries no semantics: in PDF/UA mode its stroke is
        // wrapped as an Artifact (PDF/UA-1 7.1). tagPdfUaArtifactContent is a
        // no-op outside PDF/UA mode.
        $out .= $this->tagPdfUaArtifactContent($outLine);
        $this->moveHTMLToNextLine($hrc, $key, $tpx, $tpy, $tpw);

        return $out;
    }

    /**
     * Process HTML opening tag <img>.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     *
     * @return string PDF code.
     * @throws \Throwable
     */
    protected function parseHTMLTagOPENimg(
        array &$hrc,
        int $key,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
    ): string {
        unset($tph);
        return $this->renderHTMLImage($hrc, $key, $tpx, $tpy, $tpw);
    }

    /**
     * Process HTML opening tag <input>.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     *
     * @return string PDF code.
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Encrypt\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws PdfException
     * @throws \Throwable
     */
    protected function parseHTMLTagOPENinput(
        array &$hrc,
        int $key,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
    ): string {
        $elm = $this->getHTMLDOMNode($hrc['dom'], $key);
        if ($elm === null) {
            return '';
        }
        unset($tph);
        $attr = $elm['attribute'];
        $attrStr = $this->getHTMLStringAttributes($attr);
        $type = '';
        if (isset($attrStr['type'])) {
            $type = \strtolower(\trim($attrStr['type']));
        }

        if ($type === 'hidden') {
            return '';
        }

        $name = isset($attrStr['name']) && $attrStr['name'] !== ''
            ? $attrStr['name']
            : 'input_' . \count($this->tagvspaces);
        $lineheight = $this->getHTMLLineAdvance($hrc, $key);
        $fieldy = $tpy + $this->getHTMLBaselineOffset($hrc, $key);
        $maxwidth = $tpw > 0 ? $tpw : $hrc['cellctx']['maxwidth'];
        $explicitwidth = $this->getHTMLElementExplicitWidth($elm, $maxwidth);
        $fieldwidth = $explicitwidth > 0
            ? $explicitwidth
            : $this->getHTMLInputFallbackWidth($hrc, $key, $attrStr, $lineheight, $maxwidth);
        $fieldlabel = $this->getHTMLLabelTextForControl($hrc, $key);
        $fieldelm = $elm;
        $fieldjsp = $this->getHTMLFormFieldJSProperties($attrStr, $type, $fieldelm);

        switch ($type) {
            case 'checkbox':
            case 'radio':
                $onvalue = $type === 'checkbox' ? 'Yes' : 'On';
                if (isset($attr['value']) && \is_string($attr['value'])) {
                    $onvalue = $attr['value'];
                }
                $checked = isset($attr['checked']);
                $opt = ['subtype' => 'Widget'];
                if ($fieldlabel !== '') {
                    $opt['tu'] = $fieldlabel;
                }
                $objid = $type === 'checkbox'
                    ? $this->addFFCheckBox($name, $tpx, $fieldy, $lineheight, $onvalue, $checked, $opt, $fieldjsp)
                    : $this->addFFRadioButton($name, $tpx, $fieldy, $lineheight, $onvalue, $checked, $opt, $fieldjsp);
                $this->page->addAnnotRef($objid, $this->page->getPageID());
                $this->updateHTMLInlineControlMetrics($hrc, $fieldy, $lineheight, $fieldy + $lineheight);
                $tpx += $lineheight;
                break;

            case 'submit':
            case 'button':
            case 'reset':
                $caption = isset($attr['value']) && \is_string($attr['value']) ? $attr['value'] : $type;
                $action = $this->getHTMLInputButtonAction($hrc, $key, $type, $attrStr);
                $padLeft = isset($elm['padding']['L']) ? $elm['padding']['L'] : 0.0;
                $padRight = isset($elm['padding']['R']) ? $elm['padding']['R'] : 0.0;
                $buttonHeight = $this->getHTMLInputButtonHeight($elm, $lineheight);
                $buttonWidth = $fieldwidth;
                $hasExplicitWidth = $explicitwidth > 0;
                if (!$hasExplicitWidth) {
                    $captionWidth = $this->getStringWidth($caption);
                    $buttonWidth = \max($fieldwidth, $captionWidth + $lineheight + $padLeft + $padRight);
                    if ($maxwidth > 0.0 && $buttonWidth > $maxwidth) {
                        $buttonWidth = $maxwidth;
                    }
                }
                $opt = ['subtype' => 'Widget'];
                if ($fieldlabel !== '') {
                    $opt['tu'] = $fieldlabel;
                }
                $objid = $this->addFFButton(
                    $name,
                    $tpx,
                    $fieldy,
                    $buttonWidth,
                    $buttonHeight,
                    $caption,
                    $action,
                    $opt,
                    $fieldjsp,
                );
                $this->page->addAnnotRef($objid, $this->page->getPageID());
                $this->updateHTMLInlineControlMetrics($hrc, $fieldy, $lineheight, $fieldy + $buttonHeight);
                $tpx += $buttonWidth;
                break;

            default:
                // file, text, password, email, url, number, etc.
                $value = isset($attr['value']) && \is_string($attr['value']) ? $attr['value'] : '';
                if ($type !== 'file' && $value === '' && isset($attr['placeholder'])) {
                    $value = \is_string($attr['placeholder']) ? $attr['placeholder'] : '';
                }

                $opt = ['subtype' => 'text', 'v' => $value];
                if ($fieldlabel !== '') {
                    $opt['tu'] = $fieldlabel;
                }
                $jsp = $fieldjsp;
                if ($type === 'file') {
                    $jsp['fileSelect'] = 'true';
                } elseif ($type === 'password') {
                    $jsp['password'] = 'true';
                }
                $objid = $this->addFFText($name, $tpx, $fieldy, $fieldwidth, $lineheight, $opt, $jsp);
                $this->page->addAnnotRef($objid, $this->page->getPageID());
                $this->updateHTMLInlineControlMetrics($hrc, $fieldy, $lineheight, $fieldy + $lineheight);
                $tpx += $fieldwidth;
                break;
        }

        if ($hrc['cellctx']['maxwidth'] > 0) {
            $tpw = \max(0.0, $hrc['cellctx']['maxwidth'] - $tpx + $hrc['cellctx']['originx']);
        }

        return '';
    }

    /**
     * Process HTML opening tag <li>.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     *
     * @return string PDF code.
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws \Throwable
     */
    protected function parseHTMLTagOPENli(
        array &$hrc,
        int $key,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
    ): string {
        unset($tph);
        $listItemOriginX = $hrc['cellctx']['originx'];
        $listItemMaxWidth = $hrc['cellctx']['maxwidth'];
        $out = $this->openHTMLBlock($hrc, $key, $tpx, $tpy, $tpw);
        $depth = $this->getHTMLListDepth($hrc);
        if ($depth < 1) {
            if ($this->isTaggedMode()) {
                $this->beginStructElem('LBody', $this->page->getPageId());
            }

            return $out;
        }

        $font = $this->getHTMLFontMetric($hrc, $key);

        // When the parent <ul>/<ol> carries an explicit CSS padding/margin override,
        // openHTMLBlock() has already shifted hrc['cellctx']['originx'] (and therefore
        // tpx) into the element's content box. The default gutter width applies only
        // when no CSS override was used.
        $depthidx = $depth - 1;
        $hasCSSIndentOverride =
            isset($hrc['liststack'][$depthidx]['indent']) && $hrc['liststack'][$depthidx]['indent'] > 0.0;
        $indent = $hasCSSIndentOverride ? 0.0 : $this->getHTMLListIndentWidth();

        // liIndent is not added here: openHTMLBlock() has already shifted tpx by the
        // <li> CSS padding/margin. For 'outside' markers the correction is applied
        // below when computing $bulletx.

        $counter = $this->getHTMLListItemCounter($hrc, $key);
        $markerType = $this->getCurrentHTMLListMarkerType($hrc, $key);
        // An inside marker is laid out inline at the item content edge: the space it
        // takes before the item text is known once the marker has been rendered.
        $insideMarker = ($hrc['dom'][$key]['list-style-position'] ?? '') === 'inside';
        $insideTextOffset = 0.0;

        $fontAscent = isset($font['ascent']) && \is_numeric($font['ascent']) ? (float) $font['ascent'] : 0.0;
        // The marker shares the first line box with the item's leading inline
        // content: a taller-than-font element (e.g. an image) raises the line
        // ascent and moves the shared baseline down.
        $runAscent = $this->measureHTMLInlineRunMaxAscent($hrc, $key);
        $this->getHTMLFontMetric($hrc, $key); // restore the li font selected above
        $baseline = $tpy + \max($this->toUnit($fontAscent), $runAscent);
        // For 'outside' markers the bullet hangs in the li's padding area, between
        // the list's content edge and the li's content edge. openHTMLBlock() shifted
        // tpx by the li margin+padding, so the li's own padding on the marker side is
        // taken back to anchor the marker at the li's border-box edge. In RTL the
        // marker hangs off the right edge of the item box.
        $liPadding = 0.0;
        if (!$insideMarker) {
            $liPadding = $this->rtl
                ? $hrc['dom'][$key]['padding']['R'] ?? 0.0
                : $hrc['dom'][$key]['padding']['L'] ?? 0.0;
        }

        $bulletx = $this->rtl ? $tpx + $tpw + $liPadding - $indent : $tpx - $liPadding + $indent;

        // Get marker styles from li::marker selector
        $markerStyles = [];
        if (
            isset($hrc['dom'][$key]['attribute']['pseudo-marker-style'])
            && \is_array($hrc['dom'][$key]['attribute']['pseudo-marker-style'])
        ) {
            $markerStyles = $hrc['dom'][$key]['attribute']['pseudo-marker-style'];
        }

        $out .= $this->getHTMLTextPrefix($hrc, $key);
        if ($this->isTaggedMode()) {
            $this->beginStructElem('Lbl', $this->page->getPageId());
        }

        $markerAdvance = 0.0;
        $bulletOut = $this->getHTMLliBullet(
            depth: $depth,
            count: $counter,
            posx: $bulletx,
            posy: $baseline,
            type: $markerType,
            markerStyles: $markerStyles,
            inside: $insideMarker,
            advance: $markerAdvance,
        );
        if ($insideMarker) {
            $insideTextOffset = $markerAdvance;
        }
        if ($this->isTaggedMode()) {
            $bulletOut = $this->tagPdfUaTextContent($bulletOut, $this->page->getPageId(), '');
            $this->endStructElem();
            $this->beginStructElem('LBody', $this->page->getPageId());
        }

        $out .= $bulletOut;

        // Mark the current list-item line as occupied by the marker so that
        // an immediate nested block (<ul>/<ol>/etc.) starts on the next line
        // instead of being rendered inline with the parent list item marker.
        $this->updateHTMLLineAdvance($hrc, $this->getHTMLLineAdvance($hrc, $key));

        $hrc['listack'][] = [
            'originx' => $listItemOriginX,
            'maxwidth' => $listItemMaxWidth,
        ];

        // The list gutter and the inline marker space are taken from the edge the
        // item text starts at: the left one in LTR, the right one in RTL.
        if ($this->rtl) {
            if ($tpw > 0) {
                $tpw = \max(0.0, $tpw - $indent - $insideTextOffset);
            }
        } else {
            $tpx += $indent + $insideTextOffset;
            if ($tpw > 0) {
                $tpw = \max(0.0, $tpw - $indent);
            }
        }

        // The item content box is where the wrapped lines and the nested blocks go.
        // An inside marker sits inline in that box and shifts the first line only, so
        // it belongs to neither the content edge nor the content width.
        $contentx = $this->rtl ? $tpx : $tpx - $insideTextOffset;
        $contentw = $this->rtl ? $tpw + $insideTextOffset : $tpw;
        $hrc['cellctx']['originx'] = $contentx;
        $hrc['cellctx']['maxwidth'] = $contentw;
        $hrc['cellctx']['lineoriginx'] = $contentx;
        // In LTR the marker space is carried by tpx, which the line start is measured
        // from. RTL lines start at the content box right edge, which tpx does not
        // track, so the space is carried as an explicit first-line inset instead.
        $hrc['cellctx']['firstlineinset'] = $this->rtl ? $insideTextOffset : 0.0;

        return $out;
    }

    /**
     * Process HTML opening tag <ol>.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     *
     * @return string PDF code.
     * @throws \Throwable
     */
    protected function parseHTMLTagOPENol(
        array &$hrc,
        int $key,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
    ): string {
        unset($tph);
        return $this->openHTMLListBlock($hrc, $key, $tpx, $tpy, $tpw, true);
    }

    /**
     * Process HTML opening tag <option>.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     *
     * @return string PDF code.
     * @throws \Throwable
     */
    protected function parseHTMLTagOPENoption(
        array &$hrc,
        int $key,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
    ): string {
        $elm = $this->getHTMLDOMNode($hrc['dom'], $key);
        if ($elm === null) {
            return '';
        }
        $label = '';
        if (
            isset($elm['attribute']['value'])
            && $elm['attribute']['value'] !== ''
            && \is_string($elm['attribute']['value'])
        ) {
            $label = $elm['attribute']['value'];
        }

        return $this->renderHTMLLiteralText($hrc, $key, $label, $tpx, $tpy, $tpw, $tph);
    }

    /**
     * Process HTML opening tag <p>.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     *
     * @return string PDF code.
     * @throws \Throwable
     */
    protected function parseHTMLTagOPENp(
        array &$hrc,
        int $key,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
    ): string {
        unset($tph);
        return $this->openHTMLBlock($hrc, $key, $tpx, $tpy, $tpw);
    }

    /**
     * Process HTML opening tag <pre>.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     *
     * @return string PDF code.
     * @throws \Throwable
     */
    protected function parseHTMLTagOPENpre(
        array &$hrc,
        int $key,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
    ): string {
        unset($tph);
        ++$hrc['prelevel'];
        return $this->openHTMLBlock($hrc, $key, $tpx, $tpy, $tpw);
    }

    /**
     * Process HTML opening tag <select>.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     *
     * @return string PDF code.
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws PdfException
     * @throws \Throwable
     */
    protected function parseHTMLTagOPENselect(
        array &$hrc,
        int $key,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
    ): string {
        $elm = $this->getHTMLDOMNode($hrc['dom'], $key);
        if ($elm === null) {
            return '';
        }
        unset($tph);
        $attr = $elm['attribute'];
        $attrStr = $this->getHTMLStringAttributes($attr);

        $name = isset($attrStr['name']) && $attrStr['name'] !== ''
            ? $attrStr['name']
            : 'select_' . \count($this->tagvspaces);
        $lineheight = $this->getHTMLLineAdvance($hrc, $key);
        $fieldy = $tpy + $this->getHTMLBaselineOffset($hrc, $key);
        $maxwidth = $tpw > 0 ? $tpw : $hrc['cellctx']['maxwidth'];
        $explicitwidth = $this->getHTMLElementExplicitWidth($elm, $maxwidth);
        $fieldwidth = $explicitwidth > 0 ? $explicitwidth : $lineheight * 5;
        $fieldlabel = $this->getHTMLLabelTextForControl($hrc, $key);
        $fieldjsp = $this->getHTMLFormFieldJSProperties($attrStr, 'select', $elm);

        // Parse packed option string into [value, label] pairs and selected entries.
        [$values, $optionValues, $optionSelectedValues] = $this->parseHTMLSelectOptions($attrStr['opt'] ?? '');

        $size = isset($attrStr['size']) && \is_numeric($attrStr['size']) ? (int) $attrStr['size'] : 0;
        $hasMultiple = $this->isHTMLBooleanAttributeEnabled($attrStr, 'multiple');
        $isListBox = $hasMultiple || $size > 1;

        $selectedValues = $this->getHTMLSelectSelectedValues(
            $optionValues,
            $optionSelectedValues,
            $attrStr['value'] ?? '',
        );
        $selectedValue = $selectedValues[0] ?? '';
        $fieldheight = 0.0;

        if ($isListBox) {
            $fieldheight = $lineheight * (float) $this->getHTMLSelectRows($attrStr);
            $jsp = $fieldjsp;
            if ($hasMultiple) {
                $jsp['multipleSelection'] = 'true';
            }

            $opt = ['subtype' => 'Widget'];
            if ($fieldlabel !== '') {
                $opt['tu'] = $fieldlabel;
            }
            if ($selectedValue !== '') {
                $opt['v'] = $selectedValue;
            }
            $selectedIndices = [];
            foreach ($selectedValues as $selectedEntry) {
                $idx = \array_search($selectedEntry, $optionValues, true);
                if (!\is_int($idx) || \in_array($idx, $selectedIndices, true)) {
                    continue;
                }

                $selectedIndices[] = $idx;
            }
            if ($selectedIndices !== []) {
                $opt['i'] = $hasMultiple ? $selectedIndices : [$selectedIndices[0]];
            }

            /** @var TAnnotOpts $opt */
            $objid = $this->addFFListBox($name, $tpx, $fieldy, $fieldwidth, $fieldheight, $values, $opt, $jsp);
        } else {
            $opt = ['subtype' => 'Widget', 'v' => $selectedValue];
            if ($fieldlabel !== '') {
                $opt['tu'] = $fieldlabel;
            }
            $objid = $this->addFFComboBox($name, $tpx, $fieldy, $fieldwidth, $lineheight, $values, $opt, $fieldjsp);
        }
        $this->page->addAnnotRef($objid, $this->page->getPageID());
        $fieldbottom = $isListBox ? $fieldy + $fieldheight : $fieldy + $lineheight;
        $this->updateHTMLInlineControlMetrics($hrc, $fieldy, $lineheight, $fieldbottom);
        $tpx += $fieldwidth;

        if ($hrc['cellctx']['maxwidth'] > 0) {
            $tpw = \max(0.0, $hrc['cellctx']['maxwidth'] - $tpx + $hrc['cellctx']['originx']);
        }

        return '';
    }

    /**
     * Parse the packed option string of a select element.
     *
     * @param string $packed Options separated by '#!NwL!#', value and label separated
     *                       by '#!TaB!#', selected options prefixed by '#!SeL!#'.
     *
     * @return array{0: list<array{0: string, 1: string}>, 1: list<string>, 2: list<string>}
     *         [value, label] pairs, option values and selected option values.
     */
    protected function parseHTMLSelectOptions(string $packed): array
    {
        $values = [];
        $optionValues = [];
        $optionSelectedValues = [];
        if ($packed === '') {
            return [$values, $optionValues, $optionSelectedValues];
        }

        $entries = \array_filter(\explode('#!NwL!#', $packed), static fn($ent): bool => $ent !== '');
        foreach ($entries as $entry) {
            $isSelected = \str_starts_with($entry, '#!SeL!#');
            if ($isSelected) {
                $entry = \substr($entry, 7);
            }

            if (\str_contains($entry, '#!TaB!#')) {
                $parts = \explode('#!TaB!#', $entry, 2);
                $optionValue = $parts[0];
                $optionLabel = isset($parts[1]) ? $parts[1] : $optionValue;
                $values[] = [$optionValue, $optionLabel];
                $optionValues[] = $optionValue;
                if ($isSelected && !\in_array($optionValue, $optionSelectedValues, true)) {
                    $optionSelectedValues[] = $optionValue;
                }
            } else {
                $values[] = [$entry, $entry];
                $optionValues[] = $entry;
                if ($isSelected && !\in_array($entry, $optionSelectedValues, true)) {
                    $optionSelectedValues[] = $entry;
                }
            }
        }

        return [$values, $optionValues, $optionSelectedValues];
    }

    /**
     * Return the selected values of a select element: the selected options, or else
     * the values listed in the value attribute, or else the first option.
     *
     * @param list<string> $optionValues Option values.
     * @param list<string> $optionSelectedValues Values of the selected options.
     * @param string $explicit Comma-separated values of the value attribute.
     *
     * @return list<string>
     */
    protected function getHTMLSelectSelectedValues(
        array $optionValues,
        array $optionSelectedValues,
        string $explicit,
    ): array {
        $explicitSelVals = [];
        if ($explicit !== '') {
            foreach (\explode(',', $explicit) as $selval) {
                $selval = \trim($selval);
                if ($selval !== '') {
                    $explicitSelVals[] = $selval;
                }
            }
        }

        $selectedValues = [];
        foreach ($optionSelectedValues as $selectedOptionValue) {
            if (!\in_array($selectedOptionValue, $optionValues, true)) {
                continue;
            }

            if (!\in_array($selectedOptionValue, $selectedValues, true)) {
                $selectedValues[] = $selectedOptionValue;
            }
        }
        if ($selectedValues === []) {
            foreach ($explicitSelVals as $explicitValue) {
                if (!\in_array($explicitValue, $optionValues, true)) {
                    continue;
                }

                if (!\in_array($explicitValue, $selectedValues, true)) {
                    $selectedValues[] = $explicitValue;
                }
            }
        }
        if ($selectedValues === [] && $optionValues !== []) {
            $selectedValues[] = $optionValues[0];
        }

        return $selectedValues;
    }

    /**
     * Process HTML opening tag <span>.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     *
     * @return string PDF code.
     *
     * @throws \Throwable
     */
    protected function parseHTMLTagOPENspan(
        array &$hrc,
        int $key,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
    ): string {
        unset($tpw, $tph);
        $node = $this->getHTMLDOMNode($hrc['dom'], $key);
        if ($node === null) {
            return '';
        }

        $display = \strtolower(\trim($node['display']));
        $attribute = $node['attribute'];
        unset($node);
        if (!isset($hrc['dom'][$key])) {
            return '';
        }

        $elm = &$hrc['dom'][$key];
        if ($display === 'inline-block') {
            // Store inline-block content origin for child text local wrapping.
            $elm['x'] = $tpx;
            $elm['y'] = $tpy;
        }

        if (isset($attribute['color']) && \is_string($attribute['color']) && $attribute['color'] !== '') {
            $fgcolor = $this->getCSSColor($attribute['color']);
            if ($fgcolor !== '') {
                $elm['fgcolor'] = $fgcolor;
            }
        }

        if (isset($attribute['bgcolor']) && \is_string($attribute['bgcolor']) && $attribute['bgcolor'] !== '') {
            $bgcolor = $this->getCSSColor($attribute['bgcolor']);
            if ($bgcolor !== '') {
                $elm['bgcolor'] = $bgcolor;
            }
        }

        return '';
    }

    /**
     * Process HTML opening tag <table>.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     *
     * @return string PDF code.
     * @throws \Throwable
     */
    protected function parseHTMLTagOPENtable(
        array &$hrc,
        int $key,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
    ): string {
        if (!\is_array($hrc['dom'][$key] ?? null)) {
            return '';
        }

        unset($tph);

        $out = $this->openHTMLBlock($hrc, $key, $tpx, $tpy, $tpw);
        $elm = $this->getHTMLDOMNode($hrc['dom'], $key);
        if ($elm === null || !isset($hrc['dom'][$key])) {
            return $out;
        }

        $width = $tpw > 0 ? $tpw : $hrc['cellctx']['maxwidth'];
        $rawTableWidth = $this->getHTMLTableRawSize($elm, 'width');
        $pctMatch = [];
        $isPercentWidth = false;
        if (
            $rawTableWidth !== ''
            && \preg_match('/^([0-9.+\-]+)[\t\n\x0B\f\r ]*%$/', $rawTableWidth, $pctMatch) === 1
        ) {
            $isPercentWidth = true;
            $ctxWidth = $width;
            if (isset($elm['ctxmaxwidth']) && $elm['ctxmaxwidth'] > 0.0) {
                $ctxWidth = $elm['ctxmaxwidth'];
            }

            $pctValue = $pctMatch[1] ?? null;
            if (\is_numeric($pctValue)) {
                $width = \max(0.0, ($ctxWidth * (float) $pctValue) / 100.0);
            }
        }

        $cols = \max(1, $elm['cols']);
        $tableref = &$hrc['dom'][$key];
        $tableref['cols'] = $cols;
        unset($tableref);

        // Consume pre-computed column widths and spacing stored on the DOM node.
        $colwidths = isset($elm['pendingcolwidths']) ? $elm['pendingcolwidths'] : [];
        $cellspacingh = $this->getHTMLTableCellSpacingH($elm);
        $cellspacingv = $this->getHTMLTableCellSpacingV($elm);
        $cellpadding = isset($elm['pendingcellpadding']) ? $elm['pendingcellpadding'] : 0.0;
        $frame = $elm['pendingframe'] ?? ['T' => 0.0, 'R' => 0.0, 'B' => 0.0, 'L' => 0.0];
        $availableWidth = \max(0.0, $width - ($cellspacingh * \max(0, $cols + 1)) - $frame['L'] - $frame['R']);
        $colwidth = $availableWidth / $cols;

        if ($colwidths === []) {
            $colwidths = \array_fill(0, $cols, $colwidth);
        }

        // Compute actual table width from column widths, cellspacing gutters and frame.
        $contentWidth = ($cellspacingh * ($cols + 1)) + (float) \array_sum($colwidths) + $frame['L'] + $frame['R'];
        if ($isPercentWidth) {
            // Percentage widths are already resolved against the available box;
            // keep the computed content width to avoid collapsing to tiny values.
            $width = $contentWidth;
        } else {
            $width = \min($width, $contentWidth);
        }

        $this->fitHTMLTableBlockBuffer($hrc, $key, $width);

        // Top of the Table structure element, which includes any caption above the frame.
        $captiontopy = $tpy;
        if (isset($elm['caption-top-html']) && $elm['caption-top-html'] !== '') {
            // Use local copies for caption rendering to prevent corrupting table width.
            // resetHTMLLineCursor called during caption rendering would otherwise modify
            // the table's width via the $tpw reference parameter.
            $captpx = $tpx;
            $captpy = $tpy;
            $captpw = $width;
            $out .= $this->replayHTMLTableCaption($hrc, $elm['caption-top-html'], $key, $captpx, $captpy, $captpw);
            // Only update Y position to move past the caption; preserve original width.
            $tpy = $captpy;
        }

        $tableMinHeight = $this->getHTMLTableMinHeight($hrc['dom'], $elm);

        // Track regionoffset to account for region/page breaks after table creation.
        // When table cells are rendered later, their X positions must account for any
        // RX shifts that occurred after this table was opened (e.g., multi-column layout).
        $tableRegionoffset = $hrc['cellctx']['regionoffset'] ?? 0.0;

        $hrc['tablestack'][] = [
            'originx' => $tpx,
            'originy' => $tpy,
            'captiontopy' => $captiontopy,
            'width' => $width,
            'dir' => \strtolower(\trim($elm['dir'])),
            'cols' => $cols,
            'colwidth' => $colwidth,
            'colwidths' => $colwidths,
            'cellspacingh' => $cellspacingh,
            'cellspacingv' => $cellspacingv,
            'cellpadding' => $cellpadding,
            'collapse' => $elm['border-collapse'] === 'collapse',
            'hascellborders' => false,
            'prevrowbottom' => [],
            'rowtop' => $tpy + $frame['T'] + $cellspacingv,
            'rowheight' => 0.0,
            'minheight' => $tableMinHeight,
            'domkey' => $key,
            'colindex' => 0,
            'cells' => [],
            'occupied' => \array_fill(0, $cols, 0),
            'rowspans' => [],
            'regionoffset' => $tableRegionoffset,
            'borderbuf' => [],
            'frag' => null,
            'bordermodel' => $elm['pendingbordermodel'] ?? 'separate',
            'frame' => $frame,
            'frameoff' => $elm['pendingframeoff'] ?? [],
        ];

        $tpy += $frame['T'] + $cellspacingv;
        $tpw = $width;

        return $out;
    }

    /**
     * Return the trimmed width or height of a table from its style, or else from its
     * presentational attribute, or '' when none is set.
     *
     * @param THTMLAttrib $elm Table node.
     * @param string $prop 'width' or 'height'.
     */
    protected function getHTMLTableRawSize(array $elm, string $prop): string
    {
        $style = $elm['style'][$prop] ?? '';
        if ($style !== '') {
            return \trim($style);
        }

        $attr = $elm['attribute'][$prop] ?? '';
        if ($attr !== '' && \is_string($attr)) {
            return \trim($attr);
        }

        return '';
    }

    /**
     * Return the minimum height of a table: its explicit height, or a percentage of
     * the parent height when larger.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param THTMLAttrib $elm Table node.
     */
    protected function getHTMLTableMinHeight(array $dom, array $elm): float
    {
        $tableMinHeight = $elm['height'] > 0.0 ? $elm['height'] : 0.0;
        $rawTableHeight = $this->getHTMLTableRawSize($elm, 'height');
        $heightPctMatch = [];
        if (
            $rawTableHeight === ''
            || \preg_match('/^([0-9.+\-]+)[\t\n\x0B\f\r ]*%$/', $rawTableHeight, $heightPctMatch) !== 1
        ) {
            return $tableMinHeight;
        }

        $parentKey = $elm['parent'];
        $parentHeight = 0.0;
        $parentNode = $parentKey >= 0 ? $this->getHTMLDOMNode($dom, $parentKey) : null;
        if ($parentNode !== null && $parentNode['height'] > 0.0) {
            $parentHeight = $parentNode['height'];
        }

        $pctValue = $heightPctMatch[1] ?? null;
        if (\is_numeric($pctValue) && $parentHeight > 0.0) {
            $tableMinHeight = \max($tableMinHeight, ($parentHeight * (float) $pctValue) / 100.0);
        }

        return $tableMinHeight;
    }

    /**
     * Limit the width of the block buffer opened by a table to the table width, so
     * the block border and background wrap the table content.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM index of the table.
     * @param float $width Table width.
     */
    protected function fitHTMLTableBlockBuffer(array &$hrc, int $key, float $width): void
    {
        if ($hrc['blockbuf'] === []) {
            return;
        }

        $bidx = \count($hrc['blockbuf']) - 1;
        $blockOpenKey = isset($hrc['blockbuf'][$bidx]['openkey']) ? $hrc['blockbuf'][$bidx]['openkey'] : -1;
        if ($blockOpenKey === $key) {
            $blockWidth = isset($hrc['blockbuf'][$bidx]['bw']) ? $hrc['blockbuf'][$bidx]['bw'] : $width;
            $hrc['blockbuf'][$bidx]['bw'] = \min($blockWidth, $width);
        }
    }

    /**
     * Process HTML opening tag <td>.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     *
     * @return string PDF code.
     * @throws \Throwable
     */
    protected function parseHTMLTagOPENtd(
        array &$hrc,
        int $key,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
    ): string {
        $elm = $this->getHTMLDOMNode($hrc['dom'], $key);
        if ($elm === null) {
            return '';
        }

        unset($tph);

        $tableCount = \count($hrc['tablestack']);
        if ($tableCount === 0) {
            return '';
        }

        $tableidx = $tableCount - 1;
        $tableStack = &$hrc['tablestack'];
        $tableNode = $tableStack[$tableidx] ?? null;
        if (!\is_array($tableNode)) {
            return '';
        }

        $table = $tableNode;

        $colindex = $this->getHTMLTableNextFreeColumn($table);
        $table['colindex'] = $colindex;
        [$colspan, $rowspan] = $this->getHTMLTableCellSpans($elm, \max(1, $table['cols'] - $colindex));

        if ($this->isTaggedMode()) {
            $this->beginHTMLTableCellStructElem($hrc['dom'], $key, $elm, $colspan, $rowspan);
        }

        $cellx = $this->getHTMLTableColX($table, $colindex);
        $cellw = $this->getHTMLTableColSpanWidth($table, $colindex, $colspan);
        $rowtop = $table['rowtop'];
        $cellborder = $hrc['dom'][$table['domkey']]['pendingcellborders'][$key] ?? null;
        $cellbstyles = $this->getHTMLTableCellBorderStyles($hrc, $key);
        if ($table['collapse'] || ($table['bordermodel'] ?? '') === 'legacy') {
            $cellbstyles = $this->applyHTMLTableOuterBorders($cellbstyles, $cellborder['outer'] ?? []);
            $cellbstyles = $this->getHTMLCollapsedCellBorderStyles($table, $cellbstyles, $colindex, $colspan);
        }

        // Apply table cellpadding as default on the sides without CSS padding.
        // The padding below also holds the border inset of the cell content.
        $margin = $elm['margin'];
        $padding = $this->addHTMLEdgeWidths(
            $this->getHTMLTableCellPaddingWithDefault($elm, $table['cellpadding']),
            $cellborder['inset'] ?? null,
        );
        $elm['padding'] = $padding;

        $marginL = $margin['L'] ?? 0.0;
        $marginR = $margin['R'] ?? 0.0;
        $marginT = $margin['T'] ?? 0.0;
        $paddingL = $padding['L'];
        $paddingR = $padding['R'];
        $paddingT = $padding['T'];

        $originx = $cellx + $marginL + $paddingL;
        $originy = $rowtop + $marginT + $paddingT;
        $maxwidth = \max(0.0, $cellw - $marginL - $marginR - $paddingL - $paddingR);

        $this->pushHTMLTableCellContext(
            $hrc,
            $key,
            $elm,
            $table,
            $cellx,
            $cellw,
            $colindex,
            $colspan,
            $rowspan,
            $padding,
            $cellbstyles,
            $cellborder['ext'] ?? null,
        );

        $cellctx = &$hrc['cellctx'];
        $cellCtx = $cellctx;
        $cellctx = \array_merge($cellCtx, [
            'originx' => $originx,
            'originy' => $originy,
            'maxwidth' => $maxwidth,
            'lineoriginx' => $originx,
            'lineadvance' => 0.0,
            'linebottom' => 0.0,
            'lineascent' => 0.0,
            'lineascentnolookahead' => false,
            'linewordspacing' => 0.0,
            'linewrapped' => false,
            'textindentapplied' => false,
            'firstlineinset' => 0.0,
            'pendingblockmarginb' => 0.0,
        ]);

        $tpx = $originx;
        $tpy = $originy;
        $tpw = $maxwidth;

        $table['colindex'] += $colspan;

        if ($rowspan > 1) {
            for ($idx = $colindex; $idx < ($colindex + $colspan); ++$idx) {
                $table['occupied'][$idx] = \max($table['occupied'][$idx] ?? 0, $rowspan);
            }
        }

        $tableStack[$tableidx] = $table;

        return '';
    }

    /**
     * Return the column and row spans of a table cell, with the column span limited
     * to the remaining columns of the row.
     *
     * @param THTMLAttrib $elm Cell node.
     * @param int $remaining Number of columns from the cell to the end of the row.
     *
     * @return array{0: int, 1: int}
     */
    protected function getHTMLTableCellSpans(array $elm, int $remaining): array
    {
        $colspan = 1;
        $rowspan = 1;
        if (
            isset($elm['attribute']['colspan'])
            && $elm['attribute']['colspan'] !== ''
            && \is_numeric($elm['attribute']['colspan'])
        ) {
            $colspan = (int) $elm['attribute']['colspan'];
        }
        if (
            isset($elm['attribute']['rowspan'])
            && \is_numeric($elm['attribute']['rowspan'])
            && $elm['attribute']['rowspan'] > 0
        ) {
            $rowspan = (int) $elm['attribute']['rowspan'];
        }

        return [\max(1, \min($remaining, $colspan)), \max(1, $rowspan)];
    }

    /**
     * Begin the PDF/UA structure element of a table cell, with its header scope,
     * spans and header associations.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param int $key DOM array key.
     * @param THTMLAttrib $elm Cell node.
     * @param int $colspan Column span.
     * @param int $rowspan Row span.
     */
    protected function beginHTMLTableCellStructElem(array $dom, int $key, array $elm, int $colspan, int $rowspan): void
    {
        $role = $elm['value'] === 'th' ? 'TH' : 'TD';
        $attr = [];
        if ($role === 'TH') {
            // Honor an explicit scope; header cells default to column scope.
            $attr = ['O' => 'Table', 'Scope' => $this->getHTMLCellScope($elm)];
        }

        // Record the cell spans on the structure element so assistive technology can
        // reconstruct the table grid. The owner (/O /Table) is required for the span
        // attributes; the serialiser writes ColSpan/RowSpan as integers.
        if ($colspan > 1) {
            $attr['O'] = 'Table';
            $attr['ColSpan'] = (string) $colspan;
        }

        if ($rowspan > 1) {
            $attr['O'] = 'Table';
            $attr['RowSpan'] = (string) $rowspan;
        }

        // Pass through explicit header-association markup so complex tables can label
        // header cells with an id and point data cells at them. The struct-tree
        // serialiser promotes these to the StructElem /ID and /Headers entries.
        $cellId = $this->getHTMLNodeStringAttr($elm, 'id');
        if ($cellId !== '') {
            $attr['ID'] = $cellId;
        }

        $cellHeaders = $this->getHTMLNodeStringAttr($elm, 'headers');
        if ($cellHeaders !== '') {
            $attr['Headers'] = $cellHeaders;
        }

        // Keep the cell in the structure tree even when empty so the row preserves
        // its full column count and the table matrix stays regular.
        $this->beginStructElem(
            $role,
            $this->page->getPageId(),
            null,
            $attr,
            true,
            $this->getHTMLStructLang($dom, $key),
        );
    }

    /**
     * Return the border styles of a cell in a collapsed table, and merge its left
     * edge into the right edge of the adjacent preceding cells.
     *
     * @param THTMLTableState $table Active table state.
     * @param array<int|string, BorderStyle> $rawStyles Cell border styles.
     * @param int $colindex Cell column index.
     * @param int $colspan Column span.
     *
     * @return array<int|string, BorderStyle>
     */
    protected function getHTMLCollapsedCellBorderStyles(
        array &$table,
        array $rawStyles,
        int $colindex,
        int $colspan,
    ): array {
        $cellbstyles = $this->getHTMLCollapsedTableCellBorderStyles($rawStyles, true, true);
        $keepTop = $table['rowtop'] <= ($table['originy'] + self::WIDTH_TOLERANCE);
        if (!$keepTop && isset($cellbstyles[0])) {
            $keepTop = $this->keepHTMLCollapsedCellTopBorder($table, $cellbstyles[0], $colindex, $colspan);
        }

        if (!$keepTop) {
            unset($cellbstyles[0]);
        }
        if ($colindex > 0) {
            $this->shareHTMLCollapsedCellLeftBorder($table, $cellbstyles[3] ?? null, $colindex);
            // Shared vertical edge is drawn only once by the leading cell.
            unset($cellbstyles[3]);
        }

        return $cellbstyles;
    }

    /**
     * Return true when the top border of a collapsed table cell is drawn: a spanned
     * column has no bottom border in the previous row, or the top border wins over
     * all of them.
     *
     * @param THTMLTableState $table Active table state.
     * @param BorderStyle $curTop Top border of the cell.
     * @param int $colindex Cell column index.
     * @param int $colspan Column span.
     */
    protected function keepHTMLCollapsedCellTopBorder(array $table, array $curTop, int $colindex, int $colspan): bool
    {
        $hasUncoveredTop = false;
        $curTopWinsCovered = true;
        for ($idx = $colindex; $idx < ($colindex + $colspan); ++$idx) {
            $prevBottom = $table['prevrowbottom'][$idx] ?? null;
            if ($prevBottom === null) {
                $hasUncoveredTop = true;
                continue;
            }

            if ($this->getHTMLCollapsedPreferredBorderStyle($prevBottom, $curTop) === $prevBottom) {
                $curTopWinsCovered = false;
            }
        }

        return $hasUncoveredTop || $curTopWinsCovered;
    }

    /**
     * Merge the left border of a collapsed table cell into the right border of the
     * preceding cell and of the rowspan cell that end at its column.
     *
     * @param THTMLTableState $table Active table state.
     * @param ?BorderStyle $leftStyle Left border of the cell.
     * @param int $colindex Cell column index.
     */
    protected function shareHTMLCollapsedCellLeftBorder(array &$table, ?array $leftStyle, int $colindex): void
    {
        $previdx = \count($table['cells']) - 1;
        $prevcell = $table['cells'][$previdx] ?? null;
        if ($prevcell !== null && ($prevcell['colindex'] + $prevcell['colspan']) === $colindex) {
            $sharedStyle = $this->getHTMLCollapsedSharedEdgeStyle(
                $leftStyle,
                $prevcell['bstyles'][1] ?? null,
                $table['dir'],
            );
            if ($sharedStyle !== null) {
                $table['cells'][$previdx]['bstyles'][1] = $sharedStyle;
            }
        }

        foreach ($table['rowspans'] as $spanidx => $rowspanCell) {
            if (($rowspanCell['colindex'] + $rowspanCell['colspan']) !== $colindex) {
                continue;
            }

            $sharedStyle = $this->getHTMLCollapsedSharedEdgeStyle(
                $leftStyle,
                $rowspanCell['bstyles'][1] ?? null,
                $table['dir'],
            );
            if ($sharedStyle !== null) {
                $table['rowspans'][$spanidx]['bstyles'][1] = $sharedStyle;
            }
            break;
        }
    }

    /**
     * Return the collapsed border style of a vertical edge shared by two cells, or
     * null when neither cell has a border on it.
     *
     * @param ?BorderStyle $leftStyle Left border of the following cell.
     * @param ?BorderStyle $rightStyle Right border of the preceding cell.
     * @param string $dir Table direction.
     *
     * @return ?BorderStyle
     */
    protected function getHTMLCollapsedSharedEdgeStyle(?array $leftStyle, ?array $rightStyle, string $dir): ?array
    {
        if ($rightStyle === null) {
            return $leftStyle;
        }

        if ($leftStyle === null) {
            return $rightStyle;
        }

        return $this->getHTMLCollapsedPreferredVerticalBorderStyle($rightStyle, $leftStyle, $dir);
    }

    /**
     * Save the current cell context and push the context of a table cell on the cell
     * context stack.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     * @param THTMLAttrib $elm Cell node.
     * @param THTMLTableState $table Active table state.
     * @param float $cellx Cell abscissa.
     * @param float $cellw Cell width.
     * @param int $colindex Cell column index.
     * @param int $colspan Column span.
     * @param int $rowspan Row span.
     * @param array{'T': float, 'R': float, 'B': float, 'L': float} $padding Cell padding and border inset.
     * @param array<int|string, BorderStyle> $bstyles Cell border styles.
     * @param ?THTMLEdgeWidths $bordext Outset of the painted cell borders.
     */
    protected function pushHTMLTableCellContext(
        array &$hrc,
        int $key,
        array $elm,
        array $table,
        float $cellx,
        float $cellw,
        int $colindex,
        int $colspan,
        int $rowspan,
        array $padding,
        array $bstyles,
        ?array $bordext = null,
    ): void {
        $prevCellCtx = $hrc['cellctx'];
        $bcellctx = &$hrc['bcellctx'];
        $bcellctx[] = [
            'originx' => $prevCellCtx['originx'],
            'originy' => $prevCellCtx['originy'],
            'maxwidth' => $prevCellCtx['maxwidth'],
            'maxheight' => $prevCellCtx['maxheight'],
            'lineadvance' => $prevCellCtx['lineadvance'],
            'linebottom' => $prevCellCtx['linebottom'],
            'lineascent' => $prevCellCtx['lineascent'],
            'linewordspacing' => $prevCellCtx['linewordspacing'],
            'linewrapped' => $prevCellCtx['linewrapped'],
            'rowtop' => $table['rowtop'],
            'cellx' => $cellx,
            'cellw' => $cellw,
            'colindex' => $colindex,
            'colspan' => $colspan,
            'padding' => $padding,
            'margin' => $elm['margin'],
            'bstyles' => $bstyles,
            'fillstyle' => $this->getHTMLTableCellFillStyle($hrc, $key),
            'rowspan' => $rowspan,
            'minheight' => $elm['height'] > 0 ? $elm['height'] : 0.0,
            'valign' => \strtolower(\trim($elm['valign'])),
            'buffer' => '',
            'mark' => $this->getHTMLCaptureMark(),
        ];
        if ($bordext !== null && $bordext !== ['T' => 0.0, 'R' => 0.0, 'B' => 0.0, 'L' => 0.0]) {
            $bcellctx[\array_key_last($bcellctx)]['bordext'] = $bordext;
        }

        $radius = $elm['border-radius'] ?? null;
        if ($radius !== null && !$table['collapse']) {
            $bcellctx[\array_key_last($bcellctx)]['radius'] = $radius;
        }

        if (($table['frag'] ?? null) !== null) {
            // A cell of a row split over the pages keeps one buffer per part of the row.
            $lastcell = \array_key_last($bcellctx);
            $bcellctx[$lastcell]['frag'] = true;
            $bcellctx[$lastcell]['segindex'] = 0;
            $bcellctx[$lastcell]['segbuffers'] = [];
        }
    }

    /**
     * Process HTML opening tag <textarea>.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     *
     * @return string PDF code.
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws PdfException
     * @throws \Throwable
     */
    protected function parseHTMLTagOPENtextarea(
        array &$hrc,
        int $key,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
    ): string {
        $elm = $this->getHTMLDOMNode($hrc['dom'], $key);
        if ($elm === null) {
            return '';
        }
        unset($tph);
        $attr = $elm['attribute'];
        $name = isset($attr['name']) && \is_string($attr['name'])
            ? $attr['name']
            : 'textarea_' . \count($this->tagvspaces);
        $value = isset($attr['value']) && \is_string($attr['value']) ? $attr['value'] : '';
        $fieldlabel = $this->getHTMLLabelTextForControl($hrc, $key);
        $fieldelm = $elm;
        $fieldjsp = $this->getHTMLFormFieldJSProperties($attr, 'textarea', $fieldelm);
        $lineheight = $this->getHTMLLineAdvance($hrc, $key);
        $rows = $this->getHTMLTextareaRows($attr);
        $maxwidth = $tpw > 0 ? $tpw : $hrc['cellctx']['maxwidth'];
        $explicitwidth = $this->getHTMLElementExplicitWidth($elm, $maxwidth);
        $fieldwidth = $explicitwidth > 0 ? $explicitwidth : $maxwidth;
        $hasCols = $explicitwidth <= 0 && isset($attr['cols']) && \is_numeric($attr['cols']);
        if ($hasCols) {
            // Use the current font metrics to map HTML cols to a character-based field width.
            $cols = \max(1, (int) $attr['cols']);
            $fieldwidth = $this->getStringWidth(\str_repeat('0', $cols));
            if ($maxwidth > 0 && $fieldwidth > $maxwidth) {
                $fieldwidth = $maxwidth;
            }
        }
        $fieldheight = $lineheight * $rows;

        $fieldtop = $tpy + $this->getHTMLBaselineOffset($hrc, $key);
        $fieldy = $fieldtop;
        if ($fieldheight > ($lineheight + self::WIDTH_TOLERANCE)) {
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

            // Inline textarea baseline sits on the control's bottom edge in browsers.
            // Clamp to line top to avoid upward overlap in conservative PDF flow.
            $targetY = $fieldtop + $lineascent - $fieldheight;
            $fieldy = \max($fieldtop, $targetY);
        }

        $opt = ['subtype' => 'Widget', 'v' => $value];
        if ($fieldlabel !== '') {
            $opt['tu'] = $fieldlabel;
        }
        $jsp = \array_merge($fieldjsp, ['multiline' => 'true']);
        $objid = $this->addFFText($name, $tpx, $fieldy, $fieldwidth, $fieldheight, $opt, $jsp);
        $this->page->addAnnotRef($objid, $this->page->getPageID());
        $this->updateHTMLInlineControlMetrics($hrc, $fieldtop, $lineheight, $fieldy + $fieldheight);
        $tpx += $fieldwidth;

        if ($hrc['cellctx']['maxwidth'] > 0) {
            $tpw = \max(0.0, $hrc['cellctx']['maxwidth'] - $tpx + $hrc['cellctx']['originx']);
        }

        return '';
    }

    /**
     * Process HTML opening tag <th>.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     *
     * @return string PDF code.
     * @throws \Throwable
     */
    protected function parseHTMLTagOPENth(
        array &$hrc,
        int $key,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
    ): string {
        if (!\is_array($hrc['dom'][$key] ?? null)) {
            return '';
        }

        $elm = &$hrc['dom'][$key];

        $hasTextAlignOverride =
            isset($elm['style']['text-align']) && $elm['style']['text-align'] !== ''
            || isset($elm['attribute']['align']) && $elm['attribute']['align'] !== '';
        if (!$hasTextAlignOverride) {
            $elm['align'] = 'C';
        }

        $hasWeightOverride =
            isset($elm['style']['font-weight']) && $elm['style']['font-weight'] !== ''
            || isset($elm['style']['font']) && $elm['style']['font'] !== '';
        $fontstyle = $elm['fontstyle'] ?? '';
        if (!$hasWeightOverride && !\str_contains($fontstyle, 'B')) {
            $elm['fontstyle'] = $fontstyle . 'B';
        }

        return $this->parseHTMLTagOPENtd($hrc, $key, $tpx, $tpy, $tpw, $tph);
    }

    /**
     * Process HTML opening tag <tr>.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     *
     * @return string PDF code.
     * @throws \Throwable
     */
    protected function parseHTMLTagOPENtr(
        array &$hrc,
        int $key,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
    ): string {
        unset($key, $tph);

        $tableCount = \count($hrc['tablestack']);
        if ($tableCount === 0) {
            return '';
        }

        $tableidx = $tableCount - 1;
        $tableStack = &$hrc['tablestack'];
        $tableNode = $tableStack[$tableidx] ?? null;
        if (!\is_array($tableNode)) {
            return '';
        }

        if ($this->isTaggedMode()) {
            $this->beginStructElem('TR', $this->page->getPageId());
        }

        $table = $tableNode;
        $table['rowtop'] = $tpy;
        $table['rowheight'] = 0.0;
        $table['colindex'] = 0;
        $table['cells'] = [];
        $tableStack[$tableidx] = $table;
        $tableOriginX = $table['originx'];
        $tableWidth = $table['width'];
        $this->resetHTMLTableCursor($hrc, $tpx, $tpw, [
            'originx' => $tableOriginX,
            'width' => $tableWidth,
        ]);

        return '';
    }

    /**
     * Process HTML opening tag <ul>.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param float  $tph Height.
     *
     * @return string PDF code.
     * @throws \Throwable
     */
    protected function parseHTMLTagOPENul(
        array &$hrc,
        int $key,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
    ): string {
        unset($tph);
        return $this->openHTMLListBlock($hrc, $key, $tpx, $tpy, $tpw, false);
    }

    /**
     * Open an ordered or unordered HTML list block.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key DOM array key.
     * @param float  $tpx Abscissa of upper-left corner.
     * @param float  $tpy Ordinate of upper-left corner.
     * @param float  $tpw Width.
     * @param bool   $ordered True for an ordered list.
     *
     * @return string PDF code.
     * @throws \Throwable
     */
    protected function openHTMLListBlock(
        array &$hrc,
        int $key,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        bool $ordered,
    ): string {
        $currentElm = $this->getHTMLDOMNode($hrc['dom'], $key);
        if ($currentElm === null) {
            return '';
        }

        $parentKey = $currentElm['parent'];
        $parentElm = $parentKey >= 0 ? $this->getHTMLDOMNode($hrc['dom'], $parentKey) : null;

        $parentIsLi = $parentElm !== null && $parentElm['value'] === 'li';
        $inheritsListStyle =
            isset($currentElm['style']['list-style'])
            && \strtolower(\trim($currentElm['style']['list-style'])) === 'inherit';
        $inheritsLStyType =
            isset($currentElm['style']['list-style-type'])
            && \strtolower(\trim($currentElm['style']['list-style-type'])) === 'inherit';
        $lineAdvanceCtx = $hrc['cellctx']['lineadvance'];
        if (
            $parentIsLi
            && ($inheritsListStyle || $inheritsLStyType)
            && ($tpx > ($hrc['cellctx']['originx'] + self::WIDTH_TOLERANCE) || $lineAdvanceCtx > self::WIDTH_TOLERANCE)
        ) {
            $baseOriginX = $hrc['cellctx']['originx'];
            // The nested list starts at the list-item text column, not at the inline
            // cursor: text already rendered on the current line must not shift it.
            $lineStartX = $hrc['cellctx']['lineoriginx'];
            $this->moveHTMLToNextLine($hrc, $key, $tpx, $tpy, $tpw);
            // Nested lists inside <li> should continue from the current list-item
            // text column (browser-like), not from the parent list block origin.
            if ($lineStartX > ($baseOriginX + self::WIDTH_TOLERANCE)) {
                $delta = $lineStartX - $baseOriginX;
                $hrc['cellctx']['originx'] = $lineStartX;
                $hrc['cellctx']['maxwidth'] = \max(0.0, $hrc['cellctx']['maxwidth'] - $delta);
                $tpx = $lineStartX;
                if ($hrc['cellctx']['maxwidth'] > 0) {
                    $tpw = \max(0.0, $hrc['cellctx']['maxwidth'] - ($tpx - $hrc['cellctx']['originx']));
                }
            }
        }

        $out = $this->openHTMLBlock($hrc, $key, $tpx, $tpy, $tpw);
        $this->pushHTMLList($hrc, $key, $ordered);

        return $out;
    }
}
