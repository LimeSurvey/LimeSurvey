<?php

namespace ls\tests\unit\libraries;

use ls\tests\TestBaseClass;

/**
 * Tests for the PDF library of LimeSurvey: accessible (tagged) PDF files, page breaks,
 * transactions, fonts, images and the handling of HTML pages.
 *
 * @see https://bugs.limesurvey.org/view.php?id=20885
 */
class PdfTest extends TestBaseClass
{
    /**
     * Value of the setting pdfconformance before a test
     *
     * @var mixed
     */
    private $conformance;

    /**
     * Loads the PDF library.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        \Yii::import('application.helpers.pdfHelper', true);
        \Yii::import('application.libraries.admin.pdf', true);
    }

    /**
     * Keeps the PDF setting the tests change.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->conformance = \Yii::app()->getConfig('pdfconformance');
    }

    /**
     * Restores the PDF setting the tests change.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        \Yii::app()->setConfig('pdfconformance', $this->conformance);
        parent::tearDown();
    }

    /**
     * Returns a PDF document with text, HTML and a table.
     *
     * @param \pdf $pdf The document to fill
     * @return string The PDF file
     */
    private function getDocument($pdf)
    {
        $pdf->SetTitle('Test document');
        $pdf->setLanguageArray(['a_meta_charset' => 'UTF-8', 'a_meta_dir' => 'ltr', 'a_meta_language' => 'en', 'w_page' => 'Page']);
        $pdf->AddPage();
        $pdf->MultiCell(0, 5, 'A line of text', 1, 'L', false, 1);
        $pdf->writeHTMLCell(0, 5, '', '', '<h2>A heading</h2><p>A paragraph with <b>bold</b> text.</p>', 0, 1);
        $pdf->headTable([['Answer', 'Count']], [['Yes', '3'], ['No', '2']]);
        return $pdf->Output('test.pdf', 'S');
    }

    /**
     * The PDF files are tagged PDF files (PDF/UA) by default.
     *
     * @return void
     */
    public function testPdfIsTaggedByDefault()
    {
        $pdf = new \pdf();
        $document = $this->getDocument($pdf);

        $this->assertStringStartsWith('%PDF-', $document);
        $this->assertTrue($pdf->isTagged());
        $this->assertStringContainsString('/MarkInfo << /Marked true >>', $document, 'The PDF is not marked as tagged.');
        $this->assertStringContainsString('/StructTreeRoot', $document, 'The PDF has no structure tree.');
        $this->assertStringContainsString('pdfuaid:part', $document, 'The PDF does not declare PDF/UA.');
    }

    /**
     * An empty setting pdfconformance gives PDF files without tags.
     *
     * @return void
     */
    public function testPdfWithoutTags()
    {
        \Yii::app()->setConfig('pdfconformance', '');
        $pdf = new \pdf();
        $document = $this->getDocument($pdf);

        $this->assertStringStartsWith('%PDF-', $document);
        $this->assertFalse($pdf->isTagged());
        $this->assertStringNotContainsString('/StructTreeRoot', $document);
    }

    /**
     * A font which can not be embedded gives a PDF file without tags instead of an error.
     *
     * @return void
     */
    public function testFontWhichCanNotBeEmbeddedGivesPdfWithoutTags()
    {
        $pdf = new \pdf();
        $pdf->SetFont('cid0jp');
        $document = $this->getDocument($pdf);

        $this->assertStringStartsWith('%PDF-', $document);
        $this->assertFalse($pdf->isTagged());
        $this->assertStringNotContainsString('/StructTreeRoot', $document);
    }

    /**
     * A document without title and language can be created: a tagged PDF needs both.
     *
     * @return void
     */
    public function testDocumentWithoutTitleAndLanguage()
    {
        $pdf = new \pdf();
        $pdf->AddPage();
        $pdf->MultiCell(0, 5, 'A line of text', 0, 'L', false, 1);
        $document = $pdf->Output('My file.pdf', 'S');

        $this->assertStringStartsWith('%PDF-', $document);
        $this->assertTrue($pdf->isTagged());
    }

    /**
     * Content which does not fit on a page continues on a new page.
     *
     * @return void
     */
    public function testAutomaticPageBreak()
    {
        $pdf = new \pdf();
        $pdf->AddPage();
        for ($line = 0; $line < 80; $line++) {
            $pdf->MultiCell(0, 5, 'Line ' . $line, 0, 'L', false, 1);
        }

        $this->assertGreaterThan(1, $pdf->getNumPages());
        $this->assertSame($pdf->getNumPages(), $pdf->getPage());
        $this->assertLessThan($pdf->getPageHeight(), $pdf->GetY());
    }

