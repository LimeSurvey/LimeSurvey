<?php

declare(strict_types=1);

/**
 * Catalog.php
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

use Com\Tecnick\File\Exception as FileException;
use Com\Tecnick\Pdf\AsciiPattern;
use Com\Tecnick\Pdf\Encrypt\Exception as EncryptException;
use Com\Tecnick\Pdf\Exception;
use Com\Tecnick\Pdf\Exception as PdfException;
use Com\Tecnick\Pdf\Font\Exception as FontException;
use Com\Tecnick\Pdf\Page\Exception as PageException;
use Com\Tecnick\Unicode\Exception as UnicodeException;

/**
 * Com\Tecnick\Pdf\Output\Catalog
 *
 * Document catalog, page labels, optional content, destinations, embedded files,
 * JavaScript and bookmarks.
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
 * @phpstan-import-type TOutline from \Com\Tecnick\Pdf\Base
 */
trait Catalog
{
    /**
     * Returns the PDF Catalog entry.
     *
     * @return string PDF Catalog object.
     *
     * @throws UnicodeException
     * @throws EncryptException
     * @throws FontException
     * @throws PageException
     */
    protected function getOutCatalog(): string
    {
        $oid = ++$this->pon;
        $this->objid['catalog'] = $oid;
        return $this->buildCatalogObject($oid);
    }

    /**
     * Returns the /PageLabels catalog entry built from the labels of the pages, or an
     * empty string when no page has a label. Each labelled page starts a label range
     * that runs up to the next labelled page; when the first page has no label, the
     * pages before the first labelled page are numbered with decimal numbers from 1.
     * The labels are independent of the page numbers printed through page aliases.
     *
     * @param int $oid Object number of the catalog.
     *
     * @throws EncryptException
     * @throws UnicodeException
     */
    protected function getOutPageLabels(int $oid): string
    {
        $nums = '';
        $idx = 0;
        foreach ($this->page->getPages() as $page) {
            $label = $page['label'] ?? null;
            if ($label === null) {
                ++$idx;
                continue;
            }

            if ($nums === '' && $idx > 0) {
                $nums = ' 0 << /S /D >>';
            }

            $nums .= ' ' . $idx . ' <<';
            if ($label['style'] !== '') {
                $nums .= ' /S /' . $label['style'];
            }

            if ($label['prefix'] !== '') {
                $nums .= ' /P ' . $this->getOutTextString($label['prefix'], $oid, true);
            }

            if ($label['start'] > 1) {
                $nums .= ' /St ' . $label['start'];
            }

            $nums .= ' >>';
            ++$idx;
        }

        return $nums === '' ? '' : ' /PageLabels << /Nums [' . $nums . ' ] >>';
    }

