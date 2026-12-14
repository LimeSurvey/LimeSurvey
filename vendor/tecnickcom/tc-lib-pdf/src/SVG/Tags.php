<?php

declare(strict_types=1);

/**
 * Tags.php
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

/**
 * Com\Tecnick\Pdf\SVG\Tags
 *
 * SVG tag dispatch and the svg, g, a and filter elements.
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
 * @phpstan-import-type TSVGStyle from \Com\Tecnick\Pdf\SVG
 * @phpstan-import-type TSVGAttributes from \Com\Tecnick\Pdf\SVG
 * @phpstan-import-type TSVGObj from \Com\Tecnick\Pdf\SVG
 * @phpstan-import-type TTMatrix from \Com\Tecnick\Pdf\Graph\Base
 */
trait Tags
{
    /**
     * Handler for the end of an SVG tag.
     *
     * @param \XMLParser $_parser The XML parser calling the handler.
     * @param string $name Name of the element for which this handler is called.
     * @param int $soid ID of the current SVG object.
     *
     * @return void
     *
     * @throws \Com\Tecnick\Pdf\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Graph\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     *
     * @SuppressWarnings("PHPMD.UnusedFormalParameter")
     */
    protected function handleSVGTagEnd(\XMLParser $_parser, string $name, int $soid): void
    {
        $name = $this->removeTagNamespace($name);

        $svgobjs = &$this->svgobjs;
        if (!isset($svgobjs[$soid])) {
            return;
        }

        $svgobj = &$this->getSVGObjRef($soid);

        $xmldepth = (int) $svgobj['xmldepth'];
        if ($xmldepth <= 0) {
            $xmldepth = 1;
        }

        try {
            if ($name === 'style' && (int) $svgobj['styledepth'] > 0) {
                // The stylesheet is already registered by the prescan: collecting
                // it again here would rank an early rule above a later one.
                $svgobj['styledepth'] = \max(0, (int) $svgobj['styledepth'] - 1);
                $svgobj['cssbuffer'] = '';
            }

            if (\in_array($name, self::SVGCHARDATASKIPTAGS, true)) {
                $svgobj['charskip'] = \max(0, (int) $svgobj['charskip'] - 1);
                return;
            }

            if (\in_array($name, self::SVGTEXTCONTENTTAGS, true)) {
                $svgobj['textdepth'] = \max(0, (int) $svgobj['textdepth'] - 1);
            }

            // Skip subtree ends for non-selected <switch> siblings.
            if (isset($svgobj['switchstack']) && $svgobj['switchstack'] !== []) {
                $switchkey = \array_key_last($svgobj['switchstack']);
                $switchctx = $svgobj['switchstack'][$switchkey];
                $skipDepth = (int) $switchctx['skipdepth'];

                if ($skipDepth > 0 && $xmldepth > $skipDepth) {
                    return;
                }

                if ($skipDepth > 0 && $xmldepth === $skipDepth) {
                    $switchctx['skipdepth'] = 0;

                    $svgobj['switchstack'][$switchkey] = $switchctx;
                    return;
                }
            }

            // The elements of a clipPath are captured rather than emitted, so
            // their closing tags emit nothing either.
            if ($svgobj['clipmode'] && $name !== 'clipPath') {
                return;
            }

            if ($svgobj['defsmode']) {
                $this->captureSVGDefsEnd($soid, $name);
                if (!\in_array($name, self::SVGDEFSMODEEND, true)) {
                    return;
                }
            }

            $svgobj['out'] .= match ($name) {
                'defs', 'symbol', 'marker', 'pattern', 'mask', 'filter' => $this->setSVGDefsMode($soid, false),
                'clipPath' => $this->parseSVGTagENDclipPath($soid),
                'svg' => $this->parseSVGTagENDsvg($soid),
                'g' => $this->parseSVGTagENDg($soid),
                'text' => $this->parseSVGTagENDtext($soid),
                'tspan', 'textPath' => $this->parseSVGTagENDtspan($soid),
                'a' => $this->parseSVGTagENDa($soid),
                'switch' => '',
                default => '',
            };

            // Pop completed switch context.
            if (isset($svgobj['switchstack']) && $svgobj['switchstack'] !== [] && $name === 'switch') {
                $switchkey = \array_key_last($svgobj['switchstack']);
                $switchctx = $svgobj['switchstack'][$switchkey];
                if ($xmldepth === (int) $switchctx['depth']) {
                    unset($svgobj['switchstack'][$switchkey]);
                }
            }
        } finally {
            $svgobj['xmldepth'] = \max(0, (int) $svgobj['xmldepth'] - 1);
        }
    }

    /**
     * Parse the SVG End tag 'svg'.
     *
     * @param int $soid ID of the current SVG object.
     *
     * @return string
     *
     * @throws \Com\Tecnick\Pdf\Graph\Exception
     */
    protected function parseSVGTagENDsvg(int $soid): string
    {
        if (!isset($this->svgobjs[$soid]['tagdepth'])) {
            return '';
        }

        if (--$this->svgobjs[$soid]['tagdepth'] <= 0) {
            return '';
        }
        return $this->parseSVGTagENDg($soid);
    }

