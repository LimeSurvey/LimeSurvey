<?php

namespace ls\tests;

use LimeSurvey\Models\Services\QuestionTypeRegistry;
use LimeSurvey\PluginManager\PluginEvent;

/**
 * The question type registry lists the core question types and the types that plugins add
 * with the 'listQuestionTypes' event.
 */
class QuestionTypeRegistryTest extends TestBaseClass
{
    /** @var \PluginBase[] the test plugins subscribed to the event */
    private $plugins = [];

    /** @var array<array{0: \iPlugin, 1: string}> the subscriptions of other plugins, set aside during a test */
    private $otherSubscriptions = [];

    /**
     * Set aside the subscriptions of other plugins to the event, e.g. of a plugin active in a development
     * installation or in Cloud, so the registry sees only the test plugins.
     *
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();
        $pluginManager = \Yii::app()->getPluginManager();
        $this->otherSubscriptions = $pluginManager->getSubscriptions(QuestionTypeRegistry::EVENT);
        foreach ($this->otherSubscriptions as [$plugin]) {
            $pluginManager->unsubscribe($plugin, QuestionTypeRegistry::EVENT);
        }
    }

    /**
     * Remove the subscriptions of the test plugins and restore the ones of the other plugins.
     *
     * @return void
     */
    public function tearDown(): void
    {
        $this->tearDownTestPlugins();
        $pluginManager = \Yii::app()->getPluginManager();
        foreach ($this->otherSubscriptions as [$plugin, $function]) {
            $pluginManager->subscribe($plugin, QuestionTypeRegistry::EVENT, $function);
        }
        $this->otherSubscriptions = [];
        parent::tearDown();
    }

    /**
     * Without plugins, the registry lists exactly the core question types.
     *
     * @return void
     */
    public function testWithoutPluginsListsTheCoreTypes(): void
    {
        $registry = new QuestionTypeRegistry();

        $this->assertSame(\QuestionType::coreModelsAttributes(), $registry->getAll());
        $this->assertCount(30, $registry->getAll());
        $this->assertSame(\QuestionType::coreModelsAttributes(), \QuestionType::modelsAttributes());
    }

    /**
     * The core question types are implemented by the classes of their folder in application/core/QuestionTypes,
     * and both core lists have the same types.
     *
     * @return void
     */
    public function testCoreImplementations(): void
    {
        $registry = new QuestionTypeRegistry();

        $this->assertSame(
            [
                'import'   => 'questiontypes.ShortFreeText.*',
                'renderer' => 'RenderShortFreeText',
                'dataSet'  => 'DataSetShortFreeText',
            ],
            $registry->getImplementation(\Question::QT_S_SHORT_FREE_TEXT)
        );
        $this->assertEqualsCanonicalizing(
            array_keys(\QuestionType::coreModelsAttributes()),
            array_keys(\QuestionType::coreImplementations()),
            'Both core lists have the same question types'
        );
        $this->assertNull($registry->getImplementation('unknown_type'));
    }

    /**
     * After importing the classes of a core question type, its renderer and data set classes exist.
     *
     * @return void
     */
    public function testEveryCoreTypeHasItsClasses(): void
    {
        foreach (\QuestionType::coreImplementations() as $code => $implementation) {
            \LoadQuestionTypes::load((string) $code);
            $this->assertTrue(
                is_subclass_of($implementation['renderer'], \QuestionBaseRenderer::class),
                "The renderer of question type $code exists"
            );
            $this->assertTrue(
                is_subclass_of($implementation['dataSet'], \QuestionBaseDataSet::class),
                "The data set of question type $code exists"
            );
        }
    }

    /**
     * Unknown question types keep their fallbacks: The generic CSS class, and an exception for the
     * renderer and the data set.
     *
     * @return void
     */
    public function testUnknownTypeFallbacks(): void
    {
        $this->assertSame('generic_question', \Question::getQuestionClass('unknown_type'));
        $this->assertSame('text-short', \Question::getQuestionClass(\Question::QT_S_SHORT_FREE_TEXT));

        $question = new \Question();
        try {
            $question->getRenderererObject([], 'unknown_type');
            $this->fail('No renderer for an unknown type');
        } catch (\InvalidArgumentException $exception) {
            $this->assertSame('Missing question type in getRenderererObject', $exception->getMessage());
        }
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Missing question type in getDataSetObject');
        $question->getDataSetObject('unknown_type');
    }

