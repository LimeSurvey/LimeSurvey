<?php

declare(strict_types=1);

/**
 * Estimate.php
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
 * Com\Tecnick\Pdf\HTML\Estimate
 *
 * HTML cell context and content height estimates.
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
 * @phpstan-import-type THTMLAttrib from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLRenderContext from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLEstimateLine from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLTableCellBorder from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type TCellDef from \Com\Tecnick\Pdf\Base
 */
trait Estimate
{
    /**
     * Initialize the temporary HTML cell rendering context.
     *
     * @param THTMLRenderContext $hrc HTML render context
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function initHTMLCellContext(array &$hrc, float $posx, float $posy, float $width, float $height): void
    {
        $basefont = $this->getHTMLBaseFontName();
        $this->setHTMLCellContext($hrc, $posx, $posy, $width, $height, $basefont);
    }

    /**
     * Set the HTML cell context and reset the per-cell stacks and caches.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param float  $posx     Abscissa of the cell origin.
     * @param float  $posy     Ordinate of the cell origin.
     * @param float  $width    Maximum cell width.
     * @param float  $height   Maximum cell height.
     * @param string $basefont Base font name.
     */
    protected function setHTMLCellContext(
        array &$hrc,
        float $posx,
        float $posy,
        float $width,
        float $height,
        string $basefont,
    ): void {
        $cellctx = [
            'originx' => $posx,
            'originy' => $posy,
            'lineoriginx' => $posx,
            'maxwidth' => $width,
            'maxheight' => $height,
            'floatrowleftw' => 0.0,
            'floatrowrightw' => 0.0,
            'floatrowtop' => 0.0,
            'floatrowbottom' => 0.0,
            'lineadvance' => 0.0,
            'linebottom' => 0.0,
            'lineascent' => 0.0,
            'lineascentnolookahead' => false,
            'linewordspacing' => 0.0,
            'linewrapped' => false,
            'textindentapplied' => false,
            'firstlineinset' => 0.0,
            'pendingblockmarginb' => 0.0,
            'activepage' => 'auto',
            'regionoffset' => 0.0,
            'basefont' => $basefont,
        ];
        $hrc['cellctx'] = $cellctx;
        $hrc['fontcache'] = [];
        $hrc['liststack'] = [];
        $hrc['listack'] = [];
        $hrc['tablestack'] = [];
        $hrc['bcellctx'] = [];
        $hrc['blockbuf'] = [];
        $hrc['linkstack'] = [];
        $hrc['prelevel'] = 0;
    }

    /**
     * Reset the temporary HTML cell rendering context.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     */
    protected function clearHTMLCellContext(array &$hrc): void
    {
        $this->setHTMLCellContext($hrc, 0.0, 0.0, 0.0, 0.0, 'helvetica');
    }

    /**
     * Estimate the total rendered height for rows inside a table-header fragment,
     * with the font of the table node.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $tablekey DOM key of the table node, or -1 to keep the active font.
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws PdfException
     * @throws \Throwable
     */
    protected function estimateHTMLTableHeadHeight(array &$hrc, string $thead, int $tablekey = -1): float
    {
        if ($thead === '') {
            return 0.0;
        }

        $callerfont = $this->captureHTMLCallerFontState();
        $this->selectHTMLTableFont($hrc, $tablekey);

        // The result depends on the font selected for the table, the base font and
        // the direction, which are all part of the key.
        $curfont = $this->font->getCurrentFont();
        $cachekey =
            $curfont['key']
            . '|'
            . $curfont['fakestyle']
            . '|'
            . $curfont['size']
            . '|'
            . $curfont['stretching']
            . '|'
            . $curfont['spacing']
            . '|'
            . $hrc['cellctx']['basefont']
            . '|'
            . (int) $this->rtl
            . '|'
            . $thead;
        if (isset($hrc['theadheightcache'][$cachekey])) {
            $height = $hrc['theadheightcache'][$cachekey];
        } else {
            $height = $this->measureHTMLTableHeadHeight($hrc, $thead);
            $hrc['theadheightcache'][$cachekey] = $height;
        }

        $this->restoreHTMLCallerFontState($callerfont);

        return $height;
    }

