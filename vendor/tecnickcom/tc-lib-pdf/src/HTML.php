<?php

declare(strict_types=1);

/**
 * HTML.php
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

/**
 * Com\Tecnick\Pdf\HTML
 *
 * HTML PDF class
 *
 * @category  Library
 * @package   Pdf
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2002-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf
 *
 * @phpstan-import-type BorderStyle from \Com\Tecnick\Pdf\CSS
 * @phpstan-import-type THTMLElementBlock from \Com\Tecnick\Pdf\CSS
 * @phpstan-import-type BorderStyleOpt from \Com\Tecnick\Pdf\CSS
 * @phpstan-import-type TCSSBorderSpacing from \Com\Tecnick\Pdf\CSS
 * @phpstan-import-type TCSSData from \Com\Tecnick\Pdf\CSS
 * @phpstan-import-type TCellDef from \Com\Tecnick\Pdf\Base
 * @phpstan-import-type StyleDataOpt from \Com\Tecnick\Pdf\Cell
 * @phpstan-import-type TCellBound from \Com\Tecnick\Pdf\Base
 * @phpstan-import-type TTextDims from \Com\Tecnick\Pdf\Font\Stack
 * @phpstan-import-type TFontMetric from \Com\Tecnick\Pdf\Font\Stack
 * @phpstan-import-type TBBox from \Com\Tecnick\Pdf\Base
 * @phpstan-import-type TBidiLevels from \Com\Tecnick\Pdf\Text
 * @phpstan-import-type TAnnotOpts from \Com\Tecnick\Pdf\Base
 * @phpstan-import-type TRefUnitValues from \Com\Tecnick\Pdf\Base
 * @phpstan-type THTMLRadiusLength array{v: float, pct: bool}
 * @phpstan-type THTMLRadiusCorner array{0: THTMLRadiusLength, 1: THTMLRadiusLength}
 * @phpstan-type THTMLBorderRadius array{
 *     TL: THTMLRadiusCorner,
 *     TR: THTMLRadiusCorner,
 *     BR: THTMLRadiusCorner,
 *     BL: THTMLRadiusCorner
 * }
 * @phpstan-type THTMLRadii array{
 *     TL?: array{0: float, 1: float},
 *     TR?: array{0: float, 1: float},
 *     BR?: array{0: float, 1: float},
 *     BL?: array{0: float, 1: float}
 * }
 * @phpstan-type THTMLCornerMask array{TL: bool, TR: bool, BR: bool, BL: bool}
 * @phpstan-type THTMLEdgeWidths array{T: float, R: float, B: float, L: float}
 * @phpstan-type THTMLCaptureMark array{0: int, 1: int, 2: int}
 * @phpstan-type THTMLCaptureRange array{0: int, 1: int, 2: int, 3: int, 4: int, 5: int}
 * @phpstan-type THTMLInlineBlockRowItem array{
 *     start: int,
 *     end: int,
 *     top: float,
 *     pid: int,
 *     bottom: float,
 *     valign: string,
 *     mark: THTMLCaptureMark,
 *     range: THTMLCaptureRange|null
 * }
 * @phpstan-type THTMLInlineBlockRow array{parent: int, items: array<int, THTMLInlineBlockRowItem>}
 * @phpstan-type THTMLTableCellBorder array{
 *     inset: THTMLEdgeWidths,
 *     ext: THTMLEdgeWidths,
 *     outer: array<int, ?BorderStyle>
 * }
 * @phpstan-type THTMLTableCell array{
 *     cellx: float,
 *     cellw: float,
 *     colindex: int,
 *     colspan: int,
 *     contenth: float,
 *     valign: string,
 *     bstyles: array<int|string, BorderStyle>,
 *     fillstyle: ?BorderStyle,
 *     radius?: THTMLBorderRadius,
 *     buffer: string,
 *     segbuffers?: array<int, string>,
 *     lastseg?: int,
 *     lastbottom?: float,
 *     minheight?: float,
 *     bordext?: THTMLEdgeWidths,
 *     range?: THTMLCaptureRange
 * }
 * @phpstan-type THTMLTableRowspanCell array{
 *     cellx: float,
 *     cellw: float,
 *     colindex: int,
 *     colspan: int,
 *     rowtop: float,
 *     rowsremaining: int,
 *     usedheight: float,
 *     contenth: float,
 *     valign: string,
 *     bstyles: array<int|string, BorderStyle>,
 *     fillstyle: ?BorderStyle,
 *     radius?: THTMLBorderRadius,
 *     buffer: string,
 *     continued?: bool,
 *     bordext?: THTMLEdgeWidths,
 *     range?: THTMLCaptureRange
 * }
 * @phpstan-type THTMLRowSegment array{
 *     pid: int,
 *     region: int,
 *     rx: float,
 *     tabletop: float,
 *     top: float,
 *     bottom: float
 * }
 * @phpstan-type THTMLRowFragment array{
 *     segments: array<int, THTMLRowSegment>,
 *     thead: string
 * }
 * @phpstan-type THTMLTableState array{
 *     originx: float,
 *     originy: float,
 *     captiontopy: float,
 *     width: float,
 *     dir: string,
 *     cols: int,
 *     colwidth: float,
 *     colwidths: array<int, float>,
 *     cellspacingh: float,
 *     cellspacingv: float,
 *     cellpadding: float,
 *     collapse: bool,
 *     hascellborders: bool,
 *     prevrowbottom: array<int, BorderStyle>,
 *     rowtop: float,
 *     rowheight: float,
 *     minheight: float,
 *     domkey: int,
 *     colindex: int,
 *     cells: array<int, THTMLTableCell>,
 *     occupied: array<int, int>,
 *     rowspans: array<int, THTMLTableRowspanCell>,
 *     regionoffset: float,
 *     borderbuf?: array<int, array{0: float, 1: string}>,
 *     frag?: THTMLRowFragment|null,
 *     framecontinued?: bool,
 *     bordermodel?: string,
 *     frame?: THTMLEdgeWidths,
 *     frameoff?: list<int>
 * }
 * @phpstan-type THTMLTableCellContext array{
 *     originx: float,
 *     originy: float,
 *     maxwidth: float,
 *     maxheight: float,
 *     lineadvance: float,
 *     linebottom: float,
 *     lineascent: float,
 *     linewordspacing: float,
 *     linewrapped: bool,
 *     rowtop: float,
 *     cellx: float,
 *     cellw: float,
 *     colindex: int,
 *     colspan: int,
 *     padding: array{'T': float, 'R': float, 'B': float, 'L': float},
 *     margin: array{'T': float, 'R': float, 'B': float, 'L': float},
 *     bstyles: array<int|string, BorderStyle>,
 *     fillstyle: ?BorderStyle,
 *     radius?: THTMLBorderRadius,
 *     rowspan: int,
 *     minheight: float,
 *     valign: string,
 *     buffer: string,
 *     frag?: bool,
 *     segindex?: int,
 *     segbuffers?: array<int, string>,
 *     bordext?: THTMLEdgeWidths,
 *     mark?: THTMLCaptureMark
 * }
 *
 * @phpstan-type THTMLAttrib array{
 *     'align': bool|float|string,
 *     'attribute': array<string, string|array<string, mixed>>,
 *     'caption-top-html'?: string,
 *     'caption-bottom-html'?: string,
 *     'caption-side': string,
 *     'closekey'?: int,
 *     'tableclosekey'?: int,
 *     'baselineoffset'?: float,
 *     'bgcolor': bool|float|string,
 *     'block': bool,
 *     'border-collapse': string,
 *     'border-spacing'?: TCSSBorderSpacing,
 *     'border': array<string, BorderStyle>,
 *     'border-radius'?: THTMLBorderRadius,
 *     'clip': bool,
 *     'cols': int,
 *     'content': string,
 *     'cssdata': array<string, TCSSData>,
 *     'csssel': array<string>,
 *     'clear': string,
 *     'dir': string,
 *     'display': string,
 *     'empty-cells': string,
 *     'elkey': int,
 *     'fgcolor': string,
 *     'fill': bool,
 *     'font-size-adjust': float|string,
 *     'font-stretch': float,
 *     'font-variant': string,
 *     'fontname': string,
 *     'fontsize': float,
 *     'fontstyle': string,
 *     'height': float,
 *     'hide': bool,
 *     'letter-spacing': float,
 *     'line-height': float,
 *     'line-height-absolute'?: float,
 *     'line-height-font-size-basis'?: bool,
 *     'list-style-position': string,
 *     'listtype': string,
 *     'listtypeset': bool,
 *     'float': string,
 *     'margin': array<string, float>,
 *     'opening': bool,
 *     'orphans': int,
 *     'overflow-wrap'?: string,
 *     'page': string,
 *     'padding': array<string, float>,
 *     'parent': int,
 *     'pendingcellpadding'?: float,
 *     'pendingcellspacingh'?: float,
 *     'pendingcellspacingv'?: float,
 *     'pendingcolwidths'?: array<int, float>,
 *     'pendinggrid'?: array<int, array{0: int, 1: int}>,
 *     'pendingbordermodel'?: string,
 *     'pendingframe'?: THTMLEdgeWidths,
 *     'pendingframeoff'?: list<int>,
 *     'pendingcellborders'?: array<int, THTMLTableCellBorder>,
 *     'position': string,
 *     'quotes': string,
 *     'rows': int,
 *     'self': bool,
 *     'stroke': float,
 *     'strokecolor': string,
 *     'childblockbottom'?: float,
 *     'ctxoriginx'?: float,
 *     'ctxmaxwidth'?: float,
 *     'ctxregionoffset'?: float,
 *     'inlineblocknextx'?: float,
 *     'inlineblockrowy'?: float,
 *     'inlineblockpageid'?: int,
 *     'inlineblocklinebottom'?: float,
 *     'table-layout': string,
 *     'style': array<string, string>,
 *     'list-style-image'?: string,
 *     'tag': bool,
 *     'text-indent': float,
 *     'text-indent-each-line': bool,
 *     'text-transform': string,
 *     'thead': string,
 *     'trids': array<int>,
 *     'valign': string,
 *     'value': string,
 *     'white-space': string,
 *     'widows': int,
 *     'word-break'?: string,
 *     'word-spacing': float,
 *     'width': float,
 *     'x': float,
 *     'y': float,
 * }
 *
 * @phpstan-type THTMLSlimNode array{
 *     'slim': true,
 *     'tag': bool,
 *     'opening': bool,
 *     'value': string,
 *     'parent': int,
 *     'elkey': int,
 *     'stylesrc'?: int,
 *     'dir'?: string,
 *     'hide'?: bool,
 *     'block'?: bool,
 *     'display'?: string,
 *     'margin'?: array<string, float>,
 *     'padding'?: array<string, float>,
 * }
 *
 * @phpstan-type THTMLDOMNode THTMLAttrib|THTMLSlimNode
 *
 * @phpstan-type THTMLSharedArrays array{
 *     'attribute': array<string, array<string, string|array<string, mixed>>>,
 *     'border': array<string, array<string, BorderStyle>>,
 *     'border-radius': array<string, THTMLBorderRadius>,
 *     'border-spacing': array<string, TCSSBorderSpacing>,
 *     'cssdata': array<string, array<string, TCSSData>>,
 *     'csssel': array<string, array<string>>,
 *     'margin': array<string, array<string, float>>,
 *     'padding': array<string, array<string, float>>,
 *     'style': array<string, array<string, string>>,
 * }
 *
 * @phpstan-type THTMLCSSRule array{
 *     'k': string,
 *     's': string,
 *     'c': string,
 *     'match': string,
 *     'pseudo': string,
 * }
 *
 * @phpstan-type THTMLCSSRuleIndex array{
 *     'css': array<string, string>,
 *     'rules': list<THTMLCSSRule>,
 *     'buckets': array<string, list<int>>,
 * }
 *
 * @phpstan-type THTMLBlockBuf array{
 *     openkey: int,
 *     bx: float,
 *     by: float,
 *     bw: float,
 *     buffer: string,
 *     celldepth: int,
 *     decorate: bool,
 *     radius?: THTMLBorderRadius,
 *     split?: bool,
 *     row?: bool
 * }
 *
 * @phpstan-type THTMLTableColHints array{
 *     colwidths: array<int, float>,
 *     explicit: array<int, bool>,
 *     firstrow: array<int, bool>,
 *     weights: array<int, float>,
 *     hasexplicit: bool,
 *     hascontent: bool
 * }
 *
 * @phpstan-type THTMLTableColTagHint array{
 *     hintcol: int,
 *     active: bool,
 *     hascols: bool,
 *     start: int,
 *     span: int,
 *     width: float
 * }
 *
 * @phpstan-type THTMLEstimateLine array{
 *     height: float,
 *     inlinewidth: float,
 *     inlineadvance: float,
 *     hasinlinecontent: bool
 * }
 *
 * @phpstan-type THTMLRenderContext array{
 *     'cellctx': array{
 *         originx: float,
 *         originy: float,
 *         lineoriginx: float,
 *         maxwidth: float,
 *         maxheight: float,
 *         floatrowleftw: float,
 *         floatrowrightw: float,
 *         floatrowtop: float,
 *         floatrowbottom: float,
 *         lineadvance: float,
 *         linebottom: float,
 *         lineascent: float,
 *         lineascentnolookahead: bool,
 *         linewordspacing: float,
 *         linewrapped: bool,
 *         textindentapplied: bool,
 *         firstlineinset: float,
 *         pendingblockmarginb: float,
 *         activepage?: string,
 *         regionoffset?: float,
 *         basefont: string
 *     },
 *     'currentkey'?: int,
 *     'fontcache': array<string, array<string, mixed>>,
 *     'liststack': array<int, array{
 *         type: string,
 *         count: int,
 *         indent: float
 *     }>,
 *     'tablestack': array<int, THTMLTableState>,
 *     'bcellctx': array<int, THTMLTableCellContext>,
 *     'blockbuf': array<int, THTMLBlockBuf>,
 *     'pageout'?: array<int, array{pid: int, out: string}>,
 *     'linkstack': array<int, array{href: string, desc: string}>,
 *     'listack': array<int, array{
 *         originx: float,
 *         maxwidth: float
 *     }>,
 *     'prelevel': int,
 *     'quotelevel': int,
 *     'dom': array<int, THTMLDOMNode>,
 *     'ancestorcache'?: array<string, array<int, int>>,
 *     'labelforcache'?: array<string, list<int>>,
 *     'idcache'?: array<string, int>,
 *     'inheritcache'?: array<string, array<int, string>>,
 *     'theadheightcache'?: array<string, float>,
 *     'inlinebox'?: array<int, array{started: bool, pending: float}>,
 *     'ibrows'?: array<int, THTMLInlineBlockRow>,
 *     'ibaligned'?: array<int, bool>,
 * }
 *
 * @phpstan-type THTMLTextLine array{
 *     originx: float,
 *     offset: float,
 *     available: float,
 *     remaining: float,
 *     follows: bool,
 *     indent: float,
 *     curascent: float,
 *     curheight: float,
 *     ascent: float,
 *     advance: float
 * }
 *
 * @phpstan-type THTMLTextRender array{
 *     x: float,
 *     y: float,
 *     w: float,
 *     offset: float,
 *     linespace: float,
 *     align: string,
 *     wordspacing: float,
 *     startx: float,
 *     baseline: float,
 *     defer: bool,
 *     trailjustify: float,
 *     trailspace: float,
 *     lasttrail: float
 * }
 *
 * @phpstan-type THTMLRtlPiece array{
 *     key: int,
 *     text: string,
 *     image: bool,
 *     src: string,
 *     width: float,
 *     height: float,
 *     valign: string
 * }
 * @phpstan-type THTMLRtlSegment array{
 *     key: int,
 *     text: string,
 *     width: float,
 *     ascent: float,
 *     image: bool,
 *     height: float,
 *     valign: string,
 *     src: string
 * }
 * @phpstan-type THTMLRtlToken array{
 *     key: int,
 *     text: string,
 *     width: float,
 *     ascent: float,
 *     space: bool,
 *     image: bool,
 *     height: float,
 *     valign: string,
 *     src: string
 * }
 * @phpstan-type THTMLRtlUnit array{
 *     space: bool,
 *     width: float,
 *     parts: array<int, THTMLRtlSegment>
 * }
 * @phpstan-type THTMLTcpdfObject array{
 *     tid: string,
 *     width: float,
 *     height: float,
 *     display: string,
 *     valign: string,
 *     halign: string,
 *     alt: string
 * }
 *
 * @mixin \Com\Tecnick\Pdf\Base
 * @SuppressWarnings("PHPMD.DepthOfInheritance")
 */
