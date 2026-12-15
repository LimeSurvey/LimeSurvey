<?php

declare(strict_types=1);

/**
 * TextRender.php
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
use Com\Tecnick\Unicode\Data\Constant as UnicodeConstant;

/**
 * Com\Tecnick\Pdf\HTML\TextRender
 *
 * HTML text fragment rendering.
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
 * @phpstan-import-type TextLinePos from \Com\Tecnick\Pdf\Text
 * @phpstan-import-type TBBox from \Com\Tecnick\Pdf\Base
 * @phpstan-import-type THTMLTextLine from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLTextRender from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type BorderStyle from \Com\Tecnick\Pdf\CSS
 * @phpstan-import-type THTMLBorderRadius from \Com\Tecnick\Pdf\HTML
 * @phpstan-import-type THTMLRadii from \Com\Tecnick\Pdf\HTML
 */
trait TextRender
{
    /**
     * Render raw literal text using the current HTML style context.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws PdfException
     * @throws \Throwable
     */
    protected function renderHTMLLiteralText(
        array &$hrc,
        int $key,
        string $text,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
    ): string {
        if ($text === '') {
            return '';
        }

        $elm = $this->getHTMLDOMNode($hrc['dom'], $key);
        if ($elm === null) {
            return '';
        }

        $txtelm = $elm;
        $txtelm['tag'] = false;
        $txtelm['opening'] = false;
        $txtelm['self'] = false;
        $txtelm['value'] = $text;

        $txtkey = \count($hrc['dom']);
        $hrc['dom'][$txtkey] = $txtelm;
        $out = $this->parseHTMLText($hrc, $txtkey, $tpx, $tpy, $tpw, $tph);
        unset($hrc['dom'][$txtkey]);

        return $out;
    }

    /**
     * Handle a pre-line/pre-like whitespace fragment that contains an explicit
     * newline: render the part before the first "\n", advance the cursor to the
     * next line, then render the remainder. Returns the produced PDF code, or
     * null when the fragment needs no newline handling and normal text flow
     * should continue.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param-out THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     * @param string $text Normalized fragment text.
     * @param float $tpx Abscissa of upper-left corner.
     * @param float $tpy Ordinate of upper-left corner.
     * @param float $tpw Width.
     * @param float $tph Height.
     * @param ?callable(string):void $appendFragment Optional sink used to emit
     *        the partial flush of any open block-level buffers onto the current
     *        page right before a region/page break.
     *
     * @return ?string PDF code when handled, or null to continue normal flow.
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws PdfException
     * @throws \Throwable
     */
    protected function splitHTMLTextPreLineNewline(
        array &$hrc,
        int $key,
        string $text,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
        ?callable $appendFragment = null,
    ): ?string {
        if (
            $this->getHTMLWhiteSpaceMode($hrc, $key) !== 'pre-line'
            && !$this->isHTMLPreLikeWhiteSpaceMode($hrc, $key)
        ) {
            return null;
        }

        if (!\str_contains($text, "\n")) {
            return null;
        }

        $storedElm = $hrc['dom'][$key] ?? null;
        $origElm = $this->getHTMLDOMNode($hrc['dom'], $key);
        if ($storedElm === null || $origElm === null) {
            return '';
        }

        $splitPos = \strpos($text, "\n");
        if ($splitPos === false) {
            return null;
        }

        $head = \substr($text, 0, $splitPos);
        $tail = \substr($text, $splitPos + 1);

        $headOut = '';
        if ($head !== '') {
            $headHrc = $hrc;
            $headElm = $origElm;
            $headElm['value'] = $head;
            $headHrc['dom'][$key] = $headElm;
            // The removed newline is a word break at the end of the head.
            $prevTrailWordSeparator = $this->htmlTrailWordSeparator;
            $this->htmlTrailWordSeparator = true;
            $headDepth = $tail !== '' ? 1 : 0;
            $this->htmlTextHeadDepth += $headDepth;
            try {
                $headOut = $this->parseHTMLText($headHrc, $key, $tpx, $tpy, $tpw, $tph, $appendFragment);
            } finally {
                $this->htmlTextHeadDepth -= $headDepth;
                $this->htmlTrailWordSeparator = $prevTrailWordSeparator;
            }
            $hrc = $headHrc;
        }

        $linebottom = $hrc['cellctx']['linebottom'] > 0 ? $hrc['cellctx']['linebottom'] : 0.0;
        $tpy = \max($tpy + $this->getCurrentHTMLLineAdvance($hrc, $key), $linebottom);
        $this->resetHTMLLineCursor($hrc, $tpx, $tpw);

        $tailOut = '';
        if ($tail !== '') {
            $tailHrc = $hrc;
            $tailElm = $origElm;
            $tailElm['value'] = $tail;
            $tailHrc['dom'][$key] = $tailElm;
            $tailOut = $this->parseHTMLText($tailHrc, $key, $tpx, $tpy, $tpw, $tph, $appendFragment);
            $hrc = $tailHrc;
        }

        $hrc['dom'][$key] = $storedElm;
        return $headOut . $tailOut;
    }

    /**
     * Lay out a text as the vertical fit probe does.
     *
     * @param string $text Text to lay out.
     * @param string $forcedir Forced text direction ('R' or '').
     * @param float $width Available line width.
     * @param float $offset First line offset.
     * @param int $fitLines Number of head lines.
     *
     * @return array{lines: int, cut: int, shy: bool} Number of lines, and the head
     *         cut after $fitLines lines (see getHTMLVerticalFitHeadCut()).
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function probeHTMLVerticalFitText(
        string $text,
        string $forcedir,
        float $width,
        float $offset,
        int $fitLines,
    ): array {
        $ordarr = [];
        $dim = $this->getHTMLDefaultTextDims();
        $this->prepareHTMLText($text, $ordarr, $dim, $forcedir);
        $lines = $this->splitLines($ordarr, $dim, $this->toPoints($width), $this->toPoints(\min($offset, $width)));
        $numlines = \count($lines);
        $lastFitLine = $lines[\min($fitLines, $numlines) - 1] ?? null;
        if ($numlines <= $fitLines || !\is_array($lastFitLine)) {
            return ['lines' => $numlines, 'cut' => \mb_strlen($text), 'shy' => false];
        }

        $headCut = $this->getHTMLVerticalFitHeadCut(
            $text,
            $ordarr,
            (int) $lastFitLine['pos'],
            (int) $lastFitLine['chars'],
        );

        return ['lines' => $numlines, 'cut' => $headCut['cut'], 'shy' => $headCut['shy']];
    }

    /**
     * Return the source length of the head lines of a laid out text.
     *
     * @param string          $text      Source text.
     * @param array<int, int> $ordarr    Code points returned by prepareHTMLText() for $text.
     * @param int             $linePos   Position of the last head line in $ordarr.
     * @param int             $lineChars Number of code points of the last head line.
     *
     * @return array{cut: int, shy: bool} Number of leading characters of $text in
     *         the head, and whether the head ends at a SOFT HYPHEN.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function getHTMLVerticalFitHeadCut(string $text, array $ordarr, int $linePos, int $lineChars): array
    {
        $headLen = $linePos + $lineChars;

        return [
            'cut' => $this->getHTMLProbeTextOffset($text, $ordarr, 0, $headLen),
            'shy' => ($ordarr[$headLen - 1] ?? 0) === UnicodeConstant::SOFT_HYPHEN,
        ];
    }

    /**
     * Return the length in the source text of a head slice of prepared code points.
     *
     * prepareHTMLText() can insert ZERO WIDTH SPACE (automatic break points) and
     * SOFT HYPHEN (hyphenation) code points, drop the code points the font has no
     * glyph for (see getLayoutOrdArr()), and the Arabic shaping can replace code
     * points. A slice that does not start at 0 is counted by length.
     *
     * @param string          $text   Source text.
     * @param array<int, int> $ordarr Code points returned by prepareHTMLText() for $text.
     * @param int             $start  Slice start in $ordarr.
     * @param int             $length Slice length.
     *
     * @return int Number of leading characters of $text covered by the slice.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function getHTMLProbeTextOffset(string $text, array $ordarr, int $start, int $length): int
    {
        $srcarr = \array_values($this->uniconv->strToOrdArr($text));
        if (!$this->dropsUnmappedOrds()) {
            return $this->getHTMLProbeOrdArrOffset($srcarr, $ordarr, $start, $length);
        }

        // prepareHTMLText() dropped the code points the font has no glyph for:
        // count in the kept source code points, then map back to the source text.
        $keptsrc = [];
        $keptpos = [];
        foreach ($srcarr as $pos => $ord) {
            if ($this->isDroppedLayoutOrd($ord)) {
                continue;
            }

            $keptsrc[] = $ord;
            $keptpos[] = $pos;
        }

        $count = $this->getHTMLProbeOrdArrOffset($keptsrc, $ordarr, $start, $length);
        if ($count <= 0) {
            return 0;
        }

        // the dropped code points after the last covered one stay in the head
        return $keptpos[$count] ?? \count($srcarr);
    }

    /**
     * Return the number of source code points covered by a slice of prepared code
     * points (see getHTMLProbeTextOffset()).
     *
     * @param array<int, int> $srcarr Source code points.
     * @param array<int, int> $ordarr Prepared code points.
     * @param int             $start  Slice start in $ordarr.
     * @param int             $length Slice length.
     */
    protected function getHTMLProbeOrdArrOffset(array $srcarr, array $ordarr, int $start, int $length): int
    {
        $numsrc = \count($srcarr);
        $ordarr = \array_values($ordarr);
        $slice = \array_values(\array_slice($ordarr, $start, $length));

        if ($start === 0) {
            $src = $this->alignHTMLProbeOrdArr($srcarr, $slice);
            if ($src >= 0) {
                return $src;
            }
        }

        if (\count($ordarr) === $numsrc) {
            // Nothing inserted: the slice is a permutation of the source head.
            return \count($slice);
        }

        $src = 0;
        foreach ($slice as $ord) {
            if ($ord === UnicodeConstant::ZERO_WIDTH_SPACE || $ord === UnicodeConstant::SOFT_HYPHEN) {
                continue;
            }

            ++$src;
        }

        return $src;
    }

    /**
     * Match a prepared code point prefix against the source code points, skipping
     * inserted ZERO WIDTH SPACE and SOFT HYPHEN code points.
     *
     * @param array<int, int> $srcarr Source code points.
     * @param array<int, int> $prefix Prepared code point prefix.
     *
     * @return int Number of source code points matched, or -1 on a mismatch.
     */
    protected function alignHTMLProbeOrdArr(array $srcarr, array $prefix): int
    {
        $numsrc = \count($srcarr);
        $src = 0;
        foreach ($prefix as $ord) {
            if ($src < $numsrc && ($srcarr[$src] ?? -1) === $ord) {
                ++$src;
                continue;
            }

            if ($ord !== UnicodeConstant::ZERO_WIDTH_SPACE && $ord !== UnicodeConstant::SOFT_HYPHEN) {
                return -1;
            }
        }

        return $src;
    }

    /**
     * Multi-line vertical fit guard: when a wrappable fragment produces more
     * wrapped lines than fit in the remaining region height, only the lines that
     * fit are rendered, the page breaks, and the remainder is processed
     * recursively on the new page region. Returns the produced PDF code, or null
     * when the fragment fits and normal text flow continues.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param-out THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     * @param string $text Normalized fragment text.
     * @param string $forcedir Forced text direction ('R' or '').
     * @param string $halign Horizontal alignment.
     * @param float $lineAdvance Current line advance.
     * @param THTMLAttrib $elm DOM element being rendered.
     * @param string $breakoutPrefix PDF code emitted by an earlier page break.
     * @param float $tpx Abscissa of upper-left corner.
     * @param float $tpy Ordinate of upper-left corner.
     * @param float $tpw Width.
     * @param float $tph Height.
     * @param ?callable(string):void $appendFragment Optional sink used to emit
     *        the partial flush of any open block-level buffers onto the current
     *        page right before a region/page break.
     *
     * @return ?string PDF code when handled, or null to continue normal flow.
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws PdfException
     * @throws \Throwable
     */
    protected function splitHTMLTextForVerticalFit(
        array &$hrc,
        int $key,
        string $text,
        string $forcedir,
        string $halign,
        float $lineAdvance,
        array $elm,
        string $breakoutPrefix,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
        ?callable $appendFragment = null,
    ): ?string {
        if (!$this->canSplitHTMLTextForVerticalFit($hrc, $key, $text, $lineAdvance)) {
            return null;
        }

        $remainingMV = $this->getHTMLRemainingHeight($hrc, $tpy);
        $maxFitLines = (int) \floor(($remainingMV + self::WIDTH_TOLERANCE) / $lineAdvance);
        if ($maxFitLines < 1) {
            $maxFitLines = 1;
        }

        $lineOffsetMV = $tpx - $hrc['cellctx']['originx'];
        if ($lineOffsetMV < 0.0) {
            $lineOffsetMV = 0.0;
        }

        $availableWidthMV = $hrc['cellctx']['maxwidth'] > 0 ? $hrc['cellctx']['maxwidth'] : $tpw;
        if ($availableWidthMV <= 0.0) {
            $availableWidthMV = $tpw;
        }

        if ($availableWidthMV <= 0.0) {
            return null;
        }

        $probeText = $text;
        $probeOrd = [];
        $probeDim = $this->getHTMLDefaultTextDims();
        $this->prepareHTMLText($probeText, $probeOrd, $probeDim, $forcedir);
        $probeLines = $this->splitLines(
            $probeOrd,
            $probeDim,
            $this->toPoints($availableWidthMV),
            $this->toPoints(\min($lineOffsetMV, $availableWidthMV)),
        );
        $probeCount = \count($probeLines);

        // A paragraph taller than the remaining region height is split when
        // there is room above it in this region (a mid-region break) or when the
        // page offers a further region to flow into: the lines that fit render
        // in this band and the rest break into the next one.
        $atRegionTopMV = $tpy <= ($this->getHTMLFlowTop($hrc) + self::WIDTH_TOLERANCE);
        $canSplitAtTopMV = $atRegionTopMV && $this->htmlCanAdvanceRegion();
        if ($probeCount <= $maxFitLines || $atRegionTopMV && !$canSplitAtTopMV) {
            return null;
        }

        $fitLines = $maxFitLines;

        // Orphan/widow control applies only to a mid-region break, where the
        // lines above the paragraph give room to trade. At a region top, as many
        // lines as fit are rendered and the rest flow on.
        if (!$atRegionTopMV) {
            $moved = $this->applyHTMLVerticalFitOrphans(
                $hrc,
                $key,
                $elm,
                $probeCount,
                $lineAdvance,
                $fitLines,
                $breakoutPrefix,
                $tpx,
                $tpy,
                $tpw,
                $tph,
                $appendFragment,
            );
            if ($moved !== null) {
                return $moved;
            }
        }

        $split = $this->getHTMLVerticalFitSplit(
            $hrc,
            $key,
            $probeText,
            $probeOrd,
            $probeLines,
            $fitLines,
            $forcedir,
            $availableWidthMV,
            $lineOffsetMV,
        );
        if ($split === null) {
            return null;
        }

        [$head, $tail, $headSeparator] = $split;
        $storedElm = $hrc['dom'][$key] ?? null;
        $origElm = $this->getHTMLDOMNode($hrc['dom'], $key);
        if ($storedElm === null || $origElm === null) {
            return '';
        }

        $this->emitHTMLVerticalFitHead(
            $hrc,
            $key,
            $origElm,
            $head,
            $headSeparator,
            $halign,
            $breakoutPrefix,
            $tpx,
            $tpy,
            $tpw,
            $tph,
            $appendFragment,
        );

        $brk = $this->breakHTMLVerticalFitRegion($hrc, $lineAdvance, $tpx, $tpy, $tpw, $tph, $appendFragment);

        $tailOut = $this->renderHTMLVerticalFitTail(
            $hrc,
            $key,
            $origElm,
            $tail,
            $probeText,
            $forcedir,
            $tpx,
            $tpy,
            $tpw,
            $tph,
            $appendFragment,
        );

        $hrc['dom'][$key] = $storedElm;

        // HEAD has already been dispatched above onto the
        // current (now previous) page; only return $brk and
        // $tailOut, which belong to the new page.
        return $brk . $tailOut;
    }

