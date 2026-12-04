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
use LimeSurvey\Models\Services\SurveyActivate;
use Permission;

class OpHandlerImport implements OpHandlerInterface, OpHandlerPermissionInterface
{
    use OpHandlerExceptionTrait;
    use OpHandlerSurveyTrait;
    use OpHandlerValidationTrait;

    protected string $entity;

    protected SurveyActivate $surveyActivate;

    /**
     * Constructor
     * @param \LimeSurvey\Models\Services\SurveyActivate $surveyActivate the activation object for the purpose of the import
     */
    public function __construct(
        SurveyActivate $surveyActivate
    ) {
        $this->entity = 'importResponses';
        $this->surveyActivate = $surveyActivate;
    }

    /**
     * Determines whether the request can be handled
     * @param \LimeSurvey\ObjectPatch\Op\OpInterface $op
     * @return bool
     */
    public function canHandle(OpInterface $op): bool
    {
        return ($op->getEntityType() === $this->entity) && ($op->getType()->getId() === OpTypeUpdate::ID);
    }

    /**
     *     "patch": [{
     *             "entity": "importResponses",
     *             "op": "update",
     *             "id": 809,
     *             "props": {
     *                 "timestamp": 20250303173908,
     *                 "preserveIDs": true
     *             }
     *         }
     *     ]
     * @param \LimeSurvey\ObjectPatch\Op\OpInterface $op
     * @return void
     */
    public function handle(OpInterface $op)
    {
        $this->surveyActivate->restoreData((int)$op->getEntityId(), $op->getProps()['timestamp'] ? intval($op->getProps()['timestamp']) : null, ($op->getProps()['preserveIDs'] ?? false) == "true");
    }

    /**
     * Checks if patch is valid for this operation.
     *
     * @param OpInterface $op The operation to validate.
     * @return array An empty list: The operation has no validation errors.
     * @throws NotFoundException If the survey id is not a number.
     * @throws PermissionDeniedException If the user may not restore responses.
     */
    public function validateOperation(OpInterface $op): array
    {
        if (!intval($op->getEntityId())) {
            throw new NotFoundException('sid is not a number');
        }
        $this->checkPermission($op);
        return [];
    }

    /**
     * Checks that the current user may apply the operation, without applying it.
     * The same rights as in the classic editor apply: Restoring the archived
     * responses needs the response create permission, and restoring an archived
     * participant table needs the participant create or the survey settings
     * update permission.
     *
     * @param OpInterface $op The operation to check.
     * @return void
     * @throws PermissionDeniedException If the user may not restore the archives.
     */
    public function checkPermission(OpInterface $op): void
    {
        $surveyId = (int)$op->getEntityId();
        $permission = Permission::model();
        if (!$permission->hasSurveyPermission($surveyId, 'responses', 'create')) {
            throw new PermissionDeniedException('Permission denied for this survey');
        }
        if (
            $this->surveyActivate->hasArchivedParticipants($surveyId)
            && !$permission->hasSurveyPermission($surveyId, 'tokens', 'create')
            && !$permission->hasSurveyPermission($surveyId, 'surveysettings', 'update')
        ) {
            throw new PermissionDeniedException('Permission denied for the survey participants');
        }
    }
}