    /**
     * A plugin type whose renderer or data set class is missing (e.g. a typo), or doesn't extend the right base
     * class, gets the same exception as an unknown type: The survey shows the question without answer input
     * instead of failing on the missing class.
     *
     * @return void
     */
    public function testMissingOrWrongClassesAreInvalidArguments(): void
    {
        $this->subscribeTestPlugin([
            'demo_missing'    => [
                'renderer'   => 'RenderMissingDemoClass',
                'dataSet'    => 'DataSetMissingDemoClass',
                'storesLike' => \Question::QT_S_SHORT_FREE_TEXT,
            ],
            'demo_wrong_base' => [
                'import'     => 'questiontypes.ShortFreeText.*',
                'renderer'   => 'DataSetShortFreeText',
                'dataSet'    => 'RenderShortFreeText',
                'storesLike' => \Question::QT_S_SHORT_FREE_TEXT,
            ],
        ]);
        $question = new \Question();
        $calls = [
            'missing renderer'    => function () use ($question) {
                $question->getRenderererObject([], 'demo_missing');
            },
            'missing data set'    => function () use ($question) {
                $question->getDataSetObject('demo_missing');
            },
            'renderer of a wrong base class' => function () use ($question) {
                $question->getRenderererObject([], 'demo_wrong_base');
            },
            'data set of a wrong base class' => function () use ($question) {
                $question->getDataSetObject('demo_wrong_base');
            },
        ];
        foreach ($calls as $case => $call) {
            try {
                $call();
                $this->fail("No exception for the $case");
            } catch (\InvalidArgumentException $exception) {
                $this->assertStringContainsString('is missing or does not extend', $exception->getMessage(), $case);
            }
        }
    }

    /**
     * A plugin adds a question type: It is listed after the core types, with the missing keys filled in
     * (the data related ones from its storage type) and unknown keys left out, and
     * QuestionType::modelsAttributes() lists it too. Its implementation is kept apart from its description.
     *
     * @return void
     */
    public function testPluginAddsQuestionType(): void
    {
        $this->subscribeTestPlugin([
            'demo_text' => [
                'description' => 'Demo text',
                'group'       => 'Text questions',
                'class'       => 'demo-text',
                'renderer'    => 'RenderDemoText',
                'storesLike'  => \Question::QT_S_SHORT_FREE_TEXT,
                'unknownKey'  => 'left out',
            ],
        ]);
        $registry = new QuestionTypeRegistry();

        $types = $registry->getAll();
        $this->assertSame('demo_text', array_key_last($types), 'The plugin type comes after the core types');
        $this->assertSame(
            [
                'description'      => 'Demo text',
                'group'            => 'Text questions',
                'subquestions'     => 0,
                'other'            => false,
                'hasdefaultvalues' => 1,
                'assessable'       => 0,
                'answerscales'     => 0,
                'class'            => 'demo-text',
                'code'             => 'demo_text',
            ],
            $registry->get('demo_text')
        );
        $this->assertSame(
            [
                'import'          => null,
                'renderer'        => 'RenderDemoText',
                'dataSet'         => null,
                'storesLike'      => \Question::QT_S_SHORT_FREE_TEXT,
                'themeFolder'     => null,
                'answerFormatter' => null,
                'exportFormatter' => null,
            ],
            $registry->getImplementation('demo_text')
        );
        $this->assertSame(\Question::QT_S_SHORT_FREE_TEXT, $registry->getStorageType('demo_text'));
        $this->assertTrue($registry->has('demo_text'));
        $this->assertArrayHasKey('demo_text', \QuestionType::modelsAttributes());
        $this->assertSame('demo-text', \Question::getQuestionClass('demo_text'));
    }

    /**
     * A plugin type that stores its answers like a core type gets the data related settings of that type,
     * whatever the plugin says, and the core type as storage type.
     *
     * @return void
     */
    public function testPluginTypeStoresLikeCoreType(): void
    {
        $this->subscribeTestPlugin([
            'demo_long' => [
                'description'      => 'Demo long text',
                'subquestions'     => 1,
                'hasdefaultvalues' => 0,
                'storesLike'       => \Question::QT_T_LONG_FREE_TEXT,
            ],
        ]);
        $registry = new QuestionTypeRegistry();

        $longText = $registry->get(\Question::QT_T_LONG_FREE_TEXT);
        $demoLong = $registry->get('demo_long');
        foreach (['subquestions', 'other', 'hasdefaultvalues', 'assessable', 'answerscales'] as $key) {
            $this->assertSame($longText[$key], $demoLong[$key], "'$key' is the one of the long free text question");
        }
        $this->assertSame('Demo long text', $demoLong['description']);
        $this->assertSame(\Question::QT_T_LONG_FREE_TEXT, $registry->getStorageType('demo_long'));
        $this->assertSame(\Question::QT_S_SHORT_FREE_TEXT, $registry->getStorageType(\Question::QT_S_SHORT_FREE_TEXT));
        $this->assertSame('unknown_type', $registry->getStorageType('unknown_type'));
    }

