<?php

namespace LimeSurvey\Models\Services;

use LimeSurvey\PluginManager\PluginEvent;

/**
 * One list of all question types: The core types and the types that plugins add with the
 * 'listQuestionTypes' event. Code that needs to know something about a question type asks this
 * registry instead of checking type codes itself.
 *
 * A plugin adds its question types like this:
 *
 *     $this->subscribe('listQuestionTypes');
 *     ...
 *     public function listQuestionTypes()
 *     {
 *         $this->getEvent()->append('questionTypes', [
 *             'demo_text' => [
 *                 'description' => 'Demo text',
 *                 'group'       => 'Text questions',
 *                 'import'      => 'DemoPlugin.questiontypes.*',
 *                 'renderer'    => 'RenderDemoText',
 *                 'dataSet'     => 'DataSetDemoText',
 *             ],
 *         ]);
 *     }
 *
 * A definition has two parts: The keys of DEFAULTS describe the type, QuestionType::modelsAttributes()
 * returns them. The keys of IMPLEMENTATION_DEFAULTS name the classes that implement it, getImplementation()
 * returns them. Other keys are left out.
 *
 * A plugin type code has 2 to 30 letters, digits or underscores and starts with a letter: Core types use
 * one character, so plugin types can't collide with them, and 30 is the length of the type column of the
 * questions table. A plugin can't replace a core type, and if two plugins add the same code, the first
 * one wins.
 */
class QuestionTypeRegistry
{
    /** @var string the plugin event that collects the question types of plugins */
    public const EVENT = 'listQuestionTypes';

    /** @var array<string, mixed> keys that describe a question type, with their default values */
    public const DEFAULTS = [
        'description'      => '',
        'group'            => '',
        'subquestions'     => 0,
        'other'            => false,
        'hasdefaultvalues' => 0,
        'assessable'       => 0,
        'answerscales'     => 0,
        'class'            => '',
    ];

    /**
     * @var array<string, null> keys that name the classes of a question type, with their default values:
     *      'import' is the Yii alias of the folder with the classes, imported before they are used,
     *      'renderer' renders the question in the survey (extends QuestionBaseRenderer),
     *      'dataSet' provides the question data to the editor (extends QuestionBaseDataSet)
     */
    public const IMPLEMENTATION_DEFAULTS = [
        'import'   => null,
        'renderer' => null,
        'dataSet'  => null,
    ];

    /** @var string pattern of a valid plugin question type code */
    private const PLUGIN_CODE_PATTERN = '/^[A-Za-z][A-Za-z0-9_]{1,29}$/';

    /** @var array<string, array> the core type definitions per language, see getCoreTypes() */
    private static array $coreTypes = [];

    /**
     * @var array{subscriptions: mixed, definitions: array<string, array>, implementations: array<string, array>}|null
     *      the question types added by plugins, collected once per request and again when the subscriptions
     *      to the event change
     */
    private static ?array $pluginTypes = null;

    /**
     * Return all question types: First the core types, then the types added by plugins.
     *
     * @param string|null $language the language of the core type descriptions, empty for the current language
     * @return array<string, array> type code => definition (the keys of DEFAULTS and 'code')
     */
    public function getAll(?string $language = ''): array
    {
        // The plugin types never use a core type code, see validatePluginTypes()
        return $this->getCoreTypes($language) + $this->getPluginTypes()['definitions'];
    }

    /**
     * Return the definition of one question type.
     *
     * @param string $code the question type code
     * @param string|null $language the language of the core type descriptions, empty for the current language
     * @return array|null the definition, or null if there is no question type with this code
     */
    public function get(string $code, ?string $language = ''): ?array
    {
        return $this->getAll($language)[$code] ?? null;
    }

    /**
     * Check if a question type exists.
     *
     * @param string $code the question type code
     * @return bool true if a core type or a plugin type has this code
     */
    public function has(string $code): bool
    {
        return $this->get($code) !== null;
    }

    /**
     * Return the classes that implement a question type.
     *
     * @param string $code the question type code
     * @return array{import: string|null, renderer: string|null, dataSet: string|null}|null the keys of
     *      IMPLEMENTATION_DEFAULTS, or null if there is no question type with this code
     */
    public function getImplementation(string $code): ?array
    {
        $coreImplementations = \QuestionType::coreImplementations();
        if (isset($coreImplementations[$code])) {
            return $coreImplementations[$code];
        }
        return $this->getPluginTypes()['implementations'][$code] ?? null;
    }

