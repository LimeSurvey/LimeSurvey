<?php

namespace LimeSurvey\ObjectPatch;

use LimeSurvey\ObjectPatch\Op\OpInterface;
use LimeSurvey\ObjectPatch\Op\OpStandard;
use LimeSurvey\ObjectPatch\OpHandler\OpHandlerInterface;

class Patcher
{
    /**
     * @var OpHandlerInterface[] Operation handlers to apply operations to entities.
     */
    private $opHandlers = [];

    /**
     * Apply patch
     *
     * @throws ObjectPatchException
     */
    public function applyPatch($patch, $context = []): array
    {
        $returnedData = [];
        $operationsApplied = 0;
        if (is_array($patch) && !empty($patch)) {
            foreach ($patch as $patchOpData) {
                $op = OpStandard::factory(
                    $patchOpData['entity'] ?? null,
                    $patchOpData['op'] ?? null,
                    $patchOpData['id'] ?? null,
                    $patchOpData['props'] ?? null,
                    $context ?? null
                );
                $returnedData[] = $this->handleOp($op);
                $operationsApplied++;
            }
        }
        return ['operationsApplied' => $operationsApplied, $returnedData];
    }

    /**
     * Add operation handler
     *
     */
    public function addOpHandler(OpHandlerInterface $opHandler): void
    {
        $this->opHandlers[] = $opHandler;
    }

    /**
     * Validates the operation with its handler and applies it when it is valid.
     *
     * @param OpInterface $op The operation to apply.
     * @return array The handler's result, or the validation errors when the operation is invalid.
     * @throws ObjectPatchException If no handler can handle the operation.
     */
    public function handleOp(OpInterface $op): array
    {
        $opHandler = $this->findOpHandler($op);
        $validateOperation = $opHandler->validateOperation($op);
        if (!empty($validateOperation)) {
            return $validateOperation;
        }
        $return = $opHandler->handle($op);
        return is_array($return) ? $return : [];
    }

    /**
     * Returns the first operation handler that can handle the operation.
     *
     * @param OpInterface $op The operation to find a handler for.
     * @return OpHandlerInterface The handler of the operation.
     * @throws ObjectPatchException If no handler can handle the operation.
     */
    protected function findOpHandler(OpInterface $op): OpHandlerInterface
    {
        foreach ($this->opHandlers as $opHandler) {
            if ($opHandler->canHandle($op)) {
                return $opHandler;
            }
        }
        throw new ObjectPatchException(
            sprintf(
                'No operation handler found for "%s":"%s":"%s"',
                $op->getEntityType(),
                $op->getType()->getId(),
                print_r($op->getEntityId(), true)
            )
        );
    }
}
