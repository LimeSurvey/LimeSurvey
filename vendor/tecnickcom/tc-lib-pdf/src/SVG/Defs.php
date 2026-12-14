<?php

declare(strict_types=1);

/**
 * Defs.php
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

/**
 * Com\Tecnick\Pdf\SVG\Defs
 *
 * SVG defs capture, defs containers and use expansion.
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
 * @phpstan-import-type TSVGAttribs from \Com\Tecnick\Pdf\SVG
 */
trait Defs
{
    /**
     * Record the start of an element captured inside a defs block.
     *
     * An element with an id becomes an entry of its own, so that a reference can
     * reach it. It is also recorded in every entry that encloses it, because the
     * child list of an entry is the flat replay of its whole subtree. The
     * character data collected since the previous record is recorded before it.
     *
     * @param int $soid ID of the current SVG object.
     * @param string $name Element name.
     * @param TSVGAttributes $attr Element attributes.
     */
    protected function captureSVGDefsStart(int $soid, string $name, array $attr): void
    {
        $svgobj = &$this->getSVGObjRef($soid);
        $elemid = $attr['id'] ?? '';
        $chars = $svgobj['text'];
        $svgobj['text'] = '';

        $records = [];
        foreach ($svgobj['defsopen'] as $ownerid) {
            $entry = $svgobj['defs'][$ownerid] ?? null;
            if (!\is_array($entry)) {
                continue;
            }

            $children = $entry['child'] ?? [];
            if ($chars !== '') {
                $children['DF_' . (\count($children) + 1)] = [
                    'name' => self::SVGDEFSTEXTNODE,
                    'attr' => ['content' => $chars],
                ];
            }

            $key = $elemid === '' ? 'DF_' . (\count($children) + 1) : $elemid;
            $childattr = $attr;
            $childattr['id'] = $key;
            $children[$key] = [
                'name' => $name,
                'attr' => $childattr,
            ];
            $entry['child'] = $children;
            $svgobj['defs'][$ownerid] = $entry;
            $records[$ownerid] = $key;
        }

        if ($elemid !== '') {
            $svgobj['defs'][$elemid] = [
                'name' => $name,
                'attr' => $attr,
            ];
            $svgobj['defsopen'][] = $elemid;
        }

        $svgobj['defsstack'][] = [
            'name' => $name,
            'open' => $elemid,
            'close' => $elemid,
            'records' => $records,
        ];
    }

    /**
     * Record the end of an element captured inside a defs block.
     *
     * The closing tag is recorded next to every start it matches, so that each
     * replay of the subtree closes what it opens. It carries the character data
     * collected since the previous record.
     *
     * @param int $soid ID of the current SVG object.
     * @param string $name Element name.
     */
    protected function captureSVGDefsEnd(int $soid, string $name): void
    {
        $svgobj = &$this->getSVGObjRef($soid);
        $chars = $svgobj['text'];
        $svgobj['text'] = '';

        $stack = $svgobj['defsstack'];
        $frame = \end($stack);
        if (!\is_array($frame) || $frame['name'] !== $name) {
            return;
        }

        \array_pop($svgobj['defsstack']);

        if (isset($frame['owners'])) {
            $svgobj['defsopen'] = $frame['owners'];
            return;
        }

        $sentinel = [
            'name' => $name,
            'attr' => [
                'closing_tag' => true,
                'content' => $chars,
            ],
        ];

        foreach ($frame['records'] as $ownerid => $key) {
            if (!isset($svgobj['defs'][$ownerid])) {
                continue;
            }

            $svgobj['defs'][$ownerid]['child'][$key . '_CLOSE'] = $sentinel;
        }

        if ($frame['close'] !== '' && isset($svgobj['defs'][$frame['close']])) {
            $svgobj['defs'][$frame['close']]['child'][$frame['close'] . '_CLOSE'] = $sentinel;
        }

        if ($frame['open'] === '') {
            return;
        }

        $openkey = \array_search($frame['open'], $svgobj['defsopen'], true);
        if ($openkey !== false) {
            unset($svgobj['defsopen'][$openkey]);
            $svgobj['defsopen'] = \array_values($svgobj['defsopen']);
        }
    }

