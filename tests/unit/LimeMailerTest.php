<?php

namespace ls\tests;

/**
 * Tests for the «Name <email>» parsing in LimeMailer
 */
class LimeMailerTest extends TestBaseClass
{
    /** @var string Name of the folder for the test files inside the upload directory */
    private const EMBED_FOLDER = 'lime_mailer_test';

    /** @var string Image of the installation that is located outside the upload and themes directories */
    private const IMAGE_OUTSIDE_UPLOAD = 'assets/images/Logo_LimeSurvey.png';

    /** @var string Image of the themes directory */
    private const THEME_IMAGE = 'themes/admin/Sea_Green/images/logo.png';

    /** @var string SVG image of the themes directory */
    private const THEME_SVG_IMAGE = 'themes/admin/Sea_Green/images/logo.svg';

    /** @var string Icon of the installation, copied to the upload directory by the tests */
    private const ICON = 'application/favicon.ico';

    /** @var array<string, mixed> The settings changed by a test, with their original values */
    private $originalConfig = [];

    /**
     * Restores the changed settings and removes the test files from the upload directory
     * @return void
     */
    protected function tearDown(): void
    {
        foreach ($this->originalConfig as $name => $value) {
            \Yii::app()->setConfig($name, $value);
        }
        $this->originalConfig = [];
        $folder = \Yii::app()->getConfig('uploaddir') . DIRECTORY_SEPARATOR . self::EMBED_FOLDER;
        if (is_dir($folder)) {
            array_map('unlink', glob($folder . DIRECTORY_SEPARATOR . '*'));
            rmdir($folder);
        }
        parent::tearDown();
    }

    /**
     * Cases for parseNameAndAddress: input string, expected name, expected address
     * @return array
     */
    public static function provideNameAndAddressCases()
    {
        return [
            'plain address' => ['john@example.org', null, 'john@example.org'],
            'name and address' => ['John Doe <john@example.org>', 'John Doe', 'john@example.org'],
            'empty name' => ['<john@example.org>', '', 'john@example.org'],
            'name with <…>' => ['John <Admin> Doe <john@example.org>', 'John <Admin> Doe', 'john@example.org'],
            'missing closing bracket' => ['Admin <admin@example.org', null, 'Admin <admin@example.org'],
        ];
    }

    /**
     * @dataProvider provideNameAndAddressCases
     * @param string $string
     * @param string|null $expectedName
     * @param string $expectedAddress
     * @return void
     */
    public function testParseNameAndAddress($string, $expectedName, $expectedAddress)
    {
        $parsed = \LimeMailer::parseNameAndAddress($string);
        $this->assertSame($expectedName, $parsed['name']);
        $this->assertSame($expectedAddress, $parsed['address']);
    }

    /**
     * A name containing '<' must not break the recipient (issue #19622), an explicit name "0" is kept
     * @return void
     */
    public function testSetTo()
    {
        $mailer = new \LimeMailer();
        $mailer->setTo('John <Admin> Doe <john@example.org>');
        $this->assertSame([['john@example.org', 'John <Admin> Doe']], $mailer->getToAddresses());

        $mailer->setTo('Other <john@example.org>', '0');
        $this->assertSame([['john@example.org', '0']], $mailer->getToAddresses());
    }

    /**
     * setFrom with a name containing '<', with an empty name, and without a name
     * @return void
     */
    public function testSetFrom()
    {
        $mailer = new \LimeMailer();

        $mailer->setFrom('John <Admin> Doe <john@example.org>');
        $this->assertSame('john@example.org', $mailer->From);
        $this->assertSame('John <Admin> Doe', $mailer->FromName);

        /* «<email>» forces an empty name */
        $mailer->setFrom('<jane@example.org>');
        $this->assertSame('jane@example.org', $mailer->From);
        $this->assertSame('', $mailer->FromName);

        /* No name part: keep the current name */
        $mailer->FromName = 'Current name';
        $mailer->setFrom('team@example.org');
        $this->assertSame('team@example.org', $mailer->From);
        $this->assertSame('Current name', $mailer->FromName);
    }

    /**
     * An HTML email sent to several recipients with the same mailer keeps its links and its HTML
     * for every recipient, not only for the first one
     * @return void
     */
    public function testHtmlEmailToSeveralRecipients()
    {
        $demoMode = \Yii::app()->getConfig('demoMode');
        \Yii::app()->setConfig('demoMode', false);
        $mailer = new class extends \LimeMailer {
            /** @var string[] The MIME bodies of the emails handed over for sending */
            public $sentBodies = [];

            /**
             * Called by PHPMailer for the mailer "capture": Records the email without sending it
             * @param string $header The MIME header
             * @param string $body The MIME body
             * @return bool Always true: The email counts as sent
             */
            protected function captureSend($header, $body)
            {
                $this->sentBodies[] = $body;
                return true;
            }
        };
        $mailer->Mailer = 'capture';
        $mailer->setFrom('admin@example.org', 'Admin');
        $mailer->isHTML(true);
        $mailer->aUrlsPlaceholders = ['VIEWRESPONSE'];
        $mailer->addAndReplaceReplacement(['VIEWRESPONSEURL' => 'http://example.org/response/1']);
        $mailer->rawSubject = 'New response';
        $mailer->rawBody = 'See the response: {VIEWRESPONSEURL}';

        try {
            foreach (['first@example.org', 'second@example.org'] as $recipient) {
                $mailer->setTo($recipient);
                $this->assertTrue($mailer->sendMessage(), (string) $mailer->getError());
                $this->assertTrue($mailer->getIsHtml(), 'The mailer must still know that the email is HTML after sending.');
            }
        } finally {
            \Yii::app()->setConfig('demoMode', $demoMode);
        }

        $this->assertCount(2, $mailer->sentBodies);
        foreach ($mailer->sentBodies as $body) {
            $this->assertStringContainsString('<html>', $body);
            $this->assertStringContainsString('<a href="http://example.org/response/1">', $body);
        }
    }

