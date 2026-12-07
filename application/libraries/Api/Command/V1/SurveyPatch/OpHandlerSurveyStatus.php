<?php

namespace LimeSurvey\Api\Command\V1\SurveyPatch;

use LimeSurvey\ObjectPatch\{
    Op\OpInterface,
    OpHandler\OpHandlerException,
    OpHandler\OpHandlerInterface,
    OpType\OpTypeUpdate
};
use LimeSurvey\Api\Command\V1\Transformer\Input\TransformerInputSurvey;
use LimeSurvey\Models\Services\SurveyAggregateService;
use LimeSurvey\Api\Command\V1\SurveyPatch\Traits\{
    OpHandlerExceptionTrait,
    OpHandlerSurveyTrait,
    OpHandlerValidationTrait
};
use LimeSurvey\DI;
use Survey;

class OpHandlerSurveyStatus implements
    OpHandlerInterface,
    OpHandlerPermissionInterface,
    OpHandlerPatchPermissionInterface
{
    use OpHandlerExceptionTrait;
    use OpHandlerSurveyTrait;
    use OpHandlerValidationTrait;

    protected TransformerInputSurvey $transformer;

    protected string $action = '';

    public function __construct(TransformerInputSurvey $transformer)
    {
        $this->transformer = $transformer;
    }

    /**
     * Checks whether the operation is a survey status change, and remembers its
     * action: activate, deactivate or expire.
     *
     * @param OpInterface $op The operation to check.
     * @return bool Whether the operation is a survey status update with an action.
     */
    public function canHandle(OpInterface $op): bool
    {
        // The handler is reused for every operation of a patch: Start over
        $this->action = '';
        $isUpdateOperation = $op->getType()->getId() === OpTypeUpdate::ID;
        $isSurveyStatus = $op->getEntityType() === 'surveyStatus';
        $props = $op->getProps();

        foreach (['activate', 'deactivate', 'expire'] as $actionCandidate) {
            if ($props[$actionCandidate] ?? false) {
                $this->action = $actionCandidate;
            }
        }

        return $isUpdateOperation && $isSurveyStatus && (!!$this->action);
    }

    /**
     * Handle subquestion delete operation.
     *
     *   Expects a patch structure like this:
     *   {
     *        "id": 571271,
     *        "op": "update",
     *        "entity": "surveyActivate",
     *        "error": false,
     *        "props": {
     *            "anonymized": false
     *        }
     *   }

     *
     * @param OpInterface $op
     * @return array
     * @throws \LimeSurvey\Models\Services\Exception\NotFoundException
     * @throws \LimeSurvey\Models\Services\Exception\PermissionDeniedException
     * @throws \LimeSurvey\ObjectPatch\OpHandler\OpHandlerException
     */
    public function handle(OpInterface $op)
    {
        $diContainer = \LimeSurvey\DI::getContainer();
        $surveyActivateService = $diContainer->get(
            SurveyAggregateService::class
        );
        $props = $op->getProps();
        if (!isset($props['ok'])) {
            $props['ok'] = true;
        }
        $result = $surveyActivateService->{$this->action}($op->getEntityId(), $props);
        $this->throwOnBlockedStatusChange($result);
        $return = [];
        $survey = Survey::model()->findByPk($op->getEntityId());
        if (($this->action === 'expire') && $survey && $survey->expires) {
            $return['additional'] = [
                'expire' => $survey->expires
            ];
        }
        return $return;
    }

    /**
     * Plugins (beforeSurveyActivate, beforeSurveyDeactivate) and failing table
     * creation stop a status change without throwing. Throw here, so the
     * editor shows the reason instead of treating the change as done.
     *
     * @param mixed $result result of the activate/deactivate service
     * @return void
     * @throws OpHandlerException
     */
    private function throwOnBlockedStatusChange($result): void
    {
        if ($this->action === 'activate' && !empty($result['error'])) {
            if ($result['error'] === 'plugin') {
                // SurveyActivator also stored the message as flash for the classic
                // admin. Remove it, else it shows up on the next classic page.
                App()->user->getFlash('error');
            }
            $message = !empty($result['message'])
                ? $result['message']
                : gT('The survey could not be activated.');
            if ($result['error'] !== 'plugin') {
                $message .= ' (' . $result['error'] . ')';
            }
            throw new OpHandlerException($message);
        }
        if (
            $this->action === 'deactivate'
            && !empty($result['beforeDeactivate']['message'])
        ) {
            throw new OpHandlerException($result['beforeDeactivate']['message']);
        }
    }

    /**
     * Checks if patch is valid for this operation.
     * @param OpInterface $op
     * @return array
     */
    public function validateOperation(OpInterface $op): array
    {
        $validationData = $this->transformer->validate(
            $op->getProps(),
            ['operation' => $op->getType()->getId()]
        );

        return $this->getValidationReturn(
            gT('Could not save survey'),
            !is_array($validationData) ? [] : $validationData,
            $op
        );
    }

    /**
     * Checks that the current user may apply the operation, without applying it.
     *
     * @param OpInterface $op The operation to check.
     * @return void
     * @throws \LimeSurvey\Models\Services\Exception\PermissionDeniedException If the user may not apply the operation.
     */
    public function checkPermission(OpInterface $op): void
    {
        $this->checkPatchPermission($op, [$op]);
    }

    /**
     * Checks that the current user may apply the operation, before any operation
     * of the patch is applied. An activation that restores the archives also
     * needs the permissions of the restore operation (importResponses).
     *
     * @param OpInterface $op The operation to check.
     * @param OpInterface[] $ops All operations of the patch.
     * @return void
     * @throws \LimeSurvey\Models\Services\Exception\PermissionDeniedException If the user may not apply the operation.
     */
    public function checkPatchPermission(OpInterface $op, array $ops): void
    {
        // The same action canHandle() picks: The last one set in the props
        $action = '';
        foreach (['activate', 'deactivate', 'expire'] as $actionCandidate) {
            if ($op->getProps()[$actionCandidate] ?? false) {
                $action = $actionCandidate;
            }
        }
        // Expiring is a survey setting, activating and deactivating need the activation permission
        $permission = $action === 'expire' ? 'surveysettings' : 'surveyactivation';
        if (!\Permission::model()->hasSurveyPermission((int)$op->getEntityId(), $permission, 'update')) {
            throw new \LimeSurvey\Models\Services\Exception\PermissionDeniedException('Access denied');
        }
        // Activating restores the archives when asked to: The same rules as the restore operation
        if ($action === 'activate' && !empty($op->getProps()['restore'])) {
            DI::getContainer()->get(OpHandlerImport::class)->checkPatchPermission($op, $ops);
        }
    }
}
