<?php

namespace LimeSurvey\Models\Services;

use LimeSurvey\PluginManager\PluginEvent;

/**
 * One list of all question types: The core types and the types that plugins add with the
 * 'listQuestionTypes' event. Code that needs to know something about a question type asks this
 * registry instead of checking type codes itself.
 *
 * A plugin adds its question types like this, here a type that works like the core short text type:
 *
 *     $this->subscribe('listQuestionTypes');
 *     ...
 *     public function listQuestionTypes()
 *     {
 *         $event = $this->getEvent();
 *         $event->append('questionTypes', [
 *             'my_short_text' => [
 *                 'description'    => $this->gT('My short text', 'unescaped', $event->get('language')),
 *                 'group'          => 'Text questions',
 *                 'import'         => 'questiontypes.ShortFreeText.*',
 *                 'renderer'       => 'RenderShortFreeText',
 *                 'dataSet'        => 'DataSetShortFreeText',
 *                 'storesLike'     => \Question::QT_S_SHORT_FREE_TEXT,
 *             ],
 *         ]);
 *     }
 *
 * The event has the parameter 'language': The plugin writes the descriptions in this language.
 *
 * Every plugin type stores its answers like a core text type ('storesLike', see STORAGE_TYPES).
 *
 * A definition has two parts: The keys of DEFAULTS describe the type, QuestionType::modelsAttributes()
 * returns them. The keys of IMPLEMENTATION_DEFAULTS say how it is implemented, getImplementation()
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
     * @var array<string, null> keys that say how a question type is implemented, with their default values:
     *      'import' is the Yii alias of the folder with the classes, imported before they are used,
     *      'renderer' renders the question in the survey (extends QuestionBaseRenderer),
     *      'dataSet' provides the question data to the editor (extends QuestionBaseDataSet),
     *      'storesLike' is the code of the core type whose answers are stored the same way, required and one of
     *      STORAGE_TYPES, see getStorageType(),
     *      'themeFolder' is the folder with the config.xml of the base question theme of the type, absolute or
     *      relative to the root directory, and inside it: The installed theme stores its path relative to the
     *      root directory, see getThemeFolder() and installThemes(). Like a core theme, this
     *      config.xml declares where the new editor offers the type (editorCategory, editorSortOrder), see
     *      ReactQuestionTypeConfig,
     *      'answerFormatter' is a static method ('Class::method') that returns a stored answer as plain text for
     *      the response view, the notifications and the printable answers, see formatAnswer(),
     *      'exportFormatter' is a static method ('Class::method') that returns the value of a stored answer in
     *      the response exports, see formatExportAnswer()
     */
    public const IMPLEMENTATION_DEFAULTS = [
        'import'          => null,
        'renderer'        => null,
        'dataSet'         => null,
        'storesLike'      => null,
        'themeFolder'     => null,
        'answerFormatter' => null,
        'exportFormatter' => null,
    ];

    /**
     * @var string[] the core types a plugin type can store its answers like ('storesLike'): The text types, whose
     *      answers core handles through the field map alone. Other core types have more code of their own that
     *      checks the type of the question, e.g. a ranking when responses are saved, entered, imported and
     *      exported, so the answers of a plugin type stored like them would break there. Another core type can be
     *      added once all its code uses getStorageType(), with tests.
     */
    public const STORAGE_TYPES = [
        \Question::QT_S_SHORT_FREE_TEXT,
        \Question::QT_T_LONG_FREE_TEXT,
        \Question::QT_U_HUGE_FREE_TEXT,
    ];

    /**
     * @var string key of the settings of the base question theme of a plugin type that keeps its 'storesLike':
     *      The theme stays installed when the plugin is deactivated, so the answers of the type can still be
     *      read, see getStorageType()
     */
    private const THEME_STORES_LIKE_KEY = 'storesLike';

    /**
     * @var string[] keys of DEFAULTS that depend on how the answers are stored: A plugin type that stores its
     *      answers like a core type gets the values of that core type
     */
    private const DATA_KEYS = ['subquestions', 'other', 'hasdefaultvalues', 'assessable', 'answerscales'];

    /** @var string pattern of a valid plugin question type code */
    private const PLUGIN_CODE_PATTERN = '/^[A-Za-z][A-Za-z0-9_]{1,29}\z/';

    /** @var array<string, array> the core type definitions per language, see getCoreTypes() */
    private static array $coreTypes = [];

    /**
     * @var array{subscriptions: mixed, languages: array<string, array{definitions: array<string, array>, implementations: array<string, array>}>}|null
     *      the question types added by plugins per language (the plugins translate their descriptions),
     *      collected once per request and language, and again when the subscriptions to the event change
     */
    private static ?array $pluginTypes = null;

    /**
     * @var bool true while the plugins are asked for their question types: A plugin that asks the registry
     *      during the event (e.g. for the CSS class of a core type) gets the core types only, instead of
     *      dispatching the event again and again
     */
    private static bool $collectingPluginTypes = false;

    /**
     * @var array<string, string> type code => storage type, for the types that no active plugin adds, read from
     *      their base question theme once per request, see getStorageType()
     */
    private static array $storedStorageTypes = [];

    /**
     * Return all question types: First the core types, then the types added by plugins.
     *
     * @param string|null $language the language of the core type descriptions, empty for the current language
     * @return array<string, array> type code => definition (the keys of DEFAULTS and 'code')
     */
    public function getAll(?string $language = ''): array
    {
        // The plugin types never use a core type code, see validatePluginTypes()
        return $this->getCoreTypes($language) + $this->getPluginTypes($language)['definitions'];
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
     * @return array<string, string|null>|null the keys of IMPLEMENTATION_DEFAULTS (a core type has only 'import',
     *      'renderer' and 'dataSet'), or null if there is no question type with this code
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
     * Return the class that implements one part of a question type, e.g. its renderer, after importing the classes
     * of the type: A plugin can name a class with a typo or a wrong import alias, so the class is checked, and the
     * callers handle an InvalidArgumentException (e.g. the survey shows the question without answer input) instead
     * of the error of creating a class that doesn't exist.
     *
     * @param string $code the question type code
     * @param string $key the implementation key of the class, 'renderer' or 'dataSet'
     * @param string $baseClass the class it must extend
     * @return string|null the class name, or null if the type is unknown or names no class for this key
     * @throws \InvalidArgumentException If the classes of the type can't be imported, or the class can't be loaded
     *      or doesn't extend $baseClass
     */
    public function getImplementationClass(string $code, string $key, string $baseClass): ?string
    {
        \LoadQuestionTypes::load($code);
        $className = $this->getImplementation($code)[$key] ?? null;
        if (!is_string($className) || $className === '') {
            return null;
        }
        // @: For a class that doesn't exist, the Yii autoloader includes a file that doesn't exist either, which
        // would be a warning before the exception
        if (!@class_exists($className) || !is_subclass_of($className, $baseClass)) {
            throw new \InvalidArgumentException(
                sprintf(
                    'The class "%s" of question type "%s" is missing or does not extend %s',
                    $className,
                    $code,
                    $baseClass
                )
            );
        }
        return $className;
    }

    /**
     * Check if the survey can show a question of this type with its answer input: The type exists and its renderer
     * can be loaded. The survey shows any other question without answer input, and the expression manager doesn't
     * make it mandatory, see retrieveAnswers().
     *
     * @param string $code the question type code
     * @return bool true if the renderer of the type can be used
     */
    public function canBeRendered(string $code): bool
    {
        if (isset(\QuestionType::coreImplementations()[$code])) {
            // Core classes always exist: The expression manager checks every type of the survey, without loading them
            return true;
        }
        try {
            return $this->getImplementationClass($code, 'renderer', \QuestionBaseRenderer::class) !== null;
        } catch (\InvalidArgumentException $exception) {
            return false;
        }
    }

    /**
     * Return the core question type whose answers are stored like the answers of this question type: The
     * response columns, the expression manager, the exports and the statistics handle the question like a
     * question of that type. For a core type and an unknown type, it's the type itself.
     *
     * A type that no active plugin adds, e.g. the type of a deactivated plugin, keeps the 'storesLike' its
     * base question theme saved when the plugin was active: The response table still has the columns of
     * that core type, so its answers can still be read, exported and used in conditions.
     *
     * @param string $code the question type code
     * @return string the code of the type that stores the answers
     */
    public function getStorageType(string $code): string
    {
        $implementations = $this->getPluginTypes()['implementations'];
        if (isset($implementations[$code])) {
            return $implementations[$code]['storesLike'];
        }
        if (isset(\QuestionType::coreImplementations()[$code])) {
            return $code;
        }
        if (!isset(self::$storedStorageTypes[$code])) {
            self::$storedStorageTypes[$code] = $this->getStoredStorageType($code);
        }
        return self::$storedStorageTypes[$code];
    }

    /**
     * Check if a question type has a base question theme: Every core type has one, and so has a plugin type
     * with a 'themeFolder', also after its plugin was deactivated (see installThemes()).
     *
     * @param string $code the question type code
     * @return bool true if the base question theme is installed
     */
    public function hasBaseTheme(string $code): bool
    {
        return \QuestionTheme::model()->exists(
            'question_type = :question_type AND extends = :extends',
            [':question_type' => $code, ':extends' => '']
        );
    }

    /**
     * Return the folder with the config.xml of the base question theme of a plugin question type.
     *
     * @param string $code the question type code
     * @return string|null the absolute folder, or null for a core type, an unknown type and a plugin type
     *      without 'themeFolder'
     */
    public function getThemeFolder(string $code): ?string
    {
        $themeFolder = $this->getPluginTypes()['implementations'][$code]['themeFolder'] ?? null;
        return $themeFolder === null ? null : $this->getAbsolutePath($themeFolder);
    }

    /**
     * Return a stored answer of a plugin question type as plain text, for the response view, the notifications
     * and the printable answers (see getExtendedAnswer()): The 'answerFormatter' of the type gets the answer,
     * the language and the field. A type stored as an image or as data, for example, shows a short text
     * instead.
     *
     * @param string $code the question type code
     * @param string $value the stored answer
     * @param string $language the language of the text
     * @param array $field the field of the answer, from createFieldMap()
     * @return string|null the answer as plain text (not HTML), or null to show the answer like an answer of the
     *      'storesLike' type: for a type without 'answerFormatter', or when it can't be called, fails or returns
     *      no string
     */
    public function formatAnswer(string $code, string $value, string $language, array $field = []): ?string
    {
        return $this->callFormatter('answerFormatter', $code, [$value, $language, $field]);
    }

    /**
     * Return the value of a stored answer of a plugin question type in the response exports (CSV, Excel, PDF,
     * HTML, Word): The 'exportFormatter' of the type gets the answer, the language and the field. A type
     * stored as an image, for example, exports a short text instead of the image data.
     *
     * @param string $code the question type code
     * @param string|null $value the stored answer, null if the question wasn't shown
     * @param string $language the language of the text
     * @param array $field the field of the answer, from createFieldMap()
     * @return string|null the value to export (plain text), or null to export the answer like an answer of
     *      the 'storesLike' type: for a type without 'exportFormatter', or when it can't be called, fails or
     *      returns no string
     */
    public function formatExportAnswer(string $code, ?string $value, string $language, array $field = []): ?string
    {
        return $this->callFormatter('exportFormatter', $code, [$value, $language, $field]);
    }

    /**
     * Call a formatter of a plugin question type ('answerFormatter' or 'exportFormatter'). A formatter whose
     * classes can't be imported, that can't be called or that fails is logged, and the answer is shown or
     * exported like an answer of the 'storesLike' type: An error in a plugin must not break the response view,
     * a notification or an export.
     *
     * @param string $key the implementation key of the formatter
     * @param string $code the question type code
     * @param array $arguments the arguments of the formatter: the stored answer, the language and the field
     * @return string|null the text of the formatter, or null if the type has no formatter, it can't be imported
     *      or called, it fails or it returns no string
     */
    private function callFormatter(string $key, string $code, array $arguments): ?string
    {
        $formatter = $this->getPluginTypes()['implementations'][$code][$key] ?? null;
        if ($formatter === null) {
            return null;
        }
        try {
            // The formatter may be one of the classes of the type
            \LoadQuestionTypes::load($code);
        } catch (\InvalidArgumentException $exception) {
            $this->logFormatterProblem($key, $formatter, $code, 'can not be loaded: ' . $exception->getMessage());
            return null;
        }
        if (!is_callable($formatter)) {
            $this->logFormatterProblem($key, $formatter, $code, 'can not be called');
            return null;
        }
        try {
            $text = call_user_func_array($formatter, $arguments);
        } catch (\Throwable $exception) {
            $this->logFormatterProblem($key, $formatter, $code, 'failed: ' . $exception->getMessage());
            return null;
        }
        return is_string($text) ? $text : null;
    }

    /**
     * Log a formatter of a plugin question type that can't be used.
     *
     * @param string $key the implementation key of the formatter, 'answerFormatter' or 'exportFormatter'
     * @param string $formatter the formatter, 'Class::method'
     * @param string $code the question type code
     * @param string $problem what went wrong
     * @return void
     */
    private function logFormatterProblem(string $key, string $formatter, string $code, string $problem): void
    {
        \Yii::log(
            sprintf('The %s "%s" of question type "%s" %s', $key, $formatter, $code, $problem),
            \CLogger::LEVEL_WARNING,
            'application.services.QuestionTypeRegistry'
        );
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
     * dispatched once per request and language, because the plugins translate the descriptions into the
     * language of its 'language' parameter, and again when the subscriptions to it change. While the event runs,
     * there are no plugin types, see $collectingPluginTypes.
     *
     * @param string|null $language the language of the descriptions, empty for the current language: The
     *      implementations don't depend on it
     * @return array{definitions: array<string, array>, implementations: array<string, array>}
     *      type code => definition, and type code => implementation
     */
    private function getPluginTypes(?string $language = ''): array
    {
        /** @var \LimeSurvey\PluginManager\PluginManager|null $pluginManager */
        $pluginManager = App()->getComponent('pluginManager');
        if (!$pluginManager || self::$collectingPluginTypes) {
            // The console application can run without plugins
            return ['definitions' => [], 'implementations' => []];
        }
        $subscriptions = $pluginManager->getSubscriptions(self::EVENT);
        $subscriptionsChanged = self::$pluginTypes === null || self::$pluginTypes['subscriptions'] !== $subscriptions;
        if ($subscriptionsChanged) {
            self::$pluginTypes = ['subscriptions' => $subscriptions, 'languages' => []];
        }
        $language = (string) ($language ?: App()->getLanguage());
        if (!isset(self::$pluginTypes['languages'][$language])) {
            $event = new PluginEvent(self::EVENT);
            $event->set('language', $language);
            self::$collectingPluginTypes = true;
            try {
                $pluginManager->dispatchEvent($event);
            } finally {
                self::$collectingPluginTypes = false;
            }
            self::$pluginTypes['languages'][$language] = $this->validatePluginTypes(
                (array) $event->get('questionTypes')
            );
            if ($subscriptionsChanged) {
                // After the cache is set: Installing a theme may ask the registry again
                $this->installThemes(self::$pluginTypes['languages'][$language]);
            }
        }
        return self::$pluginTypes['languages'][$language];
    }

    /**
     * Install the missing base question themes of the plugin types from their theme folder: The question
     * type selectors list the question themes, and the question attributes are read from the config.xml
     * of the base theme. The theme is marked as core theme, so that it can't be uninstalled in the theme
     * list: The plugin manages it. Errors are logged.
     *
     * Console commands don't install themes: Their 'rootdir' setting is the folder they are started from,
     * which would make the stored paths of the theme absolute. The next web request installs them.
     *
     * @param array{definitions: array<string, array>, implementations: array<string, array>} $pluginTypes
     *      the plugin types, see validatePluginTypes()
     * @return void
     */
    private function installThemes(array $pluginTypes): void
    {
        if (App() instanceof \CConsoleApplication) {
            return;
        }
        $themeFolders = [];
        foreach ($pluginTypes['implementations'] as $code => $implementation) {
            if ($implementation['themeFolder'] !== null) {
                $themeFolders[$code] = $this->getAbsolutePath($implementation['themeFolder']);
            }
        }
        if (empty($themeFolders)) {
            return;
        }
        $criteria = new \CDbCriteria();
        $criteria->select = 'id, question_type, settings';
        $criteria->addCondition('extends = :extends');
        $criteria->params[':extends'] = '';
        $criteria->addInCondition('question_type', array_keys($themeFolders));
        foreach (\QuestionTheme::model()->findAll($criteria) as $installedTheme) {
            $code = (string) $installedTheme->question_type;
            unset($themeFolders[$code]);
            $this->updateThemeSettings(
                $installedTheme,
                $pluginTypes['definitions'][$code],
                $pluginTypes['implementations'][$code]
            );
        }
        foreach ($themeFolders as $code => $themeFolder) {
            $this->installTheme(
                (string) $code,
                $themeFolder,
                $pluginTypes['definitions'][$code],
                $pluginTypes['implementations'][$code]
            );
        }
    }

    /**
     * Install the base question theme of a plugin type from its theme folder, see installThemes(). Errors are
     * logged.
     *
     * @param string $code the question type code
     * @param string $themeFolder the absolute theme folder
     * @param array $definition the question type definition, see validatePluginTypes()
     * @param array $implementation the question type implementation, see validatePluginTypes()
     * @return void
     */
    private function installTheme(string $code, string $themeFolder, array $definition, array $implementation): void
    {
        // The installed theme stores the path relative to the root directory, and its question attributes are
        // read from there
        if (\QuestionTheme::getPathRelativeToRootDir($themeFolder) === $themeFolder) {
            $this->logThemeNotInstalled($code, 'its theme folder ' . $themeFolder . ' is outside the root directory');
            return;
        }
        try {
            $metaData = \QuestionTheme::getQuestionMetaData($themeFolder);
            if ((string) $metaData['questionType'] !== $code) {
                $this->logThemeNotInstalled($code, 'its config.xml is for question type ' . $metaData['questionType']);
                return;
            }
            // Always the base theme: When a parallel request installed it in the meantime, getQuestionMetaData()
            // makes it a theme that extends the type. Saved as base theme, it is refused as a duplicate name, or
            // removed by removeDuplicateThemes()
            $metaData['extends'] = '';
            $metaData['coreTheme'] = 1;
            $metaData['settings'] = $this->getThemeSettings((string) $metaData['settings'], $definition, $implementation);
            $theme = new \QuestionTheme();
            $theme->setAttributes(\QuestionTheme::getMetaDataArray($metaData), false);
            if ($theme->save()) {
                $this->removeDuplicateThemes($code);
            } elseif (!$this->hasBaseTheme($code)) {
                // Not when a parallel request installed it in the meantime
                $this->logThemeNotInstalled($code, json_encode($theme->errors));
            }
        } catch (\Exception $exception) {
            $this->logThemeNotInstalled($code, $exception->getMessage());
        }
    }

    /**
     * Return the settings of a base question theme with the values of the question type definition for the
     * keys of DATA_KEYS: The editors read them from the theme (e.g. the new editor adds example subquestions
     * to a new question when 'subquestions' is set), the backend from the definition, so they must not differ.
     * They are written the way config.xml gives them: numbers as strings, 'other' as '1' or false. The
     * 'storesLike' of the type is kept too, for the time its plugin is deactivated, see getStorageType().
     *
     * @param string $settings the settings from the config.xml or of the installed theme, as JSON
     * @param array $definition the question type definition, see validatePluginTypes()
     * @param array $implementation the question type implementation, see validatePluginTypes()
     * @return string the settings as JSON
     */
    private function getThemeSettings(string $settings, array $definition, array $implementation): string
    {
        $themeSettings = json_decode($settings, true);
        $themeSettings = is_array($themeSettings) ? $themeSettings : [];
        foreach (self::DATA_KEYS as $key) {
            $value = $definition[$key];
            $themeSettings[$key] = is_bool($value) ? ($value ? '1' : false) : (string) $value;
        }
        $themeSettings[self::THEME_STORES_LIKE_KEY] = $implementation['storesLike'];
        return (string) json_encode($themeSettings);
    }

    /**
     * Update the settings of an installed base question theme when the plugin changed its question type, e.g.
     * its 'storesLike' after a plugin update: The editors read the settings from the theme. Only a changed
     * theme is written.
     *
     * @param \QuestionTheme $theme the installed base question theme, with its ID and settings
     * @param array $definition the question type definition, see validatePluginTypes()
     * @param array $implementation the question type implementation, see validatePluginTypes()
     * @return void
     */
    private function updateThemeSettings(\QuestionTheme $theme, array $definition, array $implementation): void
    {
        $settings = $this->getThemeSettings((string) $theme->settings, $definition, $implementation);
        // Compared as arrays: The JSON may differ in the order of the keys or the escaping
        if (json_decode($settings, true) != json_decode((string) $theme->settings, true)) {
            \QuestionTheme::model()->updateByPk($theme->id, ['settings' => $settings]);
        }
    }

    /**
     * Return the storage type a question type that no active plugin adds saved in its base question theme,
     * see getThemeSettings(). Only a core type is accepted.
     *
     * @param string $code the question type code
     * @return string the code of the core type that stores the answers, or the type itself if the theme has
     *      none (an unknown type, or a plugin type without base theme or without 'storesLike')
     */
    private function getStoredStorageType(string $code): string
    {
        $theme = \QuestionTheme::model()->find(
            'question_type = :question_type AND extends = :extends',
            [':question_type' => $code, ':extends' => '']
        );
        $settings = $theme ? json_decode((string) $theme->settings, true) : null;
        $storesLike = is_array($settings) ? ($settings[self::THEME_STORES_LIKE_KEY] ?? null) : null;
        if (is_string($storesLike) && isset(\QuestionType::coreImplementations()[$storesLike])) {
            return $storesLike;
        }
        return $code;
    }

    /**
     * Delete the base question themes of a question type that parallel requests installed more than once: The
     * registry checks and inserts without a lock, and the name of a question theme isn't unique in the
     * database. Every request keeps the theme with the lowest ID.
     *
     * @param string $code the question type code
     * @return void
     */
    private function removeDuplicateThemes(string $code): void
    {
        $ids = App()->db->createCommand()
            ->select('id')
            ->from(\QuestionTheme::model()->tableName())
            ->where(
                'question_type = :question_type AND extends = :extends',
                [':question_type' => $code, ':extends' => '']
            )
            ->order('id')
            ->queryColumn();
        if (count($ids) > 1) {
            \QuestionTheme::model()->deleteByPk(array_slice($ids, 1));
        }
    }

    /**
     * Return a path given by a plugin question type as absolute path: A relative path is relative to the
     * root directory of LimeSurvey, the folder of the application folder. Not to the 'rootdir' setting,
     * which is the folder a console command is started from.
     *
     * @param string $path the absolute path, or the path relative to the root directory
     * @return string the absolute path, with forward slashes
     */
    private function getAbsolutePath(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        if (!preg_match('#^([a-zA-Z]:)?/#', $path)) {
            $path = str_replace('\\', '/', dirname(App()->getBasePath())) . '/' . $path;
        }
        return $path;
    }

    /**
     * Log a plugin question type whose base question theme could not be installed.
     *
     * @param string $code the question type code
     * @param string $reason why the theme could not be installed
     * @return void
     */
    private function logThemeNotInstalled(string $code, string $reason): void
    {
        \Yii::log(
            sprintf('The question theme of question type "%s" added by a plugin could not be installed: %s', $code, $reason),
            \CLogger::LEVEL_WARNING,
            'application.services.QuestionTypeRegistry'
        );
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
            $storesLike = $implementation['storesLike'];
            if (!in_array($storesLike, self::STORAGE_TYPES, true)) {
                $this->logInvalidType(
                    $code,
                    'storesLike must be one of the core question types ' . implode(', ', self::STORAGE_TYPES)
                );
                continue;
            }
            // Only the known keys: QuestionType::applyToQuestion() sets each key as a model property
            $definition = array_merge(
                self::DEFAULTS,
                array_intersect_key($definition, self::DEFAULTS),
                array_intersect_key($this->getCoreTypes('')[$storesLike], array_flip(self::DATA_KEYS))
            );
            $definitions[$code] = $definition + ['code' => $code];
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
