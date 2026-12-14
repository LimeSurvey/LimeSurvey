<?php

declare(strict_types=1);

/**
 * StructTree.php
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

use Com\Tecnick\Pdf\Encrypt\Exception as EncryptException;
use Com\Tecnick\Unicode\Exception as UnicodeException;

/**
 * Com\Tecnick\Pdf\Output\StructTree
 *
 * PDF/UA logical structure tree.
 *
 * @category  Library
 * @package   Pdf
 * @author    Nicola Asuni <info@tecnick.com>
 * @copyright 2002-2026 Nicola Asuni - Tecnick.com LTD
 * @license   https://www.gnu.org/copyleft/lesser.html GNU-LGPL v3 (see LICENSE)
 * @link      https://github.com/tecnickcom/tc-lib-pdf
 *
 * @phpstan-require-extends \Com\Tecnick\Pdf\Output
 *
 * @phpstan-import-type TPdfUaStructElem from \Com\Tecnick\Pdf\Base
 * @phpstan-import-type TPdfUaStructKid from \Com\Tecnick\Pdf\Base
 */
trait StructTree
{
    /**
     * Returns the PDF StructTreeRoot entry for tagged PDF modes.
     *
     * @throws EncryptException
     * @throws UnicodeException
     */
    protected function getOutStructTreeRoot(): string
    {
        $this->pagestructelems = [];
        if (!$this->isTaggedMode()) {
            $this->pagestructparents = [];
            $this->annotstructparents = [];
            $this->structtreerootoid = 0;
            return '';
        }

        $structLog = $this->addAnnotationStructElems($this->pdfuaStructLog);
        if ($structLog === []) {
            $this->annotstructparents = [];
            $this->structtreerootoid = 0;
            return '';
        }

        // Build pid -> page OID map from serialized page data.
        $pidToOid = $this->getStructPageOidMap();

        $parentTreeOid = ++$this->pon;
        $structTreeRootOid = $parentTreeOid + 1;
        $documentStructElemOid = $parentTreeOid + 2;
        $namespaceOid = 0;
        if ($this->pdfuaMode === 'pdfua2') {
            $namespaceOid = $parentTreeOid + 3;
        }

        // Assign OIDs to each struct elem entry.
        // $elemOids[i] = OID for $structLog[i]
        $elemOids = [];
        $nextOid = $parentTreeOid + ($namespaceOid > 0 ? 4 : 3);
        foreach ($structLog as $idx => $_entry) {
            $elemOids[$idx] = $nextOid++;
        }

        $this->pon = $nextOid - 1;
        $this->structtreerootoid = $structTreeRootOid;

        $rootEntryIdx = $this->getStructRootEntryIdx($structLog);

        // Document StructElem.
        $firstPageOid = $this->pagestructparents === [] ? 0 : (int) \array_key_first($this->pagestructparents);
        $firstRootEntry = $rootEntryIdx === [] ? null : $structLog[$rootEntryIdx[0]] ?? null;
        if ($firstRootEntry !== null) {
            $firstTaggedPageOid = $pidToOid[$firstRootEntry['pid']] ?? 0;
            if ($firstTaggedPageOid > 0) {
                $firstPageOid = $firstTaggedPageOid;
            }
        }

        $rootElemRefsStr = \implode(' ', \array_map(
            static fn(int $idx): string => ($elemOids[$idx] ?? 0) . ' 0 R',
            $rootEntryIdx,
        ));
        $documentStructElem = '<< /Type /StructElem /S /Document /P ' . $structTreeRootOid . ' 0 R';
        if ($firstPageOid > 0) {
            $documentStructElem .= ' /Pg ' . $firstPageOid . ' 0 R';
        }

        if ($namespaceOid > 0) {
            $documentStructElem .= ' /NS ' . $namespaceOid . ' 0 R';
        }

        $documentStructElem .= ' /K [ ' . $rootElemRefsStr . ' ] >>';

        // Nested StructElems and ParentTree map.
        [$entryOrder, $entryParentOid] = $this->getStructEntryOrder(
            $structLog,
            $rootEntryIdx,
            $elemOids,
            $documentStructElemOid,
        );

        // The elements are visited in document order, so the first one recorded for a
        // page is the element a destination or a reference to that page points at.
        foreach ($entryOrder as $entryIdx => $entry) {
            $pageOid = $pidToOid[$entry['pid']] ?? 0;
            if ($pageOid > 0 && !isset($this->pagestructelems[$pageOid])) {
                $this->pagestructelems[$pageOid] = $elemOids[$entryIdx] ?? 0;
            }
        }

        $parentTreeMap = [];
        $annotParentMap = [];
        $structElemsOut = '';
        foreach ($entryOrder as $entryIdx => $entry) {
            $structElemsOut .= $this->getOutStructElem(
                $structLog,
                $entryIdx,
                $entry,
                $pidToOid,
                $elemOids,
                $entryParentOid[$entryIdx] ?? $documentStructElemOid,
                $parentTreeMap,
                $annotParentMap,
            );
        }

        $nextParentKey = 0;
        $parentNums = $this->getOutStructParentNums($parentTreeMap, $annotParentMap, $nextParentKey);

        $out = $parentTreeOid . ' 0 obj' . "\n" . '<< /Nums [' . $parentNums . ' ] >>' . "\n" . 'endobj' . "\n";

        $namespaceOut = '';
        if ($namespaceOid > 0) {
            $namespaceOut =
                $namespaceOid
                . ' 0 obj'
                . "\n"
                . '<< /Type /Namespace /NS '
                . $this->getOutTextString('http://iso.org/pdf2/ssn', $namespaceOid, true)
                . ' >>'
                . "\n"
                . 'endobj'
                . "\n";
        }

        return (
            $out
            . $structTreeRootOid
            . ' 0 obj'
            . "\n"
            . '<< /Type /StructTreeRoot /ParentTree '
            . $parentTreeOid
            . ' 0 R /ParentTreeNextKey '
            . $nextParentKey
            . ' /K [ '
            . $documentStructElemOid
            . ' 0 R ]'
            . ($namespaceOid > 0 ? ' /Namespaces [ ' . $namespaceOid . ' 0 R ]' : '')
            . ' >>'
            . "\n"
            . 'endobj'
            . "\n"
            . $documentStructElemOid
            . ' 0 obj'
            . "\n"
            . $documentStructElem
            . "\n"
            . 'endobj'
            . "\n"
            . $namespaceOut
            . $structElemsOut
        );
    }

