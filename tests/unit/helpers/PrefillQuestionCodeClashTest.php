<?php

namespace ls\tests\unit\helpers;

use LimeSurvey\Models\Services\SurveySessionState;
use ls\tests\TestBaseClass;

/**
 * Prefilling from the URL with a question code that is also the field name of another question (code "Q12" and the
 * question with qid 12) fills the question with that code, as in expressions.
 */
class PrefillQuestionCodeClashTest extends TestBaseClass
{
    /** @var \Question Yes/No question, its code is the field name of the second question */
    private static $first;

    /** @var \Question Long text question */
    private static $second;

    /** @var array<string, mixed> $_GET before the test */
    private $originalGet;

    /** @var string|null Request method before the test */
    private $originalMethod;

    /**
     * Imports the survey (q1 Yes/No, q2 long text) and gives q1 the field name of q2 as code.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        \Yii::import('application.helpers.frontend_helper', true);
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_186734.lss');
        $first = \Question::model()->findByAttributes(['sid' => self::$surveyId, 'title' => 'q1']);
        self::$second = \Question::model()->findByAttributes(['sid' => self::$surveyId, 'title' => 'q2']);
        \Question::model()->updateByPk($first->qid, ['title' => 'Q' . self::$second->qid]);
        self::$first = \Question::model()->findByPk($first->qid);
    }

    /**
     * Saves the request and starts with an empty survey session: no field values, no start values.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->originalGet = $_GET;
        $this->originalMethod = $_SERVER['REQUEST_METHOD'] ?? null;
        $sessionState = SurveySessionState::forSurvey((int) self::$surveyId);
        $sessionState->clear();
        $sessionState->setFieldMap(createFieldMap(\Survey::model()->findByPk(self::$surveyId), 'full', true, false));
        $sessionState->setStartingValues([]);
    }

    /**
     * Restores the request.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $_GET = $this->originalGet;
        if ($this->originalMethod === null) {
            unset($_SERVER['REQUEST_METHOD']);
        } else {
            $_SERVER['REQUEST_METHOD'] = $this->originalMethod;
        }
        parent::tearDown();
    }

    /**
     * The URL parameter named like the code of the first question fills the first question, not the second one
     * whose field name it also is.
     *
     * @return void
     */
    public function testQuestionCodeTakesPrecedenceOverFieldName(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = [self::$first->title => 'Y'];

        prefillFromCommandLine(self::$surveyId);

        $this->assertSame(
            ['Q' . self::$first->qid => 'Y'],
            SurveySessionState::forSurvey((int) self::$surveyId)->getStartingValues()
        );
    }

    /**
     * A field name that isn't a question code still fills its question.
     *
     * @return void
     */
    public function testFieldNameStillFillsItsQuestion(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = ['Q' . self::$first->qid => 'Y'];

        prefillFromCommandLine(self::$surveyId);

        $this->assertSame(
            ['Q' . self::$first->qid => 'Y'],
            SurveySessionState::forSurvey((int) self::$surveyId)->getStartingValues()
        );
    }

    /**
     * A question prefilled by its code is stored under its field name: when the survey starts, that field name fills
     * the question, also when it is the code of another question.
     *
     * @return void
     */
    public function testPrefilledQuestionIsFilledAtStart(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = [self::$second->title => 'Y'];
        prefillFromCommandLine(self::$surveyId);

        $this->startSurvey();

        $this->assertFilledQuestion(self::$second, self::$first);
    }

    /**
     * A pass-through URL parameter named like a question code and like the field name of another question fills
     * the question with the code, as in expressions.
     *
     * @return void
     */
    public function testPassThroughParameterFillsTheQuestionWithTheCode(): void
    {
        \Yii::app()->db->createCommand()->insert('{{survey_url_parameters}}', [
            'sid' => self::$surveyId,
            'parameter' => self::$first->title,
            'targetqid' => self::$first->qid,
        ]);
        try {
            $_SERVER['REQUEST_METHOD'] = 'GET';
            $_GET = [self::$first->title => 'Y'];
            checkPassthruLabel(
                self::$surveyId,
                false,
                SurveySessionState::forSurvey((int) self::$surveyId)->getFieldMap()
            );
        } finally {
            \Yii::app()->db->createCommand()
                ->delete('{{survey_url_parameters}}', 'sid = :sid', [':sid' => self::$surveyId]);
        }

        $this->startSurvey();

        $this->assertFilledQuestion(self::$first, self::$second);
    }

