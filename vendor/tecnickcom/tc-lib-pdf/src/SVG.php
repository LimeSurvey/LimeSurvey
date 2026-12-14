<?php

declare(strict_types=1);

/**
 * SVG.php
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

use Com\Tecnick\Pdf\CSS\SelectorMatcher;
use TSVGAttribs;
use TSVGStyle;

/**
 * Com\Tecnick\Pdf\SVG
 *
 * SVG PDF class
 *
 * @category  Library
 * @package   Pdf
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2002-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf
 *
 * @phpstan-import-type TTMatrix from \Com\Tecnick\Pdf\Graph\Base
 * @phpstan-import-type TRefUnitValues from \Com\Tecnick\Pdf\Base
 * @phpstan-import-type TGTransparency from \Com\Tecnick\Pdf\Base
 *
 * @phpstan-type TSVGTextPathState array{
 *    'x': float,
 *    'y': float,
 *    'sx': float,
 *    'sy': float,
 *    'cx': float,
 *    'cy': float,
 *    'qx': float,
 *    'qy': float,
 *    'c': bool,
 *    'q': bool,
 * }
 *
 * @phpstan-type TSVGMarkerSegment array{
 *    'x1': float,
 *    'y1': float,
 *    'x2': float,
 *    'y2': float,
 *    'angle': float,
 *    'startAngle': float,
 *    'endAngle': float,
 * }
 *
 * @phpstan-type TSVGMarkerPathState array{
 *    'x': float,
 *    'y': float,
 *    'sx': float,
 *    'sy': float,
 *    'prev': string,
 *    'c2x': float,
 *    'c2y': float,
 *    'q1x': float,
 *    'q1y': float,
 * }
 *
 * @phpstan-type TSVGSize array{
 *    'width': float,
 *    'height': float,
 *    'viewBox': array{
 *       float,
 *       float,
 *       float,
 *       float
 *    },
 *    'ar_align': string,
 *    'ar_ms': string,
 * }
 *
 * @phpstan-type TSVGCoord array{
 *    'x': float,
 *    'y': float,
 *    'x0': float,
 *    'y0': float,
 *    'xmin': float,
 *    'xmax': float,
 *    'ymin': float,
 *    'ymax': float,
 *    'xinit': float,
 *    'yinit': float,
 *    'xoffset': float,
 *    'yoffset': float,
 *    'relcoord': bool,
 *    'firstcmd': bool,
 *    'cpx': float,
 *    'cpy': float,
 *    'cptype': string,
 * }
 *
 * @phpstan-type TSVGGradient array{
 *    'xref'?: string,
 *    'type': int,
 *    'gradientUnits': string,
 *    'mode': string,
 *    'coords': array<float>,
 *    'stops': array<int, array{
 *            'color': string,
 *            'exponent'?: float,
 *            'opacity'?: float,
 *            'offset'?: float,
 *        }>,
 *    'gradientTransform'?: array<float>,
 * }
 *
 * @phpstan-import-type TSelNode from \Com\Tecnick\Pdf\CSS\SelectorMatcher
 * @phpstan-import-type TSelPart from \Com\Tecnick\Pdf\CSS\SelectorMatcher
 *
 * @phpstan-type TSVGStyle array{
 *    'alignment-baseline': string,
 *    'baseline-shift': string,
 *    'clip': string,
 *    'clip-path': string,
 *    'clip-rule': string,
 *    'color': string,
 *    'color-interpolation': string,
 *    'color-interpolation-filters': string,
 *    'color-profile': string,
 *    'color-rendering': string,
 *    'cursor': string,
 *    'direction': string,
 *    'display': string,
 *    'dominant-baseline': string,
 *    'enable-background': string,
 *    'fill': string,
 *    'fill-opacity': float,
 *    'fill-rule': string,
 *    'filter': string,
 *    'flood-color': string,
 *    'flood-opacity': float,
 *    'font': string,
 *    'font-family': string,
 *    'font-size': string,
 *    'font-size-val': float,
 *    'font-size-adjust': string,
 *    'font-stretch': string,
 *    'font-stretch-val': float,
 *    'font-style': string,
 *    'font-variant': string,
 *    'font-weight': string,
 *    'font-mode': string,
 *    'glyph-orientation-horizontal': string,
 *    'glyph-orientation-vertical': string,
 *    'image-rendering': string,
 *    'kerning': string,
 *    'letter-spacing': string,
 *    'letter-spacing-val': float,
 *    'lighting-color': string,
 *    'marker': string,
 *    'marker-end': string,
 *    'marker-mid': string,
 *    'marker-start': string,
 *    'mask': string,
 *    'mix-blend-mode': string,
 *    'objstyle': string,
 *    'opacity': float,
 *    'overflow': string,
 *    'pointer-events': string,
 *    'shape-rendering': string,
 *    'stop-color': string,
 *    'stop-opacity': float,
 *    'stroke': string,
 *    'stroke-dasharray': string,
 *    'stroke-dashoffset': string|float,
 *    'stroke-linecap': string,
 *    'stroke-linejoin': string,
 *    'stroke-miterlimit': float,
 *    'stroke-opacity': float,
 *    'stroke-width': string|float,
 *    'text-anchor': string,
 *    'text-decoration': string,
 *    'text-rendering': string,
 *    'unicode-bidi': string,
 *    'visibility': string,
 *    'word-spacing': string,
 *    'writing-mode': string,
 *    'text-color': string,
 *    'transfmatrix': TTMatrix,
 *  }
 *
 * @phpstan-type TSVGTextMode array{
 *    'rtl': bool,
 *    'invisible': bool,
 *    'stroke': float|int,
 *    'text-anchor': string,
 *    'spacepreserve'?: bool,
 *    'textstarted'?: bool,
 *    'vertical'?: bool,
 *    'linkhref'?: string,
 *    'linkx'?: float,
 *    'linky'?: float,
 *    'baseline'?: string,
 *    'rotate'?: float,
 *    'textlength'?: float,
 *    'lengthadjust'?: string,
 *    'xlist'?: array<int, float>,
 *    'ylist'?: array<int, float>,
 *    'rotlist'?: array<int, float>,
 *    'textpathpoints'?: array<int, array{
 *       0: float,
 *       1: float
 *    }>,
 *    'textpathoffset'?: float,
 *    'textpathmethod'?: string,
 *    'textpathspacing'?: string,
 * }
 *
 * @phpstan-type TSVGAttributes array{
 *    'accumulate'?: string,
 *    'additive'?: string,
 *    'alignment-baseline'?: string,
 *    'amplitude'?: string,
 *    'attributeName'?: string,
 *    'attributeType'?: string,
 *    'azimuth'?: string,
 *    'baseFrequency'?: string,
 *    'baseProfile'?: string,
 *    'baseline-shift'?: string,
 *    'begin'?: string,
 *    'bias'?: string,
 *    'by'?: string,
 *    'calcMode'?: string,
 *    'class'?: string,
 *    'clip'?: string,
 *    'clip-path'?: string,
 *    'clip-rule'?: string,
 *    'clipPathUnits'?: string,
 *    'closing_tag'?: bool,
 *    'color'?: string,
 *    'color-interpolation'?: string,
 *    'color-interpolation-filters'?: string,
 *    'content'?: string,
 *    'crossorigin'?: string,
 *    'cursor'?: string,
 *    'cx'?: string,
 *    'cy'?: string,
 *    'd'?: string,
 *    'data-*'?: string,
 *    'decoding'?: string,
 *    'diffuseConstant'?: string,
 *    'direction'?: string,
 *    'display'?: string,
 *    'divisor'?: string,
 *    'dominant-baseline'?: string,
 *    'dur'?: string,
 *    'dx'?: string,
 *    'dy'?: string,
 *    'edgeMode'?: string,
 *    'elevation'?: string,
 *    'end'?: string,
 *    'exponent'?: string,
 *    'fill'?: string,
 *    'fill-opacity'?: string,
 *    'fill-rule'?: string,
 *    'filter'?: string,
 *    'filterUnits'?: string,
 *    'flood-color'?: string,
 *    'flood-opacity'?: string,
 *    'font-family'?: string,
 *    'font-size'?: string,
 *    'font-size-adjust'?: string,
 *    'font-stretch'?: string,
 *    'font-style'?: string,
 *    'font-variant'?: string,
 *    'font-weight'?: string,
 *    'fr'?: string,
 *    'from'?: string,
 *    'fx'?: string,
 *    'fy'?: string,
 *    'glyph-orientation-horizontal'?: string,
 *    'glyph-orientation-vertical'?: string,
 *    'gradientTransform'?: string,
 *    'gradientUnits'?: string,
 *    'height'?: string,
 *    'href'?: string,
 *    'hreflang'?: string,
 *    'id'?: string,
 *    'image-rendering'?: string,
 *    'in'?: string,
 *    'in2'?: string,
 *    'intercept'?: string,
 *    'k1'?: string,
 *    'k2'?: string,
 *    'k3'?: string,
 *    'k4'?: string,
 *    'kernelMatrix'?: string,
 *    'kernelUnitLength'?: string,
 *    'keyPoints'?: string,
 *    'keySplines'?: string,
 *    'keyTimes'?: string,
 *    'lang'?: string,
 *    'lengthAdjust'?: string,
 *    'letter-spacing'?: string,
 *    'lighting-color'?: string,
 *    'limitingConeAngle'?: string,
 *    'local'?: string,
 *    'marker-end'?: string,
 *    'marker-mid'?: string,
 *    'marker-start'?: string,
 *    'markerHeight'?: string,
 *    'markerUnits'?: string,
 *    'markerWidth'?: string,
 *    'mask'?: string,
 *    'maskContentUnits'?: string,
 *    'maskUnits'?: string,
 *    'max'?: string,
 *    'media'?: string,
 *    'method'?: string,
 *    'min'?: string,
 *    'mode'?: string,
 *    'numOctaves'?: string,
 *    'offset'?: string,
 *    'opacity'?: string,
 *    'operator'?: string,
 *    'order'?: string,
 *    'orient'?: string,
 *    'origin'?: string,
 *    'overflow'?: string,
 *    'paint-order'?: string,
 *    'path'?: string,
 *    'pathLength'?: string,
 *    'patternContentUnits'?: string,
 *    'patternTransform'?: string,
 *    'patternUnits'?: string,
 *    'ping'?: string,
 *    'pointer-events'?: string,
 *    'points'?: string,
 *    'pointsAtX'?: string,
 *    'pointsAtY'?: string,
 *    'pointsAtZ'?: string,
 *    'preserveAlpha'?: string,
 *    'preserveAspectRatio'?: string,
 *    'primitiveUnits'?: string,
 *    'r'?: string,
 *    'radius'?: string,
 *    'refX'?: string,
 *    'refY'?: string,
 *    'referrerPolicy'?: string,
 *    'rel'?: string,
 *    'rendering-intent'?: string,
 *    'repeatCount'?: string,
 *    'repeatDur'?: string,
 *    'requiredExtensions'?: string,
 *    'requiredFeatures'?: string,
 *    'restart'?: string,
 *    'result'?: string,
 *    'rotate'?: string,
 *    'rx'?: string,
 *    'ry'?: string,
 *    'scale'?: string,
 *    'seed'?: string,
 *    'shape-rendering'?: string,
 *    'side'?: string,
 *    'slope'?: string,
 *    'spacing'?: string,
 *    'specularConstant'?: string,
 *    'specularExponent'?: string,
 *    'speed'?: string,
 *    'spreadMethod'?: string,
 *    'startOffset'?: string,
 *    'stdDeviation'?: string,
 *    'stitchTiles'?: string,
 *    'stop-color'?: string,
 *    'stop-opacity'?: string,
 *    'stroke'?: string,
 *    'stroke-dasharray'?: string,
 *    'stroke-dashoffset'?: string,
 *    'stroke-linecap'?: string,
 *    'stroke-linejoin'?: string,
 *    'stroke-miterlimit'?: string,
 *    'stroke-opacity'?: string,
 *    'stroke-width'?: string,
 *    'style'?: string,
 *    'surfaceScale'?: string,
 *    'systemLanguage'?: string,
 *    'tabindex'?: string,
 *    'tableValues'?: string,
 *    'target'?: string,
 *    'targetX'?: string,
 *    'targetY'?: string,
 *    'text-anchor'?: string,
 *    'text-decoration'?: string,
 *    'text-rendering'?: string,
 *    'textLength'?: string,
 *    'to'?: string,
 *    'transform'?: string,
 *    'transform-origin'?: string,
 *    'type'?: string,
 *    'unicode-bidi'?: string,
 *    'values'?: string,
 *    'vector-effect'?: string,
 *    'version'?: string,
 *    'viewBox'?: string,
 *    'visibility'?: string,
 *    'width'?: string,
 *    'word-spacing'?: string,
 *    'writing-mode'?: string,
 *    'x'?: string,
 *    'x1'?: string,
 *    'x2'?: string,
 *    'xChannelSelector'?: string,
 *    'xlink:actuate'?: string,
 *    'xlink:arcrole'?: string,
 *    'xlink:href Deprecated'?: string,
 *    'xlink:href'?: string,
 *    'xlink:role'?: string,
 *    'xlink:show'?: string,
 *    'xlink:title'?: string,
 *    'xlink:type'?: string,
 *    'xml:lang'?: string,
 *    'xml:space'?: string,
 *    'y'?: string,
 *    'y1'?: string,
 *    'y2'?: string,
 *    'yChannelSelector'?: string,
 *    'z'?: string,
 *    'zoomAndPan'?: string,
 * }
 *
 * @phpstan-type TSVGAttribChild array{
 *    'name': string,
 *    'attr': TSVGAttributes,
 * }
 *
 * @phpstan-type TSVGAttribs array{
 *    'name': string,
 *    'attr': TSVGAttributes,
 *    'tm'?: TTMatrix,
 *    'child'?: array<string, TSVGAttribChild>,
 * }
 *
 * @phpstan-type TSVGSwitchState array{
 *    'depth': int,
 *    'selected': bool,
 *    'skipdepth': int,
 * }
 *
 * @phpstan-type TSVGObj array{
 *    'defsmode': bool,
 *    'defsdepth': int,
 *    'defsopen': array<int, string>,
 *    'defsstack': array<int, array{
 *        'name': string,
 *        'open': string,
 *        'close': string,
 *        'records': array<string, string>,
 *        'owners'?: array<int, string>,
 *    }>,
 *    'clipmode': bool,
 *    'clipid': int|string,
 *    'tagdepth': int,
 *    'x0': float,
 *    'y0': float,
 *    'x': float,
 *    'y': float,
 *    'refunitval': TRefUnitValues,
 *    'gradientid': string,
 *    'gradients': array<string, TSVGGradient>,
 *    'clippaths': array<string, array<string, TSVGAttribs>>,
 *    'groupstack': array<int, array{'offset': int, 'alpha': float, 'blend': string, 'styledepth': int}>,
 *    'cssrules': array<int, array{'parts': array<int, TSelPart>, 'decl': string, 'sortkey': string}>,
 *    'selchain': array<int, array{'node': TSelNode, 'prev': array<int, TSelNode>}>,
 *    'cssbuffer': string,
 *    'styledepth': int,
 *    'placement': TTMatrix,
 *    'defs': array<string, TSVGAttribs>,
 *    'cliptm': TTMatrix,
 *    'styles': array<int, TSVGStyle>,
 *    'xmldepth': int,
 *    'switchstack'?: array<int, TSVGSwitchState>,
 *    'usechain': array<string, bool>,
 *    'markermode': int,
 *    'patternmode': int,
 *    'textmode': TSVGTextMode,
 *    'charskip': int,
 *    'textdepth': int,
 *    'text': string,
 *    'markupresources': bool,
 *    'dir': string,
 *    'pageheight': float,
 *    'out': string,
 * }
 *
 * @phpstan-type TSVGNest array{
 *    'chain': array<string, bool>,
 *    'count': int,
 *    'bytes': int,
 *    'cache': array<string, string>,
 * }
 *
 * @SuppressWarnings("PHPMD.DepthOfInheritance")
 */