    /**
     * Returns the object number of each page, keyed by page ID.
     *
     * @return array<int, int>
     */
    protected function getStructPageOidMap(): array
    {
        $pidToOid = [];
        foreach ($this->page->getPages() as $page) {
            $page += ['n' => 0];
            $pid = (int) $page['pid'];
            $pageObjN = (int) $page['n'];
            if ($pid < 0 || $pageObjN < 1) {
                continue;
            }

            $pidToOid[$pid] = $pageObjN;
        }

        return $pidToOid;
    }

    /**
     * Returns the indexes of the structure elements that are not the child of another one.
     *
     * @param array<int, TPdfUaStructElem> $structLog Completed structure elements.
     *
     * @return list<int>
     */
    protected function getStructRootEntryIdx(array $structLog): array
    {
        $childEntryIdx = [];
        foreach ($structLog as $entry) {
            foreach ($entry['kids'] as $kid) {
                if ($kid['type'] !== 'elem') {
                    continue;
                }

                $childEntryIdx[$kid['id']] = true;
            }
        }

        $rootEntryIdx = [];
        foreach ($structLog as $idx => $_entry) {
            if (isset($childEntryIdx[$idx])) {
                continue;
            }

            $rootEntryIdx[] = $idx;
        }

        return $rootEntryIdx;
    }

