<?php

namespace ls\tests\unit\api\command;

use LimeSurvey\Api\Command\Request\Request;
use LimeSurvey\Api\Command\Response\ResponseFactory;
use LimeSurvey\Api\Command\Response\Status\StatusErrorUnauthorised;
use LimeSurvey\Api\Command\Response\Status\StatusSuccess;
use LimeSurvey\Api\Command\V1\SurveyQuestionsFieldname;
use ls\tests\TestBaseClass;
use ls\tests\unit\api\command\mixin\AssertResponse;
use Mockery;
use Permission;

/**
 * Tests the permission check of the survey questions fieldname command.
 */
class SurveyQuestionsFieldnameTest extends TestBaseClass
{
    use AssertResponse;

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
     * Reading the survey is enough to get its field names, as for the survey
     * details: Before, the command checked a permission that doesn't exist, so
     * only the survey owner and superadmins got them.
     *
     * @return void
     */
    public function testSurveyReadGivesTheFieldnames(): void
    {
        $response = $this->runWithSurveyRead(true);

        $this->assertResponseStatus($response, new StatusSuccess());
        $this->assertNotEmpty($response->getData());
    }

    /**
     * Without the survey read permission, the field names are refused.
     *
     * @return void
     */
    public function testWithoutSurveyReadTheFieldnamesAreRefused(): void
    {
        $this->assertResponseStatus($this->runWithSurveyRead(false), new StatusErrorUnauthorised());
    }

    /**
     * Runs the command for the test survey with a user who may, or may not, read it.
     *
     * @param bool $canReadSurvey Whether the user has the survey read permission.
     * @return \LimeSurvey\Api\Command\Response\Response The response of the command.
     */
    private function runWithSurveyRead(bool $canReadSurvey)
    {
        $surveyId = (int) self::$surveyId;
        $permission = Mockery::mock(Permission::class)->makePartial();
        $permission->shouldReceive('hasSurveyPermission')
            ->andReturnUsing(function ($sid, $name, $crud = 'read') use ($surveyId, $canReadSurvey) {
                return $canReadSurvey && (int) $sid === $surveyId && $name === 'survey' && $crud === 'read';
            });

        $command = new SurveyQuestionsFieldname(\Yii::app(), $permission, new ResponseFactory());
        return $command->run(new Request(['_id' => $surveyId]));
    }
}