    /**
     * Returns true when a text fragment can be split at a region break: it is not
     * the head of a split, it is outside a table cell or in a fragmenting cell, the
     * cell has no fixed height, and the text has a break opportunity.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     * @param string $text Normalized fragment text.
     * @param float $lineAdvance Current line advance.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function canSplitHTMLTextForVerticalFit(array &$hrc, int $key, string $text, float $lineAdvance): bool
    {
        return !(
            $this->htmlVerticalFitHead
            || ($hrc['tablestack'] !== [] || $hrc['bcellctx'] !== [])
            && !$this->isHTMLFragmentingCell($hrc)
            || $hrc['cellctx']['maxheight'] > 0.0
            || $lineAdvance <= 0.0
            || !$this->hasHTMLTextBreakOpportunity($hrc, $key, $text)
        );
    }

    /**
     * Apply the orphans and widows of a paragraph split at a mid-region break. The
     * number of lines that fit is reduced to keep the widows together; when fewer
     * lines than the orphans fit, the paragraph moves to the next region.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param-out THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     * @param THTMLAttrib $elm DOM element being rendered.
     * @param int $probeCount Number of lines of the paragraph.
     * @param float $lineAdvance Current line advance.
     * @param int $fitLines Number of lines that fit, updated.
     * @param string $breakoutPrefix PDF code emitted by an earlier page break,
     *        extended by a break that does not move the paragraph.
     * @param float $tpx Abscissa of upper-left corner.
     * @param float $tpy Ordinate of upper-left corner.
     * @param float $tpw Width.
     * @param float $tph Height.
     * @param ?callable(string):void $appendFragment Optional current page sink.
     *
     * @return ?string PDF code of the moved paragraph, or null to split it.
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws PdfException
     * @throws \Throwable
     */
    protected function applyHTMLVerticalFitOrphans(
        array &$hrc,
        int $key,
        array $elm,
        int $probeCount,
        float $lineAdvance,
        int &$fitLines,
        string &$breakoutPrefix,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
        ?callable $appendFragment,
    ): ?string {
        $maxFitLines = $fitLines;
        $orphans = \max(1, (int) $elm['orphans']);
        $widows = \max(1, (int) $elm['widows']);
        $tailLines = $probeCount - $fitLines;
        if ($tailLines > 0 && $tailLines < $widows) {
            $fitLines = \max(0, $probeCount - $widows);
        }

        if ($fitLines >= $orphans) {
            return null;
        }

        $oldpid = (int) $this->page->getPageId();
        $oldregion = (int) $this->page->getPage()['currentRegion'];
        $oldtpy = $tpy;
        $brk = $this->breakHTMLVerticalFitRegion($hrc, $lineAdvance, $tpx, $tpy, $tpw, $tph, $appendFragment);
        if (
            (int) $this->page->getPageId() !== $oldpid
            || (int) $this->page->getPage()['currentRegion'] !== $oldregion
            || \abs($tpy - $oldtpy) > self::WIDTH_TOLERANCE
        ) {
            return $breakoutPrefix . $brk . $this->parseHTMLText($hrc, $key, $tpx, $tpy, $tpw, $tph, $appendFragment);
        }

        // The break did not move the paragraph: the lines that fit stay here.
        $breakoutPrefix .= $brk;
        $fitLines = $maxFitLines;

        return null;
    }

    /**
     * Flush the open block buffers onto the current page and break to the next region.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param float $lineAdvance Current line advance.
     * @param float $tpx Abscissa of upper-left corner.
     * @param float $tpy Ordinate of upper-left corner.
     * @param float $tpw Width.
     * @param float $tph Height.
     * @param ?callable(string):void $appendFragment Optional current page sink.
     *
     * @return string PDF code of the break.
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws PdfException
     * @throws \Throwable
     */
    protected function breakHTMLVerticalFitRegion(
        array &$hrc,
        float $lineAdvance,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
        ?callable $appendFragment,
    ): string {
        if ($hrc['blockbuf'] !== [] && $appendFragment !== null) {
            $flush = $this->flushOpenBlockBuffers($hrc, $tpy);
            if ($flush !== '') {
                $appendFragment($flush);
            }
        }

        $forceH = $this->getHTMLRemainingHeight($hrc, $tpy) + $lineAdvance + 1.0;
        $brk = $this->breakHTMLIfNeeded($hrc, $forceH, $tpx, $tpy, $tpw, $tph);

        if ($hrc['blockbuf'] !== []) {
            $this->rebaseHTMLBlockBuffers($hrc, $tpy);
        }

        if ($hrc['tablestack'] !== []) {
            $this->resetHTMLTableStackOnPageBreak($hrc, $tpy);
        }

        return $brk;
    }

    /**
     * Split a paragraph after the last line that fits, shortening the head until it
     * wraps into no more lines than fit.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     * @param string $probeText Normalized paragraph text.
     * @param array<int, int> $probeOrd Paragraph code points.
     * @param array<int, TextLinePos> $probeLines Paragraph lines.
     * @param int $fitLines Number of lines that fit.
     * @param string $forcedir Forced text direction ('R' or '').
     * @param float $width Available line width.
     * @param float $offset Offset of the first line.
     *
     * @return ?array{0: string, 1: string, 2: bool} Head, tail without its leading
     *         spaces, and true when spaces separate them.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function getHTMLVerticalFitSplit(
        array &$hrc,
        int $key,
        string $probeText,
        array $probeOrd,
        array $probeLines,
        int $fitLines,
        string $forcedir,
        float $width,
        float $offset,
    ): ?array {
        $lastFitLine = $probeLines[$fitLines - 1] ?? null;
        if (!\is_array($lastFitLine)) {
            return null;
        }

        $headCut = $this->getHTMLVerticalFitHeadCut(
            $probeText,
            $probeOrd,
            (int) $lastFitLine['pos'],
            (int) $lastFitLine['chars'],
        );
        $probeLen = \mb_strlen($probeText);
        if ($headCut['cut'] <= 0 || $headCut['cut'] >= $probeLen) {
            return null;
        }

        // The head prepared alone (base direction, shaping) can wrap into more
        // lines than in the whole paragraph: shorten it until it fits the
        // available lines.
        for ($iter = 0; $iter < 8; ++$iter) {
            $headProbe = $this->probeHTMLVerticalFitText(
                \mb_substr($probeText, 0, $headCut['cut']),
                $forcedir,
                $width,
                $offset,
                $fitLines,
            );
            if ($headProbe['lines'] <= $fitLines) {
                break;
            }

            if ($headProbe['cut'] <= 0 || $headProbe['cut'] >= $headCut['cut']) {
                return null;
            }

            $headCut = ['cut' => $headProbe['cut'], 'shy' => $headProbe['shy']];
        }

        $cut = $headCut['cut'];
        $head = \mb_substr($probeText, 0, $cut);
        $tail = \mb_substr($probeText, $cut);
        $softHyphen = $this->uniconv->chr(UnicodeConstant::SOFT_HYPHEN);
        if ($headCut['shy'] && !\str_ends_with($head, $softHyphen)) {
            // The head ends at a hyphenation point: keep the hyphen visible.
            $head .= $softHyphen;
        }
        $headSeparator = false;
        if (!$this->isHTMLPreLikeWhiteSpaceMode($hrc, $key)) {
            $trimmedTail = \ltrim($tail);
            $headSeparator = $trimmedTail !== $tail;
            $tail = $trimmedTail;
        }

        if ($head === '' || $tail === '') {
            return null;
        }

        return [$head, $tail, $headSeparator];
    }

    /**
     * Render the head of a paragraph split at a region break, with its last line
     * justified as a continuation line, and emit it on the current page.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param-out THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     * @param THTMLAttrib $origElm Text node.
     * @param string $head Head text.
     * @param bool $headSeparator True when spaces separate the head from the tail.
     * @param string $halign Horizontal alignment.
     * @param string $breakoutPrefix PDF code emitted by an earlier page break.
     * @param float $tpx Abscissa of upper-left corner.
     * @param float $tpy Ordinate of upper-left corner.
     * @param float $tpw Width.
     * @param float $tph Height.
     * @param ?callable(string):void $appendFragment Optional current page sink.
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws PdfException
     * @throws \Throwable
     */
    protected function emitHTMLVerticalFitHead(
        array &$hrc,
        int $key,
        array $origElm,
        string $head,
        bool $headSeparator,
        string $halign,
        string $breakoutPrefix,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
        ?callable $appendFragment,
    ): void {
        $headElm = $origElm;
        $headElm['value'] = $head;
        $hrc['dom'][$key] = $headElm;
        // The paragraph continues in the tail, so the head's last
        // visual line must be justified (not treated as a ragged
        // paragraph end) to match a continuously flowed cell.
        $prevJustifyContinuation = $this->htmlJustifyContinuationLine;
        $this->htmlJustifyContinuationLine = $halign === 'J';
        // The head's value is a pre-cut slice of this single node, so the forward
        // run scan cannot see where the node ends. Measure each head line's ascent
        // from its own font only; a taller sibling that lands on a line raises
        // that line through its own render.
        $prevNoLookahead = $hrc['cellctx']['lineascentnolookahead'];
        $hrc['cellctx']['lineascentnolookahead'] = true;
        $prevVerticalFitHead = $this->htmlVerticalFitHead;
        $this->htmlVerticalFitHead = true;
        $prevTrailWordSeparator = $this->htmlTrailWordSeparator;
        $this->htmlTrailWordSeparator = $headSeparator;
        ++$this->htmlTextHeadDepth;
        try {
            $headOut = $this->parseHTMLText($hrc, $key, $tpx, $tpy, $tpw, $tph, $appendFragment);
        } finally {
            --$this->htmlTextHeadDepth;
            $this->htmlVerticalFitHead = $prevVerticalFitHead;
            $this->htmlTrailWordSeparator = $prevTrailWordSeparator;
            $hrc['cellctx']['lineascentnolookahead'] = $prevNoLookahead;
            $this->htmlJustifyContinuationLine = $prevJustifyContinuation;
        }

        // The head's final line stays open (the cursor remains on it so a
        // following inline fragment can continue it), so tpy is not advanced past
        // it. Drop tpy to the rendered line bottom so breakHTMLIfNeeded() sees the
        // band as consumed and moves the tail to the next region.
        $headBottom = $hrc['cellctx']['linebottom'];
        if ($headBottom > ($tpy + self::WIDTH_TOLERANCE)) {
            $tpy = $headBottom;
        }

        // The head belongs to the current page and is dispatched before the page
        // break through the same routing the caller applies to fragments:
        // table-cell capture, block-level buffer, or direct page append.
        $headDispatch = $breakoutPrefix . $headOut;
        if ($headDispatch !== '' && !$this->captureHTMLFragment($hrc, $headDispatch) && $appendFragment !== null) {
            $appendFragment($headDispatch);
        }
    }

    /**
     * Render the tail of a paragraph split at a region break, with the base direction
     * of the whole paragraph.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param-out THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     * @param THTMLAttrib $origElm Text node.
     * @param string $tail Tail text.
     * @param string $probeText Normalized paragraph text.
     * @param string $forcedir Forced text direction ('R' or '').
     * @param float $tpx Abscissa of upper-left corner.
     * @param float $tpy Ordinate of upper-left corner.
     * @param float $tpw Width.
     * @param float $tph Height.
     * @param ?callable(string):void $appendFragment Optional current page sink.
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws PdfException
     * @throws \Throwable
     */
    protected function renderHTMLVerticalFitTail(
        array &$hrc,
        int $key,
        array $origElm,
        string $tail,
        string $probeText,
        string $forcedir,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
        ?callable $appendFragment,
    ): string {
        $tailElm = $origElm;
        $tailElm['value'] = $tail;
        $hrc['dom'][$key] = $tailElm;
        $prevTextBaseDir = $this->htmlTextBaseDir;
        $this->htmlTextBaseDir = $this->getHTMLTextBaseDir($probeText, $forcedir);
        try {
            return $this->parseHTMLText($hrc, $key, $tpx, $tpy, $tpw, $tph, $appendFragment);
        } finally {
            $this->htmlTextBaseDir = $prevTextBaseDir;
        }
    }