abstract class SVG extends \Com\Tecnick\Pdf\Text
{
    use SVG\ClipMask;
    use SVG\Defs;
    use SVG\Document;
    use SVG\Marker;
    use SVG\Paint;
    use SVG\Path;
    use SVG\Shape;
    use SVG\Style;
    use SVG\Tags;
    use SVG\TextContent;
    use SVG\TextPath;
    use SVG\Transform;

    /**
     * Create a link annotation in the specified rectangular area.
     *
     * Implemented by descendants that provide annotation/link support.
     *
     * @param float $posx Abscissa of upper-left corner.
     * @param float $posy Ordinate of upper-left corner.
     * @param float $width Link width.
     * @param float $height Link height.
     * @param string $link External URL or internal link identifier.
     * @param string $desc Text description of the link.
     *
     * @return int Annotation object ID.
     */
    abstract public function setLink(
        float $posx,
        float $posy,
        float $width,
        float $height,
        string $link,
        string $desc = '',
    ): int;

    /**
     * Tags whose character data must not be rendered as drawing text.
     *
     * @var array<int, string>
     */
    protected const SVGCHARDATASKIPTAGS = [
        'desc',
        'title',
        'metadata',
        'style',
        'script',
        // SVG filter primitives: the whole subtree content is discarded.
        'filter',
        'feBlend',
        'feColorMatrix',
        'feComponentTransfer',
        'feComposite',
        'feConvolveMatrix',
        'feDiffuseLighting',
        'feDisplacementMap',
        'feDistantLight',
        'feDropShadow',
        'feFlood',
        'feFuncA',
        'feFuncB',
        'feFuncG',
        'feFuncR',
        'feGaussianBlur',
        'feImage',
        'feMerge',
        'feMergeNode',
        'feMorphology',
        'feOffset',
        'fePointLight',
        'feSpecularLighting',
        'feSpotLight',
        'feTile',
        'feTurbulence',
    ];

