<?php

namespace ls\tests;

use LimeSurvey\Api\Command\Request\Request;
use LimeSurvey\Api\Command\Response\ResponseFactory;
use LimeSurvey\Api\Command\V1\QuestionTypeList;
use LimeSurvey\Models\Services\QuestionTypeRegistry;
use LimeSurvey\Models\Services\ReactQuestionTypeConfig;

require_once __DIR__ . '/../../../application/controllers/QuestionAdministrationController.php';

/**
 * A question type added by a plugin works through the whole backend: The test plugin adds 'registry_test_text',
 * which reuses the classes of short free text and stores its answers like it. Its base question theme is
 * installed from its theme folder, a copy of the short free text config.xml with the type 'registry_test_text'.
 * Like a core theme, this config.xml declares where the new editor offers the type.
 */
class PluginQuestionTypeTest extends TestBaseClass
{
    /** @var string the question type code of the test plugin */
    private const TYPE = 'registry_test_text'; // Not 'demo_text', which a local test plugin may use

    /** @var int the survey ID of the imported fixture, see setUpBeforeClass() */
    private const SURVEY_ID = 731907;

    /** @var string an answer longer than the string(5) column of an unknown type */
    private const ANSWER = 'An answer longer than five characters';

    /** @var \PluginBase the test plugin */
    private static $plugin;

    /** @var string the theme folder of the test type */
    private static $themeFolder;

    /** @var int the ID of the question of the test type */
    private static $qid;

    /**
     * Write the theme folder, subscribe the test plugin, then import the survey, turn its short free text
     * question into the test type and activate the survey.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        $_POST = [];
        $_SESSION = [];

        self::$themeFolder = self::$tempFolder . '/question_types/' . self::TYPE;
        self::writeThemeFolder(self::$themeFolder);
        self::$plugin = self::createTestPlugin();
        self::subscribeTestPlugin();

        // Under its own survey ID: getSubQuestions() caches the subquestions per survey ID for the whole PHP
        // process, so sharing the ID of the file with QuestionTypeBaselineTest would leave stale subquestions
        self::importSurvey(
            self::$surveysFolder . '/limesurvey_survey_731906_question_type_registry.lss',
            1,
            self::SURVEY_ID
        );
        $question = \Question::model()->findByAttributes(
            ['sid' => self::$surveyId, 'parent_qid' => 0, 'title' => 'ShortText']
        );
        $question->type = self::TYPE;
        $question->question_theme_name = self::TYPE;
        if (!$question->save()) {
            throw new \Exception('Could not turn the question into the test type: ' . json_encode($question->errors));
        }
        self::$qid = (int) $question->qid;
        self::$testHelper->activateSurvey(self::$surveyId);
    }

    /**
     * Delete the survey, then remove the test plugin, its question theme and its theme folder.
     *
     * @return void
     */
    public static function tearDownAfterClass(): void
    {
        parent::tearDownAfterClass();
        \Yii::app()->getPluginManager()->unsubscribe(self::$plugin, QuestionTypeRegistry::EVENT);
        \QuestionTheme::model()->deleteAllByAttributes(['question_type' => self::TYPE]);
        @unlink(self::$themeFolder . '/config.xml');
        @rmdir(self::$themeFolder);
        @rmdir(dirname(self::$themeFolder));
    }

    /**
     * Reset request and session data.
     *
     * @return void
     */
    public function tearDown(): void
    {
        $_GET = [];
        $_POST = [];
        $_SESSION = [];
        parent::tearDown();
    }

    /**
     * The base question theme of the type is installed from its theme folder, and both question type
     * selectors list it.
     *
     * @return void
     */
    public function testThemeIsInstalledAndListed(): void
    {
        $theme = \QuestionTheme::model()->findByAttributes(['question_type' => self::TYPE, 'extends' => '']);
        $this->assertNotNull($theme, 'The base question theme is installed');
        $this->assertSame(self::TYPE, $theme->name);
        $this->assertSame(1, (int) $theme->core_theme, 'The plugin manages the theme, it can not be uninstalled');
        $this->assertSame(\QuestionTheme::getPathRelativeToRootDir(self::$themeFolder), $theme->xml_path);

        $selectorNames = array_map(function ($theme) {
            return $theme->name;
        }, \QuestionTheme::findAllQuestionMetaDataForSelector());
        $this->assertContains(self::TYPE, $selectorNames, 'The classic editor offers the type');
        $this->assertArrayHasKey(self::TYPE, $this->getEditorQuestionTypes(), 'The new editor offers the type');
    }