    /**
     * Returns the structure elements in document order and the object number of the
     * parent of each one.
     *
     * @param array<int, TPdfUaStructElem> $structLog Completed structure elements.
     * @param list<int> $rootEntryIdx Indexes of the top-level elements.
     * @param array<int, int> $elemOids Object number of each element.
     * @param int $documentOid Object number of the Document structure element.
     *
     * @return array{0: array<int, TPdfUaStructElem>, 1: array<int, ?int>}
     */
    protected function getStructEntryOrder(
        array $structLog,
        array $rootEntryIdx,
        array $elemOids,
        int $documentOid,
    ): array {
        $entryParentOid = [];
        $entryOrder = [];
        $entryStack = [];
        $parentStack = [];
        foreach (\array_reverse($rootEntryIdx) as $rootIdx) {
            $entryStack[] = $rootIdx;
            $parentStack[] = $documentOid;
        }

        while ($entryStack !== []) {
            $entryIdx = \array_pop($entryStack);
            $parentOid = \array_pop($parentStack);
            if (isset($entryParentOid[$entryIdx])) {
                continue;
            }

            $entry = $structLog[$entryIdx] ?? null;
            if ($entry === null) {
                continue;
            }

            $entryParentOid[$entryIdx] = $parentOid;
            $entryOrder[$entryIdx] = $entry;
            $entryOid = $elemOids[$entryIdx] ?? 0;
            $childElemIdx = [];
            foreach ($entry['kids'] as $kid) {
                if ($kid['type'] !== 'elem') {
                    continue;
                }

                $childElemIdx[] = $kid['id'];
            }

            foreach (\array_reverse($childElemIdx) as $kidIdx) {
                $entryStack[] = $kidIdx;
                $parentStack[] = $entryOid;
            }
        }

        return [$entryOrder, $entryParentOid];
    }

    /**
     * Returns the object of a structure element, and records its marked-content and
     * annotation parents.
     *
     * @param array<int, TPdfUaStructElem> $structLog Completed structure elements.
     * @param int $entryIdx Index of the element in $structLog.
     * @param TPdfUaStructElem $entry Structure element.
     * @param array<int, int> $pidToOid Object number of each page, keyed by page ID.
     * @param array<int, int> $elemOids Object number of each element.
     * @param int $parentOid Object number of the parent element.
     * @param array<int, array<int, int>> $parentTreeMap Element of each MCID, keyed by page object.
     * @param array<int, int> $annotParentMap Element of each annotation object.
     *
     * @throws EncryptException
     * @throws UnicodeException
     */
    protected function getOutStructElem(
        array $structLog,
        int $entryIdx,
        array $entry,
        array $pidToOid,
        array $elemOids,
        int $parentOid,
        array &$parentTreeMap,
        array &$annotParentMap,
    ): string {
        $elemOid = $elemOids[$entryIdx] ?? 0;
        $entryLang = $entry['lang'] ?? null;
        $entry += ['annots' => [], 'alt' => '', 'attr' => [], 'bbox' => [], 'refpid' => -1];
        $entryPageOid = $pidToOid[$entry['pid']] ?? 0;
        $kidsOut = $this->getOutStructElemKids(
            $entry['kids'],
            $entry['annots'],
            $elemOids,
            $elemOid,
            $entryPageOid,
            $pidToOid,
            $parentTreeMap,
            $annotParentMap,
        );

        $altOut = '';
        if ($entry['alt'] !== '') {
            $altOut = ' /Alt ' . $this->getOutTextString($entry['alt'], $elemOid, true);
        }

        [$idOut, $attrOut] = $this->getOutStructElemAttr(
            $structLog,
            $entryIdx,
            $entry['attr'],
            $entry['bbox'],
            $elemOid,
        );

        // An element that refers to a target elsewhere in the document, such as a
        // table of contents item, names the structure element of the target page.
        $refOut = '';
        $refPid = $entry['refpid'];
        $refElemOid = 0;
        if (\array_key_exists($refPid, $pidToOid)) {
            $refElemOid = $this->getPageStructElemOid($pidToOid[$refPid]);
        }

        if ($refElemOid > 0 && $refElemOid !== $elemOid) {
            $refOut = ' /Ref [' . $refElemOid . ' 0 R]';
        }

        $langOut = '';
        if ($entryLang !== null) {
            $langOut = ' /Lang ' . $this->getOutTextString($entryLang, $elemOid, true);
        }

        return (
            $elemOid
            . ' 0 obj'
            . "\n"
            . '<< /Type /StructElem /S /'
            . $entry['role']
            . ' /P '
            . $parentOid
            . ' 0 R'
            . ' /Pg '
            . $entryPageOid
            . ' 0 R'
            . $langOut
            . $altOut
            . $idOut
            . $attrOut
            . $refOut
            . ' /K ['
            . $kidsOut
            . ' ] >>'
            . "\n"
            . 'endobj'
            . "\n"
        );
    }