    /**
     * Tags whose character data is rendered as text.
     *
     * @var array<int, string>
     */
    protected const SVGTEXTCONTENTTAGS = [
        'text',
        'tspan',
        'textPath',
        'tref',
        'altGlyph',
    ];

    /**
     * SVG tags that emit plain geometry when they are replayed as a clipping
     * path, each as one transformation followed by one clipping operator.
     *
     * @var array<int, string>
     */
    protected const SVGCLIPSHAPETAGS = [
        'path',
        'rect',
        'circle',
        'ellipse',
        'line',
        'polygon',
        'polyline',
    ];

    /**
     * SVG container tags, which contribute no geometry of their own to a
     * clipping path and are not part of its content model.
     *
     * @var array<int, string>
     */
    protected const SVGCLIPCONTAINERTAGS = [
        'g',
        'svg',
        'a',
        'switch',
        'defs',
    ];

    /**
     * Default unit of measure for SVG (px = pixels).
     *
     * @var string
     */
    protected const SVGUNIT = 'px';

    /**
     * Pattern matching a single number in SVG path or point data.
     *
     * Covers the optional sign, the forms with no leading digit ('.5', '-.5')
     * and no trailing digit ('5.'), and scientific notation ('1e-3').
     *
     * @var string
     */
    protected const SVGNUMPATTERN = '[-+]?(?:[0-9]*\.[0-9]+|[0-9]+\.?)(?:[eE][-+]?[0-9]+)?';

