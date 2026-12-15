<?php

declare(strict_types=1);

/**
 * Text.php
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

use Com\Tecnick\Pdf\Exception as PdfException;
use Com\Tecnick\Pdf\Font\Stack as ObjFont;
use Com\Tecnick\Pdf\Page\Settings as PageSettings;
use Com\Tecnick\Pdf\Shaping\ShapedContent;
use Com\Tecnick\Pdf\Shaping\ShapedRun;
use Com\Tecnick\Unicode\Bidi;
use Com\Tecnick\Unicode\Data\Constant as UnicodeConstant;
use Com\Tecnick\Unicode\Data\LineBreak;
use Com\Tecnick\Unicode\Data\Type as UnicodeType;
use Com\Tecnick\Unicode\Substitution;
use Com\Tecnick\Unicode\TextDirection;

/**
 * Com\Tecnick\Pdf\Text
 *
 * Text PDF data
 *
 * @category  Library
 * @package   Pdf
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2002-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf
 *
 * @phpstan-import-type TTextDims from \Com\Tecnick\Pdf\Font\Stack
 * @phpstan-import-type TTextSplit from \Com\Tecnick\Pdf\Font\Stack
 * @phpstan-import-type StyleDataOpt from \Com\Tecnick\Pdf\Cell
 * @phpstan-import-type TCellDef from \Com\Tecnick\Pdf\Cell
 * @phpstan-import-type PageInputData from \Com\Tecnick\Pdf\Page\Box
 * @phpstan-import-type PageData from \Com\Tecnick\Pdf\Page\Box
 * @phpstan-import-type TFontMetric from \Com\Tecnick\Pdf\Font\Stack
 * @phpstan-import-type TBBox from \Com\Tecnick\Pdf\Base
 * @phpstan-import-type TFourFloat from \Com\Tecnick\Pdf\Base
 * @phpstan-import-type TStackUnitBBox from \Com\Tecnick\Pdf\Base
 * @phpstan-import-type TPdfUaStructElem from \Com\Tecnick\Pdf\Base
 * @phpstan-import-type TPdfUaStructKid from \Com\Tecnick\Pdf\Base
 *
 * @phpstan-type TextCellStyles array{
 *          all?: StyleDataOpt, // One style applied to all four borders.
 *          L?: StyleDataOpt, // Left border style.
 *          T?: StyleDataOpt, // Top border style.
 *          R?: StyleDataOpt, // Right border style.
 *          B?: StyleDataOpt, // Bottom border style.
 *      }
 * @phpstan-type TextCellStylesLegacy array{
 *          all?: StyleDataOpt, // One style applied to all four borders.
 *          0?: StyleDataOpt, // Top border style (legacy numeric side index).
 *          1?: StyleDataOpt, // Right border style (legacy numeric side index).
 *          2?: StyleDataOpt, // Bottom border style (legacy numeric side index).
 *          3?: StyleDataOpt, // Left border style (legacy numeric side index).
 *      }
 * @phpstan-type TextCellStylesInput TextCellStyles|TextCellStylesLegacy
 *
 * @phpstan-type TTextCellStyle array{
 *          'strokewidth': float,
 *          'wordspacing': float,
 *          'leading': float,
 *          'rise': float,
 *          'jlast': bool,
 *          'fill': bool,
 *          'stroke': bool,
 *          'underline': bool,
 *          'linethrough': bool,
 *          'overline': bool,
 *          'clip': bool,
 *          'shadow': ?TextShadow,
 *      }
 *
 * @phpstan-type TTextCellFlow array{
 *          'pid': int,
 *          'posx': float,
 *          'posy': float,
 *          'width': float,
 *          'height': float,
 *          'offset': float,
 *          'linespace': float,
 *          'valign': string,
 *          'halign': string,
 *          'cell': TCellDef,
 *          'styles': array<int|string, StyleDataOpt>,
 *          'drawcell': bool,
 *          'ordarr': array<int, int>,
 *          'dim': TTextDims,
 *          'bidi': TBidiLevels,
 *          'basertl': bool,
 *          'prefit': bool,
 *          'prefitwidth': float,
 *          'prefitlines': array<int, TextLinePos>,
 *          'fontprefix': string,
 *          'ascent': float,
 *          'fontheight': float,
 *          'fontheightpts': float,
 *      }
 *
 * @phpstan-type TTextLinesBBox array{
 *          'has': bool,
 *          'glyphs': bool,
 *          'minx': float,
 *          'miny': float,
 *          'maxx': float,
 *          'maxy': float,
 *      }
 *
 * @phpstan-type TextShadow array{
 *          'xoffset': float,
 *          'yoffset': float,
 *          'opacity': float,
 *          'mode': string,
 *          'color': string,
 *      }
 *
 * @phpstan-type TextLinePos array{
 *          'pos': int,
 *          'chars': int,
 *          'spaces': int,
 *          'septype': string,
 *          'totwidth': float,
 *          'totspacewidth': float,
 *          'words': int,
 *      }
 *
 * @phpstan-type TBidiLevels array{
 *          'level': array<int, int>,
 *          'pel': array<int, int>,
 *      }
 *
 * @phpstan-type TPageAliasMark array{
 *          'kind': string,
 *          'mode': string,
 *          'digits': array<int, string>,
 *          'dwidth': array<int, float>,
 *          'awidth': float,
 *          'literal': string,
 *          'aliases': array<int, int>,
 *      }
 *
 * @SuppressWarnings("PHPMD.DepthOfInheritance")
 */
abstract class Text extends \Com\Tecnick\Pdf\Cell
{
    /**
     * Tiny tolerance in internal points for line-fit comparisons.
     * Prevents floating-point boundary artifacts from forcing spurious wraps.
     */
    protected const LINE_FIT_EPSILON = 1.0E-7;

    /**
     * Bidi levels of a text that needs no reordering (left-to-right only).
     *
     * @var TBidiLevels
     */
    protected const BIDI_NONE = [
        'level' => [],
        'pel' => [],
    ];

    /**
     * Lower bound for text-cell horizontal compression (percentage).
     */
    protected const TEXTCELL_MIN_STRETCH = 50.0;

    /**
     * Readable lower bound for text-cell auto-fit font size in points.
     */
    protected const TEXTCELL_MIN_FONTSIZE = 4.0;

    /**
     * Divisor of the font size giving the stroke width of the synthetic bold.
     */
    protected const SYNTHETIC_BOLD_DIVISOR = 30.0;

    /**
     * Slant of the synthetic italic in degrees.
     */
    protected const SYNTHETIC_ITALIC_ANGLE = 11.0;

    /**
     * WORD JOINER code point.
     */
    protected const WORD_JOINER = 0x2060;

    /**
     * Page number aliases, keyed by kind: PN = page number, PT = total pages of the group.
     *
     * @var array<string, string>
     */
    protected const PAGE_ALIASES = [
        'PN' => PageSettings::PAGE_NUM,
        'PT' => PageSettings::PAGE_TOT,
    ];

    /**
     * Start of the placeholder string operand written for a page number alias.
     * The escaped strings never contain it: an unescaped '(' starts a string, and
     * escapeString() never writes a backslash before '#'.
     */
    protected const PAGE_ALIAS_MARK = '(\\#A';

    /**
     * Pattern matching a page number alias placeholder and capturing its mark ID.
     */
    protected const PAGE_ALIAS_MARK_REGEX = '/\\(\\\\#A(\\d+)\\\\#\\)/';

    /**
     * Lowest code point with Line_Break class ID (see LineBreak::RANGES).
     */
    protected const FIRST_IDEOGRAPHIC_ORD = 0x1B5C;

    /**
     * Line_Break classes of the ideographic characters, which allow a line break before
     * and after them.
     *
     * @var array<string, bool>
     */
    protected const IDEOGRAPHIC_CLASSES = [
        'ID' => true,
        'H2' => true,
        'H3' => true,
    ];

    /**
     * Line_Break classes that may not start a line: closing punctuation, exclamation and
     * interrogation, infix separators, non-starters, small kana, inseparables and quotation marks.
     *
     * @var array<string, bool>
     */
    protected const NO_LINE_START_CLASSES = [
        'CL' => true,
        'CP' => true,
        'EX' => true,
        'IS' => true,
        'NS' => true,
        'CJ' => true,
        'IN' => true,
        'QU' => true,
    ];

    /**
     * Line_Break classes that may not end a line: opening punctuation and quotation marks.
     *
     * @var array<string, bool>
     */
    protected const NO_LINE_END_CLASSES = [
        'OP' => true,
        'QU' => true,
    ];

    /**
     * Joiners: ZERO WIDTH NON-JOINER and ZERO WIDTH JOINER.
     *
     * @var array<int, bool>
     */
    protected const JOINER_ORD = [
        0x200C => true,
        0x200D => true,
    ];

    /**
     * Bidirectional types of the code points next to which no ideographic line break is
     * added: spaces and separators, which already allow one, and combining marks.
     *
     * @var array<string, bool>
     */
    protected const NO_IDEOGRAPHIC_BREAK_TYPES = [
        'WS' => true,
        'S' => true,
        'B' => true,
        'NSM' => true,
    ];

    /**
     * Hyphens after which a line may break when they join two letters: HYPHEN-MINUS
     * (Line_Break HY), ARMENIAN HYPHEN, HYPHEN, FIGURE DASH and EN DASH (Line_Break BA).
     * NON-BREAKING HYPHEN (U+2011) is not listed: it never allows a break.
     *
     * @var array<int, bool>
     */
    protected const HYPHEN_BREAK_ORD = [
        0x002D => true, // HYPHEN-MINUS
        0x058A => true, // ARMENIAN HYPHEN
        0x2010 => true, // HYPHEN
        0x2012 => true, // FIGURE DASH
        0x2013 => true, // EN DASH
    ];

    /**
     * Code points that are never rendered: SOFT HYPHEN (rendered as a hyphen only at the
     * end of a line), ZERO WIDTH SPACE, WORD JOINER and ZERO WIDTH NO-BREAK SPACE.
     *
     * @var array<int, bool>
     */
    protected const INVISIBLE_ORD = [
        0x00AD => true, // SOFT HYPHEN
        0x200B => true, // ZERO WIDTH SPACE
        0x2060 => true, // WORD JOINER
        0xFEFF => true, // ZERO WIDTH NO-BREAK SPACE
    ];

    /**
     * Code points that never provide a line break opportunity:
     * Unicode Line_Break GL (glue) and WJ (word joiner).
     *
     * @var array<int, bool>
     */
    protected const NO_BREAK_ORD = [
        0x00A0 => true, // NO-BREAK SPACE
        0x180E => true, // MONGOLIAN VOWEL SEPARATOR
        0x2007 => true, // FIGURE SPACE
        0x202F => true, // NARROW NO-BREAK SPACE
        0x2060 => true, // WORD JOINER
        0xFEFF => true, // ZERO WIDTH NO-BREAK SPACE
    ];

    /**
     * PCRE character class fragment listing the NO_BREAK_ORD code points
     * that "\s" matches under the "u" modifier.
     */
    protected const NO_BREAK_SPACE_CLASS = '\x{00A0}\x{180E}\x{2007}\x{202F}';

    /**
     * Unicode ligature codepoints that require /ActualText in PDF/UA mode,
     * mapped to their decomposed UTF-8 text equivalents.
     *
     * @var array<int, string>
     */
    protected const LIGATURE_MAP = [
        0xFB00 => 'ff',
        0xFB01 => 'fi',
        0xFB02 => 'fl',
        0xFB03 => 'ffi',
        0xFB04 => 'ffl',
        0xFB05 => 'st',
        0xFB06 => 'st',
        0x0132 => 'IJ',
        0x0133 => 'ij',
    ];

    /**
     * Maximum number of entries of the string width cache.
     */
    protected const STRING_WIDTH_CACHE_SIZE = 512;

    /**
     * The array of hyphenation patterns used for text processing.
     *
     * @var array<string, string> Array of hyphenation patterns.
     */
    protected array $hyphen_patterns = [];

    /**
     * Cache of the string widths in points, by font state, text options and text.
     *
     * @var array<string, float>
     */
    protected array $stringWidthCache = [];

    /**
     * Maximum number of entries of the prepared text cache.
     */
    protected const PREPARED_TEXT_CACHE_SIZE = 64;

    /**
     * Maximum total key length, in bytes, of the prepared text cache.
     */
    protected const PREPARED_TEXT_CACHE_BYTES = 16_384;

    /**
     * Results of prepareText(): cleaned text, codepoints, dimensions, base direction, Bidi
     * levels and the warnings raised, indexed by getPreparedTextKey().
     *
     * @var array<string, array{string, array<int, int>, TTextDims, bool, TBidiLevels, list<string>}>
     */
    protected array $preparedText = [];

    /**
     * Total key length, in bytes, of the prepared text cache.
     */
    protected int $preparedTextBytes = 0;

    /**
     * Warning messages recorded since a capture started (see prepareText()), or null when
     * no capture is active.
     *
     * @var ?list<string>
     */
    protected ?array $warningCapture = null;

    /**
     * Default value for $dim array.
     *
     * @var TTextDims
     */
    protected const DIM_DEFAULT = [
        'chars' => 0,
        'spaces' => 0,
        'words' => 0,
        'totwidth' => 0.0,
        'totspacewidth' => 0.0,
        'split' => [],
    ];

    /**
     * Default empty bounding box value.
     *
     * @var TBBox
     */
    protected const BBOX_DEFAULT = [
        'x' => 0.0,
        'y' => 0.0,
        'w' => 0.0,
        'h' => 0.0,
    ];

    /**
     * If true, ZERO-WIDTH-SPACE characters are automatically added
     * to the text to allow line breaking after some non-letter characters.
     *
     * @var bool
     */
    protected bool $autozerowidthbreaks = false;

    /**
     * If true, ZERO-WIDTH-SPACE characters are added to the text at the line break
     * opportunities around the ideographic characters (UAX #14).
     */
    protected bool $ideographicbreaks = true;

    /**
     * If true, ZERO-WIDTH-SPACE characters are added to the text after the hyphens
     * that join two letters (UAX #14).
     */
    protected bool $hyphenbreaks = true;

    /**
     * If true, a word wider than the line is broken between two characters instead of
     * overflowing the line.
     */
    protected bool $wordbreakfallback = true;

    /**
     * Synthetic style rendering parameters, indexed by the style to synthesize.
     *
     * @var array<string, array{bold: bool, shear: float}>
     */
    protected array $synthstyle = [];

    /**
     * If true, outTextLines() writes a word separator before the first line.
     * Set by callers whose text follows a word break that was removed from it.
     */
    protected bool $textLeadSeparator = false;

    /**
     * If true, outTextLines() writes a word separator after the last line.
     * Set by callers whose text is followed by a word break that was removed from it.
     */
    protected bool $textTrailSeparator = false;

    /**
     * If true, outTextLines() moves the first line start right by the offset for any
     * base direction. Set by callers whose offset is a left-to-right cursor position.
     */
    protected bool $textOffsetFromLeft = false;

    /**
     * If true, outTextLines() shortens the first line at its right side by the offset for
     * any base direction. Set by callers whose offset is a right-to-left cursor position.
     */
    protected bool $textOffsetFromRight = false;

    /**
     * Width (internal points) of the content that follows the last line of a centered
     * or right-aligned text with more than one line, on the same line. outTextLines()
     * aligns that last line together with it. Set by callers whose text is followed by
     * other inline content.
     */
    protected float $textLastLineTrail = 0.0;

    /**
     * Number of lines with glyphs written by outTextLines().
     */
    protected int $textGlyphLines = 0;

    /**
     * Bounding boxes of the lines with glyphs written by outTextLines(), in writing
     * order; the width includes the word spacing. Recorded only when the list is not null.
     *
     * @var ?list<TBBox>
     */
    protected ?array $textLineBBoxes = null;

    /**
     * Word spacing in internal points that splitLines() adds to each space of a line
     * when it fits the words on the line.
     */
    protected float $textSplitWordSpacing = 0.0;

    /**
     * Horizontal alignment of the text line being written, used to place the width
     * difference between a page number alias and its value:
     * L = none (the line gets shorter), C = half before the line, R = all before the line,
     * J = after each alias.
     */
    protected string $textAliasAlign = 'L';

    /**
     * Page number alias marks, keyed by mark ID.
     *
     * Kinds: PN and PT (alias written in a text string, 'literal' holds its escaped
     * codes), LINE (shift at the start of a line holding the 'aliases' marks), TEXT
     * (marked-content /ActualText, 'literal' holds its UTF-8 text).
     *
     * @var array<int, TPageAliasMark>
     */
    protected array $pageAliasMarks = [];

    /**
     * Escaped character codes of the digits 0..9, keyed by font key.
     *
     * @var array<string, array<int, string>>
     */
    protected array $pageAliasDigits = [];

    /**
     * Returns the PDF code to render a text block inside a rectangular cell.
     *
     * @param string      $txt         Text string to be processed.
     * @param float       $posx        Abscissa of upper-left corner.
     * @param float       $posy        Ordinate of upper-left corner.
     * @param float       $width       Width.
     * @param float       $height      Height.
     * @param float       $offset      Horizontal offset to apply to the line start.
     * @param float       $linespace   Additional space to add between lines.
     * @param string|TextVAlign $valign Text vertical alignment inside the cell: T=top; C=center; B=bottom (or enum case).
     * @param string|TextHAlign $halign Text horizontal alignment inside the cell: L=left; C=center; R=right; J=justify (or enum).
     * @param ?TCellDef   $cell        Optional to overwrite cell parameters for padding, margin etc.
     *                                 The margin and padding values are in points.
     * @param TextCellStylesInput $styles Cell border styles (see: getCurrentStyleArray).
     * @param float       $strokewidth Stroke width.
     * @param float       $wordspacing Word spacing (use it only when justify == false).
     * @param float       $leading     Leading.
     * @param float       $rise        Text rise.
     * @param bool        $jlast       If true does not justify the last line when $halign == J.
     * @param bool        $fill        If true fills the text.
     * @param bool        $stroke      If true stroke the text.
     * @param bool        $underline   If true underline the text.
     * @param bool        $linethrough If true line through the text.
     * @param bool        $overline    If true overline the text.
     * @param bool        $clip        If true activate clipping mode.
     * @param bool        $drawcell    If true draw the cell border.
     * @param string|TextDirection $forcedir    If 'R' forces RTL, if 'L' forces LTR.
     * @param ?TextShadow $shadow      Text shadow parameters.
     * @param string|TextFitMode $fit  Option to fit the overflowing text in the given cell dimensions (or enum case).
     *                                 Supported values:
     *                                 - '': disabled (default)
     *                                 - 'T': truncate text to fit width and height
     *                                 - 'S': compress horizontally to best fit width
     *                                 - 'F': decrease font size only when text is too large
     *
     * @return string
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     */
    public function getTextCell(
        string $txt,
        float $posx = 0,
        float $posy = 0,
        float $width = 0,
        float $height = 0,
        float $offset = 0,
        float $linespace = 0,
        string|TextVAlign $valign = 'C',
        string|TextHAlign $halign = 'C',
        ?array $cell = null,
        array $styles = [],
        float $strokewidth = 0,
        float $wordspacing = 0,
        float $leading = 0,
        float $rise = 0,
        bool $jlast = true,
        bool $fill = true,
        bool $stroke = false,
        bool $underline = false,
        bool $linethrough = false,
        bool $overline = false,
        bool $clip = false,
        bool $drawcell = true,
        string|TextDirection $forcedir = '',
        ?array $shadow = null,
        string|TextFitMode $fit = '',
    ): string {
        $valign = $valign instanceof TextVAlign ? $valign->value : $valign;
        $halign = $halign instanceof TextHAlign ? $halign->value : $halign;

        if ($txt === '') {
            return '';
        }

        $ordarr = [];
        $dim = self::DIM_DEFAULT;
        $baseRtl = false;
        $bidi = self::BIDI_NONE;
        $this->prepareText($txt, $ordarr, $dim, $forcedir, $baseRtl, $bidi);
        $txt_pwidth = $dim['totwidth'];

        $cell = $this->adjustMinCellPadding($styles, $cell);

        $pntx = $this->toPoints($posx);

        $cell_pwidth = $this->toPoints($width);
        if ($width <= 0) {
            $cell_pwidth = \min($this->cellMaxWidth($pntx, $cell), $this->cellMinWidth($txt_pwidth, $halign, $cell));
        }

        $txt_pwidth = $this->textMaxWidth($cell_pwidth, $cell);

        $cell_pheight = $this->toPoints($height);
        $offset_points = $this->toPoints($offset);
        $linespace_points = $this->toPoints($linespace);

        $fit_state = $this->resolveTextCellFitState(
            $fit,
            $ordarr,
            $dim,
            $txt_pwidth,
            $cell_pheight - $cell['padding']['T'] - $cell['padding']['B'],
            $offset_points,
            $linespace_points,
            $bidi,
        );
        $ordarr = $fit_state['ordarr'];
        $bidi = $fit_state['bidi'];
        $dim = $fit_state['dim'];
        $lines = $fit_state['lines'];
        $txt_pheight = $fit_state['txtheight'];
        $line_width_points = $fit_state['line_width_points'];
        $fontout_prefix = $fit_state['fontout_prefix'];
        if ($height <= 0 || $width <= 0) {
            $cell_pheight = $this->cellMinHeight($txt_pheight, $valign, $cell);
        }

        $curfont = $this->font->getCurrentFont();
        $fontAscentVal = $curfont['ascent'];
        $fontascent = $this->toUnit($fontAscentVal);
        $line_width = $this->toUnit($line_width_points);

        $pnty = $this->toYPoints($posy);
        $cell_pnty = $pnty - $cell['margin']['T'];

        $txt_pnty = $this->textVPosFromCell($cell_pnty, $cell_pheight, $txt_pheight, $valign, $cell);

        $cell_pntx = $this->cellHPos($pntx, $cell_pwidth, 'L', $cell);
        $txt_pntx = $this->textHPosFromCell($cell_pntx, $cell_pwidth, $line_width_points, $halign, $cell);

        $txt_out = '';
        $result = '';
        try {
            $txt_out = $this->outTextLines(
                $ordarr,
                $lines,
                $this->toUnit($txt_pntx),
                $this->toYUnit($txt_pnty),
                $line_width,
                $offset,
                $fontascent,
                $linespace,
                $strokewidth,
                $wordspacing,
                $leading,
                $rise,
                $halign,
                $jlast,
                $fill,
                $stroke,
                $underline,
                $linethrough,
                $overline,
                $clip,
                $shadow,
                $baseRtl,
                $bidi,
            );

            if ($fontout_prefix !== '') {
                $txt_out = $fontout_prefix . $txt_out;
            }

            $this->pushTextCellBBox($cell_pntx, $cell_pnty, $cell_pwidth, $cell_pheight);

            if (!$drawcell) {
                $result = $txt_out;
            } else {
                $cell_out = $this->drawCell($cell_pntx, $cell_pnty, $cell_pwidth, $cell_pheight, $styles, $cell);
                $result = $cell_out . $txt_out;
            }
        } finally {
            $fontout_suffix = $this->restoreTextCellFitFont(
                $fit_state['restore_font'],
                $fit_state['restore_font_output'],
                $fit_state['fontout_restore'],
            );
        }

        if ($fontout_suffix !== '') {
            return $result . $fontout_suffix;
        }

        return $result;
    }

    /**
     * Adds a text block inside a rectangular cell using absolute page coordinates.
     * Accounts for automatic line, page and region breaks.
     *
     * @param string      $txt         Text string to be processed.
     * @param int         $pid         Page index. Omit or set it to -1 for the current page ID.
     * @param float       $posx        Abscissa of upper-left corner.
     * @param float       $posy        Ordinate of upper-left corner.
     * @param float       $width       Width.
     * @param float       $height      Height.
     * @param float       $offset      Horizontal offset to apply to the line start.
     * @param float       $linespace   Additional space to add between lines.
     * @param string|TextVAlign $valign Text vertical alignment inside the cell: T=top; C=center; B=bottom (or enum case).
     * @param string|TextHAlign $halign Text horizontal alignment inside the cell: L=left; C=center; R=right; J=justify (or enum).
     * @param ?TCellDef   $cell        Optional to overwrite cell parameters for padding, margin etc.
     *                                 The margin and padding values are in points.
     * @param TextCellStylesInput $styles Cell border styles (see: getCurrentStyleArray).
     * @param float       $strokewidth Stroke width.
     * @param float       $wordspacing Word spacing (use it only when justify == false).
     * @param float       $leading     Leading.
     * @param float       $rise        Text rise.
     * @param bool        $jlast       If true does not justify the last line when $halign == J.
     * @param bool        $fill        If true fills the text.
     * @param bool        $stroke      If true stroke the text.
     * @param bool        $underline   If true underline the text.
     * @param bool        $linethrough If true line through the text.
     * @param bool        $overline    If true overline the text.
     * @param bool        $clip        If true activate clipping mode.
     * @param bool        $drawcell    If true draw the cell border.
     * @param string|TextDirection $forcedir    If 'R' forces RTL, if 'L' forces LTR.
     * @param ?TextShadow $shadow      Text shadow parameters.
     * @param string|TextFitMode $fit  Option to fit the overflowing text in the given cell dimensions (or enum case).
     *                                 Supported values:
     *                                 - '': disabled (default)
     *                                 - 'T': truncate text to fit width and height
     *                                 - 'S': compress horizontally to best fit width
     *                                 - 'F': decrease font size only when text is too large
     *
     * @return void
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     */
    public function addTextCellXY(
        string $txt,
        int $pid = -1,
        float $posx = 0,
        float $posy = 0,
        float $width = 0,
        float $height = 0,
        float $offset = 0,
        float $linespace = 0,
        string|TextVAlign $valign = 'T',
        string|TextHAlign $halign = '',
        ?array $cell = null,
        array $styles = [],
        float $strokewidth = 0,
        float $wordspacing = 0,
        float $leading = 0,
        float $rise = 0,
        bool $jlast = true,
        bool $fill = true,
        bool $stroke = false,
        bool $underline = false,
        bool $linethrough = false,
        bool $overline = false,
        bool $clip = false,
        bool $drawcell = true,
        string|TextDirection $forcedir = '',
        ?array $shadow = null,
        string|TextFitMode $fit = '',
    ): void {
        $region = $this->page->getRegion($pid);
        $rposx = $posx - $region['RX'];
        $rposy = $posy - $region['RY'];
        $this->addTextCell(
            $txt,
            $pid,
            $rposx,
            $rposy,
            $width,
            $height,
            $offset,
            $linespace,
            $valign,
            $halign,
            $cell,
            $styles,
            $strokewidth,
            $wordspacing,
            $leading,
            $rise,
            $jlast,
            $fill,
            $stroke,
            $underline,
            $linethrough,
            $overline,
            $clip,
            $drawcell,
            $forcedir,
            $shadow,
            $fit,
        );
    }

