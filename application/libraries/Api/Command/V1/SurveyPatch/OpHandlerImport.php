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

class OpHandlerImport implements OpHandlerInterface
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
     * Restores the survey's archived responses, and its archived participants if any.
     * Expects a patch like this:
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
     * @param \LimeSurvey\ObjectPatch\Op\OpInterface $op The restore operation.
     * @return void Nothing: The archives are restored into the survey's tables.
     * @throws PermissionDeniedException If the user may not restore the archives.
     */
    public function handle(OpInterface $op)
    {
        $sid = (int)$op->getEntityId();
        require_once "application/helpers/admin/import_helper.php";
        // Checked again with the archives that are restored: One created since
        // the validation, e.g. by an access mode switch, isn't restored unchecked
        $archives = getDeactivatedArchives($sid);
        $this->surveyActivate->checkRestorePermission($sid, $archives);
        $timestamp = $op->getProps()['timestamp'] ?? null;
        $this->surveyActivate->restoreData(
            $sid,
            $timestamp ? intval($timestamp) : null,
            ($op->getProps()['preserveIDs'] ?? false) == "true",
            $archives
        );
    }

    /**
     * Checks if patch is valid for this operation, right before it is applied:
     * A deactivation earlier in the patch has archived the participants by then.
     *
     * @param OpInterface $op The operation to validate.
     * @return array An empty list: The operation has no validation errors.
     * @throws NotFoundException If the survey id is not a number.
     * @throws PermissionDeniedException If the user may not restore the archives.
     */
    public function validateOperation(OpInterface $op): array
    {
        if (!($sid = intval($op->getEntityId()))) {
            throw new NotFoundException('sid is not a number');
        }
        $this->surveyActivate->checkRestorePermission($sid);
        return [];
    }
}