    /**
     * Regular expression matching a single number in SVG path or point data.
     *
     * @var string
     */
    protected const SVGNUMREGEX = '/' . self::SVGNUMPATTERN . '/';

    /**
     * Regular expression matching one parameter set of a path 'A' command:
     * rx, ry, x-axis-rotation, large-arc-flag, sweep-flag, x, y.
     *
     * The two flags are single digits, so they may be packed with the values
     * around them ('0120 0' = flags 0 and 1 followed by 20 and 0).
     *
     * @var string
     */
    protected const SVGARCREGEX =
        '/('
            . self::SVGNUMPATTERN
            . ')[\t\n\x0B\f\r ,]*'
            . '('
            . self::SVGNUMPATTERN
            . ')[\t\n\x0B\f\r ,]*'
            . '('
            . self::SVGNUMPATTERN
            . ')[\t\n\x0B\f\r ,]*'
            . '([01])[\t\n\x0B\f\r ,]*'
            . '([01])[\t\n\x0B\f\r ,]*'
            . '('
            . self::SVGNUMPATTERN
            . ')[\t\n\x0B\f\r ,]*'
            . '('
            . self::SVGNUMPATTERN
            . ')/';

    /**
     * Default SVG minimum float diff.
     *
     * @var float
     */
    protected const SVGMINFLOATDIFF = 0.000_01;

