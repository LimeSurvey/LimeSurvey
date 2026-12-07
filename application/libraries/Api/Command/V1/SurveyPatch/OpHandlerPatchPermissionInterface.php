<?php

namespace LimeSurvey\Api\Command\V1\SurveyPatch;

use LimeSurvey\Models\Services\Exception\PermissionDeniedException;
use LimeSurvey\ObjectPatch\Op\OpInterface;

/**
 * A survey patch operation handler whose permission depends on the other
 * operations of the patch, e.g. a restore after a deactivation in the same
 * patch. PatcherSurvey checks such handlers up front with the whole patch,
 * instead of OpHandlerPermissionInterface::checkPermission().
 */
interface OpHandlerPatchPermissionInterface
{
    /**
     * Checks that the current user may apply the operation as part of the
     * patch. Must not change anything.
     *
     * @param OpInterface $op The operation to check.
     * @param OpInterface[] $ops All operations of the patch, the checked one included.
     * @return void
     * @throws PermissionDeniedException If the user may not apply the operation.
     */
    public function checkPatchPermission(OpInterface $op, array $ops): void;
}