abstract class HTML extends \Com\Tecnick\Pdf\JavaScript
{
    use HTML\Attributes;
    use HTML\Block;
    use HTML\BorderPaint;
    use HTML\BoxRadius;
    use HTML\Dom;
    use HTML\Estimate;
    use HTML\FontText;
    use HTML\FormImage;
    use HTML\InlineBlockRow;
    use HTML\InlineBox;
    use HTML\InlineMetrics;
    use HTML\ListMarker;
    use HTML\PageFlow;
    use HTML\PseudoContent;
    use HTML\Render;
    use HTML\RtlInline;
    use HTML\Selector;
    use HTML\StyleBox;
    use HTML\StyleText;
    use HTML\TableBorder;
    use HTML\TableLayout;
    use HTML\TableStyle;
    use HTML\TagClose;
    use HTML\TagOpen;
    use HTML\TcpdfTag;
    use HTML\TextRender;

    /**
     * Preserve SHY during HTML text rendering only.
     */
    protected bool $htmlRenderSoftHyphen = false;

    /**
     * Bounding boxes of the lines with glyphs of the last text fragment written by
     * renderHTMLTextCell().
     *
     * @var list<TBBox>
     */
    protected array $htmlTextLineBBoxes = [];

    /**
     * DOM keys of the elements of the current HTML rendering that opened a structure
     * element to carry their language.
     *
     * @var list<int>
     */
    protected array $htmlLangStructKeys = [];