    /**
     * Open the capture scope of an element registered by a dedicated handler.
     *
     * The elements captured inside it belong to the element alone, not to the
     * entries that enclose it. The enclosing owners are restored by its end tag.
     *
     * @param int $soid ID of the current SVG object.
     * @param string $name Element name.
     * @param string $elemid Element id, or an empty string.
     */
    protected function pushSVGDefsScope(int $soid, string $name, string $elemid): void
    {
        $svgobj = &$this->getSVGObjRef($soid);
        $svgobj['defsstack'][] = [
            'name' => $name,
            'open' => '',
            'close' => '',
            'records' => [],
            'owners' => $svgobj['defsopen'],
        ];
        $svgobj['defsopen'] = $elemid === '' ? [] : [$elemid];
    }

    /**
     * Enter or leave one level of defs capture mode.
     *
     * The mode stays enabled until the outermost capturing container is closed.
     *
     * @param int $soid ID of the current SVG object.
     * @param bool $enabled Whether a level is entered (true) or left (false).
     *
     * @return string
     */
    protected function setSVGDefsMode(int $soid, bool $enabled): string
    {
        if (!isset($this->svgobjs[$soid])) {
            return '';
        }

        $svgobj = &$this->getSVGObjRef($soid);
        $svgobj['defsdepth'] = $enabled ? $svgobj['defsdepth'] + 1 : \max(0, $svgobj['defsdepth'] - 1);
        $svgobj['defsmode'] = $svgobj['defsdepth'] > 0;
        // Character data collected outside of a captured element is not drawn.
        $svgobj['text'] = '';
        if (!$svgobj['defsmode']) {
            // A subtree left open by a malformed defs block does not carry over.
            $svgobj['defsopen'] = [];
            $svgobj['defsstack'] = [];
        }

        return '';
    }

    /**
     * Register a defs-backed container and enable defs capture mode.
     *
     * @param int $soid ID of the current SVG object.
     * @param string $name SVG tag name.
     * @param TSVGAttributes $attr SVG attributes.
     *
     * @return string
     */
    protected function registerSVGDefsContainer(int $soid, string $name, array $attr): string
    {
        if (!isset($this->svgobjs[$soid])) {
            return '';
        }

        $svgobj = &$this->getSVGObjRef($soid);
        if (isset($attr['id'])) {
            $svgobj['defs'][$attr['id']] = [
                'name' => $name,
                'attr' => $attr,
                'child' => [],
            ];
        }

        if (!$svgobj['defsmode']) {
            // Inside defs mode the start tag handler has already opened the scope.
            $this->pushSVGDefsScope($soid, $name, $attr['id'] ?? '');
        }

        return $this->setSVGDefsMode($soid, true);
    }

    /**
     * Normalize a potentially malformed SVG node name to a safe string.
     */
    protected function normalizeSVGNodeName(mixed $name): string
    {
        return \is_string($name) ? $name : '';
    }

