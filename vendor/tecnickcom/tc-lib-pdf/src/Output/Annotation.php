<?php

declare(strict_types=1);

/**
 * Annotation.php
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
use Com\Tecnick\Pdf\Exception as PdfException;
use Com\Tecnick\Pdf\Page\Exception as PageException;
use Com\Tecnick\Unicode\Exception as UnicodeException;

/**
 * Com\Tecnick\Pdf\Output\Annotation
 *
 * Annotation dictionaries, appearance streams, borders, flags and markup entries.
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
 * @phpstan-import-type StyleDataOpt from \Com\Tecnick\Pdf\Graph\Base
 * @phpstan-import-type TAnnot from \Com\Tecnick\Pdf\Base
 */
trait Annotation
{
    /**
     * Convert a color array into a string representation for annotations.
     * The number of array elements determines the colour space in which the colour shall be defined:
     *     0 No colour; transparent
     *     1 DeviceGray
     *     3 DeviceRGB
     *     4 DeviceCMYK
     *
     * @param array<int|float> $color Array of colors.
     */
    protected static function getColorStringFromPercArray(array $color): string
    {
        $col = \array_values($color);
        $out = '[';
        $out .= match (\count($color)) {
            4 => \sprintf(
                '%F %F %F %F',
                (float) ($col[0] ?? 0.0),
                (float) ($col[1] ?? 0.0),
                (float) ($col[2] ?? 0.0),
                (float) ($col[3] ?? 0.0),
            ),
            3 => \sprintf('%F %F %F', (float) ($col[0] ?? 0.0), (float) ($col[1] ?? 0.0), (float) ($col[2] ?? 0.0)),
            1 => \sprintf('%F', (float) ($col[0] ?? 0.0)),
            default => '',
        };
        return $out . ']';
    }

