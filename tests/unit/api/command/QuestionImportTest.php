<?php

namespace ls\tests\unit\api\command;

use LimeSurvey\Api\Command\Request\Request;
use LimeSurvey\Api\Command\Response\ResponseFactory;
use LimeSurvey\Api\Command\Response\Status\StatusErrorBadRequest;
use LimeSurvey\Api\Command\Response\Status\StatusErrorForbidden;
use LimeSurvey\Api\Command\Response\Status\StatusSuccess;
use LimeSurvey\Api\Command\V1\QuestionImport;
use LimeSurvey\Models\Services\SurveyDetailService;
use ls\tests\TestBaseClass;
use ls\tests\unit\api\command\mixin\AssertResponse;
use Mockery;
use Permission;
use QuestionGroup;
use Survey;

/**
 * Tests for the checks of the question-import REST command.
 */
class QuestionImportTest extends TestBaseClass
{
    use AssertResponse;

    /** @var array */
    private $filesBackup;

    /**
     * Fakes an uploaded LSQ file.
     *
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->filesBackup = $_FILES;
        $_FILES = [
            'file' => [
                'name' => 'question.lsq',
                'tmp_name' => '/tmp/upload',
                'size' => 1024,
                'error' => UPLOAD_ERR_OK,
            ],
        ];
    }

    /**
     * Restores the real uploaded files.
     *
     * @return void
     */
    public function tearDown(): void
    {
        $_FILES = $this->filesBackup;
        parent::tearDown();
    }

    /**
     * Without the import permission on the survey, nothing is imported.
     *
     * @return void
     */
    public function testMissingPermissionGivesForbidden(): void
    {
        $survey = Mockery::mock(Survey::class)->makePartial();
        $survey->shouldNotReceive('findByPk');

        $command = $this->makeCommand($survey, $this->mockGroup(true), $this->mockPermission(false));
        $response = $command->run(new Request(['_id' => 123, 'gid' => 5]));

        $this->assertResponseStatus($response, new StatusErrorForbidden());
        $this->assertSame([], $command->importCalls);
    }

    /**
     * The structure of an active survey can't be changed.
     *
     * @return void
     */
    public function testActiveSurveyGivesForbidden(): void
    {
        $command = $this->makeCommand($this->mockSurvey(true), $this->mockGroup(true), $this->mockPermission(true));
        $response = $command->run(new Request(['_id' => 123, 'gid' => 5]));

        $this->assertResponseStatus($response, new StatusErrorForbidden());
        $this->assertSame('QUESTION_IMPORT_SURVEY_ACTIVE', $response->getData()['error']['code']);
        $this->assertSame([], $command->importCalls);
    }

    /**
     * The group must belong to the survey the permission was checked on.
     *
     * @return void
     */
    public function testGroupOfAnotherSurveyGivesBadRequest(): void
    {
        $command = $this->makeCommand($this->mockSurvey(false), $this->mockGroup(false), $this->mockPermission(true));
        $response = $command->run(new Request(['_id' => 123, 'gid' => 999]));

        $this->assertResponseStatus($response, new StatusErrorBadRequest());
        $this->assertSame('QUESTION_IMPORT_INVALID_GROUP', $response->getData()['error']['code']);
        $this->assertSame([], $command->importCalls);
    }

    /**
     * A request without a group id is refused.
     *
     * @return void
     */
    public function testMissingGroupGivesBadRequest(): void
    {
        $group = Mockery::mock(QuestionGroup::class)->makePartial();
        $group->shouldNotReceive('exists');

        $command = $this->makeCommand($this->mockSurvey(false), $group, $this->mockPermission(true));
        $response = $command->run(new Request(['_id' => 123]));

        $this->assertResponseStatus($response, new StatusErrorBadRequest());
        $this->assertSame('QUESTION_IMPORT_INVALID_GROUP', $response->getData()['error']['code']);
    }

    /**
     * Only LSQ files can be imported.
     *
     * @return void
     */
    public function testOtherFileTypeGivesBadRequest(): void
    {
        $_FILES['file']['name'] = 'survey.lss';

        $command = $this->makeCommand($this->mockSurvey(false), $this->mockGroup(true), $this->mockPermission(true));
        $response = $command->run(new Request(['_id' => 123, 'gid' => 5]));

        $this->assertResponseStatus($response, new StatusErrorBadRequest());
        $this->assertSame('QUESTION_IMPORT_INVALID_FILE_TYPE', $response->getData()['error']['code']);
        $this->assertSame([], $command->importCalls);
    }

