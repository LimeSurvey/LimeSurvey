<?php

/*
* LimeSurvey
* Copyright (C) 2007-2026 The LimeSurvey Project Team
* All rights reserved.
* License: GNU/GPL License v2 or later, see LICENSE.php
* LimeSurvey is free software. This version may have been modified pursuant
* to the GNU General Public License, and as distributed it includes or
* is derivative of works licensed under the GNU General Public License or
* other free or open source software licenses.
* See COPYRIGHT.php for copyright notices and details.
*
*/

use LimeSurvey\Libraries\Pdf\PdfEngine;

Yii::import('application.helpers.pdfHelper');

/**
 * PDF document of LimeSurvey, built on tc-lib-pdf.
 *
 * tc-lib-pdf places every piece of content at an absolute position and returns
 * the PDF code for it. This class adds what the PDF exports of LimeSurvey need on
 * top of that: a cursor, page margins and automatic page breaks, cells with borders
 * and background, the page header and footer and transactions.
 *
 * By default the document is a tagged PDF (PDF/UA), see $config['pdfconformance']:
 * text and HTML content get their structure tags from the engine, all graphics
 * drawn by this class are marked as artifacts.
 *
 * The engine is available with getEngine() for everything this class does not cover.
 */
class pdf
{
    /**
     * Font families tc-lib-pdf can only reference, not embed.
     * A tagged PDF needs embedded fonts, so these fonts switch the tagging off.
     */
    private const FONT_TYPE_NOT_EMBEDDED = 'cidfont0';

    /**
     * The tc-lib-pdf engine, created when it is first needed
     *
     * @var PdfEngine|null
     */
    protected $engine = null;

    /**
     * Settings from application/config/pdf.php
     *
     * @var array<string, mixed>
     */
    protected $pdfConfig = array();

    /**
     * Requested conformance mode of the engine, for example "pdfua", an empty string for a plain PDF
     *
     * @var string
     */
    protected $conformance = '';

    /**
     * Document information: title, author, subject, keywords, creator
     *
     * @var array<string, string>
     */
    protected $documentInfo = array('title' => '', 'author' => '', 'subject' => '', 'keywords' => '', 'creator' => '');

    /**
     * Language settings: a_meta_charset, a_meta_dir, a_meta_language, w_page
     *
     * @var array<string, string>
     */
    protected $languageArray = array();

    /**
     * Whether the text direction of the document is right-to-left
     *
     * @var bool
     */
    protected $rtl = false;

    /**
     * Display mode of the viewer set with SetDisplayMode(): zoom, layout and mode, null for the default
     *
     * @var array{0: string|int, 1: string, 2: string}|null
     */
    protected $displayMode = null;

    /**
     * Definition files of the fonts looked up so far: font key => path, null for a font which is not installed
     *
     * @var array<string, string|null>
     */
    protected $fontFiles = array();

    /**
     * Fonts which are not installed and the fonts used instead: requested family => used family
     *
     * @var array<string, string>
     */
    protected $fontReplacements = array();

    /**
     * Page orientation of new pages: P or L
     *
     * @var string
     */
    protected $pageOrientation = 'P';

    /**
     * Page format of new pages, for example A4
     *
     * @var string
     */
    protected $pageFormat = 'A4';

    /**
     * Width of the current page in mm
     *
     * @var float
     */
    protected $pageWidth = 210.0;

    /**
     * Height of the current page in mm
     *
     * @var float
     */
    protected $pageHeight = 297.0;

    /**
     * Left page margin in mm
     *
     * @var float
     */
    protected $leftMargin = 15.0;

    /**
     * Top page margin in mm
     *
     * @var float
     */
    protected $topMargin = 27.0;

    /**
     * Right page margin in mm
     *
     * @var float
     */
    protected $rightMargin = 15.0;

    /**
     * Distance from the bottom of the page at which a page break is triggered, in mm
     *
     * @var float
     */
    protected $breakMargin = 10.0;

    /**
     * Whether a new page is started when the content reaches the bottom margin
     *
     * @var bool
     */
    protected $autoPageBreak = true;

    /**
     * Distance of the header from the top of the page in mm
     *
     * @var float
     */
    protected $headerMargin = 5.0;

    /**
     * Distance of the footer from the bottom of the page in mm
     *
     * @var float
     */
    protected $footerMargin = 10.0;

    /**
     * Whether the page header is printed
     *
     * @var bool
     */
    protected $printHeader = true;

    /**
     * Whether the page footer is printed
     *
     * @var bool
     */
    protected $printFooter = true;

    /**
     * Header data: logo (file name), logo_width, title, string
     *
     * @var array<string, mixed>
     */
    protected $headerData = array('logo' => '', 'logo_width' => 0, 'title' => '', 'string' => '');

    /**
     * Header font: family, style, size in points
     *
     * @var array
     */
    protected $headerFont = array('dejavusans', '', 10);

    /**
     * Footer font: family, style, size in points
     *
     * @var array
     */
    protected $footerFont = array('dejavusans', '', 8);

    /**
     * Horizontal cursor position in mm
     *
     * @var float
     */
    protected $x = 0.0;

    /**
     * Vertical cursor position in mm
     *
     * @var float
     */
    protected $y = 0.0;

    /**
     * Font family of the current font
     *
     * @var string
     */
    protected $fontFamily = 'dejavusans';

    /**
     * Style of the current font: any combination of B, I, U and D
     *
     * @var string
     */
    protected $fontStyle = '';

    /**
     * Size of the current font in points
     *
     * @var float
     */
    protected $fontSizePt = 12.0;

    /**
     * Family, style and size of the font last selected in the engine
     *
     * @var string
     */
    protected $appliedFont = '';

    /**
     * Metrics of the font last selected in the engine
     *
     * @var array<string, mixed>
     */
    protected $fontMetric = array();

    /**
     * Whether only the used characters of a font are embedded
     *
     * @var bool
     */
    protected $fontSubsetting = true;

    /**
     * Text colour in web notation
     *
     * @var string
     */
    protected $textColor = '#000000';

    /**
     * Fill colour in web notation
     *
     * @var string
     */
    protected $fillColor = '#ffffff';

    /**
     * Line colour in web notation
     *
     * @var string
     */
    protected $drawColor = '#000000';

    /**
     * Line width in mm
     *
     * @var float
     */
    protected $lineWidth = 0.2;

    /**
     * Dash pattern of lines, an empty array for solid lines
     *
     * @var array<int, float>
     */
    protected $lineDash = array();

    /**
     * Line cap style: butt, round or square
     *
     * @var string
     */
    protected $lineCap = 'butt';

    /**
     * Line join style: miter, round or bevel
     *
     * @var string
     */
    protected $lineJoin = 'miter';

    /**
     * Inner space of cells in mm: L, T, R, B
     *
     * @var array<string, float>
     */
    protected $cellPaddings = array('L' => 1.0, 'T' => 0.0, 'R' => 1.0, 'B' => 0.0);

    /**
     * Outer space of cells in mm: L, T, R, B
     *
     * @var array<string, float>
     */
    protected $cellMargins = array('L' => 0.0, 'T' => 0.0, 'R' => 0.0, 'B' => 0.0);

    /**
     * Height of a line in relation to the font size
     *
     * @var float
     */
    protected $cellHeightRatio = 1.25;

    /**
     * State saved by startTransaction(), null when no transaction is open
     *
     * @var array|null
     */
    protected $transaction = null;

    /**
     * Base font size for answer PDF export
     *
     * @var float
     */
    protected $baseAnswerFontSize = 12;

    /**
     * Cell height for answer PDF export
     *
     * @var float
     */
    protected $answerCellHeight = 6;

    /**
     * Survey Information (preventing from passing to methods every time)
     *
     * @var array
     */
    protected $answerSurveyInfo = array();

    /**
     * Initialize the document with the settings of application/config/pdf.php.
     */
    public function __construct()
    {
        $this->pdfConfig = pdfHelper::getPdfConfig();

        if (!defined('K_PATH_FONTS')) {
            // tc-lib-pdf looks for the font files in this directory and its subdirectories
            define('K_PATH_FONTS', $this->pdfConfig['fonts_directory']);
        }

        $this->conformance = (string) Yii::app()->getConfig('pdfconformance', 'pdfua');
        $this->pageOrientation = $this->pdfConfig['page_orientation'];
        $this->pageFormat = $this->pdfConfig['page_format'];

        $this->SetMargins($this->pdfConfig['margin_left'], $this->pdfConfig['margin_top'], $this->pdfConfig['margin_right']);

        $this->printHeader = (bool) $this->pdfConfig['header_on'];
        $this->setHeaderFont(array($this->pdfConfig['header_font'], '', $this->pdfConfig['header_font_size']));
        $this->setHeaderMargin($this->pdfConfig['header_margin']);

        $this->printFooter = (bool) $this->pdfConfig['footer_on'];
        $this->setFooterFont(array($this->pdfConfig['footer_font'], '', $this->pdfConfig['footer_font_size']));
        $this->setFooterMargin($this->pdfConfig['footer_margin']);

        $this->SetAutoPageBreak($this->pdfConfig['page_break_auto'], $this->pdfConfig['footer_margin']);
        $this->setCellHeightRatio($this->pdfConfig['cell_height_ratio']);

        $this->documentInfo['author'] = (string) $this->pdfConfig['author'];
        $this->documentInfo['creator'] = (string) $this->pdfConfig['creator'];
        $this->fontFamily = (string) $this->pdfConfig['page_font'];
        $this->fontSizePt = (float) $this->pdfConfig['page_font_size'];
    }

    // ------------------------------------------------------------------
    // Engine
    // ------------------------------------------------------------------

    /**
     * Returns the tc-lib-pdf engine of the document.
     *
     * The engine is created on the first call. Use it for everything this class does not cover.
     * Content added to a page directly must be marked as an artifact or tagged by the caller.
     *
     * @return PdfEngine
     */
    public function getEngine()
    {
        if ($this->engine === null) {
            $this->engine = $this->createEngine($this->getEngineMode($this->fontFamily));
        }
        return $this->engine;
    }

    /**
     * Whether the document is a tagged (accessible) PDF.
     *
     * @return bool
     */
    public function isTagged()
    {
        return $this->getEngine()->isTagged();
    }

    /**
     * Returns the conformance mode the engine is created with for a font.
     *
     * A tagged PDF needs embedded fonts. The fonts of Chinese, Japanese and Korean
     * (cid0cs, cid0ct, cid0jp, cid0kr) can not be embedded, so documents in these fonts are plain PDFs.
     *
     * @param string $family Font family of the document
     * @return string The mode, an empty string for a plain PDF
     */
    protected function getEngineMode($family)
    {
        if ($this->conformance === '' || !$this->isEmbeddableFont($family)) {
            return '';
        }
        return $this->conformance;
    }

    /**
     * Creates the tc-lib-pdf engine and applies the document settings.
     *
     * @param string $mode Conformance mode, an empty string for a plain PDF
     * @return PdfEngine
     */
    protected function createEngine($mode)
    {
        $engine = new PdfEngine($mode, $this->fontSubsetting, $this->getReadablePaths());
        $engine->setCreator($this->documentInfo['creator']);
        $engine->setAuthor($this->documentInfo['author']);
        $engine->setTitle($this->documentInfo['title']);
        $engine->setSubject($this->documentInfo['subject']);
        $engine->setKeywords($this->documentInfo['keywords']);
        // The title is shown in the title bar of the viewer, a requirement of PDF/UA
        $engine->setViewerPreferences(array('DisplayDocTitle' => true));
        if (!empty($this->languageArray)) {
            $engine->setLanguageArray($this->languageArray);
        }
        // A tagged PDF needs the language of the document
        $engine->setLanguage((string) ($this->languageArray['a_meta_language'] ?? Yii::app()->language));
        $engine->setFontStyleLanguage((string) $this->getDocumentLanguage());
        $engine->setRTL($this->rtl);
        $engine->setLineHeightRatio((float) $this->cellHeightRatio);
        if ($this->displayMode !== null) {
            $engine->setDisplayMode($this->displayMode[0], $this->displayMode[1], $this->displayMode[2]);
        }
        if ($mode !== '' && !empty($this->pdfConfig['mono_font']) && $this->isEmbeddableFont($this->pdfConfig['mono_font'])) {
            // The default font of <code> and <pre> is the core font Courier, which is not embedded
            $engine->setHTMLMonospaceFont($this->pdfConfig['mono_font']);
        }
        $engine->enableDefaultPageContent(true);
        $this->appliedFont = '';
        $this->fontMetric = array();
        return $engine;
    }

    /**
     * Returns the directories the engine may read images from.
     *
     * tc-lib-pdf only reads local files below a list of trusted directories.
     *
     * @return string[]
     */
    protected function getReadablePaths()
    {
        $paths = array(
            $this->pdfConfig['fonts_directory'],
            Yii::app()->getConfig('tempdir'),
            Yii::app()->getConfig('uploaddir'),
            Yii::app()->getConfig('rootdir') . DIRECTORY_SEPARATOR . 'themes',
            Yii::app()->getConfig('rootdir') . DIRECTORY_SEPARATOR . 'assets',
        );
        return array_values(array_filter($paths, function ($path) {
            return is_string($path) && $path !== '' && is_dir($path);
        }));
    }

    /**
     * Whether tc-lib-pdf can embed a font in the document.
     *
     * @param string $family Font family
     * @return bool
     */
    protected function isEmbeddableFont($family)
    {
        $file = $this->getFontDefinitionFile($family);
        if ($file === null) {
            return true;
        }
        $definition = json_decode((string) file_get_contents($file), true);
        return !(is_array($definition) && strtolower((string) ($definition['type'] ?? '')) === self::FONT_TYPE_NOT_EMBEDDED);
    }

    /**
     * Returns the definition file of a font.
     *
     * tc-lib-pdf looks for the file in the fonts directory and in its subdirectories.
     *
     * @param string $family Font family
     * @return string|null Path of the file, null if the font is not installed
     */
    protected function getFontDefinitionFile($family)
    {
        // Same form as the font keys of tc-lib-pdf: lower case, no spaces
        $key = (string) preg_replace('/[^a-z0-9_]/', '', strtolower((string) $family));
        if ($key === '') {
            return null;
        }
        if (!array_key_exists($key, $this->fontFiles)) {
            $fontsDirectory = rtrim((string) $this->pdfConfig['fonts_directory'], '/\\');
            $directories = array_merge(array($fontsDirectory), (array) glob($fontsDirectory . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR));
            $this->fontFiles[$key] = null;
            foreach ($directories as $directory) {
                $file = $directory . DIRECTORY_SEPARATOR . $key . '.json';
                if (is_readable($file)) {
                    $this->fontFiles[$key] = $file;
                    break;
                }
            }
        }
        return $this->fontFiles[$key];
    }