    /**
     * The new editor offers the type in the category and at the place the config.xml of its base theme names,
     * with the description of the type as title: The plugin translates it, core has no translation of the
     * theme title.
     *
     * @return void
     */
    public function testNewEditorOffersTheTypeInItsCategory(): void
    {
        $questionType = $this->getEditorQuestionTypes()[self::TYPE];

        $this->assertSame('text', $questionType['category']);
        $this->assertSame(5, $questionType['sortOrder']);
        $this->assertSame('Demo text &', $questionType['title'], 'The description of the type, not HTML-escaped');
    }

    /**
     * Both question type selectors list the type already in the request in which its base theme is installed,
     * e.g. the first request after the plugin was activated.
     *
     * @return void
     */
    public function testThemeIsListedInTheRequestThatInstallsIt(): void
    {
        foreach (['newEditor', 'classicEditor'] as $selector) {
            \QuestionTheme::model()->deleteAllByAttributes(['question_type' => self::TYPE]);
            // A new request: The registry hasn't collected the plugin types yet
            $pluginTypes = new \ReflectionProperty(QuestionTypeRegistry::class, 'pluginTypes');
            $pluginTypes->setAccessible(true);
            $pluginTypes->setValue(null, null);

            if ($selector === 'newEditor') {
                $this->assertArrayHasKey(self::TYPE, $this->getEditorQuestionTypes(), 'The new editor offers the type');
            } else {
                $selectorNames = array_map(function ($theme) {
                    return $theme->name;
                }, \QuestionTheme::findAllQuestionMetaDataForSelector());
                $this->assertContains(self::TYPE, $selectorNames, 'The classic editor offers the type');
            }
        }
    }

    /**
     * The type stores its answers like short free text: The data related settings, the fields and the
     * response column are the ones of short free text, and the field keeps the type of the question.
     *
     * @return void
     */
    public function testAnswersAreStoredLikeShortFreeText(): void
    {
        $registry = new QuestionTypeRegistry();
        $this->assertSame(\Question::QT_S_SHORT_FREE_TEXT, $registry->getStorageType(self::TYPE));
        $definition = $registry->get(self::TYPE);
        $shortText = $registry->get(\Question::QT_S_SHORT_FREE_TEXT);
        foreach (['subquestions', 'other', 'hasdefaultvalues', 'assessable', 'answerscales'] as $key) {
            $this->assertSame($shortText[$key], $definition[$key], "'$key' is the one of short free text");
        }
        $this->assertSame('demo-text', $definition['class'], 'The CSS class is the one of the plugin');

        $field = createFieldMap(\Survey::model()->findByPk(self::$surveyId), 'full', true, false, 'en')['Q' . self::$qid];
        $this->assertSame(\Question::QT_S_SHORT_FREE_TEXT, $field['type']);
        $this->assertSame(self::TYPE, $field['questiontype']);

        $activator = new class (\Survey::model()->findByPk(self::$surveyId)) extends \SurveyActivator {
            /**
             * Build the response table definition the same way the survey activation does.
             *
             * @return array<string, string> column name => column definition
             */
            public function getTableDefinition(): array
            {
                $fieldMap = createFieldMap($this->survey, 'full', true, false, $this->survey->language);
                $this->prepareTableDefinition('', $fieldMap);
                return $this->tableDefinition;
            }
        };
        $this->assertSame(
            'text',
            $activator->getTableDefinition()['Q' . self::$qid],
            'The response column is the one of short free text'
        );
    }

    /**
     * The question renders with the input of short free text and the CSS class of the plugin type.
     *
     * @return void
     */
    public function testRendersWithItsOwnCssClass(): void
    {
        $question = \Question::model()->findByPk(self::$qid);
        $this->startSurvey();

        list($html, $inputNames) = $question->getRenderererObject($this->getFieldArray($question))->render();

        $this->assertSame(['Q' . self::$qid], $inputNames);
        $this->assertStringContainsString('name="Q' . self::$qid . '"', $html);
        $classes = (new \SurveyRuntimeHelper())->getCurrentQuestionClasses(self::$qid);
        $this->assertStringContainsString('demo-text', $classes);
        $this->assertStringNotContainsString('text-short', $classes);
    }

