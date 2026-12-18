<?php

namespace ls\tests\unit\helpers;

use LimeExpressionManager;
use ls\tests\TestBaseClass;

/**
 * Conditions on a question whose code is the field name of another question (e.g. code "Q12" and the question
 * with qid 12) must be turned into a relevance that refers to the question of the condition.
 */
class ConditionQuestionCodeClashTest extends TestBaseClass
{
    /** @var \Question The question used in the condition of G03Q05, its code is the field name of G03Q06 */
    private static $conditionQuestion;

    /** @var \Question The question with the condition */
    private static $questionWithCondition;

    /** @var \Question The question whose field name is the code of the condition question */
    private static $otherQuestion;

    /**
     * Imports the survey (G03Q05 shown if G03Q03 == "AO01") and gives G03Q03 the field name of G03Q06 as code.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::importSurvey(self::$surveysFolder . '/survey_fixMovedQuestionConditionsDefault.lss');

        $conditionQuestion = \Question::model()->findByAttributes(['sid' => self::$surveyId, 'title' => 'G03Q03']);
        self::$otherQuestion = \Question::model()->findByAttributes(['sid' => self::$surveyId, 'title' => 'G03Q06']);
        self::$questionWithCondition = \Question::model()->findByAttributes(
            ['sid' => self::$surveyId, 'title' => 'G03Q05']
        );
        \Question::model()->updateByPk($conditionQuestion->qid, ['title' => 'Q' . self::$otherQuestion->qid]);
        self::$conditionQuestion = \Question::model()->findByPk($conditionQuestion->qid);
        LimeExpressionManager::SetDirtyFlag();
    }

    /**
     * The relevance generated from the condition refers to the question of the condition by its field name,
     * because its code would refer to the other question.
     *
     * @return void
     */
    public function testRelevanceUsesFieldNameWhenCodeIsAnotherFieldName(): void
    {
        $qid = self::$questionWithCondition->qid;
        $fieldName = 'Q' . self::$conditionQuestion->qid;
        $relevance = LimeExpressionManager::ConvertConditionsToRelevance(self::$surveyId, $qid);

        $this->assertSame('((' . $fieldName . '.NAOK == "AO01"))', $relevance[$qid]);
        $this->assertSame(
            self::$conditionQuestion->qid,
            (int) LimeExpressionManager::GetVarAttribute($fieldName . '.NAOK', 'qid', null, -1, -1),
            'The variable in the relevance refers to the question of the condition'
        );
    }
}
