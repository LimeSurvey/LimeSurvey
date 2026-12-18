<?php

namespace ls\tests\unit\helpers;

use LimeExpressionManager;
use ls\tests\DummyController;
use ls\tests\TestBaseClass;

/**
 * A question code like "Q123" can also be the field name of another question (the one with qid 123).
 * Expressions written by the survey author must then refer to the question with that code, and the
 * expressions LimeSurvey generates itself must still refer to the question they were generated for.
 *
 * @group em
 */
class QuestionCodeFieldNameClashTest extends TestBaseClass
{
    /** @var \Question First question: Yes/No, its code becomes the field name of the second question */
    private static $first;

    /** @var \Question Second question: numerical with built-in validations, shown if the first one is "Y" */
    private static $second;

    /**
     * Imports the survey (q1 Yes/No, q2 text with relevance q1 == "Y") and swaps the codes with the field names:
     * q1 becomes "Q<qid of q2>" and q2 becomes "Q<qid of q1>".
     * q2 becomes a numerical question with a minimum value, a regular expression and a validation equation.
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
                'type' => \Question::QT_N_NUMERICAL,
                'relevance' => 'Q' . $second->qid . '.NAOK == "Y"',
                'preg' => '/^[0-9]+$/',
            ]
        );
        foreach (['min_num_value_n' => '1', 'em_validation_q' => 'this > 0'] as $attribute => $value) {
            \Yii::app()->db->createCommand()->insert(
                '{{question_attributes}}',
                ['qid' => $second->qid, 'attribute' => $attribute, 'value' => $value, 'language' => '']
            );
        }
        self::$first = \Question::model()->findByPk($first->qid);
        self::$second = \Question::model()->findByPk($second->qid);

        LimeExpressionManager::SetDirtyFlag();
        LimeExpressionManager::SetSurveyId(self::$surveyId);
        LimeExpressionManager::singleton()->setVariableAndTokenMappingsForExpressionManager(self::$surveyId, true);
    }

    /**
     * Returns the qid of the question a variable name in an expression refers to.
     *
     * @param string $variable Variable name, without attribute
     * @return int
     */
    private function qidOf(string $variable): int
    {
        return (int) LimeExpressionManager::GetVarAttribute($variable . '.NAOK', 'qid', null, -1, -1);
    }

    /**
     * Asserts that every variable used in an expression refers to the given question.
     *
     * @param int $qid Expected question
     * @param string $expression Expression, its variables are the words that are known to Expression Manager
     * @param string $what Description of the expression for the failure message
     * @return void
     */
    private function assertAllVariablesReferTo(int $qid, string $expression, string $what): void
    {
        preg_match_all('/\b([A-Za-z][A-Za-z0-9_]*)(?:\.[A-Za-z]+)?\b(?!\s*\()/', $expression, $matches);
        $variables = array_filter(array_unique($matches[1]), [LimeExpressionManager::class, 'isValidVariable']);
        $this->assertNotEmpty($variables, sprintf('%s "%s" uses a variable', $what, $expression));
        foreach ($variables as $variable) {
            $this->assertSame(
                $qid,
                $this->qidOf($variable),
                sprintf('%s in %s "%s" refers to question %d', $variable, $what, $expression, $qid)
            );
        }
    }

    /**
     * A question code that equals the field name of another question refers to the question with that code,
     * whether the question with the code comes before or after the other question.
     *
     * @return void
     */
    public function testQuestionCodeTakesPrecedenceOverFieldName(): void
    {
        $this->assertSame(self::$first->qid, $this->qidOf(self::$first->title));
        $this->assertSame(self::$second->qid, $this->qidOf(self::$second->title));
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

    /**
     * The validations LimeSurvey generates for a question (minimum value, regular expression, validation
     * equation with "this") refer to that question, also when another question has its field name as code.
     *
     * @return void
     */
    public function testGeneratedValidationsReferToTheirOwnQuestion(): void
    {
        $LEM = LimeExpressionManager::singleton();
        $LEM->_CreateSubQLevelRelevanceAndValidationEqns();
        $validationEqns = (new \ReflectionProperty($LEM, 'qid2validationEqn'))->getValue($LEM);

        $this->assertArrayHasKey(self::$second->qid, $validationEqns);
        $equations = $validationEqns[self::$second->qid]['eqn'];
        $this->assertArrayHasKey('value_range', $equations);
        $this->assertArrayHasKey('regex_validation', $equations);
        $this->assertArrayHasKey('q_fn_validation', $equations);
        foreach ($equations as $class => $equation) {
            $this->assertAllVariablesReferTo(self::$second->qid, $equation, $class);
        }
    }

    /**
     * "self" expands to variable names of the question itself.
     *
     * @return void
     */
    public function testSelfExpandsToTheQuestionItself(): void
    {
        $LEM = LimeExpressionManager::singleton();
        $knownVars = (new \ReflectionProperty($LEM, 'knownVars'))->getValue($LEM);
        $qseq = (int) $knownVars['Q' . self::$second->qid]['qseq'];

        $this->assertAllVariablesReferTo(
            self::$second->qid,
            LimeExpressionManager::GetAllVarNamesForQ($qseq, 'self.NAOK'),
            'self'
        );
    }
}
