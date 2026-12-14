<?php

declare(strict_types=1);

/**
 * Signing.php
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
use Com\Tecnick\Pdf\Sign\Cms\Builder as SignBuilder;
use Com\Tecnick\Pdf\Sign\Config as SignConfig;
use Com\Tecnick\Pdf\Sign\Exception as SignException;
use Com\Tecnick\Pdf\Sign\Output\Widget as SignWidget;
use OpenSSLAsymmetricKey;

/**
 * Com\Tecnick\Pdf\Output\Signing
 *
 * Digital signature fields, CMS signing, certificates and signature appearance.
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
 * @phpstan-import-type TSignDocPrepared from \Com\Tecnick\Pdf\Base
 */
trait Signing
{
    /**
     * Returns the PDF Signature Fields entry.
     *
     * @throws \Throwable
     */
    protected function getOutSignatureFields(): string
    {
        // @mago-expect analysis:impossible-condition
        // @mago-expect analysis:redundant-comparison
        if ($this->signature === []) {
            return '';
        }

        $widget = new SignWidget();
        $stringEncoder =
            /** @throws \Throwable */
            fn(string $text, int $oid): string => $this->getOutTextString($text, $oid, true);

        $fields = $this->getSignatureWidgetFields();
        $out = '';
        foreach ($this->signature['appearance']['empty'] as $esa) {
            $page = $this->page->getPage($esa['page']);
            $objid = (int) $esa['objid'];
            $signame = $fields[$objid] ?? $esa['name'];
            list($width, $height) = $this->getSignatureRectSize($esa['rect']);
            list($apEntry, $apxout) = $this->getConformingSignatureAppearance($width, $height);
            $out .= $widget->annotation(
                $objid,
                $esa['rect'],
                (int) $page['n'],
                $signame,
                null,
                $apEntry . $this->getSignatureWidgetTaggedEntries($objid, $signame),
                $stringEncoder,
            );
            $out .= $apxout;
        }

        return $out;
    }

    /**
     * Returns the object number of every emitted signature widget mapped to its field name.
     *
     * @return array<int, string>
     */
    protected function getSignatureWidgetFields(): array
    {
        // @mago-expect analysis:impossible-condition
        // @mago-expect analysis:redundant-comparison
        if ($this->signature === []) {
            return [];
        }

        $fields = [];
        $soid = (int) $this->objid['signature'];
        if ($soid > 0 && $this->sign && $this->signature['cert_type'] >= 0) {
            $fields[$soid] = $this->signature['appearance']['name'];
        }

        foreach ($this->signature['appearance']['empty'] as $key => $esa) {
            $fields[(int) $esa['objid']] = \sprintf('%s [%03d]', $esa['name'], $key + 1);
        }

        return $fields;
    }

    /**
     * Returns the object number of every emitted signature widget mapped to the
     * description the caller set for it.
     *
     * @return array<int, string>
     */
    protected function getSignatureWidgetDescriptions(): array
    {
        // @mago-expect analysis:impossible-condition
        // @mago-expect analysis:redundant-comparison
        if ($this->signature === []) {
            return [];
        }

        $descriptions = [];
        $soid = (int) $this->objid['signature'];
        $tu = $this->signature['appearance']['tu'] ?? '';
        if ($soid > 0 && $tu !== '') {
            $descriptions[$soid] = $tu;
        }

        foreach ($this->signature['appearance']['empty'] as $esa) {
            $etu = $esa['tu'] ?? '';
            if ($etu !== '') {
                $descriptions[(int) $esa['objid']] = $etu;
            }
        }

        return $descriptions;
    }