    /**
     * Returns a font family the document can use.
     *
     * A font which is not installed would stop the PDF with an error, for example a font of the
     * former PDF library which is still set in $config['pdfdefaultfont'] or $config['alternatepdffontfile'].
     * The default font is used instead, and the missing font is written to the log.
     *
     * @param string $family Requested font family
     * @return string The font family in lower case, or the default font if the requested one is not installed
     */
    protected function getUsableFont($family)
    {
        $family = strtolower((string) $family);
        // tc-lib-pdf replaces the generic families by core fonts
        if ($family === '' || preg_match('/^(serif|sans-?serif|monospace|cursive|fantasy)\b/', $family)) {
            return $family;
        }
        if (isset($this->fontReplacements[$family])) {
            // Already written to the log
            return $this->fontReplacements[$family];
        }
        if ($this->getFontDefinitionFile($family) !== null) {
            return $family;
        }
        $defaultFont = strtolower((string) $this->pdfConfig['page_font']);
        if ($this->getFontDefinitionFile($defaultFont) === null) {
            // Nothing to fall back to: the engine reports the missing font
            return $family;
        }
        Yii::log(
            sprintf('The PDF font "%s" is not installed in %s. The font "%s" is used instead.', $family, $this->pdfConfig['fonts_directory'], $defaultFont),
            CLogger::LEVEL_WARNING,
            'application.libraries.admin.pdf'
        );
        $this->fontReplacements[$family] = $defaultFont;
        return $defaultFont;
    }

    // ------------------------------------------------------------------
    // Document settings
    // ------------------------------------------------------------------

    /**
     * Sets the title of the document.
     *
     * @param string $title The title, shown in the title bar of the viewer
     * @return void
     */
    public function SetTitle($title)
    {
        $this->documentInfo['title'] = (string) $title;
        if ($this->engine !== null) {
            $this->engine->setTitle((string) $title);
        }
    }

    /**
     * Sets the author of the document.
     *
     * @param string $author Name of the author
     * @return void
     */
    public function SetAuthor($author)
    {
        $this->documentInfo['author'] = (string) $author;
        if ($this->engine !== null) {
            $this->engine->setAuthor((string) $author);
        }
    }

    /**
     * Sets the subject of the document.
     *
     * @param string $subject The subject
     * @return void
     */
    public function SetSubject($subject)
    {
        $this->documentInfo['subject'] = (string) $subject;
        if ($this->engine !== null) {
            $this->engine->setSubject((string) $subject);
        }
    }

    /**
     * Sets the keywords of the document.
     *
     * @param string $keywords Keywords, separated by spaces
     * @return void
     */
    public function SetKeywords($keywords)
    {
        $this->documentInfo['keywords'] = (string) $keywords;
        if ($this->engine !== null) {
            $this->engine->setKeywords((string) $keywords);
        }
    }

    /**
     * Sets the application that created the document.
     *
     * @param string $creator Name of the application which created the document
     * @return void
     */
    public function SetCreator($creator)
    {
        $this->documentInfo['creator'] = (string) $creator;
        if ($this->engine !== null) {
            $this->engine->setCreator((string) $creator);
        }
    }

    /**
     * Sets the language of the document and the text direction.
     *
     * @param array<string, string> $language a_meta_charset, a_meta_dir (ltr or rtl), a_meta_language, w_page
     * @return void
     */
    public function setLanguageArray($language)
    {
        $this->languageArray = (array) $language;
        $this->rtl = (($this->languageArray['a_meta_dir'] ?? 'ltr') === 'rtl');
        if ($this->engine !== null) {
            $this->engine->setLanguageArray($this->languageArray);
            if (!empty($this->languageArray['a_meta_language'])) {
                $this->engine->setLanguage((string) $this->languageArray['a_meta_language']);
            }
            $this->engine->setFontStyleLanguage((string) $this->getDocumentLanguage());
            $this->engine->setRTL($this->rtl);
        }
    }

    /**
     * Returns the language code of the PDF, as set with setLanguageArray().
     *
     * @return string|null The language code, null if no language was set
     */
    protected function getDocumentLanguage()
    {
        return $this->languageArray['a_meta_language'] ?? null;
    }

    /**
     * Whether the text direction of the document is right-to-left.
     *
     * @return bool
     */
    public function getRTL()
    {
        return $this->rtl;
    }

    /**
     * Sets the page format of new pages.
     *
     * @param string $format Page format, for example A4
     * @param string $orientation Page orientation: P or L, an empty string keeps the orientation
     * @return void
     */
    public function setPageFormat($format, $orientation = '')
    {
        if (!empty($format)) {
            $this->pageFormat = trim((string) $format);
        }
        if (!empty($orientation)) {
            $this->pageOrientation = (strtoupper(substr((string) $orientation, 0, 1)) === 'L') ? 'L' : 'P';
        }
        $this->updatePageSize();
    }

    /**
     * Sets the page orientation of new pages.
     *
     * @param string $orientation Page orientation: P or L
     * @param bool|string $autopagebreak Whether automatic page breaks are on, an empty string keeps the setting
     * @param float|string $bottommargin Bottom margin in mm, an empty string keeps the margin
     * @return void
     */
    public function setPageOrientation($orientation, $autopagebreak = '', $bottommargin = '')
    {
        if (!empty($orientation)) {
            $this->pageOrientation = (strtoupper(substr((string) $orientation, 0, 1)) === 'L') ? 'L' : 'P';
        }
        $this->updatePageSize();
        if ($autopagebreak !== '' || $bottommargin !== '') {
            $this->SetAutoPageBreak(
                $autopagebreak === '' ? $this->autoPageBreak : (bool) $autopagebreak,
                $bottommargin === '' ? $this->breakMargin : (float) $bottommargin
            );
        }
    }

    /**
     * Returns the page orientation of new pages.
     *
     * @return string P or L
     */
    public function getPageOrientation()
    {
        return $this->pageOrientation;
    }

    /**
     * Calculates the page size from the page format and orientation.
     *
     * @return void
     */
    protected function updatePageSize()
    {
        try {
            $size = $this->getEngine()->page->getPageFormatSize($this->pageFormat, $this->pageOrientation, 'mm');
            $this->pageWidth = (float) $size[0];
            $this->pageHeight = (float) $size[1];
        } catch (\Com\Tecnick\Pdf\Page\Exception $exception) {
            // Unknown page format: keep the current page size
            $this->pageFormat = 'A4';
        }
    }

    /**
     * Sets the page margins.
     *
     * @param float $left Left margin in mm
     * @param float $top Top margin in mm
     * @param float|int $right Right margin in mm, -1 for the same as the left margin
     * @return void
     */
    public function SetMargins($left, $top, $right = -1)
    {
        $this->leftMargin = (float) $left;
        $this->topMargin = (float) $top;
        $this->rightMargin = ($right == -1) ? (float) $left : (float) $right;
        $this->updateHeaderFooter();
    }

    /**
     * Returns the page margins.
     *
     * @return array<string, float> left, right, top, bottom, header, footer
     */
    public function getMargins()
    {
        return array(
            'left' => $this->leftMargin,
            'right' => $this->rightMargin,
            'top' => $this->topMargin,
            'bottom' => $this->breakMargin,
            'header' => $this->headerMargin,
            'footer' => $this->footerMargin,
        );
    }

    /**
     * Sets the distance of the header from the top of the page.
     *
     * @param float $margin Distance in mm
     * @return void
     */
    public function setHeaderMargin($margin = 10)
    {
        $this->headerMargin = (float) $margin;
        $this->updateHeaderFooter();
    }

    /**
     * Sets the distance of the footer from the bottom of the page.
     *
     * @param float $margin Distance in mm
     * @return void
     */
    public function setFooterMargin($margin = 10)
    {
        $this->footerMargin = (float) $margin;
        $this->updateHeaderFooter();
    }

    /**
     * Switches automatic page breaks on or off.
     *
     * @param bool $auto Whether a new page is started when the content reaches the bottom margin
     * @param float $margin Distance from the bottom of the page at which a page break is triggered, in mm
     * @return void
     */
    public function SetAutoPageBreak($auto, $margin = 0)
    {
        $this->autoPageBreak = (bool) $auto;
        $this->breakMargin = (float) $margin;
    }

    /**
     * Switches the page header on or off.
     *
     * @param bool $enabled Whether it is printed on the pages added afterwards
     * @return void
     */
    public function setPrintHeader($enabled = true)
    {
        $this->printHeader = (bool) $enabled;
        $this->updateHeaderFooter();
    }

    /**
     * Switches the page footer on or off.
     *
     * @param bool $enabled Whether it is printed on the pages added afterwards
     * @return void
     */
    public function setPrintFooter($enabled = true)
    {
        $this->printFooter = (bool) $enabled;
        $this->updateHeaderFooter();
    }

    /**
     * Sets the content of the page header.
     *
     * @param string $logo File name of the logo, an empty string for no logo
     * @param float $logoWidth Width of the logo in mm
     * @param string $title Title, printed in bold
     * @param string $string Text printed below the title
     * @return void
     */
    public function SetHeaderData($logo = '', $logoWidth = 0, $title = '', $string = '')
    {
        $this->headerData = array(
            'logo' => (string) $logo,
            'logo_width' => (float) $logoWidth,
            'title' => (string) $title,
            'string' => (string) $string,
        );
        $this->updateHeaderFooter();
    }

    /**
     * Returns the content of the page header.
     *
     * @return array<string, mixed> logo, logo_width, title, string
     */
    public function getHeaderData()
    {
        return $this->headerData;
    }

    /**
     * Sets the font of the page header.
     *
     * @param array $font Family, style and size in points
     * @return void
     */
    public function setHeaderFont($font)
    {
        $this->headerFont = array($this->getUsableFont($font[0]), (string) ($font[1] ?? ''), (float) ($font[2] ?? 10));
        $this->updateHeaderFooter();
    }

    /**
     * Returns the font of the page header.
     *
     * @return array Family, style and size in points
     */
    public function getHeaderFont()
    {
        return $this->headerFont;
    }

    /**
     * Sets the font of the page footer.
     *
     * @param array $font Family, style and size in points
     * @return void
     */
    public function setFooterFont($font)
    {
        $this->footerFont = array($this->getUsableFont($font[0]), (string) ($font[1] ?? ''), (float) ($font[2] ?? 8));
        $this->updateHeaderFooter();
    }

    /**
     * Passes the header and footer settings to the engine. They apply to the pages added afterwards.
     *
     * @return void
     */
    protected function updateHeaderFooter()
    {
        if ($this->engine === null) {
            return;
        }
        $engine = $this->engine;
        $engine->setPrintHeader($this->printHeader);
        $engine->setPrintFooter($this->printFooter);
        $engine->setHeaderFontData($this->headerFont[0], $this->headerFont[1], (float) $this->headerFont[2]);
        $engine->setFooterFontData($this->footerFont[0], $this->footerFont[1], (float) $this->footerFont[2]);
        $engine->setHeaderFooterMargins($this->headerMargin, $this->footerMargin, $this->leftMargin, $this->rightMargin);
        $engine->setPageLabel((string) ($this->languageArray['w_page'] ?? ''));

        $logo = 0;
        $logoWidth = 0.0;
        $logoHeight = 0.0;
        $logoFile = (string) $this->headerData['logo'];
        if ($logoFile !== '' && is_readable($logoFile) && (float) $this->headerData['logo_width'] > 0) {
            $size = @getimagesize($logoFile);
            if (!empty($size[0]) && !empty($size[1])) {
                try {
                    $logo = $engine->image->add('@' . file_get_contents($logoFile));
                    $logoWidth = (float) $this->headerData['logo_width'];
                    $logoHeight = $logoWidth * $size[1] / $size[0];
                } catch (\Exception $exception) {
                    // An image tc-lib-pdf can not read: print the header without logo
                    $logo = 0;
                }
            }
        }
        $engine->setHeaderContent($logo, $logoWidth, $logoHeight, (string) $this->headerData['title'], (string) $this->headerData['string']);
    }

    /**
     * Sets the inner space of cells.
     *
     * @param float|string $left Left padding in mm, an empty string keeps the value
     * @param float|string $top Top padding in mm, an empty string keeps the value
     * @param float|string $right Right padding in mm, an empty string keeps the value
     * @param float|string $bottom Bottom padding in mm, an empty string keeps the value
     * @return void
     */
    public function setCellPaddings($left = '', $top = '', $right = '', $bottom = '')
    {
        foreach (array('L' => $left, 'T' => $top, 'R' => $right, 'B' => $bottom) as $side => $value) {
            if ($value !== '' && $value !== null && $value >= 0) {
                $this->cellPaddings[$side] = (float) $value;
            }
        }
    }

    /**
     * Sets the outer space of cells.
     *
     * @param float|string $left Left margin in mm, an empty string keeps the value
     * @param float|string $top Top margin in mm, an empty string keeps the value
     * @param float|string $right Right margin in mm, an empty string keeps the value
     * @param float|string $bottom Bottom margin in mm, an empty string keeps the value
     * @return void
     */
    public function setCellMargins($left = '', $top = '', $right = '', $bottom = '')
    {
        foreach (array('L' => $left, 'T' => $top, 'R' => $right, 'B' => $bottom) as $side => $value) {
            if ($value !== '' && $value !== null && $value >= 0) {
                $this->cellMargins[$side] = (float) $value;
            }
        }
    }

    /**
     * Sets the height of a line in relation to the font size.
     *
     * @param float $ratio The ratio, for example 1.25
     * @return void
     */
    public function setCellHeightRatio($ratio)
    {
        $this->cellHeightRatio = (float) $ratio;
        if ($this->engine !== null) {
            $this->engine->setLineHeightRatio((float) $ratio);
        }
    }

    /**
     * Sets the display mode of the viewer.
     *
     * The mode is kept in this class, so it is not lost when the engine is created again for another font.
     *
     * @param string|int $zoom fullpage, fullwidth, real, default or a zoom factor
     * @param string $layout Page layout, for example SinglePage or OneColumn
     * @param string $mode Page mode, for example UseNone or UseOutlines
     * @return void
     */
    public function SetDisplayMode($zoom, $layout = 'SinglePage', $mode = 'UseNone')
    {
        $this->displayMode = array($zoom, (string) $layout, (string) $mode);
        if ($this->engine !== null) {
            $this->engine->setDisplayMode($zoom, (string) $layout, (string) $mode);
        }
    }

    // ------------------------------------------------------------------
    // Fonts and colours
    // ------------------------------------------------------------------

    /**
     * Selects the font of the following text.
     *
     * The bold and italic styles a font can not print in the language of the PDF are dropped,
     * see pdfHelper::removeUnsupportedFontStyles(). A font which is not installed is replaced
     * by the default font, see getUsableFont().
     *
     * @param string $family Font family, an empty string keeps the current family
     * @param string $style Font style: Empty for regular, or any combination of B, I, U and D
     * @param float|null $size Font size in points, null or 0 keeps the current size
     * @return void
     */
    public function SetFont($family, $style = '', $size = null)
    {
        if (!empty($family)) {
            $family = $this->getUsableFont($family);
            if ($this->engine !== null && $this->engine->isTagged() && !$this->isEmbeddableFont($family)) {
                if (count($this->engine->page->getPages()) > 0) {
                    throw new \RuntimeException(sprintf('The font %s can not be embedded and can not be used in a tagged PDF.', $family));
                }
                // No page yet: a plain PDF can use the font
                $this->engine = $this->createEngine('');
                $this->updateHeaderFooter();
            }
            $this->fontFamily = $family;
        }
        $this->fontStyle = strtoupper((string) pdfHelper::removeUnsupportedFontStyles($this->getDocumentLanguage(), $this->fontFamily, $style));
        if (!empty($size)) {
            $this->fontSizePt = (float) $size;
        }
    }