    /**
     * Parse the SVG End tag 'g'.
     *
     * @param int $soid ID of the current SVG object.
     *
     * @return string
     *
     * @throws \Com\Tecnick\Pdf\Graph\Exception
     */
    protected function parseSVGTagENDg(int $soid): string
    {
        if (!isset($this->svgobjs[$soid])) {
            return $this->graph->getStopTransform();
        }

        $svgobj = &$this->getSVGObjRef($soid);
        \array_pop($svgobj['styles']);
        $stop = $this->graph->getStopTransform();

        $groupstack = $svgobj['groupstack'];
        $group = \end($groupstack);
        if (!\is_array($group) || (int) $group['styledepth'] !== (\count($svgobj['styles']) + 1)) {
            return $stop;
        }

        \array_pop($svgobj['groupstack']);

        // Cut the finished subtree out of the buffer and paint it as a single
        // transparency group, so the alpha applies to the composited result
        // instead of to each child.
        $svgobj['out'] .= $stop;
        $offset = (int) $group['offset'];
        $stream = \substr($svgobj['out'], $offset);
        $svgobj['out'] =
            \substr($svgobj['out'], 0, $offset)
            . $this->getSVGGroupXObject($soid, $stream, $group['alpha'], $group['blend']);

        return '';
    }

    /**
     * Return the [x, y, width, height] of a group Form XObject, in user units.
     *
     * The group is painted in the user space of its parent, so the page box is
     * mapped back through the transform in effect there to give a box that covers
     * everything the group can paint.
     *
     * @param int $soid SVG object ID.
     *
     * @return array{0: float, 1: float, 2: float, 3: float}
     */
    protected function getSVGGroupBBox(int $soid): array
    {
        $ref = $this->svgobjs[$soid]['refunitval'] ?? self::REFUNITVAL;
        $ctm = $this->getSVGGroupCTM($soid);

        $det = ($ctm[0] * $ctm[3]) - ($ctm[1] * $ctm[2]);
        if (\abs($det) <= self::SVGMINFLOATDIFF) {
            // A singular transform paints nothing: keep the page box as it is.
            $ctm = self::TMXID;
            $det = 1.0;
        }

        $inv = [
            $ctm[3] / $det,
            -$ctm[1] / $det,
            -$ctm[2] / $det,
            $ctm[0] / $det,
            (($ctm[2] * $ctm[5]) - ($ctm[3] * $ctm[4])) / $det,
            (($ctm[1] * $ctm[4]) - ($ctm[0] * $ctm[5])) / $det,
        ];

        $pagew = $ref['page']['width'];
        $pageh = $ref['page']['height'];
        $pagex = [];
        $pagey = [];
        foreach ([[0.0, 0.0], [$pagew, 0.0], [0.0, $pageh], [$pagew, $pageh]] as $corner) {
            $pagex[] = ($inv[0] * $corner[0]) + ($inv[2] * $corner[1]) + $inv[4];
            $pagey[] = ($inv[1] * $corner[0]) + ($inv[3] * $corner[1]) + $inv[5];
        }

        $posx = $this->toUnit(\min($pagex));
        $posy = -$this->toUnit(\min($pagey));

        return [
            $posx,
            $posy,
            $this->toUnit(\max($pagex)) - $posx,
            $this->toUnit(\max($pagey)) + $posy,
        ];
    }

    /**
     * Return the transformation matrix a group Form XObject is painted under.
     *
     * The graph object stacks the matrices of every open transformation block,
     * and the block of the group itself is closed before the group is registered,
     * so the product of the stack is the transform of the enclosing user space.
     *
     * @param int $soid SVG object ID.
     *
     * @return TTMatrix
     */
    protected function getSVGGroupCTM(int $soid): array
    {
        $ctm = self::TMXID;
        $stacked = false;
        foreach ($this->graph->getTransformStack() as $level) {
            foreach ($level as $matrix) {
                $ctm = $this->graph->getCtmProduct($ctm, $matrix);
                $stacked = true;
            }
        }

        if (!$stacked) {
            return $this->svgobjs[$soid]['placement'] ?? self::TMXID;
        }

        return $ctm;
    }