    /**
     * Set to true while rendering the head fragment of a paragraph that is split
     * across page regions or no-write bands. The remainder flows into the next
     * region, so the head's final visual line is not the paragraph's last line
     * and must be justified like an interior line (getTextCell jlast = false).
     */
    protected bool $htmlJustifyContinuationLine = false;

    /**
     * Set to true while rendering the head fragment of a paragraph split by
     * splitHTMLTextForVerticalFit(). The head is sized to fit the current
     * region, so it is not split again.
     */
    protected bool $htmlVerticalFitHead = false;

    /**
     * Number of nested head renders of a split text node in progress: the text
     * node continues after the fragment being rendered.
     */
    protected int $htmlTextHeadDepth = 0;

    /**
     * Set while rendering the head fragment of a split text node: true when the
     * word separator at the split point was removed, so the head ends with a word
     * break. Null when the rendered fragment ends where its text node ends.
     */
    protected ?bool $htmlTrailWordSeparator = null;

    /**
     * Set to true when a whitespace-only fragment of the block is not rendered:
     * it is a word break before the next text fragment.
     */
    protected bool $htmlLeadWordSeparator = false;

    /**
     * Set to true when the last text fragment written in the block ends with a
     * word break: a whitespace glyph or a word separator.
     */
    protected bool $htmlWordBreakWritten = false;