    /**
     * A text which is longer than a page is broken over the pages.
     *
     * @return void
     */
    public function testTextLongerThanAPage()
    {
        $pdf = new \pdf();
        $pdf->AddPage();
        $pdf->MultiCell(0, 5, str_repeat('A long text with many words. ', 900), 0, 'L', false, 1);

        $this->assertGreaterThan(1, $pdf->getNumPages());
        $this->assertStringStartsWith('%PDF-', $pdf->Output('test.pdf', 'S'));
    }

    /**
     * rollbackTransaction() returns to the state of the document at startTransaction().
     *
     * @return void
     */
    public function testRollbackTransaction()
    {
        $pdf = new \pdf();
        $pdf->SetTitle('Test document');
        $pdf->AddPage();
        $pdf->MultiCell(0, 5, 'Kept text', 0, 'L', false, 1);
        $positionY = $pdf->GetY();
        $withoutChanges = strlen($pdf->getEngine()->page->getPage()['content'][0] ?? '');

        $pdf->startTransaction();
        $pdf->SetFont('', 'B', 20);
        $pdf->MultiCell(0, 5, 'Dropped text', 0, 'L', false, 1);
        $pdf->AddPage();
        $pdf->writeHTMLCell(0, 5, '', '', '<p>Dropped paragraph</p>', 0, 1);
        $this->assertSame(2, $pdf->getNumPages());
        $pdf->rollbackTransaction(true);

        $this->assertSame(1, $pdf->getNumPages());
        $this->assertSame($positionY, $pdf->GetY());
        $this->assertSame('', $pdf->getFontStyle());
        $this->assertSame($withoutChanges, strlen($pdf->getEngine()->page->getPage()['content'][0] ?? ''));

        $pdf->MultiCell(0, 5, 'Text after the rollback', 0, 'L', false, 1);
        $this->assertStringStartsWith('%PDF-', $pdf->Output('test.pdf', 'S'));
    }

    /**
     * Only the body of an HTML page is printed, without its style sheets, scripts and forms.
     *
     * @return void
     */
    public function testHtmlPageIsReducedToItsContent()
    {
        $pdf = new class extends \pdf {
            /**
             * HTML passed to writeHTML()
             *
             * @var string
             */
            public $printedHtml = '';

            /**
             * Keeps the HTML instead of printing it.
             *
             * @inheritdoc
             */
            public function writeHTML($html, $ln = true, $fill = false, $reseth = false, $cell = false, $align = '')
            {
                $this->printedHtml = $html;
            }
        };
        $page = '<!DOCTYPE html><html><head><title>Page title</title><style>.row {margin-left: -15px;}</style></head>'
            . '<body class="theme"><style>body {line-height: 80%;}</style><script>var settings = 1;</script>'
            . '<form action="#"><button>Export</button></form><!-- a comment -->'
            . '<div class="row" style="page-break-inside:avoid;"><h1>Group</h1><b>Question</b> Answer</div>'
            . '</body></html>';
        $pdf->writeHtmlPage($page);

        $this->assertStringContainsString('<div class="row" style="page-break-inside:avoid;"><h1>Group</h1><b>Question</b> Answer</div>', $pdf->printedHtml);
        foreach (['Page title', 'margin-left', 'line-height: 80%', 'settings', 'Export', 'a comment', '<body'] as $dropped) {
            $this->assertStringNotContainsString($dropped, $pdf->printedHtml);
        }
    }

    /**
     * Image URLs of the installation are replaced by the paths of the files, other images are not changed.
     *
     * @return void
     */
    public function testImageUrlsOfTheInstallationBecomeFilePaths()
    {
        $pdf = new class extends \pdf {
            /**
             * Gives access to localizeImageSources().
             *
             * @param string $html
             * @return string
             */
            public function getLocalizedHtml($html)
            {
                return $this->localizeImageSources($html);
            }
        };
        $file = realpath(\Yii::app()->getConfig('rootdir') . '/themes/survey/fruity_twentythree/files/logo.png');
        $dataUri = 'data:image/png;base64,iVBORw0KGgo=';

        $this->assertSame(
            '<p><img alt="Logo" src="' . $file . '" width="20"></p>',
            $pdf->getLocalizedHtml('<p><img alt="Logo" src="/themes/survey/fruity_twentythree/files/logo.png?v=2" width="20"></p>')
        );
        $this->assertSame(
            '<img src="https://example.org/logo.png">',
            $pdf->getLocalizedHtml('<img src="https://example.org/logo.png">')
        );
        $this->assertSame(
            '<img src="' . $dataUri . '">',
            $pdf->getLocalizedHtml('<img src="' . $dataUri . '">')
        );
        $this->assertSame(
            '<img src="/themes/survey/missing.png">',
            $pdf->getLocalizedHtml('<img src="/themes/survey/missing.png">')
        );
    }