    /**
     * Resolve the inline background, padding, border and inline-block minimum
     * width that a text fragment takes from its decoration owner (see
     * getHTMLInlineDecorationOwner()) or from an inline-block span parent.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param THTMLAttrib $elm DOM element being rendered.
     *
     * @return array{
     *     bgcolor: string,
     *     padding: array{T: float, R: float, B: float, L: float},
     *     border: array<string, BorderStyle>,
     *     ibminw: float,
     *     inlineblock: bool,
     *     owner: int,
     *     rtl: bool,
     *     radius: ?THTMLBorderRadius
     * }
     */
    protected function resolveHTMLInlineDecoration(array &$hrc, array $elm): array
    {
        $decoration = [
            'bgcolor' => '',
            'padding' => ['T' => 0.0, 'R' => 0.0, 'B' => 0.0, 'L' => 0.0],
            'border' => [],
            'ibminw' => 0.0,
            'inlineblock' => false,
            'owner' => -1,
            'rtl' => false,
            'radius' => null,
        ];
        $parentElm = $elm['tag'] ? null : $this->getHTMLDOMNode($hrc['dom'], $elm['parent']);
        if ($parentElm === null || !$parentElm['tag'] || !$parentElm['opening']) {
            return $decoration;
        }

        if (\strtolower(\trim($parentElm['display'])) !== 'inline-block') {
            $owner = $this->getHTMLInlineDecorationOwner($hrc, $elm['parent']);
            $ownerElm = $owner < 0 ? null : $this->getHTMLDOMNode($hrc['dom'], $owner);
            if ($ownerElm === null) {
                return $decoration;
            }

            $ownerParent = $ownerElm['parent'] === $owner
                ? null
                : $this->getHTMLDOMNode($hrc['dom'], $ownerElm['parent']);
            $decoration['bgcolor'] = \is_string($ownerElm['bgcolor']) ? $ownerElm['bgcolor'] : '';
            $decoration['padding'] = $this->getHTMLInlinePadding($ownerElm);
            if ($this->hasHTMLInlineOwnBorder($ownerElm, $ownerParent)) {
                $decoration['border'] = $ownerElm['border'];
            }

            $decoration['owner'] = $owner;
            $decoration['rtl'] = $ownerElm['dir'] === 'rtl';
            $decoration['radius'] = $ownerElm['border-radius'] ?? null;

            return $decoration;
        }

        $decoration['inlineblock'] = true;

        // Inline-block decoration for block-like parents is rendered by block open/close;
        // keep parseHTMLText decoration only for inline inline-block containers.
        $parentBgcolor = \is_string($parentElm['bgcolor']) ? $parentElm['bgcolor'] : '';
        $padding = $this->getHTMLInlinePadding($parentElm);
        $hasInlineDecoration =
            $parentBgcolor !== ''
            || $parentElm['border'] !== []
            || \max($padding['T'], $padding['R'], $padding['B'], $padding['L']) > 0.0;
        if ($hasInlineDecoration && $parentElm['value'] === 'span') {
            $decoration['bgcolor'] = $parentBgcolor;
            $decoration['padding'] = $padding;
            $decoration['radius'] = $parentElm['border-radius'] ?? null;
            if (isset($parentElm['border']['LTRB'])) {
                $decoration['border'] = $parentElm['border'];
            }
        }

        if ($parentElm['width'] > 0.0) {
            $borderLeft = 0.0;
            $borderRight = 0.0;
            $bLTRB = $parentElm['border']['LTRB'] ?? null;
            $bL = $parentElm['border']['L'] ?? $bLTRB;
            if ($bL !== null) {
                $borderLeft = $bL['lineWidth'];
            }

            $bR = $parentElm['border']['R'] ?? $bLTRB;
            if ($bR !== null) {
                $borderRight = $bR['lineWidth'];
            }

            $decoration['ibminw'] =
                $parentElm['width']
                + $decoration['padding']['L']
                + $decoration['padding']['R']
                + $borderLeft
                + $borderRight;
        }

        return $decoration;
    }

    /**
     * Return the width of the inline border painted by buildHTMLInlineBorder(), or
     * zero when no border is painted.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $currentkey Current DOM array key.
     * @param array<string, BorderStyle> $decorBorder Resolved border styles.
     * @param bool $isInlineBlockParent Whether the parent is an inline-block element.
     */
    protected function getHTMLInlinePaintedBorderWidth(
        array &$hrc,
        int $currentkey,
        array $decorBorder,
        bool $isInlineBlockParent,
    ): float {
        if (!isset($decorBorder['LTRB']) || !$this->isHTMLRenderableBorderStyle($decorBorder['LTRB'])) {
            return 0.0;
        }

        if (!$isInlineBlockParent && $this->hasBlockLvBgAncestor($hrc, $currentkey)) {
            return 0.0;
        }

        return $decorBorder['LTRB']['lineWidth'];
    }

    /**
     * Build the PDF code that paints the inline border of a decorated text
     * fragment inside its border boxes, one box per line slice: the top and bottom
     * sides on every box, the start side on the first box of a fragment that starts
     * its element, the end side on the last box of a fragment that ends it. Returns
     * an empty string when no border should be drawn (no border style, or a
     * block-level background ancestor already painting the line).
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $currentkey Current DOM array key.
     * @param array<string, BorderStyle> $decorBorder Resolved border styles.
     * @param list<TBBox> $rects Border boxes, one per line slice.
     * @param list<THTMLRadii> $radii Corner radii of each border box.
     * @param bool $start Whether the fragment starts its element.
     * @param bool $end Whether the fragment ends its element.
     * @param bool $rtl Whether the start edge is the right edge.
     * @param bool $isInlineBlockParent Whether the parent is an inline-block element.
     *
     * @return string PDF code, or an empty string when there is no border.
     */
    protected function buildHTMLInlineBorder(
        array &$hrc,
        int $currentkey,
        array $decorBorder,
        array $rects,
        array $radii,
        bool $start,
        bool $end,
        bool $rtl,
        bool $isInlineBlockParent,
    ): string {
        if (!isset($decorBorder['LTRB'])) {
            return '';
        }

        // For inline-block elements, always render the border (don't check for block ancestor bg)
        // For pure inline elements, check if block ancestor has same bgcolor
        if (!$isInlineBlockParent && $this->hasBlockLvBgAncestor($hrc, $currentkey)) {
            return '';
        }

        $style = $decorBorder['LTRB'];
        $last = \count($rects) - 1;
        $out = '';
        foreach ($rects as $idx => $rect) {
            if ($rect['w'] <= 0.0 || $rect['h'] <= 0.0) {
                continue;
            }

            $styles = [0 => $style, 2 => $style];
            if ($start && $idx === 0) {
                $styles[$rtl ? 1 : 3] = $style;
            }

            if ($end && $idx === $last) {
                $styles[$rtl ? 3 : 1] = $style;
            }

            $out .= $this->getHTMLBorderBoxPaint(
                $rect['x'],
                $rect['y'],
                $rect['w'],
                $rect['h'],
                $styles,
                $radii[$idx] ?? [],
            );
        }

        if ($out === '') {
            return '';
        }

        return $this->graph->getStartTransform() . $out . $this->graph->getStopTransform();
    }

    /**
     * Return the border boxes of the line slices of a decorated text fragment: each
     * slice grown by the top and bottom padding and border, the first slice of a starting
     * fragment by the start padding and border, and the last slice of an ending fragment
     * by the end padding and border.
     * The last slice is at least as wide as the inline-block minimum width.
     *
     * @param list<TBBox> $slices Line slices of the fragment.
     * @param array{T: float, R: float, B: float, L: float} $padding Padding of the element.
     * @param bool $start Whether the fragment starts its element.
     * @param bool $end Whether the fragment ends its element.
     * @param bool $rtl Whether the start edge is the right edge.
     * @param float $minWidth Inline-block minimum width, or zero.
     * @param float $border Border width added around the padding.
     *
     * @return list<TBBox>
     */
    protected function getHTMLInlineSliceRects(
        array $slices,
        array $padding,
        bool $start,
        bool $end,
        bool $rtl,
        float $minWidth,
        float $border = 0.0,
    ): array {
        $last = \count($slices) - 1;
        $rects = [];
        foreach ($slices as $idx => $slice) {
            $startEdge = $start && $idx === 0;
            $endEdge = $end && $idx === $last;
            $leftEdge = $rtl ? $endEdge : $startEdge;
            $rightEdge = $rtl ? $startEdge : $endEdge;
            $padL = $leftEdge ? $padding['L'] + $border : 0.0;
            $padR = $rightEdge ? $padding['R'] + $border : 0.0;
            $rect = [
                'x' => $slice['x'] - $padL,
                'y' => $slice['y'] - $padding['T'] - $border,
                'w' => $slice['w'] + $padL + $padR,
                'h' => $slice['h'] + $padding['T'] + $padding['B'] + (2.0 * $border),
            ];
            if ($idx === $last && $rect['w'] < $minWidth) {
                $rect['w'] = $minWidth;
            }

            $rects[] = $rect;
        }

        return $rects;
    }

    /**
     * Split a justified inline run that overflows the current line at its first
     * visual line break, rendering head and tail on separate lines so each line's
     * word spacing is computed for its own content. Returns the produced PDF
     * code, or null when no justified split applies.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param-out THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     * @param string $text Normalized fragment text.
     * @param string $halign Horizontal alignment.
     * @param bool $customJustify Whether the line uses custom word-spacing justification.
     * @param float $lineWordSpacing Word spacing that justifies the first line of the fragment.
     * @param float $fragmentWidth Natural width of the fragment.
     * @param float $remainingWidth Remaining width on the current line.
     * @param string $forcedir Forced text direction ('R' or '').
     * @param string $breakoutPrefix PDF code emitted by an earlier page break.
     * @param float $tpx Abscissa of upper-left corner.
     * @param float $tpy Ordinate of upper-left corner.
     * @param float $tpw Width.
     * @param float $tph Height.
     * @param ?callable(string):void $appendFragment Optional block-buffer flush sink.
     *
     * @return ?string PDF code when handled, or null to continue normal flow.
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws PdfException
     * @throws \Throwable
     */
    protected function splitHTMLTextJustifyOverflow(
        array &$hrc,
        int $key,
        string $text,
        string $halign,
        bool $customJustify,
        float $lineWordSpacing,
        float $fragmentWidth,
        float $remainingWidth,
        string $forcedir,
        string $breakoutPrefix,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
        ?callable $appendFragment = null,
    ): ?string {
        if (
            $halign !== 'J'
            || !$customJustify
            || \trim($text) === ''
            || $fragmentWidth <= ($remainingWidth + self::WIDTH_TOLERANCE)
            || $this->getHTMLWhiteSpaceMode($hrc, $key) === 'nowrap'
            || $this->isHTMLPreLikeWhiteSpaceMode($hrc, $key)
            || !$this->hasHTMLTextBreakOpportunity($hrc, $key, $text)
        ) {
            return null;
        }

        $justifySplit = $this->splitHTMLJustifyFirstLine($text, $forcedir, $remainingWidth);
        if ($justifySplit === null) {
            return null;
        }

        return $this->renderHTMLTextSplitLine(
            $hrc,
            $key,
            $justifySplit,
            $lineWordSpacing,
            $text,
            $forcedir,
            $breakoutPrefix,
            $tpx,
            $tpy,
            $tpw,
            $tph,
            $appendFragment,
        );
    }

    /**
     * Split a non-justified text fragment with CSS word spacing that overflows the
     * current line, word spacing included, and render each part on its own line,
     * so that every line keeps the word spacing. Returns the produced PDF code, or
     * null when no split applies.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param-out THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     * @param string $text Normalized fragment text.
     * @param string $halign Horizontal alignment.
     * @param bool $customJustify Whether the line uses custom word-spacing justification.
     * @param float $remainingWidth Remaining width on the current line.
     * @param string $forcedir Forced text direction ('R' or '').
     * @param string $breakoutPrefix PDF code emitted by an earlier page break.
     * @param float $tpx Abscissa of upper-left corner.
     * @param float $tpy Ordinate of upper-left corner.
     * @param float $tpw Width.
     * @param float $tph Height.
     * @param ?callable(string):void $appendFragment Optional block-buffer flush sink.
     *
     * @return ?string PDF code when handled, or null to continue normal flow.
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws PdfException
     * @throws \Throwable
     */
    protected function splitHTMLTextWordSpacingOverflow(
        array &$hrc,
        int $key,
        string $text,
        string $halign,
        bool $customJustify,
        float $remainingWidth,
        string $forcedir,
        string $breakoutPrefix,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
        ?callable $appendFragment = null,
    ): ?string {
        $wordSpacing = $this->getHTMLWordSpacing($hrc, $key);
        if (
            $halign === 'J'
            || $customJustify
            || $wordSpacing <= 0.0
            || \trim($text) === ''
            || $this->getHTMLWhiteSpaceMode($hrc, $key) === 'nowrap'
            || $this->isHTMLPreLikeWhiteSpaceMode($hrc, $key)
            || !$this->hasHTMLTextBreakOpportunity($hrc, $key, $text)
        ) {
            return null;
        }

        $split = $this->splitHTMLSpacedFirstLine($text, $forcedir, $remainingWidth, $wordSpacing);
        if ($split === null) {
            return null;
        }

        $storedElm = $hrc['dom'][$key] ?? null;
        $origElm = $this->getHTMLDOMNode($hrc['dom'], $key);
        if ($storedElm === null || $origElm === null) {
            return '';
        }

        // Each line is found from a bounded prefix of the remaining text and rendered
        // on its own; the last part follows the normal flow.
        $out = $breakoutPrefix;
        $rest = $text;
        $prevTextBaseDir = $this->htmlTextBaseDir;
        try {
            while ($split !== null) {
                $out .= $this->renderHTMLTextSplitHead(
                    $hrc,
                    $key,
                    $origElm,
                    $split[0],
                    $split[2],
                    null,
                    $tpx,
                    $tpy,
                    $tpw,
                    $tph,
                    $appendFragment,
                );
                $rest = $split[1];
                $this->htmlTextBaseDir = $this->getHTMLTextBaseDir($text, $forcedir);
                $lineStart = $this->resolveHTMLTextLineStart($hrc, $origElm, $tpx, $tpw);
                $split = $this->splitHTMLSpacedFirstLine($rest, $forcedir, $lineStart['remaining'], $wordSpacing);
            }

            $tailElm = $origElm;
            $tailElm['value'] = $rest;
            $hrc['dom'][$key] = $tailElm;
            $out .= $this->parseHTMLText($hrc, $key, $tpx, $tpy, $tpw, $tph, $appendFragment);
        } finally {
            $this->htmlTextBaseDir = $prevTextBaseDir;
            $hrc['dom'][$key] = $storedElm;
        }

        return $out;
    }