    /**
     * Default SVG maximum value for float.
     *
     * @var float
     */
    protected const SVGMAXVAL = 2_147_483_647.0;

    /**
     * Maximum depth of a <use> resolution chain.
     *
     * Bounds the recursion in parseSVGTagSTARTuse().
     *
     * @var int
     */
    protected const SVGMAXUSEDEPTH = 64;

    /**
     * Maximum number of nested SVG documents in one chain of <image> elements.
     *
     * @var int
     */
    protected const SVGMAXIMAGEDEPTH = 8;

    /**
     * Maximum number of nested SVG documents loaded by <image> elements in one addSVG() call.
     *
     * @var int
     */
    protected const SVGMAXIMAGECOUNT = 1024;

    /**
     * Maximum total size in bytes of the nested SVG documents loaded by <image> elements
     * in one addSVG() call.
     *
     * @var int
     */
    protected const SVGMAXIMAGEBYTES = 67_108_864;

    /**
     * Reason of a nested SVG image refused because its source is already open in the chain.
     *
     * @var string
     */
    protected const SVGNESTCYCLE = 'nested image cycle';

    /**
     * Reason of a nested SVG image refused by SVGMAXIMAGEDEPTH.
     *
     * @var string
     */
    protected const SVGNESTDEPTH = 'nested image depth limit';