    /**
     * Returns the signature widget dictionary entries required by a tagged mode.
     *
     * ISO 14289-1 clause 7.18.1 requires a form field to carry a /TU description,
     * and clause 7.18.4 requires the widget to be nested in a Form structure
     * element, which the /StructParent key points back to.
     *
     * The description set through setSignatureAppearanceDescription() or through
     * the description argument of addEmptySignatureAppearance() is preferred to
     * the field name, which is an identifier.
     *
     * @param int    $oid       Signature widget object number.
     * @param string $fieldName Partial field name of the signature field.
     *
     * @throws \Throwable
     */
    protected function getSignatureWidgetTaggedEntries(int $oid, string $fieldName): string
    {
        if (!$this->isTaggedMode()) {
            return '';
        }

        $description = $this->getSignatureWidgetDescriptions()[$oid] ?? '';
        if (\trim($description) === '') {
            $description = \trim($fieldName) === '' ? 'Signature field' : $fieldName;
        }

        $encoded = $this->getOutTextString($description, $oid, true);
        // ISO 14289-2 clause 8.10.2.3 requires a widget with no label to describe
        // itself through /Contents.
        $out = ' /Contents ' . $encoded . ' /TU ' . $encoded;
        if (isset($this->annotstructparents[$oid])) {
            $out .= ' /StructParent ' . $this->annotstructparents[$oid];
        }

        return $out;
    }

    /**
     * Sign the document.
     *
     * @param string $pdfdoc string containing the PDF document
     *
     * @return string Signed PDF document.
     *
     * @throws PdfException
     * @throws \Throwable
     */
    protected function signDocument(string $pdfdoc): string
    {
        if (!$this->sign) {
            return $pdfdoc;
        }

        $prepared = $this->prepareDocumentForSignature($pdfdoc);
        $pdfdoc = $prepared['pdfdoc'];
        $byteRange = $prepared['byte_range'];
        $cms = $this->buildSignatureCms($pdfdoc);
        $this->signaturecms = $cms;
        $signature = $this->convertBinarySignatureToHex($cms);

        return \substr($pdfdoc, 0, $byteRange[1]) . '<' . $signature . '>' . \substr($pdfdoc, $byteRange[1]);
    }