    /**
     * Render the first line of a split text fragment on the current line and the
     * rest from the start of the next line.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param-out THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     * @param array{0: string, 1: string, 2: bool} $split Head, tail, and true when a
     *        word separator ends the head.
     * @param float $headWordSpacing Word spacing that justifies the head.
     * @param string $text Fragment text.
     * @param string $forcedir Forced text direction ('R' or '').
     * @param string $breakoutPrefix PDF code emitted by an earlier page break.
     * @param float $tpx Abscissa of upper-left corner.
     * @param float $tpy Ordinate of upper-left corner.
     * @param float $tpw Width.
     * @param float $tph Height.
     * @param ?callable(string):void $appendFragment Optional block-buffer flush sink.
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
    protected function renderHTMLTextSplitLine(
        array &$hrc,
        int $key,
        array $split,
        float $headWordSpacing,
        string $text,
        string $forcedir,
        string $breakoutPrefix,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
        ?callable $appendFragment,
    ): string {
        $storedElm = $hrc['dom'][$key] ?? null;
        $origElm = $this->getHTMLDOMNode($hrc['dom'], $key);
        if ($storedElm === null || $origElm === null) {
            return '';
        }

        $headOut = $this->renderHTMLTextSplitHead(
            $hrc,
            $key,
            $origElm,
            $split[0],
            $split[2],
            $headWordSpacing,
            $tpx,
            $tpy,
            $tpw,
            $tph,
            $appendFragment,
        );

        $tailElm = $origElm;
        $tailElm['value'] = $split[1];
        $hrc['dom'][$key] = $tailElm;
        $prevTextBaseDir = $this->htmlTextBaseDir;
        $this->htmlTextBaseDir = $this->getHTMLTextBaseDir($text, $forcedir);
        try {
            $tailOut = $this->parseHTMLText($hrc, $key, $tpx, $tpy, $tpw, $tph, $appendFragment);
        } finally {
            $this->htmlTextBaseDir = $prevTextBaseDir;
        }

        $hrc['dom'][$key] = $storedElm;

        return $breakoutPrefix . $headOut . $tailOut;
    }

    /**
     * Render one line of a split text fragment as the value of its node, then move
     * the cursor to the start of the next line. The node value is left set to the line.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param-out THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     * @param THTMLAttrib $origElm Text node.
     * @param string $head Line text.
     * @param bool $separator True when a word separator ends the line.
     * @param ?float $headWordSpacing Word spacing that justifies the line, or null.
     * @param float $tpx Abscissa of upper-left corner.
     * @param float $tpy Ordinate of upper-left corner.
     * @param float $tpw Width.
     * @param float $tph Height.
     * @param ?callable(string):void $appendFragment Optional block-buffer flush sink.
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
    protected function renderHTMLTextSplitHead(
        array &$hrc,
        int $key,
        array $origElm,
        string $head,
        bool $separator,
        ?float $headWordSpacing,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
        ?callable $appendFragment,
    ): string {
        $headElm = $origElm;
        $headElm['value'] = $head;
        $hrc['dom'][$key] = $headElm;
        // The head is a complete line of this single node; its temporary one-line
        // value would make the forward run scan misread the next sibling as sharing
        // this line. Measure the head's ascent from its own font only.
        $prevNoLookahead = $hrc['cellctx']['lineascentnolookahead'];
        $hrc['cellctx']['lineascentnolookahead'] = true;
        $prevHeadWordSpacing = $this->htmlJustifyHeadWordSpacing;
        $this->htmlJustifyHeadWordSpacing = $headWordSpacing;
        $prevTrailWordSeparator = $this->htmlTrailWordSeparator;
        $this->htmlTrailWordSeparator = $separator;
        ++$this->htmlTextHeadDepth;
        try {
            $headOut = $this->parseHTMLText($hrc, $key, $tpx, $tpy, $tpw, $tph, $appendFragment);
        } finally {
            --$this->htmlTextHeadDepth;
            $this->htmlJustifyHeadWordSpacing = $prevHeadWordSpacing;
            $this->htmlTrailWordSeparator = $prevTrailWordSeparator;
            $hrc['cellctx']['lineascentnolookahead'] = $prevNoLookahead;
        }

        $linebottom = $hrc['cellctx']['linebottom'] > 0 ? $hrc['cellctx']['linebottom'] : 0.0;
        $tpy = \max($tpy + $this->getCurrentHTMLLineAdvance($hrc, $key), $linebottom);
        $this->resetHTMLLineCursor($hrc, $tpx, $tpw);

        return $headOut;
    }

    /**
     * Break to the next region when the required height does not fit the
     * remaining region height and there is a region or page to advance to.
     * Open block buffers are flushed before the break and rebased after it.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param float $boxh Required height.
     * @param float $tpx Abscissa of upper-left corner.
     * @param float $tpy Ordinate of upper-left corner.
     * @param float $tpw Width.
     * @param float $tph Height.
     * @param ?callable(string):void $appendFragment Optional block-buffer flush sink.
     *
     * @return string Page-break PDF code, or an empty string when no break occurred.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws \Throwable
     */
    protected function breakHTMLIfHeightDoesNotFit(
        array &$hrc,
        float $boxh,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
        ?callable $appendFragment = null,
    ): string {
        if ($boxh <= 0.0) {
            return '';
        }

        $region = $this->page->getRegion();
        $regiontop = $region['RY'];
        $remaining = $this->getHTMLRemainingHeight($hrc, $tpy);
        $willBreak = $boxh > ($remaining + self::WIDTH_TOLERANCE) && $tpy > ($regiontop + self::WIDTH_TOLERANCE);
        if (!$willBreak || !$this->htmlCanAdvanceRegion()) {
            return '';
        }

        if ($hrc['blockbuf'] !== [] && $appendFragment !== null) {
            $flush = $this->flushOpenBlockBuffers($hrc, $tpy);
            if ($flush !== '') {
                $appendFragment($flush);
            }
        }

        $breakout = $this->breakHTMLIfNeeded($hrc, $boxh, $tpx, $tpy, $tpw, $tph);

        $this->rebaseHTMLBlockBuffers($hrc, $tpy);

        return $breakout;
    }

    /**
     * Page/region overflow guard for plain inline text flow: when the next line
     * does not fit in the remaining region height, break to the next region and
     * re-anchor the line-local geometry. Skipped while a table cell is active
     * (table pagination has its own path) or when the cell has an explicit max
     * height. Open block-level buffers are flushed onto the current page before
     * the break and re-based to the new region top. Returns the page-break PDF
     * code, empty when no break occurred.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param-out THTMLRenderContext $hrc HTML render context.
     * @param float $lineAdvance Current line advance.
     * @param float $tpx Abscissa of upper-left corner.
     * @param float $tpy Ordinate of upper-left corner.
     * @param float $tpw Width.
     * @param float $tph Height.
     * @param float $lineOriginX Line origin abscissa (re-anchored on break).
     * @param float $lineOffset Fragment offset on the line (re-anchored on break).
     * @param float $availableWidth Available line width (re-anchored on break).
     * @param float $remainingWidth Remaining line width (re-anchored on break).
     * @param ?callable(string):void $appendFragment Optional block-buffer flush sink.
     *
     * @return string Page-break PDF code, or an empty string when no break occurred.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws PdfException
     * @throws \Throwable
     */
    protected function breakHTMLTextBeforeLine(
        array &$hrc,
        float $lineAdvance,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
        float &$lineOriginX,
        float &$lineOffset,
        float &$availableWidth,
        float &$remainingWidth,
        ?callable $appendFragment = null,
    ): string {
        if (
            ($hrc['tablestack'] !== [] || $hrc['bcellctx'] !== []) && !$this->isHTMLFragmentingCell($hrc)
            || $hrc['cellctx']['maxheight'] > 0.0
            || $lineAdvance <= 0.0
        ) {
            return '';
        }

        $remaining = $this->getHTMLRemainingHeight($hrc, $tpy);
        $willBreak =
            $lineAdvance > ($remaining + self::WIDTH_TOLERANCE)
            && $tpy > ($this->getHTMLFlowTop($hrc) + self::WIDTH_TOLERANCE)
            && $this->htmlCanAdvanceRegion();

        if ($willBreak && $hrc['blockbuf'] !== [] && $appendFragment !== null) {
            $flush = $this->flushOpenBlockBuffers($hrc, $tpy);
            if ($flush !== '') {
                $appendFragment($flush);
            }
        }

        $breakout = $this->breakHTMLIfNeeded($hrc, $lineAdvance, $tpx, $tpy, $tpw, $tph);

        if ($willBreak) {
            // The cursor moved to a new region: re-anchor the line-local
            // state captured above, or the fragment renders at the
            // previous region's X origin (visible with multi-column
            // regions, where the next region starts at a different X).
            $lineOriginX = $hrc['cellctx']['lineoriginx'];
            $lineOffset = \max(0.0, $tpx - $lineOriginX);
            $availableWidth = $hrc['cellctx']['maxwidth'] > 0 ? $hrc['cellctx']['maxwidth'] : $tpw;
            if ($hrc['cellctx']['maxwidth'] > 0) {
                $remainingWidth = \max(0.0, $tpw);
            } elseif ($tpw > 0) {
                $remainingWidth = $tpw;
            } else {
                $remainingWidth = $availableWidth;
            }
        }

        if ($willBreak && $hrc['blockbuf'] !== []) {
            $this->rebaseHTMLBlockBuffers($hrc, $tpy);
        }

        if ($willBreak && $hrc['tablestack'] !== []) {
            $this->resetHTMLTableStackOnPageBreak($hrc, $tpy);
        }

        return $breakout;
    }