    /**
     * Sets the size of the current font.
     *
     * @param float $size Font size in points
     * @return void
     */
    public function SetFontSize($size)
    {
        $this->fontSizePt = (float) $size;
    }

    /**
     * Loads a font, so that HTML content can use it.
     *
     * @param string $family Font family
     * @param string $style Font style: Empty for regular, or any combination of B and I
     * @return void
     */
    public function AddFont($family, $style = '')
    {
        $current = array($this->fontFamily, $this->fontStyle);
        $this->SetFont($family, $style);
        $this->useFont();
        $this->fontFamily = $current[0];
        $this->fontStyle = $current[1];
    }

    /**
     * Returns the family of the current font.
     *
     * @return string
     */
    public function getFontFamily()
    {
        return $this->fontFamily;
    }

    /**
     * Returns the style of the current font.
     *
     * @return string
     */
    public function getFontStyle()
    {
        return $this->fontStyle;
    }

    /**
     * Returns the size of the current font in points.
     *
     * @return float
     */
    public function getFontSizePt()
    {
        return $this->fontSizePt;
    }

    /**
     * Whether the current font contains a character.
     *
     * @param string|int $char The character or its Unicode code point
     * @return bool
     */
    public function isCharDefined($char)
    {
        $this->useFont();
        return $this->getEngine()->font->isCharDefined(is_int($char) ? $char : mb_ord((string) $char, 'UTF-8'));
    }

    /**
     * Sets whether only the used characters of a font are embedded.
     *
     * @param bool $enable Whether only the used characters are embedded
     * @return void
     */
    public function setFontSubsetting($enable = true)
    {
        $this->fontSubsetting = (bool) $enable;
    }

    /**
     * Selects the current font in the engine and returns its metrics.
     *
     * @return array<string, mixed> Font metrics of tc-lib-pdf; "out" is the PDF code that selects the font
     */
    protected function useFont()
    {
        $engine = $this->getEngine();
        $style = str_replace(array('U', 'D', 'O'), '', $this->fontStyle);
        $key = $this->fontFamily . '|' . $style . '|' . $this->fontSizePt;
        if ($key !== $this->appliedFont || empty($this->fontMetric)) {
            $this->fontMetric = $engine->font->insert(
                $engine->pon,
                $this->fontFamily,
                $style,
                (float) $this->fontSizePt,
                null,
                null,
                '',
                $this->fontSubsetting
            );
            $this->appliedFont = $key;
        }
        return $this->fontMetric;
    }

    /**
     * Returns the height of a line of text in the current font, without cell paddings.
     *
     * @return float Height in mm
     */
    protected function getLineHeight()
    {
        return ($this->fontSizePt / 72 * 25.4) * $this->cellHeightRatio;
    }

    /**
     * Returns the space tc-lib-pdf has to add between two lines to get the line height of this class.
     *
     * @return float Space in mm
     */
    protected function getLineSpace()
    {
        $font = $this->useFont();
        return max(0.0, $this->getLineHeight() - $this->getEngine()->toUnit((float) $font['height']));
    }

    /**
     * Converts a colour to web notation.
     *
     * @param mixed $col1 Gray level or red component (0-255), an array of components, or a colour in web notation
     * @param int $col2 Green component, -1 for a gray level
     * @param int $col3 Blue component, -1 for a gray level
     * @return string Colour in web notation, for example #ff0000
     */
    protected function getColorString($col1, $col2 = -1, $col3 = -1)
    {
        if (is_array($col1)) {
            $components = array_values($col1);
            $col1 = $components[0] ?? 0;
            $col2 = $components[1] ?? -1;
            $col3 = $components[2] ?? -1;
        }
        if (is_string($col1) && !is_numeric($col1)) {
            return $col1;
        }
        if ($col2 == -1 || $col3 == -1) {
            $col2 = $col1;
            $col3 = $col1;
        }
        return sprintf(
            '#%02x%02x%02x',
            max(0, min(255, (int) $col1)),
            max(0, min(255, (int) $col2)),
            max(0, min(255, (int) $col3))
        );
    }

    /**
     * Sets the colour of backgrounds and filled shapes.
     *
     * @param mixed $col1 Gray level or red component (0-255), or an array of components
     * @param int $col2 Green component
     * @param int $col3 Blue component
     * @return void
     */
    public function SetFillColor($col1 = 0, $col2 = -1, $col3 = -1)
    {
        $this->fillColor = $this->getColorString($col1, $col2, $col3);
    }

    /**
     * Sets the colour of text.
     *
     * @param mixed $col1 Gray level or red component (0-255), or an array of components
     * @param int $col2 Green component
     * @param int $col3 Blue component
     * @return void
     */
    public function SetTextColor($col1 = 0, $col2 = -1, $col3 = -1)
    {
        $this->textColor = $this->getColorString($col1, $col2, $col3);
    }

    /**
     * Sets the colour of lines and borders.
     *
     * @param mixed $col1 Gray level or red component (0-255), or an array of components
     * @param int $col2 Green component
     * @param int $col3 Blue component
     * @return void
     */
    public function SetDrawColor($col1 = 0, $col2 = -1, $col3 = -1)
    {
        $this->drawColor = $this->getColorString($col1, $col2, $col3);
    }

    /**
     * Sets the width of lines and borders.
     *
     * @param float $width Width in mm
     * @return void
     */
    public function SetLineWidth($width)
    {
        $this->lineWidth = (float) $width;
    }

    /**
     * Returns the width of lines and borders.
     *
     * @return float Width in mm
     */
    public function GetLineWidth()
    {
        return $this->lineWidth;
    }

    /**
     * Sets the style of lines and borders.
     *
     * @param array<string, mixed> $style width (mm), cap, join, dash (0 for solid, or a pattern like "1" or "3,2") and color
     * @return void
     */
    public function SetLineStyle($style)
    {
        if (!is_array($style)) {
            return;
        }
        if (isset($style['width'])) {
            $this->lineWidth = (float) $style['width'];
        }
        if (isset($style['cap']) && in_array($style['cap'], array('butt', 'round', 'square'))) {
            $this->lineCap = $style['cap'];
        }
        if (isset($style['join']) && in_array($style['join'], array('miter', 'round', 'bevel'))) {
            $this->lineJoin = $style['join'];
        }
        if (isset($style['dash'])) {
            $this->lineDash = array();
            if (!empty($style['dash'])) {
                foreach (explode(',', (string) $style['dash']) as $length) {
                    // The lengths of the pattern are in points
                    $this->lineDash[] = (float) $length / 72 * 25.4;
                }
            }
        }
        if (isset($style['color']) && is_array($style['color'])) {
            $this->drawColor = $this->getColorString($style['color']);
        }
    }

    /**
     * Returns the current line style in the format of tc-lib-pdf.
     *
     * @param string|null $fillColor Fill colour in web notation, null for the current fill colour
     * @return array<string, mixed>
     */
    protected function getGraphStyle($fillColor = null)
    {
        return array(
            'lineWidth' => $this->lineWidth,
            'lineCap' => $this->lineCap,
            'lineJoin' => $this->lineJoin,
            'dashArray' => $this->lineDash,
            'dashPhase' => 0,
            'lineColor' => $this->drawColor,
            'fillColor' => $fillColor ?? $this->fillColor,
        );
    }

    // ------------------------------------------------------------------
    // Pages and cursor
    // ------------------------------------------------------------------

    /**
     * Starts a new page.
     *
     * @param string $orientation Page orientation: P or L, an empty string for the current orientation
     * @param string $format Page format, for example A4, an empty string for the current format
     * @return void
     */
    public function AddPage($orientation = '', $format = '')
    {
        if (!empty($orientation) || !empty($format)) {
            $this->setPageFormat($format, $orientation);
        }
        $engine = $this->getEngine();
        $this->updateHeaderFooter();
        $font = $this->useFont();
        $page = $engine->addPage(array(
            'format' => $this->pageFormat,
            'orientation' => $this->pageOrientation,
            'autobreak' => true,
            'margin' => array(
                'PL' => $this->leftMargin,
                'PR' => $this->rightMargin,
                'CT' => $this->topMargin,
                'CB' => $this->breakMargin,
            ),
        ));
        $this->pageWidth = (float) $page['width'];
        $this->pageHeight = (float) $page['height'];
        $engine->page->addContent($font['out']);
        $this->x = $this->leftMargin;
        $this->y = $this->topMargin;
    }

    /**
     * Returns the number of the current page, starting with 1.
     *
     * @return int 0 if the document has no page yet
     */
    public function getPage()
    {
        if ($this->engine === null || count($this->engine->page->getPages()) == 0) {
            return 0;
        }
        return $this->engine->page->getPageId() + 1;
    }

    /**
     * Returns the number of pages of the document.
     *
     * @return int
     */
    public function getNumPages()
    {
        return ($this->engine === null) ? 0 : count($this->engine->page->getPages());
    }

    /**
     * Moves to the last page of the document.
     *
     * @return void
     */
    public function lastPage()
    {
        $pages = $this->getNumPages();
        if ($pages > 0) {
            $this->getEngine()->setCurrentPage($pages - 1);
        }
    }

    /**
     * Returns the width of the page.
     *
     * @return float Width in mm
     */
    public function getPageWidth()
    {
        return $this->pageWidth;
    }

    /**
     * Returns the height of the page.
     *
     * @return float Height in mm
     */
    public function getPageHeight()
    {
        return $this->pageHeight;
    }

    /**
     * Returns the vertical position below which a page break is triggered.
     *
     * @return float Position in mm
     */
    protected function getPageBreakTrigger()
    {
        return $this->pageHeight - $this->breakMargin;
    }

    /**
     * Returns the horizontal cursor position.
     *
     * @return float Position in mm
     */
    public function GetX()
    {
        return $this->x;
    }

    /**
     * Returns the vertical cursor position.
     *
     * @return float Position in mm
     */
    public function GetY()
    {
        return $this->y;
    }

    /**
     * Sets the horizontal cursor position.
     *
     * @param float $x Position in mm, a negative value is measured from the right edge of the page
     * @param bool $rtloff Not used, kept for the calls of the queXML PDF export
     * @return void
     */
    public function SetX($x, $rtloff = false)
    {
        $this->x = ($x >= 0) ? (float) $x : $this->pageWidth + (float) $x;
    }

    /**
     * Sets the vertical cursor position.
     *
     * @param float $y Position in mm, a negative value is measured from the bottom edge of the page
     * @param bool $resetx Whether the horizontal position is set to the left margin
     * @param bool $rtloff Not used, kept for the calls of the queXML PDF export
     * @return void
     */
    public function SetY($y, $resetx = true, $rtloff = false)
    {
        if ($resetx) {
            $this->x = $this->leftMargin;
        }
        $this->y = ($y >= 0) ? (float) $y : $this->pageHeight + (float) $y;
    }

    /**
     * Sets the cursor position.
     *
     * @param float $x Horizontal position in mm
     * @param float $y Vertical position in mm
     * @param bool $rtloff Not used, kept for the calls of the queXML PDF export
     * @return void
     */
    public function SetXY($x, $y, $rtloff = false)
    {
        $this->SetY($y, false);
        $this->SetX($x);
    }

    /**
     * Moves the cursor to the start of the next line.
     *
     * @param float|string $height Height of the line break in mm, an empty string for the height of a line of text
     * @return void
     */
    public function Ln($height = '')
    {
        $this->x = $this->leftMargin;
        $this->y += ($height === '' || $height === null) ? $this->getLineHeight() : (float) $height;
    }

    /**
     * Called when content reaches the bottom margin: tells whether a new page is started.
     *
     * Child classes can override the method to handle page breaks themselves.
     *
     * @return bool
     */
    public function AcceptPageBreak()
    {
        return $this->autoPageBreak;
    }

    /**
     * Starts a new page if content of the given height does not fit on the current page.
     *
     * @param float $height Height of the content in mm
     * @param float|null $y Vertical position of the content in mm, null for the cursor position
     * @return bool Whether a new page was started
     */
    protected function checkPageBreak($height = 0, $y = null)
    {
        if ($y === null) {
            $y = $this->y;
        }
        if (($y + $height) > ($this->getPageBreakTrigger() + 0.0001) && $this->AcceptPageBreak()) {
            $x = $this->x;
            $this->AddPage();
            $this->x = $x;
            return true;
        }
        return false;
    }

    // ------------------------------------------------------------------
    // Transactions
    // ------------------------------------------------------------------

    /**
     * Saves the state of the document, to return to it with rollbackTransaction().
     *
     * Only one transaction can be open: a new transaction commits the open one.
     *
     * @return void
     */
    public function startTransaction()
    {
        $state = get_object_vars($this);
        unset($state['transaction'], $state['engine']);
        $this->transaction = array(
            'state' => $state,
            'engine' => $this->engine,
            'snapshot' => ($this->engine === null) ? null : $this->engine->takeSnapshot(),
        );
    }

    /**
     * Keeps the changes made since startTransaction().
     *
     * @return void
     */
    public function commitTransaction()
    {
        $this->transaction = null;
    }

    /**
     * Returns to the state of the document saved by startTransaction().
     *
     * @param bool $self Not used: the object itself is always restored
     * @return $this
     */
    public function rollbackTransaction($self = false)
    {
        if ($this->transaction === null) {
            return $this;
        }
        $transaction = $this->transaction;
        $this->transaction = null;
        foreach ($transaction['state'] as $property => $value) {
            $this->$property = $value;
        }
        $this->engine = $transaction['engine'];
        if ($this->engine !== null && $transaction['snapshot'] !== null) {
            $this->engine->restoreSnapshot($transaction['snapshot']);
        }
        return $this;
    }

    // ------------------------------------------------------------------
    // Drawing
    // ------------------------------------------------------------------

    /**
     * Adds graphics to the current page. In a tagged PDF they are marked as an artifact.
     *
     * @param string $content PDF code
     * @return void
     */
    protected function addGraphics($content)
    {
        if ($content === '') {
            return;
        }
        $engine = $this->getEngine();
        $engine->addArtifactContent(
            $engine->graph->getStartTransform() . $content . $engine->graph->getStopTransform(),
            $engine->page->getPageId()
        );
    }

    /**
     * Draws a line.
     *
     * @param float $x1 Horizontal position of the first point in mm
     * @param float $y1 Vertical position of the first point in mm
     * @param float $x2 Horizontal position of the second point in mm
     * @param float $y2 Vertical position of the second point in mm
     * @param array<string, mixed> $style Line style, see SetLineStyle(). The style stays set.
     * @return void
     */
    public function Line($x1, $y1, $x2, $y2, $style = array())
    {
        if (!empty($style)) {
            $this->SetLineStyle($style);
        }
        $this->addGraphics($this->getEngine()->graph->getLine((float) $x1, (float) $y1, (float) $x2, (float) $y2, $this->getGraphStyle()));
    }

