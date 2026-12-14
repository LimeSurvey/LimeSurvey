<?php

declare(strict_types=1);

/**
 * Resources.php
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

namespace Com\Tecnick\Pdf\Output;

use Com\Tecnick\Color\Exception as ColorException;
use Com\Tecnick\Pdf\Encrypt\Exception as EncryptException;
use Com\Tecnick\Pdf\Exception as PdfException;
use Com\Tecnick\Pdf\Font\Exception as FontException;

/**
 * Com\Tecnick\Pdf\Output\Resources
 *
 * Resource dictionaries, XObjects, patterns and SVG masks.
 *
 * @category  Library
 * @package   Pdf
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2002-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf
 *
 * @phpstan-require-extends \Com\Tecnick\Pdf\Output
 */
trait Resources
{
    /**
     * Flush raw PDF objects queued by the importer (imported Form XObjects and their dependencies).
     * Called from getOutPDFBody() immediately after getOutXObjects().
     */
    protected function getOutImportedObjects(): string
    {
        if ($this->importer === null) {
            return '';
        }

        return $this->importer->getOutImportedObjects();
    }

    /**
     * Returns the PDF XObjects entry.
     *
     * @throws ColorException
     * @throws EncryptException
     * @throws FontException
     * @throws PdfException
     */
    protected function getOutXObjects(): string
    {
        $out = '';
        foreach ($this->xobjects as $data) {
            if ($data['outdata'] === '') {
                continue;
            }

            $out .= $data['n'] . ' 0 obj' . "\n" . '<< /Type /XObject /Subtype /Form /FormType 1';
            $stream = \trim($this->resolvePageAliasMarks($data['outdata']));
            if ($this->compress) {
                $stream = \gzcompress($stream);
                if ($stream === false) {
                    throw new PdfException('Unable to compress stream');
                }
                $out .= ' /Filter /FlateDecode';
            }

            $out .= \sprintf(
                ' /BBox [%F %F %F %F]',
                $this->toPoints($data['x']),
                $this->toPoints(-$data['y']),
                $this->toPoints($data['w'] + $data['x']),
                $this->toPoints($data['h'] - $data['y']),
            );

            $out .= ' /Matrix [1 0 0 1 0 0] /Resources << /ProcSet [/PDF /Text /ImageB /ImageC /ImageI]';

            // The named ExtGState resources come either from the SVG masks or,
            // like the gradient soft masks, from the graph dictionary.
            $out .= $this->mergeResourceEntries(
                $this->graph->getOutExtGStateResourcesByKeys($data['extgstate']),
                'ExtGState',
                $this->getSVGMaskExtGStateEntriesByKeys($data['gsnames'])
                    . $this->extractNamedResourceRefs($this->graph->getOutExtGStateResources(), $data['gsnames']),
            );
            // The gradients bring their own /Pattern dictionary, so the SVG
            // pattern entries are merged into it.
            $out .= $this->mergeResourceEntries(
                $this->graph->getOutGradientResourcesByKeys($data['gradient']),
                'Pattern',
                $this->getPatternEntriesByKeys($data['pattern']),
            );
            $out .= $this->color->getPdfSpotResourcesByKeys($data['spot_colors']);
            $out .= $this->outfont->getOutFontDictByKeys($data['font']);

            if ($data['image'] !== [] || $data['xobject'] !== []) {
                $out .= ' /XObject <<';
                $out .= $this->image->getXobjectDictByKeys($data['image']);
                if ($data['xobject'] !== []) {
                    foreach ($data['xobject'] as $xid) {
                        $xref = $this->xobjects[$xid] ?? null;
                        if ($xref === null) {
                            continue;
                        }

                        $out .= ' /' . $xid . ' ' . $xref['n'] . ' 0 R';
                    }
                }
                $out .= ' >>';
            }

            $out .= ' >>'; // end of /Resources.

            if (($data['transparency'] ?? null) !== null && $this->isTransparencyAllowed()) {
                // set transparency group
                $out .= ' /Group << /Type /Group /S /Transparency';
                $out .= ' /CS /' . $data['transparency']['CS'];
                $out .= ' /I ' . ($data['transparency']['I'] ? 'true' : 'false');
                $out .= ' /K ' . ($data['transparency']['K'] ? 'true' : 'false');
                $out .= ' >>';
            }

            $stream = $this->encrypt->encryptString($stream, $data['n']);
            $out .= $this->getOutStreamObjectEnd($stream);
        }

        return $out;
    }

