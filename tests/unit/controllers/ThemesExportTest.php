<?php

namespace ls\tests\controllers;

use ls\tests\DummyController;
use ls\tests\TestBaseClass;

/**
 * Tests for the survey theme export (#20918).
 */
class ThemesExportTest extends TestBaseClass
{
    /** @var string Temporary user theme root */
    private $themeRootDir;

    /** @var string Original userthemerootdir setting */
    private $originalThemeRootDir;

    /** @var \User[] Users created by the test */
    private $testUsers = [];

    /** @var DummyController Controller recording redirects */
    private $controller;

    /**
     * Points the user theme root to a temporary folder with a theme whose config.xml is nested.
     *
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();
        \Yii::import('application.controllers.admin.Themes', true);
        $this->originalThemeRootDir = \Yii::app()->getConfig('userthemerootdir');
        $this->themeRootDir = \Yii::app()->getConfig('tempdir') . DIRECTORY_SEPARATOR . 'themesexporttest_' . uniqid();
        mkdir($this->themeRootDir . DIRECTORY_SEPARATOR . 'nestedtheme' . DIRECTORY_SEPARATOR . 'inner', 0777, true);
        file_put_contents($this->themeRootDir . DIRECTORY_SEPARATOR . 'keep.txt', 'keep');
        copy(
            \Yii::app()->getConfig('rootdir') . '/themes/survey/vanilla/config.xml',
            $this->themeRootDir . DIRECTORY_SEPARATOR . 'nestedtheme' . DIRECTORY_SEPARATOR . 'inner' . DIRECTORY_SEPARATOR . 'config.xml'
        );
        \Yii::app()->setConfig('userthemerootdir', $this->themeRootDir);
        $this->controller = new DummyController('dummyid');
    }

    /**
     * Restores the user theme root and removes the test users and folders.
     *
     * @return void
     */
    public function tearDown(): void
    {
        \Yii::app()->setConfig('userthemerootdir', $this->originalThemeRootDir);
        rmdirr($this->themeRootDir);
        \Yii::app()->session['aFlashMessage'] = [];
        \Yii::app()->user->setId(1);
        foreach ($this->testUsers as $user) {
            \Permission::model()->deleteAllByAttributes(['uid' => $user->uid]);
            $user->delete();
        }
        parent::tearDown();
    }

    /**
     * A user without the export permission is redirected before the theme is loaded.
     *
     * @return void
     */
    public function testExportWithoutExportPermissionIsRefused()
    {
        $this->loginAs('theme_reader', ['templates' => ['read' => 'on']]);

        (new \Themes($this->controller))->templatezip('.');

        $this->assertArrayHasKey('redirect', $this->controller->lastAction, 'User without export permission was not redirected');
        $this->assertThemeRootUnchanged();
    }

    /**
     * Even with the export permission, a name that is not a theme folder is refused.
     *
     * @return void
     */
    public function testExportOfInvalidThemeNameIsRefused()
    {
        $this->loginAs('theme_exporter', ['templates' => ['read' => 'on', 'export' => 'on']]);

        foreach (['.', '..', '../' . basename($this->themeRootDir), 'nestedtheme/..'] as $name) {
            $code = null;
            try {
                (new \Themes($this->controller))->templatezip($name);
            } catch (\CHttpException $exception) {
                $code = $exception->statusCode;
            }
            $this->assertSame(404, $code, "Export of '$name' was not refused");
            $this->assertThemeRootUnchanged();
        }
    }

    /**
     * Asserts that nothing in the temporary theme root was moved or deleted.
     *
     * @return void
     */
    private function assertThemeRootUnchanged()
    {
        $this->assertFileExists($this->themeRootDir . DIRECTORY_SEPARATOR . 'keep.txt');
        $this->assertFileExists($this->themeRootDir . DIRECTORY_SEPARATOR . 'nestedtheme' . DIRECTORY_SEPARATOR . 'inner' . DIRECTORY_SEPARATOR . 'config.xml');
    }

    /**
     * Creates a user with the given global permissions and logs in as that user.
     *
     * @param string $prefix prefix of the user name
     * @param array $permissions global permissions, e.g. ['templates' => ['read' => 'on']]
     * @return void
     */
    private function loginAs($prefix, array $permissions)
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
        \Yii::app()->user->setId($user->uid);
    }
}
