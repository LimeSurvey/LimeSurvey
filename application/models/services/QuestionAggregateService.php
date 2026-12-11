<?php

namespace LimeSurvey\Models\Services;

use Permission;
use Question;
use Survey;
use CDbConnection;
use LimeSurvey\Models\Services\{
    QuestionAggregateService\SaveService,
    QuestionAggregateService\DeleteService,
    Exception\PersistErrorException,
    Exception\NotFoundException,
    Exception\PermissionDeniedException
};

/**
 * Question Aggregate Service
 *
 * Service class for editing question data.
 *
 * Dependencies are injected to enable mocking.
 */
class QuestionAggregateService
{
    private SaveService $saveService;
    private DeleteService $deleteService;
    private Permission $modelPermission;
    private Survey $modelSurvey;
    private CDbConnection $yiiDb;

    public function __construct(
        SaveService $saveService,
        DeleteService $deleteService,
        Permission $modelPermission,
        Survey $modelSurvey,
        CDbConnection $yiiDb
    ) {
        $this->saveService = $saveService;
        $this->deleteService = $deleteService;
        $this->modelPermission = $modelPermission;
        $this->modelSurvey = $modelSurvey;
        $this->yiiDb = $yiiDb;
    }

    /**
     * Saves a new or existing question with its texts, attributes,
     * subquestions and answer options. Needs the survey content update
     * permission. Based on QuestionAdministrationController::actionSaveQuestionData()
     *
     * @param int $surveyId The ID of the survey the question belongs to.
     * @param array {
     *  sid: int,
     *  ?question: array{
     *      ?qid: int,
     *      ?sid: int,
     *      ?gid: int,
     *      ?type: string,
     *      ?other: string,
     *      ?mandatory: string,
     *      ?relevance: int,
     *      ?group_name: string,
     *      ?modulename: string,
     *      ?encrypted: string,
     *      ?subqestions: array,
     *      ?save_as_default: string,
     *      ?clear_default: string,
     *      ...<array-key, mixed>
     *  },
     *  ?questionL10N: array{
     *      ...<array-key, array{
     *          question: string,
     *          help: string,
     *          ?language: string,
     *          ?script: string
     *      }>
     *  },
     *  ?subquestions: array{
     *      ...<array-key, mixed>
     *  },
     *  ?answeroptions: array{
     *      ...<array-key, mixed>
     *  },
     *  ?advancedSettings: array{
     *      ?logic: array{
     *          ?min_answers: int,
     *          ?max_answers: int,
     *          ?array_filter_style: int,
     *          ?array_filter: string,
     *          ?array_filter_exclude: string,
     *          ?exclude_all_others: int,
     *          ?random_group: string,
     *          ?em_validation_q: string,
     *          ?em_validation_q_tip: array{
     *              ?en: string,
     *              ?de: string,
     *              ...<array-key, mixed>
     *          },
     *          ...<array-key, mixed>
     *      },
     *      ?display: array{
     *          ...<array-key, mixed>
     *      },
     *      ?statistics: array{
     *          ...<array-key, mixed>
     *      },
     *      ...<array-key, mixed>
     *  }
     * } $input The question data, see the shape above.
     * @return Question The saved question.
     * @throws NotFoundException
     * @throws PermissionDeniedException
     * @throws PersistErrorException
     * @throws \CException
     */
    public function save($surveyId, $input)
    {
        $this->checkUpdatePermission($surveyId);

        return $this->saveInTransaction($surveyId, $input);
    }

    /**
     * Adds a new question: Unlike save(), which also changes existing
     * questions, this needs the survey content create permission. A question
     * id in the input is ignored.
     *
     * @param int $surveyId The survey to add the question to.
     * @param array $input The question data, in the format of save().
     * @return Question The new question.
     * @throws NotFoundException
     * @throws PermissionDeniedException If the user may not add survey content.
     * @throws PersistErrorException
     * @throws \CException
     */
    public function create($surveyId, $input)
    {
        $this->checkCreatePermission($surveyId);
        // Always a new question: An id would update the existing question,
        // which needs the update permission
        if (isset($input['question']) && is_array($input['question'])) {
            unset($input['question']['qid']);
        }

        return $this->saveInTransaction($surveyId, $input);
    }