    /**
     * Base direction ('L' or 'R') used to prepare the text of a fragment whose
     * element sets no direction. Set while rendering the tail of a split
     * paragraph, so the tail keeps the base direction of the whole paragraph.
     */
    protected string $htmlTextBaseDir = '';

    /**
     * Word spacing of the justified line rendered by splitHTMLTextJustifyOverflow(),
     * or null. Set while rendering the head of the split fragment: the head is a
     * complete line, so it keeps the word spacing measured on the whole fragment.
     */
    protected ?float $htmlJustifyHeadWordSpacing = null;

    /**
     * Index of the font stack entry pushed by the last HTML font switch, or -1.
     * The next switch replaces that entry while it is still the current font.
     */
    protected int $htmlFontSwitchIdx = -1;

    /**
     * Set to true while the HTML content is laid out on the current page only
     * (getHTMLCell() and measurement passes): no page or region break is made.
     */
    protected bool $htmlSinglePage = false;

    /**
     * When true, getHTMLDOM() stores text and closing-tag nodes as slim nodes
     * (THTMLSlimNode) that take their style from another node.
     */
    protected bool $htmlSlimDOM = true;

    /**
     * HTML_INHERITED_PROPERTIES as array keys.
     *
     * @var array<string, true>
     */
    protected static array $htmlInheritedKeys = [];

    /**
     * Last slim node views built by getHTMLDOMNode(), by DOM key, with the slim
     * node, style source and root each was built from.
     *
     * @var array<int, array{node: array<string, mixed>, source: array<string, mixed>, root: THTMLAttrib, view: THTMLAttrib}>
     */
    protected array $htmlDOMViewCache = [];