    /**
     * Adds a text block inside a rectangular cell using relative coordinates.
     * Accounts for automatic line, page and region breaks.
     *
     * @param string      $txt         Text string to be processed.
     * @param int         $pid         Page index. Omit or set it to -1 for the current page ID.
     * @param float       $posx        Abscissa of upper-left corner relative to the region origin X coordinate.
     * @param float       $posy        Ordinate of upper-left corner relative to the region origin Y coordinate.
     * @param float       $width       Width.
     * @param float       $height      Height.
     * @param float       $offset      Horizontal offset to apply to the line start.
     * @param float       $linespace   Additional space to add between lines.
     * @param string|TextVAlign $valign Text vertical alignment inside the cell: T=top; C=center; B=bottom (or enum case).
     * @param string|TextHAlign $halign Text horizontal alignment inside the cell: L=left; C=center; R=right; J=justify (or enum).
     * @param ?TCellDef   $cell        Optional to overwrite cell parameters for padding, margin etc.
     *                                 The margin and padding values are in points.
     * @param TextCellStylesInput $styles Cell border styles (see: getCurrentStyleArray).
     * @param float       $strokewidth Stroke width.
     * @param float       $wordspacing Word spacing (use it only when justify == false).
     * @param float       $leading     Leading.
     * @param float       $rise        Text rise.
     * @param bool        $jlast       If true does not justify the last line when $halign == J.
     * @param bool        $fill        If true fills the text.
     * @param bool        $stroke      If true stroke the text.
     * @param bool        $underline   If true underline the text.
     * @param bool        $linethrough If true line through the text.
     * @param bool        $overline    If true overline the text.
     * @param bool        $clip        If true activate clipping mode.
     * @param bool        $drawcell    If true draw the cell border.
     * @param string|TextDirection $forcedir    If 'R' forces RTL, if 'L' forces LTR.
     * @param ?TextShadow $shadow      Text shadow parameters.
     * @param string|TextFitMode $fit  Option to fit the overflowing text in the given cell dimensions (or enum case).
     *                                 Supported values:
     *                                 - '': disabled (default)
     *                                 - 'T': truncate text to fit width and height
     *                                 - 'S': compress horizontally to best fit width
     *                                 - 'F': decrease font size only when text is too large
     *
     * @return void
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     */
    public function addTextCell(
        string $txt,
        int $pid = -1,
        float $posx = 0,
        float $posy = 0,
        float $width = 0,
        float $height = 0,
        float $offset = 0,
        float $linespace = 0,
        string|TextVAlign $valign = 'T',
        string|TextHAlign $halign = '',
        ?array $cell = null,
        array $styles = [],
        float $strokewidth = 0,
        float $wordspacing = 0,
        float $leading = 0,
        float $rise = 0,
        bool $jlast = true,
        bool $fill = true,
        bool $stroke = false,
        bool $underline = false,
        bool $linethrough = false,
        bool $overline = false,
        bool $clip = false,
        bool $drawcell = true,
        string|TextDirection $forcedir = '',
        ?array $shadow = null,
        string|TextFitMode $fit = '',
    ): void {
        $valign = $valign instanceof TextVAlign ? $valign->value : $valign;
        $halign = $halign instanceof TextHAlign ? $halign->value : $halign;

        if ($txt === '') {
            return;
        }

        // select the specified page ID
        $implicitCurrentPage = $pid < 0;
        $cpid = (int) $this->page->getPageId();
        if ($pid < 0) {
            $pid = $cpid;
        } else {
            $this->setCurrentPage($pid);
        }

        if ($halign === '') {
            $halign = $this->rtl ? 'R' : 'L';
        }

        $cstyles = $this->getTextCellStyles($styles, $drawcell);

        $ordarr = [];
        $dim = self::DIM_DEFAULT;
        $baseRtl = false;
        $bidi = self::BIDI_NONE;
        $this->prepareText($txt, $ordarr, $dim, $forcedir, $baseRtl, $bidi);

        $cell = $this->adjustMinCellPadding($cstyles, $cell);

        $cell_pntw = $this->toPoints($width);
        $cell_pnth = $this->toPoints($height);
        $fit_txt_pwidth = $this->textMaxWidth($cell_pntw, $cell);

        $fit_state = $this->resolveTextCellFitState(
            $fit,
            $ordarr,
            $dim,
            $fit_txt_pwidth,
            $cell_pnth - $cell['padding']['T'] - $cell['padding']['B'],
            $this->toPoints($offset),
            $this->toPoints($linespace),
            $bidi,
        );

        $curfont = $this->font->getCurrentFont();
        $flow = [
            'pid' => $pid,
            'posx' => $posx,
            'posy' => $posy,
            'width' => $width,
            'height' => $height,
            'offset' => $offset,
            'linespace' => $linespace,
            'valign' => $valign,
            'halign' => $halign,
            'cell' => $cell,
            'styles' => $cstyles,
            'drawcell' => $drawcell,
            'ordarr' => $fit_state['ordarr'],
            'dim' => $fit_state['dim'],
            'bidi' => $fit_state['bidi'],
            'basertl' => $baseRtl,
            'prefit' => $width > 0 && $height > 0,
            'prefitwidth' => $fit_state['line_width_points'],
            'prefitlines' => $fit_state['lines'],
            'fontprefix' => $fit_state['fontout_prefix'],
            'ascent' => $this->toUnit($curfont['ascent']),
            'fontheight' => $this->toUnit($curfont['height']),
            'fontheightpts' => $curfont['height'],
        ];
        $tstyle = [
            'strokewidth' => $strokewidth,
            'wordspacing' => $wordspacing,
            'leading' => $leading,
            'rise' => $rise,
            'jlast' => $jlast,
            'fill' => $fill,
            'stroke' => $stroke,
            'underline' => $underline,
            'linethrough' => $linethrough,
            'overline' => $overline,
            'clip' => $clip,
            'shadow' => $shadow,
        ];

        try {
            $this->addTextCellBlocks($flow, $tstyle);
        } finally {
            $fontout_suffix = $this->restoreTextCellFitFont(
                $fit_state['restore_font'],
                $fit_state['restore_font_output'],
                $fit_state['fontout_restore'],
            );
        }

        $pid = $flow['pid'];
        if ($fontout_suffix !== '') {
            $this->page->addContent($fontout_suffix, $pid);
        }

        // An implicit-page call leaves the final auto-broken page current;
        // an explicit page-targeted call restores the prior page selection.
        if (!$implicitCurrentPage && $pid !== $cpid) {
            $this->setCurrentPage($cpid);
        }
    }

    /**
     * Returns the cell border styles of addTextCell(): the current style when none is
     * given, expanded to the four sides when one style applies to all borders of a
     * drawn cell.
     *
     * @param TextCellStylesInput $styles Cell border styles.
     * @param bool $drawcell True when the cell border is drawn.
     *
     * @return array<int|string, StyleDataOpt>
     */
    protected function getTextCellStyles(array $styles, bool $drawcell): array
    {
        $cstyles = $styles;
        if ($cstyles === []) {
            $cstyles = ['all' => $this->graph->getCurrentStyleArray()];
        }
        if ($drawcell && \count($cstyles) === 1 && isset($cstyles['all']) && $cstyles['all'] !== []) {
            $cstyles[0] = $cstyles['all'];
            $cstyles[1] = $cstyles['all'];
            $cstyles[2] = $cstyles['all'];
            $cstyles[3] = $cstyles['all'];
        }

        return $cstyles;
    }

    /**
     * Restore the font selected before a text cell was fitted by font size, and return
     * the PDF code that selects it again, or '' when no font was changed.
     *
     * @param bool $restore True when the fit selected another font size.
     * @param bool $output True when the restored font must be selected in the output.
     * @param string $restoreOut PDF code that selects the restored font, or '' to build it.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function restoreTextCellFitFont(bool $restore, bool $output, string $restoreOut): string
    {
        if (!$restore) {
            return '';
        }

        $this->font->popLastFont();
        if (!$output) {
            return '';
        }

        $fontout_suffix = $restoreOut;
        if ($fontout_suffix === '') {
            $fontout_suffix = $this->font->getOutCurrentFont();
        }

        return $fontout_suffix;
    }

    /**
     * Record the bounding box of a text cell given in points.
     *
     * @param float $pntx Abscissa of the cell in points.
     * @param float $pnty Ordinate of the cell in points.
     * @param float $pwidth Cell width in points.
     * @param float $pheight Cell height in points.
     *
     * @throws \Com\Tecnick\Pdf\Page\Exception
     */
    protected function pushTextCellBBox(float $pntx, float $pnty, float $pwidth, float $pheight): void
    {
        $this->pushCellBBox([
            'x' => $this->toUnit($pntx),
            'y' => $this->toYUnit($pnty),
            'w' => $this->toUnit($pwidth),
            'h' => $this->toUnit($pheight),
        ]);
    }

    /**
     * Add the text of addTextCell() to the page, one block per region, and move to the
     * next region or page while text remains.
     *
     * @param TTextCellFlow $flow Text cell state; 'pid' is set to the page of the last block.
     * @param TTextCellStyle $tstyle Text rendering options.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     */
    protected function addTextCellBlocks(array &$flow, array $tstyle): void
    {
        $num_blocks = 0;
        $ocell = $flow['cell'];
        $cell = $ocell;

        // loop through the regions to fit all available text
        while (true) {
            $pid = $flow['pid'];
            $region = $this->page->getRegion($pid);
            $regionRy = $region['RY'];
            $cell_pnty = $this->toYPoints($flow['posy'] + $regionRy) - $cell['margin']['T'];
            $cell_posy = $this->toYUnit($cell_pnty);

            $cell_pwidth = $this->toPoints($flow['width']);
            if ($flow['width'] <= 0) {
                // cellMaxWidth() takes the horizontal offset within the region, so the
                // region RX is excluded. The width is capped by the remaining text
                // width ($dim['totwidth']) rather than the previous region's width.
                $cell_pwidth = \min(
                    $this->cellMaxWidth($this->toPoints($flow['posx']), $cell),
                    $this->cellMinWidth($flow['dim']['totwidth'], $flow['halign'], $cell),
                );
            }

            $prefitblock = $flow['prefit'] && $num_blocks === 0;
            $txt_pwidth = $this->textMaxWidth($cell_pwidth, $cell);
            $display_pwidth = $prefitblock ? $flow['prefitwidth'] : $txt_pwidth;
            $cell_pntx = $this->toPoints($flow['posx'] + $region['RX']) + $cell['margin']['L'];
            $txt_pntx = $this->textHPosFromCell($cell_pntx, $cell_pwidth, $display_pwidth, $flow['halign'], $cell);

            $lines = $prefitblock
                ? $flow['prefitlines']
                : $this->splitLines($flow['ordarr'], $flow['dim'], $txt_pwidth, $this->toPoints($flow['offset']));
            $numlines = \count($lines);

            // The available vertical space is the region height minus the offset within the
            // region (cell_posy is an absolute page position, so the region RY is removed).
            $vspace = $this->textMaxHeight(
                $region['RH'] + $cell['margin']['B'] + $cell['padding']['B'] - ($cell_posy - $regionRy),
            );
            // Line pitch is the font height plus the extra line spacing.
            // A non-positive pitch (negative $linespace) means everything fits.
            $linepitch = $flow['fontheight'] + $flow['linespace'];
            $region_max_lines = $linepitch > 0 ? (int) (($vspace + $flow['linespace']) / $linepitch) : $numlines;
            $lastblock = $numlines <= $region_max_lines;

            $rlines = $lines;
            if ($numlines > $region_max_lines) {
                $rlines = \array_slice($lines, 0, $region_max_lines);
            }

            $txt_pheight =
                ($numlines * $flow['fontheightpts']) + (($numlines - 1) * $this->toPoints($flow['linespace']));

            $cell_pheight = $this->toPoints($flow['height']);
            if ($flow['height'] <= 0) {
                $cell_pheight = $this->cellMinHeight($txt_pheight, $flow['valign'], $cell);
            }

            $txt_pnty = $this->textVPosFromCell($cell_pnty, $cell_pheight, $txt_pheight, $flow['valign'], $cell);

            $this->pushTextCellBBox($cell_pntx, $cell_pnty, $cell_pwidth, $cell_pheight);

            $out = $this->outTextLines(
                $flow['ordarr'],
                $rlines,
                $this->toUnit($txt_pntx),
                $this->toYUnit($txt_pnty),
                $this->toUnit($display_pwidth),
                $flow['offset'],
                $flow['ascent'],
                $flow['linespace'],
                $tstyle['strokewidth'],
                $tstyle['wordspacing'],
                $tstyle['leading'],
                $tstyle['rise'],
                $flow['halign'],
                $lastblock and $tstyle['jlast'],
                $tstyle['fill'],
                $tstyle['stroke'],
                $tstyle['underline'],
                $tstyle['linethrough'],
                $tstyle['overline'],
                $tstyle['clip'],
                $tstyle['shadow'],
                $flow['basertl'],
                $flow['bidi'],
            );

            if ($flow['drawcell']) {
                // The cell background and borders are decorations: a tagged mode
                // marks them as artifacts (ISO 14289-1 clause 7.1).
                $styles = $this->getTextCellBlockStyles($flow['styles'], $num_blocks, $lastblock);
                $celldraw = $this->drawCell($cell_pntx, $cell_pnty, $cell_pwidth, $cell_pheight, $styles, $cell);
                $out = $this->tagPdfUaArtifactContent($celldraw) . $out;
            }

            if ($flow['fontprefix'] !== '' && $num_blocks === 0) {
                $out = $flow['fontprefix'] . $out;
            }

            // The ActualText covers only the text rendered in this block.
            $actualText = '';
            if ($this->isTaggedMode()) {
                $blockchars = $lastblock ? null : $lines[$region_max_lines]['pos'] ?? null;
                $actualText = $this->getActualTextForOrdarr(\array_slice($flow['ordarr'], 0, $blockchars));
            }

            $this->page->addContent($this->tagPdfUaTextContent($out, $pid, $actualText), $pid);

            if ($lastblock || !isset($lines[$region_max_lines]['pos'])) {
                break;
            }

            $flow['bidi'] = $this->sliceBidiLevels($flow['bidi'], $lines[$region_max_lines]['pos']);
            $flow['ordarr'] = \array_slice($flow['ordarr'], $lines[$region_max_lines]['pos']);
            $flow['dim'] = $this->font->getOrdArrDims($flow['ordarr']);
            $flow['posy'] = 0;
            $flow['offset'] = 0;
            $num_blocks++;

            $cell = $ocell;
            $cell['margin']['T'] = 0;
            $cell['margin']['B'] = 0;

            // A region that fits no line ends the text after the move to the next region.
            if (!$this->advanceTextCellRegion($flow['pid']) || $region_max_lines <= 0) {
                break;
            }
        }
    }

    /**
     * Returns the border styles of a text cell block: a block after the first one has
     * no top border, and a block before the last one has no bottom border; the
     * removed borders take the fill color.
     *
     * @param array<int|string, StyleDataOpt> $cstyles Cell border styles.
     * @param int $block Index of the block.
     * @param bool $lastblock True for the last block.
     *
     * @return array<int|string, StyleDataOpt>
     */
    protected function getTextCellBlockStyles(array $cstyles, int $block, bool $lastblock): array
    {
        $styles = $cstyles;
        if ($block > 0) {
            $styles[0]['lineWidth'] = 0;
            !isset($styles[0]['fillColor']) || $styles[0]['fillColor'] === ''
                ? null
                : ($styles[0]['lineColor'] = $styles[0]['fillColor']);
            if (!$lastblock) {
                $styles[2]['lineWidth'] = 0;
                !isset($styles[2]['fillColor']) || $styles[2]['fillColor'] === ''
                    ? null
                    : ($styles[2]['lineColor'] = $styles[2]['fillColor']);
            }
        }

        return $styles;
    }

    /**
     * Move to the next region of a page, or to the next page. Returns false when there
     * is no further region or page to flow into.
     *
     * @param int $pid Page index, set to the new page.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function advanceTextCellRegion(int &$pid): bool
    {
        $beforeRegion = (int) $this->page->getPage($pid)['currentRegion'];
        $this->page->getNextRegion($pid);
        $curpid = (int) $this->page->getPageId();
        if ($curpid > $pid) {
            $pid = $curpid;
            $this->setPageContext($pid);
            return true;
        }

        return (int) $this->page->getPage($pid)['currentRegion'] !== $beforeRegion;
    }

    /**
     * Suspend structure tagging and marked-content recording.
     *
     * While suspended, beginStructElem()/endStructElem() and the marked-content
     * helpers are no-ops, so no structure elements are appended and the per-page
     * MCID counter does not advance. The PDF/UA mode stays set, so the
     * conformance rules still apply to the content drawn while suspended.
     *
     * Returns the current mode, to be passed back to resumePdfUaTagging().
     * Suspensions nest.
     */
    public function suspendPdfUaTagging(): string
    {
        ++$this->taggingSuspendDepth;
        return $this->pdfuaMode;
    }

    /**
     * Resume structure tagging after suspendPdfUaTagging().
     *
     * The argument is not used: the PDF/UA mode is never changed by a suspension.
     */
    public function resumePdfUaTagging(string $previous): void
    {
        unset($previous);
        if ($this->taggingSuspendDepth > 0) {
            --$this->taggingSuspendDepth;
        }
    }

    /**
     * Open a PDF/UA structure element bracket.
     * Call this before rendering the content of a logical block (e.g. <p>, <h1>).
     * All addTextCell calls until endStructElem() share the same structure element.
     *
     * @param string      $role PDF structure role, e.g. 'P', 'H1', 'H2', 'L', 'LI', 'Figure'.
     * @param int         $pid  Page index (from addPage / getPageId).
     * @param string|null $alt  Optional alternate description written as /Alt in the structure
     *                          element dictionary, typically alt-text for Figure elements.
     * @param array<string, string> $attr Optional structure element attributes, serialized as
     *                                    a PDF dictionary in the /A entry.
     * @param bool        $required When true, the element is kept in the structure tree even if
     *                              it receives no marked content (e.g. an empty table cell).
     * @param string|null $lang Optional natural language of the element content, written as
     *                          /Lang (BCP 47 tag, or '' for an unknown language).
     */
    public function beginStructElem(
        string $role,
        int $pid,
        ?string $alt = null,
        array $attr = [],
        bool $required = false,
        ?string $lang = null,
    ): void {
        if (!$this->isTaggedMode()) {
            return;
        }

        /** @var TPdfUaStructElem $entry */
        $entry = [
            'role' => $role,
            'pid' => $pid,
            'mcids' => [],
            'kids' => [],
        ];
        if ($alt !== null && $alt !== '') {
            $entry['alt'] = $alt;
        }

        if ($attr !== []) {
            $entry['attr'] = $attr;
        }

        if ($required) {
            $entry['required'] = true;
        }

        if ($lang !== null) {
            $entry['lang'] = $lang;
        }

        $this->pdfuaStructStack[] = $entry;
    }

    /**
     * Returns the document language (BCP 47 tag), or '' when none is set.
     */
    protected function getDocumentLanguage(): string
    {
        return '';
    }

    /**
     * Returns the language of the content added to the open structure element: the
     * language of the innermost open element that sets one, or the document language.
     */
    protected function getPdfUaLangInEffect(): string
    {
        foreach (\array_reverse($this->pdfuaStructStack) as $entry) {
            $lang = $entry['lang'] ?? null;
            if ($lang !== null) {
                return $lang;
            }
        }

        return $this->getDocumentLanguage();
    }

    /**
     * Close the current PDF/UA structure element bracket.
     * The completed element (with all its MCIDs) is appended to the struct log.
     */
    public function endStructElem(): void
    {
        if (!$this->isTaggedMode() || $this->pdfuaStructStack === []) {
            return;
        }

        $topIndex = \array_key_last($this->pdfuaStructStack);
        // @mago-expect analysis:impossible-condition
        if (!isset($this->pdfuaStructStack[$topIndex])) {
            return;
        }

        $top = $this->pdfuaStructStack[$topIndex];
        unset($this->pdfuaStructStack[$topIndex]);

        // Record elements that picked up marked-content or nested structure children.
        // "Required" elements (e.g. table cells) are retained even when empty.
        if (
            $top['kids'] !== []
            || isset($top['annots']) && $top['annots'] !== []
            || isset($top['required']) && $top['required']
        ) {
            $entryIndex = \count($this->pdfuaStructLog);
            $this->pdfuaStructLog[] = $top;

            $parentTop = \array_key_last($this->pdfuaStructStack);
            if ($parentTop !== null) {
                $parentEntry = $this->pdfuaStructStack[$parentTop];
                /** @var TPdfUaStructKid $kid */
                $kid = [
                    'type' => 'elem',
                    'id' => $entryIndex,
                ];
                $parentEntry['kids'][] = $kid;
                $this->pdfuaStructStack[$parentTop] = $parentEntry;
            }
        }
    }

    /**
     * Add non-text graphical content as a tagged Figure block in PDF/UA mode.
     *
     * Pass raw drawing/image operators (for example from graph or image helpers)
     * to associate them with a Figure structure element and optional /Alt text.
     *
     * @param string $content Raw drawing/image operators to place inside the Figure.
     * @param int    $pid     Page identifier the content is added to.
     * @param string $alt     Optional alternate text written as the Figure /Alt entry.
     * @param TFourFloat|array{} $bbox Optional bounding box of the content as
     *                                 [llx, lly, urx, ury] in points, measured in default user
     *                                 space with the origin at the bottom-left page corner.
     *                                 Written as the /BBox Layout attribute, which PDF/UA
     *                                 requires for figures contained on a single page.
     *
     * @throws \Com\Tecnick\Pdf\Page\Exception
     */
    public function addTaggedFigureContent(string $content, int $pid, string $alt = '', array $bbox = []): void
    {
        if ($content === '') {
            return;
        }

        $this->page->addContent($this->tagPdfUaFigureContent($content, $pid, $alt, $bbox), $pid);
    }

    /**
     * Open an Artifact marked-content block for non-semantic page content.
     *
     * Typical usage is for repeated page furniture (header/footer/page numbers),
     * decorative graphics, separators, and similar visual-only content.
     * This method returns the opening PDF operators and does not write them to
     * the current page automatically. To persist the artifact block, append the
     * returned string with page->addContent(...) or use addArtifactContent().
     *
     * @param string $type    Optional Artifact /Type name (for example 'Pagination').
     * @param string $subtype Optional Artifact /Subtype name (for example 'Header' or 'Footer').
     */
    public function beginArtifact(string $type = '', string $subtype = ''): string
    {
        if (!$this->isTaggedMode()) {
            return '';
        }

        $type = $this->normalizePdfName($type);
        $subtype = $this->normalizePdfName($subtype);

        if ($type === '' && $subtype === '') {
            return '/Artifact BMC' . "\n";
        }

        $props = [];
        if ($type !== '') {
            $props[] = '/Type /' . $type;
        }
        if ($subtype !== '') {
            $props[] = '/Subtype /' . $subtype;
        }

        return '/Artifact << ' . \implode(' ', $props) . ' >> BDC' . "\n";
    }

    /**
     * Close an Artifact marked-content block opened by beginArtifact().
     *
     * Like beginArtifact(), this returns raw PDF operators and must be appended
     * to the page content explicitly when using the low-level API.
     */
    public function endArtifact(): string
    {
        if (!$this->isTaggedMode()) {
            return '';
        }

        return 'EMC' . "\n";
    }

    /**
     * Add non-semantic content wrapped as Artifact marked-content.
     *
     * This is the preferred API for decorative graphics and page furniture
     * because it writes the wrapped content directly to the selected page.
     *
     * @param string $content Raw PDF operators to wrap.
     * @param int    $pid     Page index.
     * @param string $type    Optional Artifact /Type (for example 'Pagination').
     * @param string $subtype Optional Artifact /Subtype (for example 'Header' or 'Footer').
     *
     * @throws \Com\Tecnick\Pdf\Page\Exception
     */
    public function addArtifactContent(string $content, int $pid, string $type = '', string $subtype = ''): void
    {
        if ($content === '') {
            return;
        }

        $this->page->addContent($this->tagPdfUaArtifactContent($content, $type, $subtype), $pid);
    }