    /**
     * The question editor takes the general settings of the type from the config.xml in its theme folder: The
     * test theme leaves out the validation setting that short free text has. A plugin type has no core view
     * folder.
     *
     * @return void
     */
    public function testGeneralSettingsComeFromTheThemeFolder(): void
    {
        $question = \Question::model()->findByPk(self::$qid);

        $settings = $question->getDataSetObject()->getGeneralSettingsArray(self::$qid, self::TYPE);
        $this->assertArrayHasKey('mandatory', $settings);
        $this->assertArrayNotHasKey('preg', $settings, 'The validation setting is left out by the test theme');

        $shortTextSettings = $question->getDataSetObject(\Question::QT_S_SHORT_FREE_TEXT)
            ->getGeneralSettingsArray(self::$qid, \Question::QT_S_SHORT_FREE_TEXT);
        $this->assertArrayHasKey('preg', $shortTextSettings, 'Short free text keeps its validation setting');

        $this->assertNull(\QuestionTemplate::getFolderName(self::TYPE));
        $this->assertSame('shortfreetext', \QuestionTemplate::getFolderName(\Question::QT_S_SHORT_FREE_TEXT));
    }

    /**
     * An answer is saved through the expression manager, and expressions can use the question.
     *
     * @return void
     */
    public function testAnswerIsSavedAndUsableInExpressions(): void
    {
        $this->startSurvey();
        $this->assertSame(
            (string) self::$qid,
            strip_tags(\LimeExpressionManager::ProcessStepString('{ShortText.qid}')),
            'The expression manager knows the question'
        );

        $_POST = [
            'relevance' . self::$qid => 1,
            'relevanceG0'            => 1,
            'Q' . self::$qid         => self::ANSWER,
            'thisstep'               => 1,
            'sid'                    => self::$surveyId,
        ];
        \LimeExpressionManager::JumpTo(1, false, true, true);

        $this->assertSame(self::ANSWER, $_SESSION['responses_' . self::$surveyId]['Q' . self::$qid]);
        $this->assertStringContainsString(self::ANSWER, \LimeExpressionManager::ProcessStepString('{ShortText}'));
    }

    /**
     * The response view, the notifications and the printable answers show the answer as the answer formatter
     * of the type gives it, with the field of the answer. Other questions are not affected.
     *
     * @return void
     */
    public function testAnswerIsShownAsTheTypeFormatsIt(): void
    {
        $this->assertSame(
            'Formatted in en (Q' . self::$qid . '): ' . self::ANSWER,
            getExtendedAnswer(self::$surveyId, 'Q' . self::$qid, self::ANSWER, 'en')
        );
        $this->assertSame('', getExtendedAnswer(self::$surveyId, 'Q' . self::$qid, '', 'en'), 'Empty stays empty');
        // The formatter returns plain text: The response view shows a '<' in it as text, not as a tag
        $answer = 'Signed by <b>"J. Doe"</b> & more';
        $this->assertSame(
            'Formatted in en (Q' . self::$qid . '): ' . $answer,
            \viewHelper::responseValueToText(getExtendedAnswer(self::$surveyId, 'Q' . self::$qid, $answer, 'en'), $answer)
        );

        $list = \Question::model()->findByAttributes(
            ['sid' => self::$surveyId, 'parent_qid' => 0, 'title' => 'ListRadio']
        );
        $answerCode = \Answer::model()->findByAttributes(['qid' => $list->qid])->code;
        $this->assertStringEndsWith(
            "[$answerCode]",
            getExtendedAnswer(self::$surveyId, 'Q' . $list->qid, $answerCode, 'en'),
            'A list question shows its answer text and code as before'
        );
    }

    /**
     * The answer formatter of the test type, see testAnswerIsShownAsTheTypeFormatsIt().
     *
     * @param string $value the stored answer
     * @param string $language the language of the text
     * @param array $field the field of the answer
     * @return string the answer text, with the language and the field name
     */
    public static function formatAnswer(string $value, string $language, array $field): string
    {
        return sprintf('Formatted in %s (%s): %s', $language, $field['fieldname'] ?? '', $value);
    }

    /**
     * The export formatter of the test type, see testAnswerIsExportedAsTheTypeFormatsIt().
     *
     * @param string|null $value the stored answer, null if the question wasn't shown
     * @param string $language the language of the text
     * @param array $field the field of the answer
     * @return string the exported value, with the language
     */
    public static function formatExportAnswer(?string $value, string $language, array $field): string
    {
        return sprintf('Exported in %s: %s', $language, $value ?? '');
    }

