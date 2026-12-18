<?php

namespace ls\tests\unit\helpers;

use LimeExpressionManager;
use ls\tests\TestBaseClass;

/**
 * Conditions on a question whose code is the field name of another question (e.g. code "Q12" and the question
 * with qid 12) must refer to the question of the condition, both in the relevance stored by earlier versions
 * and in the relevance generated again from the conditions.
 *
 * @group em
 */
class ConditionQuestionCodeClashTest extends TestBaseClass
{
    /** @var \Question The question used in the condition of G03Q05, its code is the field name of G03Q06 */
    private static $conditionQuestion;

    /** @var \Question The question with the condition */
    private static $questionWithCondition;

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
        $otherQuestion = \Question::model()->findByAttributes(['sid' => self::$surveyId, 'title' => 'G03Q06']);
        self::$questionWithCondition = \Question::model()->findByAttributes(
            ['sid' => self::$surveyId, 'title' => 'G03Q05']
        );
        \Question::model()->updateByPk($conditionQuestion->qid, ['title' => 'Q' . $otherQuestion->qid]);
        self::$conditionQuestion = \Question::model()->findByPk($conditionQuestion->qid);
    }

    /**
     * Returns the qid of the question the first variable of a relevance equation refers to.
     *
     * @param string $relevance Relevance equation like ((Q12.NAOK == "AO01"))
     * @return int
     */
    private function qidInRelevance(string $relevance): int
    {
        $this->assertMatchesRegularExpression('/^\(\(([A-Za-z0-9_]+)\.NAOK == "AO01"\)\)$/', $relevance);
        preg_match('/^\(\(([A-Za-z0-9_]+)\.NAOK/', $relevance, $matches);
        LimeExpressionManager::SetDirtyFlag();
        LimeExpressionManager::SetSurveyId(self::$surveyId);
        LimeExpressionManager::singleton()->setVariableAndTokenMappingsForExpressionManager(self::$surveyId, true);
        return (int) LimeExpressionManager::GetVarAttribute($matches[1] . '.NAOK', 'qid', null, -1, -1);
    }

    /**
     * The relevance stored from the conditions uses the question code, which refers to the question of the condition.
     *
     * @return void
     */
    public function testStoredRelevanceRefersToTheConditionQuestion(): void
    {
        $qid = self::$questionWithCondition->qid;
        \Question::model()->updateByPk($qid, ['relevance' => '((' . self::$conditionQuestion->title . '.NAOK == "AO01"))']);

        $this->assertSame(
            self::$conditionQuestion->qid,
            $this->qidInRelevance(\Question::model()->findByPk($qid)->relevance)
        );
    }

    /**
     * The relevance generated again from the conditions refers to the question of the condition.
     *
     * @return void
     */
    public function testRegeneratedRelevanceRefersToTheConditionQuestion(): void
    {
        $qid = self::$questionWithCondition->qid;
        LimeExpressionManager::UpgradeConditionsToRelevance(null, $qid);

        $this->assertSame(
            self::$conditionQuestion->qid,
            $this->qidInRelevance(\Question::model()->findByPk($qid)->relevance)
        );
    }
}