    /**
     * Build the detached CMS (CAdES) signature over the ByteRange content using
     * the tc-lib-pdf-sign builder.
     *
     * The produced CMS carries the ESS signing-certificate-v2 signed attribute,
     * making it a CAdES-BES structure for every profile. The ISO 32000-1 profile
     * keeps the /SubFilter /adbe.pkcs7.detached wrapper.
     *
     * @param string $content ByteRange-covered document bytes to sign.
     *
     * @return string DER-encoded CMS ContentInfo.
     *
     * @throws PdfException If credentials cannot be loaded or signing fails.
     */
    protected function buildSignatureCms(string $content): string
    {
        $certDer = $this->loadSignerCertificate($this->signature['signcert']);
        $privateKey = $this->loadSignerPrivateKey($this->signature['privkey'], $this->signature['password']);
        $chainDer = $this->loadExtraCertificates($this->signature['extracerts'] ?? '');
        $timestampProvider = $this->sigtimestamp['enabled'] ? $this->requestSignatureTimestampToken(...) : null;

        try {
            $signBuilder = new SignBuilder();
            return $signBuilder->sign(
                $content,
                $certDer,
                $privateKey,
                $chainDer,
                $this->signatureDigestAlgorithm(),
                $this->docmodtime,
                $timestampProvider,
                $this->signatureIncludesSigningTime(),
            );
        } catch (SignException $e) {
            throw new PdfException('Unable to build the CMS signature: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Load a signing certificate (PEM string or file:// path) and return its DER.
     *
     * @param string $signcert Certificate source.
     *
     * @return string DER-encoded certificate.
     *
     * @throws PdfException If the certificate cannot be read or parsed.
     */
    protected function loadSignerCertificate(string $signcert): string
    {
        $pem = $this->readCertificateBundle($signcert);
        $matches = [];
        \preg_match_all('/-----BEGIN CERTIFICATE-----.*?-----END CERTIFICATE-----/s', $pem, $matches);

        $first = $matches[0][0] ?? '';
        if ($first === '') {
            throw new PdfException('Unable to read the signing certificate');
        }

        return $this->certificatePemToDer($first);
    }

    /**
     * Load a signing private key (PEM string or file:// path) with its password.
     *
     * @param string $privkey  Private key source.
     * @param string $password Private key password.
     *
     * @throws PdfException If the private key cannot be loaded.
     */
    protected function loadSignerPrivateKey(
        string $privkey,
        #[\SensitiveParameter]
        string $password,
    ): OpenSSLAsymmetricKey {
        $key = \openssl_pkey_get_private($privkey, $password);
        if (!$key instanceof OpenSSLAsymmetricKey) {
            throw new PdfException('Unable to load the signing private key');
        }

        return $key;
    }

    /**
     * Load an optional extra-certificates PEM bundle (file:// path or PEM string)
     * as a list of DER certificate strings for embedding in the CMS.
     *
     * @param string $extracerts Bundle source, or '' for none.
     *
     * @return list<string>
     *
     * @throws PdfException If a certificate in the bundle cannot be decoded.
     */
    protected function loadExtraCertificates(string $extracerts): array
    {
        if ($extracerts === '') {
            return [];
        }

        $bundle = $this->readCertificateBundle($extracerts);
        $matches = [];
        \preg_match_all('/-----BEGIN CERTIFICATE-----.*?-----END CERTIFICATE-----/s', $bundle, $matches);

        $ders = [];
        foreach ($matches[0] ?? [] as $pem) {
            $ders[] = $this->certificatePemToDer($pem);
        }

        return $ders;
    }

    /**
     * Read a certificate bundle from a PEM string or a (file://) file path.
     *
     * @throws PdfException If the file cannot be read.
     */
    protected function readCertificateBundle(string $source): string
    {
        if (\str_contains($source, '-----BEGIN')) {
            return $source;
        }

        $path = \str_starts_with($source, 'file://') ? \substr($source, 7) : $source;

        try {
            $data = $this->file->getFileData($path);
        } catch (FileException $e) {
            throw new PdfException('Unable to read the extra certificates file: ' . $e->getMessage(), 0, $e);
        }

        if ($data === false) {
            throw new PdfException('Unable to read the extra certificates file');
        }

        return $data;
    }

    /**
     * Decode a PEM certificate block to DER.
     *
     * @throws PdfException If the PEM cannot be decoded.
     */
    protected function certificatePemToDer(string $pem): string
    {
        $stripped = (string) \preg_replace('/-----[^-]+-----|[\t\n\x0B\f\r ]+/', '', $pem);
        $der = \base64_decode($stripped, true);
        if ($der === false) {
            throw new PdfException('Unable to decode a certificate');
        }

        return $der;
    }

    /**
     * Resolve the CMS digest algorithm from the signature configuration.
     */
    protected function signatureDigestAlgorithm(): string
    {
        $digest = $this->signature['digest_algorithm'] ?? 'sha256';
        return \in_array($digest, SignConfig::DIGEST_ALGORITHMS, true) ? $digest : 'sha256';
    }

    /**
     * Resolve the /SubFilter for the configured signature profile.
     *
     * The default legacy profile keeps ISO 32000-1 /adbe.pkcs7.detached; any
     * PAdES profile emits /ETSI.CAdES.detached.
     */
    protected function signatureSubFilter(): string
    {
        $profile = $this->signature['profile'] ?? SignConfig::PROFILE_LEGACY;
        return $profile === SignConfig::PROFILE_LEGACY ? 'adbe.pkcs7.detached' : 'ETSI.CAdES.detached';
    }

    /**
     * Whether the CMS should carry the signing-time signed attribute.
     *
     * The legacy (ISO 32000-1) profile embeds it; every PAdES profile omits it,
     * because ETSI EN 319 142-1 forbids the CMS signing-time attribute and carries
     * the signing time in the /M signature dictionary entry instead. A PAdES CMS
     * that keeps signing-time is demoted by validators from PAdES-BASELINE-B to the
     * older PAdES-BES format.
     */
    protected function signatureIncludesSigningTime(): bool
    {
        $profile = $this->signature['profile'] ?? SignConfig::PROFILE_LEGACY;
        return $profile === SignConfig::PROFILE_LEGACY;
    }

    /**
     * Number of hex characters reserved for the signature /Contents placeholder.
     *
     * A signature timestamp embeds a full RFC 3161 token in the CMS, roughly
     * tripling its size, so extra room is reserved when timestamping is enabled;
     * otherwise SIGMAXLEN is used. The placeholder emission, the ByteRange
     * computation and the hex padding all read this value.
     */
    protected function signatureContentsLength(): int
    {
        return $this->sigtimestamp['enabled'] ? $this::SIGMAXLEN + 20_000 : $this::SIGMAXLEN;
    }

    /**
     * Prepare the document bytes and ByteRange placeholder for signing.
     *
     * @param string $pdfdoc PDF document with signature placeholder.
     *
     * @return TSignDocPrepared
     */
    protected function prepareDocumentForSignature(string $pdfdoc): array
    {
        // remove last newline
        $pdfdoc = \substr($pdfdoc, 0, -1);
        // remove filler space
        $byterangeLength = \strlen($this::BYTERANGE);
        $byteRange = [0, 0, 0, 0];
        $byteRangePos = \strpos($pdfdoc, $this::BYTERANGE);
        if ($byteRangePos === false) {
            $byteRangePos = 0;
        }

        $byteRange[1] = $byteRangePos + $byterangeLength + 10;
        $byteRange[2] = $byteRange[1] + $this->signatureContentsLength() + 2;
        $byteRange[3] = \strlen($pdfdoc) - $byteRange[2];
        $pdfdoc = \substr($pdfdoc, 0, $byteRange[1]) . \substr($pdfdoc, $byteRange[2]);

        $byterange = \sprintf('/ByteRange[0 %u %u %u]', $byteRange[1], $byteRange[2], $byteRange[3]);
        $byterange .= \str_repeat(' ', \max(0, $byterangeLength - \strlen($byterange)));
        $pdfdoc = \str_replace($this::BYTERANGE, $byterange, $pdfdoc);

        return [
            'byte_range' => $byteRange,
            'pdfdoc' => $pdfdoc,
            'pdfdoc_length' => \strlen($pdfdoc),
        ];
    }

    /**
     * Convert the binary signature to padded hexadecimal PDF contents.
     *
     * @param string $signature Digital signature as binary string.
     *
     * @return string Padded hexadecimal signature.
     *
     * @throws PdfException
     */
    protected function convertBinarySignatureToHex(string $signature): string
    {
        $hexSignature = \bin2hex($signature);
        $contentsLength = $this->signatureContentsLength();
        if (\strlen($hexSignature) > $contentsLength) {
            throw new PdfException('Signature is too large for the reserved PDF placeholder');
        }

        return \str_pad($hexSignature, $contentsLength, '0');
    }

    /**
     * Returns the width and the height in points of a signature widget rectangle.
     *
     * @param string $rect Rectangle coordinates "x0 y0 x1 y1".
     *
     * @return array{float, float}
     */
    protected function getSignatureRectSize(string $rect): array
    {
        $coords = \preg_split('/[\t\n\x0B\f\r ]+/', \trim($rect));
        if ($coords === false || \count($coords) < 4) {
            return [0.0, 0.0];
        }

        $x0Raw = $coords[0];
        $y0Raw = $coords[1] ?? null;
        $x1Raw = $coords[2] ?? null;
        $y1Raw = $coords[3] ?? null;
        $x0 = \is_numeric($x0Raw) ? \floatval($x0Raw) : 0.0;
        $y0 = \is_numeric($y0Raw) ? \floatval($y0Raw) : 0.0;
        $x1 = \is_numeric($x1Raw) ? \floatval($x1Raw) : 0.0;
        $y1 = \is_numeric($y1Raw) ? \floatval($y1Raw) : 0.0;

        return [\abs($x1 - $x0), \abs($y1 - $y0)];
    }

    /**
     * Returns the appearance entry and the appearance XObject that the active
     * conformance mode requires on a signature widget carrying no appearance.
     *
     * ISO 19005-1 clause 6.5.3 and ISO 19005-2 and ISO 19005-3 clause 6.3.3
     * require every widget annotation with a non-degenerate rectangle to hold an
     * appearance dictionary with the single key /N.
     *
     * @param float $width  Widget width in points.
     * @param float $height Widget height in points.
     *
     * @return array{string, string}
     *
     * @throws EncryptException
     * @throws PdfException
     */
    protected function getConformingSignatureAppearance(float $width, float $height): array
    {
        if (!$this->requiresAnnotationAppearance('Widget') || $width <= 0.0 || $height <= 0.0) {
            return ['', ''];
        }

        $apxout = $this->getOutAPXObjects(
            $width,
            $height,
            $this->getDefaultAnnotationAppearance('Widget', [], $width, $height),
        );

        return [' /AP << /N ' . $this->pon . ' 0 R >>', $apxout];
    }

    /**
     * Returns the signature widget Appearance Stream.
     *
     * @return array{string, string}
     * @throws \Throwable
     */
    protected function getSignatureAppearanceStream(float $width = 0, float $height = 0): array
    {
        $appearance = $this->signature['appearance'];

        $out = '';
        if (isset($appearance['as']) && $appearance['as'] !== '') {
            $out .= ' /AS /' . $this->encrypt->encodeNameObject($appearance['as']);
        }

        if (!$this->hasAnnotationAppearance($appearance) && isset($appearance['xobj']) && $appearance['xobj'] !== '') {
            $xobjid = $appearance['xobj'];
            if (isset($this->xobjects[$xobjid])) {
                $xobjw = $this->xobjects[$xobjid]['w'];
                $xobjh = $this->xobjects[$xobjid]['h'];
                if ($xobjw > 0.0 && $xobjh > 0.0) {
                    $sx = $width > 0.0 ? $width / $xobjw : 1.0;
                    $sy = $height > 0.0 ? $height / $xobjh : 1.0;
                    $appearance['ap'] = [
                        'n' => \sprintf('q %F 0 0 %F 0 0 cm /%s Do Q', $sx, $sy, $xobjid),
                    ];
                }
            }
        }

        // An empty appearance yields no appearance dictionary: an empty one holds no
        // /N key, which ISO 19005-1 clause 6.5.3 and ISO 19005-2 and ISO 19005-3
        // clause 6.3.3 require. A conforming mode gets a generated one instead.
        if (!$this->hasAnnotationAppearance($appearance)) {
            list($apEntry, $apxout) = $this->getConformingSignatureAppearance($width, $height);
            return [$out . $apEntry, $apxout];
        }

        $apValue = $appearance['ap'] ?? '';
        $apxout = '';
        $out .= ' /AP <<';
        if (!\is_array($apValue)) {
            $out .= $apValue;
            return [$out . ' >>', $apxout];
        }

        foreach ($apValue as $mode => $def) {
            if (!\in_array(\strtoupper($mode), self::AP_MODES, true)) {
                continue;
            }

            $out .= ' /' . \strtoupper($mode);
            if (\is_array($def)) {
                $out .= ' <<';
                foreach ($def as $apstate => $stream) {
                    $apxout .= $this->getOutAPXObjects($width, $height, $stream);
                    $out .= ' /' . $this->encrypt->encodeNameObject(\strval($apstate)) . ' ' . $this->pon . ' 0 R';
                }

                $out .= ' >>';
                continue;
            }

            $apxout .= $this->getOutAPXObjects($width, $height, $def);
            $out .= ' ' . $this->pon . ' 0 R';
        }

        return [
            $out . ' >>',
            $apxout,
        ];
    }

    /**
     * Returns the PDF signarure entry.
     */
    protected function getOutSignatureDocMDP(): string
    {
        $signature = $this->signature + ['cert_type' => 0];
        $certType = $signature['cert_type'];
        if ($certType === 0) {
            return '';
        }

        return (
            ' /TransformMethod /DocMDP '
            . '/TransformParams <<'
            . ' /Type /TransformParams'
            . ' /P '
            . $certType
            . ' /V /1.2'
            . ' >>'
        );
    }

    /**
     * Returns the PDF signarure entry.
     */
    protected function getOutSignatureUserRights(): string
    {
        $out = ' /TransformMethod /UR3 /TransformParams << /Type /TransformParams /V /2.2';
        if ($this->userrights['document'] !== '') {
            $out .= ' /Document[' . $this->userrights['document'] . ']';
        }

        if ($this->userrights['form'] !== '') {
            $out .= ' /Form[' . $this->userrights['form'] . ']';
        }

        if ($this->userrights['signature'] !== '') {
            $out .= ' /Signature[' . $this->userrights['signature'] . ']';
        }

        if ($this->userrights['annots'] !== '') {
            $out .= ' /Annots[' . $this->userrights['annots'] . ']';
        }

        if ($this->userrights['ef'] !== '') {
            $out .= ' /EF[' . $this->userrights['ef'] . ']';
        }

        if ($this->userrights['formex'] !== '') {
            $out .= ' /FormEX[' . $this->userrights['formex'] . ']';
        }

        return $out . ' >>';
    }
}