    /**
     * A saved answer is in the response export as the export formatter of the type gives it, with answer codes
     * and with full answers.
     *
     * @return void
     */
    public function testAnswerIsExportedAsTheTypeFormatsIt(): void
    {
        $now = date('Y-m-d H:i:s');
        \SurveyDynamic::model(self::$surveyId)->insertRecords([
            'startlanguage' => 'en',
            'startdate'     => $now,
            'datestamp'     => $now,
            'submitdate'    => $now,
            'Q' . self::$qid => self::ANSWER,
        ]);

        \Yii::import('application.helpers.admin.export.*', true);
        \Yii::app()->loadHelper('export');
        \Yii::app()->loadHelper('admin.exportresults');
        // The core plugin that registers the CSV writer
        $csvPlugin = \Plugin::model()->findByAttributes(['name' => 'Authdb']);
        App()->getPluginManager()->loadPlugin('Authdb', $csvPlugin->id);
        $options = new \FormattingOptions();
        $options->selectedColumns = ['Q' . self::$qid];
        $options->responseMinRecord = 1;
        $options->responseMaxRecord = \SurveyDynamic::model(self::$surveyId)->getMaxId();
        $options->responseCompletionState = 'all';
        $options->headingFormat = 'code';
        $options->stripHtmlCode = '0';
        $options->output = 'file';
        foreach (['long', 'short'] as $answerFormat) {
            $options->answerFormat = $answerFormat;
            $file = (new \ExportSurveyResultsService())->exportResponses(self::$surveyId, 'en', 'csv', $options);
            $csv = file_get_contents($file);
            unlink($file);

            $this->assertStringContainsString('"Exported in en: ' . self::ANSWER . '"', $csv, $answerFormat);
        }
    }

    /**
     * The survey structure keeps the type through an export and an import.
     *
     * @return void
     */
    public function testSurveyStructureKeepsTheType(): void
    {
        if (!function_exists('surveyGetXMLData')) {
            \Yii::import('application.helpers.export_helper', true);
        }
        $file = self::$tempFolder . '/question_type_registry_export.lss';
        file_put_contents($file, surveyGetXMLData(self::$surveyId));
        $result = \importSurveyFile($file, false, null, null);
        unlink($file);
        $this->assertNotEmpty($result['newsid'], 'The survey is imported: ' . json_encode($result));

        try {
            $question = \Question::model()->findByAttributes(
                ['sid' => $result['newsid'], 'parent_qid' => 0, 'title' => 'ShortText']
            );
            $this->assertSame(self::TYPE, $question->type);
            $this->assertSame(self::TYPE, $question->question_theme_name);
        } finally {
            \Yii::app()->session['loginID'] = 1;
            \Survey::model()->findByPk($result['newsid'])->delete();
        }
    }

    /**
     * Without the plugin, the type is unknown, and the question type selectors don't offer it anymore.
     *
     * @return void
     */
    public function testTypeIsNotOfferedWithoutThePlugin(): void
    {
        \Yii::app()->getPluginManager()->unsubscribe(self::$plugin, QuestionTypeRegistry::EVENT);
        try {
            $this->assertFalse((new QuestionTypeRegistry())->has(self::TYPE));
            $selectorNames = array_map(function ($theme) {
                return $theme->name;
            }, \QuestionTheme::findAllQuestionMetaDataForSelector());
            $this->assertNotContains(self::TYPE, $selectorNames);
            $this->assertArrayNotHasKey(self::TYPE, $this->getEditorQuestionTypes());
        } finally {
            self::subscribeTestPlugin();
        }
    }

    /**
     * A question can get the type of an active plugin, not an unknown type. A question keeping the type of a
     * deactivated plugin can still be saved, and a new one can get it (a survey copy or import): Its base theme
     * still says how its answers are stored.
     *
     * @return void
     */
    public function testOnlyExistingTypesCanBeSet(): void
    {
        $newQuestion = new \Question();
        $newQuestion->sid = self::$surveyId;
        $newQuestion->type = self::TYPE;
        $this->assertTrue($newQuestion->validate(['type']), 'The type of an active plugin');
        $newQuestion->type = 'shorttext';
        $this->assertFalse($newQuestion->validate(['type']), 'An unknown type');
        $newQuestion->type = \Question::QT_S_SHORT_FREE_TEXT;
        $this->assertTrue($newQuestion->validate(['type']), 'A core type');

        \Yii::app()->getPluginManager()->unsubscribe(self::$plugin, QuestionTypeRegistry::EVENT);
        try {
            $question = \Question::model()->findByPk(self::$qid);
            $this->assertTrue($question->validate(['type']), 'The unchanged type of a deactivated plugin');
            $newQuestion->type = self::TYPE;
            $this->assertTrue($newQuestion->validate(['type']), 'The type of a deactivated plugin on a new question');
            $newQuestion->type = 'shorttext';
            $this->assertFalse($newQuestion->validate(['type']), 'An unknown type, without the plugin');
        } finally {
            self::subscribeTestPlugin();
        }
    }

