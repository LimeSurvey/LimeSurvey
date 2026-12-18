<?php

namespace ls\tests\unit\api\command;

use LimeSurvey\Api\Command\Request\Request;
use LimeSurvey\Api\Command\Response\ResponseFactory;
use LimeSurvey\Api\Command\V1\QuestionTypeList;
use LimeSurvey\Models\Services\ReactQuestionTypeConfig;
use ls\tests\TestBaseClass;
use QuestionTheme;

/**
 * Tests the question-types REST command: Installed question themes with the editor settings of their
 * config.xml, plus the editor-only question types.
 */
class QuestionTypeListTest extends TestBaseClass
{
    /**
     * Runs the command and returns the response data.
     *
     * @param ReactQuestionTypeConfig|null $config Editor question type configuration, defaults to the real one
     * @return array<string, mixed> Response data with the categories and question types
     */
    private function runCommand(?ReactQuestionTypeConfig $config = null): array
    {
        $command = new QuestionTypeList(new ResponseFactory(), $config ?? new ReactQuestionTypeConfig());
        $data = $command->run(new Request([]))->getData();
        $this->assertTrue($data['success']);
        return $data;
    }

    /**
     * Returns a title as the command returns it: Translated into the current language, not HTML-escaped.
     * The translation catalog can change a text even in English (e.g. "List (Radio)" becomes "List (radio)").
     *
     * @param string $title Title as written in the question theme or the editor configuration
     * @return string Expected title
     */
    private function translated(string $title): string
    {
        return gT($title, 'unescaped');
    }

    /**
     * Saves a copy of a core question theme as custom theme.
     *
     * @param string $coreThemeName Name of the core theme to copy
     * @param array<string, mixed> $attributes Attributes that differ from the core theme
     * @return QuestionTheme The saved custom theme
     */
    private function saveCustomTheme(string $coreThemeName, array $attributes): QuestionTheme
    {
        $coreTheme = QuestionTheme::model()->findByAttributes(
            ['name' => $coreThemeName],
            ['order' => 'core_theme DESC, id ASC']
        );
        $this->assertNotNull($coreTheme);
        // Saved as active record, which casts core_theme for the database (tinyint, boolean or bit)
        $customTheme = new QuestionTheme();
        $customTheme->setAttributes($coreTheme->getAttributes(), false);
        $customTheme->id = null;
        $customTheme->core_theme = 0;
        $customTheme->setAttributes($attributes, false);
        $this->assertTrue($customTheme->save(false));
        return $customTheme;
    }

    /**
     * Every installed question theme is returned with its type and visibility.
     *
     * @return void
     */
    public function testEveryInstalledThemeIsReturnedWithItsType(): void
    {
        $questionTypes = $this->runCommand()['questionTypes'];

        /** @var QuestionTheme[] $questionThemes */
        $questionThemes = QuestionTheme::model()->findAllByAttributes(['core_theme' => true]);
        $this->assertNotEmpty($questionThemes);
        foreach ($questionThemes as $questionTheme) {
            $this->assertArrayHasKey($questionTheme->name, $questionTypes);
            $questionType = $questionTypes[$questionTheme->name];
            $this->assertSame($questionTheme->question_type, $questionType['type']);
            $this->assertSame($questionTheme->visible === 'Y', $questionType['visible']);
            $this->assertFalse($questionType['editorOnly']);
        }
    }

    /**
     * The editor title of the theme's config.xml wins, without one the theme title is used.
     *
     * @return void
     */
    public function testEditorTitleWinsOverThemeTitle(): void
    {
        $questionTypes = $this->runCommand()['questionTypes'];

        $this->assertSame($this->translated('Short text'), $questionTypes['shortfreetext']['title']);
        $this->assertSame(
            $this->translated('List (Radio)'),
            $questionTypes['listradio']['title'],
            'Without an editor title, the theme title is used'
        );
        $this->assertSame($this->translated('Huge free text'), $questionTypes['hugefreetext']['title']);
    }

    /**
     * Themes with editor settings get their category, order and dev-only flag, others have no category.
     *
     * @return void
     */
    public function testThemesGetCategoryAndOrderFromTheirConfig(): void
    {
        $data = $this->runCommand();
        $questionTypes = $data['questionTypes'];

        $this->assertSame((new ReactQuestionTypeConfig())->getCategories(), $data['categories']);
        $this->assertSame('text', $questionTypes['longfreetext']['category']);
        $this->assertSame(20, $questionTypes['longfreetext']['sortOrder']);
        $this->assertFalse($questionTypes['longfreetext']['devOnly']);
        $this->assertTrue($questionTypes['ranking']['devOnly']);
        $this->assertNull($questionTypes['hugefreetext']['category'], 'Themes without editor settings are not offered');
        $this->assertNull($questionTypes['hugefreetext']['sortOrder']);
        $this->assertFalse($questionTypes['hugefreetext']['devOnly']);
    }

    /**
     * The editor-only types are added with their type, title and flags.
     *
     * @return void
     */
    public function testEditorOnlyTypeIsAdded(): void
    {
        $rating = $this->runCommand()['questionTypes']['rating'];

        $this->assertSame('RT', $rating['type']);
        $this->assertSame($this->translated('Rating'), $rating['title']);
        $this->assertSame('rankingRating', $rating['category']);
        $this->assertTrue($rating['editorOnly']);
        $this->assertTrue($rating['devOnly']);
    }