    /**
     * Opening child keys by parent key of the DOM being built by getHTMLDOM(), in
     * document order; null outside getHTMLDOM().
     *
     * @var ?array<int, list<int>>
     */
    protected ?array $htmlDOMChildKeys = null;

    /**
     * Border styles by CSS border shorthand value, resolved while getHTMLDOM() builds
     * a DOM; null outside getHTMLDOM().
     *
     * @var ?array<string, BorderStyle>
     */
    protected ?array $htmlDOMBorderStyles = null;

    /**
     * Parsed CSS selectors by selector string (see parseHTMLSelectorLastCompound()).
     *
     * @var array<string, ?array{selector: string, operator: string, tag: string, attrib: string, offset: int}>
     */
    protected array $htmlSelectorParseCache = [];

    /**
     * Property maps by CSS declaration list (see parseHTMLStyleDeclarationMap()).
     *
     * @var array<string, array<string, string>>
     */
    protected array $htmlStyleDeclarationCache = [];

    /**
     * Total length, in bytes, of the declaration lists in the declaration list cache.
     */
    protected int $htmlStyleDeclarationBytes = 0;

    /**
     * Rule index of the last stylesheet (see getHTMLCSSRuleIndex()).
     *
     * @var ?THTMLCSSRuleIndex
     */
    protected ?array $htmlCSSRuleIndex = null;

    /**
     * When true, getHTMLDOM() runs the final-tree CSS pass for every stylesheet, not
     * only for stylesheets with selectors that depend on the content after an element.
     */
    protected bool $htmlAlwaysRecomputeCSS = false;

    /**
     * DOM arrays built by getHTMLDOM(), by markup and build context
     * (see getHTMLDOMCacheKey()); false for markup parsed once.
     *
     * @var array<string, false|array<int, array<string, mixed>>>
     */
    protected array $htmlDOMCache = [];

    /**
     * Page and ordinate (user units) of the bottom of the last block rendered by
     * getHTMLCell() or addHTMLCell(); the page is -1 before the first call.
     *
     * @var array{page: int, y: float}
     */
    protected array $htmlCellEnd = ['page' => -1, 'y' => 0.0];

    /**
     * Valid bullet types for list-items
     *
     * @var array<string>
     */
    protected const LIST_SYMBOL = [
        '!',
        '#',
        '1',
        'A',
        'I',
        'a',
        'circle',
        'cjk-ideographic',
        'decimal',
        'decimal-leading-zero',
        'disc',
        'georgian',
        'hebrew',
        'hiragana',
        'hiragana-iroha',
        'i',
        'katakana',
        'katakana-iroha',
        'lower-alpha',
        'lower-armenian',
        'lower-greek',
        'lower-latin',
        'lower-roman',
        'none',
        'square',
        'upper-alpha',
        'upper-armenian',
        'upper-latin',
        'upper-roman',
    ];

    /**
     * Highest list counter value: one below the integer limit,
     * so that the next counter cannot overflow.
     *
     * @var int
     */
    protected const LIST_COUNTER_MAX = PHP_INT_MAX - 1;

    /**
     * Maximum number of entries of the DOM cache (see getHTMLDOM()).
     */
    protected const HTML_DOM_CACHE_SIZE = 32;

    /**
     * Maximum markup length, in bytes, of a DOM stored in the DOM cache.
     */
    protected const HTML_DOM_CACHE_MAX_LENGTH = 4096;

    /**
     * Maximum total number of DOM nodes stored in the DOM cache.
     */
    protected const HTML_DOM_CACHE_NODES = 2048;

    /**
     * Maximum number of entries of the declaration list cache (see parseHTMLStyleDeclarationMap()).
     */
    protected const HTML_STYLE_DECLARATION_CACHE_SIZE = 256;

    /**
     * Maximum length, in bytes, of a declaration list stored in the declaration list cache.
     */
    protected const HTML_STYLE_DECLARATION_CACHE_MAX_LENGTH = 1024;

    /**
     * Maximum total length, in bytes, of the declaration lists in the declaration list cache.
     */
    protected const HTML_STYLE_DECLARATION_CACHE_BYTES = 16_384;

    /**
     * Lowest list counter value: two above the integer limit,
     * so that the list start value cannot underflow.
     *
     * @var int
     */
    protected const LIST_COUNTER_MIN = PHP_INT_MIN + 2;

    /**
     * Default list types for unordered lists.
     *
     * @var array<string>
     */
    protected const LIST_DEF_ULTYPE = [
        'disc',
        'circle',
        'square',
    ];

    /**
     * Unicode glyphs for the unordered list markers.
     *
     * @var array<string, string>
     */
    protected const LIST_BULLET_GLYPH = [
        'disc' => "\u{2022}",
        'circle' => "\u{25E6}",
        'square' => "\u{25AA}",
    ];

    /**
     * HTML block tags.
     *
     * @var array<string>
     */
    protected const HTML_BLOCK_TAGS = [
        'blockquote',
        'br',
        'caption',
        'dd',
        'div',
        'dl',
        'figure',
        'figcaption',
        'dt',
        'h1',
        'h2',
        'h3',
        'h4',
        'h5',
        'h6',
        'hr',
        'li',
        'ol',
        'p',
        'pre',
        'table',
        'tcpdf',
        'th',
        'td',
        'tr',
        'ul',
    ];