    /**
     * Normalize text-cell fit mode. Unknown values disable auto-fit.
     */
    protected function normalizeTextCellFitMode(string|TextFitMode $fit): string
    {
        return TextFitMode::fromLoose($fit)->value;
    }

    /**
     * Returns true when auto-fit can be applied safely.
     */
    protected function canApplyTextCellFit(
        string $fit,
        float $cellWidth,
        float $cellHeight,
        float $textWidth,
        float $textHeight,
    ): bool {
        return $fit !== '' && $cellWidth > 0 && $cellHeight > 0 && $textWidth > 0 && $textHeight > 0;
    }

    /**
     * Resolve the fitted text-cell geometry and any temporary font state changes.
     *
     * @param array<int, int> $ordarr
     * @param TTextDims $dim
     * @param TBidiLevels $bidi Bidi levels of $ordarr.
     *
     * @return array{
     *     ordarr: array<int, int>,
     *     bidi: TBidiLevels,
     *     dim: TTextDims,
     *     lines: array<int, TextLinePos>,
     *     txtheight: float,
     *     line_width_points: float,
     *     fontout_prefix: string,
     *     restore_font: bool,
     *     restore_font_output: bool,
     *     fontout_restore: string
     * }
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function resolveTextCellFitState(
        string|TextFitMode $fit,
        array $ordarr,
        array $dim,
        float $txt_pwidth,
        float $inner_pheight,
        float $offset_points,
        float $linespace_points,
        array $bidi = self::BIDI_NONE,
    ): array {
        $fit = $this->normalizeTextCellFitMode($fit);

        // The fit modes detect a word wider than the cell by its width, so the word is
        // not broken between two characters while a fit mode applies.
        $wordbreakfallback = $this->wordbreakfallback;
        if ($fit !== '' && $txt_pwidth > 0 && $inner_pheight > 0) {
            $this->wordbreakfallback = false;
        }

        try {
            return $this->resolveTextCellFitLayout(
                $fit,
                $ordarr,
                $dim,
                $txt_pwidth,
                $inner_pheight,
                $offset_points,
                $linespace_points,
                $bidi,
            );
        } finally {
            $this->wordbreakfallback = $wordbreakfallback;
        }
    }

    /**
     * Resolve the fitted text-cell geometry and any temporary font state changes for a
     * normalized fit mode (see resolveTextCellFitState()).
     *
     * @param array<int, int> $ordarr
     * @param TTextDims $dim
     * @param TBidiLevels $bidi Bidi levels of $ordarr.
     *
     * @return array{
     *     ordarr: array<int, int>,
     *     bidi: TBidiLevels,
     *     dim: TTextDims,
     *     lines: array<int, TextLinePos>,
     *     txtheight: float,
     *     line_width_points: float,
     *     fontout_prefix: string,
     *     restore_font: bool,
     *     restore_font_output: bool,
     *     fontout_restore: string
     * }
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function resolveTextCellFitLayout(
        string $fit,
        array $ordarr,
        array $dim,
        float $txt_pwidth,
        float $inner_pheight,
        float $offset_points,
        float $linespace_points,
        array $bidi = self::BIDI_NONE,
    ): array {
        $base_layout = $this->getTextCellLayout(
            $ordarr,
            $dim,
            $txt_pwidth,
            $txt_pwidth,
            1.0,
            $offset_points,
            $linespace_points,
        );

        $lines = $base_layout['lines'];
        $txt_pheight = $base_layout['txtheight'];
        $line_width_points = $txt_pwidth;
        $fontout_prefix = '';
        $restore_font = false;
        $restore_font_output = false;
        $fontout_restore = '';

        if (
            $this->canApplyTextCellFit($fit, $txt_pwidth, $inner_pheight, $txt_pwidth, $txt_pheight)
            && $this->textCellLayoutOverflows($base_layout, $txt_pwidth, $inner_pheight)
        ) {
            switch ($fit) {
                case 'T':
                    $trimmed = $this->fitTextCellByTruncation(
                        $ordarr,
                        $txt_pwidth,
                        $inner_pheight,
                        $offset_points,
                        $linespace_points,
                    );
                    $bidi = $this->getTruncatedBidiLevels($bidi, $ordarr, $trimmed);
                    $ordarr = $trimmed;
                    $dim = $this->font->getOrdArrDims($ordarr);
                    $base_layout = $this->getTextCellLayout(
                        $ordarr,
                        $dim,
                        $txt_pwidth,
                        $txt_pwidth,
                        1.0,
                        $offset_points,
                        $linespace_points,
                    );
                    break;
                case 'S':
                    $stretch_fit = $this->fitTextCellByStretch(
                        $ordarr,
                        $dim,
                        $txt_pwidth,
                        $inner_pheight,
                        $offset_points,
                        $linespace_points,
                    );
                    $restore_font = $stretch_fit['fontchanged'];
                    $line_width_points = $stretch_fit['linewidth'];
                    $base_layout = $stretch_fit['layout'];
                    break;
                case 'F':
                    $font_before_fit = $this->font->getCurrentFont();
                    $fontout_restore = $font_before_fit['out'];
                    $font_fit = $this->fitTextCellByFontSize(
                        $ordarr,
                        $txt_pwidth,
                        $inner_pheight,
                        $offset_points,
                        $linespace_points,
                    );
                    $restore_font = $font_fit['fontchanged'];
                    $restore_font_output = $font_fit['fontchanged'];
                    $fontout_prefix = $font_fit['fontout'];
                    $dim = $font_fit['dim'];
                    $base_layout = $font_fit['layout'];
                    break;
            }

            $lines = $base_layout['lines'];
            $txt_pheight = $base_layout['txtheight'];
        }

        return [
            'ordarr' => $ordarr,
            'bidi' => $bidi,
            'dim' => $dim,
            'lines' => $lines,
            'txtheight' => $txt_pheight,
            'line_width_points' => $line_width_points,
            'fontout_prefix' => $fontout_prefix,
            'restore_font' => $restore_font,
            'restore_font_output' => $restore_font_output,
            'fontout_restore' => $fontout_restore,
        ];
    }

    /**
     * Compute text layout data for a text cell.
     *
     * @param array<int, int> $ordarr
     * @param TTextDims $dim
     *
     * @return array{lines: array<int, TextLinePos>, maxwidth: float, txtheight: float}
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function getTextCellLayout(
        array $ordarr,
        array $dim,
        float $splitWidth,
        float $displayWidth,
        float $scale,
        float $offsetPoints,
        float $lineSpacePoints,
    ): array {
        if ($ordarr === [] || $splitWidth <= 0 || $displayWidth <= 0 || $scale <= 0) {
            return [
                'lines' => [],
                'maxwidth' => 0.0,
                'txtheight' => 0.0,
            ];
        }

        $lines = $this->splitLines($ordarr, $dim, $splitWidth, $offsetPoints);
        $numlines = \count($lines);

        $maxwidth = 0.0;
        foreach ($lines as $line) {
            $linewidth = $line['totwidth'];
            if ($linewidth > $maxwidth) {
                $maxwidth = $linewidth;
            }
        }

        $curfont = $this->font->getCurrentFont();
        $txtheight = 0.0;
        if ($numlines > 0) {
            $txtheight = ($numlines * $curfont['height']) + (($numlines - 1) * $lineSpacePoints);
        }

        return [
            'lines' => $lines,
            'maxwidth' => $maxwidth * $scale,
            'txtheight' => $txtheight,
        ];
    }

    /**
     * Returns true when text layout exceeds available inner width or height.
     *
     * @param array{maxwidth: float, txtheight: float, lines?: array<int, TextLinePos>} $layout
     */
    protected function textCellLayoutOverflows(array $layout, float $maxWidth, float $maxHeight): bool
    {
        return (
            $layout['maxwidth'] > ($maxWidth + self::LINE_FIT_EPSILON)
            || $layout['txtheight'] > ($maxHeight + self::LINE_FIT_EPSILON)
        );
    }

    /**
     * Returns true when text layout exceeds available inner width.
     *
     * @param array{maxwidth: float, txtheight: float, lines?: array<int, TextLinePos>} $layout
     */
    protected function textCellLayoutWidthOverflows(array $layout, float $maxWidth): bool
    {
        return $layout['maxwidth'] > ($maxWidth + self::LINE_FIT_EPSILON);
    }

    /**
     * Fit text by truncation and append a truncation marker.
     *
     * @param array<int, int> $ordarr
     *
     * @return array<int, int>
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function fitTextCellByTruncation(
        array $ordarr,
        float $maxWidth,
        float $maxHeight,
        float $offsetPoints,
        float $lineSpacePoints,
    ): array {
        if ($ordarr === [] || $maxWidth <= 0 || $maxHeight <= 0) {
            return [];
        }

        $dim = $this->font->getOrdArrDims($ordarr);
        $layout = $this->getTextCellLayout($ordarr, $dim, $maxWidth, $maxWidth, 1.0, $offsetPoints, $lineSpacePoints);
        if (!$this->textCellLayoutOverflows($layout, $maxWidth, $maxHeight)) {
            return $ordarr;
        }

        $marker = $this->getTextCellTruncationMarkerOrdArr();
        $marker_dim = $this->font->getOrdArrDims($marker);
        $marker_layout = $this->getTextCellLayout(
            $marker,
            $marker_dim,
            $maxWidth,
            $maxWidth,
            1.0,
            $offsetPoints,
            $lineSpacePoints,
        );
        if ($this->textCellLayoutOverflows($marker_layout, $maxWidth, $maxHeight)) {
            return [];
        }

        $total = \count($ordarr);
        $low = 0;
        $high = $total;
        $best = -1;

        while ($low <= $high) {
            $mid = \intdiv($low + $high, 2);
            $candidate = \array_slice($ordarr, 0, $mid);
            if ($mid < $total) {
                $candidate = \array_merge($candidate, $marker);
            }

            $candidate_dim = $this->font->getOrdArrDims($candidate);
            $candidate_layout = $this->getTextCellLayout(
                $candidate,
                $candidate_dim,
                $maxWidth,
                $maxWidth,
                1.0,
                $offsetPoints,
                $lineSpacePoints,
            );

            if (!$this->textCellLayoutOverflows($candidate_layout, $maxWidth, $maxHeight)) {
                $best = $mid;
                $low = $mid + 1;
            } else {
                $high = $mid - 1;
            }
        }

        if ($best < 0) {
            return [];
        }

        $trimmed = \array_slice($ordarr, 0, $best);
        if ($best < $total) {
            $trimmed = \array_merge($trimmed, $marker);
        }

        return $trimmed;
    }

    /**
     * Returns the Bidi levels of a text truncated by fitTextCellByTruncation().
     *
     * The kept code points are a logical prefix of the original text; the
     * truncation marker gets the paragraph embedding level of the last kept code
     * point, so it follows the text at its logical end.
     *
     * @param TBidiLevels     $bidi    Bidi levels of the original text.
     * @param array<int, int> $ordarr  Original code points.
     * @param array<int, int> $trimmed Truncated code points.
     *
     * @return TBidiLevels
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function getTruncatedBidiLevels(array $bidi, array $ordarr, array $trimmed): array
    {
        if ($bidi['level'] === [] || $trimmed === $ordarr) {
            return $bidi;
        }

        $numtrimmed = \count($trimmed);
        $kept = $numtrimmed - \count($this->getTextCellTruncationMarkerOrdArr());
        if ($numtrimmed === 0 || $kept < 0 || $kept > \count($ordarr)) {
            return self::BIDI_NONE;
        }

        $out = $this->sliceBidiLevels($bidi, 0, $kept);
        $pel = $bidi['pel'][\max(0, $kept - 1)] ?? 0;
        for ($idx = $kept; $idx < $numtrimmed; ++$idx) {
            $out['level'][] = $pel;
            $out['pel'][] = $pel;
        }

        return $out;
    }

    /**
     * Returns truncation marker ordinals (ellipsis if available, otherwise three dots).
     *
     * @return array<int, int>
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function getTextCellTruncationMarkerOrdArr(): array
    {
        if ($this->font->isCharDefined(0x2026)) {
            return [0x2026];
        }

        return [46, 46, 46];
    }

    /**
     * Fit text by horizontal glyph scaling.
     *
     * @param array<int, int> $ordarr
     * @param TTextDims $dim
     *
     * @return array{fontchanged: bool, linewidth: float, layout: array{lines: array<int, TextLinePos>, maxwidth: float, txtheight: float}}
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function fitTextCellByStretch(
        array $ordarr,
        array $dim,
        float $maxWidth,
        float $maxHeight,
        float $offsetPoints,
        float $lineSpacePoints,
    ): array {
        $base = $this->getTextCellLayout($ordarr, $dim, $maxWidth, $maxWidth, 1.0, $offsetPoints, $lineSpacePoints);
        if (!$this->textCellLayoutOverflows($base, $maxWidth, $maxHeight)) {
            return [
                'fontchanged' => false,
                'linewidth' => $maxWidth,
                'layout' => $base,
            ];
        }

        $best_stretch = 100.0;
        $best_layout = $base;

        $probe_stretch = self::TEXTCELL_MIN_STRETCH;
        $probe_split = $maxWidth * (100.0 / $probe_stretch);
        $probe_layout = $this->getTextCellLayout(
            $ordarr,
            $dim,
            $probe_split,
            $maxWidth,
            $probe_stretch / 100.0,
            $offsetPoints,
            $lineSpacePoints,
        );

        if (!$this->textCellLayoutOverflows($probe_layout, $maxWidth, $maxHeight)) {
            $low = self::TEXTCELL_MIN_STRETCH;
            $high = 100.0;
            $best_stretch = $probe_stretch;
            $best_layout = $probe_layout;

            for ($iter = 0; $iter < 12; ++$iter) {
                $mid = ($low + $high) / 2.0;
                $mid_split = $maxWidth * (100.0 / $mid);
                $mid_layout = $this->getTextCellLayout(
                    $ordarr,
                    $dim,
                    $mid_split,
                    $maxWidth,
                    $mid / 100.0,
                    $offsetPoints,
                    $lineSpacePoints,
                );

                if ($this->textCellLayoutOverflows($mid_layout, $maxWidth, $maxHeight)) {
                    $high = $mid;
                    continue;
                }

                $low = $mid;
                $best_stretch = $mid;
                $best_layout = $mid_layout;
            }
        } else {
            // The layout overflows even at minimum stretch: compress on width
            // overflow, skip when only the height overflows.
            if (!$this->textCellLayoutWidthOverflows($probe_layout, $maxWidth)) {
                return [
                    'fontchanged' => false,
                    'linewidth' => $maxWidth,
                    'layout' => $base,
                ];
            }

            $best_stretch = self::TEXTCELL_MIN_STRETCH;
            $best_layout = $probe_layout;
        }

        if ($best_stretch >= (100.0 - self::LINE_FIT_EPSILON)) {
            return [
                'fontchanged' => false,
                'linewidth' => $maxWidth,
                'layout' => $best_layout,
            ];
        }

        $curfont = $this->font->getCurrentFont();
        // $best_stretch is a percentage; the font stack stores stretching as a ratio.
        $this->font->cloneFont($this->pon, $curfont['idx'], null, null, $curfont['spacing'], $best_stretch / 100.0);

        return [
            'fontchanged' => true,
            'linewidth' => $maxWidth * (100.0 / $best_stretch),
            'layout' => $best_layout,
        ];
    }

    /**
     * Fit text by reducing font size.
     *
     * @param array<int, int> $ordarr
     *
     * @return array{fontchanged: bool, fontout: string, dim: TTextDims, layout: array{lines: array<int, TextLinePos>, maxwidth: float, txtheight: float}}
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function fitTextCellByFontSize(
        array $ordarr,
        float $maxWidth,
        float $maxHeight,
        float $offsetPoints,
        float $lineSpacePoints,
    ): array {
        $basedim = $this->font->getOrdArrDims($ordarr);
        $base = $this->getTextCellLayout($ordarr, $basedim, $maxWidth, $maxWidth, 1.0, $offsetPoints, $lineSpacePoints);
        if (!$this->textCellLayoutOverflows($base, $maxWidth, $maxHeight)) {
            return [
                'fontchanged' => false,
                'fontout' => '',
                'dim' => $basedim,
                'layout' => $base,
            ];
        }

        $curfont = $this->font->getCurrentFont();
        $current_size = $curfont['size'];
        if ($current_size <= self::TEXTCELL_MIN_FONTSIZE) {
            return [
                'fontchanged' => false,
                'fontout' => '',
                'dim' => $basedim,
                'layout' => $base,
            ];
        }

        $ratio_w = $base['maxwidth'] > 0 ? $maxWidth / $base['maxwidth'] : 1.0;
        $ratio_h = $base['txtheight'] > 0 ? $maxHeight / $base['txtheight'] : 1.0;
        $target_size = $current_size * \min($ratio_w, $ratio_h);
        $target_size = \max(self::TEXTCELL_MIN_FONTSIZE, \min($current_size, $target_size));

        $probe = $this->probeTextCellFontSizeFit(
            $ordarr,
            $target_size,
            $maxWidth,
            $maxHeight,
            $offsetPoints,
            $lineSpacePoints,
        );
        $best_size = $probe['size'];
        $best_dim = $probe['dim'];
        $best_layout = $probe['layout'];

        if ($probe['fits']) {
            $low = $best_size;
            $high = $current_size;

            for ($iter = 0; $iter < 12; ++$iter) {
                $mid = ($low + $high) / 2.0;
                $mid_eval = $this->probeTextCellFontSizeFit(
                    $ordarr,
                    $mid,
                    $maxWidth,
                    $maxHeight,
                    $offsetPoints,
                    $lineSpacePoints,
                );

                if (!$mid_eval['fits']) {
                    $high = $mid;
                    continue;
                }

                $low = $mid;
                $best_size = $mid_eval['size'];
                $best_dim = $mid_eval['dim'];
                $best_layout = $mid_eval['layout'];
            }
        } else {
            $min_eval = $this->probeTextCellFontSizeFit(
                $ordarr,
                self::TEXTCELL_MIN_FONTSIZE,
                $maxWidth,
                $maxHeight,
                $offsetPoints,
                $lineSpacePoints,
            );
            if (!$min_eval['fits']) {
                $best_size = $min_eval['size'];
                $best_dim = $min_eval['dim'];
                $best_layout = $min_eval['layout'];
            } else {
                $low = $min_eval['size'];
                $high = $best_size;
                $best_size = $min_eval['size'];
                $best_dim = $min_eval['dim'];
                $best_layout = $min_eval['layout'];

                for ($iter = 0; $iter < 12; ++$iter) {
                    $mid = ($low + $high) / 2.0;
                    $mid_eval = $this->probeTextCellFontSizeFit(
                        $ordarr,
                        $mid,
                        $maxWidth,
                        $maxHeight,
                        $offsetPoints,
                        $lineSpacePoints,
                    );

                    if (!$mid_eval['fits']) {
                        $high = $mid;
                        continue;
                    }

                    $low = $mid;
                    $best_size = $mid_eval['size'];
                    $best_dim = $mid_eval['dim'];
                    $best_layout = $mid_eval['layout'];
                }
            }
        }

        if ($best_size >= ($current_size - self::LINE_FIT_EPSILON)) {
            return [
                'fontchanged' => false,
                'fontout' => '',
                'dim' => $basedim,
                'layout' => $base,
            ];
        }

        $applied = $this->font->cloneFont($this->pon, $curfont['idx'], null, $best_size);

        return [
            'fontchanged' => true,
            'fontout' => $applied['out'],
            'dim' => $best_dim,
            'layout' => $best_layout,
        ];
    }

    /**
     * Probe a candidate font size and return the resulting layout.
     *
     * @param array<int, int> $ordarr
     *
     * @return array{size: float, dim: TTextDims, layout: array{lines: array<int, TextLinePos>, maxwidth: float, txtheight: float}, fits: bool}
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function probeTextCellFontSizeFit(
        array $ordarr,
        float $size,
        float $maxWidth,
        float $maxHeight,
        float $offsetPoints,
        float $lineSpacePoints,
    ): array {
        $curfont = $this->font->getCurrentFont();
        $this->font->cloneFont($this->pon, $curfont['idx'], null, $size);
        try {
            $dim = $this->font->getOrdArrDims($ordarr);
            $layout = $this->getTextCellLayout(
                $ordarr,
                $dim,
                $maxWidth,
                $maxWidth,
                1.0,
                $offsetPoints,
                $lineSpacePoints,
            );
        } finally {
            $this->font->popLastFont();
        }

        return [
            'size' => $size,
            'dim' => $dim,
            'layout' => $layout,
            'fits' => !$this->textCellLayoutOverflows($layout, $maxWidth, $maxHeight),
        ];
    }

    /**
     * Wrap a semantic text block with a PDF/UA marked-content sequence.
     *
     * If a structure element bracket is open (via beginStructElem) the MCID is registered
     * to that element and the BDC tag uses the open element's role. Otherwise an implicit
     * /P element is auto-opened and auto-closed so that direct addTextCell() calls outside
     * HTML rendering are still properly tagged.
     */
    protected function tagPdfUaTextContent(string $content, int $pid, string $actualText = ''): string
    {
        if (!$this->isTaggedMode()) {
            return $content;
        }

        $mcid = $this->pdfuapagemcid[$pid] ?? 0;
        $stackTop = \array_key_last($this->pdfuaStructStack);
        $role = $stackTop !== null ? $this->pdfuaStructStack[$stackTop]['role'] : 'P';
        $atEntry = '';
        if ($actualText !== '') {
            $atEntry =
                ' /ActualText '
                . (
                    $this->hasPageAlias($actualText)
                        ? $this->getPageAliasActualTextMark($actualText)
                        : $this->formatPdfUaActualText($actualText)
                );
        }
        $open = '/' . $role . ' <</MCID ' . $mcid . $atEntry . '>> BDC' . "\n";
        $close = 'EMC' . "\n";

        // addTextCell output may contain multiple BT...ET text sections for wrapped lines.
        // Tag the whole text span by inserting BDC before the first BT and EMC after the last ET.
        $firstBt = \strpos($content, 'BT ');
        $lastEt = \strrpos($content, ' ET');
        if ($firstBt === false || $lastEt === false || $lastEt < $firstBt) {
            return $content;
        }

        $etEnd = $lastEt + 3;
        if (isset($content[$etEnd]) && $content[$etEnd] === "\n") {
            ++$etEnd;
        }

        // Text decorations (underline, line-through, overline) are path-painting
        // operators emitted after the final ET. Pull them inside the marked content
        // so they are tagged as part of the text run (PDF/UA-1 7.1). The decoration
        // runs until the next text object or marked-content operator, or the end
        // of this run's output.
        $tailEnd = \strlen($content);
        foreach (['BT', 'BDC', 'BMC', 'EMC'] as $boundary) {
            $pos = \strpos($content, $boundary, $etEnd);
            if ($pos !== false && $pos < $tailEnd) {
                $tailEnd = $pos;
            }
        }

        // Only extend when the trailing span actually paints a path (fill/stroke),
        // so plain text without decorations keeps its existing tagging.
        if (
            $tailEnd > $etEnd
            && \preg_match('~(?:^|[\t\n\x0B\f\r ])(?:f\*?|S|s|B\*?|b\*?)(?:[\t\n\x0B\f\r ]|$)~', \substr(
                $content,
                $etEnd,
                $tailEnd - $etEnd,
            )) === 1
        ) {
            $etEnd = $tailEnd;
        }

        $wrapped =
            \substr($content, 0, $firstBt)
            . $open
            . \substr($content, $firstBt, $etEnd - $firstBt)
            . $close
            . \substr($content, $etEnd);

        $this->pdfuapagemcid[$pid] = $mcid + 1;

        // Register this MCID together with the page it was emitted on, so an element
        // whose text wraps across a page break maps each MCID to its real page.
        if ($stackTop !== null && isset($this->pdfuaStructStack[$stackTop])) {
            // Assign to the top open struct elem.
            $stackEntry = $this->pdfuaStructStack[$stackTop];
            $stackEntry['mcids'][] = $mcid;
            $stackEntry['kids'][] = [
                'type' => 'mcid',
                'id' => $mcid,
                'pid' => $pid,
            ];
            $this->pdfuaStructStack[$stackTop] = $stackEntry;
        } else {
            // No open bracket: auto-log an implicit /P element.
            $this->pdfuaStructLog[] = [
                'role' => 'P',
                'pid' => $pid,
                'mcids' => [$mcid],
                'kids' => [[
                    'type' => 'mcid',
                    'id' => $mcid,
                    'pid' => $pid,
                ]],
            ];
        }

        return $wrapped;
    }