    /**
     * Returns the kids of a structure element: child elements, marked-content
     * references and annotation object references.
     *
     * @param array<array-key, TPdfUaStructKid> $kids Element kids.
     * @param array<array-key, int> $annots Annotation object numbers.
     * @param array<int, int> $elemOids Object number of each element.
     * @param int $elemOid Object number of the element.
     * @param int $entryPageOid Object number of the element page.
     * @param array<int, int> $pidToOid Object number of each page, keyed by page ID.
     * @param array<int, array<int, int>> $parentTreeMap Element of each MCID, keyed by page object.
     * @param array<int, int> $annotParentMap Element of each annotation object.
     */
    protected function getOutStructElemKids(
        array $kids,
        array $annots,
        array $elemOids,
        int $elemOid,
        int $entryPageOid,
        array $pidToOid,
        array &$parentTreeMap,
        array &$annotParentMap,
    ): string {
        $kidsOut = '';
        foreach ($kids as $kid) {
            if ($kid['type'] === 'elem') {
                $childIdx = $kid['id'];
                $kidsOut .= ' ' . ($elemOids[$childIdx] ?? 0) . ' 0 R';
                continue;
            }

            $mcid = $kid['id'];
            // Each MCID belongs to the page it was emitted on, which may differ from
            // the element's own page when the element's content wraps across a page
            // break. Use the kid's page so the MCR /Pg and ParentTree key are correct.
            $kidPageOid = isset($kid['pid']) ? $pidToOid[$kid['pid']] ?? $entryPageOid : $entryPageOid;
            if ($kidPageOid > 0) {
                $parentTreeMap[$kidPageOid][$mcid] = $elemOid;
            }

            $kidsOut .= ' << /Type /MCR /Pg ' . $kidPageOid . ' 0 R /MCID ' . $mcid . ' >>';
        }

        if ($annots !== []) {
            foreach ($annots as $annotOid) {
                if ($annotOid <= 0) {
                    continue;
                }

                $annotParentMap[$annotOid] = $elemOid;
                $kidsOut .= ' << /Type /OBJR /Pg ' . $entryPageOid . ' 0 R /Obj ' . $annotOid . ' 0 R >>';
            }
        }

        return $kidsOut;
    }