    /**
     * Cases for resolveEmbeddedImage with LimeSurvey installed in the web root:
     * image URL, name of the embedded file (null: not embedded), MIME type of the embedded file (null: any image type)
     * @return array
     */
    public static function provideEmbeddedImageCases()
    {
        return [
            'image in the upload directory' => ['/upload/lime_mailer_test/logo.png', 'logo.png', 'image/png'],
            'no leading slash' => ['upload/lime_mailer_test/logo.png', 'logo.png', 'image/png'],
            'encoded space in the file name' => ['/upload/lime_mailer_test/my%20logo.png', 'my logo.png', 'image/png'],
            'ampersand in the file name, as HTML entity' => ['/upload/lime_mailer_test/a&amp;b.png', 'a&b.png', 'image/png'],
            'query string' => ['/upload/lime_mailer_test/logo.png?v=2', 'logo.png', 'image/png'],
            'icon' => ['/upload/lime_mailer_test/icon.ico', 'icon.ico', null],
            'bitmap' => ['/upload/lime_mailer_test/pixel.bmp', 'pixel.bmp', null],
            'image in the themes directory' => ['/' . self::THEME_IMAGE, 'logo.png', 'image/png'],
            'SVG image in the themes directory' => ['/' . self::THEME_SVG_IMAGE, null, null],
            'missing file' => ['/upload/lime_mailer_test/missing.png', null, null],
            'text file' => ['/upload/lime_mailer_test/notes.txt', null, null],
            'text file with image extension' => ['/upload/lime_mailer_test/fake.png', null, null],
            'image with an extension that is not allowed' => ['/upload/lime_mailer_test/logo.xyz', null, null],
            'image without extension' => ['/upload/lime_mailer_test/logo', null, null],
            'image outside the upload and themes directories' => ['/' . self::IMAGE_OUTSIDE_UPLOAD, null, null],
            'image outside, encoded parent directory' => ['/upload/%2e%2e/' . self::IMAGE_OUTSIDE_UPLOAD, null, null],
            'other file of the installation' => ['/README.md', null, null],
            'empty URL' => ['', null, null],
        ];
    }

    /**
     * Only images of the upload and themes directories are embedded in HTML emails
     * @dataProvider provideEmbeddedImageCases
     * @param string $url The image URL of the email body
     * @param string|null $expectedName The name of the embedded file, null if the URL must not be embedded
     * @param string|null $expectedType The MIME type of the embedded file, null for any image type
     * @return void
     */
    public function testResolveEmbeddedImage($url, $expectedName, $expectedType)
    {
        $this->createEmbedFiles();
        $this->setUrlSettings('/');
        $publicDir = \Yii::app()->getConfig('publicdir');
        foreach ([self::IMAGE_OUTSIDE_UPLOAD, self::THEME_IMAGE, self::THEME_SVG_IMAGE] as $file) {
            $this->assertFileExists($publicDir . '/' . $file);
        }

        $image = (new \LimeMailer())->resolveEmbeddedImage($url);
        if ($expectedName === null) {
            $this->assertNull($image);
            return;
        }
        $this->assertIsArray($image);
        $this->assertSame($expectedName, $image['name']);
        if ($expectedType === null) {
            $this->assertStringStartsWith('image/', $image['type']);
        } else {
            $this->assertSame($expectedType, $image['type']);
        }
        $this->assertNotSame('', $image['data']);
    }

    /**
     * With LimeSurvey installed in a subdirectory, image URLs with and without the subdirectory are embedded (issue #14343)
     * @return void
     */
    public function testResolveEmbeddedImageInSubdirectory()
    {
        $folder = $this->createEmbedFiles();
        $this->setUrlSettings('/master/');
        $mailer = new \LimeMailer();

        $image = $mailer->resolveEmbeddedImage('/master/upload/lime_mailer_test/logo.png');
        $this->assertIsArray($image);
        $this->assertSame('logo.png', $image['name']);
        $this->assertSame(file_get_contents($folder . DIRECTORY_SEPARATOR . 'logo.png'), $image['data']);
        $this->assertIsArray($mailer->resolveEmbeddedImage('/upload/lime_mailer_test/logo.png'));
        $this->assertIsArray($mailer->resolveEmbeddedImage('/master/' . self::THEME_IMAGE));

        $this->assertNull($mailer->resolveEmbeddedImage('/master/' . self::IMAGE_OUTSIDE_UPLOAD));
        $this->assertNull($mailer->resolveEmbeddedImage('/master/README.md'));
        $this->assertNull($mailer->resolveEmbeddedImage('/master/upload/lime_mailer_test/notes.txt'));
    }