    /**
     * Draws a rectangle.
     *
     * @param float $x Horizontal position of the upper left corner in mm
     * @param float $y Vertical position of the upper left corner in mm
     * @param float $width Width in mm
     * @param float $height Height in mm
     * @param string $style D for the border (default), F for the background, DF for both
     * @param array|null $borderStyle Line style of the border, see SetLineStyle()
     * @param array|null $fillColor Fill colour as an array of components. The colour stays set.
     * @return void
     */
    public function Rect($x, $y, $width, $height, $style = '', $borderStyle = array(), $fillColor = array())
    {
        if (strpos((string) $style, 'F') !== false && !empty($fillColor)) {
            $this->SetFillColor($fillColor);
        }
        if (!empty($borderStyle) && isset($borderStyle['all'])) {
            $this->SetLineStyle($borderStyle['all']);
        }
        $mode = $this->getPaintMode($style);
        $this->addGraphics($this->getEngine()->graph->getBasicRect((float) $x, (float) $y, (float) $width, (float) $height, $mode, $this->getGraphStyle()));
    }

    /**
     * Draws a polygon.
     *
     * @param float[] $points Positions of the corners in mm: x0, y0, x1, y1, ...
     * @param string $style D for the border (default), F for the background, DF for both
     * @param array $lineStyle Line style of the border, see SetLineStyle()
     * @param array $fillColor Fill colour as an array of components. The colour stays set.
     * @return void
     */
    public function Polygon($points, $style = '', $lineStyle = array(), $fillColor = array())
    {
        if (strpos((string) $style, 'F') !== false && !empty($fillColor)) {
            $this->SetFillColor($fillColor);
        }
        if (!empty($lineStyle) && isset($lineStyle['all'])) {
            $this->SetLineStyle($lineStyle['all']);
        }
        $points = array_map('floatval', array_values($points));
        // Close the path
        $points[] = $points[0];
        $points[] = $points[1];
        $graphStyle = $this->getGraphStyle();
        $this->addGraphics($this->getEngine()->graph->getPolygon($points, $this->getPaintMode($style), array('all' => $graphStyle)));
    }

    /**
     * Converts a drawing style to the path painting operator of PDF.
     *
     * @param string $style D, F, DF or FD
     * @return string S (stroke), f (fill) or B (both)
     */
    protected function getPaintMode($style)
    {
        $style = strtoupper((string) $style);
        $fill = strpos($style, 'F') !== false;
        $draw = strpos($style, 'D') !== false || $style === '';
        if ($fill && $draw) {
            return 'B';
        }
        return $fill ? 'f' : 'S';
    }

    /**
     * Returns the PDF code of the background and the border of a cell.
     *
     * @param float $x Horizontal position in mm
     * @param float $y Vertical position in mm
     * @param float $width Width in mm
     * @param float $height Height in mm
     * @param mixed $border 0 for no border, 1 for a frame, a string with the sides (L, T, R, B)
     *                      or an array of sides => line style, see SetLineStyle()
     * @param bool $fill Whether the background is painted in the fill colour
     * @return string PDF code
     */
    protected function getCellBox($x, $y, $width, $height, $border, $fill)
    {
        $graph = $this->getEngine()->graph;
        $out = '';
        if ($fill) {
            $style = $this->getGraphStyle();
            $style['lineWidth'] = 0;
            $out .= $graph->getBasicRect($x, $y, $width, $height, 'f', $style);
        }
        if (empty($border)) {
            return $out;
        }
        if (!is_array($border)) {
            $border = array((($border === 1 || $border === '1' || $border === true) ? 'LTRB' : (string) $border) => array());
        }
        foreach ($border as $sides => $sideStyle) {
            $style = $this->getGraphStyle();
            if (is_array($sideStyle)) {
                if (isset($sideStyle['width'])) {
                    $style['lineWidth'] = (float) $sideStyle['width'];
                }
                if (isset($sideStyle['dash'])) {
                    $style['dashArray'] = array();
                    if (!empty($sideStyle['dash'])) {
                        foreach (explode(',', (string) $sideStyle['dash']) as $length) {
                            $style['dashArray'][] = (float) $length / 72 * 25.4;
                        }
                    }
                }
                if (isset($sideStyle['color']) && is_array($sideStyle['color'])) {
                    $style['lineColor'] = $this->getColorString($sideStyle['color']);
                }
                if (isset($sideStyle['cap'])) {
                    $style['lineCap'] = $sideStyle['cap'];
                }
            }
            $sides = strtoupper((string) $sides);
            if (strpos($sides, 'L') !== false) {
                $out .= $graph->getLine($x, $y, $x, $y + $height, $style);
            }
            if (strpos($sides, 'T') !== false) {
                $out .= $graph->getLine($x, $y, $x + $width, $y, $style);
            }
            if (strpos($sides, 'R') !== false) {
                $out .= $graph->getLine($x + $width, $y, $x + $width, $y + $height, $style);
            }
            if (strpos($sides, 'B') !== false) {
                $out .= $graph->getLine($x, $y + $height, $x + $width, $y + $height, $style);
            }
        }
        return $out;
    }

    /**
     * Returns the cell settings of tc-lib-pdf for the paddings of this class.
     *
     * @return array<string, mixed> Margins and paddings in points
     */
    protected function getEngineCell()
    {
        $engine = $this->getEngine();
        return array(
            'margin' => array('T' => 0.0, 'R' => 0.0, 'B' => 0.0, 'L' => 0.0),
            'padding' => array(
                'T' => $engine->toPoints($this->cellPaddings['T']),
                'R' => $engine->toPoints($this->cellPaddings['R']),
                'B' => $engine->toPoints($this->cellPaddings['B']),
                'L' => $engine->toPoints($this->cellPaddings['L']),
            ),
            'borderpos' => PdfEngine::BORDERPOS_DEFAULT,
        );
    }

    /**
     * Returns the PDF code of a text and the height the text needs.
     *
     * In a tagged PDF the text is tagged as a paragraph of the current page,
     * so the code has to be added to the current page.
     *
     * @param string $text The text
     * @param float $x Horizontal position of the cell in mm
     * @param float $y Vertical position of the cell in mm
     * @param float $width Width of the cell in mm
     * @param float $height Height of the cell in mm, 0 for the height of the text
     * @param string $align Horizontal alignment: L, C, R or J, an empty string for the default of the text direction
     * @param string $valign Vertical alignment: T, C or B
     * @param bool $fit Whether the font size is reduced until the text fits into the cell
     * @return array{0: string, 1: float} PDF code and height in mm, including the cell paddings
     */
    protected function getTextBox($text, $x, $y, $width, $height, $align, $valign, $fit = false)
    {
        $text = (string) $text;
        if ($text === '') {
            return array('', 0.0);
        }
        $engine = $this->getEngine();
        $font = $this->useFont();
        $content = $engine->getTextCell(
            txt: $text,
            posx: (float) $x,
            posy: (float) $y,
            width: (float) $width,
            height: (float) $height,
            offset: 0,
            linespace: $this->getLineSpace(),
            valign: $valign,
            halign: $align,
            cell: $this->getEngineCell(),
            underline: strpos($this->fontStyle, 'U') !== false,
            linethrough: strpos($this->fontStyle, 'D') !== false,
            drawcell: false,
            fit: ($fit && $height > 0) ? 'F' : ''
        );
        $box = $engine->getLastCellBBox();
        $textHeight = (float) ($box['h'] ?? 0);
        if ($content === '') {
            return array('', $textHeight);
        }
        // The engine does not tag the text of getTextCell(): without a tag screen readers skip it
        $content = $engine->tagTextContent($content);
        $content = $engine->graph->getStartTransform()
            . $font['out']
            . $engine->color->getPdfFillColor($this->textColor)
            . $content
            . $engine->graph->getStopTransform();
        return array($content, $textHeight);
    }

    /**
     * Measures a text in a cell of the given width. Nothing is printed.
     *
     * @param string $text The text
     * @param float $width Width of the cell in mm
     * @return array{0: float, 1: int} Height of the cell in mm, including the cell paddings, and the number of lines
     */
    protected function measureText($text, $width)
    {
        $text = (string) $text;
        $padding = $this->cellPaddings['T'] + $this->cellPaddings['B'];
        if ($text === '') {
            return array($this->getLineHeight() + $padding, 1);
        }
        $engine = $this->getEngine();
        $font = $this->useFont();
        $lineSpace = $this->getLineSpace();
        // The text is only measured: it must not leave tags in the document
        $tagging = $engine->suspendPdfUaTagging();
        $engine->getTextCell(
            txt: $text,
            posx: 0,
            posy: 0,
            width: (float) $width,
            height: 0,
            offset: 0,
            linespace: $lineSpace,
            valign: 'T',
            halign: 'L',
            cell: $this->getEngineCell(),
            drawcell: false
        );
        $engine->resumePdfUaTagging($tagging);
        $box = $engine->getLastTextBBox();
        $fontHeight = $engine->toUnit((float) $font['height']);
        $lines = 1;
        if (($fontHeight + $lineSpace) > 0) {
            $lines = max(1, (int) round(((float) ($box['h'] ?? 0) + $lineSpace) / ($fontHeight + $lineSpace)));
        }
        return array(($lines * $this->getLineHeight()) + $padding, $lines);
    }

    /**
     * Returns the height a text needs in a cell of the given width.
     *
     * @param float $width Width of the cell in mm, 0 for the width up to the right margin
     * @param string $text The text
     * @return float Height in mm, including the cell paddings
     */
    public function getStringHeight($width, $text)
    {
        if (empty($width)) {
            $width = $this->pageWidth - $this->rightMargin - $this->x;
        }
        return $this->measureText($text, $width)[0];
    }

    /**
     * Returns the number of lines a text needs in a cell of the given width.
     *
     * @param string $text The text
     * @param float $width Width of the cell in mm, 0 for the width up to the right margin
     * @return int
     */
    public function getNumLines($text, $width = 0)
    {
        if (empty($width)) {
            $width = $this->pageWidth - $this->rightMargin - $this->x;
        }
        return $this->measureText($text, $width)[1];
    }

    /**
     * Returns the width of a text in the current font.
     *
     * @param string $text The text
     * @return float Width in mm
     */
    public function GetStringWidth($text)
    {
        $this->useFont();
        return $this->getEngine()->getTextWidth((string) $text);
    }

    /**
     * Prints a cell with one line of text at the cursor position.
     *
     * @param float $width Width in mm, 0 for the width up to the right margin
     * @param float $height Height in mm
     * @param string $text The text
     * @param mixed $border Border, see getCellBox()
     * @param int $ln Where the cursor goes afterwards: 0 to the right, 1 to the start of the next line, 2 below
     * @param string $align Horizontal alignment: L, C or R, an empty string for the default of the text direction
     * @param bool $fill Whether the background is painted in the fill colour
     * @param string $link Not used
     * @param int $stretch Not used
     * @param bool $ignoreMinHeight Whether the cell can be lower than a line of text
     * @param string $calign Not used
     * @param string $valign Vertical alignment of the text: T, M or C (middle), B
     * @return void
     */
    public function Cell($width, $height = 0, $text = '', $border = 0, $ln = 0, $align = '', $fill = false, $link = '', $stretch = 0, $ignoreMinHeight = false, $calign = 'T', $valign = 'M')
    {
        $width = (float) $width;
        $height = (float) $height;
        if (!$ignoreMinHeight) {
            $height = max($height, $this->getLineHeight() + $this->cellPaddings['T'] + $this->cellPaddings['B']);
        }
        $this->checkPageBreak($height + $this->cellMargins['T'] + $this->cellMargins['B']);
        if ($width <= 0) {
            $width = $this->pageWidth - $this->rightMargin - $this->x;
        }
        $x = $this->x + $this->cellMargins['L'];
        $y = $this->y + $this->cellMargins['T'];
        $this->addGraphics($this->getCellBox($x, $y, $width, $height, $border, $fill));
        if ((string) $text !== '') {
            list($content) = $this->getTextBox($text, $x, $y, $width, $height, $align, $this->getEngineVAlign($valign));
            $this->getEngine()->page->addContent($content);
        }
        $this->moveCursorAfterCell($ln, $x, $y, $width, $height);
    }

    /**
     * Prints a cell with text of one or more lines.
     *
     * @param float $width Width in mm, 0 for the width up to the right margin
     * @param float $height Minimum height in mm
     * @param string $text The text
     * @param mixed $border Border, see getCellBox()
     * @param string $align Horizontal alignment: L, C, R or J
     * @param bool $fill Whether the background is painted in the fill colour
     * @param int $ln Where the cursor goes afterwards: 0 to the right, 1 to the start of the next line, 2 below
     * @param float|string $x Horizontal position in mm, an empty string for the cursor position
     * @param float|string $y Vertical position in mm, an empty string for the cursor position
     * @param bool $reseth Not used
     * @param int $stretch Not used
     * @param bool $ishtml Whether the text is HTML
     * @param bool $autopadding Not used
     * @param float $maxh Maximum height in mm, 0 for no limit
     * @param string $valign Vertical alignment of the text: T, M or B
     * @param bool $fitcell Whether the font size is reduced until the text fits into the maximum height
     * @return void
     */
    public function MultiCell($width, $height, $text, $border = 0, $align = 'J', $fill = false, $ln = 1, $x = '', $y = '', $reseth = true, $stretch = 0, $ishtml = false, $autopadding = true, $maxh = 0, $valign = 'T', $fitcell = false)
    {
        if ($ishtml) {
            $this->writeHTMLCell($width, $height, $x, $y, $text, $border, $ln, $fill, $reseth, $align, $autopadding);
            return;
        }
        if ($x !== '' && $x !== null) {
            $this->SetX($x);
        }
        if ($y !== '' && $y !== null) {
            $this->SetY($y, false);
        }
        $width = (float) $width;
        $height = (float) $height;
        $maxh = (float) $maxh;
        if ($width <= 0) {
            $width = $this->pageWidth - $this->rightMargin - $this->x;
        }
        $text = (string) $text;
        $posX = $this->x + $this->cellMargins['L'];

        if ($maxh > 0) {
            // A cell of a fixed height: the text is aligned in it, and made smaller if it has to fit
            $cellHeight = max($height, $maxh);
            $this->checkPageBreak($cellHeight);
            $posY = $this->y + $this->cellMargins['T'];
            $this->addGraphics($this->getCellBox($posX, $posY, $width, $cellHeight, $border, $fill));
            list($content) = $this->getTextBox($text, $posX, $posY, $width, $cellHeight, $align, $this->getEngineVAlign($valign), $fitcell);
            $this->getEngine()->page->addContent($content);
            $this->moveCursorAfterCell($ln, $posX, $posY, $width, $cellHeight);
            return;
        }

        $cellHeight = max($height, $this->getStringHeight($width, $text));
        $pageHeight = $this->getPageBreakTrigger() - $this->topMargin;
        if ($cellHeight > $pageHeight && $this->autoPageBreak && $this->AcceptPageBreak()) {
            // Longer than a page: the engine breaks the text over the pages
            $this->writeLongText($text, $posX, $width, $align);
            if ($ln == 1) {
                $this->x = $this->leftMargin;
            }
            return;
        }
        $this->checkPageBreak($cellHeight);
        $posY = $this->y + $this->cellMargins['T'];
        $this->addGraphics($this->getCellBox($posX, $posY, $width, $cellHeight, $border, $fill));
        list($content) = $this->getTextBox($text, $posX, $posY, $width, 0, $align, 'T');
        $this->getEngine()->page->addContent($content);
        $this->moveCursorAfterCell($ln, $posX, $posY, $width, $cellHeight);
    }