    /**
     * An editor-only type doesn't replace an installed question theme with the same name.
     *
     * @return void
     */
    public function testInstalledThemeWinsOverEditorOnlyTypeWithTheSameName(): void
    {
        $config = new class extends ReactQuestionTypeConfig {
            /**
             * Returns an editor-only type named like the core theme listradio.
             *
             * @return array<string, array<string, mixed>> Editor-only types keyed by name
             */
            public function getEditorOnlyTypes(): array
            {
                return [
                    'listradio' => [
                        'type' => 'XX',
                        'title' => 'Other',
                        'category' => 'text',
                        'sortOrder' => 1,
                        'devOnly' => true,
                    ],
                ];
            }
        };

        $listradio = $this->runCommand($config)['questionTypes']['listradio'];

        $this->assertSame('L', $listradio['type']);
        $this->assertFalse($listradio['editorOnly']);
    }

    /**
     * A custom theme whose xml_path is absolute gets the editor settings of its own config.xml.
     *
     * @return void
     */
    public function testCustomThemeGetsTheSettingsOfItsOwnConfig(): void
    {
        $directory = sys_get_temp_dir() . '/react-question-type-theme-' . uniqid();
        mkdir($directory);
        file_put_contents(
            $directory . '/config.xml',
            '<?xml version="1.0" encoding="UTF-8"?><config><metadata><name>react_test_buttons</name>'
            . '<questionType>L</questionType><editorCategory>singleChoice</editorCategory>'
            . '<editorSortOrder>15</editorSortOrder><editorTitle>Test buttons</editorTitle></metadata></config>'
        );
        $customTheme = $this->saveCustomTheme('bootstrap_buttons', [
            'name' => 'react_test_buttons',
            'title' => 'Theme title',
            'xml_path' => $directory,
        ]);

        try {
            $questionType = $this->runCommand()['questionTypes']['react_test_buttons'];
        } finally {
            $customTheme->delete();
            @unlink($directory . '/config.xml');
            @rmdir($directory);
        }

        $this->assertSame('singleChoice', $questionType['category']);
        $this->assertSame(15, $questionType['sortOrder']);
        $this->assertSame($this->translated('Test buttons'), $questionType['title']);
        $this->assertFalse($questionType['coreTheme']);
    }

    /**
     * A custom theme reusing the name of a core theme for another question type doesn't replace the core theme.
     *
     * @return void
     */
    public function testCoreThemeWinsOverCustomThemeWithTheSameName(): void
    {
        $customTheme = $this->saveCustomTheme('bootstrap_buttons', [
            'question_type' => 'M',
            'extends' => 'M',
            'title' => 'Custom buttons',
        ]);

        try {
            $questionTypes = $this->runCommand()['questionTypes'];
        } finally {
            $customTheme->delete();
        }

        $this->assertSame('L', $questionTypes['bootstrap_buttons']['type']);
        $this->assertSame($this->translated('Single choice buttons'), $questionTypes['bootstrap_buttons']['title']);
    }

    /**
     * The editor's bundled question types (used in demo mode, storybook, tests and while the API loads) match
     * what the command returns for a default installation: Same categories, and the same category, order,
     * title and flags for every question type the selector offers. Custom themes installed in the test
     * database and the base themes of plugin types are left out, they are not part of a default installation.
     *
     * @return void
     */
    public function testEditorFixtureMatchesTheCommand(): void
    {
        $fixtureFile = \Yii::app()->getConfig('rootdir') . '/editor/src/helpers/data/question-types.json';
        $fixture = json_decode((string) file_get_contents($fixtureFile), true);
        $this->assertIsArray($fixture, 'The fixture is valid JSON');
        $data = $this->runCommand();

        $this->assertSame(array_column($fixture['categories'], 'name'), array_column($data['categories'], 'name'));
        $this->assertSame(array_column($fixture['categories'], 'icon'), array_column($data['categories'], 'icon'));
        foreach ($fixture['categories'] as $index => $category) {
            $this->assertSame($this->translated($category['title']), $data['categories'][$index]['title']);
        }

        $offeredInFixture = array_filter($fixture['questionTypes'], function (array $questionType) {
            return $questionType['category'] !== null;
        });
        $offeredByCommand = array_filter($data['questionTypes'], function (array $questionType) {
            // The base themes of plugin types are core themes too, but not part of a default installation
            $isPluginType = !$questionType['editorOnly']
                && !isset(\QuestionType::coreImplementations()[$questionType['type']]);
            return $questionType['category'] !== null && $questionType['coreTheme'] && !$isPluginType;
        });
        $this->assertEqualsCanonicalizing(array_keys($offeredInFixture), array_keys($offeredByCommand));

        foreach ($offeredInFixture as $name => $questionType) {
            $actual = $offeredByCommand[$name];
            $this->assertSame(
                [
                    'type' => $questionType['type'],
                    'title' => $this->translated($questionType['title']),
                    'category' => $questionType['category'],
                    'sortOrder' => $questionType['sortOrder'],
                    'devOnly' => $questionType['devOnly'],
                    'editorOnly' => $questionType['editorOnly'],
                ],
                [
                    'type' => $actual['type'],
                    'title' => $actual['title'],
                    'category' => $actual['category'],
                    'sortOrder' => $actual['sortOrder'],
                    'devOnly' => $actual['devOnly'],
                    'editorOnly' => $actual['editorOnly'],
                ],
                $name
            );
        }
    }
}