    /**
     * Returns the PDF Resources Dictionary entry.
     *
     * @throws ColorException
     */
    protected function getOutResourcesDict(): string
    {
        $this->objid['resdic'] = $this->page->getResourceDictObjID();
        $gsResources = $this->mergeResourceEntries(
            $this->graph->getOutExtGStateResources(),
            'ExtGState',
            $this->getSVGMaskExtGStateEntries(),
        );
        // The gradients bring their own /Pattern dictionary, so the SVG pattern
        // entries are merged into it.
        $gradientResources = $this->mergeResourceEntries(
            $this->graph->getOutGradientResources(),
            'Pattern',
            $this->getPatternEntriesByKeys(\array_keys($this->patterns)),
        );

        return (
            $this->objid['resdic']
            . ' 0 obj'
            . "\n"
            . '<<'
            . ' /ProcSet [/PDF /Text /ImageB /ImageC /ImageI]'
            . $this->outfont->getOutFontDict()
            . $this->getXObjectDict()
            . $this->getLayerDict()
            . $gsResources
            . $gradientResources
            . $this->color->getPdfSpotResources()
            . ' >>'
            . "\n"
            . 'endobj'
            . "\n"
        );
    }

    /**
     * Returns the PDF Pattern objects entry.
     *
     * @throws ColorException
     * @throws EncryptException
     * @throws PdfException
     */
    protected function getOutPatterns(): string
    {
        $out = '';
        foreach ($this->patterns as $pid => $data) {
            if ($data['outdata'] === '') {
                continue;
            }

            if (!isset($this->patterns[$pid]['n']) || $this->patterns[$pid]['n'] === 0) {
                $this->patterns[$pid]['n'] = ++$this->pon;
            }

            $oid = $this->patterns[$pid]['n'];
            $stream = \trim($this->resolvePageAliasMarks($data['outdata']));
            $out .= $oid . ' 0 obj' . "\n";
            $out .= \sprintf(
                '<< /Type /Pattern /PatternType 1 /PaintType 1 /TilingType 1'
                . ' /BBox [%F %F %F %F] /XStep %F /YStep %F /Matrix [%F %F %F %F %F %F]',
                $data['bbox'][0],
                $data['bbox'][1],
                $data['bbox'][2],
                $data['bbox'][3],
                $data['xstep'],
                $data['ystep'],
                $data['matrix'][0],
                $data['matrix'][1],
                $data['matrix'][2],
                $data['matrix'][3],
                $data['matrix'][4],
                $data['matrix'][5],
            );
            $res = $this->getPatternStreamResourceDict($stream);
            $out .= ' /Resources << /ProcSet [/PDF /Text /ImageB /ImageC /ImageI]' . $res . ' >>';

            if ($this->compress) {
                $stream = \gzcompress($stream);
                if ($stream === false) {
                    throw new PdfException('Unable to compress stream');
                }
                $out .= ' /Filter /FlateDecode';
            }

            $stream = $this->encrypt->encryptString($stream, $oid);
            $out .= $this->getOutStreamObjectEnd($stream);
        }

        return $out;
    }

    /**
     * Returns the PDF Form XObject + SMask + ExtGState objects for SVG masks.
     *
     * Each registered SVG mask produces three chained PDF objects:
     *  1. A Form XObject with a DeviceGray transparency group containing the
     *     mask shape stream.
     *  2. A Mask dict pointing at that Form XObject (Luminosity mode).
     *  3. An ExtGState with /SMask referencing the Mask dict.
     *
     * After emission the gs_n for each mask is set so that
     * getSVGMaskExtGStateEntries() can include them in the resources dict.
     *
     * @return string Raw PDF objects.
     *
     * @throws ColorException
     * @throws EncryptException
     */
    protected function getOutSVGMasks(): string
    {
        $out = '';
        foreach ($this->svgmasks as $key => $data) {
            if ($data['stream'] === '') {
                continue;
            }

            $stream = $this->resolvePageAliasMarks($data['stream']);
            $bbox = $data['bbox'];
            $bboxStr = \sprintf('%F %F %F %F', $bbox[0], $bbox[1], $bbox[2], $bbox[3]);

            // Form XObject (DeviceGray transparency group for luminosity mask).
            $formOid = ++$this->pon;
            $formStream = $stream;
            $formHead =
                $formOid
                . ' 0 obj'
                . "\n"
                . '<<'
                . ' /Type /XObject'
                . ' /Subtype /Form'
                . ' /FormType 1'
                . ' /BBox ['
                . $bboxStr
                . ']'
                . ' /Resources << /ProcSet [/PDF /Text /ImageB /ImageC /ImageI]'
                . $this->getPatternStreamResourceDict($stream)
                . ' >>'
                . ' /Group << /Type /Group /S /Transparency /CS /DeviceGray /I true >>';
            if ($this->compress) {
                $comp = \gzcompress($formStream);
                if ($comp !== false) {
                    $formStream = $comp;
                    $formHead .= ' /Filter /FlateDecode';
                }
            }

            $formStream = $this->encrypt->encryptString($formStream, $formOid);
            $out .=
                $formHead
                . ' /Length '
                . \strlen($formStream)
                . ' >>'
                . "\n"
                . 'stream'
                . "\n"
                . $formStream
                . "\n"
                . 'endstream'
                . "\n"
                . 'endobj'
                . "\n";

            // SMask dictionary.
            $smaskOid = ++$this->pon;
            $out .=
                $smaskOid
                . ' 0 obj'
                . "\n"
                . '<< /Type /Mask /S /Luminosity /G '
                . $formOid
                . ' 0 R >>'
                . "\n"
                . 'endobj'
                . "\n";

            // ExtGState with SMask reference.
            $gsOid = ++$this->pon;
            $out .=
                $gsOid
                . ' 0 obj'
                . "\n"
                . '<< /Type /ExtGState /SMask '
                . $smaskOid
                . ' 0 R /AIS false >>'
                . "\n"
                . 'endobj'
                . "\n";

            $this->svgmasks[$key]['gs_n'] = $gsOid;
        }

        return $out;
    }