    /**
     * Prints text which is longer than a page. The engine starts new pages as needed.
     *
     * @param string $text The text
     * @param float $x Horizontal position in mm
     * @param float $width Width in mm
     * @param string $align Horizontal alignment: L, C, R or J
     * @return void
     */
    protected function writeLongText($text, $x, $width, $align)
    {
        $engine = $this->getEngine();
        $font = $this->useFont();
        $engine->page->addContent($font['out'] . $engine->color->getPdfFillColor($this->textColor));
        $engine->addTextCellXY(
            txt: (string) $text,
            pid: -1,
            posx: (float) $x,
            posy: $this->y,
            width: (float) $width,
            height: 0,
            offset: 0,
            linespace: $this->getLineSpace(),
            valign: 'T',
            halign: $align,
            cell: $this->getEngineCell(),
            drawcell: false
        );
        $box = $engine->getLastBBox();
        $this->y = (float) $box['y'] + (float) $box['h'] + $this->cellPaddings['B'];
        $engine->page->addContent($engine->color->getPdfFillColor('#000000'));
    }

    /**
     * Prints text at the cursor position and moves the cursor to the end of the text.
     *
     * @param float $height Line height in mm, not used: the height comes from the font size
     * @param string $text The text
     * @return void
     */
    public function Write($height, $text)
    {
        $this->MultiCell(0, 0, $text, 0, $this->rtl ? 'R' : 'L', false, 2);
    }

    /**
     * Converts a vertical alignment of this class to the one of tc-lib-pdf.
     *
     * @param string $valign T, M, C or B
     * @return string T, C or B
     */
    protected function getEngineVAlign($valign)
    {
        $valign = strtoupper((string) $valign);
        if ($valign === 'M' || $valign === 'C') {
            return 'C';
        }
        return ($valign === 'B') ? 'B' : 'T';
    }

    /**
     * Moves the cursor after a cell was printed.
     *
     * @param int $ln 0 to the right of the cell, 1 to the start of the next line, 2 below the cell
     * @param float $x Horizontal position of the cell in mm
     * @param float $y Vertical position of the cell in mm
     * @param float $width Width of the cell in mm
     * @param float $height Height of the cell in mm
     * @return void
     */
    protected function moveCursorAfterCell($ln, $x, $y, $width, $height)
    {
        if ($ln == 1) {
            $this->x = $this->leftMargin;
            $this->y = $y + $height + $this->cellMargins['B'];
        } elseif ($ln == 2) {
            $this->x = $x - $this->cellMargins['L'];
            $this->y = $y + $height + $this->cellMargins['B'];
        } else {
            $this->x = $x + $width + $this->cellMargins['R'];
            $this->y = $y - $this->cellMargins['T'];
        }
    }

    // ------------------------------------------------------------------
    // HTML
    // ------------------------------------------------------------------

    /**
     * Prepares HTML for the engine.
     *
     * @param string $html The HTML
     * @return string The HTML with local image files, the line height of plain text and the text direction
     */
    protected function prepareHtml($html)
    {
        $html = $this->localizeImageSources((string) $html);
        // The lines of HTML content get the same height as the lines of plain text
        $attributes = ' style="line-height:' . round($this->cellHeightRatio, 3) . ';"';
        if ($this->rtl) {
            $attributes .= ' dir="rtl"';
        }
        return '<div' . $attributes . '>' . (string) $html . '</div>';
    }

    /**
     * Replaces the URLs of images of this installation with the paths of the image files.
     *
     * The engine does not load images from URLs. It reads local files from the upload, themes
     * and assets directories only, see getReadablePaths(). All other images are left out of the PDF.
     *
     * @param string $html The HTML
     * @return string The HTML with file paths instead of the URLs of this installation
     */
    protected function localizeImageSources($html)
    {
        if (stripos($html, '<img') === false) {
            return $html;
        }
        $rootDir = rtrim((string) Yii::app()->getConfig('rootdir'), '/\\');
        $prefixes = array();
        try {
            // Without a host, for example on the command line, there is no absolute URL: asking for it raises a PHP warning
            if (!empty($_SERVER['HTTP_HOST']) || !empty($_SERVER['SERVER_NAME'])) {
                $prefixes[] = rtrim((string) Yii::app()->getBaseUrl(true), '/') . '/';
            }
            $prefixes[] = rtrim((string) Yii::app()->getBaseUrl(false), '/') . '/';
        } catch (\Throwable $exception) {
            // No web request: only the public URL and root relative URLs can be resolved
        }
        $publicUrl = (string) Yii::app()->getConfig('publicurl');
        if ($publicUrl !== '') {
            array_unshift($prefixes, rtrim($publicUrl, '/') . '/');
        }
        $prefixes = array_unique(array_filter($prefixes, function ($prefix) {
            return $prefix !== '/';
        }));
        $prefixes[] = '/';
        $replaced = preg_replace_callback(
            '/(<img\b[^>]*?\bsrc\s*=\s*)(["\'])(.*?)\2/is',
            function ($matches) use ($rootDir, $prefixes) {
                $source = html_entity_decode(trim($matches[3]), ENT_QUOTES, 'UTF-8');
                if ($source === '' || stripos($source, 'data:') === 0) {
                    return $matches[0];
                }
                foreach ($prefixes as $prefix) {
                    if (strpos($source, $prefix) !== 0) {
                        continue;
                    }
                    $path = (string) parse_url(substr($source, strlen($prefix)), PHP_URL_PATH);
                    $file = realpath($rootDir . DIRECTORY_SEPARATOR . rawurldecode($path));
                    if ($path !== '' && $file !== false && is_file($file)) {
                        return $matches[1] . $matches[2] . htmlspecialchars($file, ENT_QUOTES, 'UTF-8') . $matches[2];
                    }
                }
                return $matches[0];
            },
            $html
        );
        return $replaced ?? $html;
    }

    /**
     * Whether HTML has content to print: text, images or lines.
     *
     * @param string $html The HTML
     * @return bool
     */
    protected function hasHtmlContent($html)
    {
        $html = preg_replace('#<style\b[^>]*>.*?</style>#is', '', (string) $html);
        if (preg_match('#<(img|hr|input|svg)\b#i', (string) $html)) {
            return true;
        }
        $text = html_entity_decode(strip_tags((string) $html), ENT_QUOTES, 'UTF-8');
        return trim(str_replace("\xC2\xA0", ' ', $text)) !== '';
    }

    /**
     * Prints a cell with HTML content.
     *
     * The cell is kept on one page. If it does not fit on the current page it starts
     * on a new page; a cell longer than a page is broken over the pages by the engine.
     *
     * @param float $width Width in mm, 0 for the width up to the right margin
     * @param float $height Minimum height in mm
     * @param float|string $x Horizontal position in mm, an empty string for the cursor position
     * @param float|string $y Vertical position in mm, an empty string for the cursor position
     * @param string $html The HTML
     * @param mixed $border Border, see getCellBox()
     * @param int $ln Where the cursor goes afterwards: 0 to the right, 1 to the start of the next line, 2 below
     * @param bool $fill Whether the background is painted in the fill colour
     * @param bool $reseth Not used
     * @param string $align Horizontal alignment: L, C or R, an empty string for the default
     * @param bool $autopadding Not used
     * @param string $valign Vertical position of content which is lower than the cell: T (top), M (middle) or B (bottom)
     * @return void
     */
    public function writeHTMLCell($width, $height, $x, $y, $html = '', $border = 0, $ln = 0, $fill = false, $reseth = true, $align = '', $autopadding = true, $valign = 'T')
    {
        if ($x !== '' && $x !== null) {
            $this->SetX($x);
        }
        if ($y !== '' && $y !== null) {
            $this->SetY($y, false);
        }
        $width = (float) $width;
        $height = (float) $height;
        if ($width <= 0) {
            $width = $this->pageWidth - $this->rightMargin - $this->x;
        }
        $posX = $this->x + $this->cellMargins['L'];
        $html = (string) $html;

        if (!$this->hasHtmlContent($html)) {
            // Nothing to print: only the background and the border of the cell
            $this->checkPageBreak($height);
            $posY = $this->y + $this->cellMargins['T'];
            $this->addGraphics($this->getCellBox($posX, $posY, $width, $height, $border, $fill));
            $this->moveCursorAfterCell($ln, $posX, $posY, $width, $height);
            return;
        }

        $engine = $this->getEngine();
        $align = strtoupper((string) $align);
        if (in_array($align, array('L', 'C', 'R', 'J'))) {
            $alignments = array('L' => 'left', 'C' => 'center', 'R' => 'right', 'J' => 'justify');
            $html = '<div style="text-align:' . $alignments[$align] . '">' . $html . '</div>';
        }
        $html = $this->prepareHtml($html);
        $cell = $this->getEngineCell();
        $font = $this->useFont();
        $fontSelection = $font['out'] . $engine->color->getPdfFillColor($this->textColor);

        // Measure the content. It must not leave tags or links in the document: the cell may move to a new page.
        $contentHeight = $engine->measureHtmlCellHeight($html, $posX, $this->y + $this->cellMargins['T'], $width, $cell);
        $cellHeight = max($height, $contentHeight);

        $pageHeight = $this->getPageBreakTrigger() - $this->topMargin;
        if ($cellHeight > $pageHeight && $this->autoPageBreak && $this->AcceptPageBreak()) {
            // Longer than a page: the engine breaks the content over the pages
            $engine->page->addContent($fontSelection);
            $engine->addHTMLCell($html, $posX, $this->y + $this->cellMargins['T'], $width, 0, $cell);
            $end = $engine->getLastHTMLCellEnd();
            $this->y = (float) $end['y'] + $this->cellMargins['B'];
            if ($ln == 1) {
                $this->x = $this->leftMargin;
            }
            return;
        }
        $this->checkPageBreak($cellHeight);
        $posY = $this->y + $this->cellMargins['T'];
        $this->addGraphics($this->getCellBox($posX, $posY, $width, $cellHeight, $border, $fill));
        $contentY = $posY;
        $valign = $this->getEngineVAlign($valign);
        if ($valign === 'C') {
            $contentY += max(0.0, ($cellHeight - $contentHeight) / 2);
        } elseif ($valign === 'B') {
            $contentY += max(0.0, $cellHeight - $contentHeight);
        }
        $engine->page->addContent($fontSelection . $engine->getHTMLCell($html, $posX, $contentY, $width, 0, $cell));
        $this->moveCursorAfterCell($ln, $posX, $posY, $width, $cellHeight);
    }

    /**
     * Prints HTML over the full width of the page. The engine starts new pages as needed.
     *
     * @param string $html The HTML
     * @param bool $ln Whether the cursor moves to the start of the next line afterwards
     * @param bool $fill Not used
     * @param bool $reseth Not used
     * @param bool $cell Whether the cell paddings are applied
     * @param string $align Horizontal alignment: L, C or R, an empty string for the default
     * @return void
     */
    public function writeHTML($html, $ln = true, $fill = false, $reseth = false, $cell = false, $align = '')
    {
        $engine = $this->getEngine();
        $html = (string) $html;
        $align = strtoupper((string) $align);
        if (in_array($align, array('L', 'C', 'R', 'J'))) {
            $alignments = array('L' => 'left', 'C' => 'center', 'R' => 'right', 'J' => 'justify');
            $html = '<div style="text-align:' . $alignments[$align] . '">' . $html . '</div>';
        }
        $html = $this->prepareHtml($html);
        $font = $this->useFont();
        $engine->page->addContent($font['out'] . $engine->color->getPdfFillColor($this->textColor));
        $engine->addHTMLCell(
            $html,
            $this->leftMargin,
            $this->y,
            $this->pageWidth - $this->leftMargin - $this->rightMargin,
            0,
            $cell ? $this->getEngineCell() : null
        );
        $end = $engine->getLastHTMLCellEnd();
        $this->y = (float) $end['y'];
        $this->x = $this->leftMargin;
    }

    /**
     * Prints a complete HTML page, as the print answers page of a survey theme.
     *
     * Only the body of the page is printed. The style sheets of the page are made for browsers,
     * so they are dropped: the PDF gets the styles of getHtmlPageStyle(). Style attributes are kept.
     *
     * @param string $html The HTML page
     * @return void
     */
    public function writeHtmlPage($html)
    {
        $html = $this->getHtmlPageBody((string) $html);
        $this->writeHTML($this->getHtmlPageStyle() . $html, true, false, false, false, '');
    }

    /**
     * Returns the part of an HTML page which is printed in the PDF.
     *
     * The body is taken, without comments and without the elements a PDF can not show: style sheets,
     * scripts, forms and their controls. The elements are searched as plain text: a regular expression
     * over a whole element fails on a big page (PCRE limits), which would leave an empty PDF.
     *
     * @param string $html The HTML page
     * @return string The HTML to print
     */
    protected function getHtmlPageBody($html)
    {
        $html = (string) $html;
        if (preg_match('#<body\b[^>]*>#i', $html, $matches, PREG_OFFSET_CAPTURE)) {
            $start = $matches[0][1] + strlen($matches[0][0]);
            $end = strripos($html, '</body');
            $html = ($end !== false && $end >= $start) ? substr($html, $start, $end - $start) : substr($html, $start);
        }
        // Comments first: they may contain tags
        $html = $this->removeHtmlParts($html, '<!--', '-->');
        foreach (array('style', 'script', 'noscript', 'head', 'title', 'form', 'button', 'select', 'textarea', 'svg') as $tag) {
            $html = $this->removeHtmlElements($html, $tag);
        }
        return preg_replace('#<(link|meta|input)\b[^>]*>#i', '', $html) ?? $html;
    }

    /**
     * Removes all parts of a text between a start and an end mark, with the marks.
     *
     * @param string $html The text
     * @param string $startMark Start of a part, for example the start of a comment
     * @param string $endMark End of a part. A part without an end goes to the end of the text.
     * @return string The text without the parts
     */
    protected function removeHtmlParts($html, $startMark, $endMark)
    {
        $result = '';
        $offset = 0;
        while (($start = strpos($html, $startMark, $offset)) !== false) {
            $result .= substr($html, $offset, $start - $offset);
            $end = strpos($html, $endMark, $start + strlen($startMark));
            if ($end === false) {
                return $result;
            }
            $offset = $end + strlen($endMark);
        }
        return $result . substr($html, $offset);
    }

