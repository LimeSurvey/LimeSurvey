<?php

namespace LimeSurvey\Api\Command\V1\SurveyPatch;

use LimeSurvey\Models\Services\Exception\PermissionDeniedException;
use LimeSurvey\ObjectPatch\Op\OpInterface;

/**
 * A survey patch operation handler that can check the current user's
 * permission for an operation without applying it.
 *
 * PatcherSurvey checks every operation of a patch with it before applying any,
 * so a patch with a forbidden operation changes nothing in the database.
 */
interface OpHandlerPermissionInterface
{
    /**
     * Checks that the current user may apply the operation. Must not change anything.
     *
     * @param OpInterface $op The operation to check.
     * @return void
     * @throws PermissionDeniedException If the user may not apply the operation.
     */
    public function checkPermission(OpInterface $op): void;
}