    /**
     * Parse the SVG Start tag 'use'.
     *
     * @param \XMLParser $parser The XML parser calling the handler.
     * @param int $soid ID of the current SVG object.
     * @phpstan-param TSVGAttributes $attr
     *
     * @return string
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Graph\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function parseSVGTagSTARTuse(\XMLParser $parser, int $soid, array $attr): string
    {
        // SVG 2 uses plain 'href'; fall back from xlink:href for compatibility.
        $href = $attr['xlink:href'] ?? $attr['href'] ?? '';
        if ($href === '') {
            return '';
        }

        if (!isset($this->svgobjs[$soid])) {
            return '';
        }

        $svgdefid = \substr($href, 1);
        if (!isset($this->svgobjs[$soid]['defs'][$svgdefid])) {
            return '';
        }
        $svgobj = &$this->getSVGObjRef($soid);
        $defs = $svgobj['defs'];
        $use = $defs[$svgdefid] ?? null;
        if (!\is_array($use)) {
            return '';
        }

        // Cycle and depth guard: a target already being expanded, or a chain
        // deeper than SVGMAXUSEDEPTH, is refused.
        if (isset($svgobj['usechain'][$svgdefid]) || \count($svgobj['usechain']) >= self::SVGMAXUSEDEPTH) {
            return '';
        }
        $this->svgobjs[$soid]['usechain'][$svgdefid] = true;

        // The replayed target goes through the tag handlers, which track the XML
        // nesting depth and the sibling chain of the selectors: the target is not
        // a sibling of the elements that follow the <use>, and it may have no
        // closing tag, so the state is restored.
        $xmldepth = $svgobj['xmldepth'];
        $selchain = $svgobj['selchain'];

        try {
            return $this->expandSVGUse($parser, $soid, $attr, $use);
        } finally {
            unset($this->svgobjs[$soid]['usechain'][$svgdefid]);
            $this->svgobjs[$soid]['xmldepth'] = $xmldepth;
            $this->svgobjs[$soid]['selchain'] = $selchain;
        }
    }

    /**
     * Expand a resolved <use> target into PDF output.
     *
     * @param \XMLParser $parser The XML parser calling the handler.
     * @param int $soid ID of the current SVG object.
     * @phpstan-param TSVGAttributes $attr Use-element attributes (href/id stripped upstream).
     * @phpstan-param TSVGAttribs $use Resolved target definition from the defs table.
     *
     * @return string
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Graph\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function expandSVGUse(\XMLParser $parser, int $soid, array $attr, array $use): string
    {
        if (isset($attr['xlink:href'])) {
            unset($attr['xlink:href']);
        }
        if (isset($attr['href'])) {
            unset($attr['href']);
        }
        if (isset($attr['id'])) {
            unset($attr['id']);
        }

        // When the target is a <symbol>, expand it like an inner <svg>:
        // apply the <use> x/y offset, optional width/height, and the symbol's viewBox.
        if ($use['name'] === 'symbol') {
            return $this->expandSVGUseSymbol($parser, $soid, $attr, $use);
        }

        // The x and y of a use element translate the referenced content; they are
        // not attributes of that content (SVG 1.1 section 5.6).
        $shiftX = isset($attr['x']) ? $this->svgLengthToSVGUnit($attr['x'], $soid) : 0.0;
        $shiftY = isset($attr['y']) ? $this->svgLengthToSVGUnit($attr['y'], $soid) : 0.0;
        unset($attr['x'], $attr['y'], $attr['width'], $attr['height']);

        if (!isset($attr['style']) || $attr['style'] === '') {
            $attr['style'] = '';
        }
        if (isset($use['attr']['style']) && $use['attr']['style'] !== '') {
            // merge styles
            $attr['style'] = \str_replace(';;', ';', ';' . $use['attr']['style'] . $attr['style']);
        }
        $useTransform = $attr['transform'] ?? '';
        $targetTransform = $use['attr']['transform'] ?? '';

        /** @var TSVGAttributes $attr */
        $attr = \array_merge($use['attr'], $attr);
        unset($attr['id']);

        // The x/y translation belongs to the <use> element: it applies inside the
        // transform of the <use> and outside the transform of the target.
        $transforms = [];
        if ($useTransform !== '') {
            $transforms[] = $useTransform;
        }

        if ($shiftX !== 0.0 || $shiftY !== 0.0) {
            $transforms[] = \sprintf('translate(%F %F)', $shiftX, $shiftY);
        }

        if ($targetTransform !== '') {
            $transforms[] = $targetTransform;
        }

        if ($transforms !== []) {
            $attr['transform'] = \implode(' ', $transforms);
        }

        $useName = $this->normalizeSVGNodeName($use['name']);
        if ($useName === '') {
            return '';
        }

        $this->handleSVGTagStart($parser, $useName, $attr, $soid);

        // A container target carries its subtree, including the sentinel for its
        // own closing tag, in the defs entry: without the replay the container is
        // opened and never filled or closed.
        foreach ($use['child'] ?? [] as $child) {
            $this->replaySVGDefsChild($parser, $soid, $child);
        }