    /**
     * Removes all elements of one tag name from HTML, with their content.
     *
     * @param string $html The HTML
     * @param string $tag Tag name, for example "script"
     * @return string The HTML without the elements. An element without an end tag goes to the end of the HTML.
     */
    protected function removeHtmlElements($html, $tag)
    {
        $result = '';
        $offset = 0;
        $pattern = '#<' . preg_quote($tag, '#') . '(?=[\s>/])[^>]*>#i';
        while (preg_match($pattern, $html, $matches, PREG_OFFSET_CAPTURE, $offset) === 1) {
            $start = $matches[0][1];
            $result .= substr($html, $offset, $start - $offset);
            $end = stripos($html, '</' . $tag, $start + strlen($matches[0][0]));
            if ($end === false) {
                return $result;
            }
            $close = strpos($html, '>', $end);
            if ($close === false) {
                return $result;
            }
            $offset = $close + 1;
        }
        return $result . substr($html, $offset);
    }

    /**
     * Returns the styles of the HTML pages printed with writeHtmlPage().
     *
     * @return string A style element
     */
    protected function getHtmlPageStyle()
    {
        $size = $this->fontSizePt;
        return '<style>'
            . 'h1 {font-size:' . round($size * 1.5, 1) . 'pt; font-weight:bold; margin-top:0; margin-bottom:4mm;}'
            . 'h2 {font-size:' . round($size * 1.3, 1) . 'pt; font-weight:bold; margin-top:4mm; margin-bottom:2mm;}'
            . 'h3 {font-size:' . round($size * 1.15, 1) . 'pt; font-weight:bold; margin-top:3mm; margin-bottom:1mm;}'
            . 'small {font-size:' . round($size * 0.8, 1) . 'pt;}'
            . 'div.question-container-printanswers {margin-top:4mm;}'
            . 'th {font-weight:bold; text-align:left;}'
            . 'td, th {padding:0.5mm 1mm;}'
            . '</style>';
    }

    // ------------------------------------------------------------------
    // Images, barcodes and bookmarks
    // ------------------------------------------------------------------

    /**
     * Prints an image.
     *
     * With automatic page breaks an image which is higher than a page is made smaller, and an image
     * which does not fit on the rest of the page is printed at the top of a new page.
     *
     * @param string $file File name of the image, or "@" followed by the image data
     * @param float|string $x Horizontal position in mm, an empty string for the cursor position
     * @param float|string $y Vertical position in mm, an empty string for the cursor position
     * @param float $width Width in mm, 0 to calculate it from the height
     * @param float $height Height in mm, 0 to calculate it from the width
     * @param string $type Not used
     * @param string $link Not used
     * @param string $align Not used
     * @param bool $resize Not used
     * @param int $dpi Not used
     * @param string $palign Position on the page: L at the left margin, C centred, R at the right margin, an empty string for $x
     * @param bool $ismask Not used
     * @param mixed $imgmask Not used
     * @param mixed $border Not used
     * @param mixed $fitbox Not used
     * @param bool $hidden Not used
     * @param bool $fitonpage Not used
     * @param bool $alt Not used
     * @param array $altimgs Not used
     * @param string $description Text alternative of the image for screen readers. Without it the image is an artifact.
     * @return void
     */
    public function Image($file, $x = '', $y = '', $width = 0, $height = 0, $type = '', $link = '', $align = '', $resize = false, $dpi = 300, $palign = '', $ismask = false, $imgmask = false, $border = 0, $fitbox = false, $hidden = false, $fitonpage = false, $alt = false, $altimgs = array(), $description = '')
    {
        $file = (string) $file;
        if ($file === '') {
            return;
        }
        if ($file[0] !== '@') {
            if (!is_readable($file)) {
                return;
            }
            $file = '@' . file_get_contents($file);
        }
        $size = @getimagesizefromstring(substr($file, 1));
        if (empty($size[0]) || empty($size[1])) {
            return;
        }
        $width = (float) $width;
        $height = (float) $height;
        if ($width <= 0 && $height <= 0) {
            // 72 dpi, as the image scale of 1
            $width = $size[0] / 72 * 25.4;
        }
        if ($width <= 0) {
            $width = $height * $size[0] / $size[1];
        }
        if ($height <= 0) {
            $height = $width * $size[1] / $size[0];
        }
        if ($this->autoPageBreak) {
            $printableHeight = $this->getPageBreakTrigger() - $this->topMargin;
            if ($printableHeight > 0 && $height > $printableHeight) {
                $width = $width * $printableHeight / $height;
                $height = $printableHeight;
            }
        }
        $posX = ($x === '' || $x === null) ? $this->x : (float) $x;
        $posY = ($y === '' || $y === null) ? $this->y : (float) $y;
        if ($this->checkPageBreak($height, $posY)) {
            $posY = $this->y;
        }
        $palign = strtoupper((string) $palign);
        if ($palign === 'C') {
            $posX = ($this->pageWidth - $width) / 2;
        } elseif ($palign === 'R') {
            $posX = $this->pageWidth - $this->rightMargin - $width;
        } elseif ($palign === 'L') {
            $posX = $this->leftMargin;
        }

        $engine = $this->getEngine();
        $imageId = $engine->image->add($file);
        $content = $engine->image->getSetImage($imageId, $posX, $posY, $width, $height, $this->pageHeight);
        $pageId = $engine->page->getPageId();
        if ((string) $description !== '' && $engine->isTagged()) {
            // The box of the figure is in points, measured from the bottom left corner of the page
            $engine->addTaggedFigureContent(
                $content,
                $pageId,
                (string) $description,
                array(
                    $engine->toPoints($posX),
                    $engine->toPoints($this->pageHeight - $posY - $height),
                    $engine->toPoints($posX + $width),
                    $engine->toPoints($this->pageHeight - $posY),
                )
            );
        } else {
            $engine->addArtifactContent($content, $pageId);
        }
        $this->y = $posY + $height;
    }

    /**
     * Prints a linear barcode.
     *
     * @param string $code The value of the barcode
     * @param string $type Type of the barcode, for example I25, CODABAR or C128
     * @param float|string $x Horizontal position in mm, an empty string for the cursor position
     * @param float|string $y Vertical position in mm, an empty string for the cursor position
     * @param float $width Width of the area in mm
     * @param float $height Height in mm
     * @param float|string $xres Width of the smallest bar in mm, an empty string for 0.4 mm
     * @param array $style align (L, C or R: position in the area), stretch (fill the width of the area) and bgcolor
     * @param string $align Where the cursor goes afterwards: N to the start of the next line, B to the bottom right of the area
     * @return void
     */
    public function write1DBarcode($code, $type, $x = '', $y = '', $width = 0, $height = 0, $xres = '', $style = array(), $align = '')
    {
        $posX = ($x === '' || $x === null) ? $this->x : (float) $x;
        $posY = ($y === '' || $y === null) ? $this->y : (float) $y;
        $width = (float) $width;
        $height = (float) $height;
        $engine = $this->getEngine();
        $barcode = $engine->barcode->getBarcodeObj((string) $type, (string) $code, -1, -1, 'black', array(0, 0, 0, 0));
        $data = $barcode->getArray();
        $columns = max(1, (int) $data['ncols']);
        $moduleWidth = ($xres === '' || $xres === null || $xres <= 0) ? 0.4 : (float) $xres;
        $barcodeWidth = $columns * $moduleWidth;
        if (!empty($style['stretch']) || $barcodeWidth > $width) {
            $barcodeWidth = $width;
            $moduleWidth = $width / $columns;
        }
        $position = strtoupper((string) ($style['align'] ?? ''));
        if ($position === 'R') {
            $startX = $posX + $width - $barcodeWidth;
        } elseif ($position === 'L') {
            $startX = $posX;
        } else {
            $startX = $posX + (($width - $barcodeWidth) / 2);
        }

        $out = '';
        if (!empty($style['bgcolor']) && is_array($style['bgcolor'])) {
            $background = $this->getGraphStyle($this->getColorString($style['bgcolor']));
            $background['lineWidth'] = 0;
            $out .= $engine->graph->getBasicRect($posX, $posY, $width, $height, 'f', $background);
        }
        $bars = $this->getGraphStyle('#000000');
        $bars['lineWidth'] = 0;
        $out .= $engine->graph->getStyleCmd($bars);
        foreach ($barcode->getBarsArrayXYWH() as $bar) {
            $out .= $engine->graph->getBasicRect(
                $startX + ((float) $bar[0] * $moduleWidth),
                $posY,
                (float) $bar[2] * $moduleWidth,
                $height,
                'f'
            );
        }
        $this->addGraphics($out);

        if (strtoupper((string) $align) === 'N') {
            $this->x = $this->leftMargin;
            $this->y = $posY + $height;
        } else {
            $this->x = $posX + $width;
            $this->y = $posY + $height;
        }
    }

    /**
     * Adds a bookmark for the current position.
     *
     * @param string $text Title of the bookmark
     * @param int $level Level of the bookmark, 0 for the top level
     * @param float $y Vertical position in mm, -1 for the cursor position
     * @return void
     */
    public function Bookmark($text, $level = 0, $y = -1)
    {
        $this->getEngine()->setBookmark(
            (string) $text,
            '',
            (int) $level,
            -1,
            0,
            ($y == -1) ? $this->y : (float) $y
        );
    }

    // ------------------------------------------------------------------
    // Output
    // ------------------------------------------------------------------

    /**
     * Returns the PDF document.
     *
     * @param string $name File name of the document. It is the title of a document without title.
     * @return string
     */
    public function getPdfString($name = '')
    {
        if ($this->getNumPages() == 0) {
            $this->AddPage();
        }
        if ($this->documentInfo['title'] === '') {
            // A tagged PDF needs a title
            $title = pathinfo((string) $name, PATHINFO_FILENAME);
            $this->SetTitle($title !== '' ? $title : (string) Yii::app()->getConfig('sitename'));
        }
        return $this->getEngine()->getOutPDFString();
    }

    /**
     * Sends the PDF to the browser, saves it or returns it.
     *
     * @param string $name File name
     * @param string $dest I: show in the browser, D: download, F: save to the file $name, S: return the document
     * @return string The document for S, an empty string otherwise
     */
    public function Output($name = 'doc.pdf', $dest = 'I')
    {
        $dest = strtoupper((string) $dest);
        $document = $this->getPdfString($name);
        switch ($dest) {
            case 'S':
                return $document;
            case 'F':
                file_put_contents($name, $document);
                return '';
            case 'D':
                $this->sendDocument($name, $document, true);
                return '';
            default:
                $this->sendDocument($name, $document, false);
                return '';
        }
    }

    /**
     * Output PDF to the browser to download, with cache control set to no-store.
     *
     * @param string $name Filename to output
     * @return void
     */
    public function write_out($name)
    {
        $this->sendDocument($name, $this->getPdfString($name), true);
    }

    /**
     * Sends the PDF to the browser. Sensitive data: the document must not be stored in a cache.
     *
     * @param string $name File name
     * @param string $document The PDF document
     * @param bool $download Whether the browser downloads the document instead of showing it
     * @return void
     * @throws \RuntimeException if output was sent already
     */
    protected function sendDocument($name, $document, $download)
    {
        if (ob_get_contents() || headers_sent()) {
            throw new \RuntimeException('Some data has already been output, can\'t send PDF file');
        }
        $name = basename((string) $name);
        header('Cache-Control: no-store, no-cache, private, must-revalidate, post-check=0, pre-check=0, max-age=1');
        header('Pragma: no-cache');
        header('Expires: Sat, 26 Jul 1997 05:00:00 GMT'); // Date in the past
        header('Last-Modified: ' . gmdate('D, d M Y H:i:s') . ' GMT');
        header('Content-Type: application/pdf');
        if ($download) {
            header('Content-Description: File Transfer');
            header('Content-Disposition: attachment; filename="' . rawurlencode($name) . '"; '
                . 'filename*=UTF-8\'\'' . rawurlencode($name));
            header('Content-Transfer-Encoding: binary');
        } else {
            header('Content-Disposition: inline; filename="' . rawurlencode($name) . '"; '
                . 'filename*=UTF-8\'\'' . rawurlencode($name));
        }
        header('Content-Length: ' . strlen($document));
        echo $document;
    }

    // ------------------------------------------------------------------
    // Content of the LimeSurvey exports
    // ------------------------------------------------------------------

    /**
     * Removes HTML tags and decodes HTML entities.
     *
     * @param string $text The text
     * @return string
     */
    public function delete_html($text)
    {
        $text = html_entity_decode((string) $text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, 'UTF-8');
        $text = str_replace("\t", ' ', $text);
        return strip_tags($text);
    }

    /**
     * Returns text as HTML, without tags and with special characters escaped.
     *
     * @param string $text Text which may contain HTML
     * @return string
     */
    protected function getPlainHtml($text)
    {
        return nl2br(htmlspecialchars(trim((string) $this->delete_html($text)), ENT_QUOTES, 'UTF-8'));
    }

    /**
     * Prints HTML over the full width of the page at the cursor position.
     *
     * @param string $html The HTML
     * @return void
     */
    protected function writeHtmlBlock($html)
    {
        $this->x = $this->leftMargin;
        $this->writeHTMLCell(0, 0, '', '', $html, 0, 1, false, true, '');
    }

    /**
     * Prints a line of text.
     *
     * @param string $text The text
     * @param string $format Font style
     * @deprecated
     * @return void
     */
    public function intopdf($text, $format = '')
    {
        $text = $this->delete_html($text);
        $oldformat = $this->fontStyle;
        $this->SetFont('', $format, $this->fontSizePt);
        $this->Write(5, $text);
        $this->Ln(5);
        $this->SetFont('', $oldformat, $this->fontSizePt);
    }

    /**
     * Writes a big title in the page + description
     *
     * @param string $title The title
     * @param string $description Text printed below the title
     * @return void
     */
    public function titleintopdf($title, $description = '')
    {
        if (empty($title)) {
            return;
        }
        $titleSize = $this->fontSizePt + 4;
        $descriptionSize = $this->fontSizePt + 2;
        $this->Line(5, $this->y, ($this->pageWidth - 5), $this->y);
        $this->Ln(3);
        $html = '<h2 style="text-align:center;font-weight:normal;font-size:' . $titleSize . 'pt;margin:0;">'
            . $this->getPlainHtml($title) . '</h2>';
        $this->writeHtmlBlock($html);
        if (!empty($description)) {
            $this->Ln(4);
            $html = '<p style="text-align:center;font-size:' . $descriptionSize . 'pt;margin:0;">'
                . $this->getPlainHtml($description) . '</p>';
            $this->writeHtmlBlock($html);
            $this->Ln(2);
        } else {
            $this->Ln(4);
        }
        $this->Line(5, $this->y, ($this->pageWidth - 5), $this->y);
        $this->Ln(5);
    }

