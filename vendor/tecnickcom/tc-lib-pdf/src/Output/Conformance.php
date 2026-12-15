<?php

declare(strict_types=1);

/**
 * Conformance.php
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
use Com\Tecnick\Pdf\Encrypt\Exception as EncryptException;
use Com\Tecnick\Pdf\Exception as PdfException;
use Com\Tecnick\Pdf\Page\Exception as PageException;
use Com\Tecnick\Unicode\Exception as UnicodeException;

/**
 * Com\Tecnick\Pdf\Output\Conformance
 *
 * PDF/A, PDF/X and PDF/UA conformance checks, transparency detection and output
 * intents.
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
trait Conformance
{
    /**
     * Records a warning when the soft mask of an image was dropped because the
     * active conformance mode forbids transparency.
     *
     * ISO 19005-1 clause 6.4 forbids the /SMask key of an image XObject, as do
     * ISO 15930-4 and ISO 15930-6 (PDF/X-1a and PDF/X-3). The flattened image is
     * emitted alone, so the alpha channel is lost.
     */
    protected function checkDroppedImageAlpha(): void
    {
        if (!$this->image->hasDroppedAlpha()) {
            return;
        }

        $this->addWarning(
            'The active conformance mode forbids transparency: the soft mask of an image was dropped'
            . ' and only the flattened image is emitted',
        );
    }

    /**
     * Copies the warnings raised by the importer into the document warnings.
     */
    protected function collectImportWarnings(): void
    {
        foreach ($this->importer?->getWarnings() ?? [] as $warning) {
            $this->addWarning($warning);
        }
    }

    /**
     * Records a warning when a DeviceCMYK image or colour is emitted in a PDF/A
     * document whose output intent is not a CMYK profile.
     *
     * ISO 19005-1 clause 6.2.3.3 and ISO 19005-2 and ISO 19005-3 clause 6.2.4.3
     * allow a device colour space only when the output intent defines the same
     * space, and apply the same rule to the alternate space of a Separation.
     * The default output intent is sRGB.
     */
    protected function checkDeviceCmykOutputIntent(): void
    {
        if ($this->pdfa === 0 || $this->outputintentComponents === 4) {
            return;
        }

        if ($this->image->hasDeviceCmykImage()) {
            $this->addWarning(
                'PDF/A: a DeviceCMYK image is emitted while the output intent is not a CMYK profile;'
                . ' call setOutputIntent() with a CMYK ICC profile or convert the image',
            );
        }

        if ($this->color->hasEmittedDeviceCmyk()) {
            $this->addWarning(
                'PDF/A: a DeviceCMYK colour is emitted while the output intent is not a CMYK profile;'
                . ' call setOutputIntent() with a CMYK ICC profile or use another colour space',
            );
        }

        foreach ($this->color->getEmittedCmykSpotColors() as $name) {
            $this->addWarning(
                'PDF/A: the spot colour "'
                . $name
                . '" is emitted as a Separation with a DeviceCMYK alternate space while the output intent'
                . ' is not a CMYK profile; call setOutputIntent() with a CMYK ICC profile or define the'
                . ' spot colour in the Lab space',
            );
        }
    }

    /**
     * Records a warning when a DeviceRGB colour is emitted in a PDF/X document
     * whose output intent is not an RGB printing condition.
     *
     * ISO 15930 admits a device colour space only when the output intent defines
     * the same space.
     */
    protected function checkDeviceRgbOutputIntent(): void
    {
        if (!$this->pdfx || $this->outputintentComponents === 3) {
            return;
        }

        if (!$this->color->hasEmittedDeviceRgb()) {
            return;
        }

        $this->addWarning(
            'PDF/X: a DeviceRGB colour is emitted while the output intent is not an RGB printing condition;'
            . ' call setOutputIntent() with an RGB ICC profile or use another colour space',
        );
    }

    /**
     * Record, for each page, whether it actually uses transparency, so the page
     * layer can decide whether to emit the per-page transparency /Group.
     *
     * A page is flagged transparent when its content blends (a sub-1 alpha, a
     * non-Normal blend mode or a soft mask), paints a soft-masked image, draws
     * an imported page, or paints a Form XObject that itself blends. The
     * emission policy ('auto'/'always'/'never', set via
     * Tcpdf::setPageTransparencyGroup()) and the PDF/A suppression are applied
     * by the page layer. Called once, just before the page objects are
     * serialized.
     *
     * @throws PageException
     */
    protected function detectPageTransparency(): void
    {
        $transpNames = $this->getTransparencyResourceNames();
        foreach ($this->page->getPages() as $pid => $page) {
            $stream = \implode("\n", $page['content']);
            $this->page->setPageTransparency($this->streamUsesTransparency($stream, $transpNames), $pid);
        }
    }

    /**
     * Build the set of resource names whose `gs` operator actually enables
     * transparency: ExtGState objects with a sub-1 alpha, a non-Normal blend
     * mode or a soft mask, plus every SVG soft-mask graphics state.
     *
     * @return array<string, true>
     */
    protected function getTransparencyResourceNames(): array
    {
        $names = [];
        foreach ($this->graph->getTransparencyExtGStateNames() as $name) {
            $names[$name] = true;
        }

        foreach (\array_keys($this->svgmasks) as $name) {
            $names[$name] = true;
        }

        return $names;
    }

    /**
     * Whether a content stream actually triggers transparency.
     *
     * A stream is considered transparent when it references a transparency
     * ExtGState (`/<name> gs`), paints a soft-masked image (`/IMGmask*`,
     * `/IMGplain*`), draws an imported page (`/IMP*`, treated conservatively as
     * potentially transparent), or paints a Form XObject that itself blends.
     * Referenced Form XObjects are inspected once, guarded against cycles.
     *
     * @param string              $stream      Content stream bytes.
     * @param array<string, true> $transpNames Transparency-bearing resource names.
     * @param array<string, true> $visited     Form XObject ids already inspected.
     */
    protected function streamUsesTransparency(string $stream, array $transpNames, array $visited = []): bool
    {
        if ($stream === '') {
            return false;
        }

        $matchGs = [];
        $gsCount = $transpNames === []
            ? 0
            : \preg_match_all('/\/([A-Za-z0-9_]+)[\t\n\x0B\f\r ]+gs(?![0-9A-Za-z_])/', $stream, $matchGs);
        if ($gsCount !== false && $gsCount > 0) {
            foreach ($matchGs[1] ?? [] as $name) {
                if (isset($transpNames[$name])) {
                    return true;
                }
            }
        }

        $matchDo = [];
        $doCount = \preg_match_all('/\/([A-Za-z0-9_]+)[\t\n\x0B\f\r ]+Do(?![0-9A-Za-z_])/', $stream, $matchDo);
        if ($doCount !== false && $doCount > 0) {
            foreach ($matchDo[1] ?? [] as $name) {
                if (
                    \preg_match('/^IMG(?:mask|plain)[0-9]+$/', $name) === 1
                    || \preg_match('/^IMP[0-9]+$/', $name) === 1
                ) {
                    return true;
                }

                $xobj = $this->xobjects[$name] ?? null;
                if (!\is_array($xobj)) {
                    continue;
                }

                if (($xobj['transparency'] ?? null) !== null) {
                    return true;
                }

                if (isset($visited[$name])) {
                    continue;
                }

                $visited[$name] = true;
                $inner = $xobj['outdata'];
                if ($inner !== '' && $this->streamUsesTransparency($inner, $transpNames, $visited)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Returns the PDF object embedding the ICC profile supplied through
     * setOutputIntent(), used as the /DestOutputProfile of the output intent.
     *
     * @return string ICC profile PDF object, or empty string when none was supplied.
     *
     * @throws PdfException
     * @throws EncryptException
     */
    protected function getOutOutputIntentICC(): string
    {
        $this->objid['outputintenticc'] = 0;
        $iccfile = $this->outputintent['iccfile'];
        if ($iccfile === '') {
            $this->outputintentComponents = 0;
            return '';
        }

        // setOutputIntent() already read the profile to determine the colour
        // policy; read it again only when that attempt failed.
        $icc = $this->outputintent['icc'];
        if ($icc === '') {
            try {
                $icc = $this->file->fileGetContents($iccfile);
            } catch (FileException $e) {
                throw new PdfException('Unable to read the output intent ICC profile: ' . $iccfile, 0, $e);
            }
        }

        $components = $this->outputintentComponents;
        if ($components === 0) {
            $components = match (\substr($icc, 16, 4)) {
                'GRAY' => 1,
                'CMYK' => 4,
                default => 3,
            };
            $this->outputintentComponents = $components;
        }

        $oid = ++$this->pon;
        $this->objid['outputintenticc'] = $oid;
        $stream = $this->encrypt->encryptString($icc, $oid);
        return $oid . ' 0 obj' . "\n" . '<< /N ' . $components . $this->getOutStreamObjectEnd($stream);
    }

    /**
     * Get OutputIntents for sRGB IEC61966-2.1 if required.
     *
     * @return string OutputIntents section.
     *
     * @throws UnicodeException
     * @throws EncryptException
     */
    protected function getOutputIntentsSrgb(): string
    {
        // An explicitly supplied profile takes precedence over the bundled sRGB one.
        $intenticc = ($this->objid + ['outputintenticc' => 0])['outputintenticc'];
        $profile = $intenticc !== 0 ? $intenticc : $this->objid['srgbicc'];
        if ($profile === 0) {
            return '';
        }

        $default = 'sRGB IEC61966-2.1';
        $identifier = $this->outputintent['identifier'] === '' ? $default : $this->outputintent['identifier'];
        $condition = $this->outputintent['condition'] === '' ? $default : $this->outputintent['condition'];
        $info = $this->outputintent['info'] === '' ? $default : $this->outputintent['info'];
        $registry = $this->outputintent['registry'] === '' ? 'http://www.color.org' : $this->outputintent['registry'];

        $oid = $this->objid['catalog'];
        return (
            ' /OutputIntents [<< /Type /OutputIntent /S /GTS_PDFA1 /OutputCondition '
            . $this->getOutTextString($condition, $oid, true)
            . ' /OutputConditionIdentifier '
            . $this->encrypt->escapeDataString($identifier, $oid)
            . ' /RegistryName '
            . $this->encrypt->escapeDataString($registry, $oid)
            . ' /Info '
            . $this->getOutTextString($info, $oid, true)
            . ' /DestOutputProfile '
            . $profile
            . ' 0 R'
            . ' >>]'
        );
    }

    /**
     * Get the /OutputConditionIdentifier for PDF/X.
     *
     * Defaults to a name registered in the ICC characterization data registry, so
     * that a document without an explicit output intent still satisfies the ISO 15930
     * requirement that the identifier be either registered or paired with an embedded
     * /DestOutputProfile. The PDF/X part names ('PDF/X-4' and friends) are not
     * registered condition names and cannot be used here.
     */
    protected function getOutputIntentsPdfXIdentifier(): string
    {
        $identifier = $this->outputintent['identifier'];
        return $identifier === '' ? 'OFCOM_PO_P1_F60_95' : $identifier;
    }

    /**
     * Get OutputIntents for PDF-X.
     *
     * @return string OutputIntents section.
     *
     * @throws UnicodeException
     * @throws EncryptException
     */
    protected function getOutputIntentsPdfX(): string
    {
        $oid = $this->objid['catalog'];
        $identifier = $this->getOutputIntentsPdfXIdentifier();
        $info = $this->outputintent['info'] === '' ? $identifier : $this->outputintent['info'];
        $registry = $this->outputintent['registry'] === '' ? 'http://www.color.org' : $this->outputintent['registry'];

        // ISO 15930-7 (PDF/X-4) and ISO 15930-8 (PDF/X-5) require the destination
        // profile to be embedded; the earlier parts accept a registered condition name.
        // Fall back to the bundled sRGB profile when the caller asked for it but did not
        // supply a print profile, so that the emitted ICC object is actually referenced.
        $intenticc = ($this->objid + ['outputintenticc' => 0])['outputintenticc'];
        $profile = $intenticc !== 0 ? $intenticc : $this->objid['srgbicc'];

        if ($profile === 0 && \in_array($this->pdfxMode, ['pdfx4', 'pdfx5'], true)) {
            \trigger_error(
                'PDF/X-4 and PDF/X-5 require an embedded output intent ICC profile:'
                . ' pass one to setOutputIntent().',
                E_USER_WARNING,
            );
        }

        // The identifier and the registry name are matched against the ICC registry as
        // plain text, so they are written as byte strings rather than UTF-16BE.
        $out =
            ' /OutputIntents [<< /Type /OutputIntent /S /GTS_PDFX /OutputConditionIdentifier '
            . $this->encrypt->escapeDataString($identifier, $oid);

        if ($this->outputintent['condition'] !== '') {
            $out .= ' /OutputCondition ' . $this->getOutTextString($this->outputintent['condition'], $oid, true);
        }

        $out .=
            ' /RegistryName '
            . $this->encrypt->escapeDataString($registry, $oid)
            . ' /Info '
            . $this->getOutTextString($info, $oid, true);

        if ($profile !== 0) {
            $out .= ' /DestOutputProfile ' . $profile . ' 0 R';
        }

        return $out . ' >>]';
    }

    /**
     * Get all OutputIntents.
     *
     * @return string OutputIntents section or empty string.
     *
     * @throws UnicodeException
     * @throws EncryptException
     */
    protected function getOutputIntents(): string
    {
        if ($this->objid['catalog'] === 0) {
            return '';
        }

        if ($this->pdfx) {
            return $this->getOutputIntentsPdfX();
        }

        return $this->getOutputIntentsSrgb();
    }
}