    /**
     * Measure the total rendered height for rows inside a table-header fragment,
     * with the active font.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws PdfException
     * @throws \Throwable
     */
    protected function measureHTMLTableHeadHeight(array &$hrc, string $thead): float
    {
        $dom = $this->getHTMLDOM($thead);
        $height = 0.0;
        $rowheight = 0.0;
        $inrow = false;
        $rowcount = 0;

        // Resolve the table-level cellpadding/cellspacing defaults applied at
        // render time by parseHTMLTagOPENtable / parseHTMLTagOPENtd: the
        // standalone thead DOM does not run those handlers.
        $tablecellpadding = 0.0;
        $tablecellspacingv = 0.0;
        $tableborders = ['frame' => ['T' => 0.0, 'R' => 0.0, 'B' => 0.0, 'L' => 0.0], 'cells' => []];
        foreach ($dom as $tkey => $tnode) {
            if (
                !$tnode['tag']
                || !$tnode['opening']
                || $tnode['value'] === ''
                || $tnode['value'] !== 'table' && $tnode['value'] !== 'tablehead'
            ) {
                continue;
            }
            $elm = $this->getHTMLDOMNode($dom, $tkey);
            if ($elm === null) {
                continue;
            }
            $attr = $elm['attribute'];
            if (isset($attr['cellpadding']) && \is_numeric($attr['cellpadding']) && $attr['cellpadding'] > 0) {
                $tablecellpadding = $this->toUnit($this->getUnitValuePoints($attr['cellpadding']));
            }
            $tablecellspacingh = 0.0;
            if (isset($attr['cellspacing']) && \is_numeric($attr['cellspacing']) && $attr['cellspacing'] > 0) {
                $tablecellspacingv = $this->toUnit($this->getUnitValuePoints($attr['cellspacing']));
                $tablecellspacingh = $tablecellspacingv;
            } elseif (isset($elm['border-spacing'])) {
                $tablecellspacingv = $elm['border-spacing']['V'];
                $tablecellspacingh = $elm['border-spacing']['H'];
            }
            if ($elm['border-collapse'] === 'collapse') {
                $tablecellspacingv = 0.0;
            }
            $elm['pendingcellspacingh'] = $tablecellspacingh;
            $elm['pendingcellspacingv'] = $tablecellspacingv;
            $grid = $this->getHTMLTableGrid($dom, $tkey);
            $tableborders = $this->getHTMLTableBorderLayout(
                $dom,
                $tkey,
                $elm,
                $this->getHTMLTableBorderModel($elm),
                $grid['cells'],
                \max(1, $grid['cols']),
            );
            break;
        }

        $savedDom = $hrc['dom'];
        $savedAncestorCache = $hrc['ancestorcache'] ?? [];
        $savedLabelForCache = $hrc['labelforcache'] ?? null;
        $savedIdCache = $hrc['idcache'] ?? null;
        $hrc['dom'] = $dom;
        $hrc['ancestorcache'] = [];
        $savedInheritCache = $hrc['inheritcache'] ?? [];
        $hrc['inheritcache'] = [];
        unset($hrc['labelforcache'], $hrc['idcache']);

        foreach (\array_keys($dom) as $key) {
            $elm = $this->getHTMLDOMNode($dom, $key);
            if ($elm === null || !$elm['tag'] || $elm['value'] === '') {
                continue;
            }

            if ($elm['opening'] && $elm['value'] === 'tr') {
                $inrow = true;
                $rowheight = 0.0;
                continue;
            }

            if ($inrow && $elm['opening'] && ($elm['value'] === 'td' || $elm['value'] === 'th')) {
                $padding = $this->addHTMLEdgeWidths(
                    $this->getHTMLTableCellPaddingWithDefault($elm, $tablecellpadding),
                    $tableborders['cells'][$key]['inset'] ?? null,
                );
                $padT = $padding['T'];
                $padB = $padding['B'];
                $elmMargin = $elm['margin'];
                $cellh =
                    $this->getHTMLLineAdvance($hrc, $key)
                    + $padT
                    + $padB
                    + ($elmMargin['T'] ?? 0.0)
                    + ($elmMargin['B'] ?? 0.0);
                if ($elm['height'] > 0) {
                    $cellh = \max($cellh, $elm['height']);
                }
                $rowheight = \max($rowheight, $cellh);
                continue;
            }

            if (!$elm['opening'] && $elm['value'] === 'tr' && $inrow) {
                if ($rowheight <= 0.0) {
                    $curfont = $this->font->getCurrentFont();
                    $fontHeight = $curfont['height'];
                    $rowheight = $this->toUnit($fontHeight);
                }
                // Each closed row advances the cursor by rowheight + cellspacing
                // (parseHTMLTagCLOSEtr); the table opening also advances by one
                // cellspacing (parseHTMLTagOPENtable).
                $height += $rowheight + $tablecellspacingv;
                if ($rowcount === 0) {
                    $height += $tablecellspacingv + $tableborders['frame']['T'] + $tableborders['frame']['B'];
                }
                ++$rowcount;
                $rowheight = 0.0;
                $inrow = false;
            }
        }

        $hrc['dom'] = $savedDom;
        $hrc['ancestorcache'] = $savedAncestorCache;
        $hrc['inheritcache'] = $savedInheritCache;
        unset($hrc['labelforcache'], $hrc['idcache']);
        if ($savedLabelForCache !== null) {
            $hrc['labelforcache'] = $savedLabelForCache;
        }
        if ($savedIdCache !== null) {
            $hrc['idcache'] = $savedIdCache;
        }

        return $height;
    }

    /**
     * Replay stored table-header HTML at the current row position, with the font of
     * the table node.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $tablekey DOM key of the table node, or -1 to keep the active font.
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws PdfException
     * @throws \Throwable
     */
    protected function replayHTMLTableHead(
        array &$hrc,
        string $thead,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
        int $tablekey = -1,
    ): string {
        if ($thead === '') {
            return '';
        }

        // The header rows inherit the font of their table, not the font left active
        // by the last rendered row.
        $callerfont = $this->captureHTMLCallerFontState();
        $this->selectHTMLTableFont($hrc, $tablekey);
        $theadh = $this->measureHTMLCellRenderedHeight($thead, $tpx, $tpy, $tpw, $tph);

        // The header is replayed at the top of each continuation page and is already
        // present once in the structure tree. Tagging is suspended during the replay
        // and the replayed header is emitted as an Artifact.
        $savedPdfuaMode = $this->suspendPdfUaTagging();
        try {
            $rendered = $this->getHTMLCell($thead, $tpx, $tpy, $tpw, $tph);
        } finally {
            $this->resumePdfUaTagging($savedPdfuaMode);
            $this->restoreHTMLCallerFontState($callerfont);
        }

        $out = $this->tagPdfUaArtifactContent($rendered);
        if ($theadh > 0.0) {
            $tpy += $theadh;
            $this->resetHTMLLineCursor($hrc, $tpx, $tpw);
        }

        return $out;
    }

    /**
     * Create a fresh HTML render context bound to the given DOM.
     *
     * @param array<int, THTMLDOMNode> $dom HTML DOM array.
     *
     * @return THTMLRenderContext
     */
    protected function newHTMLRenderContext(array $dom): array
    {
        /** @var THTMLRenderContext $hrc */
        $hrc = [
            'cellctx' => [
                'originx' => 0.0,
                'originy' => 0.0,
                'maxwidth' => 0.0,
                'maxheight' => 0.0,
                'basefont' => '',
            ],
            'fontcache' => [],
            'liststack' => [],
            'tablestack' => [],
            'bcellctx' => [],
            'blockbuf' => [],
            'linkstack' => [],
            'listack' => [],
            'prelevel' => 0,
            'quotelevel' => 0,
            'dom' => [],
        ];
        // Assigned after the literal to keep the THTMLRenderContext coercion
        // above: the seed omits the keys initHTMLCellContext() fills in.
        $hrc['dom'] = $dom;

        return $hrc;
    }

    /**
     * Compute the content-box geometry of an HTML cell in user units.
     *
     * Resolves the effective cell width (falling back to the maximum
     * available width at the given abscissa when not positive) and converts
     * the cell context margins and paddings (in internal points) into the
     * offsets that locate and size the content area.
     *
     * @param float    $posx    Abscissa of the cell upper-left corner.
     * @param float    $posy    Ordinate of the cell upper-left corner.
     * @param float    $width   Cell width (not positive = maximum available width).
     * @param float    $height  Cell height (not positive = automatic).
     * @param TCellDef $cellctx Cell parameters for padding, margin etc.
     *
     * @throws \Com\Tecnick\Pdf\Page\Exception
     *
     * @return array{
     *     'cellwidth': float,
     *     'offseth': float,
     *     'contentx': float,
     *     'contenty': float,
     *     'contentw': float,
     *     'contenth': float,
     * } Effective cell width, vertical margin+padding extent and content
     *   area origin and size, all in user units.
     */
    protected function getHTMLCellContentBox(
        float $posx,
        float $posy,
        float $width,
        float $height,
        array $cellctx,
    ): array {
        $cellwidth = $width;
        if ($cellwidth <= 0.0) {
            $cellwidth = $this->toUnit($this->cellMaxWidth($this->toPoints($posx), $cellctx));
        }

        $offsetx = $this->toUnit($cellctx['margin']['L'] + $cellctx['padding']['L']);
        $offsety = $this->toUnit($cellctx['margin']['T'] + $cellctx['padding']['T']);
        $offsetw = $this->toUnit(
            $cellctx['margin']['L'] + $cellctx['margin']['R'] + $cellctx['padding']['L'] + $cellctx['padding']['R'],
        );
        $offseth = $this->toUnit(
            $cellctx['margin']['T'] + $cellctx['margin']['B'] + $cellctx['padding']['T'] + $cellctx['padding']['B'],
        );

        return [
            'cellwidth' => $cellwidth,
            'offseth' => $offseth,
            'contentx' => $posx + $offsetx,
            'contenty' => $posy + $offsety,
            'contentw' => \max(0.0, $cellwidth - $offsetw),
            'contenth' => $height > 0 ? \max(0.0, $height - $offseth) : 0.0,
        ];
    }