    /**
     * Collect the resource keys referenced by a content stream.
     *
     * @param string $stream Content stream.
     *
     * @return array{
     *     'spot_colors': array<string>,
     *     'extgstate': array<int>,
     *     'gsnames': array<string>,
     *     'gradient': array<int>,
     *     'pattern': array<string>,
     *     'font': array<string>,
     *     'image': array<int>,
     *     'xobject': array<string>,
     * }
     */
    protected function getSVGStreamResourceKeys(string $stream): array
    {
        $match = [];

        // The stream carries the PDF resource names, while the font dictionary is
        // built from the font stack keys, so the names are mapped back.
        \preg_match_all('/\/F([0-9]+)[\t\n\x0B\f\r ]+[0-9\.\-]+[\t\n\x0B\f\r ]+Tf(?![0-9A-Za-z_])/', $stream, $match);
        $fontIndexes = \array_flip(\array_map('intval', $match[1] ?? []));
        $font = [];
        foreach ($this->font->getFonts() as $fontkey => $fontdata) {
            if (!isset($fontIndexes[(int) $fontdata['i']])) {
                continue;
            }

            $font[] = $fontkey;
        }

        \preg_match_all('/\/GS([0-9]+)[\t\n\x0B\f\r ]+gs(?![0-9A-Za-z_])/', $stream, $match);
        $extgstate = \array_values(\array_unique(\array_map('intval', $match[1] ?? [])));

        // The ExtGState resources that carry a name of their own rather than the
        // GS<n> form: the SVG masks (MSK_…) and the gradient soft masks (TGS<n>).
        \preg_match_all('/\/([A-Za-z][A-Za-z0-9_]*)[\t\n\x0B\f\r ]+gs(?![0-9A-Za-z_])/', $stream, $match);
        $gsnames = [];
        foreach ($match[1] ?? [] as $name) {
            if (\preg_match('/^GS[0-9]+$/', $name) === 1) {
                continue;
            }

            $gsnames[$name] = true;
        }

        \preg_match_all('/\/Sh([0-9]+)[\t\n\x0B\f\r ]+sh(?![0-9A-Za-z_])/', $stream, $match);
        $gradient = \array_values(\array_unique(\array_map('intval', $match[1] ?? [])));

        \preg_match_all(
            '/\/Pattern[\t\n\x0B\f\r ]+cs[\t\n\x0B\f\r ]+\/(PTN_[0-9A-F]+)[\t\n\x0B\f\r ]+scn(?![0-9A-Za-z_])/',
            $stream,
            $match,
        );
        $pattern = \array_values(\array_unique($match[1] ?? []));

        // The stream carries the PDF resource names, while the spot color
        // dictionary is keyed by color name, so the names are mapped back. The
        // stroking operator is the upper-case form of the non-stroking one.
        \preg_match_all('/\/CS([0-9]+)[\t\n\x0B\f\r ]+(?:cs|CS)(?![0-9A-Za-z_])/', $stream, $match);
        $spotIndexes = \array_flip(\array_map('intval', $match[1] ?? []));
        $spot = [];
        foreach ($this->color->getSpotColors() as $spotkey => $spotdata) {
            if (!isset($spotIndexes[(int) $spotdata['i']])) {
                continue;
            }

            $spot[] = $spotkey;
        }

        $image = [];
        $xobject = [];
        \preg_match_all('/\/([A-Za-z0-9_]+)[\t\n\x0B\f\r ]+Do(?![0-9A-Za-z_])/', $stream, $match);
        foreach ($match[1] ?? [] as $key) {
            $imgm = [];
            if (\preg_match('/^IMG(?:plain|mask)?([0-9]+)$/', $key, $imgm) === 1) {
                $image[] = (int) ($imgm[1] ?? '0');
                continue;
            }

            if (isset($this->xobjects[$key])) {
                $xobject[] = $key;
            }
        }

        return [
            'spot_colors' => $spot,
            'extgstate' => $extgstate,
            'gsnames' => \array_keys($gsnames),
            'gradient' => $gradient,
            'pattern' => $pattern,
            'font' => $font,
            'image' => \array_values(\array_unique($image)),
            'xobject' => \array_values(\array_unique($xobject)),
        ];
    }

    /**
     * Handler for the start of an SVG tag.
     *
     * @param \XMLParser $parser The XML parser calling the handler.
     * @param string $name Name of the element for which this handler is called.
     * @param TSVGAttributes $attr Associative array with the element's attributes.
     * @param int $soid ID of the current SVG object.
     * @param bool $clipmode Clip-path mode (optional).
     * @param TTMatrix $ctm Current transformation matrix (optional).
     *
     * @return void
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Graph\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @SuppressWarnings("PHPMD.UnusedFormalParameter")
     */
    protected function handleSVGTagStart(
        \XMLParser $parser,
        string $name,
        array $attr,
        int $soid,
        bool $clipmode = false,
        array $ctm = self::TMXID, // identity matrix
    ): void {
        $svgobjs = &$this->svgobjs;
        if (!isset($svgobjs[$soid])) {
            return;
        }

        $svgobj = &$this->getSVGObjRef($soid);

        $name = $this->removeTagNamespace($name);

        // Track absolute XML nesting depth for switch child selection.

        $svgobj['xmldepth'] = (int) $svgobj['xmldepth'] + 1;
        $xmldepth = (int) $svgobj['xmldepth'];

        // Every element child counts as a sibling for the structural selectors,
        // including the ones that render nothing.
        $this->pushSVGSelectorNode($soid, $name, $attr, $xmldepth);

        if ($name === 'style') {
            $svgobj['styledepth'] = (int) $svgobj['styledepth'] + 1;
        }

        if (\in_array($name, self::SVGCHARDATASKIPTAGS, true)) {
            $svgobj['charskip'] = (int) $svgobj['charskip'] + 1;
            return;
        }

        // Track the text-content element nesting: character data outside of
        // these elements is not rendered.
        if (\in_array($name, self::SVGTEXTCONTENTTAGS, true)) {
            $svgobj['textdepth'] = (int) $svgobj['textdepth'] + 1;
        }

        // Render only the first direct child of each <switch>.
        if ($this->isSVGSwitchChildSkipped($svgobj, $xmldepth)) {
            return;
        }

        if ($name === 'switch') {
            $svgobj['switchstack'][] = [
                'depth' => $xmldepth,
                'selected' => false,
                'skipdepth' => 0,
            ];
        }

        if ($svgobj['clipmode']) {
            $this->captureSVGClipChild($svgobj, $name, $attr);
            return;
        }

        if ($svgobj['defsmode']) {
            if (\in_array($name, self::SVGDEFSMODESTART, true)) {
                // A dedicated handler registers these: only the nesting is
                // tracked here, so that their children reach them.
                $this->pushSVGDefsScope($soid, $name, $attr['id'] ?? '');
            } else {
                $this->captureSVGDefsStart($soid, $name, $attr);
                return;
            }
        }

        $svgobj['clipmode'] = $clipmode;

        [$svgstyle, $prev_svgstyle, $tmx] = $this->resolveSVGTagStyle($soid, $attr, $xmldepth, $ctm);

        // process tags
        $svgobj['out'] .= $this->dispatchSVGTagStart($parser, $name, $attr, $soid, $tmx, $svgstyle, $prev_svgstyle);
    }