    /**
     * Reason of a nested SVG image refused by SVGMAXIMAGECOUNT.
     *
     * @var string
     */
    protected const SVGNESTCOUNT = 'nested image count limit';

    /**
     * Reason of a nested SVG image refused by SVGMAXIMAGEBYTES.
     *
     * @var string
     */
    protected const SVGNESTBYTES = 'nested image size limit';

    /**
     * Maximum number of entries of the SVG template registry ($svgtemplates).
     */
    protected const SVGTEMPLATESIZE = 256;

    /**
     * Default state of the nested SVG image chain.
     *
     * @var TSVGNest
     */
    protected const SVGNESTDEF = [
        'chain' => [],
        'count' => 0,
        'bytes' => 0,
        'cache' => [],
    ];

    /**
     * Identity Transofrmation matrix.
     *
     * @var TTMatrix
     */
    protected const TMXID = [1.0, 0.0, 0.0, 1.0, 0.0, 0.0];

    /**
     * Array of inheritable SVG properties.
     *
     * @var array<string>
     */
    protected const SVGINHPROP = [
        'clip-rule',
        'color',
        'color-interpolation',
        'color-interpolation-filters',
        'color-profile',
        'color-rendering',
        'cursor',
        'direction',
        'display',
        'fill',
        'fill-opacity',
        'fill-rule',
        'font',
        'font-family',
        'font-size',
        'font-size-adjust',
        'font-stretch',
        'font-style',
        'font-variant',
        'font-weight',
        'glyph-orientation-horizontal',
        'glyph-orientation-vertical',
        'image-rendering',
        'kerning',
        'letter-spacing',
        'marker',
        'marker-end',
        'marker-mid',
        'marker-start',
        'mix-blend-mode',
        'pointer-events',
        'shape-rendering',
        'stroke',
        'stroke-dasharray',
        'stroke-dashoffset',
        'stroke-linecap',
        'stroke-linejoin',
        'stroke-miterlimit',
        'stroke-opacity',
        'stroke-width',
        'text-anchor',
        'text-rendering',
        'visibility',
        'word-spacing',
        'writing-mode',
    ];

    /**
     * A number followed by an optional CSS unit or percent sign.
     *
     * @var string
     */
    protected const SVGLENGTHREGEX = '/^[+-]?(?:[0-9]+\.?[0-9]*|\.[0-9]+)(?:[A-Za-z]{1,4}|%)?$/';

    /**
     * SVG style properties holding a length, which may carry a unit suffix.
     *
     * @var array<string>
     */
    protected const SVGLENGTHPROP = [
        'stroke-dashoffset',
        'stroke-width',
    ];

    /**
     * SVG style properties holding an alpha value, which may be a percentage.
     *
     * @var array<string>
     */
    protected const SVGALPHAPROP = [
        'fill-opacity',
        'flood-opacity',
        'opacity',
        'stop-opacity',
        'stroke-opacity',
    ];

    /**
     * Default SVG style.
     *
     * @var TSVGStyle
     */
    protected const DEFSVGSTYLE = [
        'alignment-baseline' => 'auto',
        'baseline-shift' => 'baseline',
        'clip' => 'auto',
        'clip-path' => 'none',
        'clip-rule' => 'nonzero',
        'color' => 'black',
        'color-interpolation' => 'sRGB',
        'color-interpolation-filters' => 'linearRGB',
        'color-profile' => 'auto',
        'color-rendering' => 'auto',
        'cursor' => 'auto',
        'direction' => 'ltr',
        'display' => 'inline',
        'dominant-baseline' => 'auto',
        'enable-background' => 'accumulate',
        'fill' => 'black',
        'fill-opacity' => 1.0,
        'fill-rule' => 'nonzero',
        'filter' => 'none',
        'flood-color' => 'black',
        'flood-opacity' => 1.0,
        'font' => '',
        'font-family' => 'helvetica',
        'font-size' => 'medium',
        'font-size-val' => 10.0,
        'font-size-adjust' => 'none',
        'font-stretch' => 'normal',
        'font-stretch-val' => 100.0,
        'font-style' => 'normal',
        'font-variant' => 'normal',
        'font-weight' => 'normal',
        'font-mode' => '',
        'glyph-orientation-horizontal' => '0deg',
        'glyph-orientation-vertical' => 'auto',
        'image-rendering' => 'auto',
        'kerning' => 'auto',
        'letter-spacing' => 'normal',
        'letter-spacing-val' => 0.0,
        'lighting-color' => 'white',
        'marker' => '',
        'marker-end' => 'none',
        'marker-mid' => 'none',
        'marker-start' => 'none',
        'mask' => 'none',
        'mix-blend-mode' => 'normal',
        'objstyle' => '',
        'opacity' => 1.0,
        'overflow' => 'auto',
        'pointer-events' => 'visiblePainted',
        'shape-rendering' => 'auto',
        'stop-color' => 'black',
        'stop-opacity' => 1.0,
        'stroke' => 'none',
        'stroke-dasharray' => 'none',
        'stroke-dashoffset' => 0.0,
        'stroke-linecap' => 'butt',
        'stroke-linejoin' => 'miter',
        'stroke-miterlimit' => 4.0,
        'stroke-opacity' => 1.0,
        'stroke-width' => 1.0,
        'text-anchor' => 'start',
        'text-decoration' => 'none',
        'text-rendering' => 'auto',
        'unicode-bidi' => 'normal',
        'visibility' => 'visible',
        'word-spacing' => 'normal',
        'writing-mode' => 'lr-tb',
        // Set from the fill of a text-content element; empty elsewhere, so that
        // a shape does not emit a text fill colour it never uses.
        'text-color' => '',
        'transfmatrix' => self::TMXID,
    ];

