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
 *                 'group' => 'Text questions',
 *             ],
 *         ]);
 *     }
 *
 * The keys of a definition and their defaults are in DEFAULTS, other keys are left out. A plugin type
 * code has 2 to 30 letters, digits or underscores and starts with a letter: Core types use one
 * character, so plugin types can't collide with them, and 30 is the length of the type column of the
 * questions table. A plugin can't replace a core type, and if two plugins add the same code, the first
 * one wins.
 */
class QuestionTypeRegistry
{
    /** @var string the plugin event that collects the question types of plugins */
    public const EVENT = 'listQuestionTypes';

    /** @var array<string, mixed> keys of a question type definition, with their default values */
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

    /** @var string pattern of a valid plugin question type code */
    private const PLUGIN_CODE_PATTERN = '/^[A-Za-z][A-Za-z0-9_]{1,29}$/';

    /**
     * @var array{subscriptions: mixed, types: array<string, array>}|null the question types added by plugins,
     *      collected once per request and again when the subscriptions to the event change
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
        return \QuestionType::coreModelsAttributes($language) + $this->getPluginTypes();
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
     * Return the valid question types added by plugins, with the missing keys filled from DEFAULTS. The
     * event is dispatched once per request, and again when the subscriptions to it change.
     *
     * @return array<string, array> type code => definition
     */
    private function getPluginTypes(): array
    {
        /** @var \LimeSurvey\PluginManager\PluginManager|null $pluginManager */
        $pluginManager = App()->getComponent('pluginManager');
        if (!$pluginManager) {
            // The console application can run without plugins
            return [];
        }
        $subscriptions = $pluginManager->getSubscriptions(self::EVENT);
        if (self::$pluginTypes === null || self::$pluginTypes['subscriptions'] !== $subscriptions) {
            $event = new PluginEvent(self::EVENT);
            $pluginManager->dispatchEvent($event);
            self::$pluginTypes = [
                'subscriptions' => $subscriptions,
                'types'         => $this->validatePluginTypes((array) $event->get('questionTypes')),
            ];
        }
        return self::$pluginTypes['types'];
    }

    /**
     * Keep the plugin question types with a valid code and definition, and fill in the missing keys.
     * Invalid types are left out and logged.
     *
     * @param array $pluginTypes type code => definition, as added by the plugins
     * @return array<string, array> type code => complete definition
     */
    private function validatePluginTypes(array $pluginTypes): array
    {
        $coreCodes = array_map('strval', array_keys(\QuestionType::coreModelsAttributes()));
        $types = [];
        foreach ($pluginTypes as $code => $definition) {
            $code = (string) $code;
            if (in_array($code, $coreCodes, true)) {
                $this->logInvalidType($code, 'a plugin can not replace a core question type');
                continue;
            }
            if (!preg_match(self::PLUGIN_CODE_PATTERN, $code)) {
                $this->logInvalidType($code, 'the code must have 2 to 30 letters, digits or underscores and start with a letter');
                continue;
            }
            if (!is_array($definition)) {
                $this->logInvalidType($code, 'the definition must be an array');
                continue;
            }
            // Only the known keys: QuestionType::applyToQuestion() sets each key as a model property
            $types[$code] = array_merge(
                self::DEFAULTS,
                array_intersect_key($definition, self::DEFAULTS),
                ['code' => $code]
            );
        }
        return $types;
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