    /**
     * A plugin can't replace a core question type.
     *
     * @return void
     */
    public function testPluginCanNotReplaceCoreType(): void
    {
        $this->subscribeTestPlugin([
            \Question::QT_S_SHORT_FREE_TEXT => ['description' => 'Replaced short free text'],
        ]);

        $this->assertSame(
            \QuestionType::coreModelsAttributes()[\Question::QT_S_SHORT_FREE_TEXT],
            (new QuestionTypeRegistry())->get(\Question::QT_S_SHORT_FREE_TEXT)
        );
    }

    /**
     * Plugin question types with an invalid code or definition are left out. A plugin type must store its answers
     * like a core text type: Core handles the answers of other core types with code that checks the type of the
     * question, e.g. a ranking when responses are saved, which a plugin type stored like them would break.
     *
     * @return void
     */
    public function testInvalidPluginTypesAreLeftOut(): void
    {
        $invalidCodes = ['Z', '1digit_first', 'has space', str_repeat('a', 31), "demo_newline\n"];
        $pluginTypes = array_fill_keys(
            $invalidCodes,
            ['description' => 'Invalid code', 'storesLike' => \Question::QT_S_SHORT_FREE_TEXT]
        );
        $pluginTypes['no_array'] = 'Not an array';
        $pluginTypes['bad_renderer'] = [
            'renderer'   => ['not', 'a', 'class name'],
            'storesLike' => \Question::QT_S_SHORT_FREE_TEXT,
        ];
        $pluginTypes['no_storage'] = ['description' => 'Without storesLike'];
        $pluginTypes['plugin_storage'] = ['storesLike' => 'demo_text'];
        $pluginTypes['ranking_storage'] = ['storesLike' => \Question::QT_R_RANKING];
        $pluginTypes['list_storage'] = ['storesLike' => \Question::QT_L_LIST];
        $pluginTypes['multi_storage'] = ['storesLike' => \Question::QT_M_MULTIPLE_CHOICE];
        $pluginTypes[str_repeat('a', 30)] = [
            'description' => 'Longest valid code',
            'storesLike'  => \Question::QT_S_SHORT_FREE_TEXT,
        ];
        $pluginTypes['long_storage'] = ['storesLike' => \Question::QT_T_LONG_FREE_TEXT];
        $pluginTypes['huge_storage'] = ['storesLike' => \Question::QT_U_HUGE_FREE_TEXT];
        $this->subscribeTestPlugin($pluginTypes);

        $this->assertSame(
            [str_repeat('a', 30), 'long_storage', 'huge_storage'],
            array_keys(array_diff_key((new QuestionTypeRegistry())->getAll(), \QuestionType::coreModelsAttributes()))
        );
    }

    /**
     * If two plugins add the same question type code, the first one wins.
     *
     * @return void
     */
    public function testFirstPluginWinsForTheSameCode(): void
    {
        $this->subscribeTestPlugin(
            ['demo_text' => ['description' => 'First plugin', 'storesLike' => \Question::QT_S_SHORT_FREE_TEXT]]
        );
        $this->subscribeTestPlugin(
            ['demo_text' => ['description' => 'Second plugin', 'storesLike' => \Question::QT_S_SHORT_FREE_TEXT]]
        );

        $this->assertSame('First plugin', (new QuestionTypeRegistry())->get('demo_text')['description']);
    }