    /**
     * Starts the survey with the start values in the session.
     *
     * @return void
     */
    private function startSurvey(): void
    {
        \Yii::app()->setController(new \ls\tests\DummyController('dummyid'));
        \LimeExpressionManager::StartSurvey(
            self::$surveyId,
            'group',
            self::$testHelper->getSurveyOptions(self::$surveyId),
            false,
            0
        );
    }

    /**
     * Asserts that the start value "Y" filled one question and not the other, and is saved for that question.
     *
     * @param \Question $filled The question that must be filled
     * @param \Question $empty The question that must stay empty
     * @return void
     */
    private function assertFilledQuestion(\Question $filled, \Question $empty): void
    {
        $sessionState = SurveySessionState::forSurvey((int) self::$surveyId);
        $this->assertSame('Y', $sessionState->getFieldValue('Q' . $filled->qid), 'Filled question');
        $this->assertNull($sessionState->getFieldValue('Q' . $empty->qid), 'Empty question');
        $toSave = new \ReflectionMethod(\LimeExpressionManager::class, 'getStartingValuesToSave');
        $toSave->setAccessible(true);
        $this->assertSame(
            ['Q' . $filled->qid],
            array_keys($toSave->invoke(\LimeExpressionManager::singleton())),
            'Saved start values'
        );
    }

    /**
     * Which field a prefill parameter fills: the code of a single-field question comes before a field name,
     * a field name before a subquestion code (as in expressions), and unknown names fill nothing.
     *
     * @return void
     */
    public function testPrefillFieldnameFollowsTheExpressionRules(): void
    {
        $fieldMap = ['Q7' => [], 'Q12' => [], 'Q7_S99' => [], 'Q12_S34' => [], 'Q15' => []];
        $questionCodes = ['Q12' => 'Q7', 'Q7' => 'Q12', 'Q12_S34' => 'Q7_S99', 'age' => 'Q15'];

        $this->assertSame('Q7', getPrefillFieldname('Q12', $fieldMap, $questionCodes), 'question code');
        $this->assertSame('Q15', getPrefillFieldname('age', $fieldMap, $questionCodes), 'question code without clash');
        $this->assertSame('Q12_S34', getPrefillFieldname('Q12_S34', $fieldMap, $questionCodes), 'field name before subquestion code');
        $this->assertSame('Q7_S99', getPrefillFieldname('Q7_S99', $fieldMap, $questionCodes), 'field name');
        $this->assertNull(getPrefillFieldname('unknown', $fieldMap, $questionCodes), 'unknown name');
    }

    /**
     * The ordinary prefill still fills the target of a pass-through parameter: in preview, where pass-through
     * parameters are skipped, the value is not lost.
     *
     * @return void
     */
    public function testOrdinaryPrefillStillFillsThePassThroughTarget(): void
    {
        \Yii::app()->db->createCommand()->insert('{{survey_url_parameters}}', [
            'sid' => self::$surveyId,
            'parameter' => self::$first->title,
            'targetqid' => self::$first->qid,
        ]);
        try {
            $_SERVER['REQUEST_METHOD'] = 'GET';
            $_GET = [self::$first->title => 'Y'];
            prefillFromCommandLine(self::$surveyId);
        } finally {
            \Yii::app()->db->createCommand()
                ->delete('{{survey_url_parameters}}', 'sid = :sid', [':sid' => self::$surveyId]);
        }

        $this->assertSame(
            ['Q' . self::$first->qid => 'Y'],
            SurveySessionState::forSurvey((int) self::$surveyId)->getStartingValues()
        );
    }

    /**
     * A pass-through URL parameter named like the field name of its target question fills only that question,
     * also when the name is the code of another question, which the ordinary prefill would fill.
     *
     * @return void
     */
    public function testPassThroughParameterOnlyFillsItsTarget(): void
    {
        \Yii::app()->db->createCommand()->insert('{{survey_url_parameters}}', [
            'sid' => self::$surveyId,
            'parameter' => 'Q' . self::$second->qid,
            'targetqid' => self::$second->qid,
        ]);
        try {
            $_SERVER['REQUEST_METHOD'] = 'GET';
            $_GET = ['Q' . self::$second->qid => 'Y'];
            // As when the survey starts: ordinary prefill first, then the pass-through parameters
            prefillFromCommandLine(self::$surveyId);
            checkPassthruLabel(
                self::$surveyId,
                false,
                SurveySessionState::forSurvey((int) self::$surveyId)->getFieldMap()
            );
        } finally {
            \Yii::app()->db->createCommand()
                ->delete('{{survey_url_parameters}}', 'sid = :sid', [':sid' => self::$surveyId]);
        }

        $this->startSurvey();

        $this->assertFilledQuestion(self::$second, self::$first);
    }
}