    /**
     * Returns the PDF Annotations entry.
     *
     * @throws EncryptException
     * @throws PdfException
     * @throws PageException
     * @throws UnicodeException
     * @throws \Throwable
     */
    protected function getOutAnnotations(): string
    {
        $out = '';
        $pages = $this->page->getPages();
        foreach ($pages as $num => $page) {
            $page += ['annotrefs' => [], 'pheight' => 0.0, 'n' => 0, 'num' => $num];
            $annotRefs = $page['annotrefs'];

            $pageHeight = $page['pheight'];
            $pageObjN = (int) $page['n'];
            $pageNum = (int) $page['num'];
            foreach ($annotRefs as $key => $oid) {
                $rawAnnot = $this->annotation[$oid] ?? null;
                if (!\is_array($rawAnnot)) {
                    continue;
                }

                $rawAnnot += ['opt' => []];
                $rawOpt = $rawAnnot['opt'];
                $rawTxt = $rawAnnot['txt'];
                $rawN = $rawAnnot['n'];
                $rawX = $rawAnnot['x'];
                $rawY = $rawAnnot['y'];
                $rawW = $rawAnnot['w'];
                $rawH = $rawAnnot['h'];

                $opt = \array_change_key_case($rawOpt, CASE_LOWER);
                if (!isset($opt['subtype']) || !\is_string($opt['subtype']) || $opt['subtype'] === '') {
                    continue;
                }
                $subtype = $opt['subtype'];
                if ($subtype === 'Widget' && $this->isTaggedMode() && !isset($opt['tu'])) {
                    // ISO 14289-1 7.18.1 requires either a field description or an
                    // alternative description on every widget; fall back to the field name.
                    $opt['tu'] = \is_string($opt['t'] ?? null) && $opt['t'] !== '' ? $opt['t'] : $rawTxt;
                }

                /** @var array<string, mixed> $annotOpt */
                $annotOpt = $opt;

                /** @var TAnnot $annot */
                $annot = [
                    'h' => $rawH,
                    'n' => (int) $rawN,
                    'opt' => $opt,
                    'txt' => $rawTxt,
                    'w' => $rawW,
                    'x' => $rawX,
                    'y' => $rawY,
                ];

                $out .= $this->getAnnotationRadioButtons($annot);
                $orx = $this->toPoints($annot['x']);
                $ory = $this->toYPoints($annot['y'] + $annot['h'], $pageHeight);
                $width = $this->toPoints($annot['w']);
                $height = $this->toPoints($annot['h']);
                $rect = \sprintf('%F %F %F %F', $orx, $ory, $orx + $width, $ory + $height);
                if ($this->pdfx) {
                    $this->checkPdfxAnnotationPlacement($subtype, $page, $orx, $ory, $width, $height, $pageNum);
                }

                $out .=
                    (int) $oid
                    . ' 0 obj'
                    . "\n"
                    . '<<'
                    . ' /Type /Annot'
                    . ' /Subtype /'
                    . $subtype
                    . ' /Rect ['
                    . $rect
                    . ']';
                $ft = ['Btn', 'Tx', 'Ch', 'Sig'];
                $formfield =
                    isset($annotOpt['ft']) && \is_string($annotOpt['ft']) && \in_array($annotOpt['ft'], $ft, true);
                if ($formfield) {
                    $out .= ' /FT /' . $annotOpt['ft'];
                }

                // The text of a link annotation is its target: its /Contents is the 'contents' option.
                $linkDesc = $subtype === 'Link' && \is_string($annotOpt['contents'] ?? null)
                    ? $annotOpt['contents']
                    : '';
                if ($linkDesc !== '') {
                    $out .= ' /Contents ' . $this->getOutTextString($linkDesc, $oid, true);
                } elseif ($subtype !== 'Link' || $this->isTaggedMode()) {
                    $out .= ' /Contents ' . $this->getOutTextString($annot['txt'], $oid, true);
                }

                $annotOpt = $this->getConformingAnnotationAppearance($subtype, $annotOpt, $width, $height);

                list($aas, $apx) = $this->getAnnotationAppearanceStream(['opt' => $annotOpt], $width, $height);

                $out .=
                    ' /P '
                    . $pageObjN
                    . ' 0 R'
                    . ' /NM '
                    . $this->encrypt->escapeDataString(\sprintf('%04u-%04u', $pageNum, (int) $key), $oid)
                    . ' /M '
                    . $this->getOutDateTimeString($this->docmodtime, $oid)
                    . $this->getOutAnnotationFlags($annot)
                    . $aas
                    . $this->getAnnotationBorder($annot);

                if (isset($annotOpt['c']) && \is_string($annotOpt['c']) && $annotOpt['c'] !== '') {
                    $out .= ' /C [ ' . $this->color->getPdfRgbComponents($annotOpt['c']) . ' ]';
                }

                if ($this->isTaggedMode() && isset($this->annotstructparents[(int) $oid])) {
                    $oidKey = (int) $oid;
                    $out .= ' /StructParent ' . ($this->annotstructparents[$oidKey] ?? 0);
                }

                //$out .= ' /OC ';

                $out .=
                    $this->getOutAnnotationMarkups($annot, $oid, $annotOpt)
                    . $this->getOutAnnotationOptSubtype($annot, (int) $num, $oid, (int) $key, $annotOpt)
                    . ' >>'
                    . "\n"
                    . 'endobj'
                    . "\n"
                    . $apx;
                if (!$formfield) {
                    continue;
                }

                if (isset($this->radiobuttons[$annot['txt']])) {
                    continue;
                }

                $this->objid['form'][] = $oid;
            }
        }

        return $out;
    }

