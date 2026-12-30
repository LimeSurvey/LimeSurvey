<?php

namespace ls\tests\unit\services\QuestionAggregateService;

use LimeSurvey\DI;
use LimeSurvey\Models\Services\QuestionAggregateService\QuestionService;
use LimeSurvey\Models\Services\QuestionAggregateService\SubQuestionsService;
use ls\tests\TestBaseClass;
use Question;
use QuestionL10n;

/**
 * Subquestions on the scales a question loses with its type change (issue #20941).
 */
class QuestionTypeChangeSubquestionScalesTest extends TestBaseClass
{
    /** @var QuestionService */
    private $questionService;

    /**
     * Imports a survey with an Array (numbers) NUMBERS and an Array (texts) TEXTS,
     * each with the rows SY1, SY2 and the columns SX1, SX2.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        static::importSurvey(self::$surveysFolder . '/limesurvey_survey_20819_quexml_array_numbers.lss');
    }

    /**
     * Gets the question service.
     *
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->questionService = DI::getContainer()->get(QuestionService::class);
    }

    /**
     * The arrays with rows and columns have two subquestion scales.
     *
     * @return void
     */
    public function testSubquestionScales()
    {
        $scales = $this->questionService->getSubquestionScales();

        $this->assertSame(2, $scales[Question::QT_COLON_ARRAY_NUMBERS]);
        $this->assertSame(2, $scales[Question::QT_SEMICOLON_ARRAY_TEXT]);
        $this->assertSame(1, $scales[Question::QT_M_MULTIPLE_CHOICE]);
        $this->assertSame(0, $scales[Question::QT_S_SHORT_FREE_TEXT]);
    }

    /**
     * A type with two scales keeps the rows and the columns.
     *
     * @return void
     */
    public function testChangeToTypeWithTwoScalesKeepsColumns()
    {
        $question = $this->getQuestionByTitle('NUMBERS');

        $this->changeType($question, Question::QT_SEMICOLON_ARRAY_TEXT, 'arrays/texts');

        $this->assertSame(['SX1', 'SX2', 'SY1', 'SY2'], $this->getSubquestionCodes($question->qid));
    }

    /**
     * A type with one scale deletes the columns and their texts, and keeps the rows.
     *
     * @depends testChangeToTypeWithTwoScalesKeepsColumns
     * @return void
     */
    public function testChangeToTypeWithOneScaleDeletesColumns()
    {
        $question = $this->getQuestionByTitle('NUMBERS');
        $columnIds = $this->getSubquestionIds($question->qid, 1);
        $this->assertCount(2, $columnIds);

        $this->changeType($question, Question::QT_M_MULTIPLE_CHOICE, 'multiplechoice');

        $this->assertSame(['SY1', 'SY2'], $this->getSubquestionCodes($question->qid));
        $this->assertSame([], $this->getSubquestionIds($question->qid, 1));
        $this->assertSame(
            0,
            (int) QuestionL10n::model()->count(
                (new \CDbCriteria())->addInCondition('qid', $columnIds)
            )
        );
    }

    /**
     * Saving subquestions doesn't save columns for a type with one scale, and deletes
     * the ones still stored.
     *
     * @depends testChangeToTypeWithOneScaleDeletesColumns
     * @return void
     */
    public function testSavingSubquestionsSkipsColumns()
    {
        $question = $this->getQuestionByTitle('NUMBERS');
        $data = [];
        foreach (Question::model()->findAllByAttributes(['parent_qid' => $question->qid]) as $subquestion) {
            $data[$subquestion->qid] = [0 => ['code' => $subquestion->title]];
        }
        $data['new1'] = [1 => ['code' => 'SX9', 'subquestionl10n' => ['en' => 'Column']]];

        // Other tests may leave a mocked Question model in the container
        DI::getContainer()
            ->make(SubQuestionsService::class, ['modelQuestion' => Question::model()])
            ->save($question, $data);

        $this->assertSame(['SY1', 'SY2'], $this->getSubquestionCodes($question->qid));
    }

    /**
     * In an active survey, saving a question doesn't delete the columns left over from a
     * type change before the fix: The response table has columns for them.
     *
     * @depends testSavingSubquestionsSkipsColumns
     * @return void
     */
    public function testSaveInActiveSurveyKeepsLeftoverColumns()
    {
        $question = $this->getQuestionByTitle('NUMBERS');
        $this->addColumn($question, 'SX9');
        $this->assertSame(['SX9', 'SY1', 'SY2'], $this->getSubquestionCodes($question->qid));

        \Survey::model()->updateByPk(self::$surveyId, ['active' => 'Y']);
        \Survey::model()->resetCache();
        try {
            $this->assertTrue($this->getQuestionByTitle('NUMBERS')->save());
        } finally {
            \Survey::model()->updateByPk(self::$surveyId, ['active' => 'N']);
            \Survey::model()->resetCache();
        }

        $this->assertSame(['SX9', 'SY1', 'SY2'], $this->getSubquestionCodes($question->qid));
    }