    /**
     * Returns true when an element is skipped because it is not the first direct
     * child of the enclosing <switch>, or is inside a skipped child.
     *
     * @param TSVGObj $svgobj SVG object.
     * @param int $xmldepth XML nesting depth of the element.
     */
    protected function isSVGSwitchChildSkipped(array &$svgobj, int $xmldepth): bool
    {
        if (isset($svgobj['switchstack']) && $svgobj['switchstack'] !== []) {
            $switchkey = \array_key_last($svgobj['switchstack']);
            $switchctx = $svgobj['switchstack'][$switchkey];
            $skipDepth = (int) $switchctx['skipdepth'];

            if ($skipDepth > 0 && $xmldepth > $skipDepth) {
                return true;
            }

            if ($xmldepth === ((int) $switchctx['depth'] + 1)) {
                if ($switchctx['selected']) {
                    $switchctx['skipdepth'] = $xmldepth;

                    $svgobj['switchstack'][$switchkey] = $switchctx;
                    return true;
                }

                $switchctx['selected'] = true;

                $svgobj['switchstack'][$switchkey] = $switchctx;
            }
        }

        return false;
    }

    /**
     * Record an element of a clipping path, to be replayed when the path is applied.
     * Container elements are not recorded: their children are.
     *
     * @param TSVGObj $svgobj SVG object.
     * @param string $name Element name.
     * @param TSVGAttributes $attr Element attributes.
     */
    protected function captureSVGClipChild(array &$svgobj, string $name, array $attr): void
    {
        // A container carries no geometry of its own, and replaying it would
        // open a graphics state that the replay has no closing tag for. Its
        // children are collected on their own anyway.
        if (\in_array($name, self::SVGCLIPCONTAINERTAGS, true)) {
            return;
        }

        $clipid = (string) $svgobj['clipid'];
        $clipKey = 'CP_' . (string) (\count($svgobj['clippaths'][$clipid] ?? []) + 1);
        $svgobj['clippaths'][$clipid][$clipKey] = [
            'name' => $name,
            'attr' => $attr,
            'tm' => $svgobj['cliptm'],
        ];
    }

