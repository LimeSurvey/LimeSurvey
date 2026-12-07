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
        [$opHandler, $validationErrors] = $this->validateOp($op);
        if (!empty($validationErrors)) {
            return $validationErrors;
        }
        return $this->applyOp($opHandler, $op);
    }

    /**
     * Finds the operation's handler and validates the operation with it,
     * without applying it. Subclasses that must tell an operation rejected
     * before it was applied from one that failed while being applied call this
     * and applyOp() on their own.
     *
     * @param OpInterface $op The operation to validate.
     * @return array{0: OpHandlerInterface, 1: array} The handler of the operation,
     *   and its validation errors: Empty when the operation is valid.
     * @throws ObjectPatchException If no handler can handle the operation.
     */
    protected function validateOp(OpInterface $op): array
    {
        $opHandler = $this->findOpHandler($op);
        return [$opHandler, $opHandler->validateOperation($op)];
    }

    /**
     * Applies a validated operation with its handler.
     *
     * @param OpHandlerInterface $opHandler The handler of the operation, as returned by validateOp().
     * @param OpInterface $op The operation to apply.
     * @return array The handler's result: Empty when the handler returns no array.
     */
    protected function applyOp(OpHandlerInterface $opHandler, OpInterface $op): array
    {
        $result = $opHandler->handle($op);
        return is_array($result) ? $result : [];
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
