<?php

namespace LimeSurvey\Api\Command\V1;

use Permission;
use Survey;
use LimeSurvey\Api\Command\V1\Transformer\Output\TransformerOutputSurveyDetail;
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
    protected string $lastLoaded;

    /**
     * Constructor
     *
     * @param Survey $survey
     * @param TransformerOutputSurveyDetail $transformerOutputSurveyDetail
     * @param ResponseFactory $responseFactory
     * @param Permission $permission
     * @param SurveyDetailService $surveyDetailService
     */
    public function __construct(
        Survey $survey,
        TransformerOutputSurveyDetail $transformerOutputSurveyDetail,
        ResponseFactory $responseFactory,
        Permission $permission,
        SurveyDetailService $surveyDetailService
    ) {
        $this->survey = $survey;
        $this->transformerOutputSurveyDetail = $transformerOutputSurveyDetail;
        $this->responseFactory = $responseFactory;
        $this->permission = $permission;
        $this->surveyDetailService = $surveyDetailService;
        $this->lastLoaded = '';
    }

    /**
     * Run survey detail command
     *
     * The transformed survey is cached for all users, so values that depend on the
     * current user are added after the cache lookup. They are also returned as
     * 'currentUserFlags' when the survey did not change since the given timestamp.
     * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
     *
     * @param Request $request Request holding the survey ID as '_id' (or the 'survey-detail' query parameter)
     * @return Response Success response with the survey details, or an error response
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

        if ($this->lastLoaded && $surveyModel->lastmodified) {
            $dt = \DateTime::createFromFormat('Y-m-d H:i:s', $surveyModel->lastmodified, new \DateTimeZone('UTC'));
            if ($dt && $this->lastLoaded >= $dt->getTimestamp()) {
                return $this->responseFactory->makeSuccess([
                    'survey' => 'not changed',
                    'currentUserFlags' => $currentUserFlags,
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
        /* The cache is shared by all users */
        $survey = array_merge($survey, $currentUserFlags);
        return $this->responseFactory
            ->makeSuccess(['survey' => $survey]);
    }
}