    /**
     * Build the Catalog object body for a given (already allocated) object number.
     *
     * Split out of getOutCatalog so the catalog can be re-emitted with the same
     * object number in a post-signing incremental revision (adding the /DSS
     * reference for PAdES B-LT). The method only reads state and is idempotent:
     * re-running it against the same document state yields identical bytes, so
     * emitting a second catalog version is safe.
     *
     * @return string PDF Catalog object.
     *
     * @throws UnicodeException
     * @throws EncryptException
     * @throws FontException
     * @throws PageException
     */
    protected function buildCatalogObject(int $oid): string
    {
        $out =
            $oid
            . ' 0 obj'
            . "\n"
            . '<<'
            . ' /Type /Catalog'
            . ' /Version /'
            . $this->pdfver
            //.' /Extensions <<>>'
            . ' /Pages '
            . $this->objid['pages']
            . ' 0 R'
            . $this->getOutPageLabels($oid);

        [$names, $afrefs] = $this->getOutCatalogNames($oid);
        $out .= $afrefs;

        // Only emit the /Names dictionary when it actually has content.
        if ($names !== '') {
            $out .= ' /Names <<' . $names . ' >>';
        }

        if ($this->objid['dests'] !== 0) {
            $out .= ' /Dests ' . $this->objid['dests'] . ' 0 R';
        }

        $objid = $this->objid + ['dss' => 0];
        $dssObjId = $objid['dss'];
        if ($dssObjId !== 0) {
            $out .= ' /DSS ' . $dssObjId . ' 0 R';
        }

        $out .= $this->getOutViewerPref();

        if ($this->display['layout'] !== '') {
            $out .= ' /PageLayout /' . $this->display['layout'];
        }

        if ($this->outlines !== []) {
            $out .= ' /Outlines ' . $this->outlinerootoid . ' 0 R';
            if ($this->display['mode'] === '') {
                $this->display['mode'] = 'UseOutlines';
            }
        }

        if ($this->display['mode'] !== '') {
            $out .= ' /PageMode /' . $this->display['mode'];
        }

        //$out .= ' /Threads []';

        $out .= $this->getOutCatalogOpenAction();

        //$out .= ' /AA <<>>';
        //$out .= ' /URI <<>>';
        $out .= ' /Metadata ' . $this->objid['xmp'] . ' 0 R';
        if ($this->structtreerootoid > 0) {
            $out .= ' /StructTreeRoot ' . $this->structtreerootoid . ' 0 R';
        }

        if ($this->isTaggedMode()) {
            $out .= ' /MarkInfo << /Marked true >>';
        }

        $language = $this->getDocumentLanguage();

        if ($language !== '') {
            $out .= ' /Lang ' . $this->getOutTextString($language, $oid, true);
        }

        //$out .= ' /SpiderInfo <<>>';
        $out .= $this->getOutputIntents();
        //$out .= ' /PieceInfo <<>>';
        $out .= $this->getPDFLayers();

        $out .= $this->getOutAcroForm($oid);

        //$out .= ' /Legal <<>>';
        //$out .= ' /Requirements []';
        //$out .= ' /Collection <<>>';
        //$out .= ' /NeedsRendering true';

        $out .= ' >>' . "\n" . 'endobj' . "\n";
        return $out;
    }

    /**
     * Returns the /Names entries (JavaScript and embedded files) of the Catalog and
     * the /AF (associated files) entry.
     *
     * @return array{0: string, 1: string}
     *
     * @throws EncryptException
     */
    protected function getOutCatalogNames(int $oid): array
    {
        $afrefs = '';
        $names = '';
        if ($this->pdfa === 0 && !$this->pdfx && $this->pdfuaMode === '' && $this->jstree !== '') {
            $names .= ' /JavaScript ' . $this->jstree;
        }

        // The file objects are suppressed in the modes that forbid them, so the
        // catalog must not reference them either.
        if ($this->embeddedfiles !== [] && !$this->forbidsEmbeddedFiles()) {
            $afnames = [];
            $afobjs = [];
            foreach ($this->embeddedfiles as $efname => $efdata) {
                // The EmbeddedFiles name-tree key must be a plain (PDFDocEncoded)
                // byte string matching the Filespec /F, not UTF-16BE, otherwise
                // readers cannot resolve the embedded file by name.
                $afnames[] = $this->encrypt->escapeDataString($efname, $oid) . ' ' . $efdata['f'] . ' 0 R';
                $afobjs[] = $efdata['f'] . ' 0 R';
            }
            $names .= ' /EmbeddedFiles << /Names [ ' . \implode(' ', $afnames) . ' ] >>';
            // The /AF (Associated Files) array is an entry of the document Catalog
            // dictionary itself, not of the /Names tree (ISO 32000-2, PDF/A-3).
            $afrefs = ' /AF [ ' . \implode(' ', $afobjs) . ' ]';
        }

        return [$names, $afrefs];
    }

    /**
     * Returns the /OpenAction entry of the Catalog for the display zoom, or ''.
     *
     * @throws PageException
     */
    protected function getOutCatalogOpenAction(): string
    {
        $firstpage = $this->page->getPage(0);
        $fpo = (int) $firstpage['n'];
        if ($this->display['zoom'] === 'fullpage') {
            return ' /OpenAction [' . $fpo . ' 0 R /Fit]';
        } elseif ($this->display['zoom'] === 'fullwidth') {
            return ' /OpenAction [' . $fpo . ' 0 R /FitH null]';
        } elseif ($this->display['zoom'] === 'real') {
            return ' /OpenAction [' . $fpo . ' 0 R /XYZ null null 1]';
        } elseif (!\is_string($this->display['zoom'])) {
            $zoomVal = (float) $this->display['zoom'];
            return \sprintf(' /OpenAction [' . $fpo . ' 0 R /XYZ null null %F]', $zoomVal / 100);
        }

        return '';
    }

