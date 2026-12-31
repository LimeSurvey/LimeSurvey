<?php

namespace LimeSurvey\Api\Command\V1;

use Question;
use LimeSurvey\Api\Command\{
    CommandInterface,
    Request\Request,
    Response\Response,
    Response\ResponseFactory,
    ResponseData\ResponseDataError
};
use LimeSurvey\Api\Command\Mixin\Auth\AuthPermissionTrait;

/**
 * Download a question as an LSQ file, with the same check and file as the
 * classic question export.
 */
class QuestionExport implements CommandInterface
{
    use AuthPermissionTrait;

    protected ResponseFactory $responseFactory;
    protected Question $question;

    /**
     * Constructor
     *
     * @param ResponseFactory $responseFactory Builds the command responses
     * @param Question $question Question model used to find the question
     */
    public function __construct(ResponseFactory $responseFactory, Question $question)
    {
        $this->responseFactory = $responseFactory;
        $this->question = $question;
    }

    /**
     * Sends the LSQ file of the question.
     *
     * @param Request $request The request with '_id' (question id)
     * @return Response An error; on success the file is sent and the script ends
     */
    public function run(Request $request): Response
    {
        $questionId = (int) $request->getData('_id');
        $question = $this->question->findByPk($questionId);

        // Unknown questions and subquestions give the same answer as a missing permission
        if (
            !$question
            || (int) $question->parent_qid !== 0
            || !$this->hasSurveyPermission((int) $question->sid, 'surveycontent', 'export')
        ) {
            return $this->responseFactory->makeErrorForbidden(
                $this->error('QUESTION_EXPORT_FORBIDDEN', gT('Access denied!'))
            );
        }

        try {
            $content = $this->buildFile((int) $question->sid, (int) $question->gid, $questionId);
        } catch (\Throwable $exception) {
            \Yii::log((string) $exception, \CLogger::LEVEL_ERROR, __METHOD__);

            return $this->responseFactory->makeErrorBadRequest(
                $this->error('QUESTION_EXPORT_FAILED', gT('The question could not be exported.'))
            );
        }

        $this->sendFile("limesurvey_question_{$questionId}.lsq", $content);
        return $this->responseFactory->makeSuccess();
    }

    /**
     * Builds the LSQ file with the classic export helper.
     *
     * @param int $surveyId Id of the survey of the question
     * @param int $groupId Id of the group of the question
     * @param int $questionId Id of the question
     * @return string The XML of the LSQ file
     */
    protected function buildFile(int $surveyId, int $groupId, int $questionId): string
    {
        \Yii::app()->loadHelper('export');
        return getQuestionExportXml($surveyId, $groupId, $questionId);
    }

    /**
     * Sends the file as a download and ends the script.
     *
     * @param string $filename Name of the downloaded file
     * @param string $content Content of the file
     * @return void
     */
    protected function sendFile(string $filename, string $content): void
    {
        if (ob_get_level()) {
            ob_end_clean();
        }

        header('Content-Type: application/xml; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: private, max-age=0, must-revalidate');
        header('Content-Length: ' . strlen($content));
        echo $content;
        exit;
    }

    /**
     * Builds the error data of a response.
     *
     * @param string $code Machine readable error code
     * @param string $message Message shown to the user
     * @return array The error data
     */
    private function error(string $code, string $message): array
    {
        return (new ResponseDataError($code, $message))->toArray();
    }
}
