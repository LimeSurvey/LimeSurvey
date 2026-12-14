<?php

declare(strict_types=1);

/**
 * InlineMetrics.php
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

/**
 * Com\Tecnick\Pdf\HTML\InlineMetrics
 *
 * HTML inline line width, ascent and wrap measurements.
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
 */
trait InlineMetrics
{
    /**
     * Measure the width of the remaining inline run on the current HTML line.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $startkey First DOM array key of the run.
     * @param float $lineOffset Fragment offset on the current line.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function measureHTMLInlineRunWidth(array &$hrc, int $startkey, float $lineOffset = 0.0): float
    {
        $dom = &$hrc['dom'];
        $numel = \count($dom);
        $runwidth = 0.0;
        $tolerance = self::WIDTH_TOLERANCE;

        for ($key = $startkey; $key < $numel; ++$key) {
            $node = $this->getHTMLDOMNode($dom, $key);
            if (!\is_array($node)) {
                continue;
            }

            if ($node['tag']) {
                if ($node['value'] === 'img' && $node['opening']) {
                    $lineheight = $this->getHTMLLineAdvance($hrc, $key);
                    $imgdim = $this->getHTMLResolvedImageDimensions($node, $lineheight, $hrc['cellctx']['maxwidth']);
                    $imgwidth = $imgdim['width'];
                    if ($imgwidth > 0.0) {
                        $runwidth += $imgwidth;
                    }

                    continue;
                }

                if ($key > $startkey && ($node['block'] || $node['value'] === 'br')) {
                    break;
                }

                $runwidth += $this->getHTMLInlineTagEdge($hrc, $key, $node);
                continue;
            }

            $nodeValue = $node['value'];
            $text = $this->normalizeHTMLText($hrc, $nodeValue, $key);
            if ($text === '') {
                continue;
            }

            // The renderer drops collapsible spaces at line start, so the measured
            // run must drop them too: otherwise the run looks wider than the first
            // fragment and the caller assumes a following inline sibling.
            if ($key === $startkey && $lineOffset <= $tolerance && !$this->isHTMLPreLikeWhiteSpaceMode($hrc, $key)) {
                $text = \ltrim($text);
                if ($text === '') {
                    continue;
                }
            }

            $this->getHTMLFontMetric($hrc, $key);
            $runwidth += $this->getStringWidth($text);
        }

        return $runwidth;
    }

    /**
     * Measure the width of the inline chunk that fits on the next visual line.
     *
     * Unlike measureHTMLInlineRunWidth(), this method stops at the first wrap
     * point and returns only the first-line width, even when the remaining run
     * spans multiple wrapped lines.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function measureHTMLInlineLineWidth(array &$hrc, int $startkey, float $maxwidth): float
    {
        return $this->measureHTMLInlineLineMetrics($hrc, $startkey, $maxwidth)['width'];
    }

    /**
     * Measure width and spacing metadata for the next visual inline line.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $startkey First DOM array key of the line.
     * @param float $maxwidth Width available for the line.
     * @param float $wordspacing Word spacing added to every space of the line.
     * @param bool $nodeSpacing True to add the CSS word spacing of each text node.
     *
     * @return array{width: float, spaces: int, wrapped: bool}
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function measureHTMLInlineLineMetrics(
        array &$hrc,
        int $startkey,
        float $maxwidth,
        float $wordspacing = 0.0,
        bool $nodeSpacing = false,
    ): array {
        if ($maxwidth <= 0.0) {
            return ['width' => 0.0, 'spaces' => 0, 'wrapped' => false];
        }

        $dom = &$hrc['dom'];
        $numel = \count($dom);
        $linewidth = 0.0;
        $contentwidth = 0.0;
        $spaces = 0;
        $wrapped = false;
        $trailspaces = 0;
        $trailspacewidth = 0.0;
        $lastspaceonly = false;
        $wrapspaces = 0;
        $tolerance = self::WIDTH_TOLERANCE;

        for ($key = $startkey; $key < $numel; ++$key) {
            $node = $this->getHTMLDOMNode($dom, $key);
            if (!\is_array($node)) {
                continue;
            }

            if ($node['tag']) {
                if ($node['value'] === 'img' && $node['opening']) {
                    $imgwidth = $this->getHTMLInlineImageWidth($hrc, $key, $node, $maxwidth);
                    if ($imgwidth <= 0.0) {
                        continue;
                    }

                    if ($linewidth > 0.0 && ($linewidth + $imgwidth) > ($maxwidth + $tolerance)) {
                        $wrapped = true;
                        break;
                    }

                    $linewidth += $imgwidth;
                    $contentwidth = $linewidth;
                    continue;
                }

                if ($key > $startkey && ($node['block'] || $node['value'] === 'br')) {
                    break;
                }

                $edge = $this->getHTMLInlineTagEdge($hrc, $key, $node);
                if ($edge > 0.0) {
                    $linewidth += $edge;
                    $contentwidth = $node['opening'] ? $contentwidth : $linewidth;
                }

                continue;
            }

            $nodeValue = $node['value'];
            $text = $this->normalizeHTMLText($hrc, $nodeValue, $key);
            if ($text === '') {
                continue;
            }

            if ($key === $startkey && !$this->isHTMLPreLikeWhiteSpaceMode($hrc, $key)) {
                $text = \ltrim($text);
                if ($text === '') {
                    continue;
                }
            }

            $spaceonly = \trim($text) === '';
            $remaining = \max(0.0, $maxwidth - $linewidth - ($spaces * $wordspacing));
            if ($remaining <= 0.0) {
                $wrapped = true;
                break;
            }

            // Switch to the correct font for this node BEFORE measuring, so that
            // getStringWidth() and canHTMLTextKeepVisibleChunkOnCurrentLine() use
            // the fragment's own metrics rather than the previous node's font.
            $this->getHTMLFontMetric($hrc, $key);

            if ($linewidth > 0.0 && !$spaceonly) {
                $forcedir = $node['dir'] === 'rtl' ? 'R' : '';
                $fragmentwidth = $this->getStringWidth($text);
                $keepchunkonline = $this->canHTMLTextKeepVisibleChunkOnCurrentLine($text, $forcedir, $remaining);

                if ($fragmentwidth > ($remaining + $tolerance) && !$keepchunkonline) {
                    $wrapped = true;
                    break;
                }
            }
            $nodews = $nodeSpacing ? $this->getHTMLWordSpacing($hrc, $key) : 0.0;
            $chunk = $this->splitHTMLInlineSpacedFirstLine(
                $text,
                $node['dir'] === 'rtl' ? 'R' : '',
                $remaining,
                $nodews,
            );
            if ($chunk === null) {
                continue;
            }

            [$firstline, $chunktext, $fragmentchars] = $chunk;
            if ($firstline === null || $linewidth > 0.0 && !$spaceonly && \trim($chunktext) === '') {
                $wrapped = true;
                break;
            }

            $firstLineTotalWidth = $firstline['totwidth'];
            $chunkwidth = $this->toUnit($firstLineTotalWidth) + ((int) $firstline['spaces'] * $nodews);
            $nextspaces = $spaces + (int) $firstline['spaces'];
            $lineOverflows =
                $linewidth > 0.0
                && ($linewidth + $chunkwidth + ($nextspaces * $wordspacing)) > ($maxwidth + $tolerance);
            if ($lineOverflows) {
                $wrapped = true;
                break;
            }

            $linewidth += $chunkwidth;
            $spaces += (int) $firstline['spaces'];
            if (!$spaceonly) {
                $contentwidth = $linewidth;
            }

            $lastspaceonly = $spaceonly;
            [$trailspaces, $trailspacewidth] = $this->getHTMLTrailingSpaces($chunktext);

            if ((int) $firstline['chars'] < $fragmentchars) {
                if ($spaceonly) {
                    $wrapspaces = (int) $firstline['spaces'];
                }
                $wrapped = true;
                break;
            }
        }

        return $this->getHTMLInlineLineMetricsResult(
            $linewidth,
            $contentwidth,
            $spaces,
            $wrapped,
            $trailspaces,
            $trailspacewidth,
            $lastspaceonly,
            $wrapspaces,
        );
    }

    /**
     * Split a text fragment at the remaining line width. Returns the first line
     * metrics, or null when no character fits, the first line text and the number of
     * characters of the fragment; returns null when the fragment has no lines.
     *
     * @param string $text Text fragment.
     * @param string $forcedir 'R' to force right-to-left text, or ''.
     * @param float $remaining Remaining line width.
     *
     * @return ?array{0: ?TextLinePos, 1: string, 2: int}
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function splitHTMLInlineFirstLine(string $text, string $forcedir, float $remaining): ?array
    {
        $ordarr = [];
        $dim = $this->getHTMLDefaultTextDims();
        $this->prepareHTMLText($text, $ordarr, $dim, $forcedir);
        $lines = $this->splitLines($ordarr, $dim, $this->toPoints($remaining));
        if ($lines === []) {
            return null;
        }

        $firstline = $lines[0] ?? null;
        if (!\is_array($firstline) || (int) $firstline['chars'] <= 0) {
            return [null, '', (int) $dim['chars']];
        }

        $chunkordarr = \array_slice($ordarr, 0, (int) $firstline['chars']);
        $chunktext = \implode('', $this->uniconv->ordArrToChrArr($chunkordarr));

        return [$firstline, $chunktext, (int) $dim['chars']];
    }

    /**
     * Returns the inline line metrics without the spaces that end the line.
     *
     * @param float $linewidth Line width.
     * @param float $contentwidth Line width up to the last fragment that is not only spaces.
     * @param int $spaces Number of spaces on the line.
     * @param bool $wrapped True when the line wraps.
     * @param int $trailspaces Number of trailing spaces of the last fragment.
     * @param float $trailspacewidth Width of the trailing spaces of the last fragment.
     * @param bool $lastspaceonly True when the last fragment is only spaces.
     * @param int $wrapspaces Number of spaces of a space-only fragment at the wrap point.
     *
     * @return array{width: float, spaces: int, wrapped: bool}
     */
    protected function getHTMLInlineLineMetricsResult(
        float $linewidth,
        float $contentwidth,
        int $spaces,
        bool $wrapped,
        int $trailspaces,
        float $trailspacewidth,
        bool $lastspaceonly,
        int $wrapspaces,
    ): array {
        if ($wrapspaces > 0 && $lastspaceonly) {
            $spaces = \max(0, $spaces - $wrapspaces);
            if ($contentwidth <= 0.0) {
                $linewidth = \max(0.0, $linewidth - $trailspacewidth);
            }
        }

        if ($trailspaces > 0 && !$lastspaceonly) {
            $spaces = \max(0, $spaces - $trailspaces);
            if ($contentwidth > 0.0) {
                $contentwidth = \max(0.0, $contentwidth - $trailspacewidth);
            } else {
                $linewidth = \max(0.0, $linewidth - $trailspacewidth);
            }
        }

        return [
            'width' => $contentwidth > 0.0 ? $contentwidth : $linewidth,
            'spaces' => $spaces,
            'wrapped' => $wrapped,
        ];
    }