    /**
     * When a continuation fragment's trailing collapsible whitespace is the sole
     * cause of overflow, it is stripped before the wrap check and rendering. The
     * fragment text and width are updated in place; the returned advance is the
     * stripped width, for the caller to move the cursor by.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     * @param string $text Fragment text (trimmed in place when stripped).
     * @param float $fragmentWidth Fragment width (reduced in place when stripped).
     * @param float $lineOffset Fragment offset on the current line.
     * @param float $remainingWidth Remaining width on the current line.
     *
     * @return float Width of the stripped trailing whitespace (0.0 when nothing stripped).
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function stripHTMLTrailingOverflowSpace(
        array &$hrc,
        int $key,
        string &$text,
        float &$fragmentWidth,
        float $lineOffset,
        float $remainingWidth,
    ): float {
        if (
            $lineOffset <= self::WIDTH_TOLERANCE
            || $this->isHTMLPreLikeWhiteSpaceMode($hrc, $key)
            || $fragmentWidth <= ($remainingWidth + self::WIDTH_TOLERANCE)
        ) {
            return 0.0;
        }

        $trailVisMatch = [];
        if (\preg_match('/\s+$/u', $text, $trailVisMatch) !== 1) {
            return 0.0;
        }

        $strippedText = \rtrim($text);
        if ($strippedText === '') {
            return 0.0;
        }

        $visibleWidth = $this->getStringWidth($strippedText);
        if ($visibleWidth > ($remainingWidth + self::WIDTH_TOLERANCE)) {
            return 0.0;
        }

        $trailSpaceAdvance = $fragmentWidth - $visibleWidth;
        $text = $strippedText;
        $fragmentWidth = $visibleWidth;
        return $trailSpaceAdvance;
    }

    /**
     * Resolve whether the current line uses custom word-spacing justification
     * and, if so, the per-space word spacing to apply. For a justified run that
     * starts a line, the greedy (zero word-spacing) line fill is measured and
     * the leftover space distributed over its spaces; the result is cached on
     * the cell context so continuation fragments reuse the same spacing.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param-out THTMLRenderContext $hrc HTML render context.
     * @param int $currentkey Current DOM array key.
     * @param string $halign Horizontal alignment.
     * @param float $fragmentWidth Natural width of the fragment.
     * @param float $lineOffset Fragment offset on the current line.
     * @param float $availableWidth Available line width.
     *
     * @return array{custom: bool, spacing: float}
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function resolveHTMLLineJustification(
        array &$hrc,
        int $currentkey,
        string $halign,
        float $fragmentWidth,
        float $lineOffset,
        float $availableWidth,
    ): array {
        $lineWordSpacing = 0.0;
        $customJustify = false;
        if ($halign === 'J') {
            $runWidth = $this->measureHTMLInlineRunWidth($hrc, $currentkey, $lineOffset);
            $hasFollowingInline = $runWidth > ($fragmentWidth + self::WIDTH_TOLERANCE);
            $hasLineWordSpacing = $hrc['cellctx']['linewordspacing'] > 0.0;
            $customJustify = $hasFollowingInline || $lineOffset > self::WIDTH_TOLERANCE && $hasLineWordSpacing;

            if ($customJustify) {
                if ($lineOffset <= self::WIDTH_TOLERANCE && $this->htmlJustifyHeadWordSpacing !== null) {
                    $lineWordSpacing = $this->htmlJustifyHeadWordSpacing;
                    $hrc['cellctx']['linewordspacing'] = $lineWordSpacing;
                } elseif ($lineOffset <= self::WIDTH_TOLERANCE) {
                    // Measure the greedy (zero word-spacing) fill of the line, then
                    // distribute the leftover over its spaces. The break point is taken
                    // at zero spacing on purpose: word spacing is derived to fill exactly
                    // that content to $availableWidth, so applying it never pushes a word
                    // off the line.
                    $lineMetrics = $this->measureHTMLInlineLineMetrics($hrc, $currentkey, $availableWidth);
                    if (
                        $lineMetrics['wrapped']
                        && (int) $lineMetrics['spaces'] > 0
                        && $lineMetrics['width'] < ($availableWidth - self::WIDTH_TOLERANCE)
                    ) {
                        $lineWordSpacing = ($availableWidth - $lineMetrics['width']) / (int) $lineMetrics['spaces'];
                    }

                    $hrc['cellctx']['linewordspacing'] = $lineWordSpacing;
                } else {
                    $lineWordSpacing = $hrc['cellctx']['linewordspacing'];
                }
            } else {
                $hrc['cellctx']['linewordspacing'] = 0.0;
            }
        }

        return ['custom' => $customJustify, 'spacing' => $lineWordSpacing];
    }

    /**
     * Returns the width (internal points) of the inline content that follows a
     * centered or right-aligned left-to-right text fragment on its last line, when the
     * fragment wraps over more than one line; 0 otherwise.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key      DOM key of the fragment.
     * @param string $text     Fragment text.
     * @param string $forcedir Forced text direction ('R' or '').
     * @param string $align    Render alignment of the fragment.
     * @param float  $width    Render box width.
     * @param float  $offset   First line offset in the render box.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function getHTMLTextLastLineTrail(
        array &$hrc,
        int $key,
        string $text,
        string $forcedir,
        string $align,
        float $width,
        float $offset,
    ): float {
        if ($forcedir === 'R' || !\in_array($align, ['C', 'R', 'c', 'r'], true) || $width <= 0.0) {
            return 0.0;
        }

        $this->getHTMLFontMetric($hrc, $key);
        $ordarr = [];
        $dim = $this->getHTMLDefaultTextDims();
        $this->prepareHTMLText($text, $ordarr, $dim, $forcedir);
        $lines = $this->splitLines($ordarr, $dim, $this->toPoints($width), $this->toPoints($offset));
        if (\count($lines) < 2) {
            return 0.0;
        }

        $last = $lines[\array_key_last($lines)] ?? null;
        if ($last === null || $last['septype'] === 'B') {
            return 0.0;
        }

        // A line break or a block boundary before the next text or image ends the line.
        $numel = \count($hrc['dom']);
        for ($next = $key + 1; $next < $numel; ++$next) {
            $node = $this->getHTMLDOMNode($hrc['dom'], $next);
            if ($node === null || !$node['tag'] || $node['value'] === 'img') {
                break;
            }

            if ($node['block'] || $node['value'] === 'br') {
                return 0.0;
            }
        }

        $lastWidth = $this->toUnit($last['totwidth']);
        $trail = $this->measureHTMLInlineLineMetrics(
            $hrc,
            $key + 1,
            \max(0.0, $width - $lastWidth),
            0.0,
            true,
        )['width'];

        return $this->toPoints($trail);
    }

    /**
     * Resolve the render geometry (origin, width, first-line offset, alignment
     * token and wrap-detection deferral) for a text fragment. Left/justified
     * runs render from the line origin; centered/right runs are positioned by
     * the measured line width when the whole run fits, and fall back to a
     * left-aligned continuation otherwise.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $currentkey Current DOM array key.
     * @param string $halign Horizontal alignment.
     * @param float $lineOriginX Line origin abscissa.
     * @param float $availableWidth Available line width.
     * @param float $lineOffset Fragment offset on the current line.
     * @param float $textIndentOffset CSS text-indent first-line offset.
     * @param bool $customJustify Whether the line uses custom word-spacing justification.
     * @param float $fragmentWidth Natural width of the fragment.
     * @param float $remainingWidth Remaining width on the current line.
     * @param float $curAscent Current font ascent.
     * @param float $lineascent Line ascent.
     * @param string $forcedir Forced text direction ('R' or '').
     *
     * @return array{posx: float, width: float, offset: float, align: string, defer: bool}
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function resolveHTMLTextRenderGeometry(
        array &$hrc,
        int $currentkey,
        string $halign,
        float $lineOriginX,
        float $availableWidth,
        float $lineOffset,
        float $textIndentOffset,
        bool $customJustify,
        float $fragmentWidth,
        float $remainingWidth,
        float $curAscent,
        float $lineascent,
        string $forcedir = '',
    ): array {
        $renderPosX = $lineOriginX;
        $renderWidth = $availableWidth;
        $renderOffset = $lineOffset + $textIndentOffset;
        $renderAlign = $halign;
        if ($customJustify) {
            $renderAlign = 'L';
        }
        $deferWrapDetection = false;
        if (($halign === 'C' || $halign === 'R') && $availableWidth > 0.0) {
            if ($lineOffset > self::WIDTH_TOLERANCE) {
                $renderPosX = $lineOriginX;
                $renderWidth = $availableWidth;
                $renderOffset = $lineOffset + $textIndentOffset;
                // Keep the first continuation chunk adjacent to previous inline text,
                // while preserving center/right alignment on wrapped continuation lines.
                $renderAlign = $halign === 'R' ? 'r' : 'c';
            } elseif ($fragmentWidth <= ($remainingWidth + self::WIDTH_TOLERANCE)) {
                $lineMetrics = $this->measureHTMLInlineLineMetrics($hrc, $currentkey, $availableWidth, 0.0, true);
                $lineWidth = $lineMetrics['width'];
                $runWidth = $this->measureHTMLInlineRunWidth($hrc, $currentkey, $lineOffset);
                $hasFollowingInline = $runWidth > ($fragmentWidth + self::WIDTH_TOLERANCE);
                $isLeadingSmall = ($curAscent + self::WIDTH_TOLERANCE) < $lineascent;
                // A line that wraps right after this fragment is complete: only a
                // measurement that stopped before the following inline content is not.
                $lineWidthCollapsed =
                    $hasFollowingInline
                    && !$lineMetrics['wrapped']
                    && $lineWidth <= ($fragmentWidth + self::WIDTH_TOLERANCE);
                $deferWrapDetection = $hasFollowingInline && $isLeadingSmall;
                // The first line is indented from the start side of the block, which is
                // the right one for an RTL direction. The line is placed by hand here,
                // so the indent is taken out of the box it is placed in.
                $indentWidth = \max(0.0, $availableWidth - $textIndentOffset);
                $indentStart = $forcedir === 'R' ? 0.0 : $textIndentOffset;
                if ($lineWidth > 0.0 && $lineWidth <= ($indentWidth + self::WIDTH_TOLERANCE) && !$lineWidthCollapsed) {
                    $renderPosX =
                        $lineOriginX
                        + $indentStart
                        + match ($halign) {
                            'R' => \max(0.0, $indentWidth - $lineWidth),
                            default => \max(0.0, ($indentWidth - $lineWidth) / 2),
                        };
                    // Use the measured lineWidth for rendering to avoid rounding-induced wraps.
                    // The lineWidth has been verified to fit within indentWidth + self::WIDTH_TOLERANCE tolerance.
                    $renderWidth = \min($lineWidth, $indentWidth);
                    $renderOffset = 0.0;
                    $renderAlign = 'L';
                } elseif ($textIndentOffset > 0.0) {
                    // The indented first line does not fit: hand the run to the text
                    // layer, which shortens the first line at its start side and aligns
                    // the wrapped ones on the full width.
                    $renderPosX = $lineOriginX;
                    $renderWidth = $availableWidth;
                    $renderOffset = $textIndentOffset;
                    $renderAlign = $halign;
                } else {
                    // If the full run does not fit, avoid centering only the first fragment.
                    $renderPosX = $lineOriginX;
                    $renderWidth = $remainingWidth;
                    $renderOffset = 0.0;
                    $renderAlign = 'L';
                }
            }
        }

        return [
            'posx' => $renderPosX,
            'width' => $renderWidth,
            'offset' => $renderOffset,
            'align' => $renderAlign,
            'defer' => $deferWrapDetection,
        ];
    }

    /**
     * Compute the abscissa the cursor advances to after rendering a text
     * fragment: the right edge of its bounding box plus any justification and
     * stripped-trailing-space advances, clamped to an inline-block right edge,
     * and extended by the custom word spacing applied to the fragment's spaces.
     *
     * @param array{x: float, y: float, w: float, h: float} $bbox Rendered text bounding box.
     * @param float $trailjustifyadvance Trailing justified-space advance.
     * @param float $trailSpaceAdvance Stripped trailing collapsible-space advance.
     * @param float $inlineBlockEndX Right edge of an inline-block decoration (0.0 when none).
     * @param float $effectiveWordSpacing Effective word spacing applied to the fragment.
     * @param string $text Rendered fragment text.
     * @param string $forcedir Forced text direction ('R' or '').
     * @param float $renderWidth Render box width.
     * @param float $renderOffset First-line render offset.
     *
     * @return float New cursor abscissa.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function computeHTMLTextAdvanceX(
        array $bbox,
        float $trailjustifyadvance,
        float $trailSpaceAdvance,
        float $inlineBlockEndX,
        float $effectiveWordSpacing,
        string $text,
        string $forcedir,
        float $renderWidth,
        float $renderOffset,
    ): float {
        $tpx = $bbox['x'] + $bbox['w'] + $trailjustifyadvance + $trailSpaceAdvance;
        if ($inlineBlockEndX > 0.0) {
            $tpx = \max($tpx, $inlineBlockEndX);
        }
        if ($effectiveWordSpacing > 0.0) {
            $fragmentSpaces = $this->getHTMLTextFirstLineSpaces(
                $text,
                $forcedir,
                \max(0.0, $renderWidth - $renderOffset),
            );
            if ($fragmentSpaces > 0) {
                $tpx += $effectiveWordSpacing * $fragmentSpaces;
            }
        }

        return $tpx;
    }

    /**
     * Returns the baseline offset of a DOM node in user units (positive values move down).
     * A node without its own offset (text, closing tag) takes the offset of its style source.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     */
    protected function getHTMLBaselineOffset(array &$hrc, int $key): float
    {
        $node = $hrc['dom'][$key] ?? null;
        if (!\is_array($node)) {
            return 0.0;
        }

        $offset = $node['baselineoffset'] ?? null;
        if ($offset === null && !($node['tag'] && $node['opening'])) {
            $srckey = $node['stylesrc'] ?? $node['parent'];
            $offset = $srckey !== $key ? $hrc['dom'][$srckey]['baselineoffset'] ?? null : null;
        }

        if ($offset === null || $offset === 0.0) {
            return 0.0;
        }

        return $this->toUnit($offset);
    }

    /**
     * Process HTML Text (content between tags).
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param-out THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     * @param float  $tpx  Abscissa of upper-left corner.
     * @param float  $tpy  Ordinate of upper-left corner.
     * @param float  $tpw  Width.
     * @param float  $tph  Height.
     * @param ?callable(string):void $appendFragment Optional sink used to
     *        emit the partial flush of any open block-level buffers onto the
     *        current page right before a region/page break, so block-level
     *        backgrounds and borders continue across pages.
     *
     * @SuppressWarnings("PHPMD.UnusedFormalParameter")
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
    protected function parseHTMLText(
        array &$hrc,
        int $key,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
        ?callable $appendFragment = null,
    ): string {
        if ($key < 0) {
            return '';
        }

        $elm = $this->getHTMLDOMNode($hrc['dom'], $key);
        if (!\is_array($elm)) {
            return '';
        }

        $nodeValue = $elm['value'];
        $text = $this->normalizeHTMLText($hrc, $nodeValue, $key);
        if ($text === '') {
            return '';
        }

        // Fragment text before any collapsible space is removed from its ends.
        $sourceText = $text;

        $preLineOut = $this->splitHTMLTextPreLineNewline($hrc, $key, $text, $tpx, $tpy, $tpw, $tph, $appendFragment);
        if ($preLineOut !== null) {
            return $preLineOut;
        }

        [$forcedir, $halign] = $this->resolveHTMLTextDirection($elm);
        $lineStart = $this->resolveHTMLTextLineStart($hrc, $elm, $tpx, $tpw);

        if (!$this->stripHTMLTextLineStartSpace($hrc, $key, $text, $lineStart)) {
            return '';
        }

        $hrc['currentkey'] = $key;

        $out = $this->getHTMLTextPrefix($hrc, $key);

        $line = $this->resolveHTMLTextLineMetrics($hrc, $key, $lineStart);
        $breakoutPrefix = $this->breakHTMLTextLineStart($hrc, $line, $tpx, $tpy, $tpw, $tph, $appendFragment);

        $verticalFitOut = $this->splitHTMLTextForVerticalFit(
            $hrc,
            $key,
            $text,
            $forcedir,
            $halign,
            $line['advance'],
            $elm,
            $breakoutPrefix,
            $tpx,
            $tpy,
            $tpw,
            $tph,
            $appendFragment,
        );
        if ($verticalFitOut !== null) {
            return $verticalFitOut;
        }

        $out = $breakoutPrefix . $this->getHTMLTextPrefix($hrc, $key);

        // The pending start edges of the elements opened before the fragment are
        // reserved ahead of its text, as a first-line indent.
        $lead = $this->getHTMLInlinePendingStart($hrc);
        if ($lead > 0.0) {
            $line['indent'] += $lead;
            $line['remaining'] = \max(0.0, $line['remaining'] - $lead);
        }

        $fit = $this->fitHTMLTextFragment($hrc, $key, $text, $forcedir, $halign, $tpx, $tpy, $tpw, $line);
        if ($fit === null) {
            return '';
        }

        [$fragmentWidth, $trailSpaceAdvance, $lineBoxTail, $lineBoxSeparator] = $fit;

        $justification = $this->resolveHTMLLineJustification(
            $hrc,
            $key,
            $halign,
            $fragmentWidth,
            $line['offset'],
            $line['available'] - $lead,
        );

        // A single getTextCell render shares one word spacing across all of its
        // visual lines. Split a justified run that overflows the current line at
        // the first visual line break and render each part on its own line, where
        // the word spacing is recomputed for that line's full content. Only plain,
        // wrappable text is split; head and tail are both strictly shorter than
        // the input, so the recursion terminates.
        $justifyOut = $this->splitHTMLTextJustifyOverflow(
            $hrc,
            $key,
            $text,
            $halign,
            $justification['custom'],
            $justification['spacing'],
            $fragmentWidth,
            $line['remaining'],
            $forcedir,
            $breakoutPrefix,
            $tpx,
            $tpy,
            $tpw,
            $tph,
            $appendFragment,
        );
        if ($justifyOut !== null) {
            return $justifyOut;
        }

        // A run with CSS word spacing that wraps is rendered one line at a time, so
        // that every line keeps the word spacing.
        $spacingOut = $this->splitHTMLTextWordSpacingOverflow(
            $hrc,
            $key,
            $text,
            $halign,
            $justification['custom'],
            $line['remaining'],
            $forcedir,
            $breakoutPrefix,
            $tpx,
            $tpy,
            $tpw,
            $tph,
            $appendFragment,
        );
        if ($spacingOut !== null) {
            return $spacingOut;
        }

        $render = $this->layoutHTMLTextFragment(
            $hrc,
            $key,
            $text,
            $forcedir,
            $halign,
            $fragmentWidth,
            $trailSpaceAdvance,
            $justification,
            $line,
            $lineBoxTail,
            $lineBoxSeparator,
            $tpx,
            $tpy,
            $tpw,
        );
        if ($render === null) {
            return $out;
        }

        return $this->drawHTMLTextFragment(
            $hrc,
            $key,
            $elm,
            $text,
            $sourceText,
            $forcedir,
            $line,
            $render,
            $out,
            $lineBoxTail,
            $lineBoxSeparator,
            $tpx,
            $tpy,
            $tpw,
            $tph,
            $appendFragment,
        );
    }

    /**
     * Remove the collapsible spaces at the start of a line from a text fragment.
     * Returns false when nothing is left to render; a whitespace-only fragment that
     * follows text is then a word break before the next one.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     * @param string $text Fragment text, updated.
     * @param array{
     *     originx: float,
     *     offset: float,
     *     available: float,
     *     remaining: float,
     *     follows: bool,
     *     indent: float,
     * } $lineStart Line start (see resolveHTMLTextLineStart()).
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function stripHTMLTextLineStartSpace(array &$hrc, int $key, string &$text, array $lineStart): bool
    {
        // In normal HTML flow, collapsible spaces at line start are ignored.
        // Keeping them would shift the first visible fragment and defeat
        // center/right alignment for wrapped inline runs.
        if (!$this->isHTMLPreLikeWhiteSpaceMode($hrc, $key) && $lineStart['offset'] <= self::WIDTH_TOLERANCE) {
            if (\trim($text) === '') {
                $this->htmlLeadWordSeparator = $this->htmlLeadWordSeparator || $lineStart['follows'];
                return false;
            }

            $text = \ltrim($text);
            if ($text === '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Fit a text fragment on the current line: strip a trailing space that overflows
     * it, move the fragment to the next line when it cannot start on this one, and
     * split the first line off a fragment that wraps after taller content. Returns
     * null when nothing is left to render.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     * @param string $text Fragment text, updated.
     * @param string $forcedir Forced text direction ('R' or '').
     * @param string $halign Horizontal alignment.
     * @param float $tpx Abscissa of upper-left corner.
     * @param float $tpy Ordinate of upper-left corner.
     * @param float $tpw Width.
     * @param THTMLTextLine $line Line state, reset on a forced wrap.
     *
     * @return ?array{0: float, 1: float, 2: ?string, 3: bool} Fragment width, width of
     *         the stripped trailing space, text after the first line or null, and
     *         true when spaces separate the two parts.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws \Throwable
     */
    protected function fitHTMLTextFragment(
        array &$hrc,
        int $key,
        string &$text,
        string $forcedir,
        string $halign,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        array &$line,
    ): ?array {
        $fragmentWidth = $this->getStringWidth($text);

        $trailSpaceAdvance = $this->stripHTMLTrailingOverflowSpace(
            $hrc,
            $key,
            $text,
            $fragmentWidth,
            $line['offset'],
            $line['remaining'],
        );

        if (!$this->preWrapHTMLText($hrc, $key, $text, $fragmentWidth, $forcedir, $tpx, $tpy, $tpw, $line)) {
            return null;
        }

        // A left-aligned fragment that wraps after taller content on the current line
        // renders its first line here and the rest from the start of the next line.
        [$lineBoxTail, $lineBoxSeparator] = $this->splitHTMLTextLineBoxHead(
            $hrc,
            $key,
            $text,
            $fragmentWidth,
            $halign,
            $forcedir,
            $line,
        );

        return [$fragmentWidth, $trailSpaceAdvance, $lineBoxTail, $lineBoxSeparator];
    }