    /**
     * Returns the Annotation code for Radio buttons.
     *
     * @param TAnnot $annot Array containing page annotations.
     *
     * @throws EncryptException
     */
    protected function getAnnotationRadioButtons(array $annot): string
    {
        $radio = $this->radiobuttons[$annot['txt']] ?? null;
        if ($radio === null || $radio['kids'] === []) {
            return '';
        }

        $oid = $radio['n'];
        $out = $oid . ' 0 obj' . "\n" . '<< /Type /Annot /Subtype /Widget /Rect [0 0 0 0]';
        if ($radio['#readonly#']) {
            // read only
            $out .= ' /F 68 /Ff 49153';
        } else {
            $out .= ' /F 4 /Ff 49152'; // default print for PDF/A
        }

        $out .= ' /T ' . $this->encrypt->escapeDataString($annot['txt'], $oid);
        if (isset($annot['opt']['tu']) && $annot['opt']['tu'] !== '') {
            $out .= ' /TU ' . $this->encrypt->escapeDataString($annot['opt']['tu'], $oid);
        }

        $out .= ' /FT /Btn /Kids [';
        $defval = '';
        foreach ($radio['kids'] as $kids) {
            $out .= ' ' . $kids['n'] . ' 0 R';
            if ($kids['def'] !== 'Off') {
                $defval = $kids['def'];
            }
        }

        $out .= ' ]';
        if ($defval !== '') {
            $out .= ' /V /' . $this->encrypt->encodeNameObject($defval);
        }

        $out .= ' >>' . "\n" . 'endobj' . "\n";
        $this->objid['form'][] = $oid;
        $this->radiobuttons[$annot['txt']]['kids'] = []; // set only once
        return $out;
    }

    /**
     * Returns the Annotation code for Appearance Stream.
     *
     * @param array{opt: array<string, mixed>} $annot  Array containing page annotation options.
     * @param float    $width  Annotation width.
     * @param float    $height Annotation height.
     *
     * @return array{string, string}
     *
     * @throws EncryptException
     * @throws PdfException
     */
    protected function getAnnotationAppearanceStream(array $annot, float $width = 0, float $height = 0): array
    {
        $out = '';
        if (isset($annot['opt']['as']) && \is_string($annot['opt']['as']) && $annot['opt']['as'] !== '') {
            $out .= ' /AS /' . $this->encrypt->encodeNameObject($annot['opt']['as']);
        }

        if (!$this->hasAnnotationAppearance($annot['opt']) || !isset($annot['opt']['ap'])) {
            return [$out, ''];
        }

        $apxout = '';
        $out .= ' /AP <<';
        if (!\is_array($annot['opt']['ap'])) {
            $out .= (string) $annot['opt']['ap'];
        } else {
            foreach (\array_keys($annot['opt']['ap']) as $mode) {
                // $mode can be: n = normal; r = rollover; d = down;
                if (!\is_string($mode) || !\in_array(\strtoupper($mode), self::AP_MODES, true)) {
                    continue;
                }

                if (\is_array($annot['opt']['ap'][$mode] ?? null)) {
                    $out .= ' /' . \strtoupper($mode) . ' <<';
                    foreach (\array_keys($annot['opt']['ap'][$mode]) as $apstate) {
                        if (!\is_string($annot['opt']['ap'][$mode][$apstate] ?? null)) {
                            continue;
                        }
                        // reference to XObject that define the appearance for this mode-state
                        $apxout .= $this->getOutAPXObjects($width, $height, $annot['opt']['ap'][$mode][$apstate]);
                        $out .= ' /' . $this->encrypt->encodeNameObject((string) $apstate) . ' ' . $this->pon . ' 0 R';
                    }

                    $out .= ' >>';
                } else {
                    if (!\is_string($annot['opt']['ap'][$mode] ?? null)) {
                        continue;
                    }

                    // reference to XObject that define the appearance for this mode
                    $apxout .= $this->getOutAPXObjects($width, $height, $annot['opt']['ap'][$mode]);
                    $out .= ' /' . \strtoupper($mode) . ' ' . $this->pon . ' 0 R';
                }
            }
        }

        return [
            $out . ' >>',
            $apxout,
        ];
    }

    /**
     * Returns true when the active conformance mode requires the given annotation
     * subtype to carry an appearance stream.
     *
     * ISO 19005 and ISO 15930 exempt only Popup annotations and links.
     */
    protected function requiresAnnotationAppearance(string $subtype): bool
    {
        if ($this->pdfa <= 0 && !$this->pdfx) {
            return false;
        }

        return !\in_array($subtype, ['Link', 'Popup'], true);
    }

    /**
     * Returns true when the annotation options define an appearance.
     *
     * @param array<string, mixed> $opt Annotation options.
     */
    protected function hasAnnotationAppearance(array $opt): bool
    {
        return ($opt['ap'] ?? '') !== '' && ($opt['ap'] ?? []) !== [];
    }