    /**
     * Without the plugin, the answers are still read like short free text answers: The response table still
     * has the columns of short free text, and the base theme of the type keeps how it stores them.
     *
     * @return void
     */
    public function testAnswersAreReadLikeShortFreeTextWithoutThePlugin(): void
    {
        \Yii::app()->getPluginManager()->unsubscribe(self::$plugin, QuestionTypeRegistry::EVENT);
        try {
            $fieldMap = createFieldMap(\Survey::model()->findByPk(self::$surveyId), 'full', true, false, 'en');
        } finally {
            self::subscribeTestPlugin();
        }

        $field = $fieldMap['Q' . self::$qid];
        $this->assertSame(\Question::QT_S_SHORT_FREE_TEXT, $field['type']);
        $this->assertSame(self::TYPE, $field['questiontype']);
    }

    /**
     * Without the plugin, a mandatory question of the type isn't mandatory: It is shown without answer input,
     * so the participant couldn't answer it and would be stuck on the page.
     *
     * @return void
     */
    public function testQuestionIsNotMandatoryWithoutThePlugin(): void
    {
        $question = \Question::model()->findByPk(self::$qid);
        $question->mandatory = 'Y';
        $this->assertTrue($question->save(), json_encode($question->errors));
        \Yii::app()->getPluginManager()->unsubscribe(self::$plugin, QuestionTypeRegistry::EVENT);
        try {
            $this->startSurvey();
            $questionInfo = \LimeExpressionManager::GetQuestionStatus(self::$qid)['info'];
        } finally {
            self::subscribeTestPlugin();
            $question->mandatory = 'N';
            $question->save();
        }

        $this->assertSame('N', $questionInfo['mandatory'], 'The expression manager does not ask for an answer');
    }

    /**
     * Without the plugin, a question of the type is shown without answer input instead of breaking the page.
     *
     * @return void
     */
    public function testQuestionIsShownWithoutInputWithoutThePlugin(): void
    {
        $question = \Question::model()->findByPk(self::$qid);
        \Yii::app()->getPluginManager()->unsubscribe(self::$plugin, QuestionTypeRegistry::EVENT);
        try {
            $this->startSurvey();
            list($qanda, $inputNames) = \retrieveAnswers($this->getFieldArray($question));
        } finally {
            self::subscribeTestPlugin();
        }

        $this->assertSame([], $inputNames);
        $this->assertStringNotContainsString('name="Q' . self::$qid . '"', (string) $qanda[1]);
    }

    /**
     * A mandatory question whose type can't be shown, because the plugin names no renderer, a renderer class that
     * doesn't exist or an import alias that doesn't exist, is shown without answer input and isn't mandatory: The
     * survey and the expression manager agree, so the participant isn't stuck on the page. A question of a working
     * type stays mandatory.
     *
     * @dataProvider implementationProvider
     * @param array $overrides the keys of the definition to replace
     * @param int $inputCount the expected number of answer inputs
     * @param string $mandatory the expected mandatory state in the expression manager
     * @return void
     */
    public function testQuestionIsMandatoryOnlyIfItCanBeShown(array $overrides, int $inputCount, string $mandatory): void
    {
        $question = \Question::model()->findByPk(self::$qid);
        $question->mandatory = 'Y';
        $this->assertTrue($question->save(), json_encode($question->errors));
        try {
            [$questionInfo, $inputNames] = $this->withChangedPlugin($overrides, function () use ($question) {
                $this->startSurvey();
                list(, $inputNames) = \retrieveAnswers($this->getFieldArray($question));
                return [\LimeExpressionManager::GetQuestionStatus(self::$qid)['info'], $inputNames];
            });
        } finally {
            $question->mandatory = 'N';
            $question->save();
        }

        $this->assertCount($inputCount, $inputNames, 'The question is shown with answer input only if it can be');
        $this->assertSame($mandatory, $questionInfo['mandatory'], 'The expression manager asks for an answer only if it can be given');
    }