    /**
     * Resolve the style of an element from its parent style, its presentation
     * attributes, the matching stylesheet rules and its style attribute, and its
     * transformation matrix.
     *
     * @param int $soid ID of the current SVG object.
     * @param TSVGAttributes $attr Element attributes, with the clip fill default and
     *        the style prefix applied.
     * @param int $xmldepth XML nesting depth of the element.
     * @param TTMatrix $ctm Current transformation matrix.
     *
     * @return array{0: TSVGStyle, 1: TSVGStyle, 2: TTMatrix} Element style, parent
     *         style and transformation matrix.
     *
     * @throws \Com\Tecnick\Pdf\Exception
     */
    protected function resolveSVGTagStyle(int $soid, array &$attr, int $xmldepth, array $ctm): array
    {
        // default style
        $svgstyle = self::DEFSVGSTYLE;
        if (isset($this->svgobjs[$soid]['styles'][0])) {
            $svgstyle = \array_merge(self::DEFSVGSTYLE, $this->svgobjs[$soid]['styles'][0]);
        }

        // Style of the enclosing element: the top of the stack, since only the
        // container tags ('svg', 'g' and the text tags) push their own style.
        // Every entry of the stack is a normalized style.
        $psid = (int) (\array_key_last($this->svgobjs[$soid]['styles']) ?? 0);
        $prev_svgstyle = $this->svgobjs[$soid]['styles'][$psid] ?? self::DEFSVGSTYLE;
        $attrval = [];

        if (
            $this->svgobjs[$soid]['clipmode']
            && !isset($attr['fill'])
            && (
                !isset($attr['style'])
                || AsciiPattern::matchFolded(
                    '/[;\"\t\n\x0B\f\r ]{1}fill[\t\n\x0B\f\r ]*:[\t\n\x0B\f\r ]*([^;\"]*)/s',
                    $attr['style'],
                    $attrval,
                ) !== 1
            )
        ) {
            // default fill attribute for clipping
            $attr['fill'] = 'none';
        }

        if (isset($attr['style']) && $attr['style'] !== '' && $attr['style'][0] !== ';') {
            // fix style for regular expression
            $attr['style'] = ';' . $attr['style'];
        }

        // Author declarations that apply to this element, least specific first:
        // the stylesheet rules, then the style attribute.
        $declblocks = $this->getSVGMatchedRules($soid, $xmldepth);
        if (isset($attr['style']) && $attr['style'] !== '') {
            $declblocks[] = $attr['style'];
        }

        // Class constants are read once: in a trait each read is a runtime lookup.
        $inhProps = \array_flip(self::SVGINHPROP);
        $declmaps = [];
        foreach ($declblocks as $block) {
            $declmaps[] = $this->getSVGDeclarationMap($block);
        }

        foreach ($prev_svgstyle as $key => $val) {
            if (isset($inhProps[$key])) {
                // inherit previous value
                $svgstyle[$key] = $val;
            }
            if (isset($attr[$key]) && $attr[$key] !== '') {
                // presentation attribute
                if ($attr[$key] === 'inherit') {
                    $svgstyle[$key] = $val;
                } else {
                    $svgstyle[$key] = $attr[$key];
                }
            }
            // A declaration outranks the presentation attribute for the same
            // property (SVG 1.1 section 6.4).
            $locked = false;
            foreach ($declmaps as $declmap) {
                // A property declared more than once in one block keeps the last
                // of its values, unless an earlier one is important.
                foreach ($declmap[$key] ?? [] as $raw) {
                    $decl = \trim($raw);
                    $important = AsciiPattern::matchFolded('/![\t\n\x0B\f\r ]*important$/', $decl) === 1;
                    if ($important) {
                        $decl = \trim((string) AsciiPattern::replaceFolded(
                            '/![\t\n\x0B\f\r ]*important$/',
                            static fn(): string => '',
                            $decl,
                        ));
                    }

                    if ($decl === '' || $locked && !$important) {
                        continue;
                    }

                    $svgstyle[$key] = $decl === 'inherit' ? $val : $decl;
                    $locked = $important;
                }
            }
        }

        $tmx = $ctm;
        if (isset($attr['transform']) && $attr['transform'] !== '') {
            $tmx = $this->graph->getCtmProduct($tmx, $this->getSVGTransformMatrix($attr['transform']));
        }

        $svgstyle['transfmatrix'] = $tmx;
        $this->normalizeSVGStyleArray($svgstyle);
        /** @var TSVGStyle $svgstyle */

        if ($prev_svgstyle['display'] === 'none') {
            // Nothing inside an element that is not rendered is rendered either,
            // whatever the elements of the subtree ask for.
            $svgstyle['display'] = 'none';
        }

        if ($svgstyle['opacity'] <= 0.0) {
            // A fully transparent element paints nothing, and neither does its
            // subtree: 'opacity' is not inherited, so it is carried down through
            // 'display' instead.
            $svgstyle['display'] = 'none';
        }

        $visibility = $svgstyle['visibility'];
        $display = $svgstyle['display'];
        $this->svgobjs[$soid]['textmode']['invisible'] =
            $visibility === 'hidden' || $visibility === 'collapse' || $display === 'none';

        return [$svgstyle, $prev_svgstyle, $tmx];
    }

    /**
     * Returns the values of each property declared in a declaration block, in the order
     * they are declared, indexed by the property name in lower case. A declaration starts
     * after a semicolon, a quote or a whitespace and ends at the next semicolon or quote.
     *
     * @param string $block Declaration block, prefixed with ';'.
     *
     * @return array<string, list<string>>
     */
    protected function getSVGDeclarationMap(string $block): array
    {
        $matches = [];
        if (
            \preg_match_all(
                '/[;\"\t\n\x0B\f\r ]([A-Za-z-]+)[\t\n\x0B\f\r ]*:[\t\n\x0B\f\r ]*([^;\"]*)/',
                $block,
                $matches,
                \PREG_SET_ORDER,
            ) < 1
        ) {
            return [];
        }

        $map = [];
        foreach ($matches as $match) {
            $map[\strtolower($match[1] ?? '')][] = $match[2] ?? '';
        }

        return $map;
    }

