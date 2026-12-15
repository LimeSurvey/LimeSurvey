<?php

namespace ls\tests\unit\helpers\remotecontrol;

/**
 * Access codes posted through the RemoteControl API.
 */
class ParticipantAccessCodeTest extends BaseTest
{
    /**
     * Import a survey and create its participant table.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_143933.lss');
        \Token::createTable(self::$surveyId);
        // The API checks the cached table names
        \Yii::app()->db->schema->refresh();
    }

    /**
     * add_participants refuses an access code with characters that are not allowed, the other participants are saved.
     *
     * @return void
     */
    public function testAddParticipantsRefusesAccessCodeWithCharactersNotAllowed()
    {
        $sessionKey = $this->handler->get_session_key($this->getUsername(), $this->getPassword());
        $result = $this->handler->add_participants(
            $sessionKey,
            self::$surveyId,
            [
                ['firstname' => 'Valid', 'token' => 'apivalid'],
                ['firstname' => 'Invalid', 'token' => 'api$invalid'],
                ['firstname' => 'Duplicate', 'token' => ' apivalid '],
            ],
            false
        );
        $this->assertSame('apivalid', $result[0]['token']);
        $this->assertArrayHasKey('errors', $result[1]);
        $this->assertArrayHasKey('token', $result[1]['errors']);
        $this->assertArrayHasKey('errors', $result[2]);
        $this->assertSame('0', (string) \Token::model(self::$surveyId)->countByAttributes(['token' => 'apiinvalid']));
        $this->assertSame('1', (string) \Token::model(self::$surveyId)->countByAttributes(['token' => 'apivalid']));
    }

    /**
     * set_participant_properties refuses to change the access code to one with characters that are not allowed.
     *
     * @return void
     */
    public function testSetParticipantPropertiesRefusesAccessCodeWithCharactersNotAllowed()
    {
        $sessionKey = $this->handler->get_session_key($this->getUsername(), $this->getPassword());
        $added = $this->handler->add_participants($sessionKey, self::$surveyId, [['firstname' => 'Update', 'token' => 'apiupdate']], false);
        $tid = $added[0]['tid'];

        $result = $this->handler->set_participant_properties($sessionKey, self::$surveyId, $tid, ['token' => 'api$update']);
        $this->assertArrayHasKey('error_code', $result);
        $this->assertSame('1', (string) \Token::model(self::$surveyId)->countByAttributes(['tid' => $tid, 'token' => 'apiupdate']));

        $result = $this->handler->set_participant_properties($sessionKey, self::$surveyId, $tid, ['firstname' => 'Updated']);
        $this->assertSame('Updated', $result['firstname']);
    }
}