    /**
     * Returns the /ID entry and the /A attributes (layout bounding box, table header
     * associations, spans and other attributes) of a structure element.
     *
     * @param array<int, TPdfUaStructElem> $structLog Completed structure elements.
     * @param int $entryIdx Index of the element in $structLog.
     * @param array<string, string> $attr Element attributes.
     * @param array<int, float> $bbox Element bounding box, or empty.
     * @param int $elemOid Object number of the element.
     *
     * @return array{0: string, 1: string}
     *
     * @throws EncryptException
     * @throws UnicodeException
     */
    protected function getOutStructElemAttr(
        array $structLog,
        int $entryIdx,
        array $attr,
        array $bbox,
        int $elemOid,
    ): array {
        // The /BBox Layout attribute only applies to elements laid out on a single
        // page, so it is skipped when the element content is split by a page break.
        $bboxPairs = '';
        if (isset($bbox[0], $bbox[1], $bbox[2], $bbox[3]) && $this->isSinglePageStructElem($structLog, $entryIdx)) {
            $bboxPairs = \sprintf(' /O /Layout /BBox [%F %F %F %F]', $bbox[0], $bbox[1], $bbox[2], $bbox[3]);
        }

        $attrOut = '';
        $idOut = '';
        $attrPairs = $bboxPairs;
        if ($attr !== []) {
            foreach ($attr as $akey => $aval) {
                if ($akey === 'O' && $bboxPairs !== '') {
                    // The Layout owner is already set by the bounding box.
                    continue;
                }

                if ($akey === '' || $aval === '') {
                    continue;
                }

                if ($akey === 'ID') {
                    $idOut = ' /ID ' . $this->getOutTextString($aval, $elemOid, false);
                    continue;
                }

                if ($akey === 'Headers') {
                    $headerIds = \preg_split('/[\t\n\x0B\f\r ,]+/', \trim($aval));
                    if ($headerIds === false) {
                        continue;
                    }

                    $headerOut = '';
                    foreach ($headerIds as $headerId) {
                        if ($headerId === '') {
                            continue;
                        }

                        $headerOut .= ' ' . $this->getOutTextString($headerId, $elemOid, false);
                    }

                    if ($headerOut !== '') {
                        $attrPairs .= ' /Headers [' . $headerOut . ' ]';
                    }
                    continue;
                }

                if ($akey === 'ColSpan' || $akey === 'RowSpan') {
                    // Table span attributes are integers, not names (ISO 32000-1 table 348).
                    if (\is_numeric($aval)) {
                        $attrPairs .= ' /' . $akey . ' ' . (int) $aval;
                    }

                    continue;
                }

                $attrPairs .=
                    ' /' . $this->encrypt->encodeNameObject($akey) . ' /' . $this->encrypt->encodeNameObject($aval);
            }
        }

        if ($attrPairs !== '') {
            $attrOut = ' /A <<' . $attrPairs . ' >>';
        }

        return [$idOut, $attrOut];
    }

    /**
     * Returns the ParentTree numbers: the elements of the marked content of each page,
     * then the element of each annotation, whose parent keys are recorded.
     *
     * @param array<int, array<int, int>> $parentTreeMap Element of each MCID, keyed by page object.
     * @param array<int, int> $annotParentMap Element of each annotation object.
     * @param int $nextParentKey Set to the next free parent key.
     */
    protected function getOutStructParentNums(array $parentTreeMap, array $annotParentMap, int &$nextParentKey): string
    {
        $parentNums = '';
        foreach ($this->pagestructparents as $pageOid => $key) {
            $parentNums .= ' ' . $key . ' [';
            if (isset($parentTreeMap[$pageOid])) {
                \ksort($parentTreeMap[$pageOid]);
                foreach ($parentTreeMap[$pageOid] as $structElemOid) {
                    $parentNums .= ' ' . $structElemOid . ' 0 R';
                }
            }

            $parentNums .= ' ]';
        }

        $this->annotstructparents = [];
        $nextParentKey = \count($this->pagestructparents);
        if ($annotParentMap !== []) {
            \ksort($annotParentMap);
            foreach ($annotParentMap as $annotOid => $structElemOid) {
                $this->annotstructparents[$annotOid] = $nextParentKey;
                $parentNums .= ' ' . $nextParentKey . ' ' . $structElemOid . ' 0 R';
                ++$nextParentKey;
            }
        }

        return $parentNums;
    }

    /**
     * Returns the object number of the first structure element emitted on the given
     * page, or 0 when the page carries none.
     *
     * @param int $pageObjN Object number of the page.
     */
    protected function getPageStructElemOid(int $pageObjN): int
    {
        return $this->pagestructelems[$pageObjN] ?? 0;
    }