    /**
     * Measure the actual rendered height consumed by an HTML cell fragment.
     *
     * Follows the getHTMLCell() rendering flow and discards the output, so
     * callers can advance cursors by the real rendered height.
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws PdfException
     * @throws \Throwable
     *
     * @param array<string, mixed>|null $cell
     * @param array<int|string, array<array-key, array<array-key, int>|float|int|string>|float|string> $styles
     */
    protected function measureHTMLCellRenderedHeight(
        string $html,
        float $posx = 0,
        float $posy = 0,
        float $width = 0,
        float $height = 0,
        ?array $cell = null,
        array $styles = [],
    ): float {
        $callerfont = $this->captureHTMLCallerFontState();

        $dom = $this->getHTMLDOM($html);

        $hrc = $this->newHTMLRenderContext($dom);

        $styles = $this->normalizeCellSideStyles($styles);
        /** @var TCellDef|null $cellForPadding */
        $cellForPadding = $cell;
        $cellctx = $this->adjustMinCellPadding($styles, $cellForPadding);

        $cbox = $this->getHTMLCellContentBox($posx, $posy, $width, $height, $cellctx);
        $contentx = $cbox['contentx'];
        $contenty = $cbox['contenty'];
        $contentw = $cbox['contentw'];
        $contenth = $cbox['contenth'];

        $tpx = $contentx;
        $tpy = $contenty;
        $tpw = $contentw;
        $tph = $contenth;

        $this->initHTMLCellContext($hrc, $contentx, $contenty, $contentw, $contenth);
        // Measurement renders into a discarded buffer: PDF/UA tagging is suspended
        // so this pass adds no structure elements and does not advance the MCID
        // counter.
        $savedPdfuaMode = $this->suspendPdfUaTagging();
        $savedSinglePage = $this->htmlSinglePage;
        $this->htmlSinglePage = true;
        ++$this->htmlDiscardDepth;
        try {
            $this->renderHTMLCellFragments($hrc, $tpx, $tpy, $tpw, $tph, static function (string $fragment): void {
                unset($fragment);
            });
        } finally {
            --$this->htmlDiscardDepth;
            $this->htmlSinglePage = $savedSinglePage;
            $this->resumePdfUaTagging($savedPdfuaMode);
        }

        $this->clearHTMLCellContext($hrc);
        $this->restoreHTMLCallerFontState($callerfont);

        return \max(0.0, $tpy - $contenty);
    }

    /**
     * Inject explicit COL widths into a serialized table-header fragment so
     * replayed headers on continuation pages use the same column geometry
     * computed for the original table.
     *
     * The table tag of the fragment is marked with data-tcpdf-headreplay: its COL
     * widths are used as they are (see getHTMLTableReplayColWidths()) and its margins
     * and padding are dropped (see parseHTMLAttributesHeadReplay()), as the fragment is
     * drawn at the content edge of the table it repeats.
     *
     * @param array<int, float> $colwidths
     */
    protected function injectHTMLTableHeadColWidths(string $thead, array $colwidths): string
    {
        if ($thead === '' || $colwidths === []) {
            return $thead;
        }

        if (\str_contains($thead, 'data-tcpdf-colwidths="1"')) {
            return $thead;
        }

        $tablePos = \strpos($thead, '<table');
        if ($tablePos === false) {
            return $thead;
        }

        $tagEnd = \strpos($thead, '>', $tablePos);
        if ($tagEnd === false) {
            return $thead;
        }

        // Serialize widths in points: the values are re-parsed with the CSS unit
        // ratios (e.g. 1px = 0.75pt), which can differ from the document unit ratio.
        $colgroup = '<colgroup data-tcpdf-colwidths="1">';
        foreach ($colwidths as $width) {
            if ($width <= 0.0) {
                continue;
            }

            $colgroup .= \sprintf('<col style="width:%.6Fpt;" />', $this->toPoints($width));
        }

        $colgroup .= '</colgroup>';

        return (
            \substr($thead, 0, $tablePos + 6)
            . ' data-tcpdf-headreplay="1"'
            . \substr($thead, $tablePos + 6, $tagEnd + 1 - ($tablePos + 6))
            . $colgroup
            . \substr($thead, $tagEnd + 1)
        );
    }

    /**
     * Estimate rendered height for a deferred table-caption fragment, with the font
     * of its table.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $tablekey DOM key of the table node.
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Throwable
     */
    protected function estimateHTMLTableCaptionHeight(array &$hrc, string $caption, int $tablekey): float
    {
        if ($caption === '') {
            return 0.0;
        }

        $callerfont = $this->captureHTMLCallerFontState();
        $this->selectHTMLTableCaptionFont($hrc, $tablekey, $callerfont['family'], $callerfont['size']);
        $dom = $this->getHTMLDOM($caption);
        $savedDom = $hrc['dom'];
        $savedAncestorCache = $hrc['ancestorcache'] ?? [];
        $savedLabelForCache = $hrc['labelforcache'] ?? null;
        $savedIdCache = $hrc['idcache'] ?? null;
        $hrc['dom'] = $dom;
        $hrc['ancestorcache'] = [];
        $savedInheritCache = $hrc['inheritcache'] ?? [];
        $hrc['inheritcache'] = [];
        unset($hrc['labelforcache'], $hrc['idcache']);

        $height = 0.0;
        foreach (\array_keys($dom) as $key) {
            $elm = $this->getHTMLDOMNode($dom, $key);
            if (
                $elm === null
                || !$elm['tag']
                || !$elm['opening']
                || $elm['value'] === ''
                || $elm['value'] !== 'caption'
            ) {
                continue;
            }

            $elmMargin2 = $elm['margin'];
            $padTop = isset($elm['padding']['T']) ? $elm['padding']['T'] : 0.0;
            $padBottom = isset($elm['padding']['B']) ? $elm['padding']['B'] : 0.0;
            $height =
                $this->getHTMLLineAdvance($hrc, $key)
                + $padTop
                + $padBottom
                + ($elmMargin2['T'] ?? 0.0)
                + ($elmMargin2['B'] ?? 0.0);
            break;
        }

        $hrc['dom'] = $savedDom;
        $hrc['ancestorcache'] = $savedAncestorCache;
        $hrc['inheritcache'] = $savedInheritCache;
        unset($hrc['labelforcache'], $hrc['idcache']);
        if ($savedLabelForCache !== null) {
            $hrc['labelforcache'] = $savedLabelForCache;
        }
        if ($savedIdCache !== null) {
            $hrc['idcache'] = $savedIdCache;
        }
        $this->restoreHTMLCallerFontState($callerfont);

        return $height;
    }