    /**
     * A plugin can ask the registry while it adds its question types, e.g. for the CSS class of a core type: It
     * gets the core types, and the event isn't dispatched again.
     *
     * @return void
     */
    public function testPluginCanAskTheRegistryDuringTheEvent(): void
    {
        $dispatches = 0;
        $classDuringEvent = null;
        $typesDuringEvent = null;
        $this->subscribeTestPlugin(
            function () use (&$dispatches, &$classDuringEvent, &$typesDuringEvent) {
                $dispatches++;
                $classDuringEvent = \Question::getQuestionClass(\Question::QT_S_SHORT_FREE_TEXT);
                $typesDuringEvent = array_keys((new QuestionTypeRegistry())->getAll());
                return ['demo_text' => ['description' => 'Demo text', 'storesLike' => \Question::QT_S_SHORT_FREE_TEXT]];
            }
        );

        $this->assertTrue((new QuestionTypeRegistry())->has('demo_text'));
        $this->assertSame(1, $dispatches);
        $this->assertSame('text-short', $classDuringEvent);
        $this->assertSame(
            array_keys(\QuestionType::coreModelsAttributes()),
            $typesDuringEvent,
            'During the event, the registry has the core types only'
        );
    }

    /**
     * An unknown question type code has no definition.
     *
     * @return void
     */
    public function testUnknownTypeHasNoDefinition(): void
    {
        $registry = new QuestionTypeRegistry();

        $this->assertNull($registry->get('unknown_type'));
        $this->assertFalse($registry->has('unknown_type'));
    }

    /**
     * A plugin translates the descriptions of its question types into the language the event names, by
     * default the application language, so the registry asks it again for another language, and keeps the
     * types of each language.
     *
     * @return void
     */
    public function testPluginTypesAreDescribedInTheCurrentLanguage(): void
    {
        $dispatches = 0;
        $this->subscribeTestPlugin(function (string $language) use (&$dispatches) {
            $dispatches++;
            return [
                'demo_text' => [
                    'description' => 'Demo text ' . $language,
                    'storesLike'  => \Question::QT_S_SHORT_FREE_TEXT,
                ],
            ];
        });
        $registry = new QuestionTypeRegistry();
        $language = \Yii::app()->getLanguage();
        try {
            \Yii::app()->setLanguage('en');
            $this->assertSame('Demo text en', $registry->get('demo_text')['description']);
            \Yii::app()->setLanguage('de');
            $this->assertSame('Demo text de', $registry->get('demo_text')['description']);
            \Yii::app()->setLanguage('en');
            $this->assertSame('Demo text en', $registry->get('demo_text')['description']);
            $this->assertSame(2, $dispatches, 'The event is dispatched once per language');
        } finally {
            \Yii::app()->setLanguage($language);
        }
    }

    /**
     * Asked for another language than the application language, the registry describes the plugin types in
     * that language, like the core types.
     *
     * @return void
     */
    public function testPluginTypesAreDescribedInTheRequestedLanguage(): void
    {
        $this->subscribeTestPlugin(function (string $language) {
            return [
                'demo_text' => [
                    'description' => 'Demo text ' . $language,
                    'storesLike'  => \Question::QT_S_SHORT_FREE_TEXT,
                ],
            ];
        });
        $registry = new QuestionTypeRegistry();
        $language = \Yii::app()->getLanguage();
        try {
            \Yii::app()->setLanguage('en');
            $this->assertSame('Demo text de', $registry->getAll('de')['demo_text']['description']);
            $this->assertSame(
                \QuestionType::coreModelsAttributes('de')[\Question::QT_S_SHORT_FREE_TEXT]['description'],
                $registry->getAll('de')[\Question::QT_S_SHORT_FREE_TEXT]['description'],
                'The core types are described in the same language'
            );
            $this->assertSame('Demo text en', $registry->get('demo_text')['description'], 'By default the current language');
            $this->assertSame('en', \Yii::app()->getLanguage(), 'The application language is unchanged');
        } finally {
            \Yii::app()->setLanguage($language);
        }
    }

