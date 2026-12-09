<?php

namespace ls\tests\unit\api\command;

use LimeSurvey\Api\Command\Request\Request;
use LimeSurvey\Api\Command\Response\ResponseFactory;
use LimeSurvey\Api\Command\Response\Status\StatusErrorUnauthorised;
use LimeSurvey\Api\Command\Response\Status\StatusSuccess;
use LimeSurvey\Api\Command\V1\SurveyDetail\SurveyDataPermissionFilter;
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
     * Reading the survey and its content gives its field names, as for the
     * questions in the survey details: Before, the command checked a
     * permission that doesn't exist, so only the survey owner and
     * superadmins got them.
     *
     * @return void
     */
    public function testReadingTheSurveyContentGivesTheFieldnames(): void
    {
        $response = $this->runWith(['survey' => ['read'], 'surveycontent' => ['read']]);

        $this->assertResponseStatus($response, new StatusSuccess());
        $this->assertNotEmpty($response->getData());
    }

    /**
     * The results pages show the questions too, so their permissions give
     * the field names as well.
     *
     * @return void
     */
    public function testAResultsPermissionGivesTheFieldnames(): void
    {
        $response = $this->runWith(['survey' => ['read'], 'responses' => ['update']]);

        $this->assertResponseStatus($response, new StatusSuccess());
    }

    /**
     * Reading the survey alone isn't enough, as its questions aren't sent
     * with the survey details then either.
     *
     * @return void
     */
    public function testReadingOnlyTheSurveyDoesNotGiveTheFieldnames(): void
    {
        $this->assertResponseStatus($this->runWith(['survey' => ['read']]), new StatusErrorUnauthorised());
    }

    /**
     * Without the survey read permission, the field names are refused.
     *
     * @return void
     */
    public function testWithoutSurveyReadTheFieldnamesAreRefused(): void
    {
        $this->assertResponseStatus($this->runWith(['surveycontent' => ['read']]), new StatusErrorUnauthorised());
    }

    /**
     * Runs the command for the test survey with a user who has the given permissions.
     *
     * @param array<string, string[]> $granted The granted actions, by survey permission.
     * @return \LimeSurvey\Api\Command\Response\Response The response of the command.
     */
    private function runWith(array $granted)
    {
        $surveyId = (int) self::$surveyId;
        $permission = Mockery::mock(Permission::class)->makePartial();
        $permission->shouldReceive('hasSurveyPermission')
            ->andReturnUsing(function ($sid, $name, $crud = 'read') use ($surveyId, $granted) {
                return (int) $sid === $surveyId && in_array($crud, $granted[$name] ?? [], true);
            });

        $command = new SurveyQuestionsFieldname(
            \Yii::app(),
            $permission,
            new ResponseFactory(),
            new SurveyDataPermissionFilter($permission)
        );
        return $command->run(new Request(['_id' => $surveyId]));
    }
}