    /**
     * An image with a description is printed as a figure of a tagged PDF.
     *
     * @return void
     */
    public function testImageWithDescription()
    {
        $pdf = new \pdf();
        $pdf->SetTitle('Test document');
        $pdf->AddPage();
        $pdf->Image(
            \Yii::app()->getConfig('rootdir') . '/themes/survey/fruity_twentythree/files/logo.png',
            0,
            40,
            60,
            0,
            palign: 'C',
            description: 'The logo'
        );

        $this->assertGreaterThan(40, $pdf->GetY());
        $this->assertStringContainsString('/Figure', $pdf->Output('test.pdf', 'S'));
    }

    /**
     * The text of plain text cells is tagged, so that screen readers read it.
     *
     * @return void
     */
    public function testTextCellsAreTagged()
    {
        $pdf = new \pdf();
        $pdf->SetTitle('Test document');
        $pdf->AddPage();
        $pdf->MultiCell(0, 5, 'A line of text', 1, 'L', false, 1);
        $pdf->Cell(40, 6, 'A cell', 1, 1);
        $document = $pdf->Output('test.pdf', 'S');

        $this->assertSame(2, preg_match_all('#/S\s*/P\b#', $document), 'Each text cell must be a paragraph of the structure tree.');
    }

    /**
     * Measuring HTML content leaves no links in the document: each link is added once.
     *
     * @return void
     */
    public function testMeasuringHtmlLeavesNoLinks()
    {
        $pdf = new \pdf();
        $pdf->SetTitle('Test document');
        $pdf->AddPage();
        $pdf->writeHTMLCell(0, 5, '', '', '<p>See <a href="https://example.org/">the site</a></p>', 0, 1);
        $pdf->addAnswer('A question with <a href="https://example.org/question">a link</a>', 'An answer', false);
        $document = $pdf->Output('test.pdf', 'S');

        $this->assertSame(2, preg_match_all('#/Subtype\s*/Link\b#', $document));
    }

    /**
     * A font which is not installed is replaced by the default font instead of an error.
     *
     * @return void
     */
    public function testFontWhichIsNotInstalledIsReplaced()
    {
        $defaultFont = \pdfHelper::getPdfConfig()['page_font'];
        $pdf = new \pdf();
        $pdf->SetTitle('Test document');
        $pdf->setHeaderFont(['notinstalledfont', '', 9]);
        $pdf->setFooterFont(['notinstalledfont', '', 8]);
        $pdf->SetHeaderData('', 0, 'Title', 'Text');
        $pdf->SetFont('notinstalledfont', 'B', 10);

        $this->assertSame($defaultFont, $pdf->getFontFamily());
        $this->assertSame($defaultFont, $pdf->getHeaderFont()[0]);

        $pdf->AddPage();
        $pdf->MultiCell(0, 5, 'A line of text');
        $this->assertStringStartsWith('%PDF-', $pdf->Output('test.pdf', 'S'));
    }

    /**
     * The font styles a font can not print in a language are also dropped for HTML content and the page header.
     *
     * @return void
     */
    public function testUnsupportedFontStylesAreDroppedInHtml()
    {
        $unsupportedStyles = \Yii::app()->getConfig('pdfunsupportedfontstyles');
        \Yii::app()->setConfig('pdfunsupportedfontstyles', ['freesans' => ['hi' => 'BI']]);
        $documents = [];
        try {
            foreach (['hi', 'en'] as $language) {
                $pdf = new \pdf();
                $pdf->SetTitle('Test document');
                $pdf->setLanguageArray(['a_meta_charset' => 'UTF-8', 'a_meta_dir' => 'ltr', 'a_meta_language' => $language, 'w_page' => 'Page']);
                $pdf->setHeaderFont(['freesans', '', 9]);
                $pdf->SetHeaderData('', 0, 'Title', 'Text');
                $pdf->SetFont('freesans', '', 10);
                $pdf->AddPage();
                $pdf->writeHTML('<p>Regular <i>italic</i> <b>bold</b></p><table><tr><th>Head</th></tr><tr><td>Cell</td></tr></table>');
                $documents[$language] = $pdf->Output('test.pdf', 'S');
            }
        } finally {
            \Yii::app()->setConfig('pdfunsupportedfontstyles', $unsupportedStyles);
        }

        $this->assertStringContainsString('+FreeSansBold', $documents['en']);
        $this->assertStringContainsString('+FreeSansOblique', $documents['en']);
        $this->assertStringContainsString('+FreeSans', $documents['hi']);
        $this->assertStringNotContainsString('+FreeSansBold', $documents['hi']);
        $this->assertStringNotContainsString('+FreeSansOblique', $documents['hi']);
    }