    /**
     * Returns the HTML of a table.
     *
     * @param array $head Rows of the table head: array(0 => array("th", "th", "th"))
     * @param array $rows Rows of the table: array(0 => array("td", "td", "td"), 1 => array("td", "td", "td"))
     * @param float[] $widths Widths of the columns in mm
     * @param bool $striped Whether every second row gets a light gray background
     * @param bool $bold Whether the text of the table is bold
     * @return string
     */
    protected function getTableHtml($head, $rows, $widths, $striped, $bold = false)
    {
        $padding = 'padding:0.6mm 1mm;';
        $columns = count($widths);
        $html = '<table cellspacing="0" cellpadding="0" style="border-collapse:collapse;">';
        if (!empty($head)) {
            $html .= '<thead>';
            foreach ($head as $row) {
                $html .= '<tr style="background-color:#dcdcdc;">';
                $row = array_values((array) $row);
                for ($column = 0; $column < $columns; $column++) {
                    $html .= '<th style="width:' . round($widths[$column], 2) . 'mm;text-align:left;font-weight:bold;' . $padding . '">'
                        . $this->getPlainHtml($row[$column] ?? '') . '</th>';
                }
                $html .= '</tr>';
            }
            $html .= '</thead>';
        }
        $html .= '<tbody>';
        $rowNumber = 0;
        foreach ($rows as $row) {
            $background = ($striped && $rowNumber % 2 === 1) ? ' style="background-color:#f0f0f0;"' : '';
            $html .= '<tr' . $background . '>';
            $row = array_values((array) $row);
            for ($column = 0; $column < $columns; $column++) {
                $html .= '<td style="width:' . round($widths[$column], 2) . 'mm;' . ($bold ? 'font-weight:bold;' : '') . $padding . '">'
                    . $this->getPlainHtml($row[$column] ?? '') . '</td>';
            }
            $html .= '</tr>';
            $rowNumber++;
        }
        $html .= '</tbody></table>';
        return $html;
    }

    /**
     * Prints a table at the cursor position.
     *
     * @param array $head Rows of the table head
     * @param array $rows Rows of the table
     * @param float[] $widths Widths of the columns in mm
     * @param bool $striped Whether every second row gets a light gray background
     * @param bool $bold Whether the text of the table is bold
     * @return void
     */
    protected function writeTable($head, $rows, $widths, $striped, $bold = false)
    {
        if (empty($widths) || (empty($head) && empty($rows))) {
            return;
        }
        $this->x = $this->leftMargin;
        // A table can be longer than a page: the engine breaks it between the rows and repeats the head
        $this->checkPageBreak($this->getLineHeight() * 3);
        $this->writeHTML($this->getTableHtml($head, $rows, $widths, $striped, $bold), true, false, false, false, '');
        $this->Ln(5);
    }

    /**
     * Creates a Table with equal cell width and Bold text. Used as Head for equalTable()
     *
     * @param array $array Rows of the table
     * @return void
     */
    public function tablehead($array)
    {
        $width = $this->getEqualWidth($array);
        if (empty($width)) {
            return;
        }
        $this->writeTable(array(), $array, array_fill(0, $this->getColumnCount($array), $width), false, true);
    }

    /**
     * Creates a Table with equal cell width.
     *
     * @param array $array Table array( 0=> array("td", "td", "td"),
     *                                  1=> array("td", "td", "td"))
     * @param integer $modulo Fills each second row with a light-grey for better visibility. Default is on turn off with 0
     * @return void
     */
    public function equalTable($array, $modulo = 1)
    {
        $width = $this->getEqualWidth($array);
        if (empty($width)) {
            return;
        }
        $this->writeTable(array(), $array, array_fill(0, $this->getColumnCount($array), $width), (bool) $modulo);
    }

    /**
     * Creates a table using the full width of page
     *
     * @param array $array Table array( 0=> array("td", "td", "td"),
     *                                  1=> array("td", "td", "td"))
     * @param integer $modulo Fills each second row with a light-grey for better visibility. Default is on, turn off with 0
     * @return void
     */
    public function tableintopdf($array, $modulo = 1)
    {
        $this->writeTable(array(), $array, $this->getFullWidth($array), (bool) $modulo);
    }

    /**
     * Creates a table with a bold head using the full width of page
     *
     * @param array $head Head array( 0=> array("th", "th", "th"))
     * @param array $table Table array( 0=> array("td", "td", "td"),
     *                                  1=> array("td", "td", "td"))
     * @param integer $modulo Fills each second row with a light-grey for better visibility. Default is on, turn off with 0
     * @return void
     */
    public function headTable($head, $table, $modulo = 1)
    {
        $array = array_merge(array_values((array) $head), array_values((array) $table));
        $this->writeTable($head, $table, $this->getFullWidth($array), (bool) $modulo);
    }

    /**
     * Returns the number of columns of a table.
     *
     * @param array $array Rows of the table
     * @return int
     */
    protected function getColumnCount($array)
    {
        $count = 0;
        foreach ($array as $row) {
            $count = max($count, count((array) $row));
        }
        return $count;
    }

    /**
     * Returns the width the text of every column of a table needs.
     *
     * @param array $array Rows of the table
     * @return float[] Widths in mm
     */
    public function getminwidth($array)
    {
        $width = array();
        foreach ($array as $row) {
            foreach (array_values((array) $row) as $column => $text) {
                $stringWidth = $this->GetStringWidth((string) $this->delete_html($text));
                if ($stringWidth != 0 && $stringWidth < 8) {
                    $stringWidth = $stringWidth * 3;
                }
                if (!isset($width[$column]) || $stringWidth > $width[$column]) {
                    $width[$column] = $stringWidth;
                }
            }
        }
        ksort($width);
        return $width;
    }

    /**
     * Returns the number of characters of the longest text of every column of a table.
     *
     * @param array $array Rows of the table
     * @return int[]
     */
    public function getmaxwidth($array)
    {
        $width = array();
        foreach ($array as $row) {
            foreach (array_values((array) $row) as $column => $text) {
                $width[$column] = max($width[$column] ?? 0, strlen((string) $this->delete_html($text)));
            }
        }
        return $width;
    }

    /**
     * Returns the width of the page between the left and the right margin.
     *
     * @return float Width in mm
     */
    protected function getContentWidth()
    {
        return $this->pageWidth - $this->leftMargin - $this->rightMargin;
    }

    /**
     * Gets the width for columns in a table based on their Stringlength and the width of the page...
     *
     * @param array $array Rows of the table
     * @return float[] Widths of the columns in mm
     */
    public function getFullWidth($array)
    {
        $width = $this->getminwidth($array);
        $sum = array_sum($width);
        $fullWidth = $this->getContentWidth();
        if ($sum <= 0) {
            $columns = max(1, count($width));
            return array_fill(0, $columns, $fullWidth / $columns);
        }
        // A very long text must not leave the other columns without space
        $minimum = min(25, $fullWidth / count($width));
        $widths = array();
        foreach ($width as $column => $columnWidth) {
            $widths[$column] = max($minimum, $columnWidth / $sum * $fullWidth);
        }
        $factor = $fullWidth / array_sum($widths);
        foreach ($widths as $column => $columnWidth) {
            $widths[$column] = $columnWidth * $factor;
        }
        return $widths;
    }

    /**
     * Gets the width for each column in tables, based on pagewidth and count of columns.
     * Good for static tables with equal value String-length
     *
     * @param array $array Rows of the table
     * @return float|false Width of a column in mm, false for a table without columns
     */
    public function getEqualWidth($array)
    {
        $count = $this->getColumnCount($array);
        if ($count == 0) {
            return false;
        }
        return $this->getContentWidth() / $count;
    }

    /**
     * Create Answer PDF document, set metadata and set title
     *
     * @param array $aSurveyInfo - Survey Information (preventing from passing to methods every time)
     * @param array $aPdfLanguageSettings - Pdf language settings
     * @param string $sSiteName - LimeSurvey site name (header and metadata)
     * @param string $sSurveyName - Survey name (header, metadata and title),
     * @param string $sDefaultHeaderString - Header string
     * @return void
     */
    public function initAnswerPDF($aSurveyInfo, $aPdfLanguageSettings, $sSiteName, $sSurveyName, $sDefaultHeaderString = '')
    {
        if (empty($sDefaultHeaderString)) {
            $sDefaultHeaderString = $sSurveyName;
        }

        $this->answerSurveyInfo = $aSurveyInfo;
        $this->SetAuthor($sSiteName);
        $this->SetTitle($sSurveyName);
        $this->SetSubject($sSurveyName);
        $this->SetKeywords($sSurveyName);

        $this->setLanguageArray($aPdfLanguageSettings['lg']);
        $this->SetFont($aPdfLanguageSettings['pdffont']);
        $this->baseAnswerFontSize = (float) $aPdfLanguageSettings['pdffontsize'];
        $this->answerCellHeight = ceil($this->baseAnswerFontSize / 2);
        $this->setHeaderFont(array($aPdfLanguageSettings['pdffont'], '', $this->headerFont[2]));
        $this->setFooterFont(array($aPdfLanguageSettings['pdffont'], '', $this->footerFont[2]));

        $this->addHeader($aPdfLanguageSettings, $sSiteName, $sDefaultHeaderString);
        $this->AddPage();
        $this->SetFillColor(220, 220, 220);

        $this->addTitle($sSurveyName);
    }

    /**
     * Returns HTML content cleaned for the PDF.
     *
     * @param string $html The HTML
     * @return string
     */
    protected function getPurifiedHtml($html)
    {
        $purifier = new CHtmlPurifier();
        return html_entity_decode((string) stripJavaScript($purifier->purify($html)), ENT_COMPAT);
    }

    /**
     * Add title to pdf
     *
     * @param string $sTitle - Title
     * @param string $sSubtitle - Subtitle
     * @return void
     */
    public function addTitle($sTitle, $sSubtitle = "")
    {
        if (Yii::app()->getConfig('pdfshowsurveytitle') != 'Y' || empty($sTitle)) {
            return;
        }
        $this->Ln(1);
        $html = '<h1 style="text-align:center;font-weight:normal;font-size:' . ($this->baseAnswerFontSize + 6) . 'pt;margin:0;">'
            . $this->getPurifiedHtml($sTitle) . '</h1>';
        $this->writeHtmlBlock($html);
        if (!empty($sSubtitle)) {
            $this->Ln(1);
            $html = '<p style="text-align:center;font-size:' . ($this->baseAnswerFontSize + 2) . 'pt;margin:0;">'
                . $this->getPurifiedHtml($sSubtitle) . '</p>';
            $this->writeHtmlBlock($html);
        }
        $this->Ln(6);
        $this->SetFontSize($this->baseAnswerFontSize);
    }

    /**
     * Add header to pdf
     *
     * @param array $aPdfLanguageSettings - Pdf language settings
     * @param string $sSiteName - LimeSurvey site name (header and metadata)
     * @param string $sDefaultHeaderString - Header string
     * @return void
     */
    public function addHeader($aPdfLanguageSettings, $sSiteName, $sDefaultHeaderString)
    {
        if (!empty($this->answerSurveyInfo['sid'])) {
            $oTemplate = Template::getInstance(null, $this->answerSurveyInfo['sid']);
        } else {
            $oTemplate = Template::getLastInstance();
        }

        $sLogoFileName = $oTemplate->filesPath . Yii::app()->getConfig('pdflogofile');
        if (!file_exists($sLogoFileName)) {
            $sLogoFileName = '';
        }

        if (Yii::app()->getConfig('pdfshowheader') == 'Y') {
            $sHeaderTitle = Yii::app()->getConfig('pdfheadertitle');
            if ($sHeaderTitle == '') {
                $sHeaderTitle = $sSiteName;
            }
            $sHeaderString = Yii::app()->getConfig('pdfheaderstring');
            if ($sHeaderString == '') {
                $sHeaderString = $sDefaultHeaderString;
            }

            $this->SetHeaderData($sLogoFileName, Yii::app()->getConfig('pdflogowidth'), $sHeaderTitle, $sHeaderString);
            $this->setHeaderFont(array($aPdfLanguageSettings['pdffont'], '', $this->baseAnswerFontSize - 2));
            $this->setFooterFont(array($aPdfLanguageSettings['pdffont'], '', $this->baseAnswerFontSize - 2));
        }
    }

    /**
     * Add GID text to PDF
     *
     * @param string $sGroupName - Group name
     * @param string $sGroupDescription - Group description
     * @param bool $bAllowBreakPage - Not used: the group title is kept on one page if it fits on a page
     * @return void
     */
    public function addGidAnswer($sGroupName, $sGroupDescription, $bAllowBreakPage = false)
    {
        $sData = array('thissurvey' => $this->answerSurveyInfo);
        $isAnonymized = ($this->answerSurveyInfo['anonymized'] ?? 'N') == "Y";
        $sGroupName = templatereplace($this->getPurifiedHtml($sGroupName), array(), $sData, '', $isAnonymized, null, array(), true);
        $sGroupDescription = templatereplace($this->getPurifiedHtml($sGroupDescription), array(), $sData, '', $isAnonymized, null, array(), true);

        $html = '<h2 style="text-align:center;font-weight:normal;font-size:' . ($this->baseAnswerFontSize + 4) . 'pt;margin:0;">'
            . $sGroupName . '</h2>';
        if ($this->hasHtmlContent($sGroupDescription)) {
            $html .= '<div style="font-size:' . ($this->baseAnswerFontSize + 2) . 'pt;margin-top:2mm;">' . $sGroupDescription . '</div>';
        }
        $this->Ln(6);
        $this->writeHtmlBlock($html);
        $this->Ln(4);
        $this->SetFontSize($this->baseAnswerFontSize);
    }

    /**
     * Add answer to PDF
     *
     * @param string $sQuestion - Question field text array
     * @param string $sResponse - Answer field text array
     * @param boolean $bReplaceExpressions - Try to replace LimeSurvey Expressions. This is false when exporting answers PDF from admin GUI
     *                               because we can not interpret expressions so just purify.
     *                               TODO: Find a universal valid method to interpret expressions
     * @param boolean $bAllowBreakPage - Not used: the question is kept on one page if it fits on a page
     * @return void
     */
    public function addAnswer($sQuestion, $sResponse, $bReplaceExpressions = true, $bAllowBreakPage = false)
    {
        $bQuestionFill = (Yii::app()->getConfig('bPdfQuestionFill') != 0);
        $bQuestionBorder = (Yii::app()->getConfig('bPdfQuestionBorder') != 0);
        $bResponseBorder = (Yii::app()->getConfig('bPdfResponseBorder') != '0');
        $isQuestionBold = (Yii::app()->getConfig('bPdfQuestionBold') == '1');

        $sQuestionHTML = str_replace('-oth-', '', (string) $sQuestion); // Copied from Writer::stripTagsFull. Really necessary?
        $sQuestionHTML = $this->getPurifiedHtml($sQuestionHTML);
        if ($bReplaceExpressions) {
            $sData = array('thissurvey' => $this->answerSurveyInfo);
            $sQuestionHTML = templatereplace($sQuestionHTML, array(), $sData, '', ($this->answerSurveyInfo['anonymized'] ?? 'N') == "Y", null, array(), true);
        }
        $sResponse = flattenText($sResponse, false, true, 'UTF-8', false);

        $this->SetFont('', $isQuestionBold ? 'B' : '', $this->baseAnswerFontSize);
        $this->x = $this->leftMargin;

        // Keep the question and its answer on one page
        $questionWidth = $this->getContentWidth();
        $blockHeight = $this->measureHtmlCell($sQuestionHTML, $questionWidth, $this->answerCellHeight);
        $this->SetFont('', '', $this->baseAnswerFontSize);
        $blockHeight += max($this->answerCellHeight, $this->getStringHeight($questionWidth, $sResponse)) + 2;
        if ($blockHeight <= ($this->getPageBreakTrigger() - $this->topMargin)) {
            $this->checkPageBreak($blockHeight);
        }

        // A single line is lower than the cell: it is centred vertically
        $this->SetFont('', $isQuestionBold ? 'B' : '', $this->baseAnswerFontSize);
        $this->writeHTMLCell(0, $this->answerCellHeight, $this->leftMargin, $this->y, $sQuestionHTML, $bQuestionBorder ? 1 : 0, 1, $bQuestionFill, true, '', true, 'M');
        $this->SetFont('', '', $this->baseAnswerFontSize);
        $fixedHeight = ($this->getStringHeight($questionWidth, $sResponse) < $this->answerCellHeight) ? $this->answerCellHeight : 0;
        $this->MultiCell(0, $this->answerCellHeight, $sResponse, $bResponseBorder ? 1 : 0, '', false, 1, $this->leftMargin, $this->y, true, 0, false, true, $fixedHeight, 'M');
        $this->Ln(2);
    }

