<?php

namespace LimeSurvey\Libraries\Pdf;

use Com\Tecnick\Pdf\Cache\CacheInterface;
use Com\Tecnick\Pdf\Encrypt\Encrypt;
use Com\Tecnick\Pdf\Page\Settings as PageSettings;
use Com\Tecnick\Pdf\Tcpdf;

/**
 * The tc-lib-pdf engine used by LimeSurvey.
 *
 * It only adds what the layout class "pdf" can not do from the outside:
 * the header and the footer of every page, also of the pages the engine adds itself
 * when a text or HTML block is longer than a page, the fonts without the styles they
 * can not print (see PdfFontStack), and access to a few text measures and tags.
 *
 * The object does not keep a reference to the layout class, so it can be serialized
 * with it for the transactions of the layout class.
 */
class PdfEngine extends Tcpdf
{
    /**
     * Whether the header is printed
     *
     * @var bool
     */
    protected $printHeader = false;

    /**
     * Whether the footer is printed
     *
     * @var bool
     */
    protected $printFooter = false;

    /**
     * Header content: logo (image id, 0 for none), logowidth, logoheight, title, string
     *
     * @var array<string, mixed>
     */
    protected $headerData = array('logo' => 0, 'logowidth' => 0.0, 'logoheight' => 0.0, 'title' => '', 'string' => '');

    /**
     * Header font: family, style, size in points
     *
     * @var array{0: string, 1: string, 2: float}
     */
    protected $headerFont = array('helvetica', '', 10.0);

    /**
     * Footer font: family, style, size in points
     *
     * @var array{0: string, 1: string, 2: float}
     */
    protected $footerFont = array('helvetica', '', 8.0);

    /**
     * Distance of the header from the top of the page, in user units
     *
     * @var float
     */
    protected $headerMargin = 5.0;

    /**
     * Distance of the footer from the bottom of the page, in user units
     *
     * @var float
     */
    protected $footerMargin = 10.0;

    /**
     * Left and right margin of the header and the footer, in user units
     *
     * @var array{0: float, 1: float}
     */
    protected $pageSideMargins = array(15.0, 15.0);

    /**
     * Height of a line in relation to the font size
     *
     * @var float
     */
    protected $lineHeightRatio = 1.25;

    /**
     * The translated word "Page" of the footer
     *
     * @var string
     */
    protected $pageLabel = '';

    /**
     * Creates the engine. All measures are in mm.
     *
     * @param string $mode Conformance mode, for example "pdfua" for a tagged PDF, an empty string for a plain PDF
     * @param bool $subsetFonts Whether only the used characters of a font are embedded
     * @param string[] $readablePaths Directories the engine may read local files from, as images of HTML content.
     *                                Remote files are never loaded.
     */
    public function __construct(string $mode = '', bool $subsetFonts = true, array $readablePaths = array())
    {
        parent::__construct(
            'mm',
            true,
            $subsetFonts,
            true,
            $mode,
            null,
            array('allowedPaths' => $readablePaths, 'markupAllowedPaths' => $readablePaths)
        );
    }

    /**
     * Creates the objects the engine works with.
     *
     * The font object is replaced by one which drops the font styles a font can not print
     * in the language of the document. No font is loaded before this method returns.
     *
     * @param Encrypt|null $objEncrypt Encryption object
     * @param array<string, mixed>|null $fileOptions Options of the file object, as the readable directories
     * @param CacheInterface|null $cache External cache
     * @return void
     */
    #[\Override]
    public function initClassObjects(?Encrypt $objEncrypt = null, ?array $fileOptions = null, ?CacheInterface $cache = null): void
    {
        parent::initClassObjects($objEncrypt, $fileOptions, $cache);
        $this->font = new PdfFontStack(
            kunit: $this->kunit,
            subset: $this->subsetfont,
            unicode: $this->isunicode,
            pdfa: $this->requiresEmbeddedFonts(),
            fileHelper: $this->file,
        );
    }