    /**
     * Returns the /AcroForm entry of the Catalog with the form and signature fields,
     * and the /Perms entry of a certification or usage rights signature, or ''.
     *
     * @throws EncryptException
     * @throws FontException
     */
    protected function getOutAcroForm(int $oid): string
    {
        $isSign = $this->sign;
        $signature = $this->signature;

        if (
            !(
                $this->objid['form'] !== []
                || $isSign
                && (int) $signature['cert_type'] >= 0
                || $signature['appearance']['empty'] !== []
            )
        ) {
            return '';
        }

        $certType = (int) $signature['cert_type'];
        $out = ' /AcroForm << /Fields [' . $this->getOutAcroFormFieldRefs() . ']';
        // It's better to turn off this value and set the appearance stream for
        // each annotation (/AP) to avoid conflicts with signature fields.
        if ($signature['approval'] !== 'A') {
            $out .= ' /NeedAppearances false';
        }

        if ($isSign && $certType >= 0) {
            if ($certType > 0) {
                $out .= ' /SigFlags 3';
            } else {
                $out .= ' /SigFlags 1';
            }
        }

        //$out .= ' /CO ';

        $fontIndex = $this->getAcroFormDefaultFontIndex();

        if ($this->annotation_fonts !== []) {
            $out .= ' /DR << /Font <<';
            foreach ($this->annotation_fonts as $fontkey => $fontid) {
                $fontData = $this->font->getFont($fontkey);
                $fontObjId = (int) $fontData['n'];
                $out .= ' /F' . $fontid . ' ' . $fontObjId . ' 0 R';
            }

            $out .= ' >> >>';
        }

        if ($fontIndex > 0) {
            $out .= ' /DA ' . $this->encrypt->escapeDataString('/F' . $fontIndex . ' 0 Tf 0 g', $oid);
        }

        $out .= ' /Q ' . ($this->rtl ? '2' : '0');
        //$out .= ' /XFA ';
        $out .= ' >>';

        // signatures
        if ($isSign && $certType >= 0 && $signature['approval'] !== 'A') {
            $out .= ' /Perms << ';
            if ($certType > 0) {
                $out .= '/DocMDP ';
            } else {
                $out .= '/UR3 ';
            }

            $out .= ($this->objid['signature'] + 1) . ' 0 R >>';
        }

        return $out;
    }

    /**
     * Returns the object references of the AcroForm fields: the signature, the empty
     * signature fields, the form fields and the document timestamp field.
     */
    protected function getOutAcroFormFieldRefs(): string
    {
        $objrefs = '';
        $certType = (int) $this->signature['cert_type'];
        if ($this->sign && $certType >= 0) {
            // set reference for signature object
            $objrefs .= $this->objid['signature'] . ' 0 R';
        }

        if ($this->signature['appearance']['empty'] !== []) {
            foreach ($this->signature['appearance']['empty'] as $esa) {
                // set reference for empty signature objects
                $objrefs .= ' ' . $esa['objid'] . ' 0 R';
            }
        }

        if ($this->objid['form'] !== []) {
            foreach ($this->objid['form'] as $objid) {
                $objrefs .= ' ' . $objid . ' 0 R';
            }
        }

        // PAdES B-LTA document-timestamp field, added in a post-signing revision.
        if ($this->objid['doctimestamp'] !== 0) {
            $objrefs .= ' ' . $this->objid['doctimestamp'] . ' 0 R';
        }

        return $objrefs;
    }

    /**
     * Returns the font index to use in the AcroForm default appearance (/DA), or 0 if no font is loaded.
     *
     * The selected font is registered as an annotation font, so that it is always
     * listed in the AcroForm default resource dictionary (/DR).
     * The first annotation font is used when available, otherwise 'helvetica',
     * the current font, or the first loaded font.
     *
     * @throws FontException
     */
    protected function getAcroFormDefaultFontIndex(): int
    {
        if ($this->annotation_fonts !== []) {
            return (int) \reset($this->annotation_fonts);
        }

        $fontkey = '';
        if ($this->font->isValidKey('helvetica')) {
            $fontkey = 'helvetica';
        } elseif ($this->font->hasCurrentFont()) {
            $fontkey = $this->font->getCurrentFontKey();
        } else {
            $fonts = $this->font->getFonts();
            if ($fonts !== []) {
                $fontkey = \array_key_first($fonts);
            }
        }

        if ($fontkey === '') {
            return 0;
        }

        $fontIndex = (int) $this->font->getFont($fontkey)['i'];
        $this->annotation_fonts[$fontkey] = $fontIndex;
        return $fontIndex;
    }