    /**
     * Draw a text fragment with its word separators and finish it (see
     * finishHTMLTextFragment()).
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param-out THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     * @param THTMLAttrib $elm Text node.
     * @param string $text Fragment text.
     * @param string $sourceText Fragment text before its edge spaces are removed.
     * @param string $forcedir Forced text direction ('R' or '').
     * @param THTMLTextLine $line Line state.
     * @param THTMLTextRender $render Render box of the text.
     * @param string $out PDF code that precedes the text.
     * @param ?string $lineBoxTail Text split off the fragment, or null.
     * @param bool $lineBoxSeparator True when spaces separate the split text.
     * @param float $tpx Abscissa of upper-left corner.
     * @param float $tpy Ordinate of upper-left corner.
     * @param float $tpw Width.
     * @param float $tph Height.
     * @param ?callable(string):void $appendFragment Optional current page sink.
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
    protected function drawHTMLTextFragment(
        array &$hrc,
        int $key,
        array $elm,
        string $text,
        string $sourceText,
        string $forcedir,
        array $line,
        array $render,
        string $out,
        ?string $lineBoxTail,
        bool $lineBoxSeparator,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
        ?callable $appendFragment,
    ): string {
        // Inline width probes may switch the active font while scanning following nodes.
        // Re-sync the active font metric for accurate glyph placement.
        $this->getHTMLFontMetric($hrc, $key);

        [$leadSeparator, $trailSeparator] = $this->resolveHTMLTextWordSeparators(
            $hrc,
            $key,
            $sourceText,
            $text,
            $line['follows'],
            $lineBoxTail,
            $lineBoxSeparator,
        );
        $out .= $this->renderHTMLTextCell(
            $elm,
            $elm['fontstyle'],
            $text,
            $forcedir,
            $render,
            $leadSeparator,
            $trailSeparator,
            $render['lasttrail'],
            $line['offset'] > self::WIDTH_TOLERANCE,
            $line['follows'],
        );

        return $this->finishHTMLTextFragment(
            $hrc,
            $key,
            $elm,
            $text,
            $forcedir,
            $line,
            $render,
            $out,
            $lineBoxTail,
            $tpx,
            $tpy,
            $tpw,
            $tph,
            $appendFragment,
        );
    }

    /**
     * Returns the forced direction and the horizontal alignment of a text fragment.
     * The initial text-align is 'start', which is the right edge of an RTL element.
     *
     * @param THTMLAttrib $elm Text node.
     *
     * @return array{0: string, 1: string}
     */
    protected function resolveHTMLTextDirection(array $elm): array
    {
        $forcedir = $elm['dir'] === 'rtl' ? 'R' : '';
        if ($elm['align'] === '') {
            $halign = $forcedir === 'R' ? 'R' : 'L';
        } else {
            $halign = (string) $elm['align'];
        }

        if ($forcedir === '') {
            $forcedir = $this->htmlTextBaseDir;
        }

        return [$forcedir, $halign];
    }

    /**
     * Add the font ascent and height, the line ascent and the line advance of a text
     * fragment to its line start.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     * @param array{
     *     originx: float,
     *     offset: float,
     *     available: float,
     *     remaining: float,
     *     follows: bool,
     *     indent: float,
     * } $start Line start (see resolveHTMLTextLineStart()).
     *
     * @return THTMLTextLine
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws \Throwable
     */
    protected function resolveHTMLTextLineMetrics(array &$hrc, int $key, array $start): array
    {
        $curfont = $this->font->getCurrentFont();
        $curAscent = $this->toUnit($curfont['ascent']);
        $curHeight = $this->toUnit($curfont['height']);
        $lineascent = $this->resolveHTMLTextLineAscent($hrc, $key, $start['offset'], $start['remaining'], $curAscent);

        return [
            'originx' => $start['originx'],
            'offset' => $start['offset'],
            'available' => $start['available'],
            'remaining' => $start['remaining'],
            'follows' => $start['follows'],
            'indent' => $start['indent'],
            'curascent' => $curAscent,
            'curheight' => $curHeight,
            'ascent' => $lineascent,
            'advance' => $this->getHTMLLineAdvance($hrc, $key),
        ];
    }

    /**
     * Break to the next region when the line of a text fragment does not fit. At line
     * start the whole line is fitted, including taller inline boxes and fragments
     * that share it.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param THTMLTextLine $line Line state, re-anchored after a break.
     * @param float $tpx Abscissa of upper-left corner.
     * @param float $tpy Ordinate of upper-left corner.
     * @param float $tpw Width.
     * @param float $tph Height.
     * @param ?callable(string):void $appendFragment Optional current page sink.
     *
     * @return string PDF code of the break.
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws PdfException
     * @throws \Throwable
     */
    protected function breakHTMLTextLineStart(
        array &$hrc,
        array &$line,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
        ?callable $appendFragment,
    ): string {
        $lineFitH = $line['advance'];
        if ($line['offset'] <= self::WIDTH_TOLERANCE && $line['ascent'] > $line['curascent']) {
            $lineFitH += $line['ascent'] - $line['curascent'];
        }

        return $this->breakHTMLTextBeforeLine(
            $hrc,
            $lineFitH,
            $tpx,
            $tpy,
            $tpw,
            $tph,
            $line['originx'],
            $line['offset'],
            $line['available'],
            $line['remaining'],
            $appendFragment,
        );
    }

    /**
     * Split the first line off a left-aligned fragment that wraps after taller content
     * on the current line, so the rest renders from the start of the next line.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     * @param string $text Fragment text, set to its first line when split.
     * @param float $fragmentWidth Fragment width, updated when split.
     * @param string $halign Horizontal alignment.
     * @param string $forcedir Forced text direction ('R' or '').
     * @param THTMLTextLine $line Line state.
     *
     * @return array{0: ?string, 1: bool} Text after the first line, or null when the
     *         fragment is not split, and true when spaces separate the two parts.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function splitHTMLTextLineBoxHead(
        array &$hrc,
        int $key,
        string &$text,
        float &$fragmentWidth,
        string $halign,
        string $forcedir,
        array $line,
    ): array {
        if (
            $line['offset'] > self::WIDTH_TOLERANCE
            && (
                $line['ascent'] > ($line['curascent'] + self::WIDTH_TOLERANCE)
                || $hrc['cellctx']['lineadvance'] > ($line['advance'] + self::WIDTH_TOLERANCE)
            )
            && $this->canSplitHTMLTextLineBox($hrc, $key, $text, $halign, $forcedir, $fragmentWidth, $line['remaining'])
        ) {
            $headSplit = $this->splitHTMLJustifyFirstLine($text, $forcedir, $line['remaining']);
            if (
                $headSplit !== null
                && $this->getStringWidth($headSplit[0]) <= ($line['remaining'] + self::WIDTH_TOLERANCE)
            ) {
                [$text, $lineBoxTail, $lineBoxSeparator] = $headSplit;
                $fragmentWidth = $this->getStringWidth($text);
                return [$lineBoxTail, $lineBoxSeparator];
            }
        }

        return [null, false];
    }

    /**
     * Resolve the word spacing and the render box of a text fragment, strip the edge
     * spaces of a justified line, and split the last line off a fragment that shares
     * it with taller content. Returns null when the fragment of a justified line is
     * only spaces: the cursor then moves past them.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     * @param string $text Fragment text, updated.
     * @param string $forcedir Forced text direction ('R' or '').
     * @param string $halign Horizontal alignment.
     * @param float $fragmentWidth Fragment width.
     * @param float $trailSpaceAdvance Width of the stripped trailing space.
     * @param array{custom: bool, spacing: float} $justification Line justification.
     * @param THTMLTextLine $line Line state.
     * @param ?string $lineBoxTail Set to the last line text when it is split.
     * @param bool $lineBoxSeparator Set to true when spaces separate the last line.
     * @param float $tpx Abscissa of upper-left corner.
     * @param float $tpy Ordinate of upper-left corner.
     * @param float $tpw Width.
     *
     * @return ?THTMLTextRender
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws \Throwable
     */
    protected function layoutHTMLTextFragment(
        array &$hrc,
        int $key,
        string &$text,
        string $forcedir,
        string $halign,
        float $fragmentWidth,
        float $trailSpaceAdvance,
        array $justification,
        array $line,
        ?string &$lineBoxTail,
        bool &$lineBoxSeparator,
        float &$tpx,
        float $tpy,
        float &$tpw,
    ): ?array {
        $customJustify = $justification['custom'];
        $lineWordSpacing = $justification['spacing'];

        $nodeWordSpacing = $this->getHTMLWordSpacing($hrc, $key);
        $effectiveWordSpacing = $customJustify ? $lineWordSpacing : $nodeWordSpacing;
        if (
            !$customJustify
            && $halign !== 'J'
            && $effectiveWordSpacing > 0.0
            && $fragmentWidth > ($line['remaining'] + self::WIDTH_TOLERANCE)
            && $this->getHTMLWhiteSpaceMode($hrc, $key) !== 'nowrap'
            && $this->hasHTMLTextBreakOpportunity($hrc, $key, $text)
        ) {
            // Avoid wrapped non-justified lines being stretched as justified
            // when CSS word-spacing is present.
            $effectiveWordSpacing = 0.0;
        }

        $geometry = $this->resolveHTMLTextRenderGeometry(
            $hrc,
            $key,
            $halign,
            $line['originx'],
            $line['available'],
            $line['offset'],
            $line['indent'],
            $customJustify,
            $fragmentWidth,
            $line['remaining'],
            $line['curascent'],
            $line['ascent'],
            $forcedir,
        );
        $renderPosX = $geometry['posx'];
        $renderWidth = $geometry['width'];
        $renderOffset = $geometry['offset'];
        $renderAlign = $geometry['align'];
        $deferWrapDetection = $geometry['defer'];

        $trailjustifyadvance = 0.0;
        if ($customJustify && $lineWordSpacing > 0.0) {
            $trailjustifyadvance = $this->stripHTMLJustifiedEdgeSpaces($text, $renderOffset, $lineWordSpacing);
            if ($text === '') {
                $tpx = $line['originx'] + $renderOffset + $trailjustifyadvance;
                if ($hrc['cellctx']['maxwidth'] > 0) {
                    $tpw = \max(0.0, $hrc['cellctx']['maxwidth'] - ($tpx - $hrc['cellctx']['originx']));
                }

                // The whitespace-only fragment is a word break before the next one.
                $this->htmlLeadWordSeparator = $this->htmlLeadWordSeparator || $line['follows'];
                return null;
            }
        }

        // A left-aligned fragment whose last line is shared with taller content renders
        // its other lines here and the last line from the start of the next line.
        if (
            $lineBoxTail === null
            && !$customJustify
            && $this->canSplitHTMLTextLineBox($hrc, $key, $text, $halign, $forcedir, $fragmentWidth, $line['remaining'])
        ) {
            $tailSplit = $this->splitHTMLTextLastLine($hrc, $key, $text, $forcedir, $renderWidth, $renderOffset);
            if ($tailSplit !== null) {
                [$text, $lineBoxTail, $lineBoxSeparator] = $tailSplit;
            }
        }

        $renderStartX = $renderPosX + $renderOffset;
        $baselineOffset = $this->getHTMLBaselineOffset($hrc, $key);
        $renderStartY = $tpy + ($line['ascent'] - $line['curascent']);
        $renderStartY += $baselineOffset;
        $lineSpace = $line['advance'] > 0.0 ? $line['advance'] - $line['curheight'] : 0.0;

        // When trailing collapsible space was stripped, widen the render box by the
        // stripped amount so that splitLines inside getTextCell does not squeeze the
        // visible text at the floating-point boundary.
        if ($trailSpaceAdvance > 0.0) {
            $renderWidth += $trailSpaceAdvance;
        }

        if ($this->getHTMLWhiteSpaceMode($hrc, $key) === 'nowrap') {
            // Disable line wraps for nowrap runs even when they exceed available width.
            $nowrapWidth = $renderOffset + $this->getStringWidth($text) + self::WIDTH_TOLERANCE;
            if ($nowrapWidth > $renderWidth) {
                $renderWidth = $nowrapWidth;
            }
        }

        $lastLineTrail = $this->getHTMLTextLastLineTrail(
            $hrc,
            $key,
            $text,
            $forcedir,
            $renderAlign,
            $renderWidth,
            $renderOffset,
        );

        return [
            'x' => $renderPosX,
            'y' => $renderStartY,
            'w' => $renderWidth,
            'offset' => $renderOffset,
            'linespace' => $lineSpace,
            'align' => $renderAlign,
            'wordspacing' => $effectiveWordSpacing,
            'startx' => $renderStartX,
            'baseline' => $baselineOffset,
            'defer' => $deferWrapDetection,
            'trailjustify' => $trailjustifyadvance,
            'trailspace' => $trailSpaceAdvance,
            'lasttrail' => $lastLineTrail,
        ];
    }

