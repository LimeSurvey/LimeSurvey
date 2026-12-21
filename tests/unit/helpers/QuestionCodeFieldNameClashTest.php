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
    /** @var \Question First question: list with "Other" and a mandatory comment, its code becomes the field name of the second question */
    private static $first;

    /** @var \Question Second question: numerical with built-in validations, shown if the first one is "Y" */
    private static $second;

    /**
     * Imports the survey (q1 Yes/No, q2 text with relevance q1 == "Y") and swaps the codes with the field names:
     * q1 becomes "Q<qid of q2>" and q2 becomes "Q<qid of q1>".
     * q1 becomes a list question with "Other" and a mandatory comment for "Other".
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
        \Question::model()->updateByPk(
            $first->qid,
            ['title' => 'Q' . $second->qid, 'type' => \Question::QT_L_LIST, 'other' => 'Y']
        );
        \Yii::app()->db->createCommand()->insert(
            '{{question_attributes}}',
            ['qid' => $first->qid, 'attribute' => 'other_comment_mandatory', 'value' => '1', 'language' => '']
        );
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
        $this->assertSame((int) self::$first->qid, $this->qidOf(self::$first->title));
        $this->assertSame((int) self::$second->qid, $this->qidOf(self::$second->title));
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
     * The mandatory comment check of "Other" in a list question refers to that question,
     * also when another question has its field name as code.
     *
     * @return void
     */
    public function testGeneratedOtherCommentValidationRefersToItsOwnQuestion(): void
    {
        $LEM = LimeExpressionManager::singleton();
        $LEM->_CreateSubQLevelRelevanceAndValidationEqns();
        $validationEqns = (new \ReflectionProperty($LEM, 'qid2validationEqn'))->getValue($LEM);

        $this->assertArrayHasKey(self::$first->qid, $validationEqns);
        $equations = $validationEqns[self::$first->qid]['eqn'];
        $this->assertArrayHasKey('other_comment_mandatory', $equations);
        $this->assertAllVariablesReferTo(self::$first->qid, $equations['other_comment_mandatory'], 'other_comment_mandatory');
    }

    /**
     * An assignment like {Q12 = "x"} stores the value in the question with that code, as the browser does.
     *
     * @return void
     */
    public function testAssignmentStoresTheValueInTheQuestionWithTheCode(): void
    {
        $sessionState = \LimeSurvey\Models\Services\SurveySessionState::forSurvey(self::$surveyId);
        $sessionState->setFieldValue('Q' . self::$first->qid, '');
        $sessionState->setFieldValue('Q' . self::$second->qid, '');

        LimeExpressionManager::SetVariableValue('=', self::$first->title, 'A1');

        $this->assertSame('A1', $sessionState->getFieldValue('Q' . self::$first->qid));
        $this->assertSame('', $sessionState->getFieldValue('Q' . self::$second->qid));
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

    /**
     * When the question code can't be used either (here a forced value with the same name hides it),
     * a generated expression keeps the field name.
     *
     * @return void
     */
    public function testGeneratedNameKeepsTheFieldNameWhenTheCodeIsHidden(): void
    {
        $LEM = LimeExpressionManager::singleton();
        $tempVars = new \ReflectionProperty($LEM, 'tempVars');
        $previous = $tempVars->getValue($LEM);
        $tempVars->setValue($LEM, [self::$second->title => ['code' => '7']]);
        try {
            $name = (new \ReflectionMethod($LEM, 'getGeneratedVarName'))
                ->invoke($LEM, 'Q' . self::$second->qid, self::$second->title);
        } finally {
            $tempVars->setValue($LEM, $previous);
        }

        $this->assertSame('Q' . self::$second->qid, $name);
    }

    /**
     * The server also names a subquestion field by question ID and subquestion code (Q<qid of a multiple choice>X).
     * A question coded like that name is that question, as in the browser, so a check generated for it with its code
     * still checks it when its field name is the code of a third question.
     *
     * @return void
     */
    public function testQuestionCodeTakesPrecedenceOverSubquestionAlias(): void
    {
        $sid = (int) self::$surveyId;
        $gid = (int) self::$first->gid;
        $db = \Yii::app()->db;
        $db->createCommand()->insert('{{questions}}', [
            'sid' => $sid, 'gid' => $gid, 'parent_qid' => 0, 'type' => \Question::QT_M_MULTIPLE_CHOICE, 'title' => 'mc',
            'other' => 'N', 'mandatory' => 'N', 'question_order' => 9, 'scale_id' => 0, 'same_default' => 0, 'relevance' => '1',
        ]);
        $multipleChoice = \Question::model()->findByAttributes(['sid' => $sid, 'title' => 'mc']);
        $db->createCommand()->insert('{{questions}}', [
            'sid' => $sid, 'gid' => $gid, 'parent_qid' => $multipleChoice->qid, 'type' => \Question::QT_M_MULTIPLE_CHOICE, 'title' => 'X',
            'other' => 'N', 'mandatory' => 'N', 'question_order' => 1, 'scale_id' => 0, 'same_default' => 0, 'relevance' => '1',
        ]);
        $subquestion = \Question::model()->findByAttributes(['sid' => $sid, 'parent_qid' => $multipleChoice->qid]);
        foreach ([$multipleChoice, $subquestion] as $question) {
            $db->createCommand()->insert('{{question_l10ns}}', ['qid' => $question->qid, 'question' => 'mc', 'help' => '', 'language' => 'en']);
        }
        // The second question gets the subquestion alias as code, its field name stays the code of the first one
        $alias = 'Q' . $multipleChoice->qid . 'X';
        \Question::model()->updateByPk(self::$second->qid, ['title' => $alias]);
        try {
            LimeExpressionManager::SetDirtyFlag();
            $LEM = LimeExpressionManager::singleton();
            $LEM->setVariableAndTokenMappingsForExpressionManager($sid, true);

            $this->assertSame((int) self::$second->qid, $this->qidOf($alias), 'The code comes before the subquestion alias');
            $name = (new \ReflectionMethod($LEM, 'getGeneratedVarName'))->invoke($LEM, 'Q' . self::$second->qid, $alias);
            $this->assertSame((int) self::$second->qid, $this->qidOf($name), 'The generated name refers to its own question');
        } finally {
            \Question::model()->updateByPk(self::$second->qid, ['title' => self::$second->title]);
            $db->createCommand()->delete('{{question_l10ns}}', ['in', 'qid', [$multipleChoice->qid, $subquestion->qid]]);
            $db->createCommand()->delete('{{questions}}', ['in', 'qid', [$multipleChoice->qid, $subquestion->qid]]);
            LimeExpressionManager::SetDirtyFlag();
            LimeExpressionManager::singleton()->setVariableAndTokenMappingsForExpressionManager($sid, true);
        }
    }

    /**
     * listifop() gets field names (e.g. from self.sgqa): a field name that is the code of another question still
     * means the field.
     *
     * @return void
     */
    public function testListifopReadsTheFieldNotTheQuestionWithThatCode(): void
    {
        $fieldName = 'Q' . self::$second->qid;

        $this->assertSame(
            (string) self::$second->qid,
            (string) exprmgr_listifop(['qid', '==', self::$second->qid, 'qid', ',', $fieldName])
        );
    }
}