    /**
     * Register an annotation object under the current open structure element.
     *
     * @param int $oid Annotation object ID.
     * @param int $pid Page index (from addPage / getPageId).
     */
    protected function registerPdfUaAnnotation(int $oid, int $pid): void
    {
        if (!$this->isTaggedMode() || $oid <= 0) {
            return;
        }

        $stackTop = \array_key_last($this->pdfuaStructStack);
        if ($stackTop !== null) {
            $stackEntry = $this->pdfuaStructStack[$stackTop];
            if (!isset($stackEntry['annots']) || $stackEntry['annots'] === []) {
                $stackEntry['annots'] = [];
            }

            $stackEntry['annots'][] = $oid;
            $this->pdfuaStructStack[$stackTop] = $stackEntry;
            return;
        }

        $this->pdfuaStructLog[] = [
            'role' => 'Link',
            'pid' => $pid,
            'mcids' => [],
            'kids' => [],
            'annots' => [$oid],
        ];
    }

    /**
     * Return a PDF hex string representing the given UTF-8 text as UTF-16BE with BOM,
     * suitable for use as /ActualText in a marked-content BDC property list.
     */
    protected function formatPdfUaActualText(string $txt): string
    {
        $utf16 = "\xFE\xFF" . $this->uniconv->toUTF16BE($txt);
        return '<' . \bin2hex($utf16) . '>';
    }

    /**
     * Inspect a codepoint array and return the Unicode-decomposed UTF-8 equivalent
     * if any codepoints are known ligatures or multi-character glyphs that require
     * /ActualText for PDF/UA §7.2 compliance.
     * Returns an empty string if no ActualText is needed.
     *
     * @param array<int, int> $ordarr Array of Unicode codepoints.
     *
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function getActualTextForOrdarr(array $ordarr): string
    {
        $needsActual = false;
        $result = '';
        foreach ($ordarr as $cp) {
            if (isset(self::LIGATURE_MAP[$cp])) {
                $needsActual = true;
                $result .= self::LIGATURE_MAP[$cp];
            } else {
                $result .= $this->uniconv->chr($cp);
            }
        }
        return $needsActual ? $result : '';
    }

    /**
     * Wrap non-text content (such as images) with a PDF/UA Figure marked-content sequence.
     *
     * The generated MCID is logged as a standalone Figure structure element and can include
     * an alternate description via the StructElem /Alt entry and a /BBox Layout attribute.
     *
     * @param TFourFloat|array{} $bbox Bounding box [llx, lly, urx, ury] in points, in default
     *                                 user space with the origin at the bottom-left page corner.
     */
    protected function tagPdfUaFigureContent(string $content, int $pid, string $alt = '', array $bbox = []): string
    {
        if (!$this->isTaggedMode() || $content === '') {
            return $content;
        }

        $mcid = $this->pdfuapagemcid[$pid] ?? 0;
        $this->pdfuapagemcid[$pid] = $mcid + 1;

        $stackTop = \array_key_last($this->pdfuaStructStack);
        if ($stackTop !== null && $this->pdfuaStructStack[$stackTop]['role'] === 'Figure') {
            // Already inside an open Figure bracket (e.g. from a <figure> HTML tag).
            // Assign the MCID directly to that bracket so we don't produce Figure > Figure.
            $stackEntry = $this->pdfuaStructStack[$stackTop];
            $stackEntry['mcids'][] = $mcid;
            $stackEntry['kids'][] = ['type' => 'mcid', 'id' => $mcid, 'pid' => $pid];
            if ($alt !== '' && !isset($stackEntry['alt'])) {
                $stackEntry['alt'] = $alt;
            }

            // Grow the bracket box so it covers every piece of content it holds.
            $bracketBBox = $this->mergePdfUaStructBBox($stackEntry['bbox'] ?? [], $bbox);
            if ($bracketBBox !== []) {
                $stackEntry['bbox'] = $bracketBBox;
            }

            $this->pdfuaStructStack[$stackTop] = $stackEntry;
        } else {
            // No open Figure bracket: create a new Figure struct elem entry.
            $entry = [
                'role' => 'Figure',
                'pid' => $pid,
                'mcids' => [$mcid],
                'kids' => [[
                    'type' => 'mcid',
                    'id' => $mcid,
                    'pid' => $pid,
                ]],
            ];
            if ($alt !== '') {
                $entry['alt'] = $alt;
            }

            $figureBBox = $this->mergePdfUaStructBBox([], $bbox);
            if ($figureBBox !== []) {
                $entry['bbox'] = $figureBBox;
            }

            $entryIndex = \count($this->pdfuaStructLog);
            $this->pdfuaStructLog[] = $entry;

            if ($stackTop !== null && isset($this->pdfuaStructStack[$stackTop])) {
                $stackEntry = $this->pdfuaStructStack[$stackTop];
                $stackEntry['kids'][] = ['type' => 'elem', 'id' => $entryIndex];
                $this->pdfuaStructStack[$stackTop] = $stackEntry;
            }
        }

        $open = '/Figure <</MCID ' . $mcid . '>> BDC' . "\n";
        $close = 'EMC' . "\n";
        if (!\str_ends_with($content, "\n")) {
            $content .= "\n";
        }

        return $open . $content . $close;
    }

    /**
     * Record the page a structure element refers to, on the element currently open
     * on the stack.
     *
     * The /Ref entry of the element is written as the structure element that owns
     * the target page, as ISO 14289-2 clause 8.2.5.8 requires for a table of
     * contents item.
     *
     * @param int $pid Page index of the referenced target.
     */
    protected function setPdfUaStructElemRef(int $pid): void
    {
        if (!$this->isTaggedMode() || $pid < 0) {
            return;
        }

        $stackTop = \array_key_last($this->pdfuaStructStack);
        if ($stackTop !== null) {
            $entry = $this->pdfuaStructStack[$stackTop];
            $entry['refpid'] = $pid;
            $this->pdfuaStructStack[$stackTop] = $entry;
        }
    }

    /**
     * Record a bounding box on the structure element currently open on the stack.
     *
     * Used by block-level elements whose extent is only known once their content has
     * been laid out, such as a table measured at its closing tag.
     *
     * @param TFourFloat|array{} $bbox Bounding box [llx, lly, urx, ury] in points, in default
     *                                 user space with the origin at the bottom-left page corner.
     * @param string $role When set, the box is applied only if the open element has this role.
     */
    protected function setPdfUaStructElemBBox(array $bbox, string $role = ''): void
    {
        if (!$this->isTaggedMode() || \count($bbox) !== 4) {
            return;
        }

        $stackTop = \array_key_last($this->pdfuaStructStack);
        if ($stackTop !== null && ($role === '' || $this->pdfuaStructStack[$stackTop]['role'] === $role)) {
            $entry = $this->pdfuaStructStack[$stackTop];
            $merged = $this->mergePdfUaStructBBox($entry['bbox'] ?? [], $bbox);
            if ($merged !== []) {
                $entry['bbox'] = $merged;
                $this->pdfuaStructStack[$stackTop] = $entry;
            }
        }
    }

    /**
     * Merge a bounding box into the one already recorded for a structure element.
     *
     * ISO 32000-1 table 344 requires the /BBox Layout attribute on figures and tables
     * contained on a single page. Boxes are combined into their union, so an element
     * holding several drawings keeps a single enclosing box.
     *
     * @param array<int, float> $current Box already recorded for the element, if any.
     * @param TFourFloat|array{} $bbox Box to merge, as [llx, lly, urx, ury] in points.
     *
     * @return TFourFloat|array{} The merged box, or an empty array when $bbox is unset.
     */
    protected function mergePdfUaStructBBox(array $current, array $bbox): array
    {
        if (\count($bbox) !== 4) {
            return [];
        }

        [$blx, $bly, $bux, $buy] = $bbox;
        $llx = \min($blx, $bux);
        $lly = \min($bly, $buy);
        $urx = \max($blx, $bux);
        $ury = \max($bly, $buy);

        if (\count($current) === 4) {
            $llx = \min($llx, $current[0] ?? $llx);
            $lly = \min($lly, $current[1] ?? $lly);
            $urx = \max($urx, $current[2] ?? $urx);
            $ury = \max($ury, $current[3] ?? $ury);
        }

        return [$llx, $lly, $urx, $ury];
    }

    /**
     * Wrap non-semantic content in an Artifact marked-content sequence.
     */
    protected function tagPdfUaArtifactContent(string $content, string $type = '', string $subtype = ''): string
    {
        if (!$this->isTaggedMode() || $content === '') {
            return $content;
        }

        if (!\str_ends_with($content, "\n")) {
            $content .= "\n";
        }

        return $this->beginArtifact($type, $subtype) . $content . $this->endArtifact();
    }

    /**
     * Normalize a token for use as PDF Name object value.
     */
    protected function normalizePdfName(string $name): string
    {
        return \preg_replace('/[^A-Za-z0-9_\-]/', '', $name) ?? '';
    }

    /**
     * Returns the PDF code to render a contiguous text block with automatic line breaks.
     *
     * @param array<int, int> $ordarr  Array of UTF-8 codepoints (integer values).
     * @param array<int, TextLinePos> $lines    Array of lines metrics.
     * @param float       $posx        Abscissa of upper-left corner.
     * @param float       $posy        Ordinate of upper-left corner.
     * @param float       $width       Width.
     * @param float       $offset      Horizontal offset to apply to the line start.
     * @param float       $fontascent  Font ascent in user units.
     * @param float       $linespace   Additional space to add between lines.
     * @param float       $strokewidth Stroke width.
     * @param float       $wordspacing Word spacing (use it only when justify == false).
     * @param float       $leading     Leading.
     * @param float       $rise        Text rise.
     * @param string      $halign      Text horizontal alignment inside the cell: L=left; C=center; R=right; J=justify.
     * @param bool        $jlast       If true does not justify the last line when $halign == J.
     * @param bool        $fill        If true fills the text.
     * @param bool        $stroke      If true stroke the text.
     * @param bool        $underline   If true underline the text.
     * @param bool        $linethrough If true line through the text.
     * @param bool        $overline    If true overline the text.
     * @param bool        $clip        If true activate clipping mode.
     * @param ?TextShadow $shadow      Text shadow parameters.
     * @param bool        $baseRtl     True when the paragraph base direction is RTL.
     * @param TBidiLevels $bidi        Bidi levels of $ordarr, used to reorder each line.
     *
     * @return string PDF code to render the text.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function outTextLines(
        array $ordarr,
        array $lines,
        float $posx,
        float $posy,
        float $width,
        float $offset,
        float $fontascent,
        float $linespace = 0,
        float $strokewidth = 0,
        float $wordspacing = 0,
        float $leading = 0,
        float $rise = 0,
        string $halign = '',
        bool $jlast = true,
        bool $fill = true,
        bool $stroke = false,
        bool $underline = false,
        bool $linethrough = false,
        bool $overline = false,
        bool $clip = false,
        ?array $shadow = null,
        bool $baseRtl = false,
        array $bidi = self::BIDI_NONE,
    ): string {
        if ($ordarr === [] || $lines === []) {
            return '';
        }

        [$halign, $firstlinehalign] = $this->getTextLinesHAlign($halign);

        $num_lines = \count($lines);
        $lastline = $num_lines - 1;
        $tbox = ['has' => false, 'glyphs' => false, 'minx' => 0.0, 'miny' => 0.0, 'maxx' => 0.0, 'maxy' => 0.0];

        // The offset shortens the first line at the side that line starts from:
        // the right one for an RTL paragraph, where the line box is trimmed
        // instead of being moved, unless the offset is a left-to-right cursor position.
        // A right-to-left cursor position always trims the right side.
        $trimright = $this->textOffsetFromRight || $baseRtl && !$this->textOffsetFromLeft;
        $line_posx = $trimright ? $posx : $posx + $offset;
        $line_posy = $posy + $fontascent;

        $out = '';
        $leadseparator = $this->textLeadSeparator;
        foreach ($lines as $i => $data) {
            [$line_ordarr, $line_txt, $line_dim, $nextord, $trailseparator] = $this->getTextLineContent(
                $ordarr,
                $bidi,
                $data,
                $baseRtl,
            );

            $cell_width = $width - $offset;
            $line_halign = $this->getTextLineHAlign(
                $i === 0 ? $firstlinehalign : $halign,
                $baseRtl,
                $data['septype'],
                $i === $lastline && $jlast,
            );

            [$jwidth, $line_ws, $wordSpacingWidth] = $this->getTextLineJustification(
                $data,
                $halign,
                $wordspacing,
                $cell_width,
                $i,
                $i < $lastline || !$jlast,
            );

            // The line is aligned with its drawn width, word spacing included.
            $align_pwidth = $wordSpacingWidth
                ? $this->toPoints($jwidth)
                : $line_dim['totwidth'] + $this->toPoints($data['spaces'] * $line_ws);
            if ($i === $lastline && $i > 0 && ($line_halign === 'C' || $line_halign === 'R')) {
                $align_pwidth += $this->textLastLineTrail;
            }

            $txt_posx = $this->toUnit($this->textHPosFromCell(
                $this->toPoints($line_posx),
                $this->toPoints($cell_width),
                $align_pwidth,
                $line_halign,
                static::ZEROCELL,
            ));

            // The separators of an RTL line are written in visual order, as its glyphs:
            // the trailing one at the left and the leading one at the right.
            $lineseparator = $leadseparator && $line_txt !== '';
            if ($lineseparator && !$baseRtl || $trailseparator && $baseRtl) {
                $out .= $this->getOutWordSeparator($txt_posx, $line_posy);
            }

            $this->textAliasAlign = $jwidth > 0 ? 'J' : $line_halign;
            $out .= $this->getOutTextLine(
                $line_txt,
                $line_ordarr,
                $line_dim,
                $txt_posx,
                $line_posy,
                $jwidth,
                $strokewidth,
                $line_ws,
                $leading,
                $rise,
                $fill,
                $stroke,
                $underline,
                $linethrough,
                $overline,
                $clip,
                $shadow,
            );
            $this->textAliasAlign = 'L';

            if ($lineseparator && $baseRtl) {
                $line_pwidth = $jwidth > 0 ? $jwidth : $this->toUnit($data['totwidth']) + ($data['spaces'] * $line_ws);
                $out .= $this->getOutWordSeparator($txt_posx + $line_pwidth, $line_posy, true);
            }

            // A text that starts with the word separator skipped at the line break has an
            // empty first line: the separator is written before the next line instead.
            $leadseparator =
                $leadseparator && !$lineseparator
                || $i === 0 && $line_txt === '' && $this->isWrapWordSeparator($nextord);
            if ($line_txt !== '') {
                ++$this->textGlyphLines;
            }

            $lastbbox = \array_key_last($this->bbox);
            if ($wordSpacingWidth && $line_txt !== '' && $lastbbox !== null) {
                // As with the Tw operator, the box width excludes the word spacing.
                $this->bbox[$lastbbox]['w'] = $this->toUnit($data['totwidth']);
            }

            $offset = 0;
            $line_posx = $posx;
            $bbox = $this->getTextLineBBox($txt_posx, $line_posy, $line_txt !== '');
            $this->addTextLinesBBox($tbox, $bbox, $line_txt !== '');
            if ($this->textLineBBoxes !== null && $line_txt !== '') {
                $this->textLineBBoxes[] = [
                    'x' => $bbox['x'],
                    'y' => $bbox['y'],
                    'w' => $jwidth > 0 ? $jwidth : $bbox['w'] + ($data['spaces'] * $line_ws),
                    'h' => $bbox['h'],
                ];
            }
            $line_posy = $bbox['y'] + $bbox['h'] + $fontascent + $linespace;
        }

        $this->textbbox = $this->getNextBBoxList($this->textbbox, [
            'x' => $tbox['minx'],
            'y' => $tbox['miny'],
            'w' => $tbox['maxx'] - $tbox['minx'],
            'h' => $tbox['maxy'] - $tbox['miny'],
        ]);

        return $out;
    }

    /**
     * Returns the alignment of the text lines and of the first line. An empty alignment
     * is the start side of the document direction; 'c' and 'r' center or right-align
     * the lines after the first one, which is left-aligned.
     *
     * @param string $halign Horizontal alignment.
     *
     * @return array{0: string, 1: string}
     */
    protected function getTextLinesHAlign(string $halign): array
    {
        if ($halign === '') {
            $halign = $this->rtl ? 'R' : 'L';
        }

        $firstlinehalign = $halign;
        if ($halign === 'c') {
            $halign = 'C';
            $firstlinehalign = 'L';
        } elseif ($halign === 'r') {
            $halign = 'R';
            $firstlinehalign = 'L';
        }

        return [$halign, $firstlinehalign];
    }

    /**
     * Returns the visual-order code points, the text and the metrics of a line, the
     * code point after it, and whether a word separator follows it. The separator is
     * appended as a space to a left-to-right line, so that the extracted and tagged
     * text keeps the word break.
     *
     * @param array<int, int> $ordarr Array of UTF-8 codepoints.
     * @param TBidiLevels $bidi Bidi levels of the code points.
     * @param TextLinePos $data Line metrics.
     * @param bool $baseRtl True for a right-to-left paragraph.
     *
     * @return array{0: array<int, int>, 1: string, 2: TTextDims, 3: ?int, 4: bool}
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function getTextLineContent(array $ordarr, array $bidi, array $data, bool $baseRtl): array
    {
        $line_ordarr = $this->getVisualLineOrdArr($ordarr, $bidi, $data['pos'], $data['chars']);
        $nextord = $ordarr[$data['pos'] + $data['chars']] ?? null;
        // The word separator after the line (skipped at the line break, or removed
        // by the caller after the text) is written as a space, so that the extracted
        // and tagged text keeps the word break. The line metrics exclude it, so the
        // layout is unchanged.
        $trailseparator =
            $line_ordarr !== []
            && ($this->isWrapWordSeparator($nextord) || $nextord === null && $this->textTrailSeparator);
        if ($trailseparator && !$baseRtl) {
            $line_ordarr[] = UnicodeConstant::SPACE;
            $this->font->addSubsetChar($this->font->getCurrentFont()['key'], UnicodeConstant::SPACE);
        }
        $line_txt = \implode('', $this->uniconv->ordArrToChrArr($line_ordarr));
        $line_dim = [
            'chars' => $data['chars'],
            'spaces' => $data['spaces'],
            'totwidth' => $data['totwidth'],
            'totspacewidth' => $data['totspacewidth'],
            'words' => $data['words'],
            'split' => [],
        ];

        return [$line_ordarr, $line_txt, $line_dim, $nextord, $trailseparator];
    }

    /**
     * Returns the horizontal alignment of a line: a justified line that is not
     * justified starts at the right side of a right-to-left paragraph.
     *
     * @param string $halign Alignment of the line.
     * @param bool $baseRtl True for a right-to-left paragraph.
     * @param string $septype Separator type at the line end ('B' for a paragraph break).
     * @param bool $lastJLast True for the last line when the last line is not justified.
     */
    protected function getTextLineHAlign(string $halign, bool $baseRtl, string $septype, bool $lastJLast): string
    {
        $line_halign = $halign;
        if ($line_halign === 'J' && ($this->rtl || $baseRtl) && ($septype === 'B' || $lastJLast)) {
            // A line that is not justified starts at the right side of a
            // right-to-left paragraph.
            $line_halign = 'R';
        }

        return $line_halign;
    }

    /**
     * Returns the justification width, the word spacing and whether the word spacing
     * is applied as a justification width (composite fonts) for a line.
     *
     * @param TextLinePos $data Line metrics.
     * @param string $halign Horizontal alignment of the text.
     * @param float $wordspacing Word spacing.
     * @param float $cell_width Width of the line box.
     * @param int $i Line index.
     * @param bool $notLast True for a line that is not the last one, or when the last line is justified.
     *
     * @return array{0: float|int, 1: float|int, 2: bool}
     */
    protected function getTextLineJustification(
        array $data,
        string $halign,
        float $wordspacing,
        float $cell_width,
        int $i,
        bool $notLast,
    ): array {
        $jwidth = 0;
        $line_ws = $wordspacing;
        if ($halign === 'J' && $data['septype'] !== 'B' && $notLast) {
            $jwidth = $cell_width;
        }

        // With custom inline word spacing, the first line uses the pre-computed
        // word spacing and wrapped lines use per-line justification.
        if ($wordspacing > 0 && $i > 0) {
            $line_ws = 0;
            if ($data['septype'] !== 'B' && $notLast) {
                $jwidth = $cell_width;
            }
        }

        // The Tw operator applies only to the single-byte code 32, so a composite
        // font gets the word spacing as the equivalent justification width.
        $wordSpacingWidth = $line_ws > 0 && $jwidth <= 0 && $this->isunicode && !$this->font->isCurrentByteFont();
        if ($wordSpacingWidth) {
            $jwidth = $this->toUnit($data['totwidth']) + ($data['spaces'] * $line_ws);
            $line_ws = 0;
        }

        return [$jwidth, $line_ws, $wordSpacingWidth];
    }

    /**
     * Returns the bounding box of a rendered line: the last bounding box, or a
     * zero-width box at the line position for a line without glyphs.
     *
     * @param float $txt_posx Abscissa of the line.
     * @param float $line_posy Baseline ordinate of the line.
     * @param bool $glyphline True when the line has glyphs.
     *
     * @return TBBox
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function getTextLineBBox(float $txt_posx, float $line_posy, bool $glyphline): array
    {
        $bbox = $this->getLastBBox();
        if (!$glyphline) {
            // An empty line pushes no bounding box, so synthesize a zero-width
            // box at the current line position using outTextLine's geometry.
            $emptyfont = $this->font->getCurrentFont();
            $bbox = [
                'x' => $txt_posx,
                'y' => $line_posy - $this->toUnit($emptyfont['ascent']),
                'w' => 0.0,
                'h' => $this->toUnit($emptyfont['height']),
            ];
        }

        return $bbox;
    }

    /**
     * Add the bounding box of a line to the bounding box of the text lines.
     *
     * @param TTextLinesBBox $tbox Bounding box of the text lines.
     * @param TBBox $bbox Bounding box of the line.
     * @param bool $glyphline True when the line has glyphs.
     */
    protected function addTextLinesBBox(array &$tbox, array $bbox, bool $glyphline): void
    {
        if ($glyphline || !$tbox['glyphs']) {
            // A line without glyphs is measured horizontally only while no line with
            // glyphs has been found, so that a first-line offset or a blank line
            // never widens the text bounding box.
            $reset = !$tbox['has'] || $glyphline && !$tbox['glyphs'];
            $tbox['minx'] = $reset ? $bbox['x'] : \min($tbox['minx'], $bbox['x']);
            $tbox['maxx'] = $reset ? $bbox['x'] + $bbox['w'] : \max($tbox['maxx'], $bbox['x'] + $bbox['w']);
            $tbox['glyphs'] = $tbox['glyphs'] || $glyphline;
        }
        if (!$tbox['has']) {
            $tbox['has'] = true;
            $tbox['miny'] = $bbox['y'];
            $tbox['maxy'] = $bbox['y'] + $bbox['h'];
        } else {
            $tbox['miny'] = \min($tbox['miny'], $bbox['y']);
            $tbox['maxy'] = \max($tbox['maxy'], $bbox['y'] + $bbox['h']);
        }
    }

    /**
     * Returns the PDF code to render a single line of text.
     *
     * @param string      $txt         Text string to be processed.
     * @param float       $posx        X position relative to the start of the current line.
     * @param float       $posy        Y position relative to the start of the current line (font baseline).
     * @param float       $width       Desired string width to force justification via word spacing (0 = automatic).
     * @param float       $strokewidth Stroke width.
     * @param float       $wordspacing Word spacing (use it only when width == 0).
     * @param float       $leading     Leading.
     * @param float       $rise        Text rise.
     * @param bool        $fill        If true fills the text.
     * @param bool        $stroke      If true stroke the text.
     * @param bool        $underline   If true underline the text.
     * @param bool        $linethrough If true line through the text.
     * @param bool        $overline    If true overline the text.
     * @param bool        $clip        If true activate clipping mode.
     * @param string|TextDirection $forcedir    If 'R' forces RTL, if 'L' forces LTR.
     * @param string      $txtanchor   Text anchor position: 'S'=start (default), 'M'=middle, 'E'=end.
     * @param ?TextShadow $shadow      Text shadow parameters.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     */
    public function getTextLine(
        string $txt,
        float $posx = 0,
        float $posy = 0,
        float $width = 0,
        float $strokewidth = 0,
        float $wordspacing = 0,
        float $leading = 0,
        float $rise = 0,
        bool $fill = true,
        bool $stroke = false,
        bool $underline = false,
        bool $linethrough = false,
        bool $overline = false,
        bool $clip = false,
        string|TextDirection $forcedir = '',
        string $txtanchor = '',
        ?array $shadow = null,
    ): string {
        $forcedir = $forcedir instanceof TextDirection ? $forcedir->value : $forcedir;

        if ($txt === '') {
            return '';
        }

        $ordarr = [];
        $dim = self::DIM_DEFAULT;
        $baseRtl = false;
        $bidi = self::BIDI_NONE;
        $this->prepareText($txt, $ordarr, $dim, $forcedir, $baseRtl, $bidi);
        $ordarr = $this->reorderOrdArr($ordarr, $bidi);
        // A single line has no line break: the break controls are not rendered.
        $visible = \array_values(\array_filter(
            $ordarr,
            static fn(int $ord): bool => !isset(self::INVISIBLE_ORD[$ord]),
        ));
        if (\count($visible) !== \count($ordarr)) {
            $ordarr = $visible;
            $dim = $this->font->getOrdArrDims($ordarr);
        }

        // $posx is in user units while the measured width is in points.
        $totWidth = $this->toUnit($dim['totwidth']);

        // The anchored edge of a left-to-right line is kept when a page number alias is
        // replaced by a value of a different width.
        $aliasAlign = 'L';
        switch ($txtanchor) {
            case 'M':
                if ($this->rtl || $forcedir === 'R') {
                    $posx += $totWidth / 2;
                    break;
                }
                $posx -= $totWidth / 2;
                $aliasAlign = 'C';
                break;
            case 'E':
                if ($this->rtl || $forcedir === 'R') {
                    $posx += $totWidth;
                    break;
                }
                $posx -= $totWidth;
                $aliasAlign = 'R';
                break;
            default:
                // do nothing
                break;
        }

        if ($width > 0) {
            $aliasAlign = 'J';
        }

        $this->textAliasAlign = $aliasAlign;
        $out = $this->getOutTextLine(
            $txt,
            $ordarr,
            $dim,
            $posx,
            $posy,
            $width,
            $strokewidth,
            $wordspacing,
            $leading,
            $rise,
            $fill,
            $stroke,
            $underline,
            $linethrough,
            $overline,
            $clip,
            $shadow,
        );
        $this->textAliasAlign = 'L';

        return $out;
    }

