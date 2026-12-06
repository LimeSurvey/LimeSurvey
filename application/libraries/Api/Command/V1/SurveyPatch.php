<?php

namespace LimeSurvey\Api\Command\V1;

use LimeSurvey\Api\Command\V1\SurveyPatch\PatcherSurvey;
use LimeSurvey\Api\Command\V1\SurveyPatch\Response\{
    ExceptionErrors,
    SurveyResponse,
    TempIdMapping,
    ValidationErrors
};
use LimeSurvey\Api\Command\{
    CommandInterface,
    Request\Request,
    Response\Response,
    Response\ResponseFactory
};
use LimeSurvey\Api\Command\Mixin\Auth\AuthPermissionTrait;
use LimeSurvey\ObjectPatch\ObjectPatchException;
use LimeSurvey\Models\Services\Exception\PermissionDeniedException;
use DI\FactoryInterface;

class SurveyPatch implements CommandInterface
{
    use AuthPermissionTrait;

    protected FactoryInterface $diFactory;
    protected ResponseFactory $responseFactory;

    /**
     * Constructor
     *
     * @param FactoryInterface $diFactory
     * @param ResponseFactory $responseFactory
     */
    public function __construct(
        FactoryInterface $diFactory,
        ResponseFactory $responseFactory
    ) {
        $this->diFactory = $diFactory;
        $this->responseFactory = $responseFactory;
    }

    /**
     * Applies the patch and responds with the results of its operations.
     *
     * If the user may not apply one of the operations, nothing is applied and
     * the response is 403 Forbidden.
     *
     * @param Request $request The request with the survey id and the patch.
     * @return Response The results of the operations, or the error.
     */
    public function run(Request $request)
    {
        $id = (string) $request->getData('_id');
        $patch = $request->getData('patch');

        // A response of its own: The container shares its error lists and
        // counts, so they would also hold the results of earlier patches
        $patcher = $this->diFactory->make(
            PatcherSurvey::class,
            ['surveyResponse' => $this->makeSurveyResponse()]
        );
        try {
            $returnedData = $patcher->applyPatch($patch, ['id' => $id]);
        } catch (ObjectPatchException $e) {
            return $this->responseFactory->makeErrorBadRequest(
                $e->getMessage()
            );
        } catch (PermissionDeniedException $e) {
            return $this->responseFactory->makeErrorForbidden(
                $e->getMessage()
            );
        }

        return $this->responseFactory
            ->makeSuccess($returnedData);
    }

    /**
     * Creates an empty survey response, with its own mapping and error lists.
     *
     * @return SurveyResponse The new survey response.
     */
    private function makeSurveyResponse(): SurveyResponse
    {
        return new SurveyResponse(
            new TempIdMapping(),
            new ValidationErrors(),
            new ExceptionErrors()
        );
    }
}
