<?php

declare(strict_types=1);

/**
 * ClipMask.php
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
 * Com\Tecnick\Pdf\SVG\ClipMask
 *
 * SVG clip paths, clip functions and masks.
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
 * @phpstan-import-type TSVGAttribChild from \Com\Tecnick\Pdf\SVG
 * @phpstan-import-type TSVGAttribs from \Com\Tecnick\Pdf\SVG
 */
trait ClipMask
{
    /**
     * Apply an SVG mask="url(#id)" as a PDF SMask ExtGState.
     *
     * Renders the mask child content to a stream emitted as a Form XObject with
     * a DeviceGray transparency group, referenced by an SMask dict, which is in
     * turn referenced by an ExtGState. Returns the command activating that
     * ExtGState.
     *
     * @param int $soid SVG object ID.
     * @param TSVGStyle $svgstyle Current SVG style.
     *
     * @return string Raw PDF command or empty string.
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Graph\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function parseSVGStyleMask(int $soid, array $svgstyle): string
    {
        if (!$this->isTransparencyAllowed()) {
            return '';
        }

        $svgobjs = &$this->svgobjs;
        if (!\array_key_exists($soid, $svgobjs)) {
            return '';
        }
        $svgobj = &$this->getSVGObjRef($soid);

        if ((int) $svgobj['patternmode'] > 0) {
            return '';
        }

        $maskRef = $svgstyle['mask'];
        if ($maskRef === 'none' || $maskRef === '') {
            return '';
        }

        $regs = [];
        if (AsciiPattern::matchFolded('/url\([\t\n\x0B\f\r ]*#([^)]+)[\t\n\x0B\f\r ]*\)/', $maskRef, $regs) !== 1) {
            return '';
        }

        $maskId = \trim($regs[1] ?? '');
        if ($maskId === '') {
            return '';
        }

        $maskDef = $svgobj['defs'][$maskId] ?? null;
        if ($maskDef === null) {
            return '';
        }

        if ($maskDef['name'] !== 'mask') {
            return '';
        }

        $maskKey = 'MSK_' . \strtoupper(\substr(\md5($maskId), 0, 16));

        if (!isset($this->svgmasks[$maskKey])) {
            $pheight = $svgobj['refunitval']['page']['height'];
            $pwidth = $svgobj['refunitval']['page']['width'];

            $maskParser = \xml_parser_create('UTF-8');
            $stream = '';
            $svgobj['patternmode']++;
            $xmldepth = $svgobj['xmldepth'];
            $selchain = $svgobj['selchain'];
            try {
                if (isset($maskDef['child']) && $maskDef['child'] !== []) {
                    $maskChildren = $maskDef['child'];
                    foreach ($maskChildren as $child) {
                        /** @var mixed $child */
                        if (!\is_array($child)) {
                            continue;
                        }

                        if (
                            !isset($child['name'], $child['attr'])
                            || !\is_string($child['name'])
                            || !\is_array($child['attr'])
                        ) {
                            continue;
                        }

                        /** @var TSVGAttribChild $child */

                        $prevOut = $svgobj['out'];
                        $prevLen = \strlen($prevOut);
                        $this->replaySVGDefsChild($maskParser, $soid, $child);