    /**
     * Returns the PDF code to render a single line of text.
     *
     * @param string      $txt         Text string to be processed.
     * @param array<int, int> $ordarr  Array of UTF-8 codepoints (integer values).
     * @param TTextDims   $dim         Array of dimensions
     * @param float       $posx        X position relative to the start of the current line.
     * @param float       $posy        Y position relative to the start of the current line (font baseline).
     * @param float       $width       Desired string width to force justification via word spacing (0 = automatic).
     * @param float       $strokewidth Stroke width.
     * @param float       $wordspacing Word spacing (use it only when width == 0).
     * @param float       $leading     Leading.
     * @param float       $rise        Text rise.
     * @param bool        $fill        If true fills the text.
     * @param bool        $stroke      If true stroke the text.
     * @param bool        $underline   If true underline the text.
     * @param bool        $linethrough If true line through the text.
     * @param bool        $overline    If true overline the text.
     * @param bool        $clip        If true activate clipping mode.
     * @param ?TextShadow $shadow      Text shadow parameters.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function getOutTextLine(
        string $txt,
        array $ordarr,
        array $dim,
        float $posx = 0,
        float $posy = 0,
        float $width = 0,
        float $strokewidth = 0,
        float $wordspacing = 0,
        float $leading = 0,
        float $rise = 0,
        bool $fill = true,
        bool $stroke = false,
        bool $underline = false,
        bool $linethrough = false,
        bool $overline = false,
        bool $clip = false,
        ?array $shadow = null,
    ): string {
        if ($txt === '' || $ordarr === []) {
            return '';
        }

        $out = '';

        // @mago-expect analysis:redundant-condition-given-docblock-type
        // @mago-expect analysis:redundant-condition-given-docblock-type
        if ($shadow !== null && $shadow !== []) {
            if ($shadow['xoffset'] < 0) {
                $posx += $shadow['xoffset'];
            }

            if ($shadow['yoffset'] < 0) {
                $posy += $shadow['yoffset'];
            }

            $out .= $this->graph->getStartTransform();
            $out .= $this->color->getPdfFillColor($shadow['color']);
            if ($this->isTransparencyAllowed()) {
                $out .= $this->graph->getAlpha($shadow['opacity'], $shadow['mode']);
            }
            $out .= $this->outTextLine(
                $txt,
                $ordarr,
                $dim,
                $posx + $shadow['xoffset'],
                $posy + $shadow['yoffset'],
                $width,
                0,
                $wordspacing,
                $leading,
                $rise,
                true,
                false,
                false,
                false,
                false,
                false,
            );
            $out .= $this->graph->getStopTransform();
        }

        return $out
        . $this->outTextLine(
            $txt,
            $ordarr,
            $dim,
            $posx,
            $posy,
            $width,
            $strokewidth,
            $wordspacing,
            $leading,
            $rise,
            $fill,
            $stroke,
            $underline,
            $linethrough,
            $overline,
            $clip,
        );
    }

    /**
     * Returns the PDF code to draw a shaped run on one line with the current font.
     *
     * The current font must be a TrueTypeUnicode font converted from the font program the
     * run was shaped with. Each glyph is recorded with its text for text extraction. The
     * character spacing of the font does not apply within the run; the stretching does.
     * When the run text is not empty and the PDF version is 1.5 or later, the run is
     * wrapped in a Span marked-content sequence with the run text as ActualText.
     * The content is not tagged: tagged documents use addShapedTextLine().
     * The last bounding box (getLastBBox()) is set to the run.
     *
     * See doc/SHAPED_TEXT.md.
     *
     * @param ShapedRun $run         Shaped run.
     * @param float     $posx        X position of the run start, in user units.
     * @param float     $posy        Y position of the baseline, in user units.
     * @param float     $strokewidth Stroke width.
     * @param float     $rise        Text rise of the baseline.
     * @param bool      $fill        If true fills the text.
     * @param bool      $stroke      If true stroke the text.
     * @param bool      $underline   If true underline the text.
     * @param bool      $linethrough If true line through the text.
     * @param bool      $overline    If true overline the text.
     * @param bool      $clip        If true activate clipping mode.
     *
     * @throws PdfException if the current font does not encode its text as glyph indices.
     * @throws \Com\Tecnick\Pdf\Font\Exception if a glyph index is outside the font.
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    public function getShapedTextLine(
        ShapedRun $run,
        float $posx = 0,
        float $posy = 0,
        float $strokewidth = 0,
        float $rise = 0,
        bool $fill = true,
        bool $stroke = false,
        bool $underline = false,
        bool $linethrough = false,
        bool $overline = false,
        bool $clip = false,
    ): string {
        $out = $this->getOutShapedTextLine(
            $run,
            $posx,
            $posy,
            $strokewidth,
            $rise,
            $fill,
            $stroke,
            $underline,
            $linethrough,
            $overline,
            $clip,
        );
        if ($run->getText() === '' || \version_compare($this->pdfver, '1.5', '<')) {
            return $out;
        }

        return (
            '/Span <</ActualText '
            . $this->formatPdfUaActualText($run->getText())
            . '>> BDC'
            . "\n"
            . $out
            . 'EMC'
            . "\n"
        );
    }

    /**
     * Draws a shaped run on one line of a page with the current font.
     *
     * Same as getShapedTextLine(). In tagged mode (PDF/UA, PDF/A level A) the content is
     * also tagged. An explicit page is selected while drawing, and the previous page is
     * selected again.
     *
     * See doc/SHAPED_TEXT.md.
     *
     * @param ShapedRun $run         Shaped run.
     * @param int       $pid         Page index. Omit or set it to -1 for the current page ID.
     * @param float     $posx        X position of the run start, in user units.
     * @param float     $posy        Y position of the baseline, in user units.
     * @param float     $strokewidth Stroke width.
     * @param float     $rise        Text rise of the baseline.
     * @param bool      $fill        If true fills the text.
     * @param bool      $stroke      If true stroke the text.
     * @param bool      $underline   If true underline the text.
     * @param bool      $linethrough If true line through the text.
     * @param bool      $overline    If true overline the text.
     * @param bool      $clip        If true activate clipping mode.
     *
     * @throws PdfException if the current font does not encode its text as glyph indices.
     * @throws \Com\Tecnick\Pdf\Font\Exception if a glyph index is outside the font.
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    public function addShapedTextLine(
        ShapedRun $run,
        int $pid = -1,
        float $posx = 0,
        float $posy = 0,
        float $strokewidth = 0,
        float $rise = 0,
        bool $fill = true,
        bool $stroke = false,
        bool $underline = false,
        bool $linethrough = false,
        bool $overline = false,
        bool $clip = false,
    ): void {
        $cpid = (int) $this->page->getPageId();
        $tpid = $pid < 0 ? $cpid : $pid;
        if ($tpid !== $cpid) {
            $this->setCurrentPage($tpid);
        }

        try {
            $out = $this->getShapedTextLine(
                $run,
                $posx,
                $posy,
                $strokewidth,
                $rise,
                $fill,
                $stroke,
                $underline,
                $linethrough,
                $overline,
                $clip,
            );
            $this->page->addContent($this->tagPdfUaTextContent($out, $tpid), $tpid);
        } finally {
            if ($tpid !== $cpid) {
                $this->setCurrentPage($cpid);
            }
        }
    }

    /**
     * Returns the width of a shaped run drawn with the current font, in user units.
     *
     * The width is the sum of the horizontal advances, at the current font size and
     * stretching.
     *
     * See doc/SHAPED_TEXT.md.
     *
     * @param ShapedRun $run Shaped run.
     *
     * @throws PdfException if the current font does not encode its text as glyph indices.
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    public function getShapedTextWidth(ShapedRun $run): float
    {
        $upem = $this->getShapedRunUnitsPerEm($run);
        $curfont = $this->font->getCurrentFont();

        return $this->toUnit(($run->getAdvance() * $curfont['size'] * $curfont['stretching']) / $upem);
    }

    /**
     * Returns the text object of a shaped run and its decorations, with no ActualText.
     *
     * @param ShapedRun $run         Shaped run.
     * @param float     $posx        X position of the run start, in user units.
     * @param float     $posy        Y position of the baseline, in user units.
     * @param float     $strokewidth Stroke width.
     * @param float     $rise        Text rise of the baseline.
     * @param bool      $fill        If true fills the text.
     * @param bool      $stroke      If true stroke the text.
     * @param bool      $underline   If true underline the text.
     * @param bool      $linethrough If true line through the text.
     * @param bool      $overline    If true overline the text.
     * @param bool      $clip        If true activate clipping mode.
     *
     * @throws PdfException if the current font does not encode its text as glyph indices.
     * @throws \Com\Tecnick\Pdf\Font\Exception if a glyph index is outside the font.
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function getOutShapedTextLine(
        ShapedRun $run,
        float $posx,
        float $posy,
        float $strokewidth,
        float $rise,
        bool $fill,
        bool $stroke,
        bool $underline,
        bool $linethrough,
        bool $overline,
        bool $clip,
    ): string {
        $upem = $this->getShapedRunUnitsPerEm($run);
        $glyphs = $run->getGlyphs();
        $widths = [];
        foreach ($glyphs as $glyph) {
            $widths[] = (float) $this->font->getCurrentGlyphWidth($glyph->gid);
        }

        $texts = $run->getGlyphTexts();
        $codes = [];
        foreach ($glyphs as $idx => $glyph) {
            $codes[] = $this->getShapedGlyphCode($glyph->gid, $texts[$idx] ?? '');
        }

        $curfont = $this->font->getCurrentFont();
        $this->bbox = $this->getNextBBoxList($this->bbox, [
            'x' => $posx,
            'y' => $posy - $this->toUnit($curfont['ascent']),
            'w' => $this->toUnit(($run->getAdvance() * $curfont['size'] * $curfont['stretching']) / $upem),
            'h' => $this->toUnit($curfont['height']),
        ]);

        return $this->getOutTextLineObject(
            ShapedContent::getOperators($run, $codes, $widths, $upem, $curfont['size'], $this->toPoints($rise)),
            $posx,
            $posy,
            $strokewidth,
            0,
            0,
            0,
            0,
            $fill,
            $stroke,
            $underline,
            $linethrough,
            $overline,
            $clip,
        );
    }

    /**
     * Returns the run units in one em of a shaped run drawn with the current font.
     *
     * @param ShapedRun $run Shaped run.
     *
     * @throws PdfException if the current font does not encode its text as glyph indices.
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function getShapedRunUnitsPerEm(ShapedRun $run): float
    {
        if (!$this->font->isCurrentGidEncoded()) {
            throw new PdfException('Shaped text needs a TrueTypeUnicode font that encodes its text as glyph indices');
        }

        $upem = $run->getUnitsPerEm();

        return $upem > 0 ? $upem : (float) $this->font->getCurrentUnitsPerEm();
    }

    /**
     * Records a glyph of a shaped run with its text and returns its character code,
     * or null when the glyph is not shown.
     *
     * Glyph 0 (.notdef) is not shown when the active conformance mode forbids it.
     *
     * @param int    $gid  Glyph index.
     * @param string $text UTF-8 text the glyph extracts as.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function getShapedGlyphCode(int $gid, string $text): ?int
    {
        if ($gid === 0) {
            if ($this->forbidsUnmappedGlyphs()) {
                $this->addWarning(
                    'The active conformance mode forbids a glyph with no Unicode mapping:'
                    . ' the glyph 0 (.notdef) of a shaped run was not drawn',
                );
                return null;
            }

            return 0;
        }

        $ordarr = $text === '' ? [] : \array_values($this->uniconv->strToOrdArr($text));
        $code = $this->font->addCurrentGlyph($gid, $ordarr);
        if ($this->font->getCurrentCodeText($code) !== $ordarr) {
            $this->addWarning(\sprintf(
                'The current font has no free character code for another text of the glyph %d:'
                . ' the glyph extracts as the text it was first recorded with',
                $gid,
            ));
        }

        return $code;
    }

    /**
     * Determine the paragraph base direction (RTL or LTR) from the logical
     * (pre-Bidi) codepoints: an explicit $forcedir wins, otherwise the first
     * strong character (UBA rules P2/P3) decides, otherwise the document
     * default applies.
     *
     * @param array<int, int> $logicalOrdArr Codepoints in logical (reading) order.
     * @param string          $forcedir      'R' forces RTL, 'L' forces LTR, '' = auto.
     */
    protected function isOrdArrBaseRtl(array $logicalOrdArr, string $forcedir): bool
    {
        $dir = $forcedir === '' ? '' : \strtoupper($forcedir[0]);
        if ($dir === 'R') {
            return true;
        }

        if ($dir === 'L') {
            return false;
        }

        // P2/P3: the first strong character (L, R or AL) sets the base direction.
        foreach ($logicalOrdArr as $ord) {
            $type = UnicodeType::getType($ord);
            if ($type === 'L') {
                return false;
            }

            if ($type === 'R' || $type === 'AL') {
                return true;
            }
        }

        // No strong character found: fall back to the document default direction.
        return $this->rtl;
    }

    /**
     * Cleanup the input text, convert it to UTF-8 array and get the dimensions.
     *
     * The code points are returned in logical order. When the text needs Bidi
     * reordering, $bidi holds the embedding levels used to reorder each line
     * after line breaking (see getVisualLineOrdArr()).
     *
     * The result is cached by getPreparedTextKey(). A cached result repeats the warnings
     * raised when it was computed. The codepoints added to the font subset are not added
     * again: the key holds the font key, and they are recorded on that font.
     *
     * @param string          $txt      Clean text string to be processed.
     * @param array<int, int> $ordarr   Array of UTF-8 codepoints (integer values).
     * @param TTextDims $dim Array of dimensions
     * @param string|TextDirection $forcedir If 'R' forces RTL, if 'L' forces LTR.
     * @param bool            $baseRtl  Out-param: true when the paragraph base direction is RTL.
     * @param TBidiLevels     $bidi     Out-param: resolved embedding level and paragraph
     *                                  embedding level of each code point, or empty arrays
     *                                  when no reordering is needed.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function prepareText(
        string &$txt,
        array &$ordarr,
        array &$dim,
        string|TextDirection $forcedir = '',
        bool &$baseRtl = false,
        array &$bidi = self::BIDI_NONE,
    ): void {
        $forcedir = $forcedir instanceof TextDirection ? $forcedir->value : $forcedir;

        $baseRtl = false;
        $bidi = self::BIDI_NONE;

        if ($txt === '') {
            return;
        }

        $key = $this->getPreparedTextKey($txt, $forcedir);
        $cached = $this->preparedText[$key] ?? null;
        if ($cached !== null) {
            [$txt, $ordarr, $dim, $baseRtl, $bidi, $warnings] = $cached;
            foreach ($warnings as $warning) {
                $this->addWarning($warning);
            }

            return;
        }

        $outer = $this->warningCapture;
        $this->warningCapture = [];
        try {
            $this->buildPreparedText($txt, $ordarr, $dim, $forcedir, $baseRtl, $bidi);
            $warnings = $this->warningCapture ?? [];
        } finally {
            $captured = $this->warningCapture ?? [];
            $this->warningCapture = $outer === null ? null : [...$outer, ...$captured];
        }

        $this->storePreparedText($key, [$txt, $ordarr, $dim, $baseRtl, $bidi, $warnings]);
    }

    /**
     * Store a prepareText() result. The cache is emptied before it exceeds
     * PREPARED_TEXT_CACHE_SIZE entries or PREPARED_TEXT_CACHE_BYTES key bytes;
     * a longer key is not stored.
     *
     * @param string $key Key from getPreparedTextKey().
     * @param array{string, array<int, int>, TTextDims, bool, TBidiLevels, list<string>} $entry Result.
     */
    protected function storePreparedText(string $key, array $entry): void
    {
        $size = \strlen($key);
        if ($size > self::PREPARED_TEXT_CACHE_BYTES) {
            return;
        }

        if (
            \count($this->preparedText) >= self::PREPARED_TEXT_CACHE_SIZE
            || ($this->preparedTextBytes + $size) > self::PREPARED_TEXT_CACHE_BYTES
        ) {
            $this->resetPreparedTextCache();
        }

        $this->preparedText[$key] = $entry;
        $this->preparedTextBytes += $size;
    }

    /**
     * Empty the prepared text cache.
     */
    protected function resetPreparedTextCache(): void
    {
        $this->preparedText = [];
        $this->preparedTextBytes = 0;
    }

    /**
     * Record a conformance warning, ignoring duplicates, and add it to the active capture.
     */
    #[\Override]
    protected function addWarning(string $message): void
    {
        if ($message !== '' && $this->warningCapture !== null) {
            $this->warningCapture[] = $message;
        }

        parent::addWarning($message);
    }

    /**
     * Returns the key of the prepareText() result: the text, the forced and default
     * directions, the cleanup state, the Unicode mode, the unmapped glyph mode and the
     * current font, size, spacing and stretching. The other settings that change the
     * result clear the cache when they change.
     *
     * @param string $txt      Text to prepare.
     * @param string $forcedir Forced direction.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function getPreparedTextKey(string $txt, string $forcedir): string
    {
        $font = $this->font->getCurrentFont();
        return (
            $font['key']
            . '|'
            . $font['size']
            . '|'
            . $font['spacing']
            . '|'
            . $font['stretching']
            . '|'
            . $forcedir
            . '|'
            . ($this->rtl ? 'R' : 'L')
            . ($this->isunicode ? 'U' : 'B')
            . ($this->dropsUnmappedOrds() ? 'D' : 'K')
            . $this->getTextCleanupKey()
            . '|'
            . $txt
        );
    }

    /**
     * Computes the prepareText() result.
     *
     * @param string          $txt      Text string to be processed.
     * @param array<int, int> $ordarr   Out-param: codepoints in logical order.
     * @param TTextDims       $dim      Out-param: dimensions.
     * @param string          $forcedir If 'R' forces RTL, if 'L' forces LTR.
     * @param bool            $baseRtl  Out-param: true when the paragraph base direction is RTL.
     * @param TBidiLevels     $bidi     Out-param: Bidi levels of $ordarr.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function buildPreparedText(
        string &$txt,
        array &$ordarr,
        array &$dim,
        string $forcedir,
        bool &$baseRtl,
        array &$bidi,
    ): void {
        $txt = $this->cleanupText($txt);
        /** @var array<int, int> $ordarr */
        $ordarr = \array_values($this->uniconv->strToOrdArr($txt));

        if ($this->isunicode && !$this->font->isCurrentByteFont()) {
            $baseRtl = $this->isOrdArrBaseRtl($ordarr, $forcedir);
            if (Bidi::isLtrIdentity($ordarr, $forcedir, true)) {
                // the bidirectional algorithm would return the text with every level at 0
                $ordarr = \array_values($this->replaceUnicodeChars($ordarr));
            } else {
                // the line break controls stay in the text, for the line breaking
                $bidiobj = new Bidi($txt, null, $ordarr, $forcedir, true, true);
                /** @var array<int, int> $ordarr */
                $ordarr = \array_values($bidiobj->getLogicalOrdArray());
                $bidi = $this->getPageAliasBidiLevels($ordarr, $this->getTextBidiLevels($bidiobj));
                [$ordarr, $bidi] = $this->mapOrdArrByLevelRun($ordarr, $bidi, $this->replaceUnicodeChars(...));
            }
        }

        if ($this->dropsUnmappedOrds()) {
            [$ordarr, $bidi] = $this->mapOrdArrByLevelRun($ordarr, $bidi, $this->getLayoutOrdArr(...));
        }

        if ($this->hyphen_patterns !== []) {
            $patterns = $this->hyphen_patterns;
            [$ordarr, $bidi] = $this->mapOrdArrByLevelRun(
                $ordarr,
                $bidi,
                /**
                 * @param array<int, int> $run
                 *
                 * @return array<int, int>
                 *
                 * @throws \Com\Tecnick\Unicode\Exception
                 */
                fn(array $run): array => $this->hyphenateTextOrdArr($patterns, $run),
            );
        }

        if ($this->autozerowidthbreaks) {
            [$ordarr, $bidi] = $this->mapOrdArrByLevelRun($ordarr, $bidi, $this->addOrdArrBreakPoints(...));
        }

        if ($this->ideographicbreaks) {
            [$ordarr, $bidi] = $this->mapOrdArrByLevelRun($ordarr, $bidi, $this->addOrdArrIdeographicBreaks(...));
        }

        if ($this->hyphenbreaks) {
            [$ordarr, $bidi] = $this->mapOrdArrByLevelRun($ordarr, $bidi, $this->addOrdArrHyphenBreaks(...));
        }