    /**
     * Returns the annotation options carrying the appearance that the active
     * conformance mode requires.
     *
     * @param string               $subtype Canonical annotation subtype name.
     * @param array<string, mixed> $opt     Annotation options.
     * @param float                $width   Annotation width in points.
     * @param float                $height  Annotation height in points.
     *
     * @return array<string, mixed>
     */
    protected function getConformingAnnotationAppearance(
        string $subtype,
        array $opt,
        float $width,
        float $height,
    ): array {
        if (!$this->requiresAnnotationAppearance($subtype)) {
            return $opt;
        }

        if (!$this->hasAnnotationAppearance($opt)) {
            $opt['ap'] = [
                'n' => $this->getDefaultAnnotationAppearance($subtype, $opt, $width, $height),
            ];
        }

        // ISO 19005 requires the normal appearance of a button field to be a
        // subdictionary of states rather than a single stream.
        if (($opt['ft'] ?? '') !== 'Btn' || !\is_array($opt['ap'] ?? null)) {
            return $opt;
        }

        if (!\is_string($opt['ap']['n'] ?? null) || $opt['ap']['n'] === '') {
            return $opt;
        }

        $opt['ap'] = [
            'n' => [
                'Off' => $opt['ap']['n'],
            ],
        ];
        if (($opt['as'] ?? '') === '') {
            $opt['as'] = 'Off';
        }

        return $opt;
    }

    /**
     * Returns a normal appearance content stream for an annotation that has none.
     *
     * The stream draws a placeholder inside the annotation rectangle: the shape of the
     * annotation for the subtypes that have one, a bordered box otherwise. Pass an 'ap'
     * option to setAnnotation() to supply a different appearance.
     *
     * @param string               $subtype Canonical annotation subtype name.
     * @param array<string, mixed> $opt     Annotation options.
     * @param float                $width   Annotation width in points.
     * @param float                $height  Annotation height in points.
     */
    protected function getDefaultAnnotationAppearance(string $subtype, array $opt, float $width, float $height): string
    {
        if ($width <= 0.0 || $height <= 0.0) {
            return 'q Q';
        }

        $color = \is_string($opt['c'] ?? null) && $opt['c'] !== '' ? $opt['c'] : '';
        $line = $this->toUnit($this->getAnnotationAppearanceLineWidth($opt));
        $wid = $this->toUnit($width);
        $hei = $this->toUnit($height);
        $inset = $line / 2;

        $stroke = [
            'lineWidth' => $line,
            'lineColor' => $color === '' ? '#000000' : $color,
        ];
        $filled = $stroke
        + [
            'fillColor' => $color === '' ? '#ffff00' : $color,
        ];

        // The graph layer measures ordinates from the top of the page, so the page
        // height is set to the annotation height while the appearance is drawn: the
        // coordinate space of the stream is the annotation rectangle itself.
        $pageh = $this->graph->setPageHeight($hei);

        $path = match ($subtype) {
            'Circle' => $this->graph->getEllipse(
                $wid / 2,
                $hei / 2,
                ($wid - $line) / 2,
                ($hei - $line) / 2,
                0,
                0,
                360,
                'S',
                $stroke,
            ),
            'Highlight' => $this->graph->getStyleCmd($filled) . $this->graph->getRawRect(0, 0, $wid, $hei, 'F'),
            'StrikeOut' => $this->graph->getLine(0, $hei / 2, $wid, $hei / 2, $stroke),
            'Squiggly', 'Underline' => $this->graph->getLine(0, $hei - $inset, $wid, $hei - $inset, $stroke),
            'Text' => $this->getNoteAppearancePath($stroke, $filled, $inset, $wid, $hei),
            default => $this->graph->getStyleCmd($stroke)
                . $this->graph->getRawRect($inset, $inset, $wid - $line, $hei - $line, 'S'),
        };

        $this->graph->setPageHeight($pageh);

        return 'q ' . $path . ' Q';
    }

