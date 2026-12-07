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
use Survey;

class OpHandlerImport implements
    OpHandlerInterface,
    OpHandlerPermissionInterface,
    OpHandlerPatchPermissionInterface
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
     * Checks if patch is valid for this operation, right before it is applied.
     * Earlier operations of the patch are applied by now, so only the archives
     * that exist at this point count: An activation earlier in the same patch
     * may have created a participant table that the restore doesn't touch.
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
        $surveyId = (int)$op->getEntityId();
        $this->checkRestorePermission(
            $surveyId,
            $this->surveyActivate->hasArchivedParticipants($surveyId)
        );
        return [];
    }

    /**
     * Checks that the current user may apply the operation on its own, before
     * it is applied.
     *
     * @param OpInterface $op The operation to check.
     * @return void
     * @throws PermissionDeniedException If the user may not restore the archives.
     * @throws NotFoundException If the survey id is not a number.
     */
    public function checkPermission(OpInterface $op): void
    {
        $this->checkPatchPermission($op, [$op]);
    }

    /**
     * Checks that the current user may apply the operation, before any operation
     * of the patch is applied. Besides an archived participant table, this also
     * covers the participant table of an active survey if the patch deactivates
     * it, which archives the table: So the patch applies nothing if the
     * permission is missing.
     *
     * @param OpInterface $op The operation to check.
     * @param OpInterface[] $ops All operations of the patch.
     * @return void
     * @throws PermissionDeniedException If the user may not restore the archives.
     * @throws NotFoundException If the survey id is not a number: The operation
     *   then fails on its own when it is applied, not the whole patch.
     */
    public function checkPatchPermission(OpInterface $op, array $ops): void
    {
        $surveyId = (int)$op->getEntityId();
        if (!$surveyId) {
            throw new NotFoundException('sid is not a number');
        }
        $this->checkRestorePermission(
            $surveyId,
            $this->mayRestoreParticipants($surveyId, $this->deactivatesSurvey($surveyId, $ops))
        );
    }

    /**
     * Checks the rights of the classic editor: Restoring the archived responses
     * needs the response create permission, and restoring a participant table
     * needs the participant create or the survey settings update permission.
     *
     * @param int $surveyId The survey to restore.
     * @param bool $restoresParticipants Whether a participant table may be restored.
     * @return void
     * @throws PermissionDeniedException If the user may not restore the archives.
     */
    private function checkRestorePermission(int $surveyId, bool $restoresParticipants): void
    {
        $permission = Permission::model();
        if (!$permission->hasSurveyPermission($surveyId, 'responses', 'create')) {
            throw new PermissionDeniedException('Permission denied for this survey');
        }
        if (
            $restoresParticipants
            && !$permission->hasSurveyPermission($surveyId, 'tokens', 'create')
            && !$permission->hasSurveyPermission($surveyId, 'surveysettings', 'update')
        ) {
            throw new PermissionDeniedException('Permission denied for the survey participants');
        }
    }

    /**
     * Returns whether restoring the survey's archives may restore a participant
     * table, as seen before any operation of the patch is applied: Either one
     * is archived already, or the patch deactivates the survey, which archives
     * the participant table of the active survey.
     *
     * @param int $surveyId The survey to check.
     * @param bool $deactivatesSurvey Whether the patch deactivates the survey.
     * @return bool Whether a participant table may be restored.
     */
    private function mayRestoreParticipants(int $surveyId, bool $deactivatesSurvey): bool
    {
        if ($this->surveyActivate->hasArchivedParticipants($surveyId)) {
            return true;
        }
        if (!$deactivatesSurvey) {
            return false;
        }
        $survey = Survey::model()->findByPk($surveyId);
        return $survey !== null
            && $survey->getIsActive()
            && tableExists("{{tokens_{$surveyId}}}");
    }

    /**
     * Returns whether the patch deactivates the survey.
     *
     * @param int $surveyId The survey.
     * @param OpInterface[] $ops All operations of the patch.
     * @return bool Whether one of the operations deactivates the survey.
     */
    private function deactivatesSurvey(int $surveyId, array $ops): bool
    {
        foreach ($ops as $op) {
            if (
                $op->getEntityType() === 'surveyStatus'
                && $op->getType()->getId() === OpTypeUpdate::ID
                && (int)$op->getEntityId() === $surveyId
                && !empty($op->getProps()['deactivate'])
            ) {
                return true;
            }
        }
        return false;
    }
}
