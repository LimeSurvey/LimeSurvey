<?php

namespace ls\tests\unit\api\command;

use LimeSurvey\Api\Command\V1\SurveyPatch\OpHandlerPermissionInterface;
use LimeSurvey\Api\Command\V1\SurveyPatch\PatcherSurvey;
use LimeSurvey\Api\Command\V1\SurveyPatch\Response\SurveyResponse;
use LimeSurvey\Api\Command\V1\SurveyPatch\Response\ValidationErrorItem;
use LimeSurvey\DI;
use LimeSurvey\Models\Services\SurveyDetailService;
use LimeSurvey\ObjectPatch\Op\OpInterface;
use LimeSurvey\ObjectPatch\OpHandler\OpHandlerInterface;
use ls\tests\TestBaseClass;
use Mockery;
use Psr\Container\ContainerInterface;

/**
 * Tests the survey patcher with a stub operation handler.
 */
class PatcherSurveyTest extends TestBaseClass
{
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

        $container = Mockery::mock(ContainerInterface::class);
        $container->shouldReceive('get')->andReturn($handler);

        $surveyDetailService = Mockery::mock(SurveyDetailService::class);
        $surveyDetailService->shouldNotReceive('updateSurveyLastModified');

        $patcher = new PatcherSurvey(
            $container,
            DI::getContainer()->make(SurveyResponse::class),
            $surveyDetailService
        );
        $patcher->applyPatch(
            [['entity' => 'question', 'op' => 'update', 'id' => 1, 'props' => ['title' => '']]],
            ['id' => 1]
        );

        // Mockery's shouldNotReceive() expectations are the assertions
        $this->addToAssertionCount(1);
    }
}