    /**
     * Saves the question data in a transaction, after the caller checked the permission.
     *
     * @param int $surveyId The survey of the question.
     * @param array $input The question data, in the format of save().
     * @return Question The saved question.
     * @throws NotFoundException
     * @throws PersistErrorException
     * @throws \CException
     */
    private function saveInTransaction($surveyId, $input)
    {
        $transaction = $this->yiiDb->beginTransaction();
        try {
            $question = $this->saveService->save(
                $surveyId,
                $input
            );
            $transaction->commit();
        } catch (\Exception $e) {
            $transaction->rollback();
            throw $e;
        }

        return $question;
    }

    /**
     * @param $surveyId
     * @param $questionId
     * @return void
     * @throws Exception\QuestionHasConditionsException
     * @throws PermissionDeniedException
     * @throws PersistErrorException
     * @throws \CDbException
     * @throws \CException
     */
    public function delete($surveyId, $questionId)
    {
        $this->deleteMany($surveyId, [$questionId]);
    }

    /**
     * @param $surveyId
     * @param $questionIds
     * @return void
     * @throws Exception\QuestionHasConditionsException
     * @throws PermissionDeniedException
     * @throws PersistErrorException
     * @throws \CDbException
     * @throws \CException
     */
    public function deleteMany($surveyId, $questionIds)
    {
        $this->checkDeletePermission($surveyId);

        $transaction = $this->yiiDb->beginTransaction();
        try {
            foreach ($questionIds as $questionId) {
                $this->deleteService->delete($surveyId, $questionId);
            }
            $transaction->commit();
        } catch (\Exception $e) {
            $transaction->rollback();
            throw $e;
        }
    }

    /**
     * Checks that the current user may add survey content, e.g. a question.
     *
     * @param int $surveyId The survey.
     * @return void
     * @throws PermissionDeniedException If the user may not add survey content.
     */
    public function checkCreatePermission($surveyId): void
    {
        if (
            !$this->modelPermission->hasSurveyPermission(
                $surveyId,
                'surveycontent',
                'create'
            )
        ) {
            throw new PermissionDeniedException(
                'Access denied'
            );
        }
    }

    /**
     * @param $surveyId
     * @return void
     * @throws PermissionDeniedException
     */
    public function checkUpdatePermission($surveyId): void
    {
        if (
            !$this->modelPermission->hasSurveyPermission(
                $surveyId,
                'surveycontent',
                'update'
            )
        ) {
            throw new PermissionDeniedException(
                'Access denied'
            );
        }
    }

    /**
     * @param $surveyId
     * @return void
     * @throws PermissionDeniedException
     */
    public function checkDeletePermission($surveyId): void
    {
        $survey = $this->modelSurvey->findByPk($surveyId);
        if (
            $survey->isActive ||
            !$this->modelPermission->hasSurveyPermission(
                $surveyId,
                'surveycontent',
                'delete'
            )
        ) {
            throw new PermissionDeniedException(
                'Access denied'
            );
        }
    }

    /**
     * Delete answer from a question.
     * All language entries for this answer will be deleted.
     * The answer must belong to the survey the permission is checked on.
     *
     * @param int $surveyId ID of the survey the answer belongs to
     * @param int $answerId ID of the answer to delete
     * @return void
     * @throws PermissionDeniedException
     * @throws NotFoundException if the answer does not belong to the survey
     * @throws PersistErrorException
     */
    public function deleteAnswer($surveyId, $answerId)
    {
        $this->checkDeletePermission($surveyId);

        $transaction = $this->yiiDb->beginTransaction();
        try {
            $this->deleteService->deleteAnswer($surveyId, $answerId);
            $transaction->commit();
        } catch (\Exception $e) {
            $transaction->rollback();
            throw $e;
        }
    }
}
