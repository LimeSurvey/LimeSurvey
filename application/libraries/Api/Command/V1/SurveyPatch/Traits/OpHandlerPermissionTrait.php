<?php

namespace LimeSurvey\Api\Command\V1\SurveyPatch\Traits;

use LimeSurvey\Models\Services\Exception\NotFoundException;
use LimeSurvey\Models\Services\Exception\PermissionDeniedException;
use LimeSurvey\ObjectPatch\Op\OpInterface;

/**
 * Checks the permission of an operation handler that needs one survey
 * permission on the survey of the operation's context. The permission is
 * declared as REQUIRED_PERMISSION, e.g. ['surveycontent', 'update'], or
 * returned by an overriding getRequiredPermission() when it depends on the operation.
 *
 * The using class must also use OpHandlerSurveyTrait for the survey id.
 */
trait OpHandlerPermissionTrait
{
    /**
     * Checks that the current user has the required permission on the survey of
     * the operation's context, without applying the operation.
     *
     * @param OpInterface $op The operation to check.
     * @return void
     * @throws NotFoundException If the survey doesn't exist: Reported when the operation is applied.
     * @throws PermissionDeniedException If the user doesn't have the permission.
     */
    public function checkPermission(OpInterface $op): void
    {
        $surveyId = (int) $this->getSurveyIdFromContext($op);
        if (!$surveyId || !\Survey::model()->findByPk($surveyId)) {
            throw new NotFoundException('Survey not found');
        }
        [$permission, $crud] = $this->getRequiredPermission($op);
        if (!\Permission::model()->hasSurveyPermission($surveyId, $permission, $crud)) {
            throw new PermissionDeniedException('Permission denied');
        }
    }

    /**
     * Returns the survey permission the operation needs.
     *
     * @param OpInterface $op The operation.
     * @return string[] The permission and its right, e.g. ['surveycontent', 'update'].
     */
    protected function getRequiredPermission(OpInterface $op): array
    {
        return static::REQUIRED_PERMISSION;
    }
}