    /**
     * HTML self-closing tags.
     *
     * @var array<string>
     */
    protected const HTML_SELF_CLOSING_TAGS = [
        'area',
        'base',
        'basefont',
        'br',
        'col',
        'hr',
        'img',
        'input',
        'link',
        'meta',
    ];

    /**
     * Supported CSS display values recognized by the HTML style parser.
     *
     * @var array<string>
     */
    protected const HTML_SUPPORTED_DISPLAY_VALUES = [
        'none',
        'inline',
        'block',
        'inline-block',
        'list-item',
        'table',
        'inline-table',
        'table-row-group',
        'table-header-group',
        'table-footer-group',
        'table-row',
        'table-column-group',
        'table-column',
        'table-cell',
        'table-caption',
    ];

    /**
     * Internal marker for a collapsible space that must survive whitespace collapsing.
     * It is turned back into a space by processHTMLDOMText() and is never rendered.
     */
    protected const HTML_KEPT_SPACE = "\u{E01F}";

    /**
     * PCRE character class matching every collapsible whitespace character,
     * that is any "\s" character except the non-breaking ones.
     */
    protected const HTML_COLLAPSIBLE_SPACE = '[^\S' . self::NO_BREAK_SPACE_CLASS . ']';

    /**
     * PCRE fragment matching a whole run of collapsible whitespace characters.
     */
    protected const HTML_COLLAPSIBLE_SPACE_RUN =
        '(?<!' . self::HTML_COLLAPSIBLE_SPACE . ')' . self::HTML_COLLAPSIBLE_SPACE . '+';

    /**
     * Inline tags rendered as atomic boxes: they end a sequence of collapsible spaces.
     *
     * @var array<string>
     */
    protected const HTML_ATOMIC_INLINE_TAGS = [
        'button',
        'img',
        'input',
        'select',
        'textarea',
    ];

    /**
     * HTML character replacements.
     *
     * @var array<string, string>
     */
    protected const HTML_REPLACEMENT_CHARS = [
        "\t" => ' ',
        "\0" => ' ',
        "\x0B" => ' ',
        "\\" => "\\\\",
    ];

    /**
     * HTML text transform cases.
     *
     * @var array<string, int>
     */
    protected const HTML_TEXT_TRANSFORM = [
        'capitalize' => \MB_CASE_TITLE,
        'uppercase' => \MB_CASE_UPPER,
        'lowercase' => \MB_CASE_LOWER,
    ];

    /**
     * Number of slim node views kept by getHTMLDOMNode().
     */
    protected const HTML_DOM_VIEW_CACHE_SIZE = 16;

    /**
     * Initial length in bytes of the text prefix measured to split a line with word spacing.
     */
    protected const HTML_SPACED_SPLIT_PREFIX = 128;

    /**
     * Tokens of the suffix of a compound selector: classes, ids, attribute selectors
     * and pseudo-classes.
     */
    protected const HTML_SELECTOR_TOKEN_PATTERN = '/(\.(?:\\\\.|[\p{L}\p{N}_-])++|#(?:\\\\.|[\p{L}\p{N}_-])++|\[[^\]]+\]|:{1,2}[a-zA-Z-]+(?:\([^\)]*\))?)/u';

    /**
     * Number of parsed CSS selectors kept by parseHTMLSelectorLastCompound().
     */
    protected const HTML_SELECTOR_PARSE_CACHE_SIZE = 1024;

    /**
     * Pseudo-classes that depend on the content after an element: a stylesheet using
     * one of them needs the final-tree CSS pass of getHTMLDOM().
     */
    protected const HTML_FINAL_TREE_PSEUDO_PATTERN = '/:(?:last-child|nth-last-child|only-child|last-of-type|nth-last-of-type|only-of-type|empty)(?![a-z-])/';

    /**
     * Line-height keys that a slim DOM node takes from its style source when set.
     *
     * @var array<string, true>
     */
    protected const HTML_LINE_HEIGHT_EXTRA_KEYS = [
        'line-height-absolute' => true,
        'line-height-font-size-basis' => true,
    ];

    /**
     * Keys of a slim DOM node that are not node properties.
     *
     * @var array<string, true>
     */
    protected const HTML_SLIM_ONLY_KEYS = [
        'slim' => true,
        'stylesrc' => true,
    ];

    /**
     * DOM properties that are inherited from parent elements.
     *
     * @var array<string>
     */
    protected const HTML_INHERITED_PROPERTIES = [
        'align',
        'bgcolor',
        'clip',
        'dir',
        'fgcolor',
        'fill',
        'font-size-adjust',
        'font-stretch',
        'font-variant',
        'fontname',
        'fontsize',
        'fontstyle',
        'hide',
        'letter-spacing',
        'line-height',
        'list-style-image',
        'list-style-position',
        'listtype',
        'orphans',
        'overflow-wrap',
        'quotes',
        'stroke',
        'strokecolor',
        'text-indent',
        'text-indent-each-line',
        'text-transform',
        'white-space',
        'widows',
        'word-break',
        'word-spacing',
    ];

    /**
     * HTML valid (supported) tags.
     *
     * @var string
     */
    protected const HTML_VALID_TAGS =
        '<marker/><a><b><blockquote><body><br><br/><code><dd><del><div><dl><dt><em>'
            . '<button><caption><col><colgroup><figure><figcaption><font><form>'
            . '<h1><h2><h3><h4><h5><h6><hr><hr/><html><i><img><input><label>'
            . '<li><ol><optgroup><option>'
            . '<p><pre><s><select><small><span><strike><strong><sub><sup><table><tablehead>'
            . '<tcpdf><td><textarea><tfoot><th><thead><tr><tt><u><ul>';