    /**
     * Returns the border width in points to use for a generated annotation appearance.
     *
     * @param array<string, mixed> $opt Annotation options.
     */
    protected function getAnnotationAppearanceLineWidth(array $opt): float
    {
        $width = 1.0;
        if (\is_array($opt['bs'] ?? null) && \is_numeric($opt['bs']['w'] ?? null)) {
            $width = \floatval($opt['bs']['w']);
        } elseif (\is_array($opt['border'] ?? null) && \is_numeric($opt['border'][2] ?? null)) {
            $width = \floatval($opt['border'][2]);
        }

        return \max(0.2, \min(10.0, $width));
    }

    /**
     * Returns the path operators of the note icon used for Text annotations.
     *
     * @param StyleDataOpt $stroke Style of the icon rules.
     * @param StyleDataOpt $filled Style of the icon body.
     * @param float        $inset  Distance of the body from the annotation edge in user units.
     * @param float        $width  Annotation width in user units.
     * @param float        $height Annotation height in user units.
     */
    protected function getNoteAppearancePath(
        array $stroke,
        array $filled,
        float $inset,
        float $width,
        float $height,
    ): string {
        $out =
            $this->graph->getStyleCmd($filled)
            . $this->graph->getRawRect($inset, $inset, $width - (2 * $inset), $height - (2 * $inset), 'B');

        $marginx = $width / 5;
        for ($idx = 1; $idx <= 3; ++$idx) {
            $posy = ($height * $idx) / 4;
            $out .= $this->graph->getLine($marginx, $posy, $width - $marginx, $posy, $idx === 1 ? $stroke : []);
        }

        return $out;
    }

    /**
     * Records a warning when a PDF/X annotation overlaps the page area that ISO 15930
     * requires to be free of annotations.
     *
     * @param string $subtype  Canonical annotation subtype name.
     * @param array<string, mixed> $page Page data.
     * @param float  $posx     Annotation lower-left abscissa in points.
     * @param float  $posy     Annotation lower-left ordinate in points.
     * @param float  $width    Annotation width in points.
     * @param float  $height   Annotation height in points.
     * @param int    $pagenum  Page number.
     */
    protected function checkPdfxAnnotationPlacement(
        string $subtype,
        array $page,
        float $posx,
        float $posy,
        float $width,
        float $height,
        int $pagenum,
    ): void {
        if ($subtype === 'Popup' || !\is_array($page['box'] ?? null)) {
            return;
        }

        $boxes = $page['box'];
        $name = 'BleedBox';
        foreach (['BleedBox', 'TrimBox', 'ArtBox'] as $candidate) {
            $name = $candidate;
            if (\is_array($boxes[$candidate] ?? null)) {
                break;
            }
        }

        if (!\is_array($boxes[$name] ?? null)) {
            return;
        }

        $box = $boxes[$name];
        if (
            $posx >= \floatval($box['urx'] ?? 0)
            || ($posx + $width) <= \floatval($box['llx'] ?? 0)
            || $posy >= \floatval($box['ury'] ?? 0)
            || ($posy + $height) <= \floatval($box['lly'] ?? 0)
        ) {
            return;
        }

        $this->addWarning(
            'PDF/X: the /'
            . $subtype
            . ' annotation on page '
            . $pagenum
            . ' overlaps the '
            . $name
            . '; ISO 15930 requires annotations to be positioned entirely outside it',
        );
    }