    /**
     * A plugin type can give the text of its stored answers with a static method. Without one, or when it
     * can't be called or fails, the registry returns null, and the answer is shown like the answers of the
     * storesLike type.
     *
     * @return void
     */
    public function testPluginTypeFormatsItsAnswers(): void
    {
        $this->subscribeTestPlugin([
            'demo_text'   => [
                'storesLike'      => \Question::QT_T_LONG_FREE_TEXT,
                'answerFormatter' => self::class . '::formatDemoAnswer',
            ],
            'demo_plain'  => ['storesLike' => \Question::QT_T_LONG_FREE_TEXT],
            'demo_broken' => [
                'storesLike'      => \Question::QT_T_LONG_FREE_TEXT,
                'answerFormatter' => self::class . '::missingMethod',
            ],
            'demo_failing' => [
                'storesLike'      => \Question::QT_T_LONG_FREE_TEXT,
                'answerFormatter' => self::class . '::failingFormatter',
            ],
        ]);
        $registry = new QuestionTypeRegistry();

        $this->assertSame(
            'Demo answer in de of Q12: stored value',
            $registry->formatAnswer('demo_text', 'stored value', 'de', ['fieldname' => 'Q12'])
        );
        $this->assertNull($registry->formatAnswer('demo_plain', 'stored value', 'de'));
        $this->assertNull($registry->formatAnswer('demo_broken', 'stored value', 'de'));
        $this->assertNull($registry->formatAnswer('demo_failing', 'stored value', 'de'), 'A failing formatter is ignored');
        $this->assertNull($registry->formatAnswer(\Question::QT_T_LONG_FREE_TEXT, 'stored value', 'de'));
        $this->assertNull($registry->formatAnswer('unknown_type', 'stored value', 'de'));
    }

    /**
     * A plugin type can give the exported value of its stored answers with a static method, also for a question
     * that wasn't shown (null). Without one, or when it can't be called or fails, the registry returns null, and
     * the answer is exported like the answers of the storesLike type.
     *
     * @return void
     */
    public function testPluginTypeFormatsItsExportedAnswers(): void
    {
        $this->subscribeTestPlugin([
            'demo_text'   => [
                'storesLike'      => \Question::QT_T_LONG_FREE_TEXT,
                'exportFormatter' => self::class . '::formatDemoExportAnswer',
            ],
            'demo_plain'  => ['storesLike' => \Question::QT_T_LONG_FREE_TEXT],
            'demo_broken' => [
                'storesLike'      => \Question::QT_T_LONG_FREE_TEXT,
                'exportFormatter' => self::class . '::missingMethod',
            ],
            'demo_failing' => [
                'storesLike'      => \Question::QT_T_LONG_FREE_TEXT,
                'exportFormatter' => self::class . '::failingFormatter',
            ],
        ]);
        $registry = new QuestionTypeRegistry();

        $this->assertSame(
            'Exported in de of Q12: stored value',
            $registry->formatExportAnswer('demo_text', 'stored value', 'de', ['fieldname' => 'Q12'])
        );
        $this->assertSame(
            'Exported in de of Q12: not shown',
            $registry->formatExportAnswer('demo_text', null, 'de', ['fieldname' => 'Q12'])
        );
        $this->assertNull($registry->formatExportAnswer('demo_plain', 'stored value', 'de'));
        $this->assertNull($registry->formatExportAnswer('demo_broken', 'stored value', 'de'));
        $this->assertNull(
            $registry->formatExportAnswer('demo_failing', 'stored value', 'de'),
            'A failing formatter is ignored'
        );
        $this->assertNull($registry->formatExportAnswer(\Question::QT_T_LONG_FREE_TEXT, 'stored value', 'de'));
        $this->assertNull($registry->formatExportAnswer('unknown_type', 'stored value', 'de'));
    }

    /**
     * The export formatter of the 'demo_text' type in testPluginTypeFormatsItsExportedAnswers().
     *
     * @param string|null $value the stored answer, null if the question wasn't shown
     * @param string $language the language of the text
     * @param array $field the field of the answer
     * @return string the exported value, with the language and the field name
     */
    public static function formatDemoExportAnswer(?string $value, string $language, array $field): string
    {
        return sprintf('Exported in %s of %s: %s', $language, $field['fieldname'] ?? '', $value ?? 'not shown');
    }

    /**
     * The formatter of the 'demo_failing' types in the formatter tests: It fails like a plugin with a bug.
     *
     * @return string never, it throws
     * @throws \RuntimeException always
     */
    public static function failingFormatter(): string
    {
        throw new \RuntimeException('The demo formatter failed');
    }

    /**
     * The answer formatter of the 'demo_text' type in testPluginTypeFormatsItsAnswers().
     *
     * @param string $value the stored answer
     * @param string $language the language of the text
     * @param array $field the field of the answer
     * @return string the answer text, with the language and the field name
     */
    public static function formatDemoAnswer(string $value, string $language, array $field): string
    {
        return sprintf('Demo answer in %s of %s: %s', $language, $field['fieldname'] ?? '', $value);
    }