    /**
     * Select the font of a table node, used by the HTML fragments replayed for the
     * table (caption and header rows).
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $tablekey DOM key of the table node.
     *
     * @return bool True when the table node exists and its font is selected.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function selectHTMLTableFont(array &$hrc, int $tablekey): bool
    {
        $table = $tablekey >= 0 ? $this->getHTMLDOMNode($hrc['dom'], $tablekey) : null;
        if ($table === null || !$table['tag'] || !$table['opening']) {
            return false;
        }

        $this->getHTMLFontMetric($hrc, $tablekey);

        return true;
    }

    /**
     * Select the font of a table for its caption: the font of the table node, or the
     * base font at the given size when the node is not available.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $tablekey DOM key of the table node.
     * @param string $family Font family used when the HTML context has no base font.
     * @param float $size Font size used when the table node is not available.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function selectHTMLTableCaptionFont(array &$hrc, int $tablekey, string $family, float $size): void
    {
        if ($this->selectHTMLTableFont($hrc, $tablekey)) {
            return;
        }

        $basefont = $hrc['cellctx']['basefont'];
        $this->font->insert($this->pon, $basefont !== '' ? $basefont : $family, '', $size);
    }

    /**
     * Replay deferred bottom caption HTML at the current table cursor.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws PdfException
     * @throws \Throwable
     */
    protected function replayHTMLTableCaption(
        array &$hrc,
        string $caption,
        int $tablekey,
        float &$tpx,
        float &$tpy,
        float &$tpw,
    ): string {
        if ($caption === '') {
            return '';
        }

        // The caption inherits the font of its table, not the font left active by
        // the content before the table.
        $callerfont = $this->captureHTMLCallerFontState();
        $this->selectHTMLTableCaptionFont($hrc, $tablekey, $callerfont['family'], $callerfont['size']);

        $tmph = 0.0;
        $out = $this->getHTMLCell($caption, $tpx, $tpy, $tpw, $tmph);
        $this->restoreHTMLCallerFontState($callerfont);
        $captionh = $this->estimateHTMLTableCaptionHeight($hrc, $caption, $tablekey);
        if ($captionh > 0.0) {
            $tpy += $captionh;
            $this->resetHTMLLineCursor($hrc, $tpx, $tpw);
        }

        return $out;
    }

    /**
     * Estimate the total rendered height for a table row starting at the given TR node.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Throwable
     */
    protected function estimateHTMLTableRowHeight(array &$hrc, int $trkey): float
    {
        return $this->estimateHTMLTableRowCells($hrc, $trkey)['height'];
    }

    /**
     * Estimates the heights of a table row starting at the given TR node: 'height' of
     * all its cells, 'ownheight' of the cells that span one row only (both the current
     * font height for a row without such cells), 'spans' with the number of rows
     * and the height of each cell that spans more rows, and 'firstpart' of the
     * largest cell padding and first lines kept together by the orphans property.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     *
     * @return array{
     *     height: float,
     *     ownheight: float,
     *     spans: list<array{rows: int, height: float}>,
     *     firstpart: float,
     * }
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Throwable
     */
    protected function estimateHTMLTableRowCells(array &$hrc, int $trkey): array
    {
        $callerfont = $this->captureHTMLCallerFontState();

        try {
            $dom = &$hrc['dom'];

            if (!isset($dom[$trkey]) || !$dom[$trkey]['tag'] || !$dom[$trkey]['opening']) {
                return ['height' => 0.0, 'ownheight' => 0.0, 'spans' => [], 'firstpart' => 0.0];
            }

            // Fetch the parent-table per-column widths and cellpadding fallback to
            // measure the wrapped text height inside each cell, so the estimate
            // accounts for multi-line cell content.
            [$tableColWidths, $tableGrid, $tableCellPad, $tableCellSpacing, $tableCellBorders] =
                $this->getHTMLRowTableLayout($dom, $trkey);

            $rowheight = 0.0;
            $ownheight = 0.0;
            $firstpart = 0.0;
            $spans = [];
            $depth = 0;
            $colidx = -1;
            $numel = \count($dom);
            for ($key = $trkey + 1; $key < $numel; ++$key) {
                $elm = $dom[$key] ?? null;
                if (!\is_array($elm)) {
                    continue;
                }

                if (!$elm['tag'] || $elm['value'] === '') {
                    continue;
                }

                if ($elm['opening'] && $elm['value'] === 'tr') {
                    if ($depth === 0 && isset($elm['closekey'])) {
                        // skip a nested row; nothing after an unmatched one is counted
                        if ($elm['closekey'] <= $key) {
                            break;
                        }

                        $key = $elm['closekey'];
                        continue;
                    }

                    ++$depth;
                    continue;
                }

                if (!$elm['opening'] && $elm['value'] === 'tr') {
                    if ($depth === 0) {
                        break;
                    }

                    --$depth;
                    continue;
                }

                if ($depth > 0) {
                    continue;
                }

                if (!$elm['opening'] || $elm['value'] !== 'td' && $elm['value'] !== 'th') {
                    continue;
                }

                $elm = $this->getHTMLDOMNode($dom, $key);
                if ($elm === null) {
                    continue;
                }

                ++$colidx;

                // Determine the cell's content area width for line-wrap measurement,
                // applying the table's cellpadding HTML attribute fallback on the
                // sides without explicit CSS padding, mirroring parseHTMLTagOPENtd.
                $padding = $this->addHTMLEdgeWidths(
                    $this->getHTMLTableCellPaddingWithDefault($elm, $tableCellPad),
                    $tableCellBorders[$key]['inset'] ?? null,
                );
                $padL = $padding['L'];
                $padR = $padding['R'];
                $padT = $padding['T'];
                $padB = $padding['B'];

                // A spanning cell is as wide as its columns and the spacing between them.
                [$firstcol, $colspan] = $tableGrid[$key] ?? [$colidx, 1];
                $colidx = $firstcol + $colspan - 1;
                $colwidth = 0.0;
                for ($idx = $firstcol; $idx <= $colidx; ++$idx) {
                    $colwidth += $tableColWidths[$idx] ?? 0.0;
                }
                $colwidth += ($colspan - 1) * $tableCellSpacing;
                $contentWidth = \max(0.0, $colwidth - $padL - $padR);

                $cellInner = $this->estimateHTMLCellContentHeight($hrc, $key, $contentWidth);
                $elmMargin = $elm['margin'];
                $cellh = $cellInner + $padT + $padB + ($elmMargin['T'] ?? 0.0) + ($elmMargin['B'] ?? 0.0);
                if ($elm['height'] > 0) {
                    $cellh = \max($cellh, $elm['height']);
                }

                $rowheight = \max($rowheight, $cellh);
                $firstpart = \max(
                    $firstpart,
                    $padT + $padB + ($elmMargin['T'] ?? 0.0) + $this->estimateHTMLCellFirstLinesHeight($hrc, $key),
                );
                $rowspan = $this->getHTMLTableCellSpanAttr($elm, 'rowspan');
                if ($rowspan > 1) {
                    $spans[] = ['rows' => $rowspan, 'height' => $cellh];
                } else {
                    $ownheight = \max($ownheight, $cellh);
                }
            }

            $curfont = $this->font->getCurrentFont();
            $fontHeight = $this->toUnit($curfont['height']);
            if ($rowheight <= 0.0) {
                $rowheight = $fontHeight;
            }

            if ($ownheight <= 0.0) {
                $ownheight = $fontHeight;
            }

            return ['height' => $rowheight, 'ownheight' => $ownheight, 'spans' => $spans, 'firstpart' => $firstpart];
        } finally {
            $this->restoreHTMLCallerFontState($callerfont);
        }
    }

