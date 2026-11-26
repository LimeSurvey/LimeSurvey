<?php

namespace LimeSurvey\Api\Command\V1\SurveyPatch;

use LimeSurvey\ObjectPatch\{
    Op\OpInterface,
    OpHandler\OpHandlerInterface,
    OpType\OpTypeUpdate
};
use LimeSurvey\Api\Command\V1\SurveyPatch\Traits\{
    OpHandlerExceptionTrait,
    OpHandlerSurveyTrait,
    OpHandlerValidationTrait
};
use LimeSurvey\Models\Services\Exception\{
    NotFoundException,
    PermissionDeniedException
};
use LimeSurvey\Models\Services\SurveyAccessModeService;

class OpHandlerSurveyAccessMode implements OpHandlerInterface, OpHandlerPermissionInterface
{
    use OpHandlerExceptionTrait;
    use OpHandlerSurveyTrait;
    use OpHandlerValidationTrait;

    protected string $entity;

    protected SurveyAccessModeService $surveyAccessModeService;

    public function __construct(
        SurveyAccessModeService $surveyAccessModeService
    ) {
        $this->surveyAccessModeService = $surveyAccessModeService;
        $this->entity = 'accessMode';
    }

    /**
     * Checks whether the operation can be handled
     * @param \LimeSurvey\ObjectPatch\Op\OpInterface $op
     * @return bool
     */
    public function canHandle(OpInterface $op): bool
    {
        return ($op->getEntityType() === $this->entity) && ($op->getType()->getId() === OpTypeUpdate::ID);
    }

    /**
     * Handle survey access mode update.
     *
     *   Expects a patch structure like this:
     *   {
     *        "id": 571271,
     *        "op": "update",
     *        "entity": "accessMode",
     *        "error": false,
     *        "props": {
     *            "accessMode": "D"
     *        }
     *   }
     *
     * Access mode can be:
     * - O: open access mode: no table, survey can be filled anonymously
     * - C: closed access mode: tokens table exists, survey can be filled with token
     * Optionally an active parameter can be passed besides the accessMode parameter, which may be K (keep), D (Drop) or A (Archive), depending on
     * what we intend with the tokens table if switching to O
     * @param \LimeSurvey\ObjectPatch\Op\OpInterface $op
     * @return void
     */
    public function handle(OpInterface $op): void
    {
        $this->surveyAccessModeService->changeAccessMode((int)$op->getEntityId(), $op->getProps()['accessMode'], $op->getProps()['action'] ?? 'K');
    }

    /**
     * Checks that the survey exists and the user may change its access mode.
     *
     * @param OpInterface $op The operation to validate.
     * @return array No validation errors: Problems are thrown.
     * @throws NotFoundException If the survey id is missing or the survey doesn't exist.
     * @throws PermissionDeniedException If the user may not change the access mode.
     */
    public function validateOperation(OpInterface $op): array
    {
        $this->checkPermission($op);
        return [];
    }

    /**
     * Checks that the current user may apply the operation, without applying it.
     *
     * @param OpInterface $op The operation to check.
     * @return void
     * @throws PermissionDeniedException If the user may not apply the operation.
     * @throws NotFoundException If the survey id is missing or the survey doesn't exist.
     */
    public function checkPermission(OpInterface $op): void
    {
        $surveyId = (int)$op->getEntityId();
        if (!$surveyId) {
            throw new NotFoundException('sid is not a number');
        }
        if (!\Survey::model()->findByPk($surveyId)) {
            throw new NotFoundException('Survey not found');
        }
        $accessMode = $op->getProps()['accessMode'] ?? '';
        if (!$this->surveyAccessModeService->hasPermission($surveyId, $accessMode)) {
            throw new PermissionDeniedException('Access denied');
        }
    }
}
