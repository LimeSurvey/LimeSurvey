<?php

namespace ls\tests;

use Token;

/**
 * Tests for creating the participant table of a survey that already has responses.
 */
class TokenCreateTableTest extends TestBaseClass
{
    /**
     * Import and activate a survey without participant table.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        // The participant columns of the responses are only available to users who may read the participants
        \Yii::app()->session['loginID'] = 1;

        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_161359_quickTranslation.lss');
        (new \SurveyActivator(self::$testSurvey))->activate();
        \Yii::app()->db->schema->refresh();
    }

    /**
     * After the participant table was created, the rest of the request knows it:
     * Also when the list of tables was read before, and the response model was used before.
     *
     * @return void
     */
    public function testParticipantTableIsKnownInTheSameRequest()
    {
        $this->assertFalse(tableExists('tokens_' . self::$surveyId), 'The survey has no participant table yet.');
        $this->assertArrayNotHasKey('tokens', \Response::model(self::$surveyId)->getMetaData()->relations);

        $this->assertNotNull(Token::createTable(self::$surveyId), 'The participant table was created.');

        $this->assertTrue(tableExists('tokens_' . self::$surveyId));
        $this->assertArrayHasKey('tokens', \Response::model(self::$surveyId)->getMetaData()->relations);
        $this->assertSame(0, (int) Token::model(self::$surveyId)->count());
    }
}