    /**
     * Returns the width of an inline image, with percentages resolved against the
     * containing block rather than the residual line width.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     * @param THTMLAttrib $node Image node.
     * @param float $maxwidth Width of the line being measured.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function getHTMLInlineImageWidth(array &$hrc, int $key, array $node, float $maxwidth): float
    {
        $lineheight = $this->getHTMLLineAdvance($hrc, $key);
        $containerwidth = $hrc['cellctx']['maxwidth'] > 0.0 ? $hrc['cellctx']['maxwidth'] : $maxwidth;
        $imgdim = $this->getHTMLResolvedImageDimensions($node, $lineheight, $containerwidth);

        return $imgdim['width'];
    }

    /**
     * Returns the number and the width of the trailing spaces of a text chunk.
     *
     * @return array{0: int, 1: float}
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function getHTMLTrailingSpaces(string $chunktext): array
    {
        $trailmatch = [];
        if (\preg_match('/ +$/u', $chunktext, $trailmatch) !== 1) {
            return [0, 0.0];
        }

        $trailText = isset($trailmatch[0]) ? $trailmatch[0] : '';
        $trailspaces = \strlen($trailText);
        $trailspacewidth = $trailspaces > 0 ? $this->getStringWidth(\str_repeat(' ', $trailspaces)) : 0.0;

        return [$trailspaces, $trailspacewidth];
    }

    /**
     * Count the number of breakable spaces rendered on the first line of an inline fragment.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     */
    protected function getHTMLTextFirstLineSpaces(string $text, string $forcedir, float $maxwidth): int
    {
        if ($text === '' || $maxwidth <= 0.0) {
            return 0;
        }

        $ordarr = [];
        $dim = $this->getHTMLDefaultTextDims();
        $this->prepareHTMLText($text, $ordarr, $dim, $forcedir);
        if ($ordarr === [] || (int) $dim['spaces'] <= 0) {
            return 0;
        }

        $lines = $this->splitLines($ordarr, $dim, $this->toPoints($maxwidth));
        if ($lines === []) {
            return 0;
        }

        return (int) ($lines[0]['spaces'] ?? 0);
    }

