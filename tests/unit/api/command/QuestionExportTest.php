<?php

namespace ls\tests\unit\api\command;

use LimeSurvey\Api\Command\Request\Request;
use LimeSurvey\Api\Command\Response\ResponseFactory;
use LimeSurvey\Api\Command\Response\Status\StatusErrorBadRequest;
use LimeSurvey\Api\Command\Response\Status\StatusErrorForbidden;
use LimeSurvey\Api\Command\V1\QuestionExport;
use ls\tests\TestBaseClass;
use ls\tests\unit\api\command\mixin\AssertResponse;
use Mockery;
use Permission;
use Question;

/**
 * Tests for the checks of the question-export REST command.
 */
class QuestionExportTest extends TestBaseClass
{
    use AssertResponse;

    /**
     * Without the export permission on the survey, no file is sent.
     *
     * @return void
     */
    public function testMissingPermissionGivesForbidden(): void
    {
        $command = $this->makeCommand($this->mockQuestion(), $this->mockPermission(false));
        $response = $command->run(new Request(['_id' => 7]));

        $this->assertResponseStatus($response, new StatusErrorForbidden());
        $this->assertSame('QUESTION_EXPORT_FORBIDDEN', $response->getData()['error']['code']);
        $this->assertSame([], $command->sentFiles);
    }

    /**
     * An unknown question gives the same answer as a missing permission.
     *
     * @return void
     */
    public function testUnknownQuestionGivesForbidden(): void
    {
        $question = Mockery::mock(Question::class)->makePartial();
        $question->shouldReceive('findByPk')->with(7)->andReturn(null);

        $command = $this->makeCommand($question, $this->mockPermission(true));
        $response = $command->run(new Request(['_id' => 7]));

        $this->assertResponseStatus($response, new StatusErrorForbidden());
        $this->assertSame([], $command->sentFiles);
    }

    /**
     * A subquestion is exported only as part of its question.
     *
     * @return void
     */
    public function testSubquestionGivesForbidden(): void
    {
        $command = $this->makeCommand($this->mockQuestion(3), $this->mockPermission(true));
        $response = $command->run(new Request(['_id' => 7]));

        $this->assertResponseStatus($response, new StatusErrorForbidden());
        $this->assertSame([], $command->sentFiles);
    }

    /**
     * A file that can't be built gives an error instead of a broken download.
     *
     * @return void
     */
    public function testBuildFailureGivesBadRequest(): void
    {
        $command = $this->makeCommand($this->mockQuestion(), $this->mockPermission(true));
        $command->buildError = new \RuntimeException('broken');
        $response = $command->run(new Request(['_id' => 7]));

        $this->assertResponseStatus($response, new StatusErrorBadRequest());
        $this->assertSame('QUESTION_EXPORT_FAILED', $response->getData()['error']['code']);
        $this->assertSame([], $command->sentFiles);
    }

    /**
     * The file of the question is sent with the classic file name.
     *
     * @return void
     */
    public function testSendsTheFileOfTheQuestion(): void
    {
        $command = $this->makeCommand($this->mockQuestion(), $this->mockPermission(true));
        $command->run(new Request(['_id' => 7]));

        $this->assertSame([[123, 5, 7]], $command->buildCalls);
        $this->assertSame([['limesurvey_question_7.lsq', '<document/>']], $command->sentFiles);
    }

    /**
     * Mocks question 7 of group 5 in survey 123.
     *
     * @param int $parentId The parent question id, 0 for a question
     * @return Question The mocked question model
     */
    private function mockQuestion(int $parentId = 0): Question
    {
        $question = Mockery::mock(Question::class)->makePartial();
        $question->sid = 123;
        $question->gid = 5;
        $question->parent_qid = $parentId;
        $question->shouldReceive('findByPk')->with(7)->andReturn($question);
        return $question;
    }

    /**
     * Mocks the export permission on survey 123.
     *
     * @param bool $canExport Whether the user may export
     * @return Permission The mocked permission model
     */
    private function mockPermission(bool $canExport): Permission
    {
        $permission = Mockery::mock(Permission::class)->makePartial();
        $permission->shouldReceive('hasSurveyPermission')
            ->with(123, 'surveycontent', 'export', null)
            ->andReturn($canExport);
        return $permission;
    }

    /**
     * Builds the command with the file building and sending recorded.
     *
     * @param Question $question The question model
     * @param Permission $permission The permission model
     * @return QuestionExport The command
     */
    private function makeCommand(Question $question, Permission $permission): QuestionExport
    {
        $command = new class (new ResponseFactory(), $question) extends QuestionExport {
            /** @var \Throwable|null The error building the file throws */
            public $buildError = null;

            /** @var array The survey, group and question id of each built file */
            public $buildCalls = [];

            /** @var array The name and content of each sent file */
            public $sentFiles = [];

            /**
             * Records the build and gives a fixed file.
             *
             * @param int $surveyId Id of the survey of the question
             * @param int $groupId Id of the group of the question
             * @param int $questionId Id of the question
             * @return string The fixed file content
             */
            protected function buildFile(int $surveyId, int $groupId, int $questionId): string
            {
                if ($this->buildError) {
                    throw $this->buildError;
                }
                $this->buildCalls[] = [$surveyId, $groupId, $questionId];
                return '<document/>';
            }

            /**
             * Records the file instead of sending it.
             *
             * @param string $filename Name of the downloaded file
             * @param string $content Content of the file
             * @return void
             */
            protected function sendFile(string $filename, string $content): void
            {
                $this->sentFiles[] = [$filename, $content];
            }
        };
        $command->setPermissionModel($permission);
        return $command;
    }
}