        $dim = $this->font->getOrdArrDims($ordarr);
    }

    /**
     * Returns the Bidi levels of the logical output, or empty arrays when every
     * code point is at level 0.
     *
     * @return TBidiLevels
     */
    protected function getTextBidiLevels(Bidi $bidiobj): array
    {
        /** @var array<int, int> $levels */
        $levels = \array_values($bidiobj->getLogicalLevels());
        if ($levels === [] || \max($levels) === 0) {
            return self::BIDI_NONE;
        }

        /** @var array<int, int> $pels */
        $pels = \array_values($bidiobj->getLogicalParagraphLevels());

        return [
            'level' => $levels,
            'pel' => $pels,
        ];
    }

    /**
     * Apply a code point transformation to each run of code points that share the
     * same embedding level and paragraph embedding level. The output code points
     * of a run get the levels of that run.
     *
     * @param array<int, int> $ordarr Code points in logical order.
     * @param TBidiLevels     $bidi   Bidi levels of $ordarr.
     * @param callable(array<int, int>): array<int, int> $transform Code point transformation.
     *
     * @return array{0: array<int, int>, 1: TBidiLevels}
     */
    protected function mapOrdArrByLevelRun(array $ordarr, array $bidi, callable $transform): array
    {
        if ($bidi['level'] === []) {
            return [\array_values($transform($ordarr)), $bidi];
        }

        $outord = [];
        $outlevel = [];
        $outpel = [];
        $num = \count($ordarr);
        $start = 0;
        for ($idx = 1; $idx <= $num; ++$idx) {
            $level = $bidi['level'][$start] ?? 0;
            $pel = $bidi['pel'][$start] ?? 0;
            if ($idx < $num && ($bidi['level'][$idx] ?? 0) === $level && ($bidi['pel'][$idx] ?? 0) === $pel) {
                continue;
            }

            foreach ($transform(\array_slice($ordarr, $start, $idx - $start)) as $ord) {
                $outord[] = $ord;
                $outlevel[] = $level;
                $outpel[] = $pel;
            }

            $start = $idx;
        }

        return [$outord, ['level' => $outlevel, 'pel' => $outpel]];
    }

    /**
     * Reorder code points from logical to visual order, as a single line of each
     * paragraph (UAX #9 rules L1, L2 and L4).
     *
     * @param array<int, int> $ordarr Code points in logical order.
     * @param TBidiLevels     $bidi   Bidi levels of $ordarr.
     *
     * @return array<int, int> Code points in visual order.
     *
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function reorderOrdArr(array $ordarr, array $bidi): array
    {
        $ordarr = \array_values($ordarr);
        if ($bidi['level'] === [] || $ordarr === []) {
            return $ordarr;
        }

        $visual = [];
        $num = \count($ordarr);
        $start = 0;
        for ($idx = 0; $idx <= $num; ++$idx) {
            $ord = $ordarr[$idx] ?? null;
            $pel = $bidi['pel'][$start] ?? 0;
            $separator = $ord !== null && UnicodeType::getType($ord) === 'B';
            if ($ord !== null && !$separator && ($bidi['pel'][$idx] ?? 0) === $pel) {
                continue;
            }

            if ($idx > $start) {
                $len = $idx - $start;
                \array_push($visual, ...Bidi::reorderLine(
                    \array_slice($ordarr, $start, $len),
                    \array_slice($bidi['level'], $start, $len),
                    $pel,
                ));
            }

            $start = $idx;
            if ($separator) {
                $visual[] = $ord;
                $start = $idx + 1;
            }
        }

        return $visual;
    }

    /**
     * Returns the code points of a line in visual order, ready to be rendered.
     *
     * A SOFT HYPHEN at the logical end of the line is rendered as a HYPHEN; the
     * other INVISIBLE_ORD code points are removed.
     *
     * @param array<int, int> $ordarr Code points of the paragraph in logical order.
     * @param TBidiLevels     $bidi   Bidi levels of $ordarr.
     * @param int             $pos    Position of the first code point of the line.
     * @param int             $chars  Number of code points of the line.
     *
     * @return array<int, int>
     *
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function getVisualLineOrdArr(array $ordarr, array $bidi, int $pos, int $chars): array
    {
        $line = \array_values(\array_slice($ordarr, $pos, $chars));
        $last = \count($line) - 1;
        if ($last >= 0 && ($line[$last] ?? 0) === UnicodeConstant::SOFT_HYPHEN) {
            $line[$last] = UnicodeConstant::HYPHEN;
        }

        $line = $this->reorderOrdArr($line, $this->sliceBidiLevels($bidi, $pos, $chars));

        return \array_values(\array_filter($line, static fn(int $ord): bool => !isset(self::INVISIBLE_ORD[$ord])));
    }

    /**
     * Returns true when the given code point is a word separator that splitLines()
     * drops at a line break: a whitespace, segment or paragraph separator.
     * Boundary neutrals (zero width space, soft hyphen) and no-break spaces are excluded.
     *
     * @param ?int $ord Code point following a line, or null at the end of the text.
     */
    protected function isWrapWordSeparator(?int $ord): bool
    {
        if ($ord === null || isset(self::NO_BREAK_ORD[$ord])) {
            return false;
        }

        $type = UnicodeType::getType($ord);

        return $type === 'WS' || $type === 'S' || $type === 'B';
    }

    /**
     * Returns a text object that shows a single space ending (or starting) at the
     * given position. The space has no ink: it marks a word break in the text
     * content without changing the rendered output.
     *
     * @param float $posx  Abscissa of the end of the space, or of its start when $start is true.
     * @param float $posy  Ordinate of the font baseline.
     * @param bool  $start If true, the space starts at $posx.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function getOutWordSeparator(float $posx, float $posy, bool $start = false): string
    {
        $curfont = $this->font->getCurrentFont();
        $this->font->addSubsetChar($curfont['key'], UnicodeConstant::SPACE);
        $str = ' ';
        if ($this->isunicode && !$this->font->isCurrentByteFont()) {
            $str = $this->encrypt->escapeString($this->getOutCompositeStr([UnicodeConstant::SPACE]));
        }

        $width = $this->toUnit($this->font->getCharWidth(UnicodeConstant::SPACE));
        $out = $this->getOutTextShowing($str, 'Tj');
        $out = $this->getOutTextPosXY($out, $start ? $posx : $posx - $width, $posy, 'Td');
        // An explicit fill mode: an inherited clipping mode would clip with an empty path.
        $out = $this->getOutTextStateOperatorTr($out, 0);
        if ($this->font->isCurrentGidEncoded()) {
            $out = $curfont['outraw'] . ' ' . $out;
        }

        return $this->getOutTextObject($out);
    }

    /**
     * Returns the slice of the Bidi levels from $pos, optionally limited to $length entries.
     *
     * @param TBidiLevels $bidi   Bidi levels.
     * @param int         $pos    Start position.
     * @param ?int        $length Number of entries, or null for all the remaining entries.
     *
     * @return TBidiLevels
     */
    protected function sliceBidiLevels(array $bidi, int $pos, ?int $length = null): array
    {
        if ($bidi['level'] === []) {
            return self::BIDI_NONE;
        }

        return [
            'level' => \array_values(\array_slice($bidi['level'], $pos, $length)),
            'pel' => \array_values(\array_slice($bidi['pel'], $pos, $length)),
        ];
    }

    /**
     * Drop the line break opportunities that fall on a non-breaking code point.
     *
     * The font layer derives them from the Bidi class, which groups FIGURE SPACE
     * with the ordinary spaces and WORD JOINER with the zero width space.
     *
     * @param TTextDims $dim Array of dimensions.
     *
     * @return TTextDims Array of dimensions with the break opportunities filtered.
     */
    protected function removeNoBreakSplits(array $dim): array
    {
        $split = [];
        foreach ($dim['split'] as $data) {
            if (isset(self::NO_BREAK_ORD[$data['ord']])) {
                continue;
            }

            $split[] = $data;
        }

        if (\count($split) === \count($dim['split'])) {
            return $dim;
        }

        $dim['split'] = $split;
        $dim['words'] = \count($split);

        return $dim;
    }

    /**
     * Split the text into lines to fit the specified width.
     *
     * @param array<int, int> $ordarr   Array of UTF-8 codepoints (integer values).
     * @param TTextDims       $dim      Array of dimensions.
     * @param float           $pwidth   Max line width in internal points.
     * @param float           $poffset  Horizontal offset to apply to the line start in internal points.
     *
     * @return array<int, TextLinePos> Array of lines metrics.
     *
     * @param TTextDims       $dim
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function splitLines(array $ordarr, array $dim, float $pwidth, float $poffset = 0): array
    {
        if ($ordarr === []) {
            // no lines
            return [];
        }

        $line_width = $pwidth - $poffset;

        $dim = $this->removeNoBreakSplits($dim);

        $dimChars = $dim['chars'];
        $dimWords = $dim['words'];
        $split = $dim['split'];

        $single = $this->getSingleTextLine($dim, $line_width);
        if ($single !== null) {
            // the input text fits in a single line
            return [$single];
        }

        $lines = [];
        $posstart = 0;
        $posend = 0;
        $prev_spaces = 0;
        $prev_totwidth = 0;
        $prev_totspacewidth = 0;
        $prev_words = 0;
        $num_words = \count($split);
        $soft_hyphen_width = $this->font->getCharWidth(UnicodeConstant::HYPHEN);

        for ($word = 0; $word < $num_words; $word++) {
            $data = $split[$word] ?? null;
            if ($data === null) {
                continue;
            }

            $dataTotWidth = $data['totwidth'];
            $curwidth = $dataTotWidth - $prev_totwidth;
            // Breaking at a soft hyphen renders a hyphen, so its width belongs to the line.
            if ($data['ord'] === UnicodeConstant::SOFT_HYPHEN) {
                $curwidth += $soft_hyphen_width;
            }

            $lineSpacing = ($data['spaces'] - $prev_spaces) * $this->textSplitWordSpacing;
            $overline = ($curwidth + $lineSpacing) > ($line_width + self::LINE_FIT_EPSILON);

            // The previous word can end the current line only when it is on it,
            // otherwise moving back would not advance the line start.
            $prevdata = $split[$word - 1] ?? null;
            if ($prevdata !== null && (int) $prevdata['pos'] < $posstart) {
                $prevdata = null;
            }

            if ($overline && $prevdata === null && $curwidth <= ($pwidth + self::LINE_FIT_EPSILON)) {
                // The current line is the one shortened by $poffset and has no word to
                // leave behind, while the current word fits a full line: close the line
                // empty so that the word is laid out at the full width.
                $lines[] = $this->getEmptyTextLine($posstart);
                $line_width = $pwidth;
                $overline = false;
            }

            if ($overline && $prevdata === null && $this->wordbreakfallback) {
                // No word to leave behind and the word does not fit a line: break it
                // between two characters, at the widest prefix that fits each line.
                $segend = (int) $data['pos'];
                $sepextra = $data['ord'] === UnicodeConstant::SOFT_HYPHEN ? $soft_hyphen_width : 0.0;
                $restwidth = $this->breakTextWordToLines(
                    $ordarr,
                    $lines,
                    $posstart,
                    $line_width,
                    $pwidth,
                    $segend,
                    $sepextra,
                    $curwidth,
                );
                $prev_totwidth = $dataTotWidth - ($restwidth - $sepextra);
                $curwidth = $restwidth;
                $overline = $curwidth > ($line_width + self::LINE_FIT_EPSILON);
            }

            if ($data['septype'] === 'B' || $overline) {
                // the current word is a line break or does not fit in the current line
                if ($overline && $prevdata !== null) {
                    // the current word does not fit in the current line
                    $data = $prevdata;
                    $dataTotWidth = $data['totwidth'];
                    --$word;
                }

                $posend = (int) $data['pos'];
                $totwidth = $dataTotWidth;
                $totspacewidth = $data['totspacewidth'];
                $spaces = (int) $data['spaces'];
                $septype = $data['septype'];

                $sepend = 0;
                $sepwidth = 0;
                $ord = $data['ord'];
                if ($ord === UnicodeConstant::SOFT_HYPHEN) {
                    $sepend = 1;
                    $sepwidth = $soft_hyphen_width;
                }

                $lines[] = [
                    'pos' => $posstart,
                    'chars' => $posend - $posstart + $sepend,
                    'spaces' => $spaces - $prev_spaces,
                    'septype' => $septype,
                    'totwidth' => $totwidth - $prev_totwidth + $sepwidth,
                    'totspacewidth' => $totspacewidth - $prev_totspacewidth,
                    'words' => $word - $prev_words,
                ];

                $chrwidth = $this->font->getCharWidth($ord);
                $prev_totwidth = $totwidth + $chrwidth;
                $prev_totspacewidth = $totspacewidth;
                $prev_spaces = $spaces;
                if ($septype === 'WS') {
                    ++$prev_spaces;
                    $prev_totspacewidth += $chrwidth;
                }
                $prev_words = $word;
                $line_width = $pwidth;
                $posstart = $posend + 1; // skip word separator
            }
        }

        if ($posstart < $dimChars) {
            $this->addLastTextLine(
                $lines,
                $split,
                $dimChars,
                $dimWords,
                $posstart,
                $prev_spaces,
                $prev_totwidth,
                $prev_totspacewidth,
                $prev_words,
            );
        }

        return $lines;
    }

    /**
     * Returns the metrics of the text as a single line when it fits the line width
     * and has no explicit line break, or null.
     *
     * @param TTextDims $dim Text dimensions.
     * @param float $line_width Width of the first line in internal points.
     *
     * @return ?TextLinePos
     */
    protected function getSingleTextLine(array $dim, float $line_width): ?array
    {
        $dimTotWidth = $dim['totwidth'];
        $dimChars = $dim['chars'];
        $dimSpaces = $dim['spaces'];
        $dimTotSpaceWidth = $dim['totspacewidth'];
        $dimWords = $dim['words'];
        $split = $dim['split'];

        $hasExplicitLineBreak = false;
        foreach ($split as $splitData) {
            if ($splitData['septype'] !== 'B') {
                continue;
            }

            $hasExplicitLineBreak = true;
            break;
        }

        $dimWidth = $dimTotWidth + ($dimSpaces * $this->textSplitWordSpacing);
        if (!$hasExplicitLineBreak && $dimWidth <= ($line_width + self::LINE_FIT_EPSILON)) {
            return [
                'pos' => 0,
                'chars' => $dimChars,
                'spaces' => $dimSpaces,
                'septype' => 'BN',
                'totwidth' => $dimTotWidth,
                'totspacewidth' => $dimTotSpaceWidth,
                'words' => $dimWords,
            ];
        }

        return null;
    }

    /**
     * Returns the metrics of an empty line closed by a line break at the given position.
     *
     * @return TextLinePos
     */
    protected function getEmptyTextLine(int $pos): array
    {
        return [
            'pos' => $pos,
            'chars' => 0,
            'spaces' => 0,
            'septype' => 'B',
            'totwidth' => 0.0,
            'totspacewidth' => 0.0,
            'words' => 0,
        ];
    }

    /**
     * Break a word that does not fit a line between two characters, adding a line
     * at the widest prefix that fits each line, and return the width of the rest
     * of the word.
     *
     * @param array<int, int> $ordarr Array of UTF-8 codepoints.
     * @param array<int, TextLinePos> $lines Lines, extended.
     * @param int $posstart Position of the line start, advanced.
     * @param float $line_width Width of the current line in internal points, set to $pwidth.
     * @param float $pwidth Max line width in internal points.
     * @param int $segend Position of the word end.
     * @param float $sepextra Width of the hyphen rendered at a soft hyphen break.
     * @param float $curwidth Width of the word in internal points.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function breakTextWordToLines(
        array $ordarr,
        array &$lines,
        int &$posstart,
        float &$line_width,
        float $pwidth,
        int $segend,
        float $sepextra,
        float $curwidth,
    ): float {
        $restwidth = $curwidth;
        while ($restwidth > ($line_width + self::LINE_FIT_EPSILON) && $posstart < $segend) {
            $piece = $this->getOrdArrFittingPrefix($ordarr, $posstart, $segend, $line_width);
            $lines[] = [
                'pos' => $posstart,
                'chars' => $piece['chars'],
                'spaces' => 0,
                'septype' => 'BN',
                'totwidth' => $piece['width'],
                'totspacewidth' => 0.0,
                'words' => 0,
            ];
            $posstart += $piece['chars'];
            $line_width = $pwidth;
            $restwidth = $this->getOrdArrSliceWidth($ordarr, $posstart, $segend) + $sepextra;
        }

        return $restwidth;
    }

    /**
     * Add the line of the text that follows the last line break.
     *
     * @param array<int, TextLinePos> $lines Lines, extended.
     * @param array<int, TTextSplit> $split Word splits.
     * @param int $dimChars Number of characters of the text.
     * @param int $dimWords Number of words of the text.
     * @param int $posstart Position of the line start.
     * @param int $prev_spaces Number of spaces before the line.
     * @param float $prev_totwidth Width before the line in internal points.
     * @param float $prev_totspacewidth Space width before the line in internal points.
     * @param int $prev_words Number of words before the line.
     */
    protected function addLastTextLine(
        array &$lines,
        array $split,
        int $dimChars,
        int $dimWords,
        int $posstart,
        int $prev_spaces,
        float $prev_totwidth,
        float $prev_totspacewidth,
        int $prev_words,
    ): void {
        $lastWord = $dimWords - 1;
        $last = $split[$lastWord] ?? null;
        if ($last === null) {
            return;
        }

        $lastSpaces = (int) $last['spaces'];
        $lastSepType = $last['septype'];
        $lastTotWidth = $last['totwidth'];
        $lastTotSpaceWidth = $last['totspacewidth'];
        $lines[] = [
            'pos' => $posstart,
            'chars' => $dimChars - $posstart,
            'spaces' => $lastSpaces - $prev_spaces,
            'septype' => $lastSepType,
            'totwidth' => $lastTotWidth - $prev_totwidth,
            'totspacewidth' => $lastTotSpaceWidth - $prev_totspacewidth,
            'words' => $dimWords - $prev_words,
        ];
    }

    /**
     * Returns the width (internal points) of the code points from $start to $end
     * (excluded) in the current font.
     *
     * @param array<int, int> $ordarr Array of UTF-8 codepoints (integer values).
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function getOrdArrSliceWidth(array $ordarr, int $start, int $end): float
    {
        if ($end <= $start) {
            return 0.0;
        }

        return $this->font->getOrdArrDims(\array_slice($ordarr, $start, $end - $start))['totwidth'];
    }

    /**
     * Returns the number of code points and the width (internal points) of the longest
     * part of the word from $start to $end (excluded) that fits $width and ends where
     * isCharBreakAllowed() allows it. At least one character is taken, and at least one
     * is left after it when the word has more than one.
     *
     * @param array<int, int> $ordarr Array of UTF-8 codepoints (integer values).
     *
     * @return array{chars: int, width: float}
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function getOrdArrFittingPrefix(array $ordarr, int $start, int $end, float $width): array
    {
        $breaks = [];
        $last = ($end - $start) > 1 ? $end - 1 : $end;
        for ($pos = $start + 1; $pos <= $last; ++$pos) {
            if ($pos !== $end && !$this->isCharBreakAllowed($ordarr[$pos - 1] ?? -1, $ordarr[$pos] ?? -1)) {
                continue;
            }

            $breaks[] = $pos;
        }

        if ($breaks === []) {
            return ['chars' => $end - $start, 'width' => $this->getOrdArrSliceWidth($ordarr, $start, $end)];
        }

        // The widths grow with the position: find the last break that fits.
        $low = 0;
        $high = \count($breaks) - 1;
        $best = -1;
        while ($low <= $high) {
            $mid = \intdiv($low + $high, 2);
            $pos = $breaks[$mid] ?? $end;
            if ($this->getOrdArrSliceWidth($ordarr, $start, $pos) <= ($width + self::LINE_FIT_EPSILON)) {
                $best = $mid;
                $low = $mid + 1;
                continue;
            }

            $high = $mid - 1;
        }

        $pos = $breaks[\max(0, $best)] ?? $end;

        return ['chars' => $pos - $start, 'width' => $this->getOrdArrSliceWidth($ordarr, $start, $pos)];
    }

    /**
     * Returns true when a word may be broken between the two code points without
     * splitting a character: the second is not a combining mark, a joiner or an emoji
     * modifier, and neither is a joiner or a no-break code point (word joiner, no-break
     * spaces).
     */
    protected function isCharBreakAllowed(int $prev, int $ord): bool
    {
        foreach ([$prev, $ord] as $code) {
            if (isset(self::JOINER_ORD[$code]) || isset(self::NO_BREAK_ORD[$code])) {
                return false;
            }
        }

        if ($ord >= 0x1_F3FB && $ord <= 0x1_F3FF) {
            return false;
        }

        return !$this->isCombiningMarkOrd($ord);
    }

    /**
     * Enable or disable the breaking of a word wider than the line between two
     * characters. When disabled, such a word overflows the line. Enabled by default.
     *
     * @param bool $enabled
     */
    public function enableWordBreakFallback(bool $enabled): void
    {
        $this->wordbreakfallback = $enabled;
    }

    /**
     * Returns the PDF code to render a line of text.
     *
     * @param string          $txt         Clean text string to be processed.
     * @param array<int, int> $ordarr      Array of UTF-8 codepoints (integer values).
     * @param TTextDims       $dim         Array of dimensions.
     * @param float           $posx        X position relative to the start of the current line.
     * @param float           $posy        Y position relative to the start of the current line (font baseline).
     * @param float           $width       Desired string width to force justification via word spacing (0 = automatic).
     * @param float           $strokewidth Stroke width.
     * @param float           $wordspacing Word spacing (use it only when width == 0).
     * @param float           $leading     Leading.
     * @param float           $rise        Text rise.
     * @param bool            $fill        If true fills the text.
     * @param bool            $stroke      If true stroke the text.
     * @param bool            $underline   If true underline the text.
     * @param bool            $linethrough If true line through the text.
     * @param bool            $overline    If true overline the text.
     * @param bool            $clip        If true activate clipping mode.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function outTextLine(
        string $txt,
        array $ordarr,
        array $dim,
        float $posx = 0,
        float $posy = 0,
        float $width = 0,
        float $strokewidth = 0,
        float $wordspacing = 0,
        float $leading = 0,
        float $rise = 0,
        bool $fill = true,
        bool $stroke = false,
        bool $underline = false,
        bool $linethrough = false,
        bool $overline = false,
        bool $clip = false,
    ): string {
        if ($txt === '' || $ordarr === []) {
            return '';
        }

        $width = $width > 0 ? $width : 0;
        $curfont = $this->font->getCurrentFont();
        $this->bbox = $this->getNextBBoxList($this->bbox, [
            'x' => $posx,
            'y' => $posy - $this->toUnit($curfont['ascent']),
            'w' => $width,
            'h' => $this->toUnit($curfont['height']),
        ]);

        $out = $this->getJustifiedString($txt, $ordarr, $dim, $width);

        return $this->getOutTextLineObject(
            $out,
            $posx,
            $posy,
            $strokewidth,
            $wordspacing,
            $curfont['spacing'],
            $leading,
            $rise,
            $fill,
            $stroke,
            $underline,
            $linethrough,
            $overline,
            $clip,
        );
    }

    /**
     * Returns the text object of a line and its decorations.
     *
     * The decorations are drawn along the last bounding box.
     *
     * @param string $showing     Text showing operators.
     * @param float  $posx        X position of the baseline start.
     * @param float  $posy        Y position of the baseline.
     * @param float  $strokewidth Stroke width.
     * @param float  $wordspacing Word spacing.
     * @param float  $charspacing Character spacing in points.
     * @param float  $leading     Leading.
     * @param float  $rise        Text rise.
     * @param bool   $fill        If true fills the text.
     * @param bool   $stroke      If true stroke the text.
     * @param bool   $underline   If true underline the text.
     * @param bool   $linethrough If true line through the text.
     * @param bool   $overline    If true overline the text.
     * @param bool   $clip        If true activate clipping mode.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     */
    protected function getOutTextLineObject(
        string $showing,
        float $posx,
        float $posy,
        float $strokewidth,
        float $wordspacing,
        float $charspacing,
        float $leading,
        float $rise,
        bool $fill,
        bool $stroke,
        bool $underline,
        bool $linethrough,
        bool $overline,
        bool $clip,
    ): string {
        $curfont = $this->font->getCurrentFont();
        /**
         * @var array{
         *     fakestyle: string,
         *     outraw: string,
         *     size: float,
         *     stretching: float,
         *     ut: float,
         * } $curfont
         */
        $synth = $this->getSyntheticStyle($curfont['fakestyle']);

        // Text that is neither filled nor stroked is invisible or a clipping source, so
        // stroking it to synthesize the bold would paint glyphs that must not be painted.
        if ($synth['bold'] && ($fill || $stroke)) {
            $stroke = true;
            $strokewidth = \max($strokewidth, $this->toUnit($curfont['size'] / self::SYNTHETIC_BOLD_DIVISOR));
        }

        // The glyph origin sits on the baseline, so the shear leans the ascenders to the
        // right and the descenders to the left, as a real italic does.
        $out = $synth['shear'] === 0.0
            ? $this->getOutTextPosXY($showing, $posx, $posy, 'Td')
            : $this->getOutTextPosMatrix($showing, [
                1.0,
                0.0,
                $synth['shear'],
                1.0,
                $this->toPoints($posx),
                $this->toYPoints($posy),
            ]);

        $trmode = $this->getTextRenderingMode($fill, $stroke, $clip);
        $out = $this->getOutTextStateOperatorw($out, $this->toPoints($strokewidth), $stroke);
        $out = $this->getOutTextStateOperatorTr($out, $trmode);
        $out = $this->getOutTextStateOperatorTw($out, $this->toPoints($wordspacing));
        $out = $this->getOutTextStateOperatorTc($out, $charspacing);
        $out = $this->getOutTextStateOperatorTz($out, $curfont['stretching']);
        $out = $this->getOutTextStateOperatorTL($out, $this->toPoints($leading));
        $out = $this->getOutTextStateOperatorTs($out, $this->toPoints($rise));
        // A GID encoded font carries its own glyph indices as character codes, so the
        // text object must select the font the string was encoded with: a font selected
        // earlier on the page would resolve those codes to the wrong glyphs.
        // The codes of any other font are independent of it, so the font selection is
        // left to the page.
        if ($this->font->isCurrentGidEncoded()) {
            $out = $curfont['outraw'] . ' ' . $out;
        }

        $out = $this->getOutTextObject($out);

        $bbox = $this->getLastBBox();
        if ($underline) {
            $out .= $this->getOutUTOLine(
                $this->toPoints($bbox['x']),
                $this->toYPoints($bbox['y'] + $bbox['h']),
                $this->toPoints($bbox['w']),
                $curfont['ut'],
            );
        }

        if ($linethrough) {
            $out .= $this->getOutUTOLine(
                $this->toPoints($bbox['x']),
                $this->toYPoints($bbox['y'] + ($bbox['h'] / 2)),
                $this->toPoints($bbox['w']),
                $curfont['ut'],
            );
        }

        if ($overline) {
            $out .= $this->getOutUTOLine(
                $this->toPoints($bbox['x']),
                $this->toYPoints($bbox['y']),
                $this->toPoints($bbox['w']),
                $curfont['ut'],
            );
        }

        return $out;
    }

    /**
     * Return the raw PDF command to print a graphic line.
     * This is used for text underline, overline and line-through.
     *
     * @param float $pntx X position in internal points.
     * @param float $pnty Y position in internal points.
     * @param float $pwidth Line width in internal points.
     * @param float $psize Line tickness in internal points.
     *
     * @return string Raw PDF data.
     */
    protected function getOutUTOLine(float $pntx, float $pnty, float $pwidth, float $psize): string
    {
        return \sprintf('%F %F %F %F re f' . "\n", $pntx, $pnty, $pwidth, $psize);
    }

    /**
     * Returns the last text fragment bounding box as {x, y, w, h} (left, top, width, height).
     *
     * @return TBBox  Array of bounding box values.
     */
    public function getLastBBox(): array
    {
        $idx = \array_key_last($this->bbox);
        if ($idx === null) {
            return self::BBOX_DEFAULT;
        }

        return $this->bbox[$idx];
    }

    /**
     * Returns the last Text bounding box as {x, y, w, h} (left, top, width, height).
     *
     * @return TBBox  Array of bounding box values.
     */
    public function getLastTextBBox(): array
    {
        $idx = \array_key_last($this->textbbox);
        if ($idx === null) {
            return self::BBOX_DEFAULT;
        }

        return $this->textbbox[$idx];
    }

    /**
     * Returns the last Cell bounding box as {x, y, w, h} (left, top, width, height).
     *
     * @return TBBox  Array of bounding box values.
     */
    public function getLastCellBBox(): array
    {
        $idx = \array_key_last($this->cellbbox);
        if ($idx === null) {
            return self::BBOX_DEFAULT;
        }

        return $this->cellbbox[$idx];
    }

    /**
     * Remove special characters from the text string:
     *     - 'CARRIAGE RETURN' (U+000D) is replaced by a space
     *     - 'SHY' (U+00AD) SOFT HYPHEN is removed
     *
     * @param string $txt Text string to be processed.
     *
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function cleanupText(string $txt): string
    {
        $txt = \str_replace("\r", ' ', $txt);
        return \str_replace($this->uniconv->chr(UnicodeConstant::SOFT_HYPHEN), '', $txt);
    }

    /**
     * Returns the string to be used as input for getOutTextShowing().
     *
     * @param string          $txt      Clean text string to be processed.
     * @param array<int, int> $ordarr   Array of UTF-8 codepoints (integer values).
     * @param TTextDims       $dim      Array of dimensions
     * @param float           $width    Desired string width in points (0 = automatic).
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function getJustifiedString(string $txt, array $ordarr, array $dim, float $width = 0): string
    {
        $pwidth = $this->toPoints($width);

        $this->bbox = $this->getNextBBoxList($this->bbox, $this->getLastBBox());
        $bboxid = (int) \array_key_last($this->bbox);
        // Mark IDs of the page number aliases written in this line.
        $aliases = [];

        if (!$this->isunicode || $this->font->isCurrentByteFont()) {
            if ($this->isunicode) {
                $txt = $this->getOutAliasEscapedStr($ordarr, $aliases);
            } else {
                $txt = $this->encrypt->escapeString($txt);
            }
            $txt = $this->getOutAliasTextShowing($txt, $aliases);
            if ($pwidth > 0) {
                $spacesVal = (int) $dim['spaces'];
                $spaces = $spacesVal !== 0 ? $spacesVal : 1;
                $totWidth = $dim['totwidth'];
                $bytefont = $this->font->getCurrentFont();
                $bytestretch = $bytefont['stretching'] > 0.0 ? $bytefont['stretching'] : 1.0;
                // Tw word spacing is multiplied by the horizontal scale (Tz/100) at
                // render time, so divide by the stretching ratio to fill exactly to $pwidth.
                $spacewidth = (($pwidth - $totWidth) / $spaces) / $bytestretch;
                return $this->getOutTextStateOperatorTw($txt, $spacewidth);
            }
            $totWidth = $dim['totwidth'];
            $this->bbox[$bboxid]['w'] = $this->toUnit($totWidth);
            return $txt;
        }

        if ($pwidth <= 0) {
            $txt = $this->getOutAliasEscapedStr($ordarr, $aliases);
            $totWidth = $dim['totwidth'];
            $this->bbox[$bboxid]['w'] = $this->toUnit($totWidth);
            return $this->getOutAliasTextShowing($txt, $aliases);
        }

        $font = $this->font->getCurrentFont();
        $fontsize = $font['size'];
        if ($fontsize === 0.0) {
            $fontsize = 1;
        }

        $stretching = $font['stretching'] > 0.0 ? $font['stretching'] : 1.0;

        $spacesVal = (int) $dim['spaces'];
        $spaces = $spacesVal !== 0 ? $spacesVal : 1;
        $totWidth = $dim['totwidth'];
        $totSpaceWidth = $dim['totspacewidth'];
        // The TJ inter-word adjustment is scaled by the horizontal scale (Tz/100) at
        // render time, so divide by the stretching ratio to fill exactly to $pwidth.
        $spacewidth = (($pwidth - $totWidth + $totSpaceWidth) / $spaces) / $stretching;
        // Each space glyph is kept, so that the text keeps its word breaks: the
        // adjustment that follows it excludes the glyph advance (width and Tc).
        $spacewidth -= ($this->font->getCharWidth(UnicodeConstant::SPACE) / $stretching) + $font['spacing'];
        $spacewidth = (-1000 * $spacewidth) / $fontsize;

        // The split is done on the codepoints: searching the encoded string for the
        // character code of the space would also match the halves of two adjacent codes.
        $chunks = [];
        $chunk = [];
        foreach ($ordarr as $ord) {
            $chunk[] = $ord;
            if ($ord === UnicodeConstant::SPACE) {
                $chunks[] = $chunk;
                $chunk = [];
            }
        }

        $chunks[] = $chunk;

        $parts = [];
        foreach ($chunks as $chunk) {
            $parts[] = $this->getOutAliasEscapedStr($chunk, $aliases);
        }

        $txt = \implode(\sprintf(') %F (', $spacewidth), $parts);

        return $this->getOutAliasTextShowing($txt, $aliases, 'TJ');
    }

    /**
     * Returns the escaped character codes of the given codepoints for the current font.
     *
     * @param array<int, int> $ordarr Array of UTF-8 codepoints (integer values).
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function getOutEscapedStr(array $ordarr): string
    {
        if ($this->font->isCurrentByteFont()) {
            $latin = $this->uniconv->uniArrToLatinArr($this->getOrdArrWithoutSelectors($ordarr));
            /** @var array<int<0, 255>> $latin */
            return $this->encrypt->escapeString($this->uniconv->latinArrToStr($latin));
        }

        return $this->encrypt->escapeString($this->getOutCompositeStr($ordarr));
    }

    /**
     * Returns the escaped character codes of the given codepoints for the current font,
     * with each page number alias written as a separate placeholder string operand:
     * the string is closed before the placeholder and reopened after it.
     *
     * @param array<int, int> $ordarr  Array of UTF-8 codepoints (integer values).
     * @param array<int, int> $aliases Mark IDs of the aliases, appended in place.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function getOutAliasEscapedStr(array $ordarr, array &$aliases): string
    {
        $ordarr = \array_values($ordarr);
        $out = '';
        $start = 0;
        foreach ($this->getPageAliasPositions($ordarr) as $pos => $kind) {
            $len = \strlen(self::PAGE_ALIASES[$kind] ?? '');
            $out .= $this->getOutEscapedStr(\array_slice($ordarr, $start, $pos - $start));
            $mid = $this->addPageAliasMark($kind, \array_slice($ordarr, $pos, $len));
            $aliases[] = $mid;
            $out .= ')' . $this->getPageAliasMarkStr($mid) . '(';
            $start = $pos + $len;
        }

        return $out . $this->getOutEscapedStr(\array_slice($ordarr, $start));
    }

    /**
     * Returns the text showing operator for the escaped string: a TJ array when the
     * string holds page number alias placeholders, otherwise the operator of $mode.
     *
     * @param string          $str     Escaped string, as returned by getOutAliasEscapedStr().
     * @param array<int, int> $aliases Mark IDs of the aliases in the string.
     * @param string          $mode    Text showing operator for a string without aliases.
     */
    protected function getOutAliasTextShowing(string $str, array $aliases, string $mode = 'Tj'): string
    {
        if ($aliases === []) {
            return $this->getOutTextShowing($str, $mode);
        }

        // An escaped string never contains "()", so only the empty operands left
        // around the placeholders are removed.
        return '[' . $this->getPageAliasLineMark($aliases) . \str_replace('()', '', '(' . $str . ')') . '] TJ';
    }

    /**
     * Returns the positions of the page number aliases in the codepoints.
     *
     * @param array<int, int> $ordarr Array of UTF-8 codepoints (integer values), with sequential keys.
     *
     * @return array<int, string> Alias kinds keyed by position, in ascending order.
     */
    protected function getPageAliasPositions(array $ordarr): array
    {
        $found = [];
        foreach (self::PAGE_ALIASES as $kind => $alias) {
            $ords = \array_map(\ord(...), \str_split($alias));
            foreach (\array_keys($ordarr, $ords[0] ?? 0, true) as $pos) {
                if (\array_slice($ordarr, (int) $pos, \count($ords)) !== $ords) {
                    continue;
                }

                $found[(int) $pos] = $kind;
            }
        }

        \ksort($found);

        return $found;
    }

    /**
     * Returns true when the text contains a page number alias.
     */
    protected function hasPageAlias(string $txt): bool
    {
        return \str_replace(self::PAGE_ALIASES, '', $txt) !== $txt;
    }

    /**
     * Returns the Bidi levels with the characters of each page number alias at the
     * level of its letters, so that the alias is one left-to-right run in visual order.
     *
     * @param array<int, int> $ordarr Code points in logical order, with sequential keys.
     * @param TBidiLevels     $bidi   Bidi levels of $ordarr.
     *
     * @return TBidiLevels
     */
    protected function getPageAliasBidiLevels(array $ordarr, array $bidi): array
    {
        if ($bidi['level'] === []) {
            return $bidi;
        }

        foreach ($this->getPageAliasPositions($ordarr) as $pos => $kind) {
            $len = \strlen(self::PAGE_ALIASES[$kind] ?? '');
            // The letters of the alias have the even level of a left-to-right run.
            $level = \max(0, ...\array_slice($bidi['level'], $pos, $len));
            for ($idx = $pos; $idx < ($pos + $len); ++$idx) {
                $bidi['level'][$idx] = $level;
            }
        }

        return $bidi;
    }

    /**
     * Registers a page number alias written with the current font and returns its mark ID.
     *
     * The digits 0..9 are encoded with the current font, so that their glyphs are
     * part of the font subset, widths and ToUnicode map.
     *
     * @param string          $kind   Alias kind: PN or PT.
     * @param array<int, int> $ordarr Codepoints of the alias.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function addPageAliasMark(string $kind, array $ordarr): int
    {
        $font = $this->font->getCurrentFont();
        $fkey = $font['key'];
        $digits = $this->pageAliasDigits[$fkey] ?? [];
        if ($digits === []) {
            for ($digit = 0; $digit <= 9; ++$digit) {
                $this->font->addSubsetChar($fkey, 0x30 + $digit);
                $digits[$digit] = $this->getOutEscapedStr([0x30 + $digit]);
            }

            $this->pageAliasDigits[$fkey] = $digits;
        }

        // Widths in thousandths of the text space unit, as the TJ adjustments, with
        // the character spacing applied after each glyph.
        $stretching = $font['stretching'] > 0.0 ? $font['stretching'] : 1.0;
        $size = $font['size'] > 0.0 ? $font['size'] : 1.0;
        $scale = 1000 / ($size * $stretching);
        $spacing = $font['spacing'] * $stretching;
        $dwidth = [];
        foreach ($digits as $digit => $code) {
            $dwidth[$digit] = $code === '' ? 0.0 : ($this->font->getCharWidth(0x30 + $digit) + $spacing) * $scale;
        }

        $awidth = 0.0;
        foreach ($ordarr as $ord) {
            $awidth += ($this->font->getCharWidth($ord) + $spacing) * $scale;
        }

        $this->pageAliasMarks[] = [
            'kind' => $kind,
            'mode' => $this->textAliasAlign,
            'digits' => $digits,
            'dwidth' => $dwidth,
            'awidth' => $awidth,
            'literal' => $this->getOutEscapedStr($ordarr),
            'aliases' => [],
        ];

        return (int) \array_key_last($this->pageAliasMarks);
    }

    /**
     * Returns the placeholder mark that shifts a centered or right-aligned line by the
     * width difference of its page number aliases, or an empty string.
     *
     * @param array<int, int> $aliases Mark IDs of the aliases in the line.
     */
    protected function getPageAliasLineMark(array $aliases): string
    {
        if ($this->textAliasAlign !== 'C' && $this->textAliasAlign !== 'R') {
            return '';
        }

        $this->pageAliasMarks[] = [
            'kind' => 'LINE',
            'mode' => $this->textAliasAlign,
            'digits' => [],
            'dwidth' => [],
            'awidth' => 0.0,
            'literal' => '',
            'aliases' => $aliases,
        ];

        return $this->getPageAliasMarkStr((int) \array_key_last($this->pageAliasMarks));
    }

    /**
     * Returns the placeholder of an /ActualText value holding page number aliases.
     *
     * @param string $txt UTF-8 text.
     */
    protected function getPageAliasActualTextMark(string $txt): string
    {
        $this->pageAliasMarks[] = [
            'kind' => 'TEXT',
            'mode' => 'L',
            'digits' => [],
            'dwidth' => [],
            'awidth' => 0.0,
            'literal' => $txt,
            'aliases' => [],
        ];

        return $this->getPageAliasMarkStr((int) \array_key_last($this->pageAliasMarks));
    }

    /**
     * Returns the placeholder string operand of the given mark ID.
     */
    protected function getPageAliasMarkStr(int $tid): string
    {
        return self::PAGE_ALIAS_MARK . $tid . '\\#)';
    }

    /**
     * Replaces the page number alias placeholders of a content with the page number and
     * the total number of pages of its group, or with the alias text when the content
     * belongs to no single page (e.g. a Form XObject).
     *
     * @param string $content   Content stream.
     * @param int    $pagenum   Page number in the group, or -1 for the alias text.
     * @param int    $pagetotal Number of pages in the group.
     */
    protected function resolvePageAliasMarks(string $content, int $pagenum = -1, int $pagetotal = -1): string
    {
        if (!\str_contains($content, self::PAGE_ALIAS_MARK)) {
            return $content;
        }

        return (
            \preg_replace_callback(
                self::PAGE_ALIAS_MARK_REGEX,
                /**
                 * @param array<int|string, string> $match
                 */
                fn(array $match): string => $this->getPageAliasMarkValue(
                    (int) ($match[1] ?? -1),
                    $match[0] ?? '',
                    $pagenum,
                    $pagetotal,
                ),
                $content,
            ) ?? $content
        );
    }

    /**
     * Returns the content that replaces a page number alias placeholder.
     *
     * @param int    $tid       Mark ID.
     * @param string $mark      Placeholder, returned for an unknown mark ID.
     * @param int    $pagenum   Page number in the group, or -1 for the alias text.
     * @param int    $pagetotal Number of pages in the group.
     */
    protected function getPageAliasMarkValue(int $tid, string $mark, int $pagenum, int $pagetotal): string
    {
        $data = $this->pageAliasMarks[$tid] ?? null;
        if ($data === null) {
            return $mark;
        }

        if ($data['kind'] === 'TEXT') {
            $txt = $data['literal'];
            if ($pagenum >= 0) {
                // The values follow the order of PAGE_ALIASES.
                $txt = \str_replace(self::PAGE_ALIASES, [(string) $pagenum, (string) $pagetotal], $txt);
            }

            return $this->formatPdfUaActualText($txt);
        }

        if ($pagenum < 0) {
            return $data['kind'] === 'LINE' ? '' : '(' . $data['literal'] . ')';
        }

        if ($data['kind'] === 'LINE') {
            $shift = 0.0;
            foreach ($data['aliases'] as $aid) {
                $alias = $this->pageAliasMarks[$aid] ?? null;
                if ($alias !== null) {
                    $shift += $this->getPageAliasSlack($alias, $pagenum, $pagetotal);
                }
            }

            $shift *= $data['mode'] === 'C' ? 0.5 : 1.0;
            return \abs($shift) < self::LINE_FIT_EPSILON ? '' : \sprintf('%F ', -$shift);
        }

        $out = '';
        foreach (\str_split($this->getPageAliasNumber($data['kind'], $pagenum, $pagetotal)) as $chr) {
            $out .= $data['digits'][(int) $chr] ?? '';
        }

        $out = '(' . $out . ')';
        if ($data['mode'] !== 'J') {
            return $out;
        }

        $slack = $this->getPageAliasSlack($data, $pagenum, $pagetotal);
        return \abs($slack) < self::LINE_FIT_EPSILON ? $out : \sprintf('%s %F ', $out, -$slack);
    }

    /**
     * Returns the value of a page number alias as a decimal string.
     *
     * @param string $kind      Alias kind: PN or PT.
     * @param int    $pagenum   Page number in the group.
     * @param int    $pagetotal Number of pages in the group.
     */
    protected function getPageAliasNumber(string $kind, int $pagenum, int $pagetotal): string
    {
        return (string) ($kind === 'PT' ? $pagetotal : $pagenum);
    }

    /**
     * Returns the width of a page number alias less the width of its value, in
     * thousandths of the text space unit.
     *
     * @param TPageAliasMark $data      Alias mark data.
     * @param int             $pagenum   Page number in the group.
     * @param int             $pagetotal Number of pages in the group.
     */
    protected function getPageAliasSlack(array $data, int $pagenum, int $pagetotal): float
    {
        $width = 0.0;
        foreach (\str_split($this->getPageAliasNumber($data['kind'], $pagenum, $pagetotal)) as $chr) {
            $width += $data['dwidth'][(int) $chr] ?? 0.0;
        }

        return $data['awidth'] - $width;
    }

    /**
     * Returns the character codes of the given codepoints for the current composite font.
     *
     * The codes are the glyph indices of the font (CID == GID) when it is GID encoded,
     * and the UTF-16BE representation of the codepoints otherwise, as expected by the
     * predefined CMap of a CID-0 font.
     *
     * @param array<int, int> $ordarr Array of UTF-8 codepoints (integer values).
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function getOutCompositeStr(array $ordarr): string
    {
        if ($this->font->isCurrentGidEncoded()) {
            return $this->font->ordArrToGidStr($this->getMappedOrdArr($ordarr));
        }

        return $this->uniconv->toUTF16BE(\implode(
            '',
            $this->uniconv->ordArrToChrArr($this->getOrdArrWithoutSelectors($ordarr)),
        ));
    }

    /**
     * Returns the given codepoints without the variation selectors, for the fonts that
     * show no variation sequence: a selector takes no space and has no glyph of its own.
     *
     * @param array<int, int> $ordarr Array of UTF-8 codepoints (integer values).
     *
     * @return array<int, int>
     */
    protected function getOrdArrWithoutSelectors(array $ordarr): array
    {
        return \array_values(\array_filter($ordarr, static fn(int $ord): bool => !ObjFont::isVariationSelector($ord)));
    }

    /**
     * Returns the given codepoints without the ones the current font has no glyph
     * for, when the active conformance mode forbids a .notdef reference.
     *
     * The codepoint is dropped from the text showing operator rather than written
     * as glyph 0: the reference itself is what the conformance rules forbid, and no
     * metadata can repair it. The characters are reported through getWarnings().
     *
     * @param array<int, int> $ordarr Array of UTF-8 codepoints (integer values).
     *
     * @return array<int, int>
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function getMappedOrdArr(array $ordarr): array
    {
        if (!$this->forbidsUnmappedGlyphs()) {
            return $ordarr;
        }

        return $this->dropUnmappedOrds($ordarr, false);
    }

    /**
     * Returns true when the text layout drops the codepoints the current font has
     * no glyph for: the active conformance mode forbids a .notdef reference and the
     * current font is written with glyph indexes.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function dropsUnmappedOrds(): bool
    {
        return $this->forbidsUnmappedGlyphs() && $this->font->isCurrentGidEncoded();
    }

    /**
     * Returns the given codepoints without the ones getMappedOrdArr() would drop,
     * so the line layout measures only the drawn characters. Separators, invisible
     * break controls and joiners are kept for the line breaking.
     *
     * @param array<int, int> $ordarr Array of UTF-8 codepoints (integer values).
     *
     * @return array<int, int>
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function getLayoutOrdArr(array $ordarr): array
    {
        return $this->dropUnmappedOrds($ordarr, true);
    }

    /**
     * Returns true when the codepoint is laid out even if the current font has no
     * glyph for it: a variation selector, an invisible break control, a joiner or a
     * whitespace, segment or paragraph separator.
     */
    protected function isLayoutOnlyOrd(int $ord): bool
    {
        if (ObjFont::isVariationSelector($ord) || isset(self::INVISIBLE_ORD[$ord]) || isset(self::JOINER_ORD[$ord])) {
            return true;
        }

        $type = UnicodeType::getType($ord);

        return $type === 'WS' || $type === 'S' || $type === 'B';
    }

    /**
     * Returns true when getLayoutOrdArr() drops the codepoint: the current font has no
     * glyph for it and isLayoutOnlyOrd() is false.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function isDroppedLayoutOrd(int $ord): bool
    {
        return $this->font->getGidForOrd($ord) === 0 && !$this->isLayoutOnlyOrd($ord);
    }

    /**
     * Returns the given codepoints without the ones the current font has no glyph for,
     * and reports each dropped character through getWarnings().
     *
     * @param array<int, int> $ordarr Array of UTF-8 codepoints (integer values).
     * @param bool            $layout True to keep the codepoints of isLayoutOnlyOrd(),
     *                                false to keep only the variation selectors.
     *
     * @return array<int, int>
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function dropUnmappedOrds(array $ordarr, bool $layout): array
    {
        $mapped = [];
        foreach ($ordarr as $ord) {
            // a variation selector selects the glyph of its base character
            if (
                $layout
                    ? $this->isDroppedLayoutOrd($ord)
                    : $this->font->getGidForOrd($ord) === 0 && !ObjFont::isVariationSelector($ord)
            ) {
                $this->addWarning(\sprintf(
                    'The active conformance mode forbids a glyph with no Unicode mapping: the current font has'
                    . ' no glyph for the character U+%04X, which was dropped from the text',
                    $ord,
                ));
                continue;
            }

            $mapped[] = $ord;
        }

        return $mapped;
    }

    /**
     * Get the PDF code for the specified Text Positioning Operator mode.
     *
     * @param string $raw  Raw PDf data to be wrapped by this command.
     * @param float  $posx X position relative to the start of the current line.
     * @param float  $posy Y position relative to the start of the current line.
     * @param string $mode Text state parameter to apply (one of: Td, TD, T*).
     *
     * @throws \Com\Tecnick\Pdf\Page\Exception
     */
    protected function getOutTextPosXY(string $raw, float $posx = 0, float $posy = 0, string $mode = 'Td'): string
    {
        $pntx = $this->toPoints($posx);
        $pnty = $this->toYPoints($posy);
        return match ($mode) {
            'Td' => \sprintf('%F %F Td ' . $this->escapePerc($raw), $pntx, $pnty),
            'TD' => \sprintf('%F %F TD ' . $this->escapePerc($raw), $pntx, $pnty),
            'T*' => 'T* ' . $raw,
            default => '',
        };
    }

    /**
     * Get the text rendering mode.
     *
     * @param bool $fill   If true fills the text.
     * @param bool $stroke If true stroke the text.
     * @param bool $clip   If true activate clipping mode.
     *
     * @return int Text rendering mode as in PDF 32000-1:2008 - 9.3.6 Text Rendering Mode.
     */
    protected function getTextRenderingMode(bool $fill = true, bool $stroke = false, bool $clip = false): int
    {
        $mode = ((int) $clip << 2) + ((int) $stroke << 1) + (int) $fill;
        return match ($mode) {
            0 => 3,
            4 => 7,
            default => $mode - 1,
        };
    }

    /**
     * Returns the synthetic style to apply for the specified font style.
     *
     * A family that ships no definition file for the requested variation resolves to its
     * base font, which reports the variation as one to synthesize. The style is then
     * painted by the text operators: bold by stroking the glyphs, italic by shearing the
     * text matrix.
     *
     * @param string $fakestyle Style the font does not provide ('', 'B', 'I' or 'BI').
     *
     * @return array{bold: bool, shear: float} Stroking flag and text matrix shear (0 = upright).
     */
    protected function getSyntheticStyle(string $fakestyle): array
    {
        if (isset($this->synthstyle[$fakestyle])) {
            return $this->synthstyle[$fakestyle];
        }

        $synth = [
            'bold' => \str_contains($fakestyle, 'B'),
            'shear' => \str_contains($fakestyle, 'I') ? \tan(\deg2rad(self::SYNTHETIC_ITALIC_ANGLE)) : 0.0,
        ];

        $this->synthstyle[$fakestyle] = $synth;
        return $synth;
    }

    /**
     * Get the PDF code for the Tc (character spacing) Text State Operator.
     *
     * @param string    $raw   Raw PDf data to be wrapped by this command.
     * @param int|float $value Raw value to apply in internal units.
     */
    protected function getOutTextStateOperatorTc(string $raw, int|float $value = 0): string
    {
        if ((float) $value === 0.0) {
            return $raw;
        }

        return \sprintf('%F Tc ' . $this->escapePerc($raw) . ' 0 Tc', $value);
    }

    /**
     * Get the PDF code for the Tw (word spacing) Text State Operator.
     *
     * @param string    $raw   Raw PDf data to be wrapped by this command.
     * @param int|float $value Raw value to apply in internal units.
     */
    protected function getOutTextStateOperatorTw(string $raw, int|float $value = 0): string
    {
        if ((float) $value === 0.0) {
            return $raw;
        }

        return \sprintf('%F Tw ' . $this->escapePerc($raw) . ' 0 Tw', $value);
    }

    /**
     * Get the PDF code for the Tz (horizontal scaling) Text State Operator.
     *
     * @param string    $raw   Raw PDf data to be wrapped by this command.
     * @param int|float $value Horizontal stretching ratio (1.0 = 100%, no scaling).
     */
    protected function getOutTextStateOperatorTz(string $raw, int|float $value = 0): string
    {
        if ((float) $value === 1.0) {
            return $raw;
        }

        // $value is a stretching ratio; the PDF Tz operator takes a percentage.
        return \sprintf('%F Tz ' . $this->escapePerc($raw) . ' 100 Tz', $value * 100.0);
    }

    /**
     * Get the PDF code for the TL (text leading) Text State Operator.
     *
     * @param string    $raw   Raw PDf data to be wrapped by this command.
     * @param int|float $value Raw value to apply in internal units.
     */
    protected function getOutTextStateOperatorTL(string $raw, int|float $value = 0): string
    {
        if ((float) $value === 0.0) {
            return $raw;
        }

        return \sprintf('%F TL ' . $this->escapePerc($raw) . ' 0 TL', $value);
    }

    /**
     * Get the PDF code for the Tr (text rendering) Text State Operator.
     *
     * @param string    $raw   Raw PDf data to be wrapped by this command.
     * @param int|float $value Raw value to apply in internal units.
     */
    protected function getOutTextStateOperatorTr(string $raw, int|float $value = 0): string
    {
        if ($value < 0 || $value > 7) {
            return $raw;
        }

        return \sprintf('%d Tr ' . $this->escapePerc($raw), $value);
    }

    /**
     * Get the PDF code for the Ts (text rise) Text State Operator.
     *
     * @param string    $raw   Raw PDf data to be wrapped by this command.
     * @param int|float $value Raw value to apply in internal units.
     */
    protected function getOutTextStateOperatorTs(string $raw, int|float $value = 0): string
    {
        if ((float) $value === 0.0) {
            return $raw;
        }

        return \sprintf('%F Ts ' . $this->escapePerc($raw) . ' 0 Ts', $value);
    }

    /**
     * Get the PDF code for the w (stroke width) Operator.
     *
     * The 'w' operator sets a general graphics state parameter that outlives the text
     * object, so it is written only when the text is stroked and the width in effect
     * before the text is restored after it.
     *
     * @param string    $raw      Raw PDf data to be wrapped by this command.
     * @param int|float $value    Raw value to apply in internal units.
     * @param bool      $stroking True when the text rendering mode strokes the glyphs.
     */
    protected function getOutTextStateOperatorw(string $raw, int|float $value = 0, bool $stroking = true): string
    {
        if (!$stroking) {
            return $raw;
        }

        $prev = $this->graph->getLastStyleProperty('lineWidth', 1.0 / $this->kunit);

        return \sprintf(
            '%F w ' . $this->escapePerc($raw) . ' %F w',
            $value > 0 ? $value : 0,
            $this->toPoints(\is_numeric($prev) ? (float) $prev : 1.0 / $this->kunit),
        );
    }

    /**
     * Get the PDF code for the Text Positioning Operator Matrix.
     *
     * @param string $raw    Raw PDf data to be wrapped by this command.
     * @param array{float, float, float, float, float, float} $matrix Text Positioning Operator Matrix.
     */
    protected function getOutTextPosMatrix(string $raw, array $matrix = [1, 0, 0, 1, 0, 0]): string
    {
        // @mago-expect analysis:redundant-condition-given-docblock-type
        // @mago-expect analysis:docblock-type-contradiction
        if (\count($matrix) !== 6) {
            return '';
        }

        return \sprintf(
            '%F %F %F %F %F %F Tm ' . $this->escapePerc($raw),
            $matrix[0],
            $matrix[1],
            $matrix[2],
            $matrix[3],
            $matrix[4],
            $matrix[5],
        );
    }

    /**
     * Get the PDF code for showing a string.
     *
     * @param string $str  String to show.
     * @param string $mode Text-showing operator to apply (one of: Tj, TJ, ').
     */
    protected function getOutTextShowing(string $str, string $mode = 'Tj'): string
    {
        return match ($mode) {
            'Tj' => '(' . $str . ') Tj',
            'TJ' => '[(' . $str . ')] TJ',
            "'" => '(' . $str . ") '",
            default => '',
        };
    }

    /**
     * Returns a text oject by wrapping the $raw input.
     *
     * @param string $raw Raw PDf data to be wrapped by this command.
     */
    protected function getOutTextObject(string $raw = ''): string
    {
        return 'BT ' . $raw . ' ET' . "\n";
    }

    /**
     * Replace characters for languages like Thai.
     *
     * @param array<int, int> $ordarr Array of UTF-8 codepoints (integer values).
     *
     * @return array<int, int> Array of UTF-8 codepoints (integer values).
     */
    /**
     * Replace Unicode characters using substitution table.
     *
     * @param array<int, int> $ordarr Unicode ordinal array.
     *
     * @return array<int, int>
     */
    protected function replaceUnicodeChars(array $ordarr): array
    {
        $sub = new Substitution();
        return $sub->replaceChars($ordarr);
    }

    // ===| HYPHENATION |====================================================

    /**
     * Returns an array of hyphenation patterns.
     *
     * @param string $file TEX file containing hyphenation patterns.
     *                     TEX patterns can be downloaded from
     *                     https://www.ctan.org/tex-archive/language/hyph-utf8/tex/generic/hyph-utf8/patterns/tex
     *                     See https://www.ctan.org/tex-archive/language/hyph-utf8/ for more information.
     *
     * @return array<string, string> Array of hyphenation patterns.
     *
     * @throws PdfException
     * @throws \Com\Tecnick\File\Exception
     */
    public function loadTexHyphenPatterns(string $file): array
    {
        $pattern = [];
        $data = $this->file->fileGetContents($file);
        // remove comments
        $data = \preg_replace('/\%[^\n]*+/', '', $data);
        if ($data === null) {
            throw new PdfException('Unable to load hyphenation patterns from file: ' . $file);
        }

        // extract the patterns part
        $matches = [];
        if (AsciiPattern::matchFolded('/\\\\patterns\{([^\}]*+)\}/', $data, $matches) !== 1) {
            throw new PdfException('Invalid hyphenation pattern section from file: ' . $file);
        }

        if (!isset($matches[0])) {
            throw new PdfException('Invalid hyphenation pattern section from file: ' . $file);
        }

        $data = \trim(\substr($matches[0], 10, -1));
        // extract each pattern
        $list = \preg_split('/[\t\n\x0B\f\r ]+/', $data);
        if ($list === false) {
            throw new PdfException('Invalid hyphenation patterns from file: ' . $file);
        }

        // map patterns
        $pattern = [];
        foreach ($list as $val) {
            if ($val === '') {
                continue;
            }

            $val = \str_replace("'", '\\\'', \trim($val));
            $key = \preg_replace('/\d+/', '', $val);
            if ($key !== null) {
                $pattern[$key] = $val;
            }
        }

        return $pattern;
    }

    /**
     * Sets the hyphen patterns for text.
     *
     * @param array<string, string> $patterns Array of hyphenation patterns.
     *
     * @return void
     *
     * @see loadTexHyphenPatterns()
     */
    public function setTexHyphenPatterns(array $patterns): void
    {
        $this->hyphen_patterns = $patterns;
        $this->stringWidthCache = [];
        $this->resetPreparedTextCache();
    }

    /**
     * Converts a trailing SHY to a visible HYPHEN and removes the other INVISIBLE_ORD code points.
     *
     * @param array<int, int> $ordarr The array of Unicode code points.
     *
     * @return array<int, int> The filtered array.
     */
    protected function removeOrdArrSoftHyphens(array $ordarr): array
    {
        $keeplast = false;
        $lastidx = \array_key_last($ordarr);
        if ($lastidx !== null) {
            $keeplast = $ordarr[$lastidx] === UnicodeConstant::SOFT_HYPHEN;
        }
        $retarr = \array_values(\array_filter($ordarr, static fn($ord) => !isset(self::INVISIBLE_ORD[$ord])));
        if ($keeplast) {
            $retarr[] = UnicodeConstant::HYPHEN;
        }
        return $retarr;
    }

    /**
     * Hyphenate a text array of UTF-8 codepoints by adding SOFT-HYPHEN (U+00AD) characters.
     *
     * @param array<string, string> $phyphens An array of hyphenation patterns.
     * @param array<int, int> $ordarr  Array of UTF-8 codepoints (integer values).
     *
     * @return array<int, int> The modified array with SOFT-HYPHEN (U+00AD) characters.
     *
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function hyphenateTextOrdArr(array $phyphens, array $ordarr): array
    {
        $txtarr = [];
        $word = [];

        foreach ($ordarr as $ord) {
            switch (UnicodeType::getType($ord)) {
                case 'L':
                    $word[] = $ord;
                    break;
                default:
                    if (\count($word) > 0) {
                        $txtarr = \array_merge($txtarr, $this->hyphenateWordOrdArr($phyphens, $word));
                        $word = [];
                    }
                    $txtarr[] = $ord;
                    break;
            }
        }

        if ($word !== []) {
            $txtarr = \array_merge($txtarr, $this->hyphenateWordOrdArr($phyphens, $word));
        }

        return $txtarr;
    }

    /**
     * Enable or disable automatic line breaking points after some non-letter character types.
     *
     * @param bool $enabled
     */
    public function enableZeroWidthBreakPoints(bool $enabled): void
    {
        $this->autozerowidthbreaks = $enabled;
        $this->stringWidthCache = [];
        $this->resetPreparedTextCache();
    }

    /**
     * Enable or disable the line break opportunities around the ideographic characters
     * (Chinese, Japanese and Korean text without spaces). Enabled by default.
     *
     * @param bool $enabled
     */
    public function enableIdeographicBreaks(bool $enabled): void
    {
        $this->ideographicbreaks = $enabled;
        $this->stringWidthCache = [];
        $this->resetPreparedTextCache();
    }

    /**
     * Enable or disable the line break opportunities after the hyphens that join two
     * letters (for example "well-|known"). Enabled by default.
     *
     * @param bool $enabled
     */
    public function enableHyphenBreaks(bool $enabled): void
    {
        $this->hyphenbreaks = $enabled;
        $this->stringWidthCache = [];
        $this->resetPreparedTextCache();
    }

    /**
     * Add a ZERO-WIDTH-SPACE (U+200B) after each hyphen that joins two letters
     * (see isHyphenBreak()).
     *
     * @param array<int, int> $ordarr Array of UTF-8 codepoints (integer values).
     *
     * @return array<int, int>
     */
    protected function addOrdArrHyphenBreaks(array $ordarr): array
    {
        $ordarr = \array_values($ordarr);
        $out = [];
        foreach ($ordarr as $idx => $ord) {
            $out[] = $ord;
            if (isset(self::HYPHEN_BREAK_ORD[$ord]) && $this->isHyphenBreak($ordarr, $idx)) {
                $out[] = UnicodeConstant::ZERO_WIDTH_SPACE;
            }
        }

        return $out;
    }

    /**
     * Returns true when a line may break after the hyphen at the given position: the
     * code point before it is a letter (through combining marks) and the one after it
     * is a letter. There is no break after a word-initial hyphen, between digits, before
     * a digit, or at the end of the text (UAX #14 rules LB20.1, LB21 and LB25).
     *
     * @param list<int> $ordarr Array of UTF-8 codepoints (integer values).
     * @param int       $idx    Position of the hyphen.
     */
    protected function isHyphenBreak(array $ordarr, int $idx): bool
    {
        if (!$this->isLetterOrd($ordarr[$idx + 1] ?? -1)) {
            return false;
        }

        for ($pos = $idx - 1; $pos >= 0; --$pos) {
            $prev = $ordarr[$pos] ?? -1;
            if (!$this->isCombiningMarkOrd($prev)) {
                return $this->isLetterOrd($prev);
            }
        }

        return false;
    }

    /**
     * Returns true when the code point is a letter (Unicode General Category L).
     */
    protected function isLetterOrd(int $ord): bool
    {
        $chr = $ord >= 0 ? \mb_chr($ord, 'UTF-8') : false;

        return \is_string($chr) && \preg_match('/^\p{L}$/u', $chr) === 1;
    }

    /**
     * Returns true when the code point is a combining mark (Unicode General Category M).
     */
    protected function isCombiningMarkOrd(int $ord): bool
    {
        $chr = $ord >= 0 ? \mb_chr($ord, 'UTF-8') : false;

        return \is_string($chr) && \preg_match('/^\p{M}$/u', $chr) === 1;
    }

    /**
     * Returns the position of the first automatic line break opportunity of the code
     * points (the index of the code point a new line would start with): an ideographic
     * break or a break after a hyphen joining two letters, or -1 when there is none.
     *
     * @param array<array-key, int> $ordarr Array of UTF-8 codepoints (integer values).
     */
    protected function getOrdArrFirstAutoBreak(array $ordarr): int
    {
        $ordarr = \array_values($ordarr);
        $first = $this->getOrdArrFirstIdeographicBreak($ordarr);
        if (!$this->hyphenbreaks) {
            return $first;
        }

        $limit = $first > 0 ? $first : \count($ordarr);
        for ($idx = 0; $idx < $limit; ++$idx) {
            if (isset(self::HYPHEN_BREAK_ORD[$ordarr[$idx] ?? -1]) && $this->isHyphenBreak($ordarr, $idx)) {
                return $idx + 1;
            }
        }

        return $first;
    }

    /**
     * Add a ZERO-WIDTH-SPACE (U+200B) at each line break opportunity around the
     * ideographic characters (see isIdeographicBreak()).
     *
     * @param array<int, int> $ordarr Array of UTF-8 codepoints (integer values).
     *
     * @return array<int, int>
     */
    protected function addOrdArrIdeographicBreaks(array $ordarr): array
    {
        if ($ordarr === [] || \max($ordarr) < self::FIRST_IDEOGRAPHIC_ORD) {
            return $ordarr;
        }

        $out = [];
        $prev = -1;
        $prevclass = '';
        foreach ($ordarr as $ord) {
            if ($prev >= 0 && UnicodeType::getType($ord) === 'NSM') {
                // a combining mark belongs to the character before it
                $out[] = $ord;
                continue;
            }

            $class = LineBreak::getClass($ord);
            if ($prev >= 0 && $this->isIdeographicBreak($prev, $prevclass, $ord, $class)) {
                $out[] = UnicodeConstant::ZERO_WIDTH_SPACE;
            }

            $out[] = $ord;
            $prev = $ord;
            $prevclass = $class;
        }

        return $out;
    }

    /**
     * Returns the position of the first ideographic line break opportunity of the code
     * points (the index of the code point a new line would start with), or -1 when there is
     * none or the ideographic line breaks are disabled.
     *
     * @param array<array-key, int> $ordarr Array of UTF-8 codepoints (integer values).
     */
    protected function getOrdArrFirstIdeographicBreak(array $ordarr): int
    {
        $ordarr = \array_values($ordarr);
        if (!$this->ideographicbreaks || $ordarr === [] || \max($ordarr) < self::FIRST_IDEOGRAPHIC_ORD) {
            return -1;
        }

        $prev = -1;
        $prevclass = '';
        foreach ($ordarr as $idx => $ord) {
            if ($prev >= 0 && UnicodeType::getType($ord) === 'NSM') {
                continue;
            }

            $class = LineBreak::getClass($ord);
            if ($prev >= 0 && $this->isIdeographicBreak($prev, $prevclass, $ord, $class)) {
                return $idx;
            }

            $prev = $ord;
            $prevclass = $class;
        }

        return -1;
    }

    /**
     * Returns true when a line may break between two adjacent code points because one of
     * them is ideographic (Line_Break ID, H2 or H3), unless the second may not start a
     * line, the first may not end one, or either one is a space, a line break control,
     * a joiner or a combining mark. A combining mark is compared through the character
     * it belongs to.
     *
     * @param int    $prev      First code point.
     * @param string $prevclass Line_Break class of the first code point (see LineBreak::getClass()).
     * @param int    $ord       Second code point.
     * @param string $class     Line_Break class of the second code point.
     */
    protected function isIdeographicBreak(int $prev, string $prevclass, int $ord, string $class): bool
    {
        if (!isset(self::IDEOGRAPHIC_CLASSES[$prevclass]) && !isset(self::IDEOGRAPHIC_CLASSES[$class])) {
            return false;
        }

        if (isset(self::NO_LINE_START_CLASSES[$class]) || isset(self::NO_LINE_END_CLASSES[$prevclass])) {
            return false;
        }

        foreach ([$prev, $ord] as $code) {
            if (
                isset(self::INVISIBLE_ORD[$code])
                || isset(self::NO_BREAK_ORD[$code])
                || isset(self::JOINER_ORD[$code])
                || isset(self::NO_IDEOGRAPHIC_BREAK_TYPES[UnicodeType::getType($code)])
            ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Add artificial line breaking points to an array of UTF-8 codepoints.
     * This method adds ZERO-WIDTH-SPACE (U+200B) characters after certain Unicode types.
     *
     * @param array<int, int> $ordarr  Array of UTF-8 codepoints (integer values).
     *
     * @return array<int, int> The modified array with ZERO-WIDTH-SPACE (U+200B) characters inserted.
     */
    protected function addOrdArrBreakPoints(array $ordarr): array
    {
        $txtarr = [];
        foreach ($ordarr as $ord) {
            switch (UnicodeType::getType($ord)) {
                case 'ES':
                case 'ET':
                case 'CS':
                case 'BN':
                case 'ON':
                    $txtarr[] = $ord;
                    $txtarr[] = UnicodeConstant::ZERO_WIDTH_SPACE;
                    break;
                default:
                    $txtarr[] = $ord;
                    break;
            }
        }

        return $txtarr;
    }

    /**
     * Hyphenate a word array of UTF-8 codepoints by adding SOFT-HYPHEN (U+00AD) characters.
     *
     * @param array<string, string> $phyphens An array of hyphenation patterns.
     * @param array<int, int> $ordarr  Array of UTF-8 codepoints (integer values).
     * @param int $leftmin  Minimum number of characters before the hyphen.
     * @param int $rightmin Minimum number of characters after the hyphen.
     * @param int $charmin  Minimum number of characters to consider for hyphenation.
     * @param int $charmax  Maximum number of characters to consider for hyphenation.
     *
     * @return array<int, int> The modified array with SOFT-HYPHEN (U+00AD) characters.
     *
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function hyphenateWordOrdArr(
        array $phyphens,
        array $ordarr,
        int $leftmin = 1,
        int $rightmin = 2,
        int $charmin = 1,
        int $charmax = 8,
    ): array {
        $numchars = \count($ordarr);
        if ($phyphens === [] || $numchars < $charmin) {
            return $ordarr;
        }

        $hyphenpos = []; // hyphens positions

        $pad = [46]; // 46 = Period, dot or full stop
        $tmpword = \array_merge($pad, $ordarr, $pad);
        $tmpnumchars = $numchars + 2;
        $maxpos = $tmpnumchars - 1;

        for ($pos = 0; $pos < $maxpos; ++$pos) {
            $imax = \min($tmpnumchars - $pos, $charmax);
            for ($i = 1; $i <= $imax; ++$i) {
                $subword = \mb_strtolower($this->uniconv->getSubUniArrStr(
                    $this->uniconv->ordArrToChrArr($tmpword),
                    $pos,
                    $pos + $i,
                ));
                if (isset($phyphens[$subword])) {
                    $pattern = $this->uniconv->strToOrdArr($phyphens[$subword]);
                    $pattern_length = \count($pattern);
                    $digits = 1;
                    for ($j = 0; $j < $pattern_length; ++$j) {
                        // check if $pattern[$j] is a number = hyphenation level
                        // (only numbers from 1 to 5 are valid)
                        $ord = \is_numeric($pattern[$j] ?? null) ? (int) $pattern[$j] : 0;
                        if (!($ord >= 48 and $ord <= 57)) {
                            continue;
                        }

                        $zero = $j === 0 ? $pos - 1 : $pos + $j - $digits;
                        // get hyphenation level
                        $level = $ord - 48;
                        // if two levels from two different patterns match at the same point,
                        // the higher one is selected.
                        if (!isset($hyphenpos[$zero]) or $hyphenpos[$zero] < $level) {
                            $hyphenpos[$zero] = $level;
                        }
                        ++$digits;
                    }
                }
            }
        }

        $inserted = 0;
        $maxpos = $numchars - $rightmin;
        for ($i = $leftmin; $i <= $maxpos; ++$i) {
            // only odd levels indicate allowed hyphenation points
            if (!(isset($hyphenpos[$i]) && ($hyphenpos[$i] % 2) !== 0)) {
                continue;
            }

            \array_splice($ordarr, $i + $inserted, 0, UnicodeConstant::SOFT_HYPHEN);
            ++$inserted;
        }

        return $ordarr;
    }

    // ===| PAGE |==========================================================

    /**
     * Add a new page (wrapper function for $this->page->add()).
     *
     * @param PageInputData $data Page data.
     * @return PageData Page data with additional Page ID property 'pid'.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     */
    public function addPage(array $data = []): array
    {
        $page = $this->page->add($data);

        $this->setPageContext($page['pid']);

        $this->graph->setPageWidth($page['width']);
        $this->graph->setPageHeight($page['height']);

        return $page;
    }

    /**
     * Set the current page number (move to the specified page).
     *
     * @param int $pid page index. Omit or set it to -1 for the current page ID.
     * @return PageData Page data.
     *
     * @throws \Com\Tecnick\Pdf\Page\Exception
     */
    public function setCurrentPage(int $pid = -1): array
    {
        $page = $this->page->setCurrentPage($pid);

        $this->graph->setPageWidth($page['width']);
        $this->graph->setPageHeight($page['height']);

        return $page;
    }

    /**
     * Sets the page context by adding the previous page font and graphic settings.
     *
     * @param int  $pid Page index. Omit or set it to -1 for the current page ID.
     *
     * @return void
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     */
    protected function setPageContext(int $pid = -1): void
    {
        // The graph component needs the target page dimensions before the page
        // context is generated: defaultPageContent() may draw graphics whose Y
        // coordinates are flipped against the page height.
        $ctxpage = $this->page->getPage($pid);
        $this->graph->setPageWidth($ctxpage['width']);
        $this->graph->setPageHeight($ctxpage['height']);

        if ($this->font->hasCurrentFont()) {
            $this->page->addContent($this->font->getOutCurrentFont(), $pid);
        }

        // The fill (non-stroking) colour resets to the default on a new page:
        // re-emit the current one when it is not the default.
        $fillColor = $this->graph->getLastStyleProperty('fillColor', 'black');
        if (\is_string($fillColor) && $fillColor !== '' && $fillColor !== 'black') {
            $this->page->addContent($this->graph->getStyleCmd(['fillColor' => $fillColor]), $pid);
        }

        if ($this->defPageContentEnabled) {
            $this->page->addContent($this->defaultPageContent($pid), $pid);
        }
    }

    /**
     * Sets the page common content like Header and Footer.
     * Override this method to add custom content to all pages.
     *
     * @param int $pid Page index. Omit or set it to -1 for the current page ID.
     *
     * @return string PDF output code.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     */
    public function defaultPageContent(int $pid = -1): string
    {
        // select the specified page ID
        $cpid = (int) $this->page->getPageId();
        if ($pid < 0) {
            $pid = $cpid;
        } else {
            $this->setCurrentPage($pid);
        }

        if ($this->defaultfont === null) {
            $this->defaultfont = $this->font->insert($this->pon, 'helvetica', '', 10);
            $this->font->popLastFont();
        }

        $deffont = $this->font->insert(
            $this->pon,
            $this->defaultfont['key'],
            $this->defaultfont['style'],
            $this->defaultfont['size'],
            $this->defaultfont['spacing'],
            $this->defaultfont['stretching'],
        );
        /** @var array{out: string, dw: float, height: float} $deffont */

        $page = $this->page->getPage($pid);
        /** @var array{height: float, width: float} $page */

        // print page number in the footer
        $out = $this->graph->getStartTransform();
        $out .= $deffont['out'];
        $out .= $this->color->getPdfFillColor('black');
        $prevcell = $this->defcell;
        $this->defcell = $this::ZEROCELL;

        $out .= $this->getTextCell(
            (string) ($pid + 1),
            $this->toUnit($deffont['dw']),
            $page['height'] - (2 * $this->toUnit($deffont['height'])),
            $page['width'] - (4 * $this->toUnit($deffont['dw'])),
            0,
            0,
            0,
            'T',
            $this->rtl ? 'L' : 'R',
        );
        $out .= $this->graph->getStopTransform();
        $this->defcell = $prevcell;
        $this->font->popLastFont();

        // restore previous page ID
        if ($pid !== $cpid) {
            $this->setCurrentPage($cpid);
        }

        // Repeated page-number footer is presentation-only content in tagged output.
        return $this->tagPdfUaArtifactContent($out, 'Pagination', 'Footer');
    }

    /**
     * Escape percent signs in a string for use with sprintf.
     *
     * @param string $str The input string to escape.
     *
     * @return string The escaped string with percent signs replaced by double percent signs.
     */
    protected function escapePerc(string $str): string
    {
        return \str_replace('%', '%%', $str);
    }

    /**
     * Returns a key of the state that changes the output of cleanupText().
     */
    protected function getTextCleanupKey(): string
    {
        return '';
    }

    /**
     * Returns the string width in user units.
     *
     * @param string $str Input string to measure.
     *
     * @return float String width in user units.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function getStringWidth(string $str): float
    {
        $font = $this->font->getCurrentFont();
        $key =
            $font['key']
            . '|'
            . $font['fakestyle']
            . '|'
            . $font['size']
            . '|'
            . $font['stretching']
            . '|'
            . $font['spacing']
            . '|'
            . $this->getTextCleanupKey()
            . (int) $this->dropsUnmappedOrds()
            . '|'
            . $str;
        if (isset($this->stringWidthCache[$key])) {
            return $this->toUnit($this->stringWidthCache[$key]);
        }

        $ordarr = [];
        $dim = self::DIM_DEFAULT;
        $this->prepareText($str, $ordarr, $dim);
        if (\count($this->stringWidthCache) >= self::STRING_WIDTH_CACHE_SIZE) {
            $this->stringWidthCache = [];
        }

        $this->stringWidthCache[$key] = $dim['totwidth'];

        return $this->toUnit($dim['totwidth']);
    }
}