    /**
     * A sent HTML email embeds the images of the upload directory and leaves URLs of other files as they are,
     * also when such a URL is part of the text (e.g. a participant name) and not of an image tag.
     * An image is attached only once, also when it is used twice and when the mailer sends to several recipients.
     * @return void
     */
    public function testSendMessageEmbedsOnlyUploadImages()
    {
        $this->createEmbedFiles();
        $this->setUrlSettings('/');
        $this->changeConfig('demoMode', false);
        $mailer = new class extends \LimeMailer {
            /**
             * Called by PHPMailer for the mailer "capture": Does not send the email
             * @param string $header The MIME header
             * @param string $body The MIME body
             * @return bool Always true: The email counts as sent
             */
            protected function captureSend($header, $body)
            {
                return true;
            }
        };
        $mailer->Mailer = 'capture';
        $mailer->setFrom('admin@example.org', 'Admin');
        $mailer->isHTML(true);
        $mailer->rawSubject = 'Invitation';
        $mailer->rawBody = '<p><img alt="" src="/upload/lime_mailer_test/logo.png" /></p>'
            . '<p>Dear src="/README.md", <img alt="" src="/' . self::IMAGE_OUTSIDE_UPLOAD . '" /></p>'
            . '<p><img alt="" src="/upload/lime_mailer_test/logo.png" /><img alt="" src="/upload/lime_mailer_test/my%20logo.png" /></p>';

        foreach (['first@example.org', 'second@example.org'] as $recipient) {
            $mailer->setTo($recipient);
            $this->assertTrue($mailer->sendMessage(), (string) $mailer->getError());

            $attachments = $mailer->getAttachments();
            $this->assertSame(['logo.png', 'my logo.png'], array_column($attachments, 2));
            $this->assertSame(['image/png', 'image/png'], array_column($attachments, 4));
            $this->assertSame(2, substr_count($mailer->Body, '<img alt="" src="cid:' . $attachments[0][7] . '" />'));
            $this->assertSame(1, substr_count($mailer->Body, '<img alt="" src="cid:' . $attachments[1][7] . '" />'));
            $this->assertStringContainsString('Dear src="/README.md",', $mailer->Body);
            $this->assertStringContainsString('src="/' . self::IMAGE_OUTSIDE_UPLOAD . '"', $mailer->Body);
        }
    }

    /**
     * Creates the test files in the upload directory: images of several types and with special names,
     * a text file, a text file with an image extension and images without an allowed extension
     * @return string The folder with the test files
     */
    private function createEmbedFiles()
    {
        $folder = \Yii::app()->getConfig('uploaddir') . DIRECTORY_SEPARATOR . self::EMBED_FOLDER;
        if (!is_dir($folder)) {
            mkdir($folder);
        }
        $publicDir = \Yii::app()->getConfig('publicdir');
        $image = $publicDir . '/' . self::IMAGE_OUTSIDE_UPLOAD;
        foreach (['logo.png', 'my logo.png', 'a&b.png', 'logo.xyz', 'logo'] as $name) {
            copy($image, $folder . DIRECTORY_SEPARATOR . $name);
        }
        copy($publicDir . '/' . self::ICON, $folder . DIRECTORY_SEPARATOR . 'icon.ico');
        // A bitmap of one white pixel: file header, info header, pixel data
        $bitmap = 'BM' . pack('VvvV', 58, 0, 0, 54)
            . pack('VVVvvVVVVVV', 40, 1, 1, 1, 24, 0, 4, 2835, 2835, 0, 0)
            . "\xFF\xFF\xFF\x00";
        file_put_contents($folder . DIRECTORY_SEPARATOR . 'pixel.bmp', $bitmap);
        file_put_contents($folder . DIRECTORY_SEPARATOR . 'notes.txt', 'Just some notes');
        file_put_contents($folder . DIRECTORY_SEPARATOR . 'fake.png', 'Just some notes');
        return $folder;
    }

    /**
     * Sets the URL settings as they are with LimeSurvey installed below the given URL path
     * @param string $publicUrl The public URL path with a trailing slash, '/' for the web root
     * @return void
     */
    private function setUrlSettings($publicUrl)
    {
        $this->changeConfig('publicurl', $publicUrl);
        $this->changeConfig('uploadurl', $publicUrl . 'upload');
    }

    /**
     * Changes a setting until the end of the test
     * @param string $name The name of the setting
     * @param mixed $value The new value
     * @return void
     */
    private function changeConfig($name, $value)
    {
        if (!array_key_exists($name, $this->originalConfig)) {
            $this->originalConfig[$name] = \Yii::app()->getConfig($name);
        }
        \Yii::app()->setConfig($name, $value);
    }
}