    /**
     * A file over the upload limit gives the size error.
     *
     * @return void
     */
    public function testTooLargeFileGivesBadRequest(): void
    {
        $_FILES['file']['error'] = UPLOAD_ERR_INI_SIZE;

        $command = $this->makeCommand($this->mockSurvey(false), $this->mockGroup(true), $this->mockPermission(true));
        $response = $command->run(new Request(['_id' => 123, 'gid' => 5]));

        $this->assertResponseStatus($response, new StatusErrorBadRequest());
        $this->assertSame('QUESTION_IMPORT_UPLOAD_ERROR', $response->getData()['error']['code']);
        $this->assertSame([], $command->importCalls);
    }

    /**
     * A request over post_max_size has no posted fields or files: The upload
     * error is given, not the error about the missing group id.
     *
     * @return void
     */
    public function testRequestOverPostMaxSizeGivesUploadError(): void
    {
        $_FILES = [];

        $command = $this->makeCommand($this->mockSurvey(false), $this->mockGroup(true), $this->mockPermission(true));
        $response = $command->run(new Request(['_id' => 123]));

        $this->assertResponseStatus($response, new StatusErrorBadRequest());
        $this->assertSame('QUESTION_IMPORT_UPLOAD_ERROR', $response->getData()['error']['code']);
    }

    /**
     * A form sent without a chosen file says that no file was uploaded.
     *
     * @return void
     */
    public function testNoFileGivesUploadError(): void
    {
        $_FILES['file'] = ['name' => '', 'tmp_name' => '', 'size' => 0, 'error' => UPLOAD_ERR_NO_FILE];

        $command = $this->makeCommand($this->mockSurvey(false), $this->mockGroup(true), $this->mockPermission(true));
        $response = $command->run(new Request(['_id' => 123, 'gid' => 5]));

        $this->assertResponseStatus($response, new StatusErrorBadRequest());
        $this->assertSame('QUESTION_IMPORT_UPLOAD_ERROR', $response->getData()['error']['code']);
        $this->assertSame([], $command->importCalls);
    }

    /**
     * A refused import (e.g. a language mismatch) returns the import's own message.
     *
     * @return void
     */
    public function testFatalImportErrorGivesBadRequestWithMessage(): void
    {
        $command = $this->makeCommand($this->mockSurvey(false), $this->mockGroup(true), $this->mockPermission(true));
        $command->importResult = ['fatalerror' => 'Wrong languages'];
        $response = $command->run(new Request(['_id' => 123, 'gid' => 5]));

        $this->assertResponseStatus($response, new StatusErrorBadRequest());
        $this->assertSame('Wrong languages', $response->getData()['error']['message']);
    }

    /**
     * The HTML error summary of a question that couldn't be saved is returned as plain text.
     *
     * @return void
     */
    public function testHtmlImportErrorGivesPlainTextMessage(): void
    {
        $command = $this->makeCommand($this->mockSurvey(false), $this->mockGroup(true), $this->mockPermission(true));
        $command->importResult = [
            'fatalerror' => "<div class=\"errorSummary\"><p>Not imported:</p>\n<ul><li>Code &quot;Q1&quot; is in use.</li>\n</ul></div>",
        ];
        $response = $command->run(new Request(['_id' => 123, 'gid' => 5]));

        $this->assertSame('Not imported: Code "Q1" is in use.', $response->getData()['error']['message']);
    }

    /**
     * A successful import gives the new question id and the warnings. Without
     * options, codes aren't renamed and links are converted, as in the classic import.
     *
     * @return void
     */
    public function testImportGivesNewQuestionAndWarnings(): void
    {
        $command = $this->makeCommand($this->mockSurvey(false), $this->mockGroup(true), $this->mockPermission(true));
        $command->importResult = ['newqid' => '77', 'importwarnings' => ['Renamed']];
        $response = $command->run(new Request(['_id' => 123, 'gid' => 5]));

        $this->assertResponseStatus($response, new StatusSuccess());
        $this->assertSame(
            ['newqid' => 77, 'gid' => 5, 'importwarnings' => ['Renamed']],
            $response->getData()
        );
        $this->assertSame(
            [[123, 5, ['autorename' => false, 'translinkfields' => true]]],
            $command->importCalls
        );
    }