    /**
     * Returns the height an HTML cell needs. Nothing is printed.
     *
     * @param string $html The HTML
     * @param float $width Width of the cell in mm
     * @param float $minHeight Minimum height of the cell in mm
     * @return float Height in mm
     */
    protected function measureHtmlCell($html, $width, $minHeight = 0)
    {
        if (!$this->hasHtmlContent($html)) {
            return (float) $minHeight;
        }
        $engine = $this->getEngine();
        $this->useFont();
        $contentHeight = $engine->measureHtmlCellHeight($this->prepareHtml($html), $this->leftMargin, $this->topMargin, (float) $width, $this->getEngineCell());
        return max((float) $minHeight, $contentHeight);
    }

    /**
     * Puts an image in the page, from a local file of this installation only.
     *
     * TCPDF 6 loads URLs and follows HTTP redirects to any host (GHSA-w76r-cf73-c2vx).
     * URLs of this installation are replaced by the path of the file, other images are left out.
     *
     * @param string $file Name of the file, URL or '@' followed by the image data
     * @param float|null $x Abscissa of the upper-left corner
     * @param float|null $y Ordinate of the upper-left corner
     * @param float $w Width of the image in the page, 0 to compute it
     * @param float $h Height of the image in the page, 0 to compute it
     * @param string $type Image format, empty to get it from the file extension
     * @param mixed $link URL or identifier returned by AddLink()
     * @param string $align Alignment of the pointer next to the image insertion
     * @param mixed $resize Whether the image is resized to fit the width and height
     * @param int $dpi Dot-per-inch resolution used on resize
     * @param string $palign Alignment of the image on the current line
     * @param bool $ismask Whether the image is a mask
     * @param mixed $imgmask Image object returned by this function or false
     * @param mixed $border Border around the image
     * @param mixed $fitbox Whether the image is scaled to fit the box
     * @param bool $hidden Whether the image is hidden
     * @param bool $fitonpage Whether the image is resized to not exceed the page dimensions
     * @param bool $alt Whether the image is an alternate image
     * @param array $altimgs Alternate images
     * @return int|false Image index, false when the image is left out or can not be read
     */
    public function Image($file, $x = null, $y = null, $w = 0, $h = 0, $type = '', $link = '', $align = '', $resize = false, $dpi = 300, $palign = '', $ismask = false, $imgmask = false, $border = 0, $fitbox = false, $hidden = false, $fitonpage = false, $alt = false, $altimgs = array())
    {
        $source = $this->getLocalImageSource($file);
        if ($source === null) {
            return false;
        }
        return parent::Image($source, $x, $y, $w, $h, $type, $link, $align, $resize, $dpi, $palign, $ismask, $imgmask, $border, $fitbox, $hidden, $fitonpage, $alt, $altimgs);
    }

    /**
     * Puts an SVG image in the page, from a local file of this installation only.
     *
     * @param string $file Name of the file, URL or '@' followed by the SVG data
     * @param float|null $x Abscissa of the upper-left corner
     * @param float|null $y Ordinate of the upper-left corner
     * @param float $w Width of the image in the page, 0 to compute it
     * @param float $h Height of the image in the page, 0 to compute it
     * @param mixed $link URL or identifier returned by AddLink()
     * @param string $align Alignment of the pointer next to the image insertion
     * @param string $palign Alignment of the image on the current line
     * @param mixed $border Border around the image
     * @param bool $fitonpage Whether the image is resized to not exceed the page dimensions
     * @return mixed Result of TCPDF::ImageSVG(), false when the image is left out
     */
    public function ImageSVG($file, $x = null, $y = null, $w = 0, $h = 0, $link = '', $align = '', $palign = '', $border = 0, $fitonpage = false)
    {
        $source = $this->getLocalImageSource($file);
        if ($source === null) {
            return false;
        }
        return parent::ImageSVG($source, $x, $y, $w, $h, $link, $align, $palign, $border, $fitonpage);
    }

    /**
     * Puts an EPS or AI image in the page, from a local file of this installation only.
     *
     * @param string $file Name of the file, URL or '@' followed by the image data
     * @param float|null $x Abscissa of the upper-left corner
     * @param float|null $y Ordinate of the upper-left corner
     * @param float $w Width of the image in the page, 0 to compute it
     * @param float $h Height of the image in the page, 0 to compute it
     * @param mixed $link URL or identifier returned by AddLink()
     * @param bool $useBoundingBox Whether the bounding box of the image is used
     * @param string $align Alignment of the pointer next to the image insertion
     * @param string $palign Alignment of the image on the current line
     * @param mixed $border Border around the image
     * @param bool $fitonpage Whether the image is resized to not exceed the page dimensions
     * @param bool $fixoutvals Whether values outside the bounding box are fixed
     * @return mixed Result of TCPDF::ImageEps(), false when the image is left out
     */
    public function ImageEps($file, $x = null, $y = null, $w = 0, $h = 0, $link = '', $useBoundingBox = true, $align = '', $palign = '', $border = 0, $fitonpage = false, $fixoutvals = false)
    {
        $source = $this->getLocalImageSource($file);
        if ($source === null) {
            return false;
        }
        return parent::ImageEps($source, $x, $y, $w, $h, $link, $useBoundingBox, $align, $palign, $border, $fitonpage, $fixoutvals);
    }

    /**
     * Whether a file exists, for local files of this installation only.
     *
     * TCPDF calls this before it reads an image; a URL would be requested here.
     *
     * @param string $file Name of the file or URL
     * @return bool True when the file is a local file the PDF may read
     */
    protected function fileExists($file)
    {
        return $this->getLocalReadableFile((string) $file) !== null;
    }

    /**
     * Returns the content of a local file of this installation, as images, SVG and style sheets of HTML content.
     *
     * The file is read here, TCPDF_STATIC::fileGetContents() would try URLs built from the request.
     *
     * @param string $file Name of the file or URL
     * @return string|false The content, false when the file is left out or can not be read
     */
    protected function getCachedFileContents($file)
    {
        $localFile = $this->getLocalReadableFile((string) $file);
        if ($localFile === null) {
            return false;
        }
        if (!isset($this->fileContentCache[$localFile])) {
            $this->fileContentCache[$localFile] = file_get_contents($localFile);
        }
        return $this->fileContentCache[$localFile];
    }

    /**
     * Returns the image argument to pass to TCPDF: image data as it is, a file as its local path.
     *
     * Images as external streams ('*' followed by a URL) are left out: the PDF would link to the URL.
     *
     * @param mixed $file Name of the file, URL or '@' followed by the image data
     * @return string|null The image argument, null when the image is left out
     */
    protected function getLocalImageSource($file)
    {
        $file = (string) $file;
        if ($file !== '' && $file[0] === '@') {
            return $file;
        }
        if ($file !== '' && $file[0] === '*') {
            return null;
        }
        return $this->getLocalReadableFile($file);
    }

    /**
     * Returns the real path of a file the PDF may read: a file in the temporary, upload, themes or assets directory.
     *
     * URLs and root relative URLs of this installation are replaced by the path of the file.
     * Other URLs, other schemes, network shares, files uploaded by participants and files outside these directories
     * are refused.
     *
     * @param string $file Name of the file or URL
     * @return string|null Real path of the file, null when the file is refused or does not exist
     */
    protected function getLocalReadableFile($file)
    {
        $file = trim($file);
        if ($file === '') {
            return null;
        }
        $candidates = array();
        if (strpos($file, '//') === 0 || preg_match('#^[a-z][a-z0-9+.\-]*://#i', $file)) {
            $candidates = $this->getLocalPathsOfUrl($file);
        } elseif (preg_match('#^[a-z][a-z0-9+.\-]+:#i', $file)) {
            // Other schemes, as data:, php: or file:; a single letter is a Windows drive
            return null;
        } else {
            $candidates[] = $file;
            if ($file[0] === '/') {
                $candidates = array_merge(
                    $candidates,
                    $this->getPathsWithoutDocumentRoot($file),
                    $this->getLocalPathsOfUrl($file)
                );
            }
        }
        foreach ($candidates as $candidate) {
            if (strpos($candidate, "\0") !== false) {
                // realpath() throws a ValueError on null bytes
                continue;
            }
            if (preg_match('#^[\\\\/]{2}#', $candidate)) {
                // A network share on Windows: realpath() would connect to its host
                continue;
            }
            $realPath = realpath($candidate);
            if (
                $realPath !== false
                && is_file($realPath)
                && $this->isInReadableDirectory($realPath)
                && !$this->isParticipantUpload($realPath)
            ) {
                return $realPath;
            }
        }
        return null;
    }

    /**
     * Whether a file is a file uploaded by a participant, which upload/surveys/.htaccess denies to the web server too.
     *
     * @param string $realPath Real path of a file
     * @return bool True when the file name is the one of a participant upload
     */
    protected function isParticipantUpload($realPath)
    {
        return preg_match('/^fu_[a-z0-9_]*$/i', basename($realPath)) === 1;
    }

    /**
     * Returns the path without the document root of the web server in front of it.
     *
     * TCPDF puts the document root in front of every absolute path that does not start with it, including the
     * paths of images next to an SVG file. When the directories of the installation are not below the document
     * root, the path without it is the actual file.
     *
     * @param string $path Absolute path
     * @return string[] The path without the document root, empty when the path does not start with it
     */
    protected function getPathsWithoutDocumentRoot($path)
    {
        $documentRoot = rtrim((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
        if ($documentRoot === '' || strpos($path, $documentRoot . '/') !== 0) {
            return array();
        }
        return array(substr($path, strlen($documentRoot)));
    }

    /**
     * Returns the local paths a URL of this installation can point to.
     *
     * @param string $url Absolute, protocol relative or root relative URL
     * @return string[] Paths to check, empty when the URL is not one of this installation
     */
    protected function getLocalPathsOfUrl($url)
    {
        $source = $this->normalizeUrl($url);
        $hasHost = strpos($source, '//') === 0;
        $paths = array();
        foreach ($this->getLocalUrlPrefixes() as $prefix => $directory) {
            // A root relative prefix must not match the URL of another host
            if ($hasHost !== (strpos($prefix, '//') === 0) || strpos($source, $prefix) !== 0) {
                continue;
            }
            $path = (string) preg_replace('/[?#].*$/s', '', substr($source, strlen($prefix)));
            $path = ltrim(rawurldecode($path), '/');
            if ($path !== '') {
                $paths[] = $directory . DIRECTORY_SEPARATOR . $path;
            }
        }
        return $paths;
    }

    /**
     * Returns the URL prefixes of this installation and the directories they serve, longest prefix first.
     *
     * Prefixes have no scheme: '//host/path/' for absolute URLs, '/path/' for root relative URLs.
     *
     * @return array<string, string> Directory by URL prefix
     */
    protected function getLocalUrlPrefixes()
    {
        $directoriesByUrl = array(
            'uploadurl' => 'uploaddir',
            'tempurl' => 'tempdir',
            'userthemerooturl' => 'userthemerootdir',
            'standardthemerooturl' => 'standardthemerootdir',
            'publicurl' => 'rootdir',
        );
        $hosts = array();
        if (!empty($_SERVER['HTTP_HOST']) || !empty($_SERVER['SERVER_NAME'])) {
            try {
                $hosts[] = rtrim($this->normalizeUrl((string) Yii::app()->getRequest()->getHostInfo()), '/');
            } catch (\Throwable $exception) {
                // No web request: only configured absolute URLs and root relative URLs are resolved
            }
        }
        $prefixes = array();
        foreach ($directoriesByUrl as $urlSetting => $directorySetting) {
            $url = (string) Yii::app()->getConfig($urlSetting);
            $directory = (string) Yii::app()->getConfig($directorySetting);
            if ($url === '' || $directory === '') {
                continue;
            }
            $url = rtrim($this->normalizeUrl($url), '/') . '/';
            if (strpos($url, '//') === 0) {
                $prefixes[$url] = $directory;
                $url = rtrim((string) parse_url('http:' . $url, PHP_URL_PATH), '/') . '/';
            } else {
                foreach ($hosts as $host) {
                    $prefixes[$host . $url] = $directory;
                }
            }
            if (!isset($prefixes[$url])) {
                $prefixes[$url] = $directory;
            }
        }
        uksort($prefixes, function ($first, $second) {
            return strlen((string) $second) - strlen((string) $first);
        });
        return $prefixes;
    }

    /**
     * Removes the scheme of an absolute URL and lowercases its host: 'https://Host/path' becomes '//host/path'.
     *
     * @param string $url The URL
     * @return string The URL without its scheme, a root relative URL unchanged
     */
    protected function normalizeUrl($url)
    {
        $url = (string) preg_replace('#^[a-z][a-z0-9+.\-]*:(?=//)#i', '', $url);
        return (string) preg_replace_callback('#^//[^/?\#]*#', function ($matches) {
            return strtolower($matches[0]);
        }, $url);
    }

    /**
     * Whether a real path is in a directory the PDF may read from.
     *
     * @param string $realPath Real path of a file
     * @return bool True when the file is below one of the readable directories
     */
    protected function isInReadableDirectory($realPath)
    {
        foreach ($this->getReadableDirectories() as $directory) {
            if (strpos($realPath, $directory . DIRECTORY_SEPARATOR) === 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * Returns the directories the PDF may read images, SVG and style sheets from, as real paths.
     *
     * The temporary directory holds the charts of the statistics and the published assets.
     *
     * @return string[] Real paths of the existing readable directories, without a trailing separator
     */
    protected function getReadableDirectories()
    {
        $rootDir = (string) Yii::app()->getConfig('rootdir');
        $directories = array(
            (string) Yii::app()->getConfig('tempdir'),
            (string) Yii::app()->getConfig('uploaddir'),
            (string) Yii::app()->getConfig('userthemerootdir'),
            (string) Yii::app()->getConfig('standardthemerootdir'),
            $rootDir . DIRECTORY_SEPARATOR . 'themes',
            $rootDir . DIRECTORY_SEPARATOR . 'assets',
        );
        $realDirectories = array();
        foreach ($directories as $directory) {
            $realDirectory = $directory === '' ? false : realpath($directory);
            if ($realDirectory !== false && is_dir($realDirectory)) {
                $realDirectories[] = rtrim($realDirectory, '/\\');
            }
        }
        return array_values(array_unique($realDirectories));
    }
}