    /**
     * Returns the PDF OCG entry.
     *
     * @throws EncryptException
     * @throws UnicodeException
     */
    protected function getOutOCG(): string
    {
        if ($this->pdflayer === []) {
            return '';
        }

        $out = '';
        foreach ($this->pdflayer as $key => $layer) {
            $oid = ++$this->pon;
            $this->pdflayer[$key]['objid'] = $oid;
            $out .= $oid . ' 0 obj' . "\n";

            $out .= '<< /Type /OCG /Name ' . $this->getOutTextString($layer['name'], $oid, true);

            if ($layer['intent'] !== '') {
                $out .= ' /Intent [' . $layer['intent'] . ']';
            }

            $out .= ' /Usage <<';
            $layer += ['print' => false];
            $printState = $this->getOnOff($layer['print']);
            $out .= ' /Print << /PrintState /' . $printState . ' >>';
            $out .= ' /View << /ViewState /' . $this->getOnOff($layer['view']) . ' >>';
            // Other (not-implemented) possible /Usage entries:
            //   CreatorInfo, Language, Export, Zoom, User, PageElement.
            $out .= ' >>'; // close /Usage

            $out .= ' >>' . "\n" . 'endobj' . "\n";
        }

        return $out;
    }

    /**
     * Returns the PDF Destinations entry.
     *
     * @throws PageException
     */
    protected function getOutDestinations(): string
    {
        if ($this->dests === []) {
            return '';
        }

        $oid = ++$this->pon;
        $this->objid['dests'] = $oid;
        $out = $oid . ' 0 obj' . "\n" . '<< ';
        foreach ($this->dests as $name => $dst) {
            $page = $this->page->getPage($dst['p']);
            $poid = (int) $page['n'];
            $pheight = $page['pheight'];
            $pgx = $this->toPoints($dst['x']);
            $pgy = $this->toYPoints($dst['y'], $pheight);
            $out .= ' /' . $name . ' ' . $this->getOutDestinationArray($poid, \sprintf('/XYZ %F %F null', $pgx, $pgy));
        }

        return $out . ' >>' . "\n" . 'endobj' . "\n";
    }

    /**
     * Returns the PDF Embedded Files entry.
     *
     * @return string Embedded files PDF objects.
     *
     * @throws PdfException
     * @throws UnicodeException
     * @throws EncryptException
     * @throws FileException
     */
    protected function getOutEmbeddedFiles(): string
    {
        if ($this->forbidsEmbeddedFiles()) {
            return '';
        }

        $out = '';
        \reset($this->embeddedfiles);
        foreach ($this->embeddedfiles as $name => $data) {
            if ($data['content'] !== '') {
                // if content is already set, use it
                $content = $data['content'];
            } else {
                try {
                    $content = $this->file->fileGetContents($data['file']);
                } catch (Exception) {
                    continue; // silently skip the file
                }

                $ctime = \filectime($data['file']);
                if ($ctime !== false) {
                    $data['creationDate'] = $ctime;
                }

                $mtime = \filemtime($data['file']);
                if ($mtime !== false) {
                    $data['modDate'] = $mtime;
                }
            }

            $rawsize = \strlen($content);
            if ($rawsize <= 0) {
                continue; // silently skip the file
            }

            // update name tree
            $oid = $data['f'];
            // embedded file specification object
            $out .=
                $oid
                . ' 0 obj'
                . "\n"
                . '<<'
                // /F is the PDFDocEncoded (ASCII) file name; it must NOT be
                // UTF-16BE encoded or readers (and ZUGFeRD/Factur-X validators)
                // fail to match the embedded file. /UF carries the Unicode name
                // as UTF-16BE WITH the mandatory byte order mark.
                . ' /Type /Filespec /F '
                . $this->encrypt->escapeDataString($name, $oid)
                . ' /UF '
                . $this->getOutTextString($name, $oid, true)
                . ' /AFRelationship /'
                . $data['afRelationship']
                . ' /Desc '
                . $this->getOutTextString($data['description'], $data['f'], true)
                . ' /EF <</F '
                . $data['n']
                . ' 0 R>>'
                . ' >>'
                . "\n"
                . 'endobj'
                . "\n";

            // embedded file object
            $filter = '';
            if ($this->pdfa === 3) {
                $filter = ' /Subtype /' . \str_replace(['/', '+'], ['#2F', '#2B'], $data['mimeType']);
            } elseif ($this->compress) {
                $content = \gzcompress($content);
                if ($content === false) {
                    throw new PdfException('Unable to compress content');
                }
                $filter = ' /Filter /FlateDecode';
            }

            $stream = $this->encrypt->encryptString($content, $data['n']);
            $out .=
                "\n"
                . $data['n']
                . ' 0 obj'
                . "\n"
                . '<<'
                . ' /Type /EmbeddedFile'
                . $filter
                . ' /Length '
                . \strlen($stream)
                . ' /Params <<'
                . ' /Size '
                . $rawsize
                . ' /CreationDate '
                . $this->getOutDateTimeString($data['creationDate'], $data['n'])
                . ' /ModDate '
                . $this->getOutDateTimeString($data['modDate'], $data['n'])
                . ' >>'
                . ' >>'
                . ' stream'
                . "\n"
                . $stream
                . "\n"
                . 'endstream'
                . "\n"
                . 'endobj'
                . "\n";
        }

        return $out;
    }