    /**
     * Returns the column widths, cell grid, cellpadding, horizontal cellspacing and
     * cell border layout stored on the parent table of a row, or empty values when the
     * row parent is not a table.
     *
     * @param array<int, THTMLDOMNode> $dom
     * @param int $trkey DOM index of the TR node.
     *
     * @return array{
     *     0: array<int, float>,
     *     1: array<int, array{0: int, 1: int}>,
     *     2: float,
     *     3: float,
     *     4: array<int, THTMLTableCellBorder>
     * }
     */
    protected function getHTMLRowTableLayout(array $dom, int $trkey): array
    {
        $tableColWidths = [];
        $tableGrid = [];
        $tableCellPad = 0.0;
        $tableCellSpacing = 0.0;
        $tableCellBorders = [];
        $parentTableKey = $dom[$trkey]['parent'] ?? -1;
        if (
            $parentTableKey > 0
            && isset($dom[$parentTableKey])
            && $dom[$parentTableKey]['tag']
            && \in_array($dom[$parentTableKey]['value'], ['table', 'tablehead'], true)
        ) {
            if (isset($dom[$parentTableKey]['pendingcolwidths'])) {
                $tableColWidths = $dom[$parentTableKey]['pendingcolwidths'];
            }
            if (isset($dom[$parentTableKey]['pendinggrid'])) {
                $tableGrid = $dom[$parentTableKey]['pendinggrid'];
            }
            if (isset($dom[$parentTableKey]['pendingcellpadding'])) {
                $tableCellPad = $dom[$parentTableKey]['pendingcellpadding'];
            }
            if (isset($dom[$parentTableKey]['pendingcellborders'])) {
                $tableCellBorders = $dom[$parentTableKey]['pendingcellborders'];
            }
            $tableNode = $this->getHTMLDOMNode($dom, $parentTableKey);
            if ($tableNode !== null) {
                $tableCellSpacing = $this->getHTMLTableCellSpacingH($tableNode);
            }
        }

        return [$tableColWidths, $tableGrid, $tableCellPad, $tableCellSpacing, $tableCellBorders];
    }

    /**
     * Returns the height of the first lines of a TD/TH cell that the orphans property
     * keeps together: the line advance of the first text of the cell times its
     * orphans value, or 0 when the cell has no text.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Throwable
     */
    protected function estimateHTMLCellFirstLinesHeight(array &$hrc, int $cellkey): float
    {
        $endkey = $this->findHTMLClosingTagIndex($hrc['dom'], $cellkey);
        for ($key = $cellkey + 1; $key < $endkey; ++$key) {
            $node = $hrc['dom'][$key] ?? null;
            if (!\is_array($node) || $node['tag'] || \trim($node['value']) === '') {
                continue;
            }

            $elm = $this->getHTMLDOMNode($hrc['dom'], $key);
            if ($elm === null || \trim($this->normalizeHTMLText($hrc, $elm['value'], $key)) === '') {
                continue;
            }

            return \max(1, (int) $elm['orphans']) * $this->getHTMLLineAdvance($hrc, $key);
        }

        return 0.0;
    }

    /**
     * Estimate the height of a single TD/TH cell's inner content for the given
     * content-area width (already net of padding). Walks inline text fragments
     * and common inline tags to measure wrapped line count.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Throwable
     */
    protected function estimateHTMLCellContentHeight(array &$hrc, int $cellkey, float $width): float
    {
        $callerfont = $this->captureHTMLCallerFontState();

        try {
            $dom = &$hrc['dom'];

            if (!isset($dom[$cellkey]) || !$dom[$cellkey]['tag'] || !$dom[$cellkey]['opening']) {
                return 0.0;
            }

            $endkey = $this->findHTMLClosingTagIndex($dom, $cellkey);
            if ($endkey <= $cellkey) {
                return $this->getHTMLLineAdvance($hrc, $cellkey);
            }

            $lineadvance = $this->getHTMLLineAdvance($hrc, $cellkey);
            $line = ['height' => 0.0, 'inlinewidth' => 0.0, 'inlineadvance' => 0.0, 'hasinlinecontent' => false];
            // Stack of open nested block elements carrying an explicit CSS
            // height, mirroring the min-height policy of closeHTMLBlock().
            /** @var array<int, array{minheight: float, starth: float, borderb: float}> $blockminstack */
            $blockminstack = [];
            $blockTags = self::HTML_BLOCK_TAGS;

            for ($key = $cellkey + 1; $key < $endkey; ++$key) {
                $elm = $this->getHTMLDOMNode($dom, $key);
                if (!\is_array($elm)) {
                    continue;
                }

                if (!$elm['tag']) {
                    $this->addHTMLEstimateText($hrc, $key, $elm, $width, $line);
                    continue;
                }

                if (!$elm['opening']) {
                    if (\in_array($elm['value'], $blockTags, true)) {
                        $line = $this->flushHTMLInlineLine(
                            $line['height'],
                            $line['inlineadvance'],
                            $line['hasinlinecontent'],
                            $lineadvance,
                        );
                        $this->closeHTMLEstimateBlock($elm, $line, $blockminstack);
                    } else {
                        $line['inlinewidth'] += $this->getHTMLInlineTagEdge($hrc, $key, $elm);
                    }

                    continue;
                }

                if ($elm['value'] === 'br') {
                    $line = $this->flushHTMLInlineLine(
                        $line['height'],
                        $line['inlineadvance'],
                        $line['hasinlinecontent'],
                        $lineadvance,
                        true,
                    );
                    continue;
                }

                $isTable = $elm['value'] === 'table' || $elm['value'] === 'tablehead';
                if ($elm['value'] !== 'img' && !$isTable && !\in_array($elm['value'], $blockTags, true)) {
                    $line['inlinewidth'] += $this->getHTMLInlineTagEdge($hrc, $key, $elm);
                    continue;
                }

                $line = $this->flushHTMLInlineLine(
                    $line['height'],
                    $line['inlineadvance'],
                    $line['hasinlinecontent'],
                    $lineadvance,
                );
                if ($elm['value'] === 'img') {
                    $imgdim = $this->getHTMLResolvedImageDimensions($elm, $lineadvance, $width);
                    $line['height'] += $imgdim['height'];
                } elseif ($isTable) {
                    // A nested table is measured row by row with its own column widths.
                    $line['height'] += $this->estimateHTMLNestedTableBoxHeight($hrc, $key, $elm, $width);
                    $key = $this->findHTMLClosingTagIndex($dom, $key);
                } else {
                    $this->openHTMLEstimateBlock(
                        $elm,
                        $line,
                        $blockminstack,
                        $this->getHTMLDOMBorderWidths($dom, $key),
                    );
                }
            }

            $line = $this->flushHTMLInlineLine(
                $line['height'],
                $line['inlineadvance'],
                $line['hasinlinecontent'],
                $lineadvance,
            );
            $height = $line['height'];

            if ($height <= 0.0) {
                $height = $lineadvance;
            }

            return $height;
        } finally {
            $this->restoreHTMLCallerFontState($callerfont);
        }
    }