    /**
     * Returns the PDF code of the start tag of an element from the handler of its name.
     *
     * @param \XMLParser $parser The XML parser calling the handler.
     * @param string $name Element name.
     * @param TSVGAttributes $attr Element attributes.
     * @param int $soid ID of the current SVG object.
     * @param TTMatrix $tmx Transformation matrix of the element.
     * @param TSVGStyle $svgstyle Element style.
     * @param TSVGStyle $prev_svgstyle Parent style.
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Graph\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function dispatchSVGTagStart(
        \XMLParser $parser,
        string $name,
        array $attr,
        int $soid,
        array $tmx,
        array $svgstyle,
        array $prev_svgstyle,
    ): string {
        return match ($name) {
            'defs' => $this->setSVGDefsMode($soid, true),
            'clipPath' => $this->parseSVGTagSTARTclipPath($soid, $tmx, $attr),
            'svg' => $this->parseSVGTagSTARTsvg($parser, $soid, $attr, $svgstyle, $prev_svgstyle),
            'g' => $this->parseSVGTagSTARTg($parser, $soid, $attr, $svgstyle, $prev_svgstyle),
            'linearGradient' => $this->parseSVGTagSTARTlinearGradient($soid, $attr),
            'radialGradient' => $this->parseSVGTagSTARTradialGradient($soid, $attr),
            'stop' => $this->parseSVGTagSTARTstop($soid, $attr, $svgstyle),
            'path' => $this->parseSVGTagSTARTpath($parser, $soid, $attr, $svgstyle, $prev_svgstyle),
            'rect' => $this->parseSVGTagSTARTrect($parser, $soid, $attr, $svgstyle, $prev_svgstyle),
            'circle' => $this->parseSVGTagSTARTcircle($parser, $soid, $attr, $svgstyle, $prev_svgstyle),
            'ellipse' => $this->parseSVGTagSTARTellipse($parser, $soid, $attr, $svgstyle, $prev_svgstyle),
            'line' => $this->parseSVGTagSTARTline($parser, $soid, $attr, $svgstyle, $prev_svgstyle),
            'polyline' => $this->parseSVGTagSTARTpolygon($parser, $soid, $attr, $svgstyle, $prev_svgstyle, true),
            'polygon' => $this->parseSVGTagSTARTpolygon($parser, $soid, $attr, $svgstyle, $prev_svgstyle),
            'image' => $this->parseSVGTagSTARTimage($parser, $soid, $attr, $svgstyle, $prev_svgstyle),
            'text' => $this->parseSVGTagSTARTtext($parser, $soid, $attr, $svgstyle, $prev_svgstyle),
            'tspan' => $this->parseSVGTagSTARTtext($parser, $soid, $attr, $svgstyle, $prev_svgstyle, true),
            'textPath' => $this->parseSVGTagSTARTtextPath($parser, $soid, $attr, $svgstyle, $prev_svgstyle),
            'use' => $this->parseSVGTagSTARTuse($parser, $soid, $attr),
            'symbol', 'marker', 'pattern', 'mask' => $this->registerSVGDefsContainer($soid, $name, $attr),
            'filter' => $this->parseSVGTagSTARTfilter($soid, $attr),
            'a' => $this->parseSVGTagSTARTa($soid, $attr),
            'switch' => '',
            default => '',
        };
    }

    /**
     * Return a reference to an existing SVG object entry.
     *
     * Callers must verify the key exists before invoking this helper.
     *
     * @param int $soid SVG object ID.
     *
     * @phpstan-return TSVGObj
     */
    protected function &getSVGObjRef(int $soid): array
    {
        \assert(
            isset($this->svgobjs[$soid]),
            'Existing SVG object key is required before requesting by-reference access.',
        );
        return $this->svgobjs[$soid];
    }

