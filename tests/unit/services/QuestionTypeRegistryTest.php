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

    /**
     * Remove the subscriptions of the test plugins.
     *
     * @return void
     */
    public function tearDown(): void
    {
        foreach ($this->plugins as $plugin) {
            \Yii::app()->getPluginManager()->unsubscribe($plugin, QuestionTypeRegistry::EVENT);
        }
        $this->plugins = [];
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
     * A plugin adds a question type: It is listed after the core types, with the missing keys filled in
     * and unknown keys left out, and QuestionType::modelsAttributes() lists it too. Its implementation is
     * kept apart from its description.
     *
     * @return void
     */
    public function testPluginAddsQuestionType(): void
    {
        $this->subscribeTestPlugin([
            'demo_text' => [
                'description'  => 'Demo text',
                'group'        => 'Text questions',
                'subquestions' => 1,
                'class'        => 'demo-text',
                'renderer'     => 'RenderDemoText',
                'unknownKey'   => 'left out',
            ],
        ]);
        $registry = new QuestionTypeRegistry();

        $types = $registry->getAll();
        $this->assertSame('demo_text', array_key_last($types), 'The plugin type comes after the core types');
        $this->assertSame(
            [
                'description'      => 'Demo text',
                'group'            => 'Text questions',
                'subquestions'     => 1,
                'other'            => false,
                'hasdefaultvalues' => 0,
                'assessable'       => 0,
                'answerscales'     => 0,
                'class'            => 'demo-text',
                'code'             => 'demo_text',
            ],
            $registry->get('demo_text')
        );
        $this->assertSame(
            ['import' => null, 'renderer' => 'RenderDemoText', 'dataSet' => null],
            $registry->getImplementation('demo_text')
        );
        $this->assertTrue($registry->has('demo_text'));
        $this->assertArrayHasKey('demo_text', \QuestionType::modelsAttributes());
        $this->assertSame('demo-text', \Question::getQuestionClass('demo_text'));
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
     * Plugin question types with an invalid code or definition are left out.
     *
     * @return void
     */
    public function testInvalidPluginTypesAreLeftOut(): void
    {
        $invalidCodes = ['Z', '1digit_first', 'has space', str_repeat('a', 31)];
        $pluginTypes = array_fill_keys($invalidCodes, ['description' => 'Invalid code']);
        $pluginTypes['no_array'] = 'Not an array';
        $pluginTypes['bad_renderer'] = ['renderer' => ['not', 'a', 'class name']];
        $pluginTypes[str_repeat('a', 30)] = ['description' => 'Longest valid code'];
        $this->subscribeTestPlugin($pluginTypes);

        $this->assertSame(
            [str_repeat('a', 30)],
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
        $this->subscribeTestPlugin(['demo_text' => ['description' => 'First plugin']]);
        $this->subscribeTestPlugin(['demo_text' => ['description' => 'Second plugin']]);

        $this->assertSame('First plugin', (new QuestionTypeRegistry())->get('demo_text')['description']);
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
     * Subscribe a test plugin that adds question types in the 'listQuestionTypes' event.
     *
     * @param array $questionTypes type code => definition, added by the plugin
     * @return void
     */
    private function subscribeTestPlugin(array $questionTypes): void
    {
        $plugin = new class (\Yii::app()->getPluginManager(), null) extends \PluginBase {
            /** @var array type code => definition */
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
                $event->append('questionTypes', $this->questionTypes);
            }
        };
        $plugin->questionTypes = $questionTypes;
        \Yii::app()->getPluginManager()->subscribe($plugin, QuestionTypeRegistry::EVENT, 'listQuestionTypes');
        $this->plugins[] = $plugin;
    }
}
