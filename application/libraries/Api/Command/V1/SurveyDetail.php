<?php

namespace LimeSurvey\Api\Command\V1;

use Permission;
use Survey;
use LimeSurvey\Api\Command\V1\Transformer\Output\TransformerOutputSurveyDetail;
use LimeSurvey\Api\Command\V1\SurveyDetail\SurveyDataPermissionFilter;
use LimeSurvey\Api\Command\V1\SurveyDetail\SurveyPermissionsFingerprint;
use LimeSurvey\Api\Command\{
    CommandInterface,
    Request\Request,
    Response\Response,
    ResponseData\ResponseDataError,
    Response\ResponseFactory
};
use LimeSurvey\Api\Command\Mixin\Auth\AuthPermissionTrait;
use LimeSurvey\Models\Services\SurveyDetailService;

class SurveyDetail implements CommandInterface
{
    use AuthPermissionTrait;

    protected Survey $survey;
    protected TransformerOutputSurveyDetail $transformerOutputSurveyDetail;
    protected ResponseFactory $responseFactory;
    protected Permission $permission;
    protected SurveyDetailService $surveyDetailService;
    protected SurveyDataPermissionFilter $surveyDataPermissionFilter;
    protected SurveyPermissionsFingerprint $surveyPermissionsFingerprint;
    protected string $lastLoaded;

    /**
     * Creates the survey detail command.
     *
     * @param Survey $survey The survey model used to load the survey.
     * @param TransformerOutputSurveyDetail $transformerOutputSurveyDetail Transforms the survey for the editor.
     * @param ResponseFactory $responseFactory Builds the command response.
     * @param Permission $permission The permission model used for the lookups.
     * @param SurveyDetailService $surveyDetailService Caches the transformed survey.
     * @param SurveyDataPermissionFilter $surveyDataPermissionFilter Removes what the user may not see.
     * @param SurveyPermissionsFingerprint $surveyPermissionsFingerprint Tells the editor when the user's permissions changed.
     */
    public function __construct(
        Survey $survey,
        TransformerOutputSurveyDetail $transformerOutputSurveyDetail,
        ResponseFactory $responseFactory,
        Permission $permission,
        SurveyDetailService $surveyDetailService,
        SurveyDataPermissionFilter $surveyDataPermissionFilter,
        SurveyPermissionsFingerprint $surveyPermissionsFingerprint
    ) {
        $this->survey = $survey;
        $this->transformerOutputSurveyDetail = $transformerOutputSurveyDetail;
        $this->responseFactory = $responseFactory;
        $this->permission = $permission;
        $this->surveyDetailService = $surveyDetailService;
        $this->surveyDataPermissionFilter = $surveyDataPermissionFilter;
        $this->surveyPermissionsFingerprint = $surveyPermissionsFingerprint;
        $this->lastLoaded = '';
    }

    /**
     * Returns a survey's data for the editor: Only what the current user may see.
     *
     * The transformed survey is cached for all users, so values that depend on the
     * current user are added after the cache lookup. The flags in 'currentUserFlags'
     * and the 'permissionsHash' are also returned when the survey did not change
     * since the given timestamp.
     * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
     *
     * @param Request $request The request, with the survey's ID as '_id' (or the 'survey-detail' query parameter).
     * @return Response The response with the survey's data, or an error.
     */
    public function run(Request $request)
    {
        $surveyId = (string) ($request->getData('_id') ?? \Yii::app()->getRequest()->getQuery('survey-detail'));
        $this->lastLoaded = (string) (\Yii::app()->getRequest()->getQuery('ts') ?? '');
        $hasPermission = $this->permission->hasSurveyPermission(
            (int)$surveyId,
            'survey',
            'read'
        );
        if (!$hasPermission) {
            return $this->responseFactory
                ->makeErrorUnauthorised();
        }

        $surveyModel = $this->survey
            ->with(
                'languagesettings',
                'defaultlanguage',
                'owner',
                'surveygroup',
                'groups',
                'groups.questiongroupl10ns',
                'groups.questions',
                'groups.questions.questionl10ns',
                ['groups.questions.answers' => ['together' => false]],
                'groups.questions.answers.answerl10ns',
                'groups.questions.subquestions',
                'groups.questions.subquestions.questionl10ns',
                ['groups.questions.subquestions.answers' => ['together' => false]],
                'groups.questions.subquestions.answers.answerl10ns'
            )->findByPk($surveyId);

        if (!$surveyModel) {
            return $this->responseFactory->makeErrorNotFound(
                (new ResponseDataError(
                    'SURVEY_NOT_FOUND',
                    'Survey not found'
                )
                )->toArray()
            );
        }

        /* Depends on the current user and on permissions, not on the survey: sent even when the survey did not change */
        $currentUserFlags = [
            'canChangeSurveyGroup' => $surveyModel->canChangeSurveyGroup(),
        ];
        // Sent with every answer, also "not changed": The editor loads the
        // permissions again only when they changed
        $permissionsHash = $this->surveyPermissionsFingerprint->get(
            $surveyModel,
            (int) \Yii::app()->user->getId()
        );

        if ($this->lastLoaded && $surveyModel->lastmodified) {
            // Without the milliseconds, which MSSQL adds
            $dt = \DateTime::createFromFormat(
                'Y-m-d H:i:s',
                substr((string) $surveyModel->lastmodified, 0, 19),
                new \DateTimeZone('UTC')
            );
            if ($dt && $this->lastLoaded >= $dt->getTimestamp()) {
                return $this->responseFactory->makeSuccess([
                    'survey' => 'not changed',
                    'currentUserFlags' => $currentUserFlags,
                    'permissionsHash' => $permissionsHash,
                ]);
            }
        }

        //set real survey options with inheritance to get value of "inherit" attribute from db
        // for example get inherit template value  $surveyModel->options->template
        $surveyModel->setOptionsFromDatabase();

        $survey = $this->surveyDetailService->getCache((int)$surveyId);

        if (!$survey) {
            $survey = $this->transformerOutputSurveyDetail
                ->transform($surveyModel);
            if ($survey) {
                $this->surveyDetailService->saveCache((int)$surveyId, $survey);
            }
        }
        /* Don't get it from cache */
        $survey['hasResponsesTable'] = (bool) $surveyModel->hasResponsesTable;
        // The cache is shared by all users of the survey: The parts that depend
        // on the user are added afterwards, and what they may not see removed
        $survey = array_merge($survey, $this->transformerOutputSurveyDetail->transformUserData(
            $surveyModel,
            $this->permission->hasSurveyPermission((int) $surveyId, 'surveysettings', 'read')
        ), $currentUserFlags);
        $survey = $this->surveyDataPermissionFilter->filter($survey, (int) $surveyId);
        return $this->responseFactory
            ->makeSuccess(['survey' => $survey, 'permissionsHash' => $permissionsHash]);
    }
}