    /**
     * The theme folder of a plugin type is absolute: A relative one is relative to the root directory, the
     * folder of the application folder.
     *
     * @return void
     */
    public function testThemeFolderIsAbsolute(): void
    {
        $this->subscribeTestPlugin([
            'demo_relative' => [
                'themeFolder' => 'tests/tmp/missing_theme_folder',
                'storesLike'  => \Question::QT_S_SHORT_FREE_TEXT,
            ],
            'demo_absolute' => [
                'themeFolder' => '/var/missing_theme_folder',
                'storesLike'  => \Question::QT_S_SHORT_FREE_TEXT,
            ],
            'demo_none'     => ['storesLike' => \Question::QT_S_SHORT_FREE_TEXT],
        ]);
        $registry = new QuestionTypeRegistry();
        $rootDir = str_replace('\\', '/', dirname(\Yii::app()->getBasePath()));

        $this->assertSame($rootDir . '/tests/tmp/missing_theme_folder', $registry->getThemeFolder('demo_relative'));
        $this->assertSame('/var/missing_theme_folder', $registry->getThemeFolder('demo_absolute'));
        $this->assertNull($registry->getThemeFolder('demo_none'));
        $this->assertNull($registry->getThemeFolder(\Question::QT_S_SHORT_FREE_TEXT));
    }

    /**
     * The installed base theme of a plugin type gets the data related settings of the type definition, even
     * if its config.xml says otherwise: Here the type stores like short free text, without subquestions and
     * 'other', but the config.xml has both.
     *
     * @return void
     */
    public function testInstalledThemeHasTheSettingsOfTheDefinition(): void
    {
        $themeFolder = self::$tempFolder . '/question_types/demo_settings';
        $this->writeThemeFolder($themeFolder, 'demo_settings', [
            '<subquestions>0</subquestions>' => '<subquestions>1</subquestions><other>1</other>',
        ]);
        try {
            $this->subscribeTestPlugin([
                'demo_settings' => ['storesLike' => \Question::QT_S_SHORT_FREE_TEXT, 'themeFolder' => $themeFolder],
            ]);
            (new QuestionTypeRegistry())->getAll();

            $theme = \QuestionTheme::model()->findByAttributes(['question_type' => 'demo_settings', 'extends' => '']);
            $this->assertNotNull($theme, 'The base theme is installed');
            $settings = json_decode($theme->settings, true);
            $this->assertSame('0', $settings['subquestions']);
            $this->assertFalse($settings['other']);
            $this->assertSame('1', $settings['hasdefaultvalues'], 'Short free text has default values');
            $this->assertSame('text-short', $settings['class'], 'Settings that are not about the data are kept');
            $this->assertSame(\Question::QT_S_SHORT_FREE_TEXT, $settings['storesLike'], 'The storage type is kept');
        } finally {
            \QuestionTheme::model()->deleteAllByAttributes(['question_type' => 'demo_settings']);
            @unlink($themeFolder . '/config.xml');
            @rmdir($themeFolder);
            @rmdir(dirname($themeFolder));
        }
    }

    /**
     * When a plugin update changes its type, the installed base theme gets the new settings: Here the type
     * stored like short free text first, then like long free text. Data related settings that an older version
     * wrote differently are corrected too.
     *
     * @return void
     */
    public function testInstalledThemeFollowsAChangedDefinition(): void
    {
        $themeFolder = self::$tempFolder . '/question_types/demo_changed';
        $this->writeThemeFolder($themeFolder, 'demo_changed', []);
        try {
            $this->subscribeTestPlugin([
                'demo_changed' => ['storesLike' => \Question::QT_S_SHORT_FREE_TEXT, 'themeFolder' => $themeFolder],
            ]);
            (new QuestionTypeRegistry())->getAll();
            $theme = \QuestionTheme::model()->findByAttributes(['question_type' => 'demo_changed', 'extends' => '']);
            $settings = json_decode($theme->settings, true);
            $settings['subquestions'] = '1';
            \QuestionTheme::model()->updateByPk($theme->id, ['settings' => json_encode($settings)]);
            // The plugin update: Another subscription, like in the next request after the update
            $this->tearDownTestPlugins();
            $this->subscribeTestPlugin([
                'demo_changed' => ['storesLike' => \Question::QT_T_LONG_FREE_TEXT, 'themeFolder' => $themeFolder],
            ]);
            (new QuestionTypeRegistry())->getAll();

            $themes = \QuestionTheme::model()->findAllByAttributes(
                ['question_type' => 'demo_changed', 'extends' => '']
            );
            $this->assertCount(1, $themes, 'The theme is updated, not installed again');
            $settings = json_decode($themes[0]->settings, true);
            $this->assertSame(\Question::QT_T_LONG_FREE_TEXT, $settings['storesLike']);
            $this->assertSame('0', $settings['subquestions']);
        } finally {
            \QuestionTheme::model()->deleteAllByAttributes(['question_type' => 'demo_changed']);
            @unlink($themeFolder . '/config.xml');
            @rmdir($themeFolder);
            @rmdir(dirname($themeFolder));
        }
    }

