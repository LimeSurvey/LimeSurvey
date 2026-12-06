<?php

namespace ls\tests\unit\api\command;

use LimeSurvey\Api\Command\V1\SurveyPatch\OpHandlerPermissionInterface;
use LimeSurvey\Api\Command\V1\SurveyPatch\PatcherSurvey;
use LimeSurvey\Api\Command\V1\SurveyPatch\Response\ExceptionErrors;
use LimeSurvey\Api\Command\V1\SurveyPatch\Response\SurveyResponse;
use LimeSurvey\Api\Command\V1\SurveyPatch\Response\TempIdMapping;
use LimeSurvey\Api\Command\V1\SurveyPatch\Response\ValidationErrorItem;
use LimeSurvey\Api\Command\V1\SurveyPatch\Response\ValidationErrors;
use LimeSurvey\Models\Services\SurveyDetailService;
use LimeSurvey\ObjectPatch\Op\OpInterface;
use LimeSurvey\ObjectPatch\OpHandler\OpHandlerInterface;
use ls\tests\TestBaseClass;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use Psr\Container\ContainerInterface;

/**
 * Tests the survey patcher with a stub operation handler.
 */
class PatcherSurveyTest extends TestBaseClass
{
    // Verifies the Mockery expectations, such as shouldNotReceive(), as assertions of each test
    use MockeryPHPUnitIntegration;

    /**
     * An operation that only returns validation errors doesn't count as applied,
     * so the survey's last modified date stays unchanged.
     *
     * @return void
     */
    public function testValidationErrorsDoNotUpdateLastModified(): void
    {
        $handler = Mockery::mock(OpHandlerInterface::class, OpHandlerPermissionInterface::class);
        $handler->shouldReceive('canHandle')->andReturn(true);
        $handler->shouldReceive('checkPermission');
        $handler->shouldReceive('validateOperation')->andReturnUsing(
            fn(OpInterface $op) => [
                'validationErrors' => [new ValidationErrorItem('Invalid', ['title' => 'Invalid'], $op)],
            ]
        );
        $handler->shouldNotReceive('handle');

        $surveyDetailService = Mockery::mock(SurveyDetailService::class);
        $surveyDetailService->shouldNotReceive('updateSurveyLastModified');

        $this->applyPatchWith($handler, $surveyDetailService);
    }

    /**
     * An operation that fails with an exception may have saved part of its changes
     * (e.g. some of its languages), so the survey's last modified date is updated.
     *
     * @return void
     */
    public function testFailedOperationUpdatesLastModified(): void
    {
        $handler = Mockery::mock(OpHandlerInterface::class, OpHandlerPermissionInterface::class);
        $handler->shouldReceive('canHandle')->andReturn(true);
        $handler->shouldReceive('checkPermission');
        $handler->shouldReceive('validateOperation')->andReturn([]);
        $handler->shouldReceive('handle')->andThrow(new \Exception('Saving the second language failed'));

        // The REST route puts the survey id of the request into the _id query value
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_376789_quotas.lss');
        $surveyId = self::$surveyId;
        $surveyDetailService = Mockery::mock(SurveyDetailService::class);
        $surveyDetailService->shouldNotReceive('getSurveyFromEntityMap');
        $surveyDetailService->shouldReceive('updateSurveyLastModified')->once()->with(
            Mockery::on(fn($survey) => $survey instanceof \Survey && (int) $survey->sid === (int) $surveyId)
        );

        $_GET['_id'] = $surveyId;
        try {
            $this->applyPatchWith($handler, $surveyDetailService);
        } finally {
            unset($_GET['_id']);
        }
    }

    /**
     * Applies a patch with one question update, handled by the given stub handler.
     *
     * @param OpHandlerInterface $handler The stub handler of every operation.
     * @param SurveyDetailService $surveyDetailService The stub service updating the last modified date.
     * @return void
     */
    private function applyPatchWith(OpHandlerInterface $handler, SurveyDetailService $surveyDetailService): void
    {
        $container = Mockery::mock(ContainerInterface::class);
        $container->shouldReceive('get')->andReturn($handler);

        // Its own error lists: The container shares them, so the errors of
        // this test would show up in the responses of later tests
        $surveyResponse = new SurveyResponse(new TempIdMapping(), new ValidationErrors(), new ExceptionErrors());
        $patcher = new PatcherSurvey($container, $surveyResponse, $surveyDetailService);
        $patcher->applyPatch(
            [['entity' => 'question', 'op' => 'update', 'id' => 1, 'props' => ['title' => '']]],
            ['id' => 1]
        );
    }
}