    /**
     * Returns the Annotation code for Borders.
     *
     * @param TAnnot $annot Array containing page annotations.
     */
    protected function getAnnotationBorder(array $annot): string
    {
        $out = '';
        // @mago-expect analysis:redundant-condition-given-docblock-type
        // @mago-expect analysis:redundant-condition-given-docblock-type
        if (isset($annot['opt']['bs']) && $annot['opt']['bs'] !== []) {
            $out .= ' /BS << /Type /Border';
            $out .= ' /W ' . (int) $annot['opt']['bs']['w'];

            $bstyles = ['S', 'D', 'B', 'I', 'U'];
            if ($annot['opt']['bs']['s'] !== '' && \in_array($annot['opt']['bs']['s'], $bstyles, true)) {
                $out .= ' /S /' . $annot['opt']['bs']['s'];
            }

            if (isset($annot['opt']['bs']['d'])) {
                $out .= ' /D [';
                foreach ($annot['opt']['bs']['d'] as $cord) {
                    $out .= ' ' . (int) $cord;
                }

                $out .= ']';
            }

            $out .= ' >>';
        } else {
            $out .= ' /Border [';
            $border = \is_array($annot['opt']['border'] ?? null) ? $annot['opt']['border'] : null;
            if (
                $border !== null
                && isset($border[0], $border[1], $border[2])
                && \is_numeric($border[0])
                && \is_numeric($border[1])
                && \is_numeric($border[2])
            ) {
                $out .= (int) $border[0] . ' ' . (int) $border[1] . ' ' . (int) $border[2];
                if (isset($border[3]) && \is_array($border[3])) {
                    $out .= ' [';
                    foreach (\array_keys($border[3]) as $dashkey) {
                        if (!\is_numeric($border[3][$dashkey] ?? null)) {
                            continue;
                        }

                        $out .= ' ' . (int) $border[3][$dashkey];
                    }

                    $out .= ' ]';
                }
            } else {
                $out .= '0 0 0';
            }

            $out .= ']';
        }

        if (isset($annot['opt']['be'])) {
            $be = $annot['opt']['be'];
            $out .= ' /BE <<';
            $bstyles = ['S', 'C'];
            $beStyle = \is_string($be['s'] ?? null) ? $be['s'] : '';
            if ($beStyle !== '' && \in_array($beStyle, $bstyles, true)) {
                $out .= ' /S /' . $beStyle;
            } else {
                $out .= ' /S /S';
            }

            $beIntensity = $be['i'] ?? null;
            if (\is_numeric($beIntensity) && $beIntensity >= 0 && $beIntensity <= 2) {
                $out .= \sprintf(' /I  %F', $beIntensity);
            }

            $out .= '>>';
        }

        return $out;
    }

    /**
     * Returns the Annotation code for Makups.
     *
     * @param TAnnot $annot Array containing page annotations.
     * @param int    $oid   Annotation Object ID.
     * @param array<string, mixed> $rawOpt
     *
     * @throws EncryptException
     * @throws UnicodeException
     */
    protected function getOutAnnotationMarkups(array $annot, int $oid, array $rawOpt = []): string
    {
        $out = '';
        $rawOpt = $this->getAnnotationRawOptions($annot, $rawOpt);
        $markups = [
            'text',
            'freetext',
            'line',
            'square',
            'circle',
            'polygon',
            'polyline',
            'highlight',
            'underline',
            'squiggly',
            'strikeout',
            'stamp',
            'caret',
            'ink',
            'fileattachment',
            'sound',
        ];
        if ($annot['opt']['subtype'] === '' || !\in_array(\strtolower($annot['opt']['subtype']), $markups, true)) {
            return $out;
        }

        if (isset($annot['opt']['t']) && $annot['opt']['t'] !== '') {
            $out .= ' /T ' . $this->getOutTextString($annot['opt']['t'], $oid, true);
        }

        //$out .= ' /Popup ';
        if (isset($rawOpt['ca']) && \is_numeric($rawOpt['ca'])) {
            $out .= \sprintf(' /CA %F', (float) $rawOpt['ca']);
        }

        $rc = $annot['opt']['rc'] ?? null;
        if (\is_string($rc) && $rc !== '') {
            $out .= ' /RC ' . $this->getOutTextString($rc, $oid, true);
        }

        $out .= ' /CreationDate ' . $this->getOutDateTimeString($this->doctime, $oid);
        //$out .= ' /IRT ';
        if (isset($rawOpt['subj']) && \is_string($rawOpt['subj']) && $rawOpt['subj'] !== '') {
            $out .= ' /Subj ' . $this->getOutTextString($rawOpt['subj'], $oid, true);
        }

        //$out .= ' /RT ';
        //$out .= ' /IT ';
        //$out .= ' /ExData ';
        return $out;
    }

    /**
     * Returns the Annotation code for Flags.
     *
     * @param TAnnot $annot Array containing page annotations.
     */
    protected function getOutAnnotationFlags(array $annot): string
    {
        $fval = 4;
        if (isset($annot['opt']['f'])) {
            $fval = $this->getAnnotationFlagsCode($annot['opt']['f']);
        }

        if ($this->pdfa > 0 || $this->pdfx) {
            // ISO 19005 and ISO 15930 require the Print flag to be set and the Hidden
            // and NoView flags to be clear on every annotation.
            $fval |= 4;
            $fval &= ~(2 | 32);
        }

        return ' /F ' . $fval;
    }