    /**
     * Returns ExtGState resource-dict entries for SVG masks.
     *
     * Returns a string like " /MSK_xxx N 0 R /MSK_yyy M 0 R" for inclusion
     * inside the page /ExtGState resource dictionary.
     *
     * @return string
     */
    protected function getSVGMaskExtGStateEntries(): string
    {
        return $this->getSVGMaskExtGStateEntriesByKeys(\array_keys($this->svgmasks));
    }

    /**
     * Returns ExtGState resource-dict entries for the given SVG masks.
     *
     * @param array<string> $keys SVG mask keys.
     */
    protected function getSVGMaskExtGStateEntriesByKeys(array $keys): string
    {
        $out = '';
        foreach ($keys as $key) {
            $gsOid = $this->svgmasks[$key]['gs_n'] ?? 0;
            if ($gsOid <= 0) {
                continue;
            }

            $out .= ' /' . $key . ' ' . $gsOid . ' 0 R';
        }

        return $out;
    }

    /**
     * Merge extra entries into a named dictionary of a resources fragment.
     *
     * The named dictionary is created when the fragment does not hold it yet.
     *
     * @param string $dict Resources fragment, possibly empty.
     * @param string $name Name of the dictionary, e.g. 'ExtGState'.
     * @param string $entries Entries to add, e.g. ' /MSK_A0 7 0 R'.
     */
    protected function mergeResourceEntries(string $dict, string $name, string $entries): string
    {
        if ($entries === '') {
            return $dict;
        }

        $open = ' /' . $name . ' <<';
        $pos = \strpos($dict, $open);
        $close = $pos === false ? false : \strpos($dict, '>>', $pos + \strlen($open));
        if ($close === false) {
            return $dict . $open . $entries . ' >>' . "\n";
        }

        return \rtrim(\substr($dict, 0, $close)) . $entries . ' ' . \substr($dict, $close);
    }

    /**
     * Get the PDF output string for the entries of the given Pattern resources.
     *
     * @param array<string> $keys Pattern IDs.
     */
    protected function getPatternEntriesByKeys(array $keys): string
    {
        $out = '';
        foreach ($keys as $pid) {
            $patternN = $this->patterns[$pid]['n'] ?? 0;
            if ($patternN === 0) {
                continue;
            }

            $out .= ' /' . $pid . ' ' . $patternN . ' 0 R';
        }

        return $out;
    }

    /**
     * Return the first capture group of every match of a pattern in a content stream.
     *
     * @param non-empty-string $regex Regular expression with one capture group.
     *
     * @return array<string>
     */
    protected function getPatternStreamMatches(string $regex, string $stream): array
    {
        $matches = [];
        $count = \preg_match_all($regex, $stream, $matches);

        return $count !== false && $count > 0 ? $matches[1] ?? [] : [];
    }