                        $currOut = $svgobj['out'];
                        $currLen = \strlen($currOut);
                        if ($currLen > $prevLen) {
                            $stream .= \substr($currOut, $prevLen);
                            $svgobj['out'] = $prevOut;
                        }
                    }
                }
            } finally {
                $svgobj['patternmode'] = \max(0, $svgobj['patternmode'] - 1);
                $svgobj['xmldepth'] = $xmldepth;
                $svgobj['selchain'] = $selchain;
                unset($maskParser);
            }

            $this->svgmasks[$maskKey] = [
                'id' => $maskKey,
                'stream' => $stream,
                'bbox' => [0.0, 0.0, $pwidth, $pheight],
                'gs_n' => 0,
            ];
        }
        return '/' . $maskKey . ' gs' . "\n";
    }

    /**
     * Parse the SVG clip style.
     *
     * @param TSVGStyle $svgstyle SVG style.
     * @param float $posx X position in user units.
     * @param float $posy Y position in user units.
     * @param float $width Width in user units.
     * @param float $height Height in user units.
     *
     * @return string the Raw PDF command to set the stroke.
     *
     * @throws \Com\Tecnick\Pdf\Exception
     */
    protected function parseSVGStyleClip(
        array &$svgstyle,
        float $posx,
        float $posy,
        float $width,
        float $height,
    ): string {
        $regs = [];
        if (
            AsciiPattern::matchFolded(
                '/rect\(([a-z0-9\-\.]*)[\t\n\x0B\f\r ]*([a-z0-9\-\.]*)[\t\n\x0B\f\r ]*([a-z0-9\-\.]*)[\t\n\x0B\f\r ]*([a-z0-9\-\.]*)\)/s',
                $svgstyle['clip'],
                $regs,
            ) !== 1
        ) {
            return '';
        }

        $regTop = $regs[1] ?? '';
        $regRight = $regs[2] ?? '';
        $regBottom = $regs[3] ?? '';
        $regLeft = $regs[4] ?? '';

        $top = $this->toUnit($regTop !== '' ? $this->svgUnitToPoints($regTop) : 0.0);
        $right = $this->toUnit($regRight !== '' ? $this->svgUnitToPoints($regRight) : 0.0);
        $bottom = $this->toUnit($regBottom !== '' ? $this->svgUnitToPoints($regBottom) : 0.0);
        $left = $this->toUnit($regLeft !== '' ? $this->svgUnitToPoints($regLeft) : 0.0);

        $clx = $posx + $left;
        $cly = $posy + $top;
        $clw = $width - $left - $right;
        $clh = $height - $top - $bottom;
        $eoclip = $svgstyle['clip-rule'] === 'evenodd';

        return $this->graph->getClippingRect($clx, $cly, $clw, $clh, $eoclip);
    }

    /**
     * Resolve and invoke supported clip/path functions with strict argument checks.
     *
     * @param string $clip_fnc Function name.
     * @param array<mixed> $clip_par Function parameters.
     *
     * @return string
     */
    protected function applySVGClipFunction(string $clip_fnc, array $clip_par): string
    {
        return match ($clip_fnc) {
            'getSVGPath' => isset($clip_par[0], $clip_par[1], $clip_par[2])
                && \is_int($clip_par[0])
                && \is_string($clip_par[1])
                && \is_string($clip_par[2])
                    ? $this->getSVGPath($clip_par[0], $clip_par[1], $clip_par[2])
                    : '',
            'getRoundedRect' => isset(
                $clip_par[0],
                $clip_par[1],
                $clip_par[2],
                $clip_par[3],
                $clip_par[4],
                $clip_par[5],
                $clip_par[6],
                $clip_par[7],
            )
                && (\is_int($clip_par[0]) || \is_float($clip_par[0]))
                && (\is_int($clip_par[1]) || \is_float($clip_par[1]))
                && (\is_int($clip_par[2]) || \is_float($clip_par[2]))
                && (\is_int($clip_par[3]) || \is_float($clip_par[3]))
                && (\is_int($clip_par[4]) || \is_float($clip_par[4]))
                && (\is_int($clip_par[5]) || \is_float($clip_par[5]))
                && \is_string($clip_par[6])
                && \is_string($clip_par[7])
                    ? $this->graph->getRoundedRect(
                        (float) $clip_par[0],
                        (float) $clip_par[1],
                        (float) $clip_par[2],
                        (float) $clip_par[3],
                        (float) $clip_par[4],
                        (float) $clip_par[5],
                        $clip_par[6],
                        $clip_par[7],
                    )
                    : '',
            'getCircle' => isset($clip_par[0], $clip_par[1], $clip_par[2], $clip_par[3], $clip_par[4], $clip_par[5])
                && (\is_int($clip_par[0]) || \is_float($clip_par[0]))
                && (\is_int($clip_par[1]) || \is_float($clip_par[1]))
                && (\is_int($clip_par[2]) || \is_float($clip_par[2]))
                && (\is_int($clip_par[3]) || \is_float($clip_par[3]))
                && (\is_int($clip_par[4]) || \is_float($clip_par[4]))
                && \is_string($clip_par[5])
                    ? $this->graph->getCircle(
                        (float) $clip_par[0],
                        (float) $clip_par[1],
                        (float) $clip_par[2],
                        (float) $clip_par[3],
                        (float) $clip_par[4],
                        $clip_par[5],
                    )
                    : '',
            'getEllipse' => isset(
                $clip_par[0],
                $clip_par[1],
                $clip_par[2],
                $clip_par[3],
                $clip_par[4],
                $clip_par[5],
                $clip_par[6],
                $clip_par[7],
            )
                && (\is_int($clip_par[0]) || \is_float($clip_par[0]))
                && (\is_int($clip_par[1]) || \is_float($clip_par[1]))
                && (\is_int($clip_par[2]) || \is_float($clip_par[2]))
                && (\is_int($clip_par[3]) || \is_float($clip_par[3]))
                && (\is_int($clip_par[4]) || \is_float($clip_par[4]))
                && (\is_int($clip_par[5]) || \is_float($clip_par[5]))
                && (\is_int($clip_par[6]) || \is_float($clip_par[6]))
                && \is_string($clip_par[7])
                    ? $this->graph->getEllipse(
                        (float) $clip_par[0],
                        (float) $clip_par[1],
                        (float) $clip_par[2],
                        (float) $clip_par[3],
                        (float) $clip_par[4],
                        (float) $clip_par[5],
                        (float) $clip_par[6],
                        $clip_par[7],
                    )
                    : '',
            'getLine' => isset($clip_par[0], $clip_par[1], $clip_par[2], $clip_par[3])
                && (\is_int($clip_par[0]) || \is_float($clip_par[0]))
                && (\is_int($clip_par[1]) || \is_float($clip_par[1]))
                && (\is_int($clip_par[2]) || \is_float($clip_par[2]))
                && (\is_int($clip_par[3]) || \is_float($clip_par[3]))
                    ? $this->graph->getLine(
                        (float) $clip_par[0],
                        (float) $clip_par[1],
                        (float) $clip_par[2],
                        (float) $clip_par[3],
                    )
                    : '',
            'getPolygon' => isset($clip_par[0], $clip_par[1]) && \is_array($clip_par[0]) && \is_string($clip_par[1])
                ? $this->graph->getPolygon(\array_map('floatval', $clip_par[0]), $clip_par[1])
                : '',
            'getClippingRect' => isset($clip_par[0], $clip_par[1], $clip_par[2], $clip_par[3])
                && (\is_int($clip_par[0]) || \is_float($clip_par[0]))
                && (\is_int($clip_par[1]) || \is_float($clip_par[1]))
                && (\is_int($clip_par[2]) || \is_float($clip_par[2]))
                && (\is_int($clip_par[3]) || \is_float($clip_par[3]))
                    ? $this->graph->getClippingRect(
                        (float) $clip_par[0],
                        (float) $clip_par[1],
                        (float) $clip_par[2],
                        (float) $clip_par[3],
                        $this->normalizeSVGBoolLike($clip_par[4] ?? false),
                    )
                    : '',
            default => '',
        };
    }

    /**
     * Return the clipPath id referenced by a clip-path style value.
     *
     * Only the url(#id) form is resolved; 'none', an empty value and the CSS
     * basic shapes yield no reference.
     *
     * @param string $value Value of the clip-path style property.
     */
    protected function getSVGClipPathRef(string $value): string
    {
        $match = [];
        if (
            AsciiPattern::matchFolded(
                '/^url\([\t\n\x0B\f\r ]*[\'"]?#([^\t\n\x0B\f\r \'")]+)[\'"]?[\t\n\x0B\f\r ]*\)$/',
                \trim($value),
                $match,
            ) !== 1
        ) {
            return '';
        }

        return $match[1] ?? '';
    }

    /**
     * Parse the SVG style clip-path.
     *
     * Replays the clipPath children as clipping geometry and returns the emitted
     * commands, so that the caller can place them inside its own graphics state.
     *
     * @param \XMLParser $parser The XML parser.
     * @param int $soid SVG object ID.
     * @param array<string, TSVGAttribs> $clippaths Children of the referenced clipPath.
     *
     * @return string the Raw PDF clipping commands.
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Graph\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function parseSVGStyleClipPath(\XMLParser $parser, int $soid, array $clippaths = []): string
    {
        if ($clippaths === [] || !isset($this->svgobjs[$soid])) {
            return '';
        }

        $svgobj = &$this->getSVGObjRef($soid);

        // The replay writes through the object output buffer: take the emitted
        // fragment out of it and restore the buffer for the caller.
        $before = $svgobj['out'];
        $clipmode = $svgobj['clipmode'];
        $clipid = $svgobj['clipid'];
        // The replay goes through the tag handlers, which track the XML nesting
        // depth and the sibling chain of the selectors: the replayed elements are
        // not siblings of the elements that follow, so the state is restored.
        $xmldepth = $svgobj['xmldepth'];
        $selchain = $svgobj['selchain'];
        // A replayed element that pushes its own style, or a group, has no
        // closing tag to pop it either.
        $styles = $svgobj['styles'];
        $groupstack = $svgobj['groupstack'];
        $tagdepth = $svgobj['tagdepth'];
        // The emitted region undoes its own transformation, so the matrices the
        // replay registers are dropped with a block of their own rather than
        // left on the transformation stack of the graph object.
        $ctmid = $this->graph->getTransformIndex();
        $this->graph->getStartTransform();

        // The clipping region of a clipPath is the union of its children, which
        // is a single path with one clipping operator. Only a shape contributes
        // geometry to it, and only a shape emits nothing besides that geometry.
        $fragments = [];
        foreach ($clippaths as $cp) {
            if (!\in_array($cp['name'], self::SVGCLIPSHAPETAGS, true)) {
                continue;
            }

            // The handler leaves the object in capture mode, which would file the
            // next shape back into the clip paths instead of emitting it.
            $svgobj['clipmode'] = false;
            $fraglen = \strlen($svgobj['out']);
            $this->handleSVGTagStart($parser, $cp['name'], $cp['attr'], $soid, true, $cp['tm'] ?? self::TMXID);
            $fragments[] = \substr($svgobj['out'], $fraglen);
        }

        while ($this->graph->getTransformIndex() > $ctmid) {
            $this->graph->getStopTransform();
        }

        $out = $this->getMergedSVGClipPath($fragments);
        if ($out === '') {
            // Shapes that carry different transforms cannot be merged, because no
            // transformation may stand between the segments of one path: the
            // region falls back to the first shape that stands on its own.
            foreach ($fragments as $fragment) {
                $out = $this->getMergedSVGClipPath([$fragment]);
                if ($out !== '') {
                    $this->addWarning('SVG: a clipPath whose shapes carry different transforms'
                    . ' is clipped by the first of them');
                    break;
                }
            }
        }

        if ($out === '') {
            // Neither a shape nor a region: the element is left unclipped.
            $this->addWarning('SVG: a clipPath that holds no usable shape does not clip');
        }

        $svgobj['out'] = $before;
        $svgobj['clipmode'] = $clipmode;
        $svgobj['clipid'] = $clipid;
        $svgobj['xmldepth'] = $xmldepth;
        $svgobj['selchain'] = $selchain;
        $svgobj['styles'] = $styles;
        $svgobj['groupstack'] = $groupstack;
        $svgobj['tagdepth'] = $tagdepth;

        return $out;
    }

    /**
     * Merge the clipping fragments of the children of a clipPath into a single
     * path, so that the clipping region is their union.
     *
     * Each fragment is one transformation, the geometry, and one clipping
     * operator. No transformation may stand between the segments of a path, so
     * the merge is possible only when every fragment carries the same one, and
     * the same clipping rule.
     *
     * @param array<int, string> $fragments Clipping fragments of the children.
     *
     * @return string Merged fragment, or an empty string when they do not merge.
     */
    protected function getMergedSVGClipPath(array $fragments): string
    {
        if ($fragments === []) {
            return '';
        }

        $ctm = '';
        $operator = '';
        $geometry = '';
        foreach ($fragments as $fragment) {
            $lines = \explode("\n", \trim($fragment));
            if (\trim($fragment) === '') {
                // A shape with no geometry contributes nothing to the region.
                continue;
            }

            if (\count($lines) < 3) {
                return '';
            }

            $head = \array_shift($lines);
            $tail = \array_pop($lines);
            if (!\str_ends_with($head, ' cm') || !\in_array($tail, ['W n', 'W* n'], true)) {
                return '';
            }

            if ($ctm === '') {
                $ctm = $head;
                $operator = $tail;
            }

            if ($head !== $ctm || $tail !== $operator) {
                return '';
            }

            $geometry .= \implode("\n", $lines) . "\n";
        }

        if ($geometry === '') {
            return '';
        }

        // The clipping region belongs to the graphics state and outlives the
        // transformation that built it, which is undone rather than closed: a
        // closing tag would discard the region along with it.
        return $ctm . "\n" . $geometry . $operator . "\n" . $this->getInverseSVGCtmCmd($ctm);
    }

    /**
     * Return the command that undoes a transformation command.
     *
     * @param string $cmd Transformation command, as emitted by the graph object.
     *
     * @return string Command of the inverse matrix, empty when there is nothing
     *                to undo or the matrix cannot be inverted.
     */
    protected function getInverseSVGCtmCmd(string $cmd): string
    {
        $match = [];
        $count = \preg_match_all('/-?[0-9]+\.[0-9]+/', $cmd, $match);
        if ($count !== 6) {
            return '';
        }

        $values = $match[0] ?? [];
        $tma = \floatval($values[0] ?? 1.0);
        $tmb = \floatval($values[1] ?? 0.0);
        $tmc = \floatval($values[2] ?? 0.0);
        $tmd = \floatval($values[3] ?? 1.0);
        $tme = \floatval($values[4] ?? 0.0);
        $tmf = \floatval($values[5] ?? 0.0);

        if ([$tma, $tmb, $tmc, $tmd, $tme, $tmf] === self::TMXID) {
            return '';
        }

        $det = ($tma * $tmd) - ($tmb * $tmc);
        if (\abs($det) <= self::SVGMINFLOATDIFF) {
            return '';
        }

        return \sprintf(
            '%F %F %F %F %F %F cm' . "\n",
            $tmd / $det,
            -$tmb / $det,
            -$tmc / $det,
            $tma / $det,
            (($tmc * $tmf) - ($tmd * $tme)) / $det,
            (($tmb * $tme) - ($tma * $tmf)) / $det,
        );
    }

    /**
     * Parse the SVG End tag 'clipPath'.
     *
     * @param int $soid ID of the current SVG object.
     *
     * @return string
     */
    protected function parseSVGTagENDclipPath(int $soid): string
    {
        if (!isset($this->svgobjs[$soid])) {
            return '';
        }

        $this->svgobjs[$soid]['clipmode'] = false;
        $this->svgobjs[$soid]['clipid'] = '';
        return '';
    }

    /**
     * Parse the SVG Start tag 'clipPath'.
     *
     * @param int $soid ID of the current SVG object.
     * @param array<float> $tmx Current transformation matrix (optional).
     * @param TSVGAttributes $attr SVG attributes (optional).
     *
     * @return string
     */
    protected function parseSVGTagSTARTclipPath(int $soid, array $tmx = [], array $attr = []): string
    {
        $svgobjs = &$this->svgobjs;
        if (!isset($svgobjs[$soid])) {
            return '';
        }
        $svgobj = &$this->getSVGObjRef($soid);
        if ($svgobj['textmode']['invisible']) {
            return '';
        }

        // An id-less clipPath cannot be referenced, but it still needs a bucket
        // so that its children are collected instead of painted.
        $clipid = isset($attr['id']) && $attr['id'] !== ''
            ? $attr['id']
            : 'CP_' . (string) (\count($svgobj['clippaths']) + 1);

        $svgobj['clipid'] = $clipid;
        $svgobj['clippaths'][$clipid] ??= [];
        $svgobj['clipmode'] = true;
        $svgobj['cliptm'] = $tmx === [] ? self::TMXID : $tmx;
        return '';
    }
}