    /**
     * An image which does not fit on the rest of the page goes to a new page,
     * an image which is higher than a page is made smaller.
     *
     * @return void
     */
    public function testImageIsKeptOnThePage()
    {
        $logo = \Yii::app()->getConfig('rootdir') . '/themes/survey/fruity_twentythree/files/logo.png';
        $pdf = new \pdf();
        $pdf->SetTitle('Test document');
        $pdf->AddPage();
        $bottom = $pdf->getPageHeight() - $pdf->getMargins()['bottom'];

        $pdf->Image($logo, 0, $bottom - 50, 100, 100, palign: 'C');
        $this->assertSame(2, $pdf->getNumPages());
        $this->assertEqualsWithDelta($pdf->getMargins()['top'] + 100, $pdf->GetY(), 0.01);

        $pdf->Image($logo, 0, $pdf->getMargins()['top'], 100, 600, palign: 'C');
        $this->assertSame(2, $pdf->getNumPages());
        $this->assertEqualsWithDelta($bottom, $pdf->GetY(), 0.01);
    }

    /**
     * A big HTML page is printed: its content is not lost with the style sheets and scripts.
     *
     * @return void
     */
    public function testBigHtmlPageKeepsItsContent()
    {
        $pdf = new class extends \pdf {
            /**
             * Gives access to getHtmlPageBody().
             *
             * @param string $html The HTML page
             * @return string The HTML to print
             */
            public function getPageBody($html)
            {
                return $this->getHtmlPageBody($html);
            }
        };
        $rules = str_repeat('.row > .column {margin-left: -15px;} ', 60000);
        $page = '<html><head><style>' . $rules . '</style></head><body><script>var text = "' . $rules . '";</script>'
            . '<p>The answer</p><style>' . $rules . '</style><!-- ' . $rules . ' --><select><option>A</option></select></body></html>';
        $backtrackLimit = ini_set('pcre.backtrack_limit', '10000');
        try {
            $body = $pdf->getPageBody($page);
        } finally {
            ini_set('pcre.backtrack_limit', (string) $backtrackLimit);
        }

        $this->assertSame('<p>The answer</p>', $body);
    }

    /**
     * Image URLs are resolved without a PHP warning when there is no web request, as on the command line.
     *
     * @return void
     */
    public function testImageUrlsWithoutWebRequest()
    {
        $pdf = new class extends \pdf {
            /**
             * Gives access to localizeImageSources().
             *
             * @param string $html The HTML
             * @return string The HTML with file paths
             */
            public function getLocalizedHtml($html)
            {
                return $this->localizeImageSources($html);
            }
        };
        $file = realpath(\Yii::app()->getConfig('rootdir') . '/themes/survey/fruity_twentythree/files/logo.png');
        $server = $_SERVER;
        unset($_SERVER['HTTP_HOST'], $_SERVER['SERVER_NAME']);
        try {
            $html = $pdf->getLocalizedHtml('<img src="/themes/survey/fruity_twentythree/files/logo.png">');
        } finally {
            $_SERVER = $server;
        }

        $this->assertSame('<img src="' . $file . '">', $html);
    }

    /**
     * The display mode is kept when the document changes to a font which can not be embedded.
     *
     * @return void
     */
    public function testDisplayModeIsKeptForAnotherFont()
    {
        $pdf = new \pdf();
        $pdf->SetTitle('Test document');
        // The font is loaded: the engine exists before the display mode is set
        $pdf->AddFont('dejavusans');
        $pdf->SetDisplayMode('fullpage', 'TwoColumnLeft');
        $pdf->SetFont('cid0jp');
        $pdf->AddPage();
        $document = $pdf->Output('test.pdf', 'S');

        $this->assertFalse($pdf->isTagged());
        $this->assertMatchesRegularExpression('#/PageLayout\s*/TwoColumnLeft\b#', $document);
    }
}