    /**
     * Build a minimized resources dictionary fragment for a pattern stream.
     *
     * @throws ColorException
     */
    protected function getPatternStreamResourceDict(string $stream): string
    {
        $fontNames = [];
        foreach ($this->getPatternStreamMatches(
            '/\/(F[0-9]+)[\t\n\x0B\f\r ]+[0-9\.\-]+[\t\n\x0B\f\r ]+Tf(?![0-9A-Za-z_])/',
            $stream,
        ) as $name) {
            $fontNames[$name] = true;
        }

        $extgstate = [];
        foreach ($this->getPatternStreamMatches('/\/GS([0-9]+)[\t\n\x0B\f\r ]+gs(?![0-9A-Za-z_])/', $stream) as $idx) {
            $extgstate[(int) $idx] = true;
        }

        // The ExtGState resources that carry a name of their own: the SVG masks
        // and the soft masks of the gradients.
        $gsNames = [];
        foreach ($this->getPatternStreamMatches(
            '/\/([A-Za-z][A-Za-z0-9_]*)[\t\n\x0B\f\r ]+gs(?![0-9A-Za-z_])/',
            $stream,
        ) as $name) {
            if (\preg_match('/^GS[0-9]+$/', $name) === 1) {
                continue;
            }

            $gsNames[$name] = true;
        }

        $patternNames = [];
        foreach ($this->getPatternStreamMatches(
            '/\/Pattern[\t\n\x0B\f\r ]+cs[\t\n\x0B\f\r ]+\/(PTN_[0-9A-F]+)[\t\n\x0B\f\r ]+scn(?![0-9A-Za-z_])/',
            $stream,
        ) as $name) {
            $patternNames[$name] = true;
        }

        $gradient = [];
        foreach ($this->getPatternStreamMatches('/\/Sh([0-9]+)[\t\n\x0B\f\r ]+sh(?![0-9A-Za-z_])/', $stream) as $idx) {
            $gradient[(int) $idx] = true;
        }

        $spotNames = [];
        // The stroking operator is the upper-case form of the non-stroking one.
        foreach ($this->getPatternStreamMatches(
            '/\/(CS[0-9]+)[\t\n\x0B\f\r ]+(?:cs|CS)(?![0-9A-Za-z_])/',
            $stream,
        ) as $name) {
            $spotNames[$name] = true;
        }

        $imageKeys = [];
        $xobjectKeys = [];
        foreach ($this->getPatternStreamMatches(
            '/\/([A-Za-z0-9_]+)[\t\n\x0B\f\r ]+Do(?![0-9A-Za-z_])/',
            $stream,
        ) as $key) {
            $imgm = [];
            if (\preg_match('/^IMG(?:plain|mask)?([0-9]+)$/', $key, $imgm) === 1) {
                $imageKeys[(int) ($imgm[1] ?? '0')] = true;
                continue;
            }
            if (isset($this->xobjects[$key])) {
                $xobjectKeys[$key] = true;
            }
        }

        $out = '';
        if ($fontNames !== []) {
            $fontEntries = $this->extractNamedResourceRefs($this->outfont->getOutFontDict(), \array_keys($fontNames));
            if ($fontEntries !== '') {
                $out .= ' /Font <<' . $fontEntries . ' >>';
            }
        }
        $out .= $this->mergeResourceEntries(
            $this->graph->getOutExtGStateResourcesByKeys(\array_map('intval', \array_keys($extgstate))),
            'ExtGState',
            $this->getSVGMaskExtGStateEntriesByKeys(\array_keys($gsNames))
                . $this->extractNamedResourceRefs($this->graph->getOutExtGStateResources(), \array_keys($gsNames)),
        );
        $out .= $this->mergeResourceEntries(
            $this->graph->getOutGradientResourcesByKeys(\array_map('intval', \array_keys($gradient))),
            'Pattern',
            $this->getPatternEntriesByKeys(\array_keys($patternNames)),
        );
        if ($spotNames !== []) {
            $spotEntries = $this->extractNamedResourceRefs(
                $this->color->getPdfSpotResources(),
                \array_keys($spotNames),
            );
            if ($spotEntries !== '') {
                $out .= ' /ColorSpace <<' . $spotEntries . ' >>';
            }
        }
        if ($imageKeys !== [] || $xobjectKeys !== []) {
            $out .= ' /XObject <<';
            if ($imageKeys !== []) {
                $out .= $this->image->getXobjectDictByKeys(\array_map('intval', \array_keys($imageKeys)));
            }
            if ($xobjectKeys !== []) {
                foreach (\array_keys($xobjectKeys) as $xid) {
                    $xobjn = $this->xobjects[$xid]['n'] ?? 0;
                    $out .= ' /' . $xid . ' ' . (int) $xobjn . ' 0 R';
                }
            }
            $out .= ' >>';
        }

        return $out;
    }

    /**
     * Extract named object references from a resource dictionary fragment.
     *
     * @param string $dict Full dictionary fragment (e.g. '/Font << /F1 1 0 R >>').
     * @param array<string> $names Resource names to retain.
     */
    protected function extractNamedResourceRefs(string $dict, array $names): string
    {
        if ($dict === '' || $names === []) {
            return '';
        }

        $out = '';
        foreach ($names as $name) {
            if ($name === '') {
                continue;
            }

            $match = [];
            $ok = \preg_match(
                '/\/'
                . \preg_quote($name, '/')
                . '[\t\n\x0B\f\r ]+([0-9]+)[\t\n\x0B\f\r ]+0[\t\n\x0B\f\r ]+R(?![0-9A-Za-z_])/',
                $dict,
                $match,
            );
            if ($ok === 1 && isset($match[1])) {
                $out .= ' /' . $name . ' ' . (int) $match[1] . ' 0 R';
            }
        }

        return $out;
    }
}
