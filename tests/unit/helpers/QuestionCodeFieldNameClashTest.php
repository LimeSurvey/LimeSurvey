<?php

namespace ls\tests\unit\helpers;

use LimeExpressionManager;
use ls\tests\DummyController;
use ls\tests\TestBaseClass;

/**
 * A question code like "Q123" can also be the field name of another question (the one with qid 123).
 * Expressions must then refer to the question with that code, not to the question with that qid.
 *
 * @group em
 */
class QuestionCodeFieldNameClashTest extends TestBaseClass
{
    /** @var \Question First question: Yes/No, its code becomes the field name of the second question */
    private static $first;

    /** @var \Question Second question: free text, shown if the first one is answered "Y" */
    private static $second;

    /**
     * Imports the survey (q1 Yes/No, q2 text with relevance q1 == "Y") and swaps the codes
     * with the field names: q1 becomes "Q<qid of q2>" and q2 becomes "Q<qid of q1>".
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_186734.lss');

        $first = \Question::model()->findByAttributes(['sid' => self::$surveyId, 'title' => 'q1']);
        $second = \Question::model()->findByAttributes(['sid' => self::$surveyId, 'title' => 'q2']);
        \Question::model()->updateByPk($first->qid, ['title' => 'Q' . $second->qid]);
        \Question::model()->updateByPk(
            $second->qid,
            [
                'title' => 'Q' . $first->qid,
                'relevance' => 'Q' . $second->qid . '.NAOK == "Y"',
            ]
        );
        self::$first = \Question::model()->findByPk($first->qid);
        self::$second = \Question::model()->findByPk($second->qid);

        LimeExpressionManager::SetSurveyId(self::$surveyId);
        LimeExpressionManager::singleton()->setVariableAndTokenMappingsForExpressionManager(self::$surveyId, true);
    }

    /**
     * A question code that equals the field name of another question refers to the question with that code,
     * whether the question with the code comes before or after the other question.
     *
     * @return void
     */
    public function testQuestionCodeTakesPrecedenceOverFieldName(): void
    {
        $this->assertSame(
            self::$first->qid,
            (int) LimeExpressionManager::GetVarAttribute(self::$first->title . '.NAOK', 'qid', null, -1, -1),
            'The code of the first question refers to the first question'
        );
        $this->assertSame(
            self::$second->qid,
            (int) LimeExpressionManager::GetVarAttribute(self::$second->title . '.NAOK', 'qid', null, -1, -1),
            'The code of the second question refers to the second question'
        );
    }

    /**
     * The condition shown in the question summary names the question the condition refers to.
     *
     * @return void
     */
    public function testPrettyPrintShowsTheReferencedQuestionCode(): void
    {
        \Yii::app()->setController(new DummyController('dummyid'));
        LimeExpressionManager::ProcessString('{' . self::$second->relevance . '}', self::$second->qid);
        $prettyPrint = LimeExpressionManager::GetLastPrettyPrintExpression();

        $this->assertStringContainsString('>' . self::$first->title . '.NAOK<', $prettyPrint);
        $this->assertStringNotContainsString('>' . self::$second->title . '.NAOK<', $prettyPrint);
    }

    /**
     * The JavaScript alias of a question code points to the question with that code,
     * also when the question with the clashing field name comes first.
     *
     * @return void
     */
    public function testJavaScriptAliasPointsToTheQuestionWithTheCode(): void
    {
        $LEM = LimeExpressionManager::singleton();
        $alias2varName = (new \ReflectionProperty($LEM, 'alias2varName'))->getValue($LEM);

        $this->assertSame('javaQ' . self::$first->qid, $alias2varName[self::$first->title]['jsName']);
        $this->assertSame('javaQ' . self::$second->qid, $alias2varName[self::$second->title]['jsName']);
    }
}
