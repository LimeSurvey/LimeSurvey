<?php

namespace LimeSurvey\Models\Services;

use CDbConnection;
use CDbException;
use CException;
use LimeSurvey\Models\Services\{Exception\NotFoundException,
    Exception\PermissionDeniedException,
    Exception\PersistErrorException,
    Exception\QuestionHasConditionsException,
    QuestionAggregateService\DeleteService,
    QuestionAggregateService\SaveService};
use LimeSurvey\PluginManager\PluginEvent;
use Permission;

/**
 * Question Aggregate Delete Service
 */
class SurveyResponseService
{
    protected CDbConnection $yiiDb;

    protected Permission $permission;

    public function __construct(CDbConnection $yiiDb, Permission $permission)
    {
        $this->yiiDb = $yiiDb;
        $this->permission = $permission;
    }

    /**
     * Deletes a response and its uploaded files, and lets plugins know about it before.
     *
     * @param int $surveyId The survey ID
     * @param int $rid The response ID
     * @return void
     * @throws CDbException
     * @throws NotFoundException
     * @throws PermissionDeniedException
     * @throws PersistErrorException
     */
    public function deleteResponse($surveyId, $rid): void
    {
        if (!$this->permission->hasSurveyPermission($surveyId, 'responses', 'delete')) {
            throw new PermissionDeniedException('Not enough permission for this action.');
        }

        try {
            $responseModel = \Response::model($surveyId);
        } catch (\Exception $e) {
            throw new NotFoundException('Survey not found');
        }

        $response = $responseModel->findByPk($rid);

        if (!$response) {
            throw new NotFoundException('Response not found');
        }

        $event = new PluginEvent('beforeDataEntryDelete');
        $event->set('iSurveyID', $surveyId);
        $event->set('iResponseID', $rid);
        App()->getPluginManager()->dispatchEvent($event);

        if (!$response->delete(true)) {
            throw new PersistErrorException();
        }
    }

    /**
     * @param $surveyId
     * @param $questionIds
     * @return void
     * @throws Exception\QuestionHasConditionsException
     * @throws PersistErrorException
     * @throws CDbException|CException|NotFoundException
     */
    public function delete($surveyId, $questionIds): void
    {
        $transaction = $this->yiiDb->beginTransaction();
        try {
            foreach ($questionIds as $questionId) {
                $this->deleteResponse($surveyId, $questionId);
            }
            $transaction->commit();
        } catch (\Exception $e) {
            $transaction->rollback();
            throw $e;
        }
    }

    /**
     * Updates the given values of a response, and lets plugins know about it before they are saved.
     *
     * @param int $surveyId The survey ID
     * @param int $responseId The response ID
     * @param array $responseData New values indexed by the column name of the response table
     * @return void
     * @throws NotFoundException
     * @throws PermissionDeniedException
     * @throws PersistErrorException
     * @throws \Exception
     */
    public function updateResponse($surveyId, $responseId, $responseData): void
    {
        if (!$this->permission->hasSurveyPermission($surveyId, 'responses', 'update')) {
            throw new PermissionDeniedException('Not enough permission for this action.');
        }

        $responseModel = \Response::model($surveyId);
        $response = $responseModel->findByPk($responseId);

        if (!$response) {
            throw new NotFoundException('Response not found');
        }

        $response->setAllAttributes($responseData);
        // Saving does this too, but plugins should already know about the tick
        \Survey::setOtherCheckedFromText($response);

        $event = new PluginEvent('beforeDataEntryUpdate');
        $event->set('iSurveyID', $surveyId);
        $event->set('iResponseID', $responseId);
        $event->set('oModel', $response);
        App()->getPluginManager()->dispatchEvent($event);

        // Use encryptSave() so values for questions with encryption enabled are encrypted before persisting.
        if (!$response->encryptSave(true)) {
            throw new PersistErrorException();
        }
    }


    /**
     * @throws CException
     */
    public function update($surveyId, $responseId, $responseData): void
    {
        $transaction = $this->yiiDb->beginTransaction();
        try {
            $this->updateResponse($surveyId, $responseId, $responseData);
            $transaction->commit();
        } catch (\Exception $e) {
            $transaction->rollback();
            throw $e;
        }
    }

    /**
     * @param $surveyId
     * @param $rid
     * @return void
     * @throws NotFoundException
     * @throws PersistErrorException
     */
    public function deleteAttachments($surveyId, $rid): void
    {
        if (!$this->permission->hasSurveyPermission($surveyId, 'responses', 'update')) {
            throw new PermissionDeniedException('Not enough permission for this action.');
        }

        try {
            $responseModel = \Response::model($surveyId);
        } catch (\Exception $e) {
            throw new NotFoundException('Survey not found');
        }

        $response = $responseModel->findByPk($rid);

        if (!$response) {
            throw new NotFoundException('Response not found');
        }

        [$success] = $response->deleteFilesAndFilename();
        if (!$success) {
            throw new PersistErrorException('Could not delete response file');
        }
    }
}