    /**
     * Without its plugin, a type keeps the storage type its base theme saved, so its answers can still be
     * read. A type without base theme, or without storesLike in it, stores itself.
     *
     * @return void
     */
    public function testStorageTypeIsKeptWithoutThePlugin(): void
    {
        $themeFolder = self::$tempFolder . '/question_types/demo_kept';
        $this->writeThemeFolder($themeFolder, 'demo_kept', []);
        try {
            $this->subscribeTestPlugin([
                'demo_kept' => ['storesLike' => \Question::QT_S_SHORT_FREE_TEXT, 'themeFolder' => $themeFolder],
            ]);
            (new QuestionTypeRegistry())->getAll();
            $this->tearDownTestPlugins();

            $registry = new QuestionTypeRegistry();
            $this->assertFalse($registry->has('demo_kept'), 'The plugin is gone');
            $this->assertTrue($registry->hasBaseTheme('demo_kept'));
            $this->assertSame(\Question::QT_S_SHORT_FREE_TEXT, $registry->getStorageType('demo_kept'));
            $this->assertFalse($registry->hasBaseTheme('demo_never_installed'));
            $this->assertSame('demo_never_installed', $registry->getStorageType('demo_never_installed'));
        } finally {
            \QuestionTheme::model()->deleteAllByAttributes(['question_type' => 'demo_kept']);
            @unlink($themeFolder . '/config.xml');
            @rmdir($themeFolder);
            @rmdir(dirname($themeFolder));
        }
    }

    /**
     * When a parallel request installed the base theme of a plugin type in the meantime, the theme isn't installed
     * again as a theme that extends the type: There stays one base theme.
     *
     * @return void
     */
    public function testParallelInstallKeepsOneBaseTheme(): void
    {
        $themeFolder = self::$tempFolder . '/question_types/demo_parallel';
        $this->writeThemeFolder($themeFolder, 'demo_parallel', []);
        try {
            $this->subscribeTestPlugin([
                'demo_parallel' => ['storesLike' => \Question::QT_S_SHORT_FREE_TEXT, 'themeFolder' => $themeFolder],
            ]);
            $registry = new QuestionTypeRegistry();
            // The first request installs the base theme
            $registry->getAll();
            // The parallel request had not found it, and installs it too
            $method = new \ReflectionMethod(QuestionTypeRegistry::class, 'installTheme');
            $method->setAccessible(true);
            $method->invoke(
                $registry,
                'demo_parallel',
                $themeFolder,
                $registry->get('demo_parallel'),
                $registry->getImplementation('demo_parallel')
            );

            $themes = \QuestionTheme::model()->findAllByAttributes(['question_type' => 'demo_parallel']);
            $this->assertCount(1, $themes);
            $this->assertSame('', (string) $themes[0]->extends);
        } finally {
            \QuestionTheme::model()->deleteAllByAttributes(['question_type' => 'demo_parallel']);
            @unlink($themeFolder . '/config.xml');
            @rmdir($themeFolder);
            @rmdir(dirname($themeFolder));
        }
    }

    /**
     * The base theme of a plugin type is not installed from a theme folder outside the root directory: The
     * installed theme stores its path relative to the root directory, and its question attributes are read from
     * there. The type itself stays registered.
     *
     * @return void
     */
    public function testThemeFolderOutsideTheRootIsNotInstalled(): void
    {
        $themeFolder = sys_get_temp_dir() . '/ls_question_types_' . uniqid() . '/demo_outside';
        $this->writeThemeFolder($themeFolder, 'demo_outside', []);
        try {
            $this->subscribeTestPlugin([
                'demo_outside' => ['storesLike' => \Question::QT_S_SHORT_FREE_TEXT, 'themeFolder' => $themeFolder],
            ]);
            $registry = new QuestionTypeRegistry();

            $this->assertTrue($registry->has('demo_outside'));
            $this->assertFalse($registry->hasBaseTheme('demo_outside'));
        } finally {
            \QuestionTheme::model()->deleteAllByAttributes(['question_type' => 'demo_outside']);
            @unlink($themeFolder . '/config.xml');
            @rmdir($themeFolder);
            @rmdir(dirname($themeFolder));
        }
    }