    /**
     * Returns the Annotation Flags code.
     *
     * @param int|array<string> $flags Annotation flags.
     */
    protected function getAnnotationFlagsCode(int|array $flags): int
    {
        if (!\is_array($flags)) {
            return $flags;
        }

        $fval = 0;
        foreach ($flags as $flag) {
            $fval += match (\strtolower($flag)) {
                'invisible' => 1,
                'hidden' => 1 << 1,
                'print' => 1 << 2,
                'nozoom' => 1 << 3,
                'norotate' => 1 << 4,
                'noview' => 1 << 5,
                'readonly' => 1 << 6,
                'locked' => 1 << 7,
                'togglenoview' => 1 << 8,
                'lockedcontents' => 1 << 9,
                default => 0,
            };
        }

        return $fval;
    }

    /**
     * Returns the output code associated with the annotation opt.subtype.
     *
     * @param TAnnot $annot   Array containing page annotations.
     * @param int    $pagenum Page number.
     * @param int    $oid     Annotation Object ID.
     * @param int    $key     Annotation index in the current page.
     * @param array<string, mixed> $rawOpt
     *
     * @throws EncryptException
     * @throws PageException
     * @throws UnicodeException
     * @throws \Throwable
     */
    protected function getOutAnnotationOptSubtype(
        array $annot,
        int $pagenum,
        int $oid,
        int $key,
        array $rawOpt = [],
    ): string {
        return match (\strtolower($annot['opt']['subtype'])) {
            '3d' => $this->getOutAnnotationOptSubtype3D($annot),
            'caret' => $this->getOutAnnotationOptSubtypeCaret($annot),
            'circle' => $this->getOutAnnotationOptSubtypeCircle($annot),
            'fileattachment' => $this->getOutAnnotationOptSubtypeFileattachment($annot, $key),
            'freetext' => $this->getOutAnnotationOptSubtypeFreetext($annot, $oid),
            'highlight' => $this->getOutAnnotationOptSubtypeHighlight($annot),
            'ink' => $this->getOutAnnotationOptSubtypeInk($annot),
            'line' => $this->getOutAnnotationOptSubtypeLine($annot),
            'link' => $this->getOutAnnotationOptSubtypeLink($annot, $pagenum, $oid),
            'movie' => $this->getOutAnnotationOptSubtypeMovie($annot),
            'polygon' => $this->getOutAnnotationOptSubtypePolygon($annot),
            'polyline' => $this->getOutAnnotationOptSubtypePolyline($annot),
            'popup' => $this->getOutAnnotationOptSubtypePopup($annot),
            'printermark' => $this->getOutAnnotationOptSubtypePrintermark($annot),
            'redact' => $this->getOutAnnotationOptSubtypeRedact($annot),
            'screen' => $this->getOutAnnotationOptSubtypeScreen($annot, $rawOpt),
            'sound' => $this->getOutAnnotationOptSubtypeSound($annot),
            'square' => $this->getOutAnnotationOptSubtypeSquare($annot),
            'squiggly' => $this->getOutAnnotationOptSubtypeSquiggly($annot),
            'stamp' => $this->getOutAnnotationOptSubtypeStamp($annot),
            'strikeout' => $this->getOutAnnotationOptSubtypeStrikeout($annot),
            'text' => $this->getOutAnnotationOptSubtypeText($annot),
            'trapnet' => $this->getOutAnnotationOptSubtypeTrapnet($annot),
            'underline' => $this->getOutAnnotationOptSubtypeUnderline($annot),
            'watermark' => $this->getOutAnnotationOptSubtypeWatermark($annot),
            'widget' => $this->getOutAnnotationOptSubtypeWidget($annot, $oid, $rawOpt),
            default => '',
        };
    }