        return '';
    }

    /**
     * Expand a <use> of a <symbol> like an inner <svg>, with the <use> position and
     * size and the symbol viewBox, and replay the symbol children inside it.
     *
     * @param \XMLParser $parser The XML parser calling the handler.
     * @param int $soid ID of the current SVG object.
     * @param TSVGAttributes $attr Use-element attributes.
     * @param TSVGAttribs $use Symbol definition.
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Graph\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function expandSVGUseSymbol(\XMLParser $parser, int $soid, array $attr, array $use): string
    {
        $svgobj = &$this->getSVGObjRef($soid);
        $symAttr = $use['attr'];
        $svglikeAttr = $this->getSVGUseSymbolAttr($soid, $attr, $symAttr);

        // Temporarily bump tagdepth so parseSVGTagSTARTsvg treats this as an inner SVG.

        $this->svgobjs[$soid]['tagdepth'] = (int) ($this->svgobjs[$soid]['tagdepth'] ?? 0) + 1;
        $styles = $svgobj['styles'];
        $defStyleRaw = $styles[\array_key_last($styles) ?? 0] ?? null;
        $defStyle = \is_array($defStyleRaw) ? $defStyleRaw : self::DEFSVGSTYLE;

        $out = '';
        $useStyle = $defStyle;

        $useStyle = $this->getSVGUseSymbolStyle($useStyle, $symAttr, $svglikeAttr);
        // every entry of the style stack is normalized (see resolveSVGTagStyle())
        $this->normalizeSVGStyleArray($useStyle);

        /** @var TSVGStyle $useStyleTyped */
        $useStyleTyped = $useStyle;

        $out .= $this->parseSVGTagSTARTsvg($parser, $soid, $svglikeAttr, $useStyleTyped, $defStyle);

        // The replayed children append to the object output buffer, so the
        // viewport transform has to reach it before they do.
        $svgobj['out'] .= $out;

        // Replay each child element stored under the symbol def.
        foreach ($use['child'] ?? [] as $child) {
            $this->replaySVGDefsChild($parser, $soid, $child);
        }

        $svgobj['out'] .= $this->parseSVGTagENDsvg($soid);
        // parseSVGTagENDsvg calls parseSVGTagENDg which decrements tagdepth via its
        // own stack pop; we also decremented it above, so restore the balance.
        if (isset($this->svgobjs[$soid]['tagdepth'])) {
            $this->svgobjs[$soid]['tagdepth'] -= 1;
        }
        return '';
    }

    /**
     * Returns the attributes of the inner <svg> that a <use> of a <symbol> expands to:
     * the <use> attributes with its position and size, or the symbol size or viewBox
     * size, and the symbol viewBox and preserveAspectRatio.
     *
     * @param int $soid ID of the current SVG object.
     * @param TSVGAttributes $attr Use-element attributes.
     * @param TSVGAttributes $symAttr Symbol attributes.
     *
     * @return TSVGAttributes
     *
     * @throws \Com\Tecnick\Pdf\Exception
     */
    protected function getSVGUseSymbolAttr(int $soid, array $attr, array $symAttr): array
    {
        // The inner viewport is built from SVG user units, so the lengths are
        // resolved in that space rather than in document units.
        $useX = isset($attr['x']) ? $this->svgLengthToSVGUnit($attr['x'], $soid) : 0.0;
        $useY = isset($attr['y']) ? $this->svgLengthToSVGUnit($attr['y'], $soid) : 0.0;
        if (isset($attr['width'])) {
            $useW = $this->svgLengthToSVGUnit($attr['width'], $soid);
        } elseif (isset($symAttr['width'])) {
            $useW = $this->svgLengthToSVGUnit($symAttr['width'], $soid);
        } else {
            $useW = 0.0;
        }
        if (isset($attr['height'])) {
            $useH = $this->svgLengthToSVGUnit($attr['height'], $soid);
        } elseif (isset($symAttr['height'])) {
            $useH = $this->svgLengthToSVGUnit($symAttr['height'], $soid);
        } else {
            $useH = 0.0;
        }

        // If the use width/height are omitted, fall back to the viewBox size.
        if (($useW <= 0.0 || $useH <= 0.0) && isset($symAttr['viewBox']) && $symAttr['viewBox'] !== '') {
            $viewBoxVals = \preg_split('/[\t\n\x0B\f\r ,]+/', \trim($symAttr['viewBox']), -1, \PREG_SPLIT_NO_EMPTY);
            if (\is_array($viewBoxVals) && isset($viewBoxVals[2], $viewBoxVals[3])) {
                $vbw = \abs($this->svgLengthToSVGUnit($viewBoxVals[2], $soid));
                $vbh = \abs($this->svgLengthToSVGUnit($viewBoxVals[3], $soid));
                if ($useW <= 0.0 && $vbw > 0.0) {
                    $useW = $vbw;
                }
                if ($useH <= 0.0 && $vbh > 0.0) {
                    $useH = $vbh;
                }
            }
        }

        // Build an attr array shaped like an inner <svg>, keeping the
        // use-level style, transform and inherited attributes.
        $svglikeAttr = $attr;
        $svglikeAttr['x'] = (string) $useX;
        $svglikeAttr['y'] = (string) $useY;
        $svglikeAttr['width'] = (string) $useW;
        $svglikeAttr['height'] = (string) $useH;
        if (!isset($svglikeAttr['viewBox']) && isset($symAttr['viewBox']) && $symAttr['viewBox'] !== '') {
            $svglikeAttr['viewBox'] = $symAttr['viewBox'];
        }
        if (
            !isset($svglikeAttr['preserveAspectRatio'])
            && isset($symAttr['preserveAspectRatio'])
            && $symAttr['preserveAspectRatio'] !== ''
        ) {
            $svglikeAttr['preserveAspectRatio'] = $symAttr['preserveAspectRatio'];
        }

        return $svglikeAttr;
    }

    /**
     * Returns the style of a <use> of a <symbol>: the symbol presentation attributes,
     * style and transform, then the <use> ones.
     *
     * @param array<string, mixed> $useStyle Style of the enclosing element.
     * @param TSVGAttributes $symAttr Symbol attributes.
     * @param TSVGAttributes $svglikeAttr Attributes of the expanded inner <svg>.
     *
     * @return array<string, mixed>
     *
     * @throws \Com\Tecnick\Pdf\Exception
     */
    protected function getSVGUseSymbolStyle(array $useStyle, array $symAttr, array $svglikeAttr): array
    {
        // Symbol-level presentation/style attributes are applied first,
        // then the use-level ones override them.
        $symbolStyleTag = '';
        if (isset($symAttr['style']) && $symAttr['style'] !== '') {
            $symbolStyleTag = $symAttr['style'][0] === ';' ? $symAttr['style'] : ';' . $symAttr['style'];
        }
        $this->mergeSVGInheritedStyle($useStyle, $symAttr, $symbolStyleTag);

        if (isset($symAttr['transform']) && $symAttr['transform'] !== '') {
            $useStyle['transfmatrix'] = $this->graph->getCtmProduct(
                $this->toSVGTransformMatrix($useStyle['transfmatrix'] ?? null),
                $this->getSVGTransformMatrix($symAttr['transform']),
            );
        }

        // Preserve use-level presentation/style attributes for symbol expansion.
        $styleTag = '';
        if (isset($svglikeAttr['style']) && $svglikeAttr['style'] !== '') {
            $styleTag = $svglikeAttr['style'][0] === ';' ? $svglikeAttr['style'] : ';' . $svglikeAttr['style'];
        }
        $this->mergeSVGInheritedStyle($useStyle, $svglikeAttr, $styleTag);

        if (isset($svglikeAttr['transform']) && $svglikeAttr['transform'] !== '') {
            $useStyle['transfmatrix'] = $this->graph->getCtmProduct(
                $this->toSVGTransformMatrix($useStyle['transfmatrix'] ?? null),
                $this->getSVGTransformMatrix($svglikeAttr['transform']),
            );
        }

        $useStyle['transfmatrix'] = $this->toSVGTransformMatrix($useStyle['transfmatrix'] ?? null);

        return $useStyle;
    }
}