    /**
     * Return the core type definitions, built once per request for each language.
     *
     * @param string|null $language the language of the descriptions, empty for the current language
     * @return array<string, array> type code => definition
     */
    private function getCoreTypes(?string $language): array
    {
        // The descriptions depend on the language, the groups on the current application language
        $key = json_encode([$language, App()->getLanguage()]);
        if (!isset(self::$coreTypes[$key])) {
            self::$coreTypes[$key] = \QuestionType::coreModelsAttributes($language);
        }
        return self::$coreTypes[$key];
    }

    /**
     * Return the valid question types added by plugins, with the missing keys filled in. The event is
     * dispatched once per request, and again when the subscriptions to it change.
     *
     * @return array{definitions: array<string, array>, implementations: array<string, array>}
     *      type code => definition, and type code => implementation
     */
    private function getPluginTypes(): array
    {
        /** @var \LimeSurvey\PluginManager\PluginManager|null $pluginManager */
        $pluginManager = App()->getComponent('pluginManager');
        if (!$pluginManager) {
            // The console application can run without plugins
            return ['definitions' => [], 'implementations' => []];
        }
        $subscriptions = $pluginManager->getSubscriptions(self::EVENT);
        if (self::$pluginTypes === null || self::$pluginTypes['subscriptions'] !== $subscriptions) {
            $event = new PluginEvent(self::EVENT);
            $pluginManager->dispatchEvent($event);
            self::$pluginTypes = ['subscriptions' => $subscriptions]
                + $this->validatePluginTypes((array) $event->get('questionTypes'));
        }
        return self::$pluginTypes;
    }

    /**
     * Keep the plugin question types with a valid code and definition, and split each definition into
     * the description of the type and its implementation, with the missing keys filled in. Invalid types
     * are left out and logged.
     *
     * @param array $pluginTypes type code => definition, as added by the plugins
     * @return array{definitions: array<string, array>, implementations: array<string, array>}
     *      type code => definition, and type code => implementation
     */
    private function validatePluginTypes(array $pluginTypes): array
    {
        $coreCodes = array_map('strval', array_keys(\QuestionType::coreImplementations()));
        $definitions = [];
        $implementations = [];
        foreach ($pluginTypes as $code => $definition) {
            $code = (string) $code;
            if (in_array($code, $coreCodes, true)) {
                $this->logInvalidType($code, 'a plugin can not replace a core question type');
                continue;
            }
            if (!preg_match(self::PLUGIN_CODE_PATTERN, $code)) {
                $this->logInvalidType(
                    $code,
                    'the code must have 2 to 30 letters, digits or underscores and start with a letter'
                );
                continue;
            }
            if (!is_array($definition)) {
                $this->logInvalidType($code, 'the definition must be an array');
                continue;
            }
            $implementation = array_merge(
                self::IMPLEMENTATION_DEFAULTS,
                array_intersect_key($definition, self::IMPLEMENTATION_DEFAULTS)
            );
            $notStrings = array_filter($implementation, function ($value) {
                return $value !== null && !is_string($value);
            });
            if (!empty($notStrings)) {
                $this->logInvalidType($code, implode(', ', array_keys($notStrings)) . ' must be a string');
                continue;
            }
            // Only the known keys: QuestionType::applyToQuestion() sets each key as a model property
            $definitions[$code] = array_merge(
                self::DEFAULTS,
                array_intersect_key($definition, self::DEFAULTS),
                ['code' => $code]
            );
            $implementations[$code] = $implementation;
        }
        return ['definitions' => $definitions, 'implementations' => $implementations];
    }

    /**
     * Log a plugin question type that is left out.
     *
     * @param string $code the question type code
     * @param string $reason why the question type is left out
     * @return void
     */
    private function logInvalidType(string $code, string $reason): void
    {
        \Yii::log(
            sprintf('Question type "%s" added by a plugin is ignored: %s', $code, $reason),
            \CLogger::LEVEL_WARNING,
            'application.services.QuestionTypeRegistry'
        );
    }
}