    /**
     * Returns the base direction of a text fragment: $forcedir when set, otherwise
     * 'R' or 'L' from its first strong character (see isOrdArrBaseRtl()).
     *
     * @param string $text     Text fragment.
     * @param string $forcedir 'R', 'L' or '' (automatic).
     *
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function getHTMLTextBaseDir(string $text, string $forcedir): string
    {
        if ($forcedir !== '') {
            return $forcedir;
        }

        return $this->isOrdArrBaseRtl(\array_values($this->uniconv->strToOrdArr($text)), '') ? 'R' : 'L';
    }

    /**
     * Returns true when the text node is followed by a line break element,
     * after the closing tags of its inline elements.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key of the text node.
     */
    protected function isHTMLTextFollowedByLineBreak(array $hrc, int $key): bool
    {
        for ($idx = $key + 1; isset($hrc['dom'][$idx]); ++$idx) {
            $node = $hrc['dom'][$idx];
            if (!$node['tag']) {
                return false;
            }

            if ($node['opening']) {
                return $node['value'] === 'br';
            }

            if ($node['block'] ?? false) {
                return false;
            }
        }

        return false;
    }

    /**
     * Split a justified inline text fragment at its first visual line break.
     *
     * Returns [head, tail, separator] where head is the portion that fits on the
     * current line (within $maxwidth), tail is the remainder and separator is true
     * when a word separator between them was removed, or null when the text fits
     * on a single line or cannot be split safely. Each wrapped visual line of a
     * justified paragraph then computes its own word spacing.
     *
     * @return array{0: string, 1: string, 2: bool}|null
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function splitHTMLJustifyFirstLine(string $text, string $forcedir, float $maxwidth): ?array
    {
        if (\trim($text) === '' || $maxwidth <= 0.0) {
            return null;
        }

        $ordarr = [];
        $dim = $this->getHTMLDefaultTextDims();
        $this->prepareHTMLText($text, $ordarr, $dim, $forcedir);
        $numord = \count($ordarr);
        if ($numord === 0) {
            return null;
        }

        $lines = $this->splitLines($ordarr, $dim, $this->toPoints($maxwidth));
        if (\count($lines) < 2) {
            // Fits on a single line: nothing to split.
            return null;
        }

        $headchars = (int) ($lines[0]['chars'] ?? 0);
        if ($headchars <= 0) {
            return null;
        }

        $tailpos = (int) ($lines[1]['pos'] ?? 0);
        if ($tailpos <= 0 || $tailpos >= $numord) {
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
     * Split the first line off a text fragment written with word spacing, with the
     * word spacing included in the line width. Only a prefix of the text that ends at
     * a space and extends past the first line is measured. Returns the same parts as
     * splitHTMLJustifyFirstLine(), or null when the text fits or no head fits.
     *
     * @param string $text        Text fragment.
     * @param string $forcedir    Forced text direction ('R' or '').
     * @param float  $maxwidth    Width available for the first line.
     * @param float  $wordspacing Word spacing added to each space.
     *
     * @return ?array{0: string, 1: string, 2: bool}
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function splitHTMLSpacedFirstLine(
        string $text,
        string $forcedir,
        float $maxwidth,
        float $wordspacing,
    ): ?array {
        $textlen = \strlen($text);
        $len = self::HTML_SPACED_SPLIT_PREFIX;
        while ($len < $textlen) {
            $cut = \strrpos(\substr($text, 0, $len), ' ');
            if ($cut !== false && $cut > 0) {
                $split = $this->splitHTMLSpacedTextFirstLine(
                    \substr($text, 0, $cut),
                    $forcedir,
                    $maxwidth,
                    $wordspacing,
                );
                if ($split !== null) {
                    return [$split[0], $split[1] . \substr($text, $cut), $split[2]];
                }
            }

            $len *= 2;
        }

        return $this->splitHTMLSpacedTextFirstLine($text, $forcedir, $maxwidth, $wordspacing);
    }

    /**
     * Split the first line off a whole text fragment written with word spacing (see
     * splitHTMLSpacedFirstLine()).
     *
     * @param string $text        Text fragment.
     * @param string $forcedir    Forced text direction ('R' or '').
     * @param float  $maxwidth    Width available for the first line.
     * @param float  $wordspacing Word spacing added to each space.
     *
     * @return ?array{0: string, 1: string, 2: bool}
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function splitHTMLSpacedTextFirstLine(
        string $text,
        string $forcedir,
        float $maxwidth,
        float $wordspacing,
    ): ?array {
        $prevSpacing = $this->textSplitWordSpacing;
        $this->textSplitWordSpacing = $this->toPoints($wordspacing);
        try {
            return $this->splitHTMLJustifyFirstLine($text, $forcedir, $maxwidth);
        } finally {
            $this->textSplitWordSpacing = $prevSpacing;
        }
    }

    /**
     * Split a text fragment at the remaining line width as splitHTMLInlineFirstLine(),
     * with the word spacing included in the line width.
     *
     * @param string $text Text fragment.
     * @param string $forcedir 'R' to force right-to-left text, or ''.
     * @param float $remaining Remaining line width.
     * @param float $wordspacing Word spacing added to each space.
     *
     * @return ?array{0: ?TextLinePos, 1: string, 2: int}
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function splitHTMLInlineSpacedFirstLine(
        string $text,
        string $forcedir,
        float $remaining,
        float $wordspacing,
    ): ?array {
        $prevSpacing = $this->textSplitWordSpacing;
        $this->textSplitWordSpacing = $this->toPoints($wordspacing);
        try {
            $chunk = $this->splitHTMLInlineFirstLine($text, $forcedir, $remaining);
        } finally {
            $this->textSplitWordSpacing = $prevSpacing;
        }

        return $chunk;
    }

    /**
     * Measure the maximum ascent among inline text fragments in the current run.
     *
     * The run stops at block boundaries and explicit BR tags. When $maxRunWidth is
     * non-negative it also stops once the accumulated inline advance fills the line,
     * so a taller fragment wrapping onto a later line does not inflate the ascent
     * and spacing of earlier lines. The fragment at $startkey always counts; a
     * negative $maxRunWidth scans the whole inline run.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int   $startkey    DOM key of the first fragment on the current line.
     * @param float $maxRunWidth Width still available on the current line, or a
     *                           negative value to scan the whole inline run.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function measureHTMLInlineRunMaxAscent(array &$hrc, int $startkey, float $maxRunWidth = -1.0): float
    {
        $dom = &$hrc['dom'];
        $numel = \count($dom);
        $maxascent = 0.0;
        $bounded = $maxRunWidth >= 0.0;
        $widthLeft = $maxRunWidth;
        $tolerance = self::WIDTH_TOLERANCE;

        for ($key = $startkey; $key < $numel; ++$key) {
            $node = $this->getHTMLDOMNode($dom, $key);
            if (!\is_array($node)) {
                continue;
            }

            // The current line is full: anything beyond this point wraps onto a
            // following line and must not contribute to this line's ascent.
            if ($bounded && $key > $startkey && $widthLeft <= $tolerance) {
                break;
            }

            if ($node['tag']) {
                if ($node['opening'] && \in_array($node['value'], ['input', 'select', 'textarea'], true)) {
                    $lineheight = $this->getHTMLLineAdvance($hrc, $key);
                    $ctlheight = $lineheight;
                    $attr = $node['attribute'];

                    if ($node['value'] === 'textarea') {
                        $rows = $this->getHTMLTextareaRows($attr);
                        $ctlheight = $lineheight * (float) $rows;
                    } elseif ($node['value'] === 'select') {
                        $ctlheight = $lineheight * (float) $this->getHTMLSelectRows($attr);
                    }

                    if ($ctlheight <= 0.0) {
                        continue;
                    }

                    $valign = isset($attr['align']) && \is_string($attr['align'])
                        ? \strtolower(\trim($attr['align']))
                        : 'bottom';

                    $font = $this->getHTMLFontMetric($hrc, $key);
                    $curAscent = isset($font['ascent']) && \is_numeric($font['ascent'])
                        ? $this->toUnit((float) $font['ascent'])
                        : 0.0;
                    $curHeight = isset($font['height']) && \is_numeric($font['height'])
                        ? $this->toUnit((float) $font['height'])
                        : $curAscent;
                    $descent = \max(0.0, $curHeight - $curAscent);

                    $ascent = match ($valign) {
                        'top' => 0.0,
                        'middle' => $ctlheight / 2.0,
                        default => \max(0.0, $ctlheight - $descent),
                    };
                    if ($ascent > $maxascent) {
                        $maxascent = $ascent;
                    }

                    continue;
                }

                if ($node['value'] === 'img' && $node['opening']) {
                    $lineheight = $this->getHTMLLineAdvance($hrc, $key);
                    $imgdim = $this->getHTMLResolvedImageDimensions($node, $lineheight, $hrc['cellctx']['maxwidth']);
                    $imgheight = $imgdim['height'];
                    if ($imgheight <= 0.0) {
                        continue;
                    }

                    // An image is an atomic inline box: if it does not fit in the
                    // width left on this line it wraps whole onto the next one, so it
                    // (and everything after it) must not raise this line's ascent.
                    if ($bounded && $key > $startkey && $imgdim['width'] > ($widthLeft + $tolerance)) {
                        break;
                    }

                    $attr = $node['attribute'];
                    $valign = isset($attr['align']) && \is_string($attr['align'])
                        ? \strtolower(\trim($attr['align']))
                        : 'bottom';
                    $ascent = match ($valign) {
                        'top' => 0.0,
                        'middle' => $imgheight / 2.0,
                        default => $imgheight,
                    };
                    if ($ascent > $maxascent) {
                        $maxascent = $ascent;
                    }

                    if ($bounded) {
                        $widthLeft -= $imgdim['width'];
                    }

                    continue;
                }

                if ($key > $startkey && ($node['block'] || $node['value'] === 'br')) {
                    break;
                }

                continue;
            }

            $nodeValue = $node['value'];
            $text = $this->normalizeHTMLText($hrc, $nodeValue, $key);
            if ($text === '') {
                continue;
            }

            $font = $this->getHTMLFontMetric($hrc, $key);
            $ascent = isset($font['ascent']) && \is_numeric($font['ascent'])
                ? $this->toUnit((float) $font['ascent'])
                : 0.0;
            if ($ascent > $maxascent) {
                $maxascent = $ascent;
            }

            if ($bounded) {
                // getHTMLFontMetric() above selected this fragment's font, so the
                // measured advance matches the glyphs that will be laid out.
                $widthLeft -= $this->getStringWidth($text);
            }
        }

        return $maxascent;
    }

    /**
     * Check whether the given inline node starts a new renderable run on the current line.
     *
     * This lets inline alignment logic work even when the line cursor is offset by
     * container padding/margins (for example, table cell paddings).
     *
     * @param THTMLRenderContext $hrc HTML render context.
     *
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function isHTMLInlineRunFirstRenderableNode(array &$hrc, int $key): bool
    {
        if ($key <= 0) {
            return true;
        }

        $dom = &$hrc['dom'];

        for ($idx = $key - 1; $idx >= 0; --$idx) {
            $node = $this->getHTMLDOMNode($dom, $idx);
            if (!\is_array($node)) {
                continue;
            }

            if ($node['tag']) {
                $isOpening = $node['opening'];
                $tagname = $node['value'];
                if ($isOpening && ($tagname === 'br' || $node['block'])) {
                    return true;
                }

                if ($isOpening && $tagname === 'img') {
                    return false;
                }

                continue;
            }

            $text = $this->normalizeHTMLText($hrc, $node['value'], $idx);
            if ($text === '') {
                continue;
            }

            if ($this->strTrim($text) === '') {
                continue;
            }

            return false;
        }

        return true;
    }

    /**
     * Move the HTML cursor to the next line.
     *
     * @param THTMLRenderContext $hrc HTML render context
     * @param int                $key DOM array key.
     *
     * @throws \Throwable
     */
    protected function moveHTMLToNextLine(
        array &$hrc,
        int $key,
        float &$tpx,
        float &$tpy,
        float &$tpw,
        float $extra = 0,
    ): void {
        $lineadvance = $this->getCurrentHTMLLineAdvance($hrc, $key) + $extra;
        $linebottom = $hrc['cellctx']['linebottom'] > 0 ? $hrc['cellctx']['linebottom'] : 0.0;
        $elm = $this->getHTMLDOMNode($hrc['dom'], $key);
        $hasExplicitCompactLineHeight =
            \is_array($elm)
            && (
                isset($elm['line-height-absolute'])
                || isset($elm['line-height-font-size-basis']) && $elm['line-height-font-size-basis']
            );

        $this->resetHTMLLineCursor($hrc, $tpx, $tpw);

        $nextByAdvance = $tpy + $lineadvance;
        if ($hasExplicitCompactLineHeight && $linebottom > ($nextByAdvance + self::WIDTH_TOLERANCE)) {
            // CSS allows compact line-heights that can overlap glyph boxes;
            // for explicit values, keep baseline advancement based on line-height.
            $tpy = $nextByAdvance;
            return;
        }

        $tpy = \max($nextByAdvance, $linebottom + $extra);
    }