    /**
     * Modes to check when processing SVG start tags.
     *
     * @var array<int, string>
     */
    protected const SVGDEFSMODESTART = [
        'defs',
        'clipPath',
        'linearGradient',
        'radialGradient',
        'stop',
        'symbol',
        'marker',
        'pattern',
        'mask',
        'filter',
    ];

    /**
     * Name of the defs record that holds the character data captured before the
     * next element record.
     */
    protected const SVGDEFSTEXTNODE = '#text';

    /**
     * Modes to check when processing SVG end tags.
     *
     * @var array<int, string>
     */
    protected const SVGDEFSMODEEND = [
        'defs',
        'clipPath',
        'linearGradient',
        'radialGradient',
        'stop',
        'symbol',
        'marker',
        'pattern',
        'mask',
        'filter',
    ];

    /**
     * Default SVG object properties.
     *
     * @var TSVGObj
     */
    protected const SVGDEFOBJ = [
        'defsmode' => false,
        'defsdepth' => 0,
        'clipmode' => false,
        'defsopen' => [],
        'defsstack' => [],
        'clipid' => '',
        'tagdepth' => 0,
        'x0' => 0.0,
        'y0' => 0.0,
        'x' => 0.0,
        'y' => 0.0,
        'refunitval' => self::REFUNITVAL,
        'gradientid' => '',
        'gradients' => [],
        'clippaths' => [],
        'groupstack' => [],
        'cssrules' => [],
        'selchain' => [],
        'cssbuffer' => '',
        'styledepth' => 0,
        'placement' => self::TMXID,
        'cliptm' => self::TMXID,
        'defs' => [],
        'styles' => [0 => self::DEFSVGSTYLE],
        'xmldepth' => 0,
        'switchstack' => [],
        'usechain' => [],
        'markermode' => 0,
        'patternmode' => 0,
        'textmode' => [
            'rtl' => false,
            'invisible' => false,
            'stroke' => 0,
            'text-anchor' => 'start',
            'spacepreserve' => false,
            'textstarted' => false,
            'vertical' => false,
            'linkhref' => '',
            'linkx' => 0.0,
            'linky' => 0.0,
        ],
        'charskip' => 0,
        'textdepth' => 0,
        'text' => '',
        'markupresources' => false,
        'dir' => '',
        'pageheight' => 0.0,
        'out' => '',
    ];

    /**
     * Map SVG blend mode names to PDF names.
     *
     * @var array<string, string>
     */
    protected const SVGBLENDMODE = [
        'color-dodge' => 'ColorDodge',
        'color-burn' => 'ColorBurn',
        'hard-light' => 'HardLight',
        'soft-light' => 'SoftLight',
        'normal' => 'Normal',
        'multiply' => 'Multiply',
        'screen' => 'Screen',
        'overlay' => 'Overlay',
        'darken' => 'Darken',
        'lighten' => 'Lighten',
        'difference' => 'Difference',
        'exclusion' => 'Exclusion',
        'hue' => 'Hue',
        'saturation' => 'Saturation',
        'color' => 'Color',
        'luminosity' => 'Luminosity',
    ];