    /**
     * The warnings come HTML encoded from the classic import and are given as plain text.
     *
     * @return void
     */
    public function testEncodedWarningsGivePlainText(): void
    {
        $command = $this->makeCommand($this->mockSurvey(false), $this->mockGroup(true), $this->mockPermission(true));
        $command->importResult = [
            'newqid' => '77',
            'importwarnings' => ['Question code Q&amp;1 was updated to &quot;Q2&quot;.'],
        ];
        $response = $command->run(new Request(['_id' => 123, 'gid' => 5]));

        $this->assertSame(
            ['Question code Q&1 was updated to "Q2".'],
            $response->getData()['importwarnings']
        );
    }

    /**
     * Each toggle sets its own option (the classic import used autorename for both).
     *
     * @return void
     */
    public function testTogglesAreSentSeparately(): void
    {
        $command = $this->makeCommand($this->mockSurvey(false), $this->mockGroup(true), $this->mockPermission(true));
        $command->importResult = ['newqid' => 77];
        $command->run(new Request([
            '_id' => 123,
            'gid' => 5,
            'autorename' => '1',
            'translinkfields' => '0',
        ]));

        $this->assertSame(
            [[123, 5, ['autorename' => true, 'translinkfields' => false]]],
            $command->importCalls
        );
    }

    /**
     * Mocks survey 123.
     *
     * @param bool $isActive Whether the survey is active
     * @return Survey The mocked survey model
     */
    private function mockSurvey(bool $isActive): Survey
    {
        $survey = Mockery::mock(Survey::class)->makePartial();
        $survey->shouldReceive('findByPk')->with(123)->andReturn($survey);
        $survey->shouldReceive('getIsActive')->andReturn($isActive);
        return $survey;
    }

    /**
     * Mocks the question group model.
     *
     * @param bool $existsInSurvey Whether the requested group belongs to the survey
     * @return QuestionGroup The mocked group model
     */
    private function mockGroup(bool $existsInSurvey): QuestionGroup
    {
        $group = Mockery::mock(QuestionGroup::class)->makePartial();
        $group->shouldReceive('exists')->andReturn($existsInSurvey);
        return $group;
    }

    /**
     * Mocks the permission model.
     *
     * @param bool $canImport Whether the user may import into survey 123
     * @return Permission The mocked permission model
     */
    private function mockPermission(bool $canImport): Permission
    {
        $permission = Mockery::mock(Permission::class)->makePartial();
        $permission->shouldReceive('hasSurveyPermission')
            ->with(123, 'surveycontent', 'import', null)
            ->andReturn($canImport);
        return $permission;
    }

    /**
     * The command without the real upload and import: It records what would be imported.
     *
     * @param Survey $survey The survey model
     * @param QuestionGroup $group The question group model
     * @param Permission $permission The permission model
     * @return QuestionImport The command
     */
    private function makeCommand(Survey $survey, QuestionGroup $group, Permission $permission): QuestionImport
    {
        $command = new class (
            new ResponseFactory(),
            $survey,
            $group,
            Mockery::mock(SurveyDetailService::class)
        ) extends QuestionImport {
            /** @var array The result the import gives */
            public $importResult = [];

            /** @var array The survey id, group id and options of each import */
            public $importCalls = [];

            /**
             * Pretends the uploaded file was moved.
             *
             * @param string $source Path of the uploaded file
             * @param string $destination Path to move the file to
             * @return bool Always true
             */
            protected function moveUploadedFile(string $source, string $destination): bool
            {
                return true;
            }

            /**
             * Records the import and gives the preset result.
             *
             * @param string $path Path of the LSQ file
             * @param int $surveyId Id of the target survey
             * @param int $groupId Id of the target group
             * @param array $options The import options
             * @return array The preset import result
             */
            protected function importFile(string $path, int $surveyId, int $groupId, array $options): array
            {
                $this->importCalls[] = [$surveyId, $groupId, $options];
                return $this->importResult;
            }
        };
        $command->setPermissionModel($permission);
        return $command;
    }
}
