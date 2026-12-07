<?php

namespace LimeSurvey\Api\Command\V1\SurveyPatch;

use LimeSurvey\Api\Command\V1\SurveyPatch\Response\{ExceptionErrorItem,
    ExceptionErrors,
    SurveyResponse,
    TempIdMapItem,
    TempIdMapping,
    ValidationErrors};
use LimeSurvey\ObjectPatch\{
    ObjectPatchException,
    Op\OpInterface,
    Op\OpStandard,
    Patcher
};
use LimeSurvey\Models\Services\Exception\PermissionDeniedException;
use Psr\Container\ContainerInterface;
use LimeSurvey\Models\Services\SurveyDetailService;
use Survey;

class PatcherSurvey extends Patcher
{
    /**
     * The operation handlers of a survey patch. Each one must implement
     * OpHandlerPermissionInterface, so its permission is checked up front.
     */
    public const OP_HANDLER_CLASSES = [
        OpHandlerSurveyUpdate::class,
        OpHandlerLanguageSettingsUpdate::class,
        OpHandlerQuestionGroup::class,
        OpHandlerQuestionGroupL10n::class,
        OpHandlerQuestionDelete::class,
        OpHandlerQuestionCreate::class,
        OpHandlerQuestionUpdate::class,
        OpHandlerQuestionL10nUpdate::class,
        OpHandlerAnswer::class,
        OpHandlerQuestionAttributeUpdate::class,
        OpHandlerQuestionGroupReorder::class,
        OpHandlerSubquestionDelete::class,
        OpHandlerAnswerDelete::class,
        OpHandlerSubQuestion::class,
        OpHandlerSurveyStatus::class,
        OpHandlerQuestionCondition::class,
        OpHandlerImport::class,
        OpHandlerThemeSettings::class,
        OpHandlerSurveyAccessMode::class,
    ];

    protected SurveyResponse $surveyResponse;
    protected SurveyDetailService $surveyDetailService;

    /**
     * Creates the survey patcher with all survey operation handlers.
     *
     * @param ContainerInterface $diContainer The container the operation handlers are taken from.
     * @param SurveyResponse $surveyResponse Collects the results and errors of the operations.
     * @param SurveyDetailService $surveyDetailService Updates the survey's last modified date.
     */
    public function __construct(
        ContainerInterface $diContainer,
        SurveyResponse $surveyResponse,
        SurveyDetailService $surveyDetailService
    ) {
        $this->surveyResponse = $surveyResponse;
        $this->surveyDetailService = $surveyDetailService;
        $classes = self::OP_HANDLER_CLASSES;

        foreach ($classes as $class) {
            $this->addOpHandler(
                $diContainer->get(
                    $class
                )
            );
        }
    }

    /**
     * Applies the operations of the patch. The permission for every operation is
     * checked first: If the user may not apply one of them, none is applied.
     * The survey's last modified date is only updated if an operation may have
     * saved something: Not if every operation was rejected by its validation.
     *
     * @param ?mixed $patch The operations to apply.
     * @param ?array $context The context of the operations, such as the survey id.
     * @return array The results and errors of the operations.
     * @throws ObjectPatchException If an operation is malformed or has no handler.
     * @throws PermissionDeniedException If the user may not apply one of the operations.
     */
    public function applyPatch($patch, $context = []): array
    {
        if (is_array($patch) && !empty($patch)) {
            $ops = [];
            foreach ($patch as $key => $patchOpData) {
                $ops[$key] = OpStandard::factory(
                    $patchOpData['entity'] ?? '',
                    $patchOpData['op'] ?? '',
                    $patchOpData['id'] ?? null,
                    $patchOpData['props'] ?? [],
                    $context ?? []
                );
            }
            $this->checkPermissions($ops);

            $entityMap = [];
            // Whether an operation may have saved something: Only operations
            // rejected by their validation are known to have changed nothing
            $mayHaveChanged = false;
            foreach ($patch as $key => $patchOpData) {
                $op = $ops[$key];
                try {
                    [$opHandler, $validationErrors] = $this->validateOp($op);
                } catch (\Exception $e) {
                    // Rejected before it was applied, e.g. a missing entity: Nothing was saved
                    $this->surveyResponse->handleException($e, $op);
                    continue;
                }
                try {
                    $response = $validationErrors;
                    if (empty($validationErrors)) {
                        $mayHaveChanged = true;
                        $response = $this->applyOp($opHandler, $op);
                    }
                    $this->surveyResponse->handleResponse($response);
                    $entityMap[$patchOpData['entity']] = $patchOpData['id'] ?? null;
                } catch (\Exception $e) {
                    // A failed operation may have saved part of its changes
                    $this->surveyResponse->handleException($e, $op);
                }
            }
            // Only validation errors: Leave the survey unchanged
            if ($mayHaveChanged) {
                $sid = \Yii::app()->getRequest()->getQuery('_id') ?? 0;
                $survey = ($sid ? Survey::model()->findByPk($sid) : $this->surveyDetailService->getSurveyFromEntityMap($entityMap));
                if ($survey) {
                    $this->surveyDetailService->updateSurveyLastModified($survey);
                }
            }
            \EmCacheHelper::flushAtEndOfRequest();
        }
        return $this->surveyResponse->buildResponseObject();
    }

    /**
     * Checks the current user's permission for every operation, before any is applied.
     * Only a missing permission stops the patch: Other problems of an operation,
     * such as a missing handler or entity, are reported for that operation when
     * the patch is applied, as before.
     *
     * @param OpInterface[] $ops The operations of the patch.
     * @return void
     * @throws PermissionDeniedException If the user may not apply one of the operations,
     *   or its handler can't check the permission.
     */
    protected function checkPermissions(array $ops): void
    {
        foreach ($ops as $op) {
            try {
                $opHandler = $this->findOpHandler($op);
            } catch (ObjectPatchException $e) {
                continue;
            }
            if (!$opHandler instanceof OpHandlerPermissionInterface) {
                // Fail closed: A handler that can't check permissions applies nothing
                throw new PermissionDeniedException('Permission denied');
            }
            try {
                if ($opHandler instanceof OpHandlerPatchPermissionInterface) {
                    $opHandler->checkPatchPermission($op, $ops);
                } else {
                    $opHandler->checkPermission($op);
                }
            } catch (PermissionDeniedException $e) {
                throw $e;
            } catch (\Throwable $e) {
                continue;
            }
        }
    }
}