    /**
     * Add a text fragment to the estimated inline line, wrapping it at the content width.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     * @param THTMLAttrib $elm Text node.
     * @param float $width Content width.
     * @param THTMLEstimateLine $line Estimated line state.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Throwable
     */
    protected function addHTMLEstimateText(array &$hrc, int $key, array $elm, float $width, array &$line): void
    {
        $text = $elm['value'];
        if ($text === '') {
            return;
        }

        $text = $this->normalizeHTMLText($hrc, $text, $key);
        if ($text === '') {
            return;
        }

        $forcedir = $elm['dir'] === 'rtl' ? 'R' : '';
        $this->getHTMLFontMetric($hrc, $key);
        $ordarr = [];
        $dim = $this->getHTMLDefaultTextDims();
        $this->prepareHTMLText($text, $ordarr, $dim, $forcedir);

        $fragmentadvance = $this->getHTMLLineAdvance($hrc, $key);
        if ($width <= 0.0 || $ordarr === []) {
            $line['inlineadvance'] = \max($line['inlineadvance'], $fragmentadvance);
            $line['hasinlinecontent'] = true;
            return;
        }

        $lines = $this->splitLines($ordarr, $dim, $this->toPoints($width), $this->toPoints($line['inlinewidth']));
        if ($lines === []) {
            return;
        }

        $line['inlineadvance'] = \max($line['inlineadvance'], $fragmentadvance);
        $line['hasinlinecontent'] = true;
        if (\count($lines) === 1) {
            $lineWidth = $lines[0]['totwidth'] ?? null;
            $line['inlinewidth'] += $this->toUnit(\is_numeric($lineWidth) ? $lineWidth : 0.0);
            return;
        }

        $line['height'] += $line['inlineadvance'];

        $lastline = \count($lines) - 1;
        if ($lastline > 1) {
            $line['height'] += ($lastline - 1) * $fragmentadvance;
        }

        $lastWidth = $lines[$lastline]['totwidth'] ?? null;
        $line['inlinewidth'] = $this->toUnit(\is_numeric($lastWidth) ? $lastWidth : 0.0);
        $line['inlineadvance'] = $fragmentadvance;
    }

    /**
     * Estimate the margin box height of a table nested in a cell.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM index of the nested table.
     * @param THTMLAttrib $elm Nested table node.
     * @param float $width Content width of the cell.
     *
     * @throws \Throwable
     */
    protected function estimateHTMLNestedTableBoxHeight(array &$hrc, int $key, array $elm, float $width): float
    {
        $elmMargin = $elm['margin'];
        $elmPadding = $elm['padding'];
        $tableh =
            ($elmPadding['T'] ?? 0.0)
            + $this->estimateHTMLNestedTableHeight($hrc, $key, $width)
            + ($elmPadding['B'] ?? 0.0);
        if ($elm['height'] > 0.0) {
            $tableh = \max($tableh, $elm['height'] + ($elmPadding['T'] ?? 0.0) + ($elmPadding['B'] ?? 0.0));
        }

        return ($elmMargin['T'] ?? 0.0) + $tableh + ($elmMargin['B'] ?? 0.0);
    }

    /**
     * Add the top margin, padding and border of a nested block to the estimated height,
     * and push its minimum box height and bottom border for a block that has a closing tag.
     *
     * @param THTMLAttrib $elm Opening block node.
     * @param THTMLEstimateLine $line Estimated line state.
     * @param array<int, array{minheight: float, starth: float, borderb: float}> $blockminstack Open blocks.
     * @param array{T: float, R: float, B: float, L: float} $border Border widths of the block.
     */
    protected function openHTMLEstimateBlock(array $elm, array &$line, array &$blockminstack, array $border): void
    {
        $elmMargin = $elm['margin'];
        $elmPadding = $elm['padding'];
        $line['height'] += ($elmMargin['T'] ?? 0.0) + ($elmPadding['T'] ?? 0.0);
        if ($elm['self']) {
            return;
        }

        $line['height'] += $border['T'];
        $minblockheight = 0.0;
        if ($elm['height'] > 0.0) {
            $minblockheight =
                $elm['height'] + ($elmPadding['T'] ?? 0.0) + ($elmPadding['B'] ?? 0.0) + $border['T'] + $border['B'];
        }
        $blockminstack[] = [
            'minheight' => $minblockheight,
            'starth' => $line['height'] - ($elmPadding['T'] ?? 0.0) - $border['T'],
            'borderb' => $border['B'],
        ];
    }