    /**
     * Persist the maximum closed child block bottom on a parent opening element.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     */
    protected function updateHTMLParentBlockBottom(array &$hrc, int $openkey, float $bottom): void
    {
        if ($openkey < 0 || !isset($hrc['dom'][$openkey])) {
            return;
        }

        $parentkey = $hrc['dom'][$openkey]['parent'];
        if ($parentkey < 0 || !isset($hrc['dom'][$parentkey])) {
            return;
        }

        $current = $hrc['dom'][$parentkey]['childblockbottom'] ?? 0.0;
        if ($bottom > $current) {
            $hrc['dom'][$parentkey]['childblockbottom'] = $bottom;
        }
    }

    /**
     * Return true when a BR follows plain text that already wrapped to a new line.
     *
     * In that case the cursor is already at line start and advancing again would
     * introduce an unintended blank line.
     *
     * @param THTMLRenderContext $hrc HTML render context.
     * @param int $key DOM array key.
     */
    protected function shouldSkipHTMLBrAdvance(array &$hrc, int $key, float $tpx): bool
    {
        unset($key);

        if (!$hrc['cellctx']['linewrapped']) {
            return false;
        }

        $originx = $hrc['cellctx']['originx'];
        return $tpx <= ($originx + self::WIDTH_TOLERANCE);
    }

