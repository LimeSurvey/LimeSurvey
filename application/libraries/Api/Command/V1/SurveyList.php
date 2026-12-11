<?php

namespace LimeSurvey\Api\Command\V1;

use Survey;
use LimeSurvey\Api\Command\V1\Transformer\Output\TransformerOutputSurvey;
use LimeSurvey\Api\Command\V1\SurveyDetail\SurveyDataPermissionFilter;
use LimeSurvey\Api\Command\{
    CommandInterface,
    Request\Request,
    Response\Response,
    Response\ResponseFactory
};
use LimeSurvey\Api\Command\Mixin\Auth\AuthPermissionTrait;
use DI\FactoryInterface;

class SurveyList implements CommandInterface
{
    use AuthPermissionTrait;

    protected Survey $survey;
    protected TransformerOutputSurvey $transformerOutputSurvey;
    protected ResponseFactory $responseFactory;
    protected SurveyDataPermissionFilter $surveyDataPermissionFilter;

    /**
     * Creates the survey list command.
     *
     * @param TransformerOutputSurvey $transformerOutputSurvey Transforms each survey.
     * @param FactoryInterface $diFactory Creates the survey search model.
     * @param ResponseFactory $responseFactory Builds the command response.
     * @param SurveyDataPermissionFilter $surveyDataPermissionFilter Removes what the user may not see.
     */
    public function __construct(
        TransformerOutputSurvey $transformerOutputSurvey,
        FactoryInterface $diFactory,
        ResponseFactory $responseFactory,
        SurveyDataPermissionFilter $surveyDataPermissionFilter
    ) {
        $this->survey = $diFactory->make(
            Survey::class,
            ['scenario' => 'search']
        );
        $this->transformerOutputSurvey = $transformerOutputSurvey;
        $this->responseFactory = $responseFactory;
        $this->surveyDataPermissionFilter = $surveyDataPermissionFilter;
    }

    /**
     * Returns a page of the surveys the user may see, each only with what the
     * user may see of it.
     *
     * @param Request $request The request, with the page and the page size.
     * @return Response The response with the surveys.
     */
    public function run(Request $request)
    {
        unset($this->survey->active);
        $dataProvider = $this->survey
            ->with('defaultlanguage')
            ->search([
                'pageSize' => $request->getData('pageSize'),
                // Yii pagination is zero based - so we must deduct 1
                'currentPage' => $request->getData('page') - 1,
            ]);

        $data = $this->transformerOutputSurvey
            ->transformAll($dataProvider->getData());
        // Each survey costs a few permission lookups, unless the user is a superadmin
        $data = array_map(
            fn(array $survey) => $this->surveyDataPermissionFilter->filter($survey, (int) $survey['sid']),
            $data
        );

        return $this->responseFactory
            ->makeSuccess(['surveys' => $data]);
    }
}