    /**
     * Definitions of the test type, with the answer inputs and the mandatory state of a mandatory question.
     *
     * @return array<string, array{array, int, string}> case => the keys of the definition to replace, the number
     *      of answer inputs, the mandatory state in the expression manager
     */
    public function implementationProvider(): array
    {
        return [
            'working type'         => [[], 1, 'Y'],
            'no renderer'          => [['renderer' => null], 0, 'N'],
            'missing class'        => [['renderer' => 'RenderMissingQuestionType'], 0, 'N'],
            'invalid import alias' => [['import' => 'missingPluginAlias.questiontypes.*'], 0, 'N'],
        ];
    }

    /**
     * A formatter of a type whose classes can't be imported is skipped, like a formatter that can't be called:
     * The response view shows the stored answer instead of failing.
     *
     * @return void
     */
    public function testFormatterIsSkippedWhenTheClassesCanNotBeImported(): void
    {
        $text = $this->withChangedPlugin(['import' => 'missingPluginAlias.questiontypes.*'], function () {
            return (new QuestionTypeRegistry())->formatAnswer(self::TYPE, self::ANSWER, 'en');
        });

        $this->assertNull($text);
    }

    /**
     * Without the plugin, the classic editor can still open a question of the type: The question gets the
     * question type and the general settings of the core type its answers are stored like.
     *
     * @return void
     */
    public function testClassicEditorUsesTheStorageTypeWithoutThePlugin(): void
    {
        $question = \Question::model()->findByPk(self::$qid);
        \Yii::app()->getPluginManager()->unsubscribe(self::$plugin, QuestionTypeRegistry::EVENT);
        try {
            $questionType = $question->getQuestionType();
            $allowAnswerOptions = $question->getAllowAnswerOptions();
            $controller = new \QuestionAdministrationController('questionAdministration');
            \Yii::app()->setController($controller);
            $getGeneralOptions = new \ReflectionMethod($controller, 'getGeneralOptions');
            $getGeneralOptions->setAccessible(true);
            $generalSettings = $getGeneralOptions->invoke($controller, self::$qid);
        } finally {
            self::subscribeTestPlugin();
        }

        $this->assertNotNull($questionType, 'The question has a question type');
        $this->assertSame(\Question::QT_S_SHORT_FREE_TEXT, $questionType->code);
        $this->assertSame(0, (int) $questionType->answerscales);
        $this->assertFalse($allowAnswerOptions, 'Like short free text, the question has no answer options');
        $this->assertArrayHasKey('mandatory', $generalSettings);
    }

    /**
     * Return the question types the new editor gets from the API, keyed by theme name.
     *
     * @return array<string, array> the question types
     */
    private function getEditorQuestionTypes(): array
    {
        $command = new QuestionTypeList(new ResponseFactory(), new ReactQuestionTypeConfig());
        return $command->run(new Request([]))->getData()['questionTypes'];
    }

    /**
     * Build the field array the survey runtime passes to the question renderer.
     *
     * @param \Question $question the question to render
     * @return array the field array
     */
    private function getFieldArray(\Question $question): array
    {
        return [$question->qid, 'Q' . $question->qid, $question->title, $question->title, $question->type, $question->gid, 'N', 'N'];
    }

    /**
     * Start the survey in group by group mode, as the survey runtime does before rendering the questions.
     *
     * @return void
     */
    private function startSurvey(): void
    {
        \Yii::app()->setConfig('surveyID', self::$surveyId);
        \Yii::app()->setController(new DummyController('dummyid'));
        \Yii::app()->loadHelper('qanda');
        // Set by the survey runtime and needed by the renderers
        $GLOBALS['thissurvey'] = getSurveyInfo(self::$surveyId);
        if (!defined('SHOW_NO_ANSWER')) {
            \setNoAnswerMode($GLOBALS['thissurvey']);
        }
        \buildsurveysession(self::$surveyId);
        // The session is reset after each test, the renderers need the survey ID of EM in it
        \LimeExpressionManager::SetSurveyId(self::$surveyId);
        // Force refresh: The tests change the plugins, and the expression manager would keep the question
        // information of the previous test
        \LimeExpressionManager::StartSurvey(
            self::$surveyId,
            'group',
            self::$testHelper->getSurveyOptions(self::$surveyId),
            true,
            0
        );
        \LimeExpressionManager::NavigateForwards();
    }

