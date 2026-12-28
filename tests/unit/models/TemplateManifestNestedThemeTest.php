<?php

namespace ls\tests;

/**
 * Tests for moving up a user theme whose config.xml is in a nested folder,
 * which must never touch folders outside the user theme folder (#20918).
 */
class TemplateManifestNestedThemeTest extends TestBaseClass
{
    /** @var string Temporary base folder holding the theme root and a folder outside of it */
    private $baseDir;

    /** @var string Temporary user theme root */
    private $themeRootDir;

    /** @var string Original userthemerootdir setting */
    private $originalThemeRootDir;

    /**
     * Points the user theme root to an empty temporary folder.
     *
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->originalThemeRootDir = \Yii::app()->getConfig('userthemerootdir');
        $this->baseDir = \Yii::app()->getConfig('tempdir') . DIRECTORY_SEPARATOR . 'nestedthemetest_' . uniqid();
        $this->themeRootDir = $this->baseDir . DIRECTORY_SEPARATOR . 'themes';
        mkdir($this->themeRootDir, 0777, true);
        \Yii::app()->setConfig('userthemerootdir', $this->themeRootDir);
    }

    /**
     * Restores the user theme root and removes the temporary folders.
     *
     * @return void
     */
    public function tearDown(): void
    {
        \Yii::app()->setConfig('userthemerootdir', $this->originalThemeRootDir);
        rmdirr($this->baseDir);
        parent::tearDown();
    }

    /**
     * A theme imported with an extra folder level is still moved up and loaded.
     *
     * @return void
     */
    public function testNestedThemeFolderIsMovedUp()
    {
        $this->createFolderWithNestedConfig($this->themeRootDir . DIRECTORY_SEPARATOR . 'nestedtheme');

        $manifest = $this->loadManifest('nestedtheme');

        $themeDir = $this->themeRootDir . DIRECTORY_SEPARATOR . 'nestedtheme';
        $this->assertFileExists($themeDir . DIRECTORY_SEPARATOR . 'config.xml');
        $this->assertDirectoryDoesNotExist($themeDir . DIRECTORY_SEPARATOR . 'inner');
        $this->assertSame('vanilla', (string) $manifest->config->metadata->name);
    }

    /**
     * "." must not move or delete anything in the user theme root.
     *
     * @return void
     */
    public function testCurrentFolderNameDoesNotChangeThemeRoot()
    {
        $themeDir = $this->themeRootDir . DIRECTORY_SEPARATOR . 'nestedtheme';
        $this->createFolderWithNestedConfig($themeDir);
        file_put_contents($this->themeRootDir . DIRECTORY_SEPARATOR . 'keep.txt', 'keep');

        $this->assertManifestNotLoaded('.');

        $this->assertFileExists($this->themeRootDir . DIRECTORY_SEPARATOR . 'keep.txt');
        $this->assertFileExists($themeDir . DIRECTORY_SEPARATOR . 'keep.txt');
        $this->assertFileExists($themeDir . DIRECTORY_SEPARATOR . 'inner' . DIRECTORY_SEPARATOR . 'config.xml');
        $this->assertDirectoryDoesNotExist($this->themeRootDir . DIRECTORY_SEPARATOR . '._tmp');
    }

    /**
     * A name pointing outside the user theme root must not move or delete anything there.
     *
     * @return void
     */
    public function testFolderOutsideThemeRootIsNotChanged()
    {
        $victimDir = $this->baseDir . DIRECTORY_SEPARATOR . 'victim';
        $this->createFolderWithNestedConfig($victimDir);

        $this->assertManifestNotLoaded('..' . DIRECTORY_SEPARATOR . 'victim');

        $this->assertFileExists($victimDir . DIRECTORY_SEPARATOR . 'keep.txt');
        $this->assertFileExists($victimDir . DIRECTORY_SEPARATOR . 'inner' . DIRECTORY_SEPARATOR . 'config.xml');
        $this->assertFileDoesNotExist($victimDir . DIRECTORY_SEPARATOR . 'config.xml');
    }

    /**
     * Theme folder names are only accepted if they are a folder directly in a theme root.
     *
     * @return void
     */
    public function testThemeFolderNameValidation()
    {
        mkdir($this->themeRootDir . DIRECTORY_SEPARATOR . 'mytheme');
        mkdir($this->baseDir . DIRECTORY_SEPARATOR . 'victim');

        $this->assertTrue(\SurveyThemeHelper::isUserThemeSubfolder('mytheme'));
        foreach (['', '.', '..', '../victim', 'mytheme/..', 'mytheme/../mytheme', 'missing'] as $name) {
            $this->assertFalse(\SurveyThemeHelper::isUserThemeSubfolder($name), "Accepted '$name'");
        }

        // The theme folder lists are cached for the whole request, so they must not be built from the temporary root
        \Yii::app()->setConfig('userthemerootdir', $this->originalThemeRootDir);
        $this->assertTrue(\SurveyThemeHelper::isExistingThemeFolder('vanilla'));
        foreach (['', '.', '..', '../victim', 'vanilla/..', 'generalfiles', null, ['vanilla']] as $name) {
            $this->assertFalse(\SurveyThemeHelper::isExistingThemeFolder($name), 'Accepted ' . json_encode($name));
        }
    }

    /**
     * Creates a folder with a file at its top level and a theme config.xml one level below.
     *
     * @param string $dir the folder to create
     * @return void
     */
    private function createFolderWithNestedConfig($dir)
    {
        mkdir($dir . DIRECTORY_SEPARATOR . 'inner', 0777, true);
        file_put_contents($dir . DIRECTORY_SEPARATOR . 'keep.txt', 'keep');
        copy(
            \Yii::app()->getConfig('rootdir') . '/themes/survey/vanilla/config.xml',
            $dir . DIRECTORY_SEPARATOR . 'inner' . DIRECTORY_SEPARATOR . 'config.xml'
        );
    }

    /**
     * Loads the XML manifest of a theme the way the theme export does.
     *
     * @param string $name the theme name
     * @return \TemplateManifest
     */
    private function loadManifest($name)
    {
        $manifest = new \TemplateManifest(null);
        $manifest->setBasics($name);
        return $manifest;
    }

    /**
     * Asserts that no manifest can be loaded for the name.
     *
     * @param string $name the theme name
     * @return void
     */
    private function assertManifestNotLoaded($name)
    {
        $message = null;
        try {
            $this->loadManifest($name);
        } catch (\Exception $exception) {
            $message = $exception->getMessage();
        }
        $this->assertNotNull($message, "A manifest was loaded for '$name'");
        $this->assertStringContainsString("Can't find a manifest", $message);
    }
}