    /**
     * Return true when the node uses an explicit compact line-height policy.
     *
     * @param THTMLAttrib $elm
     */
    protected function isHTMLCompactLineHeightNode(array $elm): bool
    {
        $lineHeightAbsolute = $elm['line-height-absolute'] ?? null;
        if (\is_float($lineHeightAbsolute) && $lineHeightAbsolute > 0.0) {
            return true;
        }

        return $elm['line-height-font-size-basis'] ?? false;
    }

    /**
     * Return true when a text fragment contains break opportunities.
     */
    /**
     * @param THTMLRenderContext $hrc HTML render context.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function hasHTMLTextBreakOpportunity(array &$hrc, int $key, string $text): bool
    {
        if ($this->getHTMLWhiteSpaceMode($hrc, $key) === 'nowrap') {
            return false;
        }

        if ((bool) \preg_match('/[\x{00AD}\x{200B}]/u', $text)) {
            return true;
        }

        if ($this->getOrdArrFirstAutoBreak($this->getHTMLLayoutOrdArr($text)) > 0) {
            return true;
        }

        $trimmed = \trim($text);
        if ($trimmed === '') {
            return false;
        }

        return (bool) \preg_match('/\s/u', $trimmed);
    }

    /**
     * Return true when a breakable fragment can keep a visible leading chunk on the current line.
     *
     * Narrower than hasHTMLTextBreakOpportunity(): a fragment such as " underline ..."
     * may keep flowing after the previous text, while a fragment starting with visible
     * content wraps from the line origin when it does not fit in the remaining width.
     *
     * @throws \Com\Tecnick\Pdf\Font\Exception
     * @throws \Com\Tecnick\Unicode\Exception
     */
    protected function canHTMLTextKeepVisibleChunkOnCurrentLine(
        string $text,
        string $forcedir,
        float $remainingWidth,
    ): bool {
        if ($remainingWidth <= 0.0) {
            return false;
        }

        if (!(bool) \preg_match('/^\s/u', $text)) {
            // The text begins with non-whitespace content, typically punctuation
            // glued to the previous inline fragment on the same line. It stays on
            // the current line when its leading non-space chunk fits within the
            // remaining width.
            $leadMatches = [];
            if (\preg_match('/^\S+/u', $text, $leadMatches) === 1) {
                $lead = $leadMatches[0] ?? '';
                // ideographic text and hyphenated words can break before the end of
                // the non-space chunk
                $leadord = $this->getHTMLLayoutOrdArr($lead);
                $leadbreak = $this->getOrdArrFirstAutoBreak($leadord);
                if ($leadbreak > 0) {
                    $lead = \implode('', $this->uniconv->ordArrToChrArr(\array_slice($leadord, 0, $leadbreak)));
                }

                try {
                    if ($this->getStringWidth($lead) <= ($remainingWidth + self::WIDTH_TOLERANCE)) {
                        return true;
                    }
                } catch (\Throwable) {
                    return false;
                }
            }

            return false;
        }

        $ordarr = [];
        $dim = $this->getHTMLDefaultTextDims();
        try {
            $this->prepareHTMLText($text, $ordarr, $dim, $forcedir);
            // Give splitLines the same tolerance used by wrap guards so boundary fits
            // (for example: one more word after an italic fragment) are not rejected.
            $lines = $this->splitLines($ordarr, $dim, $this->toPoints($remainingWidth + self::WIDTH_TOLERANCE));
        } catch (\Throwable) {
            return false;
        }
        if ($lines === []) {
            return false;
        }

        $firstline = $lines[\array_key_first($lines)] ?? null;
        if ($firstline === null) {
            return false;
        }

        $chars = (int) $firstline['chars'];
        if ($chars <= 0) {
            return false;
        }

        // The code points are in logical order, so the first line is the leading chunk of $text.
        $chunk = \mb_substr($text, 0, $chars);
        return \trim($chunk) !== '';
    }
}