    /**
     * When parallel requests installed the base theme of a plugin type more than once, the copies are deleted
     * and the theme with the lowest ID is kept.
     *
     * @return void
     */
    public function testDuplicateBaseThemesAreRemoved(): void
    {
        $ids = [];
        try {
            for ($copy = 0; $copy < 3; $copy++) {
                $theme = new \QuestionTheme();
                $theme->setAttributes(\QuestionTheme::getMetaDataArray([
                    'name'         => 'demo_duplicate',
                    'questionType' => 'demo_duplicate',
                    'extends'      => '',
                    'xml_path'     => 'tests/tmp/demo_duplicate',
                    'title'        => 'Demo duplicate',
                    'creationDate' => '2026-12-01',
                    'version'      => '1.0',
                    'apiVersion'   => '1',
                    'description'  => '',
                    'type'         => 'question_theme',
                    'coreTheme'    => 1,
                ]), false);
                $this->assertTrue($theme->save(false), 'Saved like a parallel request would');
                $ids[] = (int) $theme->id;
            }
            $method = new \ReflectionMethod(QuestionTypeRegistry::class, 'removeDuplicateThemes');
            $method->setAccessible(true);
            $method->invoke(new QuestionTypeRegistry(), 'demo_duplicate');

            $remaining = array_map(function ($theme) {
                return (int) $theme->id;
            }, \QuestionTheme::model()->findAllByAttributes(['question_type' => 'demo_duplicate']));
            $this->assertSame([min($ids)], $remaining);
        } finally {
            \QuestionTheme::model()->deleteAllByAttributes(['question_type' => 'demo_duplicate']);
        }
    }

    /**
     * Write a theme folder with the config.xml of short free text for a plugin question type.
     *
     * @param string $folder the theme folder
     * @param string $code the question type code
     * @param array<string, string> $replacements more replacements in the config.xml: search => replace
     * @return void
     */
    private function writeThemeFolder(string $folder, string $code, array $replacements): void
    {
        if (!is_dir($folder)) {
            mkdir($folder, 0777, true);
        }
        $xml = file_get_contents(
            \Yii::app()->getConfig('rootdir') . '/application/views/survey/questions/answer/shortfreetext/config.xml'
        );
        $replacements += [
            '<name>shortfreetext</name>'   => '<name>' . $code . '</name>',
            '<questionType>S</questionType>' => '<questionType>' . $code . '</questionType>',
        ];
        file_put_contents($folder . '/config.xml', strtr($xml, $replacements));
    }

    /**
     * Remove the subscriptions of the test plugins, like deactivating them.
     *
     * @return void
     */
    private function tearDownTestPlugins(): void
    {
        $pluginManager = \Yii::app()->getPluginManager();
        foreach ($this->plugins as $plugin) {
            $pluginManager->unsubscribe($plugin, QuestionTypeRegistry::EVENT);
        }
        $this->plugins = [];
    }

    /**
     * Subscribe a test plugin that adds question types in the 'listQuestionTypes' event.
     *
     * @param array|\Closure $questionTypes type code => definition, added by the plugin, or a function that
     *      returns them each time the event is dispatched: It gets the 'language' parameter of the event
     * @return void
     */
    private function subscribeTestPlugin($questionTypes): void
    {
        $plugin = new class (\Yii::app()->getPluginManager(), null) extends \PluginBase {
            /** @var array|\Closure type code => definition, or a function that returns them */
            public $questionTypes = [];

            /**
             * Nothing to initialize: The test subscribes the plugin itself.
             *
             * @return void
             */
            public function init()
            {
            }

            /**
             * Add the question types of this test plugin.
             *
             * @return void
             */
            public function listQuestionTypes()
            {
                /** @var PluginEvent $event */
                $event = $this->getEvent();
                $questionTypes = $this->questionTypes;
                $event->append(
                    'questionTypes',
                    $questionTypes instanceof \Closure ? $questionTypes((string) $event->get('language')) : $questionTypes
                );
            }
        };
        $plugin->questionTypes = $questionTypes;
        \Yii::app()->getPluginManager()->subscribe($plugin, QuestionTypeRegistry::EVENT, 'listQuestionTypes');
        $this->plugins[] = $plugin;
    }
}