    /**
     * Returns the destination array for a target inside the document.
     *
     * The target is the page object, or the first structure element of that page
     * when the mode requires a structure destination (ISO 32000-2 clause 12.3.2.3).
     *
     * @param int    $pageObjN Object number of the destination page.
     * @param string $args     Destination arguments following the target, e.g. '/XYZ 0 100.0 null'.
     */
    protected function getOutDestinationArray(int $pageObjN, string $args): string
    {
        $target = $pageObjN;
        if ($this->requiresStructureDestinations()) {
            $elemOid = $this->getPageStructElemOid($pageObjN);
            if ($elemOid > 0) {
                $target = $elemOid;
            }
        }

        return \sprintf('[%u 0 R %s]', $target, $args);
    }

    /**
     * Returns the PDF Javascript entry.
     *
     * @throws \Throwable
     */
    protected function getOutJavascript(): string
    {
        if (
            $this->pdfa > 0
            || $this->pdfx
            || $this->pdfuaMode !== ''
            || $this->javascript === '' && $this->jsobjects === []
        ) {
            return '';
        }

        if (str_contains($this->javascript, 'this.addField')) {
            if (!$this->userrights['enabled']) {
                // $this->setUserRights();
            }

            // The following two lines are used to avoid form fields duplication after saving.
            // The addField method only works when releasing user rights (UR3).
            $pattern = "ftcpdfdocsaved=this.addField('%s','%s',%d,[%F,%F,%F,%F]);";
            $jsa = \sprintf($pattern, 'tcpdfdocsaved', 'text', 0, 0, 1, 0, 1);
            $jsb = "getField('tcpdfdocsaved').value='saved';";
            $this->javascript = $jsa . "\n" . $this->javascript . "\n" . $jsb;
        }

        $out = '';
        // name tree for javascript
        $njs = '<< /Names [';
        if ($this->javascript !== '') {
            // default Javascript object
            $oid = ++$this->pon;
            $out .=
                $oid
                . ' 0 obj'
                . "\n"
                . '<<'
                . ' /S /JavaScript /JS '
                . $this->getOutTextString($this->javascript, $oid, true)
                . ' >>'
                . "\n"
                . 'endobj'
                . "\n";
            $njs .= ' (EmbeddedJS) ' . $oid . ' 0 R';
        }

        foreach ($this->jsobjects as $key => $val) {
            // additional Javascript objects
            $oid = $val['n'];
            $out .=
                $oid
                . ' 0 obj'
                . "\n"
                . '<< '
                . '/S /JavaScript /JS '
                . $this->getOutTextString($val['js'], $oid, true)
                . ' >>'
                . "\n"
                . 'endobj'
                . "\n";
            if ($val['onload']) {
                $njs .= ' (JS' . $key . ') ' . $oid . ' 0 R';
            }
        }

        $njs .= ' ] >>';
        $this->jstree = $njs;
        return $out;
    }

