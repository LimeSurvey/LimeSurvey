<?php

namespace ls\tests;

/**
 * Safety net for the question type registry: Records how a short free text, a list (radio), a multiple
 * choice and an array question render, which inputs they post and which response columns they create.
 * Moving the question type lookups into a registry must not change any of it.
 *
 * After an intended change of the rendered HTML, run this test once with UPDATE_QUESTION_TYPE_BASELINE=1
 * and review the diff of tests/data/question_type_baseline/.
 */
class QuestionTypeBaselineTest extends TestBaseClass
{
    /**
     * Expected input names and response columns per question code. {QID} stands for the question ID,
     * {SQ001} or {A1} for the ID of the subquestion or answer option with that code.
     */
    private const EXPECTED = [
        'ShortText' => [
            'inputs'  => ['Q{QID}'],
            'columns' => ['Q{QID}' => 'text'],
        ],
        'ListRadio' => [
            'inputs'  => ['Q{QID}', 'Q{QID}_Cother'],
            'columns' => ['Q{QID}' => 'string(5)', 'Q{QID}_Cother' => 'text'],
        ],
        'MultipleChoice' => [
            'inputs'  => ['Q{QID}_S{SQ001}', 'Q{QID}_S{SQ002}', 'Q{QID}_Cother', 'Q{QID}'],
            'columns' => [
                'Q{QID}_S{SQ001}'      => 'string(5)',
                'Q{QID}_S{SQ002}'      => 'string(5)',
                'Q{QID}_Cother'        => 'text',
                'Q{QID}_Cotherchecked' => 'string(5)',
            ],
        ],
        'ArrayFlexible' => [
            'inputs'  => ['Q{QID}_S{SQ001}'],
            'columns' => ['Q{QID}_S{SQ001}' => 'string(5)'],
        ],
    ];

    /** @var string folder with the expected HTML of each question */
    private static $baselineFolder;

    /**
     * Import and activate the survey with one question of each type.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        $_POST = [];
        $_SESSION = [];

        self::$baselineFolder = self::$dataFolder . '/question_type_baseline';
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_731906_question_type_registry.lss');
        self::$testHelper->activateSurvey(self::$surveyId);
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
     * The question codes of the fixture survey.
     *
     * @return array<string, string[]> test case name => [question code]
     */
    public static function questionProvider(): array
    {
        return [
            'short free text' => ['ShortText'],
            'list (radio)'    => ['ListRadio'],
            'multiple choice' => ['MultipleChoice'],
            'array'           => ['ArrayFlexible'],
        ];
    }

    /**
     * The question posts the recorded inputs and renders the recorded HTML.
     *
     * @param string $title the question code
     * @return void
     * @dataProvider questionProvider
     */
    public function testRenderingIsUnchanged(string $title): void
    {
        $question = $this->getQuestion($title);
        $this->startSurvey();

        list($html, $inputNames) = $question->getRenderererObject($this->getFieldArray($question))->render();

        $this->assertSame(
            self::EXPECTED[$title]['inputs'],
            array_map(function ($inputName) use ($question) {
                return $this->normalize($inputName, $question);
            }, $inputNames),
            "$title posts the recorded inputs"
        );

        $html = $this->normalize($html, $question);
        $this->assertDoesNotMatchRegularExpression('/_S\d/', $html, 'All subquestion and answer IDs were replaced');
        $file = self::$baselineFolder . '/' . $title . '.html';
        if (getenv('UPDATE_QUESTION_TYPE_BASELINE')) {
            file_put_contents($file, $html);
        }
        $this->assertFileExists($file, "The HTML of $title was recorded");
        $this->assertSame(file_get_contents($file), $html, "$title renders the recorded HTML");
    }

    /**
     * Activating the survey creates the recorded response columns for the question.
     *
     * @param string $title the question code
     * @return void
     * @dataProvider questionProvider
     */
    public function testResponseColumnsAreUnchanged(string $title): void
    {
        $question = $this->getQuestion($title);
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

        $columns = [];
        foreach ($activator->getTableDefinition() as $column => $definition) {
            if (preg_match('/^Q' . $question->qid . '(_|$)/', $column)) {
                $columns[$this->normalize($column, $question)] = $definition;
            }
        }

        $this->assertSame(self::EXPECTED[$title]['columns'], $columns, "$title creates the recorded response columns");
    }

    /**
     * Find a question of the fixture survey by its code.
     *
     * @param string $title the question code
     * @return \Question the question
     */
    private function getQuestion(string $title): \Question
    {
        $question = \Question::model()->findByAttributes(
            ['sid' => self::$surveyId, 'parent_qid' => 0, 'title' => $title]
        );
        $this->assertNotNull($question, "The fixture survey has the question $title");
        return $question;
    }

    /**
     * Build the field array the survey runtime passes to the question renderer.
     *
     * @param \Question $question the question to render
     * @return array the field array
     */
    private function getFieldArray(\Question $question): array
    {
        return [
            $question->qid,
            'Q' . $question->qid,
            $question->title,
            $question->title,
            $question->type,
            $question->gid,
            'N',
            'N',
        ];
    }

    /**
     * Replace the database IDs of a question in a text with placeholders: The question ID becomes {QID}, and
     * the IDs of its subquestions (or, for a question without subquestions, of its answer options) become their
     * codes. The IDs differ on each import, the placeholders don't.
     *
     * @param string $text the text with database IDs
     * @param \Question $question the question whose IDs are replaced
     * @return string the text with placeholders
     */
    private function normalize(string $text, \Question $question): string
    {
        $codes = [];
        foreach ($question->subquestions as $subquestion) {
            $codes[$subquestion->qid] = $subquestion->title;
        }
        if (empty($codes)) {
            foreach ($question->answers as $answer) {
                $codes[$answer->aid] = $answer->code;
            }
        }
        $text = preg_replace_callback(
            '/Q' . $question->qid . '_S(\d+)/',
            function ($matches) use ($codes) {
                return 'Q{QID}_S{' . ($codes[$matches[1]] ?? $matches[1]) . '}';
            },
            $text
        );
        return preg_replace('/Q' . $question->qid . '(?!\d)/', 'Q{QID}', $text);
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
        \LimeExpressionManager::StartSurvey(
            self::$surveyId,
            'group',
            self::$testHelper->getSurveyOptions(self::$surveyId),
            false,
            0
        );
        \LimeExpressionManager::NavigateForwards();
    }
}