    /**
     * Write the theme folder of the test type: The config.xml of short free text, with the name, title,
     * type, CSS class and place in the new editor of the test type, without the editor title of short free
     * text and without the validation setting in the general settings.
     *
     * @param string $folder the theme folder
     * @return void
     */
    private static function writeThemeFolder(string $folder): void
    {
        if (!is_dir($folder)) {
            mkdir($folder, 0777, true);
        }
        $xml = file_get_contents(
            \Yii::app()->getConfig('rootdir') . '/application/views/survey/questions/answer/shortfreetext/config.xml'
        );
        $xml = str_replace(
            [
                '<name>shortfreetext</name>',
                '<title>Short free text</title>',
                '<questionType>S</questionType>',
                '<class>text-short</class>',
                '<attribute>preg</attribute>',
                '<editorSortOrder>10</editorSortOrder>',
                '<editorTitle>Short text</editorTitle>',
            ],
            [
                '<name>' . self::TYPE . '</name>',
                '<title>Demo text theme</title>',
                '<questionType>' . self::TYPE . '</questionType>',
                '<class>demo-text</class>',
                '',
                '<editorSortOrder>5</editorSortOrder>',
                '',
            ],
            $xml
        );
        file_put_contents($folder . '/config.xml', $xml);
    }

    /**
     * Create the test plugin: It adds the test type, implemented by the short free text classes.
     *
     * @param array $overrides keys of the definition to replace, e.g. to break the type
     * @return \PluginBase the test plugin
     */
    private static function createTestPlugin(array $overrides = []): \PluginBase
    {
        $plugin = new class (\Yii::app()->getPluginManager(), null) extends \PluginBase {
            /** @var string the code of the test type */
            public $questionType;

            /** @var string the theme folder of the test type */
            public $themeFolder;

            /** @var array keys of the definition to replace */
            public $overrides = [];

            /**
             * Nothing to initialize: The test subscribes the plugin itself.
             *
             * @return void
             */
            public function init()
            {
            }

            /**
             * Add the test question type.
             *
             * @return void
             */
            public function listQuestionTypes()
            {
                $this->getEvent()->append('questionTypes', [
                    $this->questionType => array_merge([
                        'description'     => 'Demo text &amp;',
                        'group'           => 'Text questions',
                        'class'           => 'demo-text',
                        'import'          => 'questiontypes.ShortFreeText.*',
                        'renderer'        => 'RenderShortFreeText',
                        'dataSet'         => 'DataSetShortFreeText',
                        'storesLike'      => \Question::QT_S_SHORT_FREE_TEXT,
                        'themeFolder'     => $this->themeFolder,
                        'answerFormatter' => PluginQuestionTypeTest::class . '::formatAnswer',
                        'exportFormatter' => PluginQuestionTypeTest::class . '::formatExportAnswer',
                    ], $this->overrides),
                ]);
            }
        };
        $plugin->questionType = self::TYPE;
        $plugin->themeFolder = self::$themeFolder;
        $plugin->overrides = $overrides;
        return $plugin;
    }

    /**
     * Run a test with a copy of the test plugin whose definition is changed, instead of the test plugin.
     *
     * @param array $overrides the keys of the definition to replace
     * @param callable $test the test, called while the changed copy is subscribed
     * @return mixed what the test returns
     */
    private function withChangedPlugin(array $overrides, callable $test)
    {
        $pluginManager = \Yii::app()->getPluginManager();
        $changedPlugin = self::createTestPlugin($overrides);
        $pluginManager->unsubscribe(self::$plugin, QuestionTypeRegistry::EVENT);
        $pluginManager->subscribe($changedPlugin, QuestionTypeRegistry::EVENT, 'listQuestionTypes');
        try {
            return $test();
        } finally {
            $pluginManager->unsubscribe($changedPlugin, QuestionTypeRegistry::EVENT);
            self::subscribeTestPlugin();
        }
    }

    /**
     * Subscribe the test plugin to the event of the question type registry.
     *
     * @return void
     */
    private static function subscribeTestPlugin(): void
    {
        \Yii::app()->getPluginManager()->subscribe(self::$plugin, QuestionTypeRegistry::EVENT, 'listQuestionTypes');
    }
}
