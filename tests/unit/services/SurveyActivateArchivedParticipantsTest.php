<?php

namespace ls\tests;

use LimeSurvey\DI;
use LimeSurvey\Models\Services\SurveyActivate;

/**
 * Tests whether restoring a survey's archives would also restore a participant table.
 */
class SurveyActivateArchivedParticipantsTest extends TestBaseClass
{
    /**
     * Imports the test survey.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_376789_quotas.lss');
    }

    /**
     * A survey without archived participant table has none to restore. An
     * archived participant table of the survey is found.
     *
     * @return void
     */
    public function testFindsTheArchivedParticipantTable(): void
    {
        $surveyActivate = DI::getContainer()->get(SurveyActivate::class);
        $this->assertFalse($surveyActivate->hasArchivedParticipants(self::$surveyId));

        $table = '{{old_tokens_' . self::$surveyId . '_20250101000000}}';
        \Yii::app()->db->createCommand()->createTable($table, ['tid' => 'pk']);
        \Yii::app()->db->schema->refresh();
        try {
            $this->assertTrue($surveyActivate->hasArchivedParticipants(self::$surveyId));
        } finally {
            \Yii::app()->db->createCommand()->dropTable($table);
            \Yii::app()->db->schema->refresh();
        }
    }
}