    /**
     * Sets the language the unsupported font styles are looked up for.
     *
     * It applies to every font selected afterwards: plain text, HTML content and the page header.
     *
     * @param string $language Language code of the document, an empty string keeps all styles
     * @return void
     */
    public function setFontStyleLanguage(string $language): void
    {
        if ($this->font instanceof PdfFontStack) {
            $this->font->setStyleLanguage($language);
        }
    }

    /**
     * Tags the text of a cell returned by getTextCell() as a paragraph of the current page.
     *
     * The engine only tags the text it adds to a page itself (addTextCell(), HTML content).
     * Text which is not tagged is not read by screen readers.
     *
     * @param string $content PDF content returned by getTextCell()
     * @return string The tagged content, the unchanged content in a plain PDF
     */
    public function tagTextContent(string $content): string
    {
        if ($content === '' || !$this->isTaggedMode()) {
            return $content;
        }
        return $this->tagPdfUaTextContent($content, (int) $this->page->getPageId());
    }

    /**
     * Returns the height an HTML cell needs. Nothing is printed and nothing is left in the document:
     * no tags, no link annotations and no named destinations.
     *
     * @param string $html The HTML
     * @param float $posx Horizontal position of the cell in user units
     * @param float $posy Vertical position of the cell in user units
     * @param float $width Width of the cell in user units
     * @param array<string, mixed>|null $cell Margins and paddings of the cell in points, null for the defaults
     * @return float Height in user units, including the paddings of the cell
     */
    public function measureHtmlCellHeight(string $html, float $posx, float $posy, float $width, ?array $cell = null): float
    {
        $tagging = $this->suspendPdfUaTagging();
        // The engine does not add links and destinations of content it discards
        ++$this->htmlDiscardDepth;
        try {
            $this->getHTMLCell($html, $posx, $posy, $width, 0, $cell);
        } finally {
            --$this->htmlDiscardDepth;
            $this->resumePdfUaTagging($tagging);
        }
        $end = $this->getLastHTMLCellEnd();
        return max(0.0, (float) $end['y'] - $posy);
    }

    /**
     * Returns the producer of the document. The version of the library is not disclosed.
     *
     * @return string
     */
    #[\Override]
    protected function getProducer(): string
    {
        return 'LimeSurvey';
    }

    /**
     * Returns the state of the document, to go back to it with restoreSnapshot().
     *
     * The page, font, graphic and image objects are copied, everything else is a value
     * or an object without a state of the document.
     *
     * @return array<string, mixed> Property names and values
     */
    public function takeSnapshot(): array
    {
        $snapshot = get_object_vars($this);
        foreach (array('page', 'font', 'graph', 'image') as $name) {
            $snapshot[$name] = clone $this->$name;
        }
        return $snapshot;
    }

    /**
     * Goes back to a state of the document returned by takeSnapshot().
     *
     * @param array<string, mixed> $snapshot Property names and values
     * @return void
     */
    public function restoreSnapshot(array $snapshot): void
    {
        foreach ($snapshot as $name => $value) {
            $this->$name = $value;
        }
    }

    /**
     * Switches the page header on or off.
     *
     * @param bool $enabled Whether the header is printed
     * @return void
     */
    public function setPrintHeader(bool $enabled): void
    {
        $this->printHeader = $enabled;
    }

    /**
     * Switches the page footer on or off.
     *
     * @param bool $enabled Whether the footer is printed
     * @return void
     */
    public function setPrintFooter(bool $enabled): void
    {
        $this->printFooter = $enabled;
    }

    /**
     * Sets the content of the page header.
     *
     * @param int $logo Image id of the logo as returned by $this->image->add(), 0 for no logo
     * @param float $logoWidth Width of the logo in user units
     * @param float $logoHeight Height of the logo in user units
     * @param string $title Title, printed in bold
     * @param string $string Text printed below the title
     * @return void
     */
    public function setHeaderContent(int $logo, float $logoWidth, float $logoHeight, string $title, string $string): void
    {
        $this->headerData = array(
            'logo' => $logo,
            'logowidth' => $logoWidth,
            'logoheight' => $logoHeight,
            'title' => $title,
            'string' => $string,
        );
    }

    /**
     * Returns the content of the page header.
     *
     * @return array<string, mixed> logo, logowidth, logoheight, title, string
     */
    public function getHeaderContent(): array
    {
        return $this->headerData;
    }