    /**
     * In an inactive survey, saving a question deletes the columns left over from a type
     * change before the fix.
     *
     * @depends testSaveInActiveSurveyKeepsLeftoverColumns
     * @return void
     */
    public function testSaveInInactiveSurveyDeletesLeftoverColumns()
    {
        $question = $this->getQuestionByTitle('NUMBERS');
        $this->assertSame(['SX9', 'SY1', 'SY2'], $this->getSubquestionCodes($question->qid));

        $this->assertTrue($question->save());

        $this->assertSame(['SY1', 'SY2'], $this->getSubquestionCodes($question->qid));
    }

    /**
     * Deleting the columns doesn't renumber the questions of the group: The renumbered
     * order would be overwritten by the next save of the changed question.
     *
     * @return void
     */
    public function testDeletingColumnsKeepsQuestionOrder()
    {
        $question = $this->getQuestionByTitle('TEXTS');
        $this->assertSame(['SX1', 'SX2', 'SY1', 'SY2'], $this->getSubquestionCodes($question->qid));
        // Gaps in the order of the group's questions
        $groupQuestions = Question::model()->findAllByAttributes(['gid' => $question->gid, 'parent_qid' => 0]);
        foreach ($groupQuestions as $groupQuestion) {
            Question::model()->updateByPk($groupQuestion->qid, ['question_order' => 10 * $groupQuestion->question_order + 5]);
        }
        $orders = $this->getQuestionOrders((int) $question->gid);
        $question = $this->getQuestionByTitle('TEXTS');

        $this->changeType($question, Question::QT_F_ARRAY, 'arrays/array');

        $this->assertSame(['SY1', 'SY2'], $this->getSubquestionCodes($question->qid));
        $this->assertSame($orders, $this->getQuestionOrders((int) $question->gid));
    }

    /**
     * A type without subquestions deletes them all.
     *
     * @depends testDeletingColumnsKeepsQuestionOrder
     * @return void
     */
    public function testChangeToTypeWithoutSubquestionsDeletesThem()
    {
        $question = $this->getQuestionByTitle('TEXTS');
        $this->assertSame(['SY1', 'SY2'], $this->getSubquestionCodes($question->qid));

        $this->changeType($question, Question::QT_S_SHORT_FREE_TEXT, 'shortfreetext');

        $this->assertSame(Question::QT_S_SHORT_FREE_TEXT, $this->getQuestionByTitle('TEXTS')->type);
        $this->assertSame([], $this->getSubquestionCodes($question->qid));
    }

    /**
     * Saves a new question type.
     *
     * @param Question $question The question
     * @param string $type The new type code
     * @param string $themeName The new theme name
     * @return void
     */
    private function changeType(Question $question, string $type, string $themeName)
    {
        $this->questionService->save([
            'sid' => self::$surveyId,
            'question' => [
                'qid' => $question->qid,
                'sid' => self::$surveyId,
                'type' => $type,
                'question_theme_name' => $themeName,
            ],
        ]);
    }

    /**
     * Stores a subquestion on the column scale, as a type change before the fix left it.
     *
     * @param Question $question The parent question
     * @param string $code The subquestion code
     * @return void
     */
    private function addColumn(Question $question, string $code)
    {
        $column = new Question();
        $column->sid = $question->sid;
        $column->gid = $question->gid;
        $column->parent_qid = $question->qid;
        $column->type = $question->type;
        $column->title = $code;
        $column->scale_id = 1;
        $column->question_order = 1;
        $this->assertTrue($column->save(), print_r($column->getErrors(), true));
    }

    /**
     * Finds a question of the test survey by code.
     *
     * @param string $title The question code
     * @return Question The question
     */
    private function getQuestionByTitle(string $title): Question
    {
        $question = Question::model()->findByAttributes([
            'sid' => self::$surveyId,
            'parent_qid' => 0,
            'title' => $title,
        ]);
        $this->assertNotNull($question);
        return $question;
    }

    /**
     * Returns the sorted codes of a question's subquestions.
     *
     * @param int $qid The question ID
     * @return string[] The subquestion codes
     */
    private function getSubquestionCodes(int $qid): array
    {
        $codes = array_map(
            function (Question $subquestion) {
                return (string) $subquestion->title;
            },
            Question::model()->findAllByAttributes(['parent_qid' => $qid])
        );
        sort($codes);
        return $codes;
    }

    /**
     * Returns the question order of the questions in a group.
     *
     * @param int $gid The group ID
     * @return array<int, int> The question order indexed by question ID
     */
    private function getQuestionOrders(int $gid): array
    {
        $orders = [];
        foreach (Question::model()->findAllByAttributes(['gid' => $gid, 'parent_qid' => 0]) as $question) {
            $orders[(int) $question->qid] = (int) $question->question_order;
        }
        ksort($orders);
        return $orders;
    }

    /**
     * Returns the IDs of a question's subquestions on a scale.
     *
     * @param int $qid The question ID
     * @param int $scaleId The scale ID
     * @return int[] The subquestion IDs
     */
    private function getSubquestionIds(int $qid, int $scaleId): array
    {
        return array_map(
            function (Question $subquestion) {
                return (int) $subquestion->qid;
            },
            Question::model()->findAllByAttributes(['parent_qid' => $qid, 'scale_id' => $scaleId])
        );
    }
}
