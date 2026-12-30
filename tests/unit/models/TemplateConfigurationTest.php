<?php

namespace ls\tests;

use TemplateConfiguration;

/**
 * @since 2017-06-13
 * @group tempconf
 * @group template
 */
class TemplateConfigurationTest extends TestBaseClass
{
    /**
     * @var TemplateConfiguration
     */
    private $templateConfiguration;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetTemplateConfigurationCaches();
    }

    protected function tearDown(): void
    {
        $this->resetTemplateConfigurationCaches();
        parent::tearDown();
    }

    private function resetTemplateConfigurationCaches(): void
    {
        \Template::resetInstance();
        \TemplateConfiguration::$aInstancesFromTemplateName = null;
        \TemplateConfiguration::$aPreparedToRender = null;
    }

    /**
     * Prepared attributes must contain resolved values without relying on __get().
     */
    public function testResolveInheritedRenderingAttributes()
    {
        $installedConfiguration = \TemplateConfiguration::getInstanceFromTemplateName('default');

        $globalConfiguration = clone $installedConfiguration;
        $globalConfiguration->oParentTemplate = null;
        $globalConfiguration->sid = null;
        $globalConfiguration->gsid = null;
        $globalConfiguration->files_css = '{"add":["global.css"]}';
        $globalConfiguration->files_js = '{"add":["global.js"]}';
        $globalConfiguration->files_print_css = '{"add":["global-print.css"]}';
        $globalConfiguration->cssframework_name = 'bootstrap';
        $globalConfiguration->cssframework_css = '{"add":["bootstrap.css"]}';
        $globalConfiguration->cssframework_js = '{"add":["bootstrap.js"]}';
        $globalConfiguration->packages_to_load = '{"add":["global-package"]}';

        $groupConfiguration = clone $installedConfiguration;
        $groupConfiguration->setToInherit();
        $groupConfiguration->files_js = '{"add":["group.js"]}';
        $groupConfiguration->cssframework_css = '{"add":["group-bootstrap.css"]}';
        $groupConfiguration->oParentTemplate = $globalConfiguration;

        $surveyConfiguration = clone $installedConfiguration;
        $surveyConfiguration->setToInherit();
        $surveyConfiguration->cssframework_name = 'survey-framework';
        $surveyConfiguration->oParentTemplate = $groupConfiguration;

        $surveyConfiguration->prepareTemplateRendering('default');
        $surveyConfiguration->bUseMagicInherit = false;
        $attributes = $surveyConfiguration->getAttributes();

        $this->assertSame('{"add":["global.css"]}', $attributes['files_css']);
        $this->assertSame('{"add":["group.js"]}', $attributes['files_js']);
        $this->assertSame('{"add":["global-print.css"]}', $attributes['files_print_css']);
        $this->assertSame('survey-framework', $attributes['cssframework_name']);
        $this->assertSame('{"add":["group-bootstrap.css"]}', $attributes['cssframework_css']);
        $this->assertSame('{"add":["bootstrap.js"]}', $attributes['cssframework_js']);
        $this->assertSame('{"add":["global-package"]}', $attributes['packages_to_load']);
        $this->assertSame('inherit', $attributes['options']);
    }

    /**
     * Stored theme files outside the theme directory, even percent-encoded, are not added to the theme package.
     */
    public function testUnsafeStoredAssetPathsAreNotLoaded()
    {
        $configuration = clone \TemplateConfiguration::getInstanceFromTemplateName('vanilla');
        $configuration->oParentTemplate = null;
        $configuration->sid = null;
        $configuration->gsid = null;
        $configuration->files_js = json_encode(['add' => [
            'scripts/theme.js',
            '%2e%2e/%2e%2e/%2e%2e/upload/surveys/1/files/x.js',
            '%252e%252e/%252e%252e/x.js',
        ]]);
        $configuration->files_css = json_encode(['add' => ['css/theme.css', 'css/%2E%2E/%2e%2e/x.css']]);

        $configuration->prepareTemplateRendering('vanilla');

        $package = \Yii::app()->clientScript->packages['survey-template-vanilla'];
        $this->assertSame(['scripts/theme.js'], array_values($package['js']));
        $this->assertSame(['css/theme.css'], array_values(array_filter($package['css'], function ($file) {
            return strpos($file, 'x.css') !== false || $file === 'css/theme.css';
        })));
    }

    /**
     * A relative image path found in a parent theme is not HTML-encoded for a user without theme permission.
     */
    public function testImagePathOfParentThemeIsNotEncoded()
    {
        $imageFile = \Yii::app()->getConfig('rootdir') . "/themes/survey/vanilla/files/logo&co's.png";
        copy(\Yii::app()->getConfig('rootdir') . '/themes/survey/vanilla/files/logo.png', $imageFile);
        $userName = 'theme_option_editor_' . uniqid();
        $user = self::createUserWithPermissions([
            'users_name' => $userName,
            'full_name' => $userName,
            'email' => $userName . '@example.org',
            'lang' => 'auto',
            'password' => 'testpassword123',
        ], ['surveys' => ['create' => 'on']]);
        $filterXssHtml = \Yii::app()->getConfig('filterxsshtml');
        \Yii::app()->setConfig('filterxsshtml', true);
        \Yii::app()->user->setId($user->uid);
        try {
            $configuration = new \TemplateConfiguration();
            $configuration->template_name = 'fruity';
            $configuration->options = json_encode([
                'brandlogofile' => "./files/logo&co's.png",
                'thememode' => "light & <b>dark</b>",
            ]);
            $configuration->validate(['options']);

            $options = json_decode($configuration->options, true);
            $this->assertSame("./files/logo&co's.png", $options['brandlogofile']);
            $this->assertSame('light &amp; &lt;b&gt;dark&lt;/b&gt;', $options['thememode']);
        } finally {
            \Yii::app()->setConfig('filterxsshtml', $filterXssHtml);
            \Yii::app()->user->setId(1);
            \Permission::model()->deleteAllByAttributes(['uid' => $user->uid]);
            $user->delete();
            unlink($imageFile);
        }
    }

    /**
     * The path of an existing image is HTML-encoded for a user without theme permission when its file name
     * contains markup characters.
     */
    public function testImagePathWithMarkupIsEncoded()
    {
        $imageFile = \Yii::app()->getConfig('rootdir') . '/themes/survey/vanilla/files/Test "quoted" <b>.png';
        copy(\Yii::app()->getConfig('rootdir') . '/themes/survey/vanilla/files/logo.png', $imageFile);
        $userName = 'theme_option_editor_' . uniqid();
        $user = self::createUserWithPermissions([
            'users_name' => $userName,
            'full_name' => $userName,
            'email' => $userName . '@example.org',
            'lang' => 'auto',
            'password' => 'testpassword123',
        ], ['surveys' => ['create' => 'on']]);
        $filterXssHtml = \Yii::app()->getConfig('filterxsshtml');
        \Yii::app()->setConfig('filterxsshtml', true);
        \Yii::app()->user->setId($user->uid);
        try {
            $configuration = new \TemplateConfiguration();
            $configuration->template_name = 'fruity';
            $configuration->options = json_encode(['font' => './files/Test "quoted" <b>.png']);
            $configuration->validate(['options']);

            $options = json_decode($configuration->options, true);
            $this->assertSame('./files/Test &quot;quoted&quot; &lt;b&gt;.png', $options['font']);
        } finally {
            \Yii::app()->setConfig('filterxsshtml', $filterXssHtml);
            \Yii::app()->user->setId(1);
            \Permission::model()->deleteAllByAttributes(['uid' => $user->uid]);
            $user->delete();
            unlink($imageFile);
        }
    }

    /**
     * The CSS framework name is HTML-encoded for a user without theme permission, and kept for a user with it.
     */
    public function testCssFrameworkNameIsEncodedForXssFilteredUser()
    {
        $userName = 'theme_option_editor_' . uniqid();
        $user = self::createUserWithPermissions([
            'users_name' => $userName,
            'full_name' => $userName,
            'email' => $userName . '@example.org',
            'lang' => 'auto',
            'password' => 'testpassword123',
        ], ['surveys' => ['create' => 'on']]);
        $filterXssHtml = \Yii::app()->getConfig('filterxsshtml');
        \Yii::app()->setConfig('filterxsshtml', true);
        $name = 'Test "quoted" <b>&more';
        try {
            \Yii::app()->user->setId($user->uid);
            $configuration = new \TemplateConfiguration();
            $configuration->template_name = 'fruity';
            $configuration->cssframework_name = $name;
            $configuration->validate(['cssframework_name']);
            $this->assertSame('Test &quot;quoted&quot; &lt;b&gt;&amp;more', $configuration->cssframework_name);

            \Yii::app()->user->setId(1);
            $configuration = new \TemplateConfiguration();
            $configuration->template_name = 'fruity';
            $configuration->cssframework_name = $name;
            $configuration->validate(['cssframework_name']);
            $this->assertSame($name, $configuration->cssframework_name);
        } finally {
            \Yii::app()->setConfig('filterxsshtml', $filterXssHtml);
            \Yii::app()->user->setId(1);
            \Permission::model()->deleteAllByAttributes(['uid' => $user->uid]);
            $user->delete();
        }
    }

    /**
     * Issue #12795.
     * @throws \CException
     */
    public function testCopyMinimalTemplate()
    {
        $tempConf = \TemplateConfiguration::getInstanceFromTemplateName('default');
        $tempConf->prepareTemplateRendering('default');

        // No PHP notices.
        $this->assertTrue(true);
    }

    /**
     * Template::getInstance() must return a fully resolved configuration.
     */
    public function testGetInstanceReturnsResolvedRenderingAttributes()
    {
        $templateName = App()->getConfig('defaulttheme');
        $globalConfiguration = \TemplateConfiguration::getInstanceFromTemplateName($templateName);

        $surveyGroup = new \SurveysGroups();
        $surveyGroup->name = uniqid('template_inheritance_');
        $surveyGroup->title = 'Template inheritance test';
        $surveyGroup->description = 'Temporary survey group for template inheritance testing.';
        $surveyGroup->sortorder = 0;
        $surveyGroup->owner_id = 1;
        $surveyGroup->created_by = 1;
        $surveyGroup->alwaysavailable = 1;
        $this->assertTrue($surveyGroup->save(false));

        $groupConfiguration = new \TemplateConfiguration();
        $groupConfiguration->template_name = $templateName;
        $groupConfiguration->gsid = $surveyGroup->gsid;
        $groupConfiguration->setToInherit();
        $this->assertTrue($groupConfiguration->save(false));

        try {
            $templateConfiguration = \Template::getInstance(
                $templateName,
                null,
                $surveyGroup->gsid,
                false
            );

            $this->assertSame('inherit', $groupConfiguration->getAttribute('files_css'));
            $this->assertSame(
                $globalConfiguration->getAttribute('files_css'),
                $templateConfiguration->getAttribute('files_css')
            );
        } finally {
            $this->resetTemplateConfigurationCaches();
            $groupConfiguration->delete();
            $surveyGroup->delete();
        }
    }

    /**
     * Test sanitization of paths in template configuration options
     */
    public function testOptionsSanitization()
    {
        // Import lss
        $surveyFile = self::$surveysFolder . '/limesurvey_survey_666368.lss';
        self::importSurvey($surveyFile);

        $templateConfiguration = \TemplateConfiguration::checkAndcreateSurveyConfig(self::$surveyId);

        // Generate an absolute path to the fruity theme logo (cross-platform).
        $testPath = str_replace('\\', '/', realpath(ROOT . '/themes/survey/fruity/files/logo.png'));

        // Put an image in the general files folder, as only image paths are sanitized.
        $generalImage = \Yii::app()->getConfig('userthemerootdir') . '/generalfiles/testoptionssanitization.png';
        copy(ROOT . '/themes/survey/fruity/files/logo.png', $generalImage);

        // Prepare dataset
        $options = [
            'realThemeFile' => $testPath,
            'realGeneralFile' => 'upload/themes/survey/generalfiles/testoptionssanitization.png',
            'realRelativeThemeFile' => './files/logo.png',
            'virtualThemeFile' => 'image::theme::files/logo.png',
            'virtualGeneralFile' => 'image::generalfiles::testoptionssanitization.png',
            'nonExistingFile' => 'test.png',
            'nonImageFile' => 'upload/themes/survey/generalfiles/index.html',
            'existingInvalidFile' => 'themes/admin/Sea_Green/preview.png',
            'virtualPathWithTraversalInsideTheme' => 'image::theme::../fruity/files/logo.png',
            'virtualPathWithTraversalOutsideTheme' => 'image::theme::../vanilla/files/logo.png',
            'inferablePath' => "../../../../made/up/path/themes/survey/fruity/files/logo.png",
        ];

        // Test
        $templateConfiguration->options = json_encode($options);
        try {
            $templateConfiguration->save();
        } finally {
            unlink($generalImage);
        }
        $savedOptions = json_decode($templateConfiguration->options, true);

        // Check that valid "real" paths get transformed
        $this->assertEquals('image::theme::files/logo.png', $savedOptions['realThemeFile']);
        $this->assertEquals('image::generalfiles::testoptionssanitization.png', $savedOptions['realGeneralFile']);
        $this->assertEquals('image::theme::files/logo.png', $savedOptions['realRelativeThemeFile']);

        // Check that valid "virtual" paths are only transformed to remove traversals
        $this->assertEquals($options['virtualThemeFile'], $savedOptions['virtualThemeFile']);
        $this->assertEquals($options['virtualGeneralFile'], $savedOptions['virtualGeneralFile']);
        $this->assertEquals('image::theme::files/logo.png', $savedOptions['virtualPathWithTraversalInsideTheme']);

        // Check that invalid paths (real or virtual paths pointing to existing files outside of the allowed folders) are marked as invalid
        $this->assertEquals('invalid:' . $options['existingInvalidFile'], $savedOptions['existingInvalidFile']);
        $this->assertEquals('invalid:' . $options['virtualPathWithTraversalOutsideTheme'], $savedOptions['virtualPathWithTraversalOutsideTheme']);

        // Check that non-paths (values that don't match an existing file) are not changed
        $this->assertEquals($options['nonExistingFile'], $savedOptions['nonExistingFile']);

        // Check that paths to files which are not images are not changed
        $this->assertEquals($options['nonImageFile'], $savedOptions['nonImageFile']);

        // Check that paths containing 'themes/survey' can be transformed by inferring the real path
        $this->assertEquals('image::theme::files/logo.png', $savedOptions['inferablePath']);
    }

    /**
     * Test the behaviour of imageSrc() with different paths
     */
    public function testImageSrc()
    {
        $templateConfiguration = \Template::getInstance('fruity', null, null, false);

        $options = [
            'realThemeFile' => 'themes/survey/fruity/files/logo.png',
            'realGeneralFile' => 'upload/themes/survey/generalfiles/index.html',
            'realRelativeThemeFile' => './files/logo.png',
            'virtualThemeFile' => 'image::theme::files/logo.png',
            'virtualGeneralFile' => 'image::generalfiles::index.html',
            'nonExistingFile' => 'test.png',
            'existingInvalidFile' => 'themes/admin/Sea_Green/preview.png',
            'virtualPathWithTraversalInsideTheme' => 'image::theme::../fruity/files/logo.png',
            'virtualPathWithTraversalOutsideTheme' => 'image::theme::../vanilla/files/logo.png',
        ];

        $output = \Yii::app()->twigRenderer->convertTwigToHtml('{{ imageSrc(realThemeFile) }}', $options, $templateConfiguration);
        $this->assertEmpty($output);

        $output = \Yii::app()->twigRenderer->convertTwigToHtml('{{ imageSrc(realGeneralFile) }}', $options, $templateConfiguration);
        $this->assertEmpty($output);

        $output = \Yii::app()->twigRenderer->convertTwigToHtml('{{ imageSrc(realRelativeThemeFile) }}', $options, $templateConfiguration);
        $this->assertNotEmpty($output);

        $output = \Yii::app()->twigRenderer->convertTwigToHtml('{{ imageSrc(virtualThemeFile) }}', $options, $templateConfiguration);
        $this->assertNotEmpty($output);

        $output = \Yii::app()->twigRenderer->convertTwigToHtml('{{ imageSrc(nonExistingFile) }}', $options, $templateConfiguration);
        $this->assertEmpty($output);

        $output = \Yii::app()->twigRenderer->convertTwigToHtml('{{ imageSrc(existingInvalidFile) }}', $options, $templateConfiguration);
        $this->assertEmpty($output);

        $output = \Yii::app()->twigRenderer->convertTwigToHtml('{{ imageSrc(virtualPathWithTraversalInsideTheme) }}', $options, $templateConfiguration);
        $this->assertNotEmpty($output);

        $output = \Yii::app()->twigRenderer->convertTwigToHtml('{{ imageSrc(virtualPathWithTraversalOutsideTheme) }}', $options, $templateConfiguration);
        $this->assertEmpty($output);

        // This is hard to test as general files folder doesn't have any at time of running the test. But it has an index.html.
        // So, we use the "default" parameter of imageSrc.
        // If the file is not found at all, it returns the default value given by parameter.
        // On this case, the path exists but is not an image, so imageSrc is expected to return false.
        // We can't assert false as convertTwigToHtml transforms it into an empty string.
        // As it, we replace the "false" expected by imageSrc to an "OK".
        $output = \Yii::app()->twigRenderer->convertTwigToHtml('{{ imageSrc(virtualGeneralFile, "files/logo.png") is same as(false) ? "OK" : "" }}', $options, $templateConfiguration);
        $this->assertEquals("OK", $output);
    }

    /**
     * imageSrc() percent-encodes the file name, so the URL can be printed in HTML and CSS.
     * @return void
     */
    public function testImageSrcEncodesFileName()
    {
        $templateConfiguration = \Template::getInstance('fruity', null, null, false);
        $generalFilesDir = \Yii::app()->getConfig('userthemerootdir') . DIRECTORY_SEPARATOR . 'generalfiles';
        $imageFile = $generalFilesDir . DIRECTORY_SEPARATOR . "logo&co's (1).png";
        copy(\Yii::app()->getConfig('rootdir') . '/themes/survey/fruity/files/logo.png', $imageFile);
        try {
            $output = \Yii::app()->twigRenderer->convertTwigToHtml(
                '{{ imageSrc(logo) }}',
                ['logo' => "image::generalfiles::logo&co's (1).png"],
                $templateConfiguration
            );
            $this->assertStringEndsWith('/logo%26co%27s%20%281%29.png', $output);
        } finally {
            unlink($imageFile);
        }
    }

    /**
     * imageSrc() finds an image whose markup characters were HTML-encoded in the theme options.
     * @return void
     */
    public function testImageSrcFindsImageWithEncodedFileName()
    {
        $templateConfiguration = \Template::getInstance('fruity', null, null, false);
        $generalFile = \Yii::app()->getConfig('userthemerootdir') . '/generalfiles/Test "quoted" <b>.png';
        $themeFile = \Yii::app()->getConfig('rootdir') . '/themes/survey/vanilla/files/Test "quoted" <b>.png';
        copy(\Yii::app()->getConfig('rootdir') . '/themes/survey/fruity/files/logo.png', $generalFile);
        copy(\Yii::app()->getConfig('rootdir') . '/themes/survey/fruity/files/logo.png', $themeFile);
        try {
            $output = \Yii::app()->twigRenderer->convertTwigToHtml(
                '{{ imageSrc(virtual) }}|{{ imageSrc(relative) }}',
                [
                    'virtual' => 'image::generalfiles::Test &quot;quoted&quot; &lt;b&gt;.png',
                    'relative' => './files/Test &quot;quoted&quot; &lt;b&gt;.png',
                ],
                $templateConfiguration
            );
            $urls = explode('|', $output);
            $this->assertCount(2, $urls);
            foreach ($urls as $url) {
                $this->assertStringEndsWith('/Test%20%22quoted%22%20%3Cb%3E.png', $url);
            }
            // Saving the options again keeps the image instead of marking it as invalid
            \Yii::import('application.helpers.SurveyThemeHelper');
            $this->assertSame(
                'image::generalfiles::Test "quoted" <b>.png',
                \SurveyThemeHelper::sanitizePathInOption('image::generalfiles::Test &quot;quoted&quot; &lt;b&gt;.png', 'fruity')
            );
        } finally {
            unlink($generalFile);
            unlink($themeFile);
        }
    }

    /**
     * Issue #19572: A survey level configuration of a theme other than the survey theme
     * (e.g. set by a plugin in beforeSurveyPage) must inherit from the survey group
     * configuration of that same theme, not from the one of the survey theme.
     */
    public function testSurveyConfigurationOfOtherThemeInheritsFromSameTheme()
    {
        if (empty(self::$testSurvey)) {
            self::importSurvey(self::$surveysFolder . '/limesurvey_survey_666368.lss');
        }
        $this->assertNotEquals('bootswatch', self::$testSurvey->oOptions->template);

        $templateConfiguration = TemplateConfiguration::getInstanceFromSurveyId(self::$surveyId, 'bootswatch');
        $parentConfiguration = $templateConfiguration->getParentConfiguration();
        $templateConfiguration->delete();

        $this->assertEquals('bootswatch', $templateConfiguration->template_name);
        $this->assertEquals('bootswatch', $parentConfiguration->template_name);
    }
}
