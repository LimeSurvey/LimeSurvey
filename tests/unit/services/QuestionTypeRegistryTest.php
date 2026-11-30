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
     * A plugin adds a question type: It is listed after the core types, with the missing keys filled in
     * and unknown keys left out, and QuestionType::modelsAttributes() lists it too.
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
                'renderer'     => 'NotAKnownKey',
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
                'class'            => '',
                'code'             => 'demo_text',
            ],
            $registry->get('demo_text')
        );
        $this->assertTrue($registry->has('demo_text'));
        $this->assertArrayHasKey('demo_text', \QuestionType::modelsAttributes());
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