    /**
     * Parse the SVG Start tag 'svg'.
     *
     * @param \XMLParser $parser The XML parser.
     * @param int $soid ID of the current SVG object.
     * @param TSVGAttributes $attr SVG attributes.
     * @param TSVGStyle $svgstyle Current SVG style.
     * @param TSVGStyle $prev_svgstyle Previous SVG style.
     *
     * @return string
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Exception
     * @throws \Com\Tecnick\Pdf\Graph\Exception
     */
    protected function parseSVGTagSTARTsvg(
        \XMLParser $parser,
        int $soid,
        array $attr,
        array $svgstyle,
        array $prev_svgstyle,
    ): string {
        $svgobjs = &$this->svgobjs;
        if (!isset($svgobjs[$soid])) {
            return '';
        }
        $svgobj = &$this->getSVGObjRef($soid);

        $svgobj['tagdepth']++;
        if ($svgobj['tagdepth'] <= 1) {
            // root SVG
            return '';
        }
        // inner SVG
        $out = '';
        \array_push($svgobj['styles'], $svgstyle);
        $out .= $this->graph->getStartTransform();
        $svgX = isset($attr['x']) ? $this->svgUnitToUnit($attr['x'], $soid) : 0.0;
        $svgY = isset($attr['y']) ? $this->svgUnitToUnit($attr['y'], $soid) : 0.0;
        $svgW = isset($attr['width']) ? $this->svgUnitToUnit($attr['width'], $soid) : 0.0;
        $svgH = isset($attr['height']) ? $this->svgUnitToUnit($attr['height'], $soid) : 0.0;
        // Position the inner viewport. The translation of a transformation matrix
        // is expressed in SVG user units.
        $tmx = $this->graph->getCtmProduct($svgstyle['transfmatrix'], [
            1.0,
            0.0,
            0.0,
            1.0,
            $this->unitToSVGUnit($svgX, $soid),
            $this->unitToSVGUnit($svgY, $soid),
        ]);
        $out .= $this->getOutSVGTransformation($tmx, $soid);
        // set clipping for width and height
        $posx = 0;
        $posy = 0;
        // An omitted width or height is 100% of the enclosing viewport.
        $viewportWidth = $this->toUnit($svgobj['refunitval']['viewport']['width']);
        $viewportHeight = $this->toUnit($svgobj['refunitval']['viewport']['height']);
        $width = $svgW <= 0.0 ? $viewportWidth - $svgX : $svgW;
        $height = $svgH <= 0.0 ? $viewportHeight - $svgY : $svgH;
        // draw clipping rect
        $out .= $this->graph->getRawRect($posx, $posy, $width, $height, 'CNZ');
        // parse viewbox, calculate extra transformation matrix
        if (!isset($attr['viewBox']) || $attr['viewBox'] === '') {
            return $out
            . $this->parseSVGStyle($parser, $soid, $svgstyle, $prev_svgstyle, $posx, $posy, $width, $height);
        }
        // Parse "min-x min-y width height" on whitespace and commas, keeping
        // decimals and negative origins intact.
        $vbvals = \preg_split('/[\t\n\x0B\f\r ,]+/', \trim($attr['viewBox']), -1, \PREG_SPLIT_NO_EMPTY);
        if (!\is_array($vbvals) || !isset($vbvals[0], $vbvals[1], $vbvals[2], $vbvals[3])) {
            return $out
            . $this->parseSVGStyle($parser, $soid, $svgstyle, $prev_svgstyle, $posx, $posy, $width, $height);
        }
        $vbx = \floatval($vbvals[0]);
        $vby = \floatval($vbvals[1]);
        $vbw = \abs(\floatval($vbvals[2]));
        $vbh = \abs(\floatval($vbvals[3]));
        if ($vbw <= 0.0 || $vbh <= 0.0) {
            // Degenerate viewBox (zero or non-positive extent): render without
            // the viewBox transform.
            return $out
            . $this->parseSVGStyle($parser, $soid, $svgstyle, $prev_svgstyle, $posx, $posy, $width, $height);
        }
        // get aspect ratio
        $tmp = [];
        $aspectX = 'xMid';
        $aspectY = 'YMid';
        $fit = 'meet';
        if (isset($attr['preserveAspectRatio']) && $attr['preserveAspectRatio'] !== '') {
            if ($attr['preserveAspectRatio'] === 'none') {
                $fit = 'none';
            } else {
                \preg_match_all('/[a-zA-Z]+/', $attr['preserveAspectRatio'], $tmp);
                $tmp = $tmp[0] ?? [];
                $alignToken = $tmp[0] ?? null;
                $fitToken = $tmp[1] ?? null;
                if (
                    \count($tmp) === 2
                    && \is_string($alignToken)
                    && \strlen($alignToken) === 8
                    && \is_string($fitToken)
                    && \in_array($fitToken, ['meet', 'slice', 'none'], true)
                ) {
                    $aspectX = \substr($alignToken, 0, 4);
                    $aspectY = \substr($alignToken, 4, 4);
                    $fit = $fitToken;
                }
            }
        }
        // The viewBox is scaled to the resolved viewport, which falls back to the
        // enclosing one when the width or the height is omitted. The viewport is
        // a length in user units while the viewBox is in SVG user units, so the
        // viewport is converted before the ratio is taken.
        $wsr = $this->unitToSVGUnit($width, $soid) / $vbw;
        $hsr = $this->unitToSVGUnit($height, $soid) / $vbh;
        $asx = 0;
        $asy = 0;
        if ($fit === 'meet' && $hsr < $wsr || $fit === 'slice' && $hsr > $wsr) {
            if ($aspectX === 'xMax') {
                $asx = ($vbw * ($wsr / $hsr)) - $vbw;
            }
            if ($aspectX === 'xMid') {
                $asx = (($vbw * ($wsr / $hsr)) - $vbw) / 2;
            }
            $wsr = $hsr;
        } elseif ($fit === 'meet' && $hsr > $wsr || $fit === 'slice' && $hsr < $wsr) {
            if ($aspectY === 'YMax') {
                $asy = ($vbh * ($hsr / $wsr)) - $vbh;
            }
            if ($aspectY === 'YMid') {
                $asy = (($vbh * ($hsr / $wsr)) - $vbh) / 2;
            }
            $hsr = $wsr;
        }
        // The viewport translation is already in effect, so the viewBox transform
        // is emitted relative to it.
        $newtmx = [$wsr, 0.0, 0.0, $hsr, $wsr * ($asx - $vbx), $hsr * ($asy - $vby)];
        $out .= $this->getOutSVGTransformation($newtmx, $soid);
        $out .= $this->parseSVGStyle($parser, $soid, $svgstyle, $prev_svgstyle, $posx, $posy, $width, $height);

        return $out;
    }

    /**
     * Parse the SVG Start tag 'g'.
     *
     * @param \XMLParser $parser The XML parser.
     * @param int $soid ID of the current SVG object.
     * @param TSVGAttributes $attr SVG attributes.
     * @param TSVGStyle $svgstyle Current SVG style.
     * @param TSVGStyle $prev_svgstyle Previous SVG style.
     *
     * @return string
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Exception
     * @throws \Com\Tecnick\Pdf\Graph\Exception
     */
    protected function parseSVGTagSTARTg(
        \XMLParser $parser,
        int $soid,
        array $attr,
        array $svgstyle,
        array $prev_svgstyle,
    ): string {
        $svgobjs = &$this->svgobjs;
        if (!isset($svgobjs[$soid])) {
            return '';
        }
        $svgobj = &$this->getSVGObjRef($soid);

        $out = '';

        // A group opacity applies to the composited group, not to each child, so
        // the subtree is collected and painted as a single transparency group.
        // A mask or pattern replay moves each child out of the output buffer as
        // soon as it is emitted, so there the subtree cannot be sliced out of it
        // and the opacity is left on the children instead.
        $alpha = $this->normalizeSVGAlphaValue($svgstyle['opacity']);
        $isolate = $this->isTransparencyAllowed() && $alpha > 0.0 && $alpha < 1.0 && (int) $svgobj['patternmode'] === 0;
        if ($isolate) {
            $svgstyle['opacity'] = 1.0;
        }

        \array_push($svgobj['styles'], $svgstyle);

        if ($isolate) {
            $svgobj['groupstack'][] = [
                'offset' => \strlen($svgobj['out']),
                'alpha' => $alpha,
                'blend' => $this->normalizeSVGBlendMode($svgstyle['mix-blend-mode']),
                'styledepth' => \count($svgobj['styles']),
            ];
        }

        $out .= $this->graph->getStartTransform();
        $posx = isset($attr['x']) ? $this->svgUnitToUnit($attr['x'], $soid) : 0.0;
        $posy = isset($attr['y']) ? $this->svgUnitToUnit($attr['y'], $soid) : 0.0;
        $width = 1.0; // isset($attr['width']) ? $this->svgUnitToUnit($attr['width'], $soid) : 1.0;
        $height = 1.0; // isset($attr['height']) ? $this->svgUnitToUnit($attr['height'], $soid) : 1.0;
        $tmx = $this->graph->getCtmProduct($svgstyle['transfmatrix'], [$width, 0.0, 0.0, $height, $posx, $posy]);
        $out .= $this->getOutSVGTransformation($tmx, $soid);
        $out .= $this->parseSVGStyle($parser, $soid, $svgstyle, $prev_svgstyle, $posx, $posy, $width, $height);

        return $out;
    }