    /**
     * SVG gradient attributes.
     *
     * @var array<string>
     */
    protected const SVGGRADIENTATTRIB = [
        'id',
        'x1',
        'y1',
        'x2',
        'y2',
        'cx',
        'cy',
        'fx',
        'fy',
        'r',
        'offset',
        'gradientUnits',
        'gradientTransform',
        'xlink:href',
        'href',
        'stop-color',
        'stop-opacity',
        'style',
    ];

    /**
     * SVG object properties.
     *
     * @var array<int, TSVGObj>
     */
    protected array $svgobjs = [];

    /**
     * State of the nested SVG image chain of the current addSVG() call: active source
     * keys, nested document count, nested bytes, and nested source data by lookup key.
     *
     * @var TSVGNest
     */
    protected array $svgnest = self::SVGNESTDEF;

    /**
     * Form XObject template IDs of SVG drawings by getSVGTemplateKey(); false for a
     * drawing placed once.
     *
     * @var array<string, string|false>
     */
    protected array $svgtemplates = [];

    // ----------------------------------------

    /**
     * Register a Form XObject with the resources referenced by its content stream and
     * return its ID.
     *
     * @param string $stream Content stream.
     * @param array{0: float, 1: float, 2: float, 3: float} $bbox X, Y, width and height in user units.
     * @param ?TGTransparency $transparency Transparency group attributes.
     */
    protected function addSVGFormXObject(string $stream, array $bbox, ?array $transparency): string
    {
        $oid = ++$this->pon;
        $tid = 'XT' . $oid;
        $keys = $this->getSVGStreamResourceKeys($stream);

        $this->xobjects[$tid] = [
            'spot_colors' => $keys['spot_colors'],
            'extgstate' => $keys['extgstate'],
            'gsnames' => $keys['gsnames'],
            'gradient' => $keys['gradient'],
            'pattern' => $keys['pattern'],
            'font' => $keys['font'],
            'image' => $keys['image'],
            'xobject' => $keys['xobject'],
            'annotations' => [],
            'transparency' => $transparency,
            'id' => $tid,
            'n' => $oid,
            'outdata' => $stream,
            'x' => $bbox[0],
            'y' => $bbox[1],
            'w' => $bbox[2],
            'h' => $bbox[3],
            'pheight' => 0.0,
            'gheight' => 0.0,
        ];

        return $tid;
    }

    /**
     * Register an SVG group as a transparency-group Form XObject and return the
     * commands that paint it with the given alpha.
     *
     * @param int $soid SVG object ID.
     * @param string $stream Content stream of the group.
     * @param float $alpha Group opacity.
     * @param string $blend PDF blend mode name.
     *
     * @throws \Com\Tecnick\Pdf\Graph\Exception
     */
    protected function getSVGGroupXObject(int $soid, string $stream, float $alpha, string $blend): string
    {
        if (\trim($stream) === '') {
            return '';
        }

        $tid = $this->addSVGFormXObject($stream, $this->getSVGGroupBBox($soid), [
            // The blending space follows the colour policy of the document:
            // a PDF/X mode with a CMYK output intent admits no DeviceRGB.
            'CS' => $this->color->isForceDeviceCmyk() ? 'DeviceCMYK' : 'DeviceRGB',
            'I' => true,
            'K' => false,
        ]);

        return (
            $this->graph->getStartTransform()
            . $this->graph->getAlpha($alpha, $blend)
            . '/'
            . $tid
            . ' Do'
            . "\n"
            . $this->graph->getStopTransform()
        );
    }

    /**
     * Replay one record captured in a defs block through the tag handlers.
     *
     * The character data of a text record or of a closing tag is appended to the
     * text buffer, as the parser does before the tag that follows it.
     *
     * @param \XMLParser $parser The XML parser calling the handler.
     * @param int $soid ID of the current SVG object.
     * @param TSVGAttribChild $child Captured record.
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Graph\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function replaySVGDefsChild(\XMLParser $parser, int $soid, array $child): void
    {
        $name = $this->normalizeSVGNodeName($child['name']);
        if ($name === '' || !isset($this->svgobjs[$soid])) {
            return;
        }

        $attr = $child['attr'];
        $closing = isset($attr['closing_tag']);
        $chars = $attr['content'] ?? '';
        if (($closing || $name === self::SVGDEFSTEXTNODE) && $chars !== '') {
            $this->svgobjs[$soid]['text'] .= $chars;
        }

        if ($name === self::SVGDEFSTEXTNODE) {
            return;
        }

        if ($closing) {
            $this->handleSVGTagEnd($parser, $name, $soid);
            return;
        }

        $this->handleSVGTagStart($parser, $name, $attr, $soid);
    }
}
