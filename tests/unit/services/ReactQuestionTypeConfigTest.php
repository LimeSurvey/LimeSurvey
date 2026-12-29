<?php

namespace ls\tests;

use LimeSurvey\Models\Services\ReactQuestionTypeConfig;

/**
 * Tests the configuration of the editor question type selector: Categories, editor-only types and the
 * editor settings in the <metadata> of a question theme's config.xml.
 */
class ReactQuestionTypeConfigTest extends TestBaseClass
{
    /** @var string|null Temporary directory with a config.xml */
    private $directory;

    /**
     * Removes the temporary directory of the test.
     *
     * @return void
     */
    public function tearDown(): void
    {
        $this->removeDirectory();
        parent::tearDown();
    }

    /**
     * Removes the temporary directory with its config.xml, if there is one.
     *
     * @return void
     */
    private function removeDirectory(): void
    {
        if ($this->directory !== null) {
            @unlink($this->directory . '/config.xml');
            @rmdir($this->directory);
            $this->directory = null;
        }
    }

    /**
     * Writes a config.xml into a new temporary directory and returns its path.
     *
     * @param string|null $xml File content, null for no file
     * @return string Path of the config.xml, which doesn't exist when $xml is null
     */
    private function writeConfigFile(?string $xml): string
    {
        $this->directory = sys_get_temp_dir() . '/react-question-type-' . uniqid();
        mkdir($this->directory);
        $file = $this->directory . '/config.xml';
        if ($xml !== null) {
            file_put_contents($file, $xml);
        }
        return $file;
    }

    /**
     * Returns a config.xml with the given elements in its <metadata>.
     *
     * @param string $metadata XML of the editor elements
     * @return string Content of the config.xml
     */
    private function makeConfigXml(string $metadata): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><config><metadata>'
            . '<name>test_theme</name><questionType>L</questionType>'
            . $metadata
            . '</metadata></config>';
    }

    /**
     * The selector categories are returned in order, with titles that are not HTML-escaped.
     *
     * @return void
     */
    public function testCategoriesAreReturnedInOrder(): void
    {
        $categories = (new ReactQuestionTypeConfig())->getCategories();

        $this->assertSame(
            ['singleChoice', 'multipleChoice', 'rankingRating', 'datesData', 'text', 'number', 'array'],
            array_column($categories, 'name')
        );
        $this->assertSame(gT('Ranking & rating', 'unescaped'), $categories[2]['title']);
        $this->assertStringNotContainsString('&amp;', $categories[2]['title']);
        $this->assertSame('TableIcon', $categories[6]['icon']);
    }

    /**
     * Every selector category is accepted as editor category of a theme, so the list of category names
     * used for that check matches the categories.
     *
     * @return void
     */
    public function testEveryCategoryIsAcceptedAsThemeCategory(): void
    {
        $config = new ReactQuestionTypeConfig();
        foreach (array_column($config->getCategories(), 'name') as $categoryName) {
            $file = $this->writeConfigFile($this->makeConfigXml("<editorCategory>$categoryName</editorCategory>"));
            $this->assertSame($categoryName, $config->getThemeSettings($file)['category'] ?? null, $categoryName);
            $this->removeDirectory();
        }
    }

    /**
     * Every editor-only type has a type and a category of the selector.
     *
     * @return void
     */
    public function testEditorOnlyTypesHaveATypeAndAKnownCategory(): void
    {
        $config = new ReactQuestionTypeConfig();
        $categoryNames = array_column($config->getCategories(), 'name');

        $editorOnlyTypes = $config->getEditorOnlyTypes();
        $this->assertSame('RT', $editorOnlyTypes['rating']['type']);
        $this->assertTrue($editorOnlyTypes['rating']['devOnly']);
        foreach ($editorOnlyTypes as $name => $editorOnlyType) {
            $this->assertNotSame('', $editorOnlyType['type'], $name);
            $this->assertContains($editorOnlyType['category'], $categoryNames, $name);
        }
    }

    /**
     * Category, sort order, editor title and dev-only flag are read from the <metadata> of a config.xml.
     *
     * @return void
     */
    public function testThemeSettingsAreReadFromTheMetadata(): void
    {
        $file = $this->writeConfigFile($this->makeConfigXml(
            '<editorCategory> number </editorCategory><editorSortOrder>25</editorSortOrder>'
            . '<editorTitle>Fancy &amp; short</editorTitle><editorDevOnly>1</editorDevOnly>'
        ));

        $this->assertSame(
            ['category' => 'number', 'sortOrder' => 25, 'title' => 'Fancy & short', 'devOnly' => true],
            (new ReactQuestionTypeConfig())->getThemeSettings($file)
        );
    }

    /**
     * Without editor title, dev-only flag and a valid sort order, the title is empty, the theme is not
     * dev-only and it is sorted after the themes that declare a sort order.
     *
     * @return void
     */
    public function testOptionalThemeSettingsHaveDefaults(): void
    {
        $file = $this->writeConfigFile($this->makeConfigXml(
            '<editorCategory>text</editorCategory><editorSortOrder>first</editorSortOrder>'
            . '<editorDevOnly>0</editorDevOnly>'
        ));

        $this->assertSame(
            [
                'category' => 'text',
                'sortOrder' => ReactQuestionTypeConfig::DEFAULT_SORT_ORDER,
                'title' => '',
                'devOnly' => false,
            ],
            (new ReactQuestionTypeConfig())->getThemeSettings($file)
        );
    }

    /**
     * A theme without a category, or with a category the selector doesn't have, gets no editor settings.
     *
     * @return void
     */
    public function testThemeWithoutKnownCategoryGetsNoSettings(): void
    {
        $config = new ReactQuestionTypeConfig();

        $file = $this->writeConfigFile($this->makeConfigXml('<editorSortOrder>10</editorSortOrder>'));
        $this->assertNull($config->getThemeSettings($file));
        $this->removeDirectory();

        $file = $this->writeConfigFile($this->makeConfigXml('<editorCategory>unknownCategory</editorCategory>'));
        $this->assertNull($config->getThemeSettings($file));
    }

    /**
     * A missing or malformed config.xml gives no editor settings instead of an error.
     *
     * @return void
     */
    public function testMissingOrMalformedFileGivesNoSettings(): void
    {
        $config = new ReactQuestionTypeConfig();

        $this->assertNull($config->getThemeSettings($this->writeConfigFile(null)));
        $this->removeDirectory();

        $file = $this->writeConfigFile('<config><metadata><editorCategory>text</editorCategory>');
        $this->assertNull($config->getThemeSettings($file));
    }

    /**
     * Each config.xml is read once per instance.
     *
     * @return void
     */
    public function testThemeSettingsAreReadOncePerFile(): void
    {
        $config = new ReactQuestionTypeConfig();
        $file = $this->writeConfigFile($this->makeConfigXml('<editorCategory>text</editorCategory>'));
        $this->assertSame('text', $config->getThemeSettings($file)['category']);

        file_put_contents($file, $this->makeConfigXml('<editorCategory>number</editorCategory>'));

        $this->assertSame('text', $config->getThemeSettings($file)['category']);
    }
}