    /**
     * Appends a structure element for every annotation that is not nested in one already.
     *
     * ISO 14289-1 requires a Widget annotation to be nested in a Form element, a Link
     * annotation in a Link element, and every other annotation, except PrinterMark and
     * Popup, in an Annot element.
     *
     * @param array<int, TPdfUaStructElem> $structLog Completed structure elements.
     *
     * @return array<int, TPdfUaStructElem>
     */
    protected function addAnnotationStructElems(array $structLog): array
    {
        $tagged = [];
        foreach ($structLog as $entry) {
            foreach ($entry['annots'] ?? [] as $annotOid) {
                $tagged[$annotOid] = true;
            }
        }

        foreach ($this->page->getPages() as $page) {
            $page += ['annotrefs' => [], 'pid' => 0];
            foreach ($page['annotrefs'] as $annotOid) {
                $oid = (int) $annotOid;
                $role = isset($tagged[$oid]) ? '' : $this->getAnnotationStructRole($oid);
                if ($role === '') {
                    continue;
                }

                $tagged[$oid] = true;
                $structLog[] = [
                    'role' => $role,
                    'pid' => (int) $page['pid'],
                    'mcids' => [],
                    'kids' => [],
                    'annots' => [$oid],
                ];
            }
        }

        return $structLog;
    }

    /**
     * Returns the structure element role that nests the given annotation, or an empty
     * string when the annotation needs none.
     */
    protected function getAnnotationStructRole(int $oid): string
    {
        // The signature widgets are written by getOutSignatureFields() and
        // getOutSignature(), so they never reach the annotation registry.
        if (\array_key_exists($oid, $this->getSignatureWidgetFields())) {
            return 'Form';
        }

        $annot = $this->annotation[$oid] ?? null;
        if ($annot === null) {
            return '';
        }

        return match (\strtolower($annot['opt']['subtype'])) {
            'link' => 'Link',
            'widget' => 'Form',
            '', 'printermark' => '',
            default => 'Annot',
        };
    }

    /**
     * Returns true when a structure element and its whole subtree sit on a single page.
     *
     * @param array<int, TPdfUaStructElem> $structLog Completed structure elements.
     * @param int $entryIdx Index of the element to inspect in $structLog.
     */
    protected function isSinglePageStructElem(array $structLog, int $entryIdx): bool
    {
        $pids = [];
        $seen = [];
        $stack = [$entryIdx];
        while ($stack !== []) {
            $idx = (int) \array_pop($stack);
            $entry = $structLog[$idx] ?? null;
            if ($entry === null || isset($seen[$idx])) {
                continue;
            }

            $seen[$idx] = true;
            $pids[$entry['pid']] = true;
            foreach ($entry['kids'] as $kid) {
                if ($kid['type'] === 'elem') {
                    $stack[] = $kid['id'];
                    continue;
                }

                $pids[$kid['pid'] ?? $entry['pid']] = true;
            }
        }

        return \count($pids) <= 1;
    }

    /**
     * Inject StructParents entries into serialized page objects for PDF/UA mode.
     *
     * Each page object follows the content stream object of its page, so only an
     * object header preceded by "endstream" and "endobj" lines is taken as a page
     * header. Every header is matched once, in a single pass.
     */
    protected function setPageStructParents(string $pdfpages): string
    {
        $this->pagestructparents = [];
        $entries = [];
        $parentKey = 0;
        foreach ($this->page->getPages() as $page) {
            $page += ['n' => 0, 'annotrefs' => []];
            $pageObjN = (int) $page['n'];
            if ($pageObjN < 1 || isset($entries[$pageObjN])) {
                continue;
            }

            $entries[$pageObjN] =
                '/StructParents ' . $parentKey . "\n" . ($page['annotrefs'] === [] ? '' : '/Tabs /S' . "\n");
            $this->pagestructparents[$pageObjN] = $parentKey;
            ++$parentKey;
        }

        if ($entries === []) {
            return $pdfpages;
        }

        $out = \preg_replace_callback(
            '/(?<=\nendstream\nendobj\n)([0-9]+) 0 obj\n<<\n\/Type \/Page\n/',
            static fn(array $match): string => ($match[0] ?? '') . ($entries[(int) ($match[1] ?? 0)] ?? ''),
            $pdfpages,
        );

        return $out ?? $pdfpages;
    }
}