    /**
     * @return array<int, string>
     */
    protected function getAnnotationLineEndingStyles(): array
    {
        return [
            'Square',
            'Circle',
            'Diamond',
            'OpenArrow',
            'ClosedArrow',
            'None',
            'Butt',
            'ROpenArrow',
            'RClosedArrow',
            'Slash',
        ];
    }

    /**
     * @param mixed $values
     */
    protected function getOutAnnotationPointsArray(mixed $values, int $minValues = 0, int $groupMultiple = 0): string
    {
        if (!\is_array($values)) {
            return '';
        }

        $coords = [];
        foreach (\array_keys($values) as $valkey) {
            if (!\is_numeric($values[$valkey] ?? null)) {
                continue;
            }

            $coords[] = \sprintf('%F', $this->toPoints((float) $values[$valkey]));
        }

        if (\count($coords) < $minValues || $groupMultiple > 0 && (\count($coords) % $groupMultiple) !== 0) {
            return '';
        }

        return '[' . \implode(' ', $coords) . ']';
    }

    /**
     * @param array<string, mixed> $annot
     */
    protected function getOutAnnotationRectDifferences(array $annot): string
    {
        if (!isset($annot['opt']) || !\is_array($annot['opt'])) {
            return '';
        }

        $opt = $annot['opt'];
        if (
            !isset($opt['rd'])
            || !\is_array($opt['rd'])
            || !\is_numeric($opt['rd'][0] ?? null)
            || !\is_numeric($opt['rd'][1] ?? null)
            || !\is_numeric($opt['rd'][2] ?? null)
            || !\is_numeric($opt['rd'][3] ?? null)
        ) {
            return '';
        }

        $rd = $opt['rd'];
        $out = $this->getOutAnnotationPointsArray($rd, 4, 4);
        if ($out === '') {
            return '';
        }

        return ' /RD ' . $out;
    }

    /**
     * @param array<string, mixed> $annot
     */
    protected function getOutAnnotationInteriorColor(array $annot): string
    {
        if (!isset($annot['opt']) || !\is_array($annot['opt'])) {
            return '';
        }

        $opt = $annot['opt'];
        if (!isset($opt['ic']) || !\is_array($opt['ic'])) {
            return '';
        }

        $ic = \array_map(static fn($v) => \is_numeric($v) ? (float) $v : 0.0, $opt['ic']);
        return ' /IC ' . static::getColorStringFromPercArray($ic);
    }

    /**
     * @param array<string, mixed> $annot
     */
    protected function getOutAnnotationLineEndings(array $annot): string
    {
        if (!isset($annot['opt']) || !\is_array($annot['opt'])) {
            return '';
        }

        $opt = $annot['opt'];
        if (!isset($opt['le']) || !\is_array($opt['le']) || \count($opt['le']) !== 2) {
            return '';
        }

        $lineEndings = $opt['le'];
        if (!\is_string($lineEndings[0] ?? null) || !\is_string($lineEndings[1] ?? null)) {
            return '';
        }

        $styles = $this->getAnnotationLineEndingStyles();
        if (!\in_array($lineEndings[0], $styles, true) || !\in_array($lineEndings[1], $styles, true)) {
            return '';
        }

        return ' /LE [/' . $lineEndings[0] . ' /' . $lineEndings[1] . ']';
    }

    /**
     * @param array<string, mixed> $annot
     */
    protected function getOutAnnotationQuadPoints(array $annot): string
    {
        if (!isset($annot['opt']) || !\is_array($annot['opt'])) {
            return '';
        }

        $opt = $annot['opt'];
        if (!isset($opt['quadpoints']) || !\is_array($opt['quadpoints'])) {
            return '';
        }

        $quad = [];
        foreach (\array_keys($opt['quadpoints']) as $pointsetkey) {
            if (!\is_array($opt['quadpoints'][$pointsetkey] ?? null)) {
                continue;
            }

            $coords = $this->getOutAnnotationPointsArray($opt['quadpoints'][$pointsetkey], 8, 8);
            if ($coords === '') {
                continue;
            }

            $quad[] = \substr($coords, 1, -1);
        }

        if ($quad === []) {
            return '';
        }

        return ' /QuadPoints [' . \implode(' ', $quad) . ']';
    }
}