    /**
     * Sets the font of the page header.
     *
     * @param string $family Font family
     * @param string $style Font style
     * @param float $size Font size in points
     * @return void
     */
    public function setHeaderFontData(string $family, string $style, float $size): void
    {
        $this->headerFont = array($family, $style, $size);
    }

    /**
     * Sets the font of the page footer.
     *
     * @param string $family Font family
     * @param string $style Font style
     * @param float $size Font size in points
     * @return void
     */
    public function setFooterFontData(string $family, string $style, float $size): void
    {
        $this->footerFont = array($family, $style, $size);
    }

    /**
     * Sets where the header and the footer are printed.
     *
     * @param float $headerMargin Distance of the header from the top of the page, in user units
     * @param float $footerMargin Distance of the footer from the bottom of the page, in user units
     * @param float $leftMargin Left margin, in user units
     * @param float $rightMargin Right margin, in user units
     * @return void
     */
    public function setHeaderFooterMargins(float $headerMargin, float $footerMargin, float $leftMargin, float $rightMargin): void
    {
        $this->headerMargin = $headerMargin;
        $this->footerMargin = $footerMargin;
        $this->pageSideMargins = array($leftMargin, $rightMargin);
    }

    /**
     * Sets the height of a line in relation to the font size.
     *
     * @param float $ratio The ratio, 1.25 by default
     * @return void
     */
    public function setLineHeightRatio(float $ratio): void
    {
        $this->lineHeightRatio = $ratio;
    }

    /**
     * Sets the translated word "Page" printed before the page number in the footer.
     *
     * @param string $label The word, an empty string prints the page number only
     * @return void
     */
    public function setPageLabel(string $label): void
    {
        $this->pageLabel = $label;
    }

    /**
     * Whether the text direction of the document is right-to-left.
     *
     * @return bool
     */
    public function isRTL(): bool
    {
        return $this->rtl;
    }

    /**
     * Whether the document is a tagged (accessible) PDF.
     *
     * @return bool
     */
    public function isTagged(): bool
    {
        return $this->isTaggedMode();
    }

    /**
     * Returns the width of a text in the current font.
     *
     * @param string $text The text
     * @return float The width in user units
     */
    public function getTextWidth(string $text): float
    {
        return $this->getStringWidth($text);
    }

    /**
     * Returns the header and the footer of a page.
     *
     * The engine calls this method for every new page. The content is marked as a
     * pagination artifact, so that screen readers do not read it on every page.
     *
     * @param int $pid Page index, -1 for the current page
     * @return string PDF content
     */
    #[\Override]
    public function defaultPageContent(int $pid = -1): string
    {
        if (!$this->printHeader && !$this->printFooter) {
            return '';
        }
        $currentPageId = (int) $this->page->getPageId();
        if ($pid < 0) {
            $pid = $currentPageId;
        } else {
            $this->setCurrentPage($pid);
        }
        $page = $this->page->getPage($pid);
        $out = '';
        // The header and the footer must not change the settings of the page content
        $previousCell = $this->defcell;
        $this->defcell = $this::ZEROCELL;
        if ($this->printHeader) {
            $out .= $this->tagPdfUaArtifactContent($this->getHeaderOutput((float) $page['width']), 'Pagination', 'Header');
        }
        if ($this->printFooter) {
            $out .= $this->tagPdfUaArtifactContent(
                $this->getFooterOutput((float) $page['width'], (float) $page['height']),
                'Pagination',
                'Footer'
            );
        }
        $this->defcell = $previousCell;
        if ($pid !== $currentPageId) {
            $this->setCurrentPage($currentPageId);
        }
        return $out;
    }

