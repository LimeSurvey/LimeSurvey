<?php

namespace ls\tests\controllers;

use ls\tests\TestBaseClass;
use ThemeOptionsController;
use TemplateConfiguration;

/**
 * Tests for ThemeOptionsController.
 */
class ThemeOptionsControllerTest extends TestBaseClass
{
    /**
     * @var ThemeOptionsController Controller recording the rendered partials instead of rendering them
     */
    private $controller;

    /**
     * @var \User[] Users created by the test
     */
    private $testUsers = [];

    /**
     * Creates the controller with rendering stubbed out.
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();
        \Yii::import('application.controllers.ThemeOptionsController', true);
        // Rendering needs a full HTTP request context, which unit tests don't have
        $this->controller = new class ('themeOptions') extends ThemeOptionsController {
            /** @var array[] Data passed to each renderPartial() call */
            public $renderedPartials = [];

            public function renderPartial($view, $data = null, $return = false, $processOutput = false)
            {
                $this->renderedPartials[] = $data;
                return '';
            }

            /**
             * Renders nothing: The theme options page needs a full HTTP request context.
             * @param string $view the view name
             * @param array|null $data the view data
             * @param bool $return whether the output is returned
             * @return string an empty string
             */
            public function render($view, $data = null, $return = false)
            {
                return '';
            }
        };
        \Yii::app()->setController($this->controller);
    }

    /**
     * Deletes the test users and their permissions.
     * @return void
     */
    public function tearDown(): void
    {
        $_POST = [];
        \Yii::app()->session['aFlashMessage'] = [];
        \Yii::app()->user->setId(1);
        foreach ($this->testUsers as $user) {
            \Permission::model()->deleteAllByAttributes(['uid' => $user->uid]);
            $user->delete();
        }
        $this->controller = null;
        parent::tearDown();
    }

    /**
     * A user who can update themes, but not delete them, can't uninstall
     * themes through the massive action (#18538).
     * @return void
     */
    public function testUninstallMultipleWithoutDeletePermissionIsRefused()
    {
        $user = $this->createTestUser('theme_updater', [
            'templates' => ['read' => 'on', 'update' => 'on'],
        ]);
        \Yii::app()->user->setId($user->uid);
        $theme = $this->getDefaultThemeConfiguration();

        $this->uninstallMultiple([$theme->id]);

        $this->assertEmpty($this->controller->renderedPartials, 'Uninstall results were rendered without delete permission');
        $this->assertNotNull(TemplateConfiguration::model()->findByPk($theme->id), 'Theme was uninstalled');
        $flashMessages = \Yii::app()->session['aFlashMessage'];
        $this->assertNotEmpty($flashMessages, 'No error message was set');
        $this->assertSame('error', end($flashMessages)['type']);
    }

    /**
     * A user with the delete permission passes the permission check. The
     * default theme itself is protected and reported as not uninstalled.
     * @return void
     */
    public function testUninstallMultipleWithDeletePermissionKeepsDefaultTheme()
    {
        $user = $this->createTestUser('theme_deleter', [
            'templates' => ['read' => 'on', 'delete' => 'on'],
        ]);
        \Yii::app()->user->setId($user->uid);
        $theme = $this->getDefaultThemeConfiguration();

        $this->uninstallMultiple([$theme->id]);

        $this->assertCount(1, $this->controller->renderedPartials, 'Uninstall results were not rendered');
        $results = $this->controller->renderedPartials[0]['aResults'];
        $this->assertArrayHasKey($theme->id, $results);
        $this->assertFalse($results[$theme->id]['result']);
        $this->assertNotNull(TemplateConfiguration::model()->findByPk($theme->id), 'Default theme was uninstalled');
    }

    /**
     * Installing a survey theme only accepts names of existing theme folders (#20918).
     * @return void
     */
    public function testImportManifestWithInvalidThemeNameIsRefused()
    {
        $user = $this->createTestUser('theme_installer', [
            'templates' => ['read' => 'on', 'update' => 'on'],
        ]);
        \Yii::app()->user->setId($user->uid);
        // A temporary theme root keeps the real user themes safe if the check ever fails
        $originalThemeRootDir = \Yii::app()->getConfig('userthemerootdir');
        $themeRootDir = \Yii::app()->getConfig('tempdir') . DIRECTORY_SEPARATOR . 'importmanifesttest_' . uniqid();
        mkdir($themeRootDir . DIRECTORY_SEPARATOR . 'nestedtheme' . DIRECTORY_SEPARATOR . 'inner', 0777, true);
        file_put_contents($themeRootDir . DIRECTORY_SEPARATOR . 'keep.txt', 'keep');
        copy(
            \Yii::app()->getConfig('rootdir') . '/themes/survey/vanilla/config.xml',
            $themeRootDir . DIRECTORY_SEPARATOR . 'nestedtheme' . DIRECTORY_SEPARATOR . 'inner' . DIRECTORY_SEPARATOR . 'config.xml'
        );
        \Yii::app()->setConfig('userthemerootdir', $themeRootDir);

        try {
            foreach (['.', '..', '../' . basename($themeRootDir), 'nestedtheme/..'] as $name) {
                $_POST = ['templatename' => $name, 'theme' => 'surveytheme'];
                $code = null;
                try {
                    $this->controller->actionImportManifest();
                } catch (\CHttpException $exception) {
                    $code = $exception->statusCode;
                }
                $this->assertSame(404, $code, "Installing '$name' was not refused");
                $this->assertFileExists($themeRootDir . DIRECTORY_SEPARATOR . 'keep.txt');
                $this->assertFileExists($themeRootDir . DIRECTORY_SEPARATOR . 'nestedtheme' . DIRECTORY_SEPARATOR . 'inner' . DIRECTORY_SEPARATOR . 'config.xml');
            }
        } finally {
            \Yii::app()->setConfig('userthemerootdir', $originalThemeRootDir);
            rmdirr($themeRootDir);
        }
    }

    /**
     * A survey owner who may not update the theme can still change the variation (which changes the theme's file
     * list), and the option values they save can't add markup to the survey pages.
     * @return void
     */
    public function testUpdateSurveyByOwnerWithoutThemePermissionIsSanitized()
    {
        $user = $this->createTestUser('survey_owner', ['surveys' => ['create' => 'on']]);
        $filesCss = ['add' => ['css/theme.css', 'css/variations/theme_apple.css']];
        $model = $this->saveSurveyThemeOptionsAs($user, [
            'files_css' => json_encode($filesCss),
            'options' => json_encode(['thememode' => 'light" data-test="<b>quoted</b> & more']),
        ]);

        $this->assertSame($filesCss, json_decode((string) $model->files_css, true), 'The variation was not saved');
        $options = json_decode((string) $model->options, true);
        $this->assertSame(
            'light&quot; data-test=&quot;&lt;b&gt;quoted&lt;/b&gt; &amp; more',
            $options['thememode'],
            'The option value was not HTML-encoded'
        );
    }

    /**
     * The path of an existing image saved by a survey owner who may not update the theme is kept as it is,
     * so an image with special characters in its file name is still found.
     * @return void
     */
    public function testUpdateSurveyByOwnerWithoutThemePermissionKeepsImagePath()
    {
        $user = $this->createTestUser('survey_owner', ['surveys' => ['create' => 'on']]);
        $logoPath = "image::survey::logo&co's.png";
        $model = $this->saveSurveyThemeOptionsAs($user, function ($surveyId) {
            $imageDir = \Yii::app()->getConfig('uploaddir') . '/surveys/' . $surveyId . '/images/';
            if (!is_dir($imageDir)) {
                mkdir($imageDir, 0777, true);
            }
            copy(\Yii::app()->getConfig('rootdir') . '/themes/survey/fruity/files/logo.png', $imageDir . "logo&co's.png");
            return ['options' => json_encode(['brandlogofile' => "image::survey::logo&co's.png"])];
        });

        $this->assertSame($logoPath, json_decode((string) $model->options, true)['brandlogofile']);
    }

    /**
     * A user who may update the theme keeps setting its file lists and option values as before.
     * @return void
     */
    public function testUpdateSurveyByThemeEditorKeepsFilesAndOptions()
    {
        $user = $this->createTestUser('theme_editor', [
            'surveys' => ['create' => 'on'],
            'templates' => ['read' => 'on', 'update' => 'on'],
        ]);
        $model = $this->saveSurveyThemeOptionsAs($user, [
            'files_js' => json_encode(['add' => ['scripts/theme.js', 'scripts/custom.js']]),
            'options' => json_encode(['thememode' => 'dark & <b>light</b>']),
        ]);

        $this->assertSame(['add' => ['scripts/theme.js', 'scripts/custom.js']], json_decode((string) $model->files_js, true));
        $this->assertSame('dark & <b>light</b>', json_decode((string) $model->options, true)['thememode']);
    }

    /**
     * Saves the theme options of a survey owned by the given user through the controller, with the HTML filter on.
     * @param \User $user The survey owner, who saves the options
     * @param array|callable $postedAttributes The posted TemplateConfiguration attributes, or a function getting
     *                                         the survey ID and returning them
     * @return TemplateConfiguration The saved theme options, read again from the database
     */
    private function saveSurveyThemeOptionsAs(\User $user, $postedAttributes): TemplateConfiguration
    {
        self::importSurvey(self::$surveysFolder . DIRECTORY_SEPARATOR . 'limesurvey_survey_143933.lss');
        $surveyId = self::$surveyId;
        \Survey::model()->updateByPk($surveyId, ['owner_id' => $user->uid]);
        \Survey::model()->resetCache();
        $filterXssHtml = \Yii::app()->getConfig('filterxsshtml');
        \Yii::app()->setConfig('filterxsshtml', true);
        \Yii::app()->user->setId($user->uid);
        \Yii::app()->session['loginID'] = $user->uid;
        try {
            $_GET['surveyid'] = $surveyId;
            $_POST['TemplateConfiguration'] = is_callable($postedAttributes) ? $postedAttributes($surveyId) : $postedAttributes;
            $this->controller->actionUpdateSurvey();
            $model = TemplateConfiguration::model()->findByAttributes(['sid' => $surveyId]);
            $this->assertNotNull($model, 'The survey theme options were not saved');
            return $model;
        } finally {
            unset($_GET['surveyid']);
            \Yii::app()->setConfig('filterxsshtml', $filterXssHtml);
            \Yii::app()->user->setId(1);
            \Yii::app()->session['loginID'] = 1;
            // No assertion here: It would hide the failure of the test itself
            self::$testSurvey->delete();
            self::$testSurvey = null;
            rmdirr(\Yii::app()->getConfig('uploaddir') . '/surveys/' . $surveyId);
        }
    }

    /**
     * Runs the "Uninstall" massive action for survey themes.
     * @param int[] $themeIds Ids of the theme configurations to uninstall
     * @return void
     */
    private function uninstallMultiple(array $themeIds)
    {
        $_POST = [
            'sItems' => json_encode($themeIds),
            'grididvalue' => 'themeoptions-grid',
        ];
        $this->controller->actionUninstallMultiple();
    }

    /**
     * Returns the global configuration of the default survey theme.
     * @return TemplateConfiguration
     */
    private function getDefaultThemeConfiguration()
    {
        $theme = TemplateConfiguration::model()->findByAttributes(
            ['template_name' => \Yii::app()->getConfig('defaulttheme')],
            'sid IS NULL AND gsid IS NULL AND uid IS NULL'
        );
        $this->assertNotNull($theme, 'Default theme configuration not found');
        return $theme;
    }

    /**
     * Creates a user with the given global permissions.
     * @param string $prefix Prefix of the user name
     * @param array $permissions Global permissions, e.g. ['templates' => ['read' => 'on']]
     * @return \User
     */
    private function createTestUser($prefix, array $permissions = [])
    {
        $userName = $prefix . '_' . uniqid();
        $user = self::createUserWithPermissions([
            'users_name' => $userName,
            'full_name' => $userName,
            'email' => $userName . '@example.org',
            'lang' => 'auto',
            'password' => 'testpassword123',
        ], $permissions);
        $this->testUsers[] = $user;
        return $user;
    }
}
