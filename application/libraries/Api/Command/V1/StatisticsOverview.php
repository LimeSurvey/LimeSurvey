<?php

namespace LimeSurvey\Libraries\Api\Command\V1;

use CDbException;
use InvalidArgumentException;
use LimeSurvey\Api\Transformer\TransformerException;
use LimeSurvey\DI;
use LimeSurvey\Libraries\Api\Command\V1\SurveyResponses\FilterPatcher;
use LimeSurvey\Libraries\Api\Command\V1\Transformer\Output\TransformerOutputSurveyResponses;
use LimeSurvey\Models\Services\Exception\NotFoundException;
use LimeSurvey\Models\Services\SurveyStatistics\Charts\DailyActivity\DailyActivityStatistics;
use LimeSurvey\Models\Services\SurveyStatistics\Charts\SurveyOverview\SurveyOverviewStatistics;
use LimeSurvey\Models\Services\SurveyStatistics\StatisticsService;
use Permission;
use LimeSurvey\Api\Command\{
    CommandInterface,
    Request\Request,
    Response\Response,
    Response\ResponseFactory
};
use LimeSurvey\Api\Command\Mixin\Auth\AuthPermissionTrait;
use Survey;
use SurveyDynamic;

/**
 * API Command to retrieve statistical overview of a survey.
 */
class StatisticsOverview implements CommandInterface
{
    use AuthPermissionTrait;

    protected Permission $permission;
    protected Survey $survey;
    protected ResponseFactory $responseFactory;
    protected StatisticsService $statisticsService;
    protected FilterPatcher $responseFilterPatcher;
    protected TransformerOutputSurveyResponses $transformerOutputSurveyResponses;

    /** @var int Survey ID being processed */
    private int $surveyId = 0;
    /** @var string Survey language code */
    private $language = 'en';


    /**
     * @param ResponseFactory $responseFactory
     * @param Permission $permission
     * @param Survey $survey
     * @param StatisticsService $statisticsService
     * @param FilterPatcher $responseFilterPatcher
     * @param TransformerOutputSurveyResponses $transformerOutputSurveyResponses
     */
    public function __construct(
        Permission $permission,
        Survey $survey,
        ResponseFactory $responseFactory,
        StatisticsService $statisticsService,
        FilterPatcher $responseFilterPatcher,
        TransformerOutputSurveyResponses $transformerOutputSurveyResponses
    ) {
        $this->permission = $permission;
        $this->survey = $survey;
        $this->responseFactory = $responseFactory;
        $this->statisticsService = $statisticsService;
        $this->responseFilterPatcher = $responseFilterPatcher;
        $this->transformerOutputSurveyResponses = $transformerOutputSurveyResponses;
    }

    /**
     * Execute the statistics overview command
     * Retrieves and combines:
     * - Survey statistics
     * - Daily activity data
     * - Latest responses, only for users who may read the responses
     *
     * @param Request $request API request containing survey ID and language
     * @return Response Success response with overview data or error response
     */
    public function run(Request $request)
    {
        $this->surveyId = (int)$request->getData('_id');
        $this->language = $request->getData('language');

        // Check if user has permission to view statistics
        if (!$this->permission->hasSurveyPermission($this->surveyId, 'statistics')) {
            return $this->responseFactory->makeErrorUnauthorised();
        }

        $survey = $this->survey->findByPk($this->surveyId);
        if (empty($survey)) {
            return $this->responseFactory->makeErrorNotFound('Survey not found');
        }
        try {
            // The statistics permission alone doesn't show the responses
            $latestResponses = $this->permission->hasSurveyPermission($this->surveyId, 'responses', 'read')
                ? $this->getLatestResponses($request)
                : ['responses' => [], 'surveyQuestions' => []];
            [$dailyActivity, $overview] = $this->getStatisticsOverviewData();

            $data = [
                // Survey statistics overview
                'statistics' => $overview['data'],
                // Daily activity (last 30 days)
                'dailyActivity' => $dailyActivity,
                // Latest 10 responses
                'responses' => $latestResponses['responses'],
                // The questions of their answers, for the overview's table, as
                // the responses list sends them. Empty without the responses.
                'surveyQuestions' => $latestResponses['surveyQuestions'],
            ];
        } catch (InvalidArgumentException $exception) {
            return $this->responseFactory->makeErrorBadRequest($exception->getMessage());
        } catch (TransformerException $exception) {
            return $this->responseFactory->makeErrorBadRequest($exception->getMessage());
        } catch (CDbException $exception) {
            if ($exception->getCode() === 42) {
                return $this->responseFactory->makeErrorBadRequest("Survey table with ID {$this->surveyId} does not exist or there's a column mismatch.");
            }
            throw $exception;
        }

        return $this->responseFactory->makeSuccess(['overview' => $data]);
    }

    /**
     * Retrieve statistics overview and daily activity data
     *
     * @return array Array containing daily activity and overview data
     * @throws NotFoundException
     */
    private function getStatisticsOverviewData(): array
    {
        // Set up statistics overview chart because it's not part of the default set
        $this->statisticsService->setChart(DailyActivityStatistics::class);
        $this->statisticsService->setChart(SurveyOverviewStatistics::class);
        $this->statisticsService->setSurvey($this->surveyId, $this->language);

        return $this->statisticsService->run([
            DailyActivityStatistics::class,
            SurveyOverviewStatistics::class
        ]);
    }

    /**
     * Retrieve the latest survey responses
     *
     * Configures and executes a paginated query to get the most recent
     * survey responses, sorted by ID in descending order.
     *
     * @param Request $request The request of the overview, with the survey id.
     * @param int $size The number of responses.
     * @return array{responses: array, surveyQuestions: array} The latest responses,
     *   and the questions their answers belong to, by field name.
     * @throws TransformerException
     */
    private function getLatestResponses(Request $request, $size = 10): array
    {
        /** @var SurveyResponses $responses */
        $responses = DI::getContainer()->make(SurveyResponses::class);
        $request->setData('pageSize', $size);
        $data = $responses->process($request);

        return [
            'responses' => $data['responses'],
            'surveyQuestions' => $data['surveyQuestions'] ?? [],
        ];
    }
}