    /**
     * Returns the PDF content of the page header: logo, title, text and a line below them.
     *
     * @param float $pageWidth Width of the page in user units
     * @return string PDF content
     */
    protected function getHeaderOutput(float $pageWidth): string
    {
        list($leftMargin, $rightMargin) = $this->pageSideMargins;
        $data = $this->headerData;
        $logoWidth = (float) $data['logowidth'];
        $textWidth = $pageWidth - $leftMargin - $rightMargin - ($logoWidth * 1.1);
        $posY = $this->headerMargin;
        $bottom = $posY;

        $out = $this->graph->getStartTransform();
        if (!empty($data['logo'])) {
            $logoX = $this->rtl ? ($pageWidth - $rightMargin - $logoWidth) : $leftMargin;
            $pageData = $this->page->getPage();
            $out .= $this->image->getSetImage(
                (int) $data['logo'],
                $logoX,
                $posY,
                $logoWidth,
                (float) $data['logoheight'],
                (float) $pageData['height']
            );
            $bottom = $posY + (float) $data['logoheight'];
        }
        $textX = $this->rtl ? $leftMargin : ($leftMargin + ($logoWidth * 1.1));
        $align = $this->rtl ? 'R' : 'L';
        $out .= $this->color->getPdfFillColor('black');
        if ($data['title'] !== '') {
            $font = $this->font->insert($this->pon, $this->headerFont[0], 'B', $this->headerFont[2] + 1);
            $out .= $font['out'];
            $out .= $this->getTextCell((string) $data['title'], $textX, $posY, $textWidth, 0, 0, 0, 'T', $align);
            $posY += $this->toUnit((float) $font['height']) * $this->lineHeightRatio;
            $this->font->popLastFont();
        }
        if ($data['string'] !== '') {
            $font = $this->font->insert($this->pon, $this->headerFont[0], $this->headerFont[1], $this->headerFont[2]);
            $out .= $font['out'];
            $linespace = $this->toUnit((float) $font['height']) * ($this->lineHeightRatio - 1);
            $out .= $this->getTextCell((string) $data['string'], $textX, $posY, $textWidth, 0, 0, $linespace, 'T', $align);
            $box = $this->getLastBBox();
            $posY = (float) $box['y'] + (float) $box['h'] + $linespace;
            $this->font->popLastFont();
        }
        $lineY = max($bottom, $posY) + 1.0;
        $out .= $this->graph->getLine(
            $leftMargin,
            $lineY,
            $pageWidth - $rightMargin,
            $lineY,
            array('lineWidth' => 0.3, 'lineCap' => 'butt', 'lineJoin' => 'miter', 'dashArray' => array(), 'dashPhase' => 0, 'lineColor' => 'black')
        );
        $out .= $this->graph->getStopTransform();
        if ($this->font->hasCurrentFont()) {
            // Restore the font of the page content
            $out .= $this->font->getOutCurrentFont();
        }
        return $out;
    }

    /**
     * Returns the PDF content of the page footer: a line and the page number.
     *
     * @param float $pageWidth Width of the page in user units
     * @param float $pageHeight Height of the page in user units
     * @return string PDF content
     */
    protected function getFooterOutput(float $pageWidth, float $pageHeight): string
    {
        list($leftMargin, $rightMargin) = $this->pageSideMargins;
        $posY = $pageHeight - $this->footerMargin;
        $text = trim($this->pageLabel . ' ' . PageSettings::PAGE_NUM . ' / ' . PageSettings::PAGE_TOT);

        $out = $this->graph->getStartTransform();
        $out .= $this->graph->getLine(
            $leftMargin,
            $posY,
            $pageWidth - $rightMargin,
            $posY,
            array('lineWidth' => 0.3, 'lineCap' => 'butt', 'lineJoin' => 'miter', 'dashArray' => array(), 'dashPhase' => 0, 'lineColor' => 'black')
        );
        $font = $this->font->insert($this->pon, $this->footerFont[0], $this->footerFont[1], $this->footerFont[2]);
        $out .= $font['out'];
        $out .= $this->color->getPdfFillColor('black');
        $out .= $this->getTextCell(
            $text,
            $leftMargin,
            $posY + 0.5,
            $pageWidth - $leftMargin - $rightMargin,
            0,
            0,
            0,
            'T',
            $this->rtl ? 'L' : 'R'
        );
        $this->font->popLastFont();
        $out .= $this->graph->getStopTransform();
        if ($this->font->hasCurrentFont()) {
            // Restore the font of the page content
            $out .= $this->font->getOutCurrentFont();
        }
        return $out;
    }
}