    /**
     * Add the bottom padding, border and margin of a nested block to the estimated
     * height, enforcing the explicit CSS height of the block as a minimum box height.
     *
     * @param THTMLAttrib $elm Closing block node.
     * @param THTMLEstimateLine $line Estimated line state.
     * @param array<int, array{minheight: float, starth: float, borderb: float}> $blockminstack Open blocks.
     */
    protected function closeHTMLEstimateBlock(array $elm, array &$line, array &$blockminstack): void
    {
        $elmMargin = $elm['margin'];
        $elmPadding = $elm['padding'];
        $blockmin = \array_pop($blockminstack);
        $borderb = $blockmin['borderb'] ?? 0.0;
        if ($blockmin !== null && $blockmin['minheight'] > 0.0) {
            // Content may exceed the minimum box height.
            $boxheight = $line['height'] + ($elmPadding['B'] ?? 0.0) + $borderb - $blockmin['starth'];
            if ($boxheight < $blockmin['minheight']) {
                $line['height'] += $blockmin['minheight'] - $boxheight;
            }
        }
        $line['height'] += ($elmMargin['B'] ?? 0.0) + ($elmPadding['B'] ?? 0.0) + $borderb;
    }

    /**
     * Flush current inline fragment metrics into block height.
     *
     * @return THTMLEstimateLine
     */
    protected function flushHTMLInlineLine(
        float $height,
        float $inlineadvance,
        bool $hasinlinecontent,
        float $fallbackadvance,
        bool $forceempty = false,
    ): array {
        if ($hasinlinecontent) {
            $height += $inlineadvance > 0.0 ? $inlineadvance : $fallbackadvance;
        } elseif ($forceempty) {
            $height += $fallbackadvance;
        }

        return [
            'height' => $height,
            'inlinewidth' => 0.0,
            'inlineadvance' => 0.0,
            'hasinlinecontent' => false,
        ];
    }

    /**
     * Estimate the rendered height of plain HTML text for the available width.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Throwable
     */
    protected function estimateHTMLTextHeight(array &$hrc, int $key, string $text, float $width): float
    {
        $callerfont = $this->captureHTMLCallerFontState();

        try {
            $elm = $this->getHTMLDOMNode($hrc['dom'], $key);
            if (!\is_array($elm)) {
                return 0.0;
            }

            $text = $this->normalizeHTMLText($hrc, $text, $key);
            if ($text === '') {
                return 0.0;
            }

            $forcedir = $elm['dir'] === 'rtl' ? 'R' : '';
            $this->getHTMLFontMetric($hrc, $key);
            $ordarr = [];
            $dim = $this->getHTMLDefaultTextDims();
            $this->prepareHTMLText($text, $ordarr, $dim, $forcedir);

            $lineadvance = $this->getHTMLLineAdvance($hrc, $key);
            if ($width <= 0.0 || $ordarr === []) {
                return $lineadvance;
            }

            $lines = $this->splitLines($ordarr, $dim, $this->toPoints($width));
            return \max($lineadvance, \count($lines) * $lineadvance);
        } finally {
            $this->restoreHTMLCallerFontState($callerfont);
        }
    }

    /**
     * Whether the leading text of a list item would be moved to the next region
     * by the orphans and widows rules of splitHTMLTextForVerticalFit(), leaving
     * the list marker alone in the current region.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM key of the opening li tag.
     * @param float $tpy Current ordinate.
     * @param float $width Available line width.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Throwable
     */
    protected function isHTMLListItemTextDeferred(array &$hrc, int $key, float $tpy, float $width): bool
    {
        $li = $this->getHTMLDOMNode($hrc['dom'], $key);
        if (!\is_array($li)) {
            return false;
        }

        // Vertical offset added by openHTMLBlock() before the item text starts.
        $offset = $li['padding']['T'] ?? 0.0;
        if ($tpy > $hrc['cellctx']['originy']) {
            $marginTop = $li['margin']['T'] ?? 0.0;
            $collapsed = \min($hrc['cellctx']['pendingblockmarginb'], $marginTop);
            $offset += $marginTop + $this->getHTMLTagVSpace($hrc, $key, 0) - \max(0.0, $collapsed);
        }

        $remaining = $this->getHTMLRemainingHeight($hrc, $tpy) - \max(0.0, $offset);
        $numel = \count($hrc['dom']);
        $blockTags = self::HTML_BLOCK_TAGS;
        $tolerance = self::WIDTH_TOLERANCE;
        for ($idx = $key + 1; $idx < $numel; ++$idx) {
            $elm = $this->getHTMLDOMNode($hrc['dom'], $idx);
            if (!\is_array($elm)) {
                return false;
            }

            if ($elm['tag']) {
                if (
                    !$elm['opening']
                    || \in_array($elm['value'], $blockTags, true)
                    || \in_array($elm['value'], ['img', 'input', 'output', 'select', 'textarea'], true)
                ) {
                    return false;
                }

                continue;
            }

            $text = $this->normalizeHTMLText($hrc, $elm['value'], $idx);
            if (\trim($text) === '') {
                continue;
            }

            $lineadvance = $this->getHTMLLineAdvance($hrc, $idx);
            if ($lineadvance <= 0.0) {
                return false;
            }

            $fit = \max(1, (int) \floor(($remaining + $tolerance) / $lineadvance));
            $orphans = \max(1, (int) $elm['orphans']);
            $widows = \max(1, (int) $elm['widows']);
            if ($fit >= ($orphans + $widows) || !$this->hasHTMLTextBreakOpportunity($hrc, $idx, $text)) {
                // Enough room for any split, or the text cannot be split.
                return false;
            }

            $height = $this->estimateHTMLTextHeight($hrc, $idx, $elm['value'], $width);
            $lines = (int) \round($height / $lineadvance);
            if ($lines <= $fit) {
                return false;
            }

            if (($lines - $fit) < $widows) {
                $fit = \max(0, $lines - $widows);
            }

            return $fit < $orphans;
        }

        return false;
    }

    /**
     * Estimate the height of an inline form control or image.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM key of the opening tag.
     * @param float $width Available line width.
     *
     * @return float Height, or 0 when the element is not a placed inline box.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Throwable
     */
    protected function estimateHTMLInlineBoxHeight(array &$hrc, int $key, float $width): float
    {
        $elm = $this->getHTMLDOMNode($hrc['dom'], $key);
        if (!\is_array($elm) || !$elm['tag'] || !$elm['opening']) {
            return 0.0;
        }

        $attrStr = $this->getHTMLStringAttributes($elm['attribute']);

        $lineheight = $this->getHTMLLineAdvance($hrc, $key);
        switch ($elm['value']) {
            case 'img':
                if (($attrStr['src'] ?? '') === '') {
                    return $lineheight;
                }

                $imgdim = $this->getHTMLResolvedImageDimensions($elm, $lineheight, $width);
                return \max($lineheight, $imgdim['height']);
            case 'textarea':
                return $lineheight * (float) $this->getHTMLTextareaRows($elm['attribute']);
            case 'select':
                return $lineheight * (float) $this->getHTMLSelectRows($attrStr);
            case 'button':
                return $this->getHTMLInputButtonHeight($elm, $lineheight);
            case 'input':
                $type = \strtolower(\trim($attrStr['type'] ?? ''));
                if ($type === 'hidden') {
                    return 0.0;
                }

                if ($type === 'submit' || $type === 'button' || $type === 'reset') {
                    return $this->getHTMLInputButtonHeight($elm, $lineheight);
                }

                return $lineheight;
            default:
                return 0.0;
        }
    }