    /**
     * Finish a rendered text fragment: detect a wrapped render, draw the inline
     * background, border and link annotation, move the cursor after the text and
     * render the last line split off the fragment.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param-out THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     * @param THTMLAttrib $elm Text node.
     * @param string $text Rendered text.
     * @param string $forcedir Forced text direction ('R' or '').
     * @param THTMLTextLine $line Line state.
     * @param THTMLTextRender $render Render box of the text.
     * @param string $out PDF code of the text.
     * @param ?string $lineBoxTail Last line text split off the fragment, or null.
     * @param float $tpx Abscissa of upper-left corner.
     * @param float $tpy Ordinate of upper-left corner.
     * @param float $tpw Width.
     * @param float $tph Height.
     * @param ?callable(string):void $appendFragment Optional current page sink.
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
    protected function finishHTMLTextFragment(
        array &$hrc,
        int $key,
        array $elm,
        string $text,
        string $forcedir,
        array $line,
        array $render,
        string $out,
        ?string $lineBoxTail,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
        ?callable $appendFragment,
    ): string {
        $bbox = $this->getLastBBox();
        $wrapThreshold = \max(self::WIDTH_TOLERANCE, $line['advance'] - self::WIDTH_TOLERANCE);
        $wrapped = ($bbox['y'] - $render['y']) >= $wrapThreshold;
        if (!$render['defer']) {
            // A single-line render still spans the font's natural glyph box,
            // which exceeds the line advance when a compact CSS line-height is
            // set; only a height beyond both indicates a multi-line wrap.
            $wrapped = $wrapped || $bbox['h'] > (\max($line['advance'], $line['curheight']) + self::WIDTH_TOLERANCE);
        }

        $decoration = $this->resolveHTMLInlineDecoration($hrc, $elm);
        $owner = $decoration['owner'];
        $edges = $this->getHTMLInlineFragmentEdges($hrc, $key, $owner, $lineBoxTail);
        $slices = $this->getHTMLInlineSlices($bbox, $wrapped);
        if (\count($slices) === 1 && $render['wordspacing'] > 0.0) {
            // A custom-justified run is drawn with a Tw word spacing that the
            // natural width of its box does not include.
            $slices[0]['w'] +=
                $render['wordspacing']
                * $this->getHTMLTextFirstLineSpaces($text, $forcedir, \max(0.0, $render['w'] - $render['offset']));
        }
        $rects = $this->getHTMLInlineSliceRects(
            $slices,
            $decoration['padding'],
            $edges['start'],
            $edges['end'],
            $decoration['rtl'],
            $decoration['ibminw'],
            $this->getHTMLInlinePaintedBorderWidth($hrc, $key, $decoration['border'], $decoration['inlineblock']),
        );
        $radii = $this->getHTMLInlineSliceRadii(
            $decoration['radius'],
            $rects,
            $edges['start'],
            $edges['end'],
            $decoration['rtl'],
        );
        $lastRect = $rects[\count($rects) - 1] ?? $bbox;
        $inlineBlockEndX = $decoration['ibminw'] > 0.0 ? $lastRect['x'] + $lastRect['w'] : 0.0;

        $background = $this->getHTMLInlineBoxFill($decoration['bgcolor'], $rects, $radii);

        $inlineBorder = $this->buildHTMLInlineBorder(
            $hrc,
            $key,
            $decoration['border'],
            $rects,
            $radii,
            $edges['start'],
            $edges['end'],
            $decoration['rtl'],
            $decoration['inlineblock'],
        );
        $this->startHTMLInlineBoxes($hrc, $owner);

        foreach ($this->getHTMLTextLinkBoxes($bbox, $wrapped) as $linkBox) {
            $this->addHTMLLinkAnnotation($hrc, $linkBox['x'], $linkBox['y'], $linkBox['w'], $linkBox['h']);
        }

        if ($wrapped) {
            // Re-anchor the line cursor to the last visual line produced by the
            // multi-line getTextCell render, so that immediately following inline
            // content (for example "(" + <em>...</em>) keeps flowing on the same
            // last line instead of being pushed to a fresh empty line.
            $this->resetHTMLLineCursor($hrc, $tpx, $tpw);
            $tpy = $bbox['y'] - $render['baseline'] - ($line['ascent'] - $line['curascent']);
            $hrc['cellctx']['lineascent'] = $line['ascent'];
        }

        $tpx = $this->computeHTMLTextAdvanceX(
            $bbox,
            $render['trailjustify'],
            $render['trailspace'],
            $inlineBlockEndX,
            $render['wordspacing'],
            $text,
            $forcedir,
            $render['w'],
            $render['offset'],
        );
        $this->updateHTMLLineAdvance($hrc, $line['advance']);
        $linebottom = $bbox['y'] + $bbox['h'];
        if ($wrapped || $hrc['cellctx']['linebottom'] <= 0 || $linebottom > $hrc['cellctx']['linebottom']) {
            $hrc['cellctx']['linebottom'] = $linebottom;
        }

        if ($hrc['cellctx']['maxwidth'] > 0) {
            $tpw = \max(0.0, $hrc['cellctx']['maxwidth'] - ($tpx - $hrc['cellctx']['originx']));
        }
        $hrc['cellctx']['linewrapped'] = $wrapped;

        return $this->renderHTMLTextLineBoxTail(
            $hrc,
            $key,
            $lineBoxTail,
            $forcedir,
            $this->tagPdfUaArtifactContent($background) . $out . $this->tagPdfUaArtifactContent($inlineBorder),
            $tpx,
            $tpy,
            $tpw,
            $tph,
            $appendFragment,
        );
    }

    /**
     * Return the link areas of the last rendered text fragment: one per line for a
     * wrapped fragment, otherwise the fragment box widened to the drawn width of its
     * line, word spacing included.
     *
     * @param TBBox $bbox Bounding box of the fragment.
     * @param bool $wrapped True when the fragment wrapped.
     *
     * @return list<TBBox>
     */
    protected function getHTMLTextLinkBoxes(array $bbox, bool $wrapped): array
    {
        $lines = $this->htmlTextLineBBoxes;
        if ($wrapped && \count($lines) > 1) {
            return $lines;
        }

        if (\count($lines) === 1) {
            $line = $lines[0];
            $bbox['w'] = \max($bbox['w'], $line['x'] + $line['w'] - $bbox['x']);
        }

        return [$bbox];
    }

    /**
     * Render a text fragment with getTextCell(): set the word separators, the
     * last-line trail and the mid-line flag of the text layer for the call, then
     * record the word break it writes and tag the content in PDF/UA mode.
     *
     * @param THTMLAttrib $elm Text node.
     * @param string $style Font style.
     * @param string $text Fragment text.
     * @param string $forcedir Forced text direction ('R' or '').
     * @param THTMLTextRender $box Render box, offset, line spacing, alignment and word spacing.
     * @param bool $leadSeparator Whether a word separator is written before the text.
     * @param bool $trailSeparator Whether a word separator is written after the text.
     * @param float $lastLineTrail Width that follows the last line of the fragment.
     * @param bool $midLine Whether the fragment starts after text on the same line.
     * @param bool $followsText Whether text precedes the fragment in the block.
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
    protected function renderHTMLTextCell(
        array $elm,
        string $style,
        string $text,
        string $forcedir,
        array $box,
        bool $leadSeparator,
        bool $trailSeparator,
        float $lastLineTrail,
        bool $midLine,
        bool $followsText,
    ): string {
        $prevSoftHyphen = $this->htmlRenderSoftHyphen;
        $textout = '';
        $actualText = '';
        $elmStroke = $elm['stroke'];
        $elmFill = $elm['fill'];
        $elmClip = $elm['clip'];
        if ($this->isTaggedMode()) {
            $ordarr = [];
            $dim = self::DIM_DEFAULT;
            $this->prepareText($text, $ordarr, $dim, $forcedir);
            $actualText = $this->getActualTextForOrdarr($ordarr);
            if ($actualText !== '') {
                $actualText = ($leadSeparator ? ' ' : '') . $actualText . ($trailSeparator ? ' ' : '');
            }
        }
        // When this fragment is the head of a paragraph split across regions or
        // bands, its final visual line is not the paragraph's last line (the
        // remainder flows into the next region), so it must be justified like any
        // interior line rather than left ragged. jlast === false justifies the
        // last line too.
        $jlastRender = !$this->htmlJustifyContinuationLine;
        $this->htmlRenderSoftHyphen = true;
        $prevLeadSeparator = $this->textLeadSeparator;
        $prevTrailSeparator = $this->textTrailSeparator;
        $prevOffsetFromLeft = $this->textOffsetFromLeft;
        $prevLastLineTrail = $this->textLastLineTrail;
        $this->textLeadSeparator = $leadSeparator;
        $this->textTrailSeparator = $trailSeparator;
        $this->textLastLineTrail = $lastLineTrail;
        // A fragment that starts mid-line follows the text already placed at its left.
        $this->textOffsetFromLeft = $midLine;
        $glyphLines = $this->textGlyphLines;
        $prevLineBBoxes = $this->textLineBBoxes;
        $this->textLineBBoxes = [];
        try {
            $textout = $this->getTextCell(
                $text,
                $box['x'],
                $box['y'],
                $box['w'],
                0,
                $box['offset'],
                $box['linespace'],
                'T',
                $box['align'],
                static::ZEROCELL,
                [],
                $elmStroke,
                $box['wordspacing'],
                0,
                0,
                $jlastRender,
                $elmFill,
                $elmStroke > 0,
                \str_contains($style, 'U'),
                \str_contains($style, 'D'),
                \str_contains($style, 'O'),
                $elmClip,
                false,
                $forcedir,
            );
        } finally {
            $this->htmlTextLineBBoxes = $this->textLineBBoxes;
            $this->textLineBBoxes = $prevLineBBoxes;
            $this->htmlRenderSoftHyphen = $prevSoftHyphen;
            $this->textLeadSeparator = $prevLeadSeparator;
            $this->textTrailSeparator = $prevTrailSeparator;
            $this->textOffsetFromLeft = $prevOffsetFromLeft;
            $this->textLastLineTrail = $prevLastLineTrail;
        }

        if ($this->textGlyphLines > $glyphLines) {
            $this->htmlWordBreakWritten = $trailSeparator || \rtrim($text) !== $text;
        } elseif ($followsText && \trim($text) === '') {
            // The whitespace-only fragment was wrapped away: it is a word break
            // before the next fragment.
            $this->htmlLeadWordSeparator = true;
        }

        if ($textout !== '' && $this->isTaggedMode()) {
            $textout = $this->tagPdfUaTextContent($textout, $this->page->getPageId(), $actualText);
        }

        return $textout;
    }

    /**
     * Resolve the line origin, offset and widths of a text fragment, whether text
     * precedes it in the block, and the first-line indent it applies.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param THTMLAttrib $elm Text node.
     * @param float $tpx Abscissa of the text cursor.
     * @param float $tpw Width.
     *
     * @return array{
     *     originx: float,
     *     offset: float,
     *     available: float,
     *     remaining: float,
     *     follows: bool,
     *     indent: float,
     * }
     */
    protected function resolveHTMLTextLineStart(array &$hrc, array $elm, float $tpx, float $tpw): array
    {
        $blockOriginX = $hrc['cellctx']['originx'];
        $lineOriginX = $hrc['cellctx']['lineoriginx'];
        if ($tpx <= ($blockOriginX + self::WIDTH_TOLERANCE)) {
            $lineOriginX = $blockOriginX;
            $hrc['cellctx']['lineoriginx'] = $lineOriginX;
        }
        $lineOffset = $tpx - $lineOriginX;
        $availableWidth = $hrc['cellctx']['maxwidth'] > 0 ? $hrc['cellctx']['maxwidth'] : $tpw;
        if ($hrc['cellctx']['maxwidth'] > 0) {
            $remainingWidth = \max(0.0, $tpw);
        } elseif ($tpw > 0) {
            $remainingWidth = $tpw;
        } else {
            $remainingWidth = $availableWidth;
        }

        $parentElm = $elm['tag'] ? null : $this->getHTMLDOMNode($hrc['dom'], $elm['parent']);
        if ($parentElm !== null) {
            $parentDisplayRaw = $parentElm['display'];
            $parentDisplay = \strtolower(\trim($parentDisplayRaw));
            if ($parentDisplay === 'inline-block' && $parentElm['width'] > 0.0) {
                $inlineOriginX = $parentElm['x'];
                $inlineWidth = $parentElm['width'];
                $localOffset = \max(0.0, $tpx - $inlineOriginX);

                $lineOriginX = $inlineOriginX;
                $hrc['cellctx']['lineoriginx'] = $lineOriginX;
                $lineOffset = $localOffset;
                $availableWidth = \min($availableWidth, $inlineWidth);
                $remainingWidth = \max(0.0, $availableWidth - $lineOffset);
            }
        }

        // Text already rendered in the block, on this line or on a previous one.
        $followsText = $lineOffset > self::WIDTH_TOLERANCE || $hrc['cellctx']['textindentapplied'];

        // Extract CSS text-indent for first-line offset (will be passed to getTextCell).
        // Positive values create a first-line indent; negative values create a hanging indent.
        // The text-indent is applied only to the first line by splitLines when used as offset parameter.
        // The block's first-line inset, if any, reserves inline space ahead of the text on
        // the same line and adds to the indent.
        $textIndentOffset = 0.0;
        if ($lineOffset <= self::WIDTH_TOLERANCE && !$hrc['cellctx']['textindentapplied'] && $availableWidth > 0.0) {
            // The indent shortens the first line from the start side of the block, which
            // the text layer resolves from the alignment, so the value stays positive.
            $textIndentOffset = $elm['text-indent'] + $hrc['cellctx']['firstlineinset'];
            $hrc['cellctx']['textindentapplied'] = true;
            $hrc['cellctx']['firstlineinset'] = 0.0;
        }

        return [
            'originx' => $lineOriginX,
            'offset' => $lineOffset,
            'available' => $availableWidth,
            'remaining' => $remainingWidth,
            'follows' => $followsText,
            'indent' => $textIndentOffset,
        ];
    }