    /**
     * Sort bookmarks by page and original position.
     */
    protected function sortBookmarks(): void
    {
        \usort($this->outlines, static fn(array $left, array $right): int => (int) $left['p'] <=> (int) $right['p']);
    }

    /**
     * Process the bookmarks to get the previous and next one.
     *
     * @return int first bookmark object ID
     */
    protected function processPrevNextBookmarks(): int
    {
        $numbookmarks = \count($this->outlines);
        $this->sortBookmarks();
        $lru = [];
        $level = 0;
        foreach ($this->outlines as $i => $o) {
            if ($o['l'] > 0) {
                $parent = $lru[$o['l'] - 1] ?? 0;
                // set parent and last pointers
                $this->outlines[$i]['parent'] = $parent;
                $this->outlines[$parent]['last'] = $i;
                if ($o['l'] > $level) {
                    // level increasing: set first pointer
                    $this->outlines[$parent]['first'] = $i;
                }
            } else {
                $this->outlines[$i]['parent'] = $numbookmarks;
            }

            if ($o['l'] <= $level && $i > 0) {
                // set prev and next pointers
                $prev = $lru[$o['l']] ?? 0;
                $this->outlines[$prev]['next'] = $i;
                $this->outlines[$i]['prev'] = $prev;
            }

            $lru[$o['l']] = $i;
            $level = $o['l'];
        }
        return $lru[0] ?? 0;
    }

    /**
     * Returns the PDF Bookmarks entry.
     *
     * @return string Bookmarks PDF objects.
     *
     * @throws UnicodeException
     * @throws EncryptException
     * @throws \Throwable
     */
    protected function getOutBookmarks(): string
    {
        if ($this->outlines === []) {
            return '';
        }

        $numbookmarks = \is_countable($this->outlines) ? \count($this->outlines) : 0;
        if ($numbookmarks <= 0) {
            return '';
        }

        $root_oid = $this->processPrevNextBookmarks();
        $first_oid = $this->pon + 1;
        $nltags = '/<br[\t\n\x0B\f\r ]?\/>|<\/(blockquote|dd|dl|div|dt|h1|h2|h3|h4|h5|h6|hr|li|ol|p|pre|ul|tcpdf|table|tr|td)>/s';
        $out = '';
        foreach ($this->outlines as $outline) {
            $title = $this->getBookmarkTitle($outline['t'], $nltags);

            $oid = ++$this->pon;
            $out .=
                $oid
                . ' 0 obj'
                . "\n"
                . '<<'
                . ' /Title '
                . $this->getOutTextString($title, $oid, true)
                . ' /Parent '
                . ($first_oid + $outline['parent'])
                . ' 0 R';
            if ($outline['prev'] >= 0) {
                $out .= ' /Prev ' . ($first_oid + $outline['prev']) . ' 0 R';
            }
            if ($outline['next'] >= 0) {
                $out .= ' /Next ' . ($first_oid + $outline['next']) . ' 0 R';
            }
            if ($outline['first'] >= 0) {
                $out .= ' /First ' . ($first_oid + $outline['first']) . ' 0 R';
            }
            if ($outline['last'] >= 0) {
                $out .= ' /Last ' . ($first_oid + $outline['last']) . ' 0 R';
            }

            $out .= $this->getOutBookmarkTarget($outline, $oid);
            $out .= $this->getOutBookmarkStyle($outline);

            $out .= ' /Count 0 >>' . "\n" . 'endobj' . "\n";
        }

        //Outline root
        $this->outlinerootoid = ++$this->pon;
        return (
            $out
            . $this->outlinerootoid
            . ' 0 obj'
            . "\n"
            . '<<'
            . ' /Type /Outlines'
            . ' /First '
            . $first_oid
            . ' 0 R'
            . ' /Last '
            . ($first_oid + $root_oid)
            . ' 0 R'
            . ' >>'
            . "\n"
            . 'endobj'
            . "\n"
        );
    }

    /**
     * Returns the plain text of a bookmark title: HTML line breaks and block ends
     * become newlines, tags are removed and the ends are trimmed.
     *
     * @param string $html Bookmark title.
     * @param string $nltags Pattern of the tags that end a line.
     */
    protected function getBookmarkTitle(string $html, string $nltags): string
    {
        // covert HTML title to string
        $title = AsciiPattern::replaceFolded($nltags, static fn(): string => "\n", $html);
        $title = $title === null ? null : \preg_replace(["/[\r]+/s", "/[\n]+/s"], ['', "\n"], $title);
        if ($title === null) {
            $title = '';
        }
        $title = \strip_tags($title);

        $title = \preg_replace("/^\s+|\s+$/u", '', $title);
        if ($title === null) {
            $title = '';
        }

        return $title;
    }