    /**
     * HTML generic regexp tag pattern.
     *
     * @var string
     */
    protected const HTML_TAG_PATTERN = '/(<[^>]+>)/';

    /**
     * Baseline drop of the HTML sub tag (and vertical-align: sub), as a ratio of the parent font size.
     *
     * @var float
     */
    protected const VERT_SHIFT_SUB = ((0.2 / 3.0) * 72.0) / 25.4;

    /**
     * Baseline raise of the HTML sup tag (and vertical-align: super), as a ratio of the parent font size.
     *
     * @var float
     */
    protected const VERT_SHIFT_SUP = (0.2 * 72.0) / 25.4;

    /**
     * Width wrapping tolerance in user units (mm).
     * Accounts for floating-point rounding errors in width calculations.
     *
     * @var float
     */
    protected const WIDTH_TOLERANCE = 0.01;

    /**
     * First code point of the CJK blocks (CJK Radicals Supplement): the CJK scripts,
     * kana, Hangul syllables and the fullwidth forms are at or above it.
     */
    protected const FIRST_CJK_ORD = 0x2E80;

    /**
     * Elements that carry their language on a structure element of their own, or that
     * hold no text.
     *
     * @var array<int, string>
     */
    protected const HTML_LANG_OWN_STRUCT_TAGS = [
        'a',
        'br',
        'hr',
        'img',
        'input',
        'select',
        'textarea',
        'button',
        'td',
        'th',
        'tr',
        'table',
        'tablehead',
        'li',
        'marker',
    ];

    /**
     * Maximum colspan or rowspan of a table cell.
     *
     * @var int
     */
    protected const HTML_TABLE_MAX_SPAN = 1000;

    /**
     * Engine default values used to resolve CSS `initial` in inline style parsing.
     *
     * Values are expressed as CSS declaration strings so existing property parsers
     * can process them without special-case branching.
     *
     * @var array<string, string>
     */
    protected const HTML_STYLE_INITIAL_VALUE_MAP = [
        'direction' => 'ltr',
        'display' => 'inline',
        'font-family' => 'helvetica',
        'font-size-adjust' => 'none',
        'list-style' => 'none',
        'list-style-type' => 'disc',
        'list-style-position' => 'outside',
        'list-style-image' => 'none',
        'text-indent' => '0',
        'text-transform' => 'none',
        'white-space' => 'normal',
        'word-break' => 'normal',
        'overflow-wrap' => 'normal',
        'font-size' => '10pt',
        'font-stretch' => 'normal',
        'letter-spacing' => 'normal',
        'word-spacing' => 'normal',
        'line-height' => 'normal',
        'font-weight' => 'normal',
        'font-style' => 'normal',
        'font-variant' => 'normal',
        'color' => 'black',
        'background-color' => 'transparent',
        'background' => 'transparent',
        'text-decoration' => 'none',
        'width' => '0',
        'height' => '0',
        'min-width' => 'auto',
        'min-height' => 'auto',
        'max-width' => 'none',
        'max-height' => 'none',
        'text-align' => 'left',
        'vertical-align' => 'baseline',
        'padding' => '0',
        'padding-top' => '0',
        'padding-right' => '0',
        'padding-bottom' => '0',
        'padding-left' => '0',
        'margin' => '0',
        'margin-top' => '0',
        'margin-right' => '0',
        'margin-bottom' => '0',
        'margin-left' => '0',
        'border' => 'none',
        'border-top' => 'none',
        'border-right' => 'none',
        'border-bottom' => 'none',
        'border-left' => 'none',
        'border-width' => '0',
        'border-top-width' => '0',
        'border-right-width' => '0',
        'border-bottom-width' => '0',
        'border-left-width' => '0',
        'border-style' => 'none',
        'border-color' => 'black',
        'border-radius' => '0',
        'border-top-left-radius' => '0',
        'border-top-right-radius' => '0',
        'border-bottom-right-radius' => '0',
        'border-bottom-left-radius' => '0',
        'border-collapse' => 'separate',
        'border-spacing' => '0',
        'overflow' => 'visible',
        'orphans' => '2',
        'page' => 'auto',
        'page-break-inside' => 'auto',
        'page-break-before' => 'auto',
        'page-break-after' => 'auto',
        'quotes' => 'auto',
        'break-inside' => 'auto',
        'break-before' => 'auto',
        'break-after' => 'auto',
        'widows' => '2',
    ];

    /**
     * Border radius longhand properties by corner key.
     *
     * @var array{TL: string, TR: string, BR: string, BL: string}
     */
    protected const HTML_BORDER_RADIUS_LONGHANDS = [
        'TL' => 'border-top-left-radius',
        'TR' => 'border-top-right-radius',
        'BR' => 'border-bottom-right-radius',
        'BL' => 'border-bottom-left-radius',
    ];

    /**
     * Border radius with four square corners.
     *
     * @var THTMLBorderRadius
     */
    protected const HTML_ZERO_BORDER_RADIUS = [
        'TL' => [['v' => 0.0, 'pct' => false], ['v' => 0.0, 'pct' => false]],
        'TR' => [['v' => 0.0, 'pct' => false], ['v' => 0.0, 'pct' => false]],
        'BR' => [['v' => 0.0, 'pct' => false], ['v' => 0.0, 'pct' => false]],
        'BL' => [['v' => 0.0, 'pct' => false], ['v' => 0.0, 'pct' => false]],
    ];

