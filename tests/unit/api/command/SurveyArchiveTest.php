<?php

namespace ls\tests\unit\api\command;

use CHttpSession;
use LimeSurvey\Api\Command\Request\Request;
use LimeSurvey\Api\Command\Response\ResponseFactory;
use LimeSurvey\Api\Command\Response\Status\StatusErrorForbidden;
use LimeSurvey\Api\Command\Response\Status\StatusSuccess;
use LimeSurvey\Api\Command\V1\SurveyArchive;
use ls\tests\TestBaseClass;
use ls\tests\unit\api\command\mixin\AssertResponse;
use Mockery;
use Permission;
use Survey;

/**
 * Tests for the access checks of the survey-archive REST command.
 */
class SurveyArchiveTest extends TestBaseClass
{
    use AssertResponse;

    /**
     * An unknown survey id must give a 403 like a missing permission does,
     * so that users cannot probe which survey ids exist.
     */
    public function testUnknownSurveyGivesForbidden(): void
    {
        $survey = Mockery::mock(Survey::class)->makePartial();
        $survey->shouldNotReceive('findByPk');

        // Permission::hasSurveyPermission() returns false for unknown surveys
        $permission = Mockery::mock(Permission::class)->makePartial();
        $permission->shouldReceive('hasSurveyPermission')
            ->with(123, 'surveycontent', 'read', null)
            ->andReturn(false);
        $permission->shouldReceive('hasSurveyPermission')
            ->with(123, 'surveyactivation', 'update', null)
            ->andReturn(false);

        $command = $this->makeCommand($survey, $permission);
        $response = $command->run(new Request(['_id' => 123]));

        $this->assertResponseStatus($response, new StatusErrorForbidden());
    }

    /**
     * A user without read permission on the survey content must get a 403.
     */
    public function testMissingPermissionGivesForbidden(): void
    {
        $survey = Mockery::mock(Survey::class)->makePartial();
        $survey->shouldReceive('findByPk')->with(123)->andReturn($survey);

        $permission = Mockery::mock(Permission::class)->makePartial();
        $permission->shouldReceive('hasSurveyPermission')
            ->with(123, 'surveycontent', 'read', null)
            ->andReturn(false);
        $permission->shouldReceive('hasSurveyPermission')
            ->with(123, 'surveyactivation', 'update', null)
            ->andReturn(false);

        $command = $this->makeCommand($survey, $permission);
        $response = $command->run(new Request(['_id' => 123]));

        $this->assertResponseStatus($response, new StatusErrorForbidden());
    }

    /**
     * A user with read permission on the survey content gets the archive list.
     */
    public function testPermissionGivesSuccess(): void
    {
        $survey = Mockery::mock(Survey::class)->makePartial();
        $survey->shouldReceive('findByPk')->with(123)->andReturn($survey);
        $survey->shouldReceive('getIsActive')->andReturn(false);

        $permission = Mockery::mock(Permission::class)->makePartial();
        $permission->shouldReceive('hasSurveyPermission')
            ->with(123, 'surveycontent', 'read', null)
            ->andReturn(true);

        $command = $this->makeCommand($survey, $permission);
        $response = $command->run(new Request(['_id' => 123]));

        $this->assertResponseStatus($response, new StatusSuccess());
        $this->assertIsArray($response->getData());
    }

    /**
     * The table prefix may contain a word the archive types are told by: It
     * must not make every archived table look like that type.
     *
     * @return void
     */
    public function testTablePrefixDoesNotChangeTheArchiveTypes(): void
    {
        $survey = new Survey();
        $survey->active = 'N';
        $command = $this->makeCommand($survey, Mockery::mock(Permission::class)->makePartial());
        $processData = new \ReflectionMethod($command, 'processData');

        $db = \Yii::app()->db;
        $prefix = $db->tablePrefix;
        // Only while the archives are read: The models use the real prefix
        $db->tablePrefix = 'examquestions_';
        try {
            $archives = $processData->invoke($command, $survey, [[
                'tables' => 'examquestions_old_survey_123_20260101,examquestions_old_tokens_123_20260101,examquestions_old_questions_123_20260101',
                'cnt' => 5,
                'timestamp' => '20260101',
            ]]);
        } finally {
            $db->tablePrefix = $prefix;
        }

        $this->assertSame(['survey', 'tokens', 'questions'], $archives[0]['types']);
        $this->assertTrue($archives[0]['newformat']);
    }

    /**
     * A user who may activate the survey without reading its content gets the archive
     * list too: Activating needs it to offer restoring the archived responses.
     */
    public function testActivationPermissionGivesSuccess(): void
    {
        $survey = Mockery::mock(Survey::class)->makePartial();
        $survey->shouldReceive('findByPk')->with(123)->andReturn($survey);
        $survey->shouldReceive('getIsActive')->andReturn(false);

        $permission = Mockery::mock(Permission::class)->makePartial();
        $permission->shouldReceive('hasSurveyPermission')
            ->with(123, 'surveycontent', 'read', null)
            ->andReturn(false);
        $permission->shouldReceive('hasSurveyPermission')
            ->with(123, 'surveyactivation', 'update', null)
            ->andReturn(true);

        $command = $this->makeCommand($survey, $permission);
        $response = $command->run(new Request(['_id' => 123]));

        $this->assertResponseStatus($response, new StatusSuccess());
        $this->assertIsArray($response->getData());
    }

    /**
     * Build the command with mocked collaborators
     *
     * @param Survey $survey
     * @param Permission $permission
     * @return SurveyArchive
     */
    private function makeCommand(Survey $survey, Permission $permission): SurveyArchive
    {
        $command = new SurveyArchive(
            Mockery::mock(CHttpSession::class),
            new ResponseFactory(),
            $survey
        );
        $command->setPermissionModel($permission);
        return $command;
    }
}