    /**
     * Return the ascent of the current line, at least the ascent of the current font,
     * and store it in the cell context.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $currentkey DOM array key of the text node.
     * @param float $lineOffset Offset of the text from the line origin.
     * @param float $remainingWidth Width left on the line.
     * @param float $curAscent Ascent of the current font.
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws PdfException
     * @throws \Throwable
     */
    protected function resolveHTMLTextLineAscent(
        array &$hrc,
        int $currentkey,
        float $lineOffset,
        float $remainingWidth,
        float $curAscent,
    ): float {
        // A justified line emitted by splitHTMLTextJustifyOverflow is a complete
        // single-node line, so the forward run scan cannot see where the node ends.
        // Skip the look-ahead for such lines: their ascent is the node's own, and a
        // taller sibling that lands here raises the line height through its own
        // render.
        $skipAscent =
            ($lineOffset <= self::WIDTH_TOLERANCE || $hrc['cellctx']['lineascent'] <= 0)
            && !$hrc['cellctx']['lineascentnolookahead'];
        if ($skipAscent) {
            $lineascent = $this->measureHTMLInlineRunMaxAscent($hrc, $currentkey, $remainingWidth);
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

        return $lineascent;
    }

    /**
     * Move a text fragment that does not fit the rest of the current line to the
     * start of the next line, and update the line state for the new line.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     * @param string $text Fragment text.
     * @param float $fragmentWidth Fragment width.
     * @param string $forcedir Forced text direction ('R' or '').
     * @param float $tpx Abscissa of the text cursor.
     * @param float $tpy Ordinate of the text cursor.
     * @param float $tpw Width.
     * @param THTMLTextLine $line Line state, reset on a forced wrap.
     *
     * @return bool False when no text is left after the wrap.
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws PdfException
     * @throws \Throwable
     */
    protected function preWrapHTMLText(
        array &$hrc,
        int $key,
        string &$text,
        float &$fragmentWidth,
        string $forcedir,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        array &$line,
    ): bool {
        $keepChunkOnLine = $this->canHTMLTextKeepVisibleChunkOnCurrentLine($text, $forcedir, $line['remaining']);
        $linebottom = $hrc['cellctx']['linebottom'] > 0 ? $hrc['cellctx']['linebottom'] : 0.0;
        $needDeepLinePrewrap =
            $linebottom > ($tpy + $this->getCurrentHTMLLineAdvance($hrc, $key) + self::WIDTH_TOLERANCE);
        if (
            $line['offset'] > self::WIDTH_TOLERANCE
            && \trim($text) !== ''
            && $fragmentWidth > ($line['remaining'] + self::WIDTH_TOLERANCE)
            && (
                $needDeepLinePrewrap && !$keepChunkOnLine
                || !$this->hasHTMLTextBreakOpportunity($hrc, $key, $text)
                || $fragmentWidth <= ($line['available'] + self::WIDTH_TOLERANCE)
                && !$keepChunkOnLine
            )
        ) {
            $tpy = \max($tpy + $this->getCurrentHTMLLineAdvance($hrc, $key), $linebottom);
            $this->resetHTMLLineCursor($hrc, $tpx, $tpw);
            $line['offset'] = 0.0;
            $line['remaining'] = \max(0.0, $tpw - $line['indent']);
            $line['originx'] = $hrc['cellctx']['lineoriginx'];
            if ($tpw > 0) {
                $line['available'] = $tpw;
            } elseif ($hrc['cellctx']['maxwidth'] > 0) {
                $line['available'] = $hrc['cellctx']['maxwidth'];
            } else {
                $line['available'] = 0.0;
            }

            // Collapsible spaces must still be removed when we pre-wrap a fragment.
            // Otherwise the new line can start with an artificial indent.
            if (!$this->isHTMLPreLikeWhiteSpaceMode($hrc, $key) && \preg_match('/^\s*\S+$/u', $text) !== 1) {
                $text = \ltrim($text);
                if ($text === '') {
                    return false;
                }

                $fragmentWidth = $this->getStringWidth($text);
            }

            // Forced wraps reset the line cursor; recompute per-line metrics using
            // the fresh line state so subsequent wrap detection uses the new line.
            $line['ascent'] = $this->measureHTMLInlineRunMaxAscent($hrc, $key, $line['remaining']);
            if ($line['ascent'] <= 0.0) {
                $line['ascent'] = $line['curascent'];
            }

            if ($line['ascent'] < $line['curascent']) {
                $line['ascent'] = $line['curascent'];
            }

            $hrc['cellctx']['lineascent'] = $line['ascent'];
            $line['advance'] = $this->getHTMLLineAdvance($hrc, $key);
        }

        return true;
    }

    /**
     * Remove the leading and trailing spaces of a justified fragment: the leading
     * advance is added to the render offset and the trailing advance is returned.
     *
     * @param string $text Fragment text.
     * @param float $renderOffset Render offset.
     * @param float $lineWordSpacing Word spacing of the justified line.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function stripHTMLJustifiedEdgeSpaces(string &$text, float &$renderOffset, float $lineWordSpacing): float
    {
        $trailjustifyadvance = 0.0;
        $leadmatch = [];
        if (\preg_match('/^ +/u', $text, $leadmatch) === 1) {
            $leadChunk = isset($leadmatch[0]) ? $leadmatch[0] : '';
            $leadspaces = \strlen($leadChunk);
            if ($leadspaces > 0) {
                $leadadvance = $this->getStringWidth($leadChunk) + ($lineWordSpacing * $leadspaces);
                $text = \substr($text, $leadspaces);
                $renderOffset += $leadadvance;
            }
        }

        $trailmatch = [];
        if (\preg_match('/ +$/u', $text, $trailmatch) === 1) {
            $trailChunk = isset($trailmatch[0]) ? $trailmatch[0] : '';
            $trailspaces = \strlen($trailChunk);
            if ($trailspaces > 0 && \trim($text) !== '') {
                $trailjustifyadvance = $this->getStringWidth($trailChunk) + ($lineWordSpacing * $trailspaces);
                $text = \substr($text, 0, -$trailspaces);
            }
        }

        return $trailjustifyadvance;
    }

    /**
     * Return whether a word separator is written before and after a text fragment,
     * for a collapsible space removed from its ends or a line break after it.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     * @param string $sourceText Fragment text before the collapsible spaces are removed.
     * @param string $text Fragment text to render.
     * @param bool $followsText Whether text precedes the fragment in the block.
     * @param ?string $lineBoxTail Text rendered on the next line box, if any.
     * @param bool $lineBoxSeparator Whether a word separator ends the first line box.
     *
     * @return array{0: bool, 1: bool}
     */
    protected function resolveHTMLTextWordSeparators(
        array &$hrc,
        int $key,
        string $sourceText,
        string $text,
        bool $followsText,
        ?string $lineBoxTail,
        bool $lineBoxSeparator,
    ): array {
        // A collapsible space removed from either end of the fragment, or a line
        // break after it, is a word break: it is written as a separator that leaves
        // the layout unchanged.
        $leadSeparator =
            !$this->htmlWordBreakWritten
            && (
                $this->htmlLeadWordSeparator
                || $followsText
                && \ltrim($sourceText) !== $sourceText
                && \ltrim($text) === $text
            );
        $this->htmlLeadWordSeparator = false;
        $nodeTrailSeparator =
            \rtrim($sourceText) !== $sourceText && \rtrim($text) === $text
            || $this->isHTMLTextFollowedByLineBreak($hrc, $key);
        if ($lineBoxTail !== null) {
            $nodeTrailSeparator = $lineBoxSeparator;
        }
        $trailSeparator = $this->htmlTrailWordSeparator ?? $nodeTrailSeparator;

        return [$leadSeparator, $trailSeparator];
    }

    /**
     * Returns true when a wrapping left-aligned left-to-right text fragment can be split
     * into parts rendered on separate line boxes.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     * @param string $text Fragment text.
     * @param string $halign Horizontal alignment.
     * @param string $forcedir Forced text direction ('R' or '').
     * @param float $fragmentWidth Natural width of the fragment.
     * @param float $remainingWidth Remaining width on the current line.
     *
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function canSplitHTMLTextLineBox(
        array &$hrc,
        int $key,
        string $text,
        string $halign,
        string $forcedir,
        float $fragmentWidth,
        float $remainingWidth,
    ): bool {
        return (
            $halign === 'L'
            && $forcedir !== 'R'
            && \trim($text) !== ''
            && $fragmentWidth > ($remainingWidth + self::WIDTH_TOLERANCE)
            && $this->getHTMLWhiteSpaceMode($hrc, $key) !== 'nowrap'
            && !$this->isHTMLPreLikeWhiteSpaceMode($hrc, $key)
            && $this->hasHTMLTextBreakOpportunity($hrc, $key, $text)
        );
    }

    /**
     * Splits a wrapping text fragment before its last visual line when the inline
     * content that follows on that line is taller than the fragment font.
     *
     * Returns [head, tail, separator] where head holds all the lines but the last one,
     * tail is the last line and separator is true when a word separator between them
     * was removed, or null when no split applies.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int    $key      DOM key of the fragment.
     * @param string $text     Fragment text.
     * @param string $forcedir Forced text direction ('R' or '').
     * @param float  $width    Render box width.
     * @param float  $offset   First line offset in the render box.
     *
     * @return array{0: string, 1: string, 2: bool}|null
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function splitHTMLTextLastLine(
        array &$hrc,
        int $key,
        string $text,
        string $forcedir,
        float $width,
        float $offset,
    ): ?array {
        if ($width <= 0.0) {
            return null;
        }

        // A line break or a block boundary before the next text or image ends the line.
        $numel = \count($hrc['dom']);
        for ($next = $key + 1; $next < $numel; ++$next) {
            $node = $this->getHTMLDOMNode($hrc['dom'], $next);
            if ($node === null || !$node['tag'] || $node['value'] === 'img') {
                break;
            }

            if ($node['block'] || $node['value'] === 'br') {
                return null;
            }
        }

        if ($next >= $numel) {
            return null;
        }

        $font = $this->getHTMLFontMetric($hrc, $key);
        $curAscent = isset($font['ascent']) && \is_numeric($font['ascent'])
            ? $this->toUnit((float) $font['ascent'])
            : 0.0;
        $ordarr = [];
        $dim = $this->getHTMLDefaultTextDims();
        $this->prepareHTMLText($text, $ordarr, $dim, $forcedir);
        $lines = $this->splitLines($ordarr, $dim, $this->toPoints($width), $this->toPoints($offset));
        $numlines = \count($lines);
        if ($numlines < 2) {
            return null;
        }

        $last = $lines[$numlines - 1] ?? null;
        $prev = $lines[$numlines - 2] ?? null;
        if ($last === null || $prev === null || $prev['septype'] === 'B') {
            return null;
        }

        $lastWidth = $this->toUnit($last['totwidth']);
        $trailAscent = $this->measureHTMLInlineRunMaxAscent($hrc, $key + 1, \max(0.0, $width - $lastWidth));
        $this->getHTMLFontMetric($hrc, $key);
        if ($trailAscent <= ($curAscent + self::WIDTH_TOLERANCE)) {
            return null;
        }

        $headchars = $prev['pos'] + $prev['chars'];
        $tailpos = $last['pos'];
        if ($headchars <= 0 || $tailpos < $headchars || $tailpos >= \count($ordarr)) {
            return null;
        }

        $headord = \array_slice($ordarr, 0, $headchars);
        $tailord = \array_slice($ordarr, $tailpos);
        $head = \implode('', $this->uniconv->ordArrToChrArr($this->removeOrdArrSoftHyphens($headord)));
        $tail = \implode('', $this->uniconv->ordArrToChrArr($tailord));
        if (\trim($head) === '' || \trim($tail) === '') {
            return null;
        }

        return [$head, $tail, $tailpos > $headchars && $this->isWrapWordSeparator($ordarr[$headchars] ?? null)];
    }

    /**
     * Renders the remaining text of a split fragment from the start of the next line
     * and returns it appended to the PDF code of the first part.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int     $key      DOM array key.
     * @param ?string $tail     Remaining text, or null when the fragment was not split.
     * @param string  $forcedir Forced text direction ('R' or '').
     * @param string  $out      PDF code of the first part.
     * @param float   $tpx      Abscissa of upper-left corner.
     * @param float   $tpy      Ordinate of upper-left corner.
     * @param float   $tpw      Width.
     * @param float   $tph      Height.
     * @param ?callable(string):void $appendFragment Optional block-buffer flush sink.
     *
     * @throws \Com\Tecnick\File\Exception
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Pdf\Image\Exception
     * @throws \Com\Tecnick\Pdf\Page\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     * @throws PdfException
     * @throws \Throwable
     */
    protected function renderHTMLTextLineBoxTail(
        array &$hrc,
        int $key,
        ?string $tail,
        string $forcedir,
        string $out,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float &$tph,
        ?callable $appendFragment = null,
    ): string {
        if ($tail === null) {
            return $out;
        }

        $storedElm = $hrc['dom'][$key] ?? null;
        $origElm = $this->getHTMLDOMNode($hrc['dom'], $key);
        if ($storedElm === null || $origElm === null) {
            return $out;
        }

        $linebottom = $hrc['cellctx']['linebottom'] > 0 ? $hrc['cellctx']['linebottom'] : 0.0;
        $tpy = \max($tpy + $this->getCurrentHTMLLineAdvance($hrc, $key), $linebottom);
        $this->resetHTMLLineCursor($hrc, $tpx, $tpw);

        $tailElm = $origElm;
        $tailElm['value'] = $tail;
        $hrc['dom'][$key] = $tailElm;
        $prevTextBaseDir = $this->htmlTextBaseDir;
        $this->htmlTextBaseDir = $this->getHTMLTextBaseDir($tail, $forcedir);
        try {
            $tailOut = $this->parseHTMLText($hrc, $key, $tpx, $tpy, $tpw, $tph, $appendFragment);
        } finally {
            $this->htmlTextBaseDir = $prevTextBaseDir;
            $hrc['dom'][$key] = $storedElm;
        }

        return $out . $tailOut;
    }
}
