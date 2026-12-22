<?php

namespace LimeSurvey\Models\Services;

use SimpleXMLElement;

/**
 * Configuration of the editor (React) question type selector: Its categories, the editor-only question types,
 * and the editor settings a question theme declares in the <metadata> of its config.xml:
 *
 *     <editorCategory>singleChoice</editorCategory>  Category of the selector, one of getCategories()
 *     <editorSortOrder>10</editorSortOrder>          Position inside the category, ascending
 *     <editorTitle>Dropdown</editorTitle>            Optional title in the editor instead of the theme title
 *     <editorDevOnly>1</editorDevOnly>               Optional, offered only in dev mode
 *
 * A theme without a known <editorCategory> is not offered in the selector.
 */
class ReactQuestionTypeConfig
{
    /** Position of a theme that declares a category but no sort order: After the themes that declare one */
    public const DEFAULT_SORT_ORDER = 1000;

    /** @var string[]|null Names of the selector categories, taken once from getCategories() */
    private ?array $categoryNames = null;

    /**
     * @var array<string, array{category: string, sortOrder: int, title: string, devOnly: bool}|null>
     *     Editor settings by config.xml path
     */
    private array $themeSettings = [];

    /**
     * Returns the categories of the question type selector, in order, with titles in the current language.
     *
     * @return array<int, array{name: string, title: string, icon: string}> Categories with name, title and icon name
     */
    public function getCategories(): array
    {
        return [
            [
                'name' => 'singleChoice',
                'title' => gT('Single choice', 'unescaped'),
                'icon' => 'QuestionInserterSingleChoiceIcon',
            ],
            [
                'name' => 'multipleChoice',
                'title' => gT('Multiple choice', 'unescaped'),
                'icon' => 'QuestionInserterMultipleChoiceIcon',
            ],
            [
                'name' => 'rankingRating',
                'title' => gT('Ranking & rating', 'unescaped'),
                'icon' => 'QuestionInserterRankIcon',
            ],
            [
                'name' => 'datesData',
                'title' => gT('Dates & data', 'unescaped'),
                'icon' => 'QuestionInserterDataIcon',
            ],
            [
                'name' => 'text',
                'title' => gT('Text', 'unescaped'),
                'icon' => 'QuestionInserterTextIcon',
            ],
            [
                'name' => 'number',
                'title' => gT('Number', 'unescaped'),
                'icon' => 'QuestionInserterNumberIcon',
            ],
            [
                'name' => 'array',
                'title' => gT('Array', 'unescaped'),
                'icon' => 'TableIcon',
            ],
        ];
    }

    /**
     * Returns the question types the editor offers without a question theme, keyed by name, with titles
     * in the current language.
     *
     * @return array<string, array{type: string, title: string, category: string, sortOrder: int, devOnly: bool}>
     *     Editor-only types keyed by name
     */
    public function getEditorOnlyTypes(): array
    {
        return [
            'rating' => [
                'type' => 'RT',
                'title' => gT('Rating', 'unescaped'),
                'category' => 'rankingRating',
                'sortOrder' => 30,
                'devOnly' => true,
            ],
        ];
    }

    /**
     * Returns the editor settings from the <metadata> of a question theme's config.xml. Each file is read
     * once per instance. Titles are not translated.
     *
     * @param string $configFile Path of the config.xml
     * @return array{category: string, sortOrder: int, title: string, devOnly: bool}|null Null when the theme
     *     declares no known category, or the file is missing or malformed; title is empty without <editorTitle>
     */
    public function getThemeSettings(string $configFile): ?array
    {
        if (!array_key_exists($configFile, $this->themeSettings)) {
            $this->themeSettings[$configFile] = $this->readThemeSettings($configFile);
        }
        return $this->themeSettings[$configFile];
    }

    /**
     * Reads the editor settings of a config.xml.
     *
     * @param string $configFile Path of the config.xml
     * @return array{category: string, sortOrder: int, title: string, devOnly: bool}|null Null when the theme
     *     declares no known category, or the file is missing or malformed
     */
    private function readThemeSettings(string $configFile): ?array
    {
        $xml = $this->readXml($configFile);
        if ($xml === null || !isset($xml->metadata)) {
            return null;
        }
        $metadata = $xml->metadata;

        $category = trim((string) $metadata->editorCategory);
        if (!in_array($category, $this->getCategoryNames(), true)) {
            return null;
        }
        $sortOrder = filter_var(trim((string) $metadata->editorSortOrder), FILTER_VALIDATE_INT);
        $devOnly = trim((string) $metadata->editorDevOnly);

        return [
            'category' => $category,
            'sortOrder' => $sortOrder === false ? self::DEFAULT_SORT_ORDER : $sortOrder,
            'title' => trim((string) $metadata->editorTitle),
            'devOnly' => $devOnly !== '' && $devOnly !== '0',
        ];
    }

    /**
     * Returns the names of the selector categories. They are taken from getCategories(), so that a new category
     * is added in one place, and only once per instance, so that the titles are not translated for every theme.
     *
     * @return string[] Category names, in order
     */
    private function getCategoryNames(): array
    {
        if ($this->categoryNames === null) {
            $this->categoryNames = array_column($this->getCategories(), 'name');
        }
        return $this->categoryNames;
    }

    /**
     * Parses an XML file without raising libxml warnings (turned into errors by Yii) and without network access.
     * The file is read with file_get_contents, as QuestionTheme does, because simplexml_load_file fails while
     * the external entity loader is disabled.
     *
     * @param string $file Path of the XML file
     * @return SimpleXMLElement|null Null when the file is missing, unreadable or malformed
     */
    private function readXml(string $file): ?SimpleXMLElement
    {
        if (!is_file($file) || !is_readable($file)) {
            return null;
        }
        $content = file_get_contents($file);
        if ($content === false || $content === '') {
            return null;
        }
        $useInternalErrors = libxml_use_internal_errors(true);
        try {
            $xml = simplexml_load_string($content, SimpleXMLElement::class, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($useInternalErrors);
        }

        return $xml === false ? null : $xml;
    }
}