    /**
     * Returns the destination or action of a bookmark: an internal destination,
     * a link ID, an embedded PDF or generic file, an external URI, or a page position.
     *
     * @param TOutline $outline Bookmark.
     * @param int $oid Object number of the bookmark.
     *
     * @throws UnicodeException
     * @throws EncryptException
     * @throws \Throwable
     */
    protected function getOutBookmarkTarget(array $outline, int $oid): string
    {
        $out = '';
        if ($outline['u'] !== '') {
            // link
            switch ($outline['u'][0]) {
                case '#':
                    // internal destination
                    $out .= ' /Dest /' . $this->encrypt->encodeNameObject(\substr($outline['u'], 1));
                    break;
                case '@':
                    // internal link ID
                    $link = $this->links[$outline['u']] ?? null;
                    if (!\is_array($link)) {
                        break;
                    }

                    $l = $link;
                    $page = $this->page->getPage((int) $l['p']);
                    $poid = (int) $page['n'];
                    $pheight = $page['pheight'];
                    $y = $this->toYPoints($l['y'], $pheight);
                    $out .= ' /Dest ' . $this->getOutDestinationArray($poid, \sprintf('/XYZ 0 %F null', $y));
                    break;
                case '%':
                    // embedded PDF file
                    if (!$this->pdfx) {
                        $filename = $this->getEmbeddedFileKey(\substr($outline['u'], 1));
                        $embeddedAction = $filename === null ? null : $this->embeddedfiles[$filename]['a'] ?? null;
                        if (!\is_numeric($embeddedAction)) {
                            break;
                        }
                        $out .=
                            ' /A << /S /GoToE /D [0 /Fit] /NewWindow true /T << /R /C /P '
                            . ($outline['p'] - 1)
                            . ' /A '
                            . (int) $embeddedAction
                            . ' >>'
                            . ' >>';
                    }
                    break;
                case '*':
                    // embedded generic file
                    $filename = $this->getEmbeddedFileKey(\substr($outline['u'], 1));
                    if ($filename !== null && !$this->pdfx && $this->pdfa === 0 && $this->pdfuaMode === '') {
                        $jsa = $this->getEmbeddedFileLaunchJs($filename);
                        $out .= ' /A <</S /JavaScript /JS ' . $this->getOutTextString($jsa, $oid, true) . '>>';
                    }
                    break;
                default:
                    // external URI link
                    if (!$this->pdfx) {
                        $out .=
                            ' /A << /S /URI /URI '
                            . $this->encrypt->escapeDataString($this->unhtmlentities($outline['u']), $oid)
                            . ' >>';
                    }
                    break;
            }
        } else {
            // link to a page
            $page = $this->page->getPage($outline['p']);
            $x = $this->toPoints($outline['x']);
            $poid = (int) $page['n'];
            $pheight = $page['pheight'];
            $y = $this->toYPoints($outline['y'], $pheight);
            $out .= ' /Dest ' . $this->getOutDestinationArray($poid, \sprintf('/XYZ %F %F null', $x, $y));
        }

        return $out;
    }

    /**
     * Returns the font style flags (/F) and the color (/C) of a bookmark.
     *
     * @param TOutline $outline Bookmark.
     *
     * @throws \Throwable
     */
    protected function getOutBookmarkStyle(array $outline): string
    {
        $out = '';
        // set font style
        $style = 0;
        if ($outline['s'] !== '') {
            if (\str_contains($outline['s'], 'B')) {
                $style |= 2; // bold
            }

            if (\str_contains($outline['s'], 'I')) {
                $style |= 1; // oblique
            }
        }

        $out .= \sprintf(' /F %d', $style);
        // set bookmark color
        if ($outline['c'] === '') {
            $out .= ' /C [0.0 0.0 0.0]'; // black
        } else {
            $out .= ' /C [ ' . $this->color->getPdfRgbComponents($outline['c']) . ' ]';
        }

        return $out;
    }
}