    /**
     * CSS properties read by the style parsers whose value is inherited by default.
     *
     * @var array<string, true>
     */
    protected const HTML_STYLE_INHERITED_CSS_PROPERTIES = [
        'border-collapse' => true,
        'border-spacing' => true,
        'caption-side' => true,
        'color' => true,
        'direction' => true,
        'empty-cells' => true,
        'font' => true,
        'font-family' => true,
        'font-size' => true,
        'font-size-adjust' => true,
        'font-stretch' => true,
        'font-style' => true,
        'font-variant' => true,
        'font-weight' => true,
        'letter-spacing' => true,
        'line-height' => true,
        'list-style' => true,
        'list-style-image' => true,
        'list-style-position' => true,
        'list-style-type' => true,
        'orphans' => true,
        'overflow-wrap' => true,
        'quotes' => true,
        'text-align' => true,
        'text-indent' => true,
        'text-transform' => true,
        'visibility' => true,
        'white-space' => true,
        'widows' => true,
        'word-break' => true,
        'word-spacing' => true,
    ];

    /**
     * Length properties checked by dropHTMLStyleInvalidLengths(): the keywords each one
     * accepts besides a value with a number, and the maximum number of values.
     *
     * @var array<string, array{0: array<int, string>, 1: int}>
     */
    protected const HTML_STYLE_LENGTH_KEYWORDS = [
        'border-bottom-width' => [['thin', 'medium', 'thick'], 1],
        'border-left-width' => [['thin', 'medium', 'thick'], 1],
        'border-right-width' => [['thin', 'medium', 'thick'], 1],
        'border-spacing' => [[], 2],
        'border-top-width' => [['thin', 'medium', 'thick'], 1],
        'border-width' => [['thin', 'medium', 'thick'], 4],
        'bottom' => [['auto'], 1],
        'font-size' => [
            ['xx-small', 'x-small', 'small', 'medium', 'large', 'x-large', 'xx-large', 'smaller', 'larger'],
            1,
        ],
        'height' => [['auto'], 1],
        'left' => [['auto'], 1],
        'letter-spacing' => [['normal'], 1],
        'line-height' => [['normal'], 1],
        'margin' => [['auto'], 4],
        'margin-bottom' => [['auto'], 1],
        'margin-left' => [['auto'], 1],
        'margin-right' => [['auto'], 1],
        'margin-top' => [['auto'], 1],
        'max-height' => [['none'], 1],
        'max-width' => [['none'], 1],
        'min-height' => [['auto'], 1],
        'min-width' => [['auto'], 1],
        'padding' => [[], 4],
        'padding-bottom' => [[], 1],
        'padding-left' => [[], 1],
        'padding-right' => [[], 1],
        'padding-top' => [[], 1],
        'right' => [['auto'], 1],
        'top' => [['auto'], 1],
        'width' => [['auto'], 1],
        'word-spacing' => [['normal'], 1],
    ];

    /**
     * Typoe of symbol used for HTML unordered list items.
     *
     * @var string
     */
    protected string $ullidot = '!';

    /**
     * Monospaced font applied to <pre>, <code> and <tt> elements when the author
     * has not set an explicit font-family. Defaults to the standard-14 Courier;
     * set an embedded font with setHTMLMonospaceFont() for PDF/UA output, which
     * requires every font to be embedded.
     *
     * @var string
     */
    protected string $monospaceFontName = self::FONT_MONO;

    /**
     * Custom vertical spacing overrides for HTML block tags.
     * Structure: [ tagname => [ 0 => ['h' => float, 'n' => int], 1 => ['h' => float, 'n' => int] ] ]
     * Index 0 = before-open spacing, index 1 = after-close spacing.
     *
     * @var array<string, array<int, array{h?: float|int, n?: int}>>
     */
    protected array $tagvspaces = [];

    /**
     * Cache of intrinsic image dimensions by resolved image source.
     *
     * @var array<string, array{width: float, height: float}|null>
     */
    protected array $htmlImageIntrinsicSizeCache = [];

    /**
     * Random key of the HMAC that signs the TCPDF tag payloads of this instance.
     */
    protected string $htmlTcpdfTagKey = '';

    /**
     * Objects drawn by TCPDF tags, keyed by the image source that places them.
     *
     * @var array<string, THTMLTcpdfObject>
     */
    protected array $htmlTcpdfObjects = [];

    /**
     * Image sources of the TCPDF tag objects, keyed by the tag payload.
     *
     * @var array<string, string>
     */
    protected array $htmlTcpdfObjectSources = [];

    /**
     * Number of active HTML render passes whose output is discarded.
     */
    protected int $htmlDiscardDepth = 0;

    /**
     * Encoded names of the named destinations set from HTML id attributes by the
     * outermost HTML cell, in creation order.
     *
     * @var list<string>
     */
    protected array $htmlDestLog = [];

    /**
     * Number of active getHTMLCell() and addHTMLCell() calls.
     */
    protected int $htmlCellDepth = 0;

    /**
     * Enable optional raster downscaling during HTML image import.
     */
    protected bool $htmlImageImportResize = false;
}
