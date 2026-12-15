<?php

namespace LimeSurvey\Api\Command\V1;

use LimeSurvey\Api\Command\{
    CommandInterface,
    Request\Request,
    Response\Response,
    Response\ResponseFactory
};
use LimeSurvey\Models\Services\QuestionTypeRegistry;
use LimeSurvey\Models\Services\ReactQuestionTypeConfig;

/**
 * Returns the question types of the editor: Every installed question theme, with the editor settings
 * (category, order, editor title) its config.xml declares, plus the editor-only question types. The base
 * theme of a plugin question type declares its editor settings in its config.xml like a core theme.
 */
class QuestionTypeList implements CommandInterface
{
    protected ResponseFactory $responseFactory;
    protected ReactQuestionTypeConfig $reactQuestionTypeConfig;

    /**
     * Creates the command with its dependencies.
     *
     * @param ResponseFactory $responseFactory Factory of the command response
     * @param ReactQuestionTypeConfig $reactQuestionTypeConfig Selector categories, editor-only types and
     *     reader of the editor settings in the question themes
     * @return void Nothing, the dependencies are stored on the command
     */
    public function __construct(
        ResponseFactory $responseFactory,
        ReactQuestionTypeConfig $reactQuestionTypeConfig
    ) {
        $this->responseFactory = $responseFactory;
        $this->reactQuestionTypeConfig = $reactQuestionTypeConfig;
    }

    /**
     * Returns the selector categories and the question types keyed by theme name.
     *
     * @param Request $request The request, it has no parameters
     * @return Response Success response with the categories and question types
     */
    public function run(Request $request): Response
    {
        return $this->responseFactory->makeSuccess([
            'success' => true,
            'categories' => $this->reactQuestionTypeConfig->getCategories(),
            'questionTypes' => $this->getQuestionTypes(),
        ]);
    }

    /**
     * Returns every question theme of the question_themes table, hidden ones included (existing questions
     * still need their title), plus the editor-only types, keyed by theme name. The themes of a question type
     * that isn't registered, like the type of a deactivated plugin, are left out.
     *
     * @return array<string, array<string, mixed>> Question types keyed by theme name
     */
    protected function getQuestionTypes(): array
    {
        $result = [];
        // Before the themes are read: The first call of the registry in a request installs the missing base
        // themes of the plugin question types
        $questionTypeRegistry = new QuestionTypeRegistry();
        $questionTypeRegistry->getAll();
        // A theme name is only unique per extended question type: For a name used twice, the core theme wins
        /** @var \QuestionTheme[] $questionThemes */
        $questionThemes = \QuestionTheme::model()->findAll(['order' => 'core_theme DESC, id ASC']);
        foreach ($questionThemes as $questionTheme) {
            $name = (string) $questionTheme->name;
            if (isset($result[$name])) {
                continue;
            }
            if (!$questionTypeRegistry->has((string) $questionTheme->question_type)) {
                continue;
            }
            $editorSettings = $this->reactQuestionTypeConfig->getThemeSettings($this->getConfigFile($questionTheme));
            $settings = json_decode((string) $questionTheme->settings, true);
            $result[$name] = [
                'name' => $name,
                'type' => (string) $questionTheme->question_type,
                'title' => $this->getTitle($questionTheme, $editorSettings, $questionTypeRegistry),
                'group' => $this->translate((string) $questionTheme->group),
                'extends' => (string) $questionTheme->extends,
                'coreTheme' => (bool) $questionTheme->core_theme,
                'visible' => $questionTheme->visible === 'Y',
                // An object, also when empty, so that JSON has the same shape for every theme
                'settings' => (object) (is_array($settings) ? $settings : []),
                'editorOnly' => false,
                'category' => $editorSettings['category'] ?? null,
                'sortOrder' => $editorSettings['sortOrder'] ?? null,
                'devOnly' => $editorSettings['devOnly'] ?? false,
            ];
        }

        foreach ($this->reactQuestionTypeConfig->getEditorOnlyTypes() as $name => $editorOnlyType) {
            // An installed theme with the same name wins
            if (isset($result[$name])) {
                continue;
            }
            $result[$name] = [
                'name' => $name,
                'type' => $editorOnlyType['type'],
                'title' => $editorOnlyType['title'],
                'group' => '',
                'extends' => '',
                'coreTheme' => true,
                'visible' => true,
                'settings' => new \stdClass(),
                'editorOnly' => true,
                'category' => $editorOnlyType['category'],
                'sortOrder' => $editorOnlyType['sortOrder'],
                'devOnly' => $editorOnlyType['devOnly'],
            ];
        }

        return $result;
    }

    /**
     * Returns the title of a question theme in the current language. The base theme of a plugin question type
     * gets the description of the type, which the plugin translates with its own translations (core doesn't
     * have its texts). Other themes get the editor title of their config.xml, or else their title, translated
     * with the core translations.
     *
     * @param \QuestionTheme $questionTheme The question theme
     * @param array<string, mixed>|null $editorSettings The editor settings of its config.xml, see
     *     ReactQuestionTypeConfig::getThemeSettings()
     * @param QuestionTypeRegistry $questionTypeRegistry The registry of the question types
     * @return string The title, not HTML-escaped
     */
    private function getTitle(
        \QuestionTheme $questionTheme,
        ?array $editorSettings,
        QuestionTypeRegistry $questionTypeRegistry
    ): string {
        $type = (string) $questionTheme->question_type;
        if ((string) $questionTheme->extends === '' && !isset(\QuestionType::coreImplementations()[$type])) {
            $description = (string) ($questionTypeRegistry->get($type)['description'] ?? '');
            if ($description !== '') {
                // The descriptions are HTML, like the core ones in the classic editor: React escapes on render
                return html_entity_decode($description, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }
        $title = $editorSettings !== null && $editorSettings['title'] !== ''
            ? $editorSettings['title']
            : (string) $questionTheme->title;
        return $this->translate($title);
    }

    /**
     * Returns the path of a question theme's config.xml. The xml_path of a theme is absolute or relative
     * to the root directory.
     *
     * @param \QuestionTheme $questionTheme The question theme
     * @return string Absolute path of the theme's config.xml
     */
    private function getConfigFile(\QuestionTheme $questionTheme): string
    {
        $xmlPath = \QuestionTheme::getPathRelativeToRootDir((string) $questionTheme->getXmlPath());
        // getPathRelativeToRootDir uses forward slashes: An absolute path starts with / or a drive letter
        if (!preg_match('#^(/|[A-Za-z]:/)#', $xmlPath)) {
            $xmlPath = rtrim((string) \Yii::app()->getConfig('rootdir'), '/\\') . '/' . $xmlPath;
        }
        return rtrim($xmlPath, '/') . '/config.xml';
    }

    /**
     * Translates a text for React, which escapes on render. An empty text stays empty
     * (gettext would return the catalog header).
     *
     * @param string $text Text in English, as written in the question theme
     * @return string Translation into the current language, not HTML-escaped
     */
    private function translate(string $text): string
    {
        return $text === '' ? '' : gT($text, 'unescaped');
    }
}
