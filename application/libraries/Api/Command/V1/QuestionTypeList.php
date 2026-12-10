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
 * Returns the question types of the editor: Every installed question theme, merged with the
 * categories, order and editor-specific titles from react/questiontypes.xml. The question types of
 * plugins aren't listed there: Their category and order come from their definition, see
 * QuestionTypeRegistry::IMPLEMENTATION_DEFAULTS.
 */
class QuestionTypeList implements CommandInterface
{
    /** @var int place of a plugin question type whose definition sets no sort order: After the others */
    private const PLUGIN_DEFAULT_SORT_ORDER = 1000;

    protected ResponseFactory $responseFactory;
    protected ReactQuestionTypeConfig $reactQuestionTypeConfig;

    /**
     * Creates the command with its dependencies.
     *
     * @param ResponseFactory $responseFactory Factory of the command response
     * @param ReactQuestionTypeConfig $reactQuestionTypeConfig Reader of react/questiontypes.xml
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
            'categories' => $this->getCategories(),
            'questionTypes' => $this->getQuestionTypes(),
        ]);
    }

    /**
     * Returns the selector categories in order, with translated titles.
     *
     * @return array<int, array{name: string, title: string, icon: string}> Categories with name, title and icon name
     */
    protected function getCategories(): array
    {
        return array_map(function (array $category) {
            $category['title'] = $this->translate($category['title']);
            return $category;
        }, $this->reactQuestionTypeConfig->getCategories());
    }

    /**
     * Returns every question theme of the question_themes table, plus the editor-only types of
     * questiontypes.xml, keyed by theme name.
     *
     * @return array<string, array<string, mixed>> Question types keyed by theme name
     */
    protected function getQuestionTypes(): array
    {
        $overlays = $this->reactQuestionTypeConfig->getThemes();

        $result = [];
        // Before the themes are read: The first call of the registry in a request installs the missing base
        // themes of the plugin question types
        $questionTypeRegistry = new QuestionTypeRegistry();
        $questionTypeRegistry->getAll();
        $categoryNames = array_column($this->reactQuestionTypeConfig->getCategories(), 'name');
        // A theme name is only unique per extended question type: For a name used twice, the core theme wins
        /** @var \QuestionTheme[] $questionThemes */
        $questionThemes = \QuestionTheme::model()->findAll(['order' => 'core_theme DESC, id ASC']);
        foreach ($questionThemes as $questionTheme) {
            $name = (string) $questionTheme->name;
            if (isset($result[$name])) {
                continue;
            }
            // The themes of a question type that is gone, like the type of a deactivated plugin
            if (!$questionTypeRegistry->has((string) $questionTheme->question_type)) {
                continue;
            }
            $overlay = $overlays[$name]
                ?? $this->getPluginOverlay($questionTypeRegistry, (string) $questionTheme->question_type, $categoryNames);
            $settings = json_decode((string) $questionTheme->settings, true);
            $result[$name] = $this->makeQuestionType($name, $overlay, [
                'type' => (string) $questionTheme->question_type,
                'title' => (string) $questionTheme->title,
                'group' => $this->translate((string) $questionTheme->group),
                'extends' => (string) $questionTheme->extends,
                'coreTheme' => (bool) $questionTheme->core_theme,
                'visible' => $questionTheme->visible === 'Y',
                // An object, also when empty, so that JSON has the same shape for every theme
                'settings' => (object) (is_array($settings) ? $settings : []),
                'editorOnly' => false,
            ]);
        }

        foreach ($overlays as $name => $overlay) {
            // Listed themes that are not installed are skipped, unless they are editor-only types
            if (isset($result[$name]) || $overlay['type'] === '') {
                continue;
            }
            $result[$name] = $this->makeQuestionType($name, $overlay, [
                'type' => $overlay['type'],
                'title' => $name,
                'group' => '',
                'extends' => '',
                'coreTheme' => true,
                'visible' => true,
                'settings' => new \stdClass(),
                'editorOnly' => true,
            ]);
        }

        return $result;
    }

    /**
     * Returns the place of a plugin question type in the question type selector, from the editorCategory and
     * editorSortOrder of its definition, in the form of a questiontypes.xml entry. A category that
     * questiontypes.xml doesn't have is logged.
     *
     * @param QuestionTypeRegistry $questionTypeRegistry The registry of the question types
     * @param string $type Question type code
     * @param string[] $categoryNames Names of the categories of questiontypes.xml
     * @return array{category: string, sortOrder: int, title: string, type: string, devOnly: bool}|null
     *      The entry, or null for a core type and for a plugin type without a known category
     */
    private function getPluginOverlay(QuestionTypeRegistry $questionTypeRegistry, string $type, array $categoryNames): ?array
    {
        $implementation = $questionTypeRegistry->getImplementation($type);
        $category = $implementation['editorCategory'] ?? null;
        if ($category === null) {
            return null;
        }
        if (!in_array($category, $categoryNames, true)) {
            \Yii::log(
                sprintf('The editor category "%s" of question type "%s" does not exist', $category, $type),
                \CLogger::LEVEL_WARNING,
                'application.api.QuestionTypeList'
            );
            return null;
        }

        return [
            'category' => $category,
            'sortOrder' => $implementation['editorSortOrder'] ?? self::PLUGIN_DEFAULT_SORT_ORDER,
            'title' => '',
            'type' => $type,
            'devOnly' => false,
        ];
    }

    /**
     * Merges the questiontypes.xml entry of a theme into its data: The editor title wins over the theme title.
     *
     * @param string $name Question theme name
     * @param array{category: string, sortOrder: int, title: string, type: string, devOnly: bool}|null $overlay
     * @param array<string, mixed> $data Theme data, with the untranslated theme title
     * @return array<string, mixed> Question type with translated title, category, sort order and dev-only flag
     */
    private function makeQuestionType(string $name, ?array $overlay, array $data): array
    {
        $title = $overlay !== null && $overlay['title'] !== '' ? $overlay['title'] : $data['title'];

        return array_merge(['name' => $name], $data, [
            'title' => $this->translate($title),
            'category' => $overlay['category'] ?? null,
            'sortOrder' => $overlay['sortOrder'] ?? null,
            'devOnly' => $overlay['devOnly'] ?? false,
        ]);
    }

    /**
     * Translates a text for React, which escapes on render. An empty text stays empty
     * (gettext would return the catalog header).
     *
     * @param string $text Text in English, as written in the XML or the question theme
     * @return string Translation into the current language, not HTML-escaped
     */
    private function translate(string $text): string
    {
        return $text === '' ? '' : gT($text, 'unescaped');
    }
}
