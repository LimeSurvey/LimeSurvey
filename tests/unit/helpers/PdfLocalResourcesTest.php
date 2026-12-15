<?php

namespace ls\tests\unit\helpers;

use ls\tests\TestBaseClass;

/**
 * Tests that PDF files only read images and style sheets from local files of the installation.
 *
 * TCPDF 6 loads URLs and follows HTTP redirects to any host (GHSA-w76r-cf73-c2vx).
 */
class PdfLocalResourcesTest extends TestBaseClass
{
    /** @var resource|null Local server that records the requests TCPDF would make */
    private $server;

    /** @var string Base URL of the local server */
    private $serverUrl = '';

    /** @var string[] Files created by a test */
    private $createdFiles = array();

    /** @var array<string, mixed> Settings changed by a test, with their previous values */
    private $changedSettings = array();

    /** @var string|false Previous value of default_socket_timeout */
    private $previousSocketTimeout = false;

    /**
     * Loads the PDF library.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        \Yii::import('application.libraries.admin.pdf', true);
    }

    /**
     * Starts the local server.
     *
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();
        // A request to the local server would otherwise wait for an answer for a minute
        $this->previousSocketTimeout = ini_set('default_socket_timeout', '1');
        $server = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
        $this->assertNotFalse($server, 'Unable to start the local server: ' . $errorMessage);
        $this->server = $server;
        $this->serverUrl = 'http://' . stream_socket_get_name($server, false);
    }

    /**
     * Stops the local server, deletes the created files and restores the settings.
     *
     * @return void
     */
    public function tearDown(): void
    {
        if (is_resource($this->server)) {
            fclose($this->server);
        }
        foreach ($this->createdFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        foreach ($this->changedSettings as $setting => $value) {
            \Yii::app()->setConfig($setting, $value);
        }
        if ($this->previousSocketTimeout !== false) {
            ini_set('default_socket_timeout', $this->previousSocketTimeout);
        }
        parent::tearDown();
    }

    /**
     * An image from a URL of another host is left out without a request.
     *
     * @return void
     */
    public function testRemoteImageIsLeftOut()
    {
        $pdf = $this->createPdf();

        $this->assertFalse($pdf->Image($this->serverUrl . '/image.png'));
        $this->assertFalse($pdf->Image('*' . $this->serverUrl . '/image.png'));
        $this->assertFalse($pdf->ImageSVG($this->serverUrl . '/image.svg'));
        $this->assertFalse($pdf->ImageEps($this->serverUrl . '/image.eps'));
        $this->assertServerGotNoRequest();
    }

    /**
     * Images and style sheets of HTML content from URLs of another host are left out without a request.
     *
     * @return void
     */
    public function testRemoteResourcesOfHtmlAreLeftOut()
    {
        $pdf = $this->createPdf();

        $pdf->writeHTML(
            '<link rel="stylesheet" type="text/css" href="' . $this->serverUrl . '/style.css" />'
            . '<p>Text</p>'
            . '<img src="' . $this->serverUrl . '/image.png" width="10" height="10" />'
            . '<img src="' . $this->serverUrl . '/image.svg" width="10" height="10" />'
        );

        $this->assertServerGotNoRequest();
        $this->assertStringContainsString('%PDF-', $pdf->Output('', 'S'));
    }

    /**
     * An image file in the temporary directory is put in the PDF, by its path and by its URL.
     *
     * @return void
     */
    public function testLocalImageOfInstallationIsPutInPdf()
    {
        $fileName = 'pdf-local-resources-' . uniqid() . '.png';
        $this->createPng(\Yii::app()->getConfig('tempdir') . DIRECTORY_SEPARATOR . $fileName);
        $pdf = $this->createPdf();

        $this->assertNotFalse($pdf->Image(\Yii::app()->getConfig('tempdir') . DIRECTORY_SEPARATOR . $fileName, 10, 10, 5, 5));

        $this->setConfig('tempurl', '/limesurvey/tmp');
        $this->assertNotFalse($pdf->Image('/limesurvey/tmp/' . $fileName, 10, 20, 5, 5));

        $this->setConfig('tempurl', 'https://survey.example.org/limesurvey/tmp');
        $this->assertNotFalse($pdf->Image('https://survey.example.org/limesurvey/tmp/' . $fileName, 10, 30, 5, 5));
        $this->assertNotFalse($pdf->Image('/limesurvey/tmp/' . $fileName, 10, 40, 5, 5));
    }

    /**
     * An image next to an SVG file is put in the PDF when the installation is outside the document root.
     *
     * TCPDF puts the document root in front of the path of the image next to the SVG file.
     *
     * @return void
     */
    public function testImageNextToSvgFileIsPutInPdf()
    {
        $tempDir = \Yii::app()->getConfig('tempdir');
        $pngName = 'pdf-local-resources-' . uniqid() . '.png';
        $svgName = 'pdf-local-resources-' . uniqid() . '.svg';
        $this->createPng($tempDir . DIRECTORY_SEPARATOR . $pngName);
        file_put_contents(
            $tempDir . DIRECTORY_SEPARATOR . $svgName,
            '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="10" height="10">'
            . '<image x="0" y="0" width="10" height="10" xlink:href="' . $pngName . '"/></svg>'
        );
        $this->createdFiles[] = $tempDir . DIRECTORY_SEPARATOR . $svgName;
        $this->setConfig('tempurl', '/limesurvey/tmp');

        $previousDocumentRoot = $_SERVER['DOCUMENT_ROOT'] ?? null;
        $_SERVER['DOCUMENT_ROOT'] = '/srv/document-root-of-test';
        try {
            $outputs = array();
            foreach (array($tempDir . DIRECTORY_SEPARATOR . $svgName, '/limesurvey/tmp/' . $svgName) as $svgFile) {
                $pdf = $this->createPdf();
                $pdf->ImageSVG($svgFile, 10, 10, 10, 10);
                $outputs[$svgFile] = $pdf->Output('', 'S');
            }
        } finally {
            $_SERVER['DOCUMENT_ROOT'] = $previousDocumentRoot;
        }

        foreach ($outputs as $svgFile => $output) {
            $this->assertSame(1, substr_count($output, '/Subtype /Image'), 'Image next to ' . $svgFile);
        }
    }

    /**
     * The host of a URL of the installation is compared without case and a doubled slash in the path is ignored.
     *
     * @return void
     */
    public function testUrlOfInstallationIsMatchedLoosely()
    {
        $fileName = 'pdf-local-resources-' . uniqid() . '.png';
        $this->createPng(\Yii::app()->getConfig('tempdir') . DIRECTORY_SEPARATOR . $fileName);
        $pdf = $this->createPdf();

        $this->setConfig('tempurl', 'https://survey.example.org/limesurvey/tmp');
        $this->assertNotFalse($pdf->Image('HTTPS://Survey.Example.ORG/limesurvey/tmp/' . $fileName, 10, 10, 5, 5));
        $this->assertNotFalse($pdf->Image('/limesurvey/tmp//' . $fileName, 10, 20, 5, 5));
    }

    /**
     * A URL of another host is left out, even when its path matches a file of the installation.
     *
     * @return void
     */
    public function testUrlOfOtherHostWithPathOfInstallationIsLeftOut()
    {
        $tempDir = (string) realpath(\Yii::app()->getConfig('tempdir'));
        $fileName = 'pdf-local-resources-' . uniqid() . '.png';
        $this->createPng($tempDir . DIRECTORY_SEPARATOR . $fileName);
        $this->setConfig('publicurl', '/');
        $this->setConfig('rootdir', dirname($tempDir));
        $path = '/' . basename($tempDir) . '/' . $fileName;
        $pdf = $this->createPdf();

        $this->assertNotFalse($pdf->Image($path, 10, 10, 5, 5), 'The root relative URL of the installation must be found');
        $this->assertFalse($pdf->Image('https://other-site.example' . $path));
        $this->assertFalse($pdf->Image('//other-site.example' . $path));
    }

    /**
     * Image sources with a null byte or as external stream are left out without an error.
     *
     * @return void
     */
    public function testUnsupportedImageSourcesAreLeftOut()
    {
        $fileName = 'pdf-local-resources-' . uniqid() . '.png';
        $file = \Yii::app()->getConfig('tempdir') . DIRECTORY_SEPARATOR . $fileName;
        $this->createPng($file);
        $this->setConfig('tempurl', '/limesurvey/tmp');
        $pdf = $this->createPdf();

        $this->assertFalse($pdf->Image($file . "\0.png"));
        $this->assertFalse($pdf->Image('/limesurvey/tmp/' . $fileName . '%00.png'));
        $this->assertFalse($pdf->Image('*' . $file), 'An external stream would link to the path of the file');
    }

    /**
     * An image file outside the temporary, upload, themes and assets directories is left out.
     *
     * @return void
     */
    public function testLocalImageOutsideReadableDirectoriesIsLeftOut()
    {
        $directory = \Yii::app()->getConfig('rootdir') . DIRECTORY_SEPARATOR . 'tests' . DIRECTORY_SEPARATOR . 'tmp';
        $fileName = 'pdf-local-resources-' . uniqid() . '.png';
        $this->createPng($directory . DIRECTORY_SEPARATOR . $fileName);
        $pdf = $this->createPdf();

        $this->assertFalse($pdf->Image($directory . DIRECTORY_SEPARATOR . $fileName));
        $this->assertFalse(
            $pdf->Image(\Yii::app()->getConfig('tempdir') . '/../tests/tmp/' . $fileName),
            'A path must not leave the readable directories with ..'
        );
        $this->setConfig('tempurl', '/limesurvey/tmp');
        $this->assertFalse($pdf->Image('/limesurvey/tmp/../tests/tmp/' . $fileName));
    }

    /**
     * A path that starts with two slashes is left out: on Windows it is a network share.
     *
     * TCPDF puts the document root in front of a protocol relative URL, which leaves '//host/...' once it is removed.
     *
     * @return void
     */
    public function testPathOfNetworkShareIsLeftOut()
    {
        $file = (string) realpath(\Yii::app()->getConfig('tempdir')) . DIRECTORY_SEPARATOR . 'pdf-local-resources-' . uniqid() . '.png';
        $this->createPng($file);
        $pdf = $this->createPdf();

        $previousDocumentRoot = $_SERVER['DOCUMENT_ROOT'] ?? null;
        $_SERVER['DOCUMENT_ROOT'] = '/srv/document-root-of-test';
        try {
            $this->assertFalse($pdf->Image('/srv/document-root-of-test/' . $file));
            $this->assertFalse($pdf->Image('\\\\' . ltrim($file, '/')));
        } finally {
            $_SERVER['DOCUMENT_ROOT'] = $previousDocumentRoot;
        }
        $this->assertNotFalse($pdf->Image($file, 10, 10, 5, 5), 'The same file by its path must be found');
    }

    /**
     * A file uploaded by a participant is left out, as the web server denies it too.
     *
     * @return void
     */
    public function testParticipantUploadIsLeftOut()
    {
        $uploadDir = \Yii::app()->getConfig('uploaddir');
        $participantUpload = $uploadDir . DIRECTORY_SEPARATOR . 'fu_' . uniqid();
        $image = $uploadDir . DIRECTORY_SEPARATOR . 'pdf-local-resources-' . uniqid() . '.png';
        $this->createPng($participantUpload);
        $this->createPng($image);
        $pdf = $this->createPdf();

        $this->assertFalse($pdf->Image($participantUpload, 10, 10, 5, 5, 'PNG'));
        $this->assertNotFalse($pdf->Image($image, 10, 20, 5, 5), 'An image in the upload directory must be found');
    }

    /**
     * Returns a PDF with a page.
     *
     * @return \pdf
     */
    private function createPdf()
    {
        $pdf = new \pdf();
        $pdf->AddPage();
        return $pdf;
    }

    /**
     * Writes a PNG image of one red pixel, without transparency.
     *
     * @param string $file Path of the file
     * @return void
     */
    private function createPng($file)
    {
        $chunk = function ($type, $data) {
            return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
        };
        $png = "\x89PNG\r\n\x1a\n"
            . $chunk('IHDR', pack('NNCCCCC', 1, 1, 8, 2, 0, 0, 0))
            . $chunk('IDAT', gzcompress("\x00\xff\x00\x00"))
            . $chunk('IEND', '');
        $this->assertNotFalse(file_put_contents($file, $png), 'Unable to write ' . $file);
        $this->createdFiles[] = $file;
    }

    /**
     * Changes a setting for the current test.
     *
     * @param string $setting Name of the setting
     * @param mixed $value New value
     * @return void
     */
    private function setConfig($setting, $value)
    {
        if (!array_key_exists($setting, $this->changedSettings)) {
            $this->changedSettings[$setting] = \Yii::app()->getConfig($setting);
        }
        \Yii::app()->setConfig($setting, $value);
    }

    /**
     * Asserts that the local server got no connection.
     *
     * @return void
     */
    private function assertServerGotNoRequest()
    {
        stream_set_blocking($this->server, false);
        $connection = @stream_socket_accept($this->server, 0);
        if ($connection !== false) {
            fclose($connection);
        }
        $this->assertFalse($connection, 'The PDF library requested a URL of another host');
    }
}