    /**
     * Estimate the rendered height of a table: its captions, its own rows and the
     * vertical cell spacing around them. Nested tables are measured with the cell
     * that holds them.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Throwable
     */
    protected function estimateHTMLTableHeight(array &$hrc, int $tablekey): float
    {
        $dom = &$hrc['dom'];
        $table = $this->getHTMLDOMNode($dom, $tablekey);
        if ($table === null || !$table['tag'] || !$table['opening']) {
            return 0.0;
        }

        $height =
            $this->estimateHTMLTableCaptionHeight($hrc, $table['caption-top-html'] ?? '', $tablekey)
            + $this->estimateHTMLTableCaptionHeight($hrc, $table['caption-bottom-html'] ?? '', $tablekey);

        $endkey = $this->findHTMLClosingTagIndex($dom, $tablekey);
        $rows = 0;
        $depth = 0;
        for ($key = $tablekey + 1; $key < $endkey; ++$key) {
            $elm = $this->getHTMLDOMNode($dom, $key);
            if ($elm === null || !$elm['tag']) {
                continue;
            }

            if ($elm['value'] === 'table' || $elm['value'] === 'tablehead') {
                $depth += $elm['opening'] ? 1 : -1;
                continue;
            }

            if ($depth > 0 || !$elm['opening'] || $elm['value'] !== 'tr') {
                continue;
            }

            $height += $this->estimateHTMLTableRowHeight($hrc, $key);
            ++$rows;
        }

        $frame = $table['pendingframe'] ?? ['T' => 0.0, 'B' => 0.0];

        return $height + (($rows + 1) * $this->getHTMLTableCellSpacingV($table)) + $frame['T'] + $frame['B'];
    }

    /**
     * Estimate the rendered height of a table that may not be open yet. A table
     * without a pending layout is measured with the layout it gets in a container
     * of the given width; the DOM node is left unchanged.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $tablekey DOM index of the opening <table> or <tablehead> tag.
     * @param float $width Width of the container of the table.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Throwable
     */
    protected function estimateHTMLNestedTableHeight(array &$hrc, int $tablekey, float $width): float
    {
        $node = $hrc['dom'][$tablekey] ?? null;
        if ($node === null || \array_key_exists('pendingcolwidths', $node)) {
            return $this->estimateHTMLTableHeight($hrc, $tablekey);
        }

        $table = $this->getHTMLDOMNode($hrc['dom'], $tablekey);
        if ($table === null || !$table['tag'] || !$table['opening']) {
            return 0.0;
        }

        $hrc['dom'][$tablekey] = $this->getHTMLTableLayoutNode(
            $hrc['dom'],
            $tablekey,
            $table,
            $width,
            $hrc['cellctx']['basefont'],
        );

        try {
            return $this->estimateHTMLTableHeight($hrc, $tablekey);
        } finally {
            $hrc['dom'][$tablekey] = $node;
        }
    }

    /**
     * Estimate the height of a nobr subtree so it can be moved intact to a new region.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Throwable
     */
    protected function estimateHTMLNobrHeight(array &$hrc, int $startkey, float $width): float
    {
        $callerfont = $this->captureHTMLCallerFontState();

        try {
            $dom = &$hrc['dom'];

            if (!isset($dom[$startkey]) || !$dom[$startkey]['tag'] || !$dom[$startkey]['opening']) {
                return 0.0;
            }

            $starttag = $dom[$startkey]['value'];
            if ($starttag === 'tr') {
                return $this->estimateHTMLTableRowHeight($hrc, $startkey);
            }

            if ($starttag === 'table' || $starttag === 'tablehead') {
                return $this->estimateHTMLNestedTableHeight($hrc, $startkey, $width);
            }

            $endkey = $this->findHTMLClosingTagIndex($dom, $startkey);
            if ($endkey <= $startkey) {
                return 0.0;
            }

            $height = 0.0;
            $blockTags = self::HTML_BLOCK_TAGS;
            for ($key = $startkey + 1; $key < $endkey; ++$key) {
                $elm = $this->getHTMLDOMNode($dom, $key);
                if (!\is_array($elm)) {
                    continue;
                }

                if (!$elm['tag']) {
                    $text = $elm['value'];
                    $height += $this->estimateHTMLTextHeight($hrc, $key, $text, $width);
                    continue;
                }

                if ($elm['opening']) {
                    if ($elm['value'] === 'br') {
                        $height += $this->getHTMLLineAdvance($hrc, $key);
                        continue;
                    }

                    if ($elm['value'] === 'img') {
                        $lineheight = $this->getHTMLLineAdvance($hrc, $key);
                        $imgdim = $this->getHTMLResolvedImageDimensions($elm, $lineheight, $width);
                        $height += $imgdim['height'];
                        continue;
                    }

                    if ($elm['value'] === 'input' || $elm['value'] === 'output') {
                        $height += $this->estimateHTMLTextHeight(
                            $hrc,
                            $key,
                            $this->getHTMLInputDisplayValue($elm),
                            $width,
                        );
                        continue;
                    }

                    if ($elm['value'] === 'select') {
                        $selectDisplay = $this->getHTMLSelectDisplayValue($elm);
                        $height += $this->estimateHTMLTextHeight($hrc, $key, $selectDisplay, $width);
                        continue;
                    }

                    if ($elm['value'] === 'textarea') {
                        $value = isset($elm['attribute']['value']) && $elm['attribute']['value'] !== ''
                            ? $elm['attribute']['value']
                            : '';
                        if (!\is_string($value)) {
                            $value = '';
                        }
                        $height += $this->estimateHTMLTextHeight($hrc, $key, $value, $width);
                        continue;
                    }

                    if ($elm['value'] === 'table' || $elm['value'] === 'tablehead') {
                        $height += $this->estimateHTMLNestedTableHeight($hrc, $key, $width);
                        $key = $this->findHTMLClosingTagIndex($dom, $key);
                        continue;
                    }
                }

                if (\in_array($elm['value'], $blockTags, true)) {
                    $elmMargin = $elm['margin'];
                    $elmPadding = $elm['padding'];
                    if ($elm['opening']) {
                        $height += ($elmMargin['T'] ?? 0.0) + ($elmPadding['T'] ?? 0.0);
                    } else {
                        $height += ($elmMargin['B'] ?? 0.0) + ($elmPadding['B'] ?? 0.0);
                    }
                }
            }

            if ($height <= 0.0) {
                $height = $this->getHTMLLineAdvance($hrc, $startkey);
            }

            return $height;
        } finally {
            $this->restoreHTMLCallerFontState($callerfont);
        }
    }
}