    /**
     * Parse the SVG Start tag 'filter'.
     *
     * Filters are not rendered. A filter="url(#f)" reference on a shape is
     * ignored and the shape is drawn without the filter effect.
     *
     * @param int $soid ID of the current SVG object.
     * @param TSVGAttributes $attr SVG attributes.
     *
     * @return string Empty string.
     *
     * @SuppressWarnings("PHPMD.UnusedFormalParameter")
     */
    protected function parseSVGTagSTARTfilter(int $soid, array $attr): string
    {
        // Enter defs-mode so the fe* children captured by SVGCHARDATASKIPTAGS are
        // discarded, and register a placeholder in defs for filter="url(#id)".
        return $this->registerSVGDefsContainer($soid, 'filter', $attr);
    }

    /**
     * Parse the SVG Start tag 'a' (hyperlink).
     *
     * Records the link URL and bounding origin.  Child elements are rendered
     * normally; the annotation is emitted on the matching </a> end tag.
     * The bounding box of arbitrary child shapes is not tracked: the URI
     * annotation is emitted at the current cursor position with a placeholder
     * size on </a>.
     *
     * @param int $soid ID of the current SVG object.
     * @param TSVGAttributes $attr SVG attributes.
     *
     * @return string
     *
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     *
     * @SuppressWarnings("PHPMD.UnusedFormalParameter")
     */
    protected function parseSVGTagSTARTa(int $soid, array $attr): string
    {
        if (!isset($this->svgobjs[$soid])) {
            return '';
        }

        $href = $attr['xlink:href'] ?? $attr['href'] ?? '';
        if ($href === '') {
            return '';
        }

        $this->svgobjs[$soid]['textmode']['linkhref'] = $href;

        $this->svgobjs[$soid]['textmode']['linkx'] = $this->svgobjs[$soid]['x'];

        $this->svgobjs[$soid]['textmode']['linky'] = $this->svgobjs[$soid]['y'];
        return '';
    }

    /**
     * Parse the SVG End tag 'a'.
     *
     * @param int $soid ID of the current SVG object.
     *
     * @return string
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     *
     * @SuppressWarnings("PHPMD.UnusedFormalParameter")
     */
    protected function parseSVGTagENDa(int $soid): string
    {
        $svgobjs = &$this->svgobjs;
        if (!isset($svgobjs[$soid])) {
            return '';
        }
        $svgobj = &$this->getSVGObjRef($soid);

        $href = $svgobj['textmode']['linkhref'] ?? '';
        if ($href === '') {
            return '';
        }

        $startX = $svgobj['textmode']['linkx'] ?? $svgobj['x'];
        $startY = $svgobj['textmode']['linky'] ?? $svgobj['y'];
        $endX = $svgobj['x'];
        $endY = $svgobj['y'];

        $deltaX = \abs($endX - $startX);
        $deltaY = \abs($endY - $startY);
        $font = $this->font->getCurrentFont();
        $fontHeight = $this->toUnit($font['size']);
        if ($fontHeight <= 0.0) {
            $fontHeight = 1.0;
        }

        if ($svgobj['textmode']['vertical'] ?? false) {
            $width = \max($deltaX, $this->getStringWidth('M'));
            $height = \max($deltaY, $fontHeight);
        } else {
            $width = \max($deltaX, $this->getStringWidth(' '));
            $height = \max($deltaY, $fontHeight);
        }

        $posx = \min($startX, $endX);
        $posy = \min($startY, $endY);
        /** @var int|string|null $lnkid */
        $lnkid = $this->setLink($posx, $posy, $width, $height, $href);
        if (\is_int($lnkid)) {
            $this->page->addAnnotRef($lnkid, $this->page->getPageID());
        }

        $this->svgobjs[$soid]['textmode']['linkhref'] = '';

        $this->svgobjs[$soid]['textmode']['linkx'] = $svgobj['x'];

        $this->svgobjs[$soid]['textmode']['linky'] = $svgobj['y'];
        return '';
    }
}
