<?php

namespace LimeSurvey\Api\Command\V1;

use QuestionGroup;
use Survey;
use LimeSurvey\Api\Command\{
    CommandInterface,
    Request\Request,
    Response\Response,
    Response\ResponseFactory,
    ResponseData\ResponseDataError
};
use LimeSurvey\Api\Command\Mixin\Auth\AuthPermissionTrait;
use LimeSurvey\Models\Services\{
    SurveyDetailService,
    UploadValidator
};

/**
 * Import a question from an uploaded LSQ file into a group of the survey,
 * with the same checks and import logic as the classic question import.
 */
class QuestionImport implements CommandInterface
{
    use AuthPermissionTrait;

    protected ResponseFactory $responseFactory;
    protected Survey $survey;
    protected QuestionGroup $questionGroup;
    protected SurveyDetailService $surveyDetailService;

    /**
     * Constructor
     *
     * @param ResponseFactory $responseFactory Builds the command responses
     * @param Survey $survey Survey model used to find the target survey
     * @param QuestionGroup $questionGroup Question group model used to check the target group
     * @param SurveyDetailService $surveyDetailService Clears the cached survey details after the import
     */
    public function __construct(
        ResponseFactory $responseFactory,
        Survey $survey,
        QuestionGroup $questionGroup,
        SurveyDetailService $surveyDetailService
    ) {
        $this->responseFactory = $responseFactory;
        $this->survey = $survey;
        $this->questionGroup = $questionGroup;
        $this->surveyDetailService = $surveyDetailService;
    }

    /**
     * Imports the uploaded LSQ file into the given group of the survey.
     *
     * @param Request $request The request with '_id' (survey id), 'gid', the uploaded 'file',
     *                         and the options 'autorename' and 'translinkfields' ('1' or '0')
     * @return Response The new question id, its group id and the import warnings, or an error
     */
    public function run(Request $request): Response
    {
        $surveyId = (int) $request->getData('_id');
        $groupId = (int) $request->getData('gid');

        // Unknown surveys give the same answer as a missing permission
        if (!$this->hasSurveyPermission($surveyId, 'surveycontent', 'import')) {
            return $this->responseFactory->makeErrorForbidden(
                $this->error('QUESTION_IMPORT_FORBIDDEN', gT('Access denied!'))
            );
        }

        $survey = $this->survey->findByPk($surveyId);
        if (!$survey) {
            return $this->responseFactory->makeErrorForbidden(
                $this->error('QUESTION_IMPORT_FORBIDDEN', gT('Access denied!'))
            );
        }

        if ($survey->isActive) {
            return $this->responseFactory->makeErrorForbidden(
                $this->error(
                    'QUESTION_IMPORT_SURVEY_ACTIVE',
                    gT('Questions cannot be imported into an active survey.')
                )
            );
        }

        // Checked before the group: A file over post_max_size also empties the posted group id
        $files = $request->getData('filesGlobal', []);
        $uploadError = (new UploadValidator($_POST, $files))->getError('file');
        if ($uploadError !== null) {
            return $this->responseFactory->makeErrorBadRequest(
                $this->error('QUESTION_IMPORT_UPLOAD_ERROR', $uploadError)
            );
        }
        $fileError = (int) ($files['file']['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($fileError !== UPLOAD_ERR_OK) {
            return $this->responseFactory->makeErrorBadRequest(
                $this->error(
                    'QUESTION_IMPORT_UPLOAD_ERROR',
                    $fileError === UPLOAD_ERR_NO_FILE
                        ? gT('No file was uploaded.')
                        : gT('An error occurred uploading your file.')
                )
            );
        }

        if (
            !$groupId
            || !$this->questionGroup->exists('gid = :gid AND sid = :sid', [':gid' => $groupId, ':sid' => $surveyId])
        ) {
            return $this->responseFactory->makeErrorBadRequest(
                $this->error(
                    'QUESTION_IMPORT_INVALID_GROUP',
                    gT('No (valid) group ID has been provided. Cannot import question.')
                )
            );
        }

        $uploadedFile = $files['file'];
        $extension = strtolower((string) pathinfo((string) $uploadedFile['name'], PATHINFO_EXTENSION));
        if ($extension !== 'lsq') {
            return $this->responseFactory->makeErrorBadRequest(
                $this->error('QUESTION_IMPORT_INVALID_FILE_TYPE', gT('Unknown file extension'))
            );
        }

        $temporaryPath = \Yii::app()->getConfig('tempdir') . DIRECTORY_SEPARATOR . randomChars(20);
        if (!$this->moveUploadedFile($uploadedFile['tmp_name'], $temporaryPath)) {
            return $this->responseFactory->makeErrorBadRequest(
                $this->error(
                    'QUESTION_IMPORT_MOVE_FAILED',
                    gT(
                        'An error occurred uploading your file.'
                        . ' This may be caused by incorrect permissions for the application /tmp folder.'
                    )
                )
            );
        }

        try {
            $result = $this->importFile($temporaryPath, $surveyId, $groupId, [
                'autorename' => $this->toBoolean($request->getData('autorename', '0')),
                'translinkfields' => $this->toBoolean($request->getData('translinkfields', '1')),
            ]);

            if (isset($result['fatalerror'])) {
                return $this->responseFactory->makeErrorBadRequest(
                    $this->error('QUESTION_IMPORT_FAILED', $this->toPlainText((string) $result['fatalerror']))
                );
            }

            return $this->responseFactory->makeSuccess([
                'newqid' => (int) $result['newqid'],
                'gid' => $groupId,
                'importwarnings' => array_map(
                    fn($warning) => $this->toPlainText((string) $warning),
                    array_values($result['importwarnings'] ?? [])
                ),
            ]);
        } catch (\Throwable $exception) {
            \Yii::log((string) $exception, \CLogger::LEVEL_ERROR, __METHOD__);

            return $this->responseFactory->makeErrorBadRequest(
                $this->error('QUESTION_IMPORT_FAILED', gT('The question could not be imported.'))
            );
        } finally {
            if (is_file($temporaryPath)) {
                unlink($temporaryPath);
            }
        }
    }

    /**
     * Moves the uploaded file to the temporary import path.
     *
     * @param string $source Path of the uploaded file
     * @param string $destination Path to move the file to
     * @return bool Whether the file was moved
     */
    protected function moveUploadedFile(string $source, string $destination): bool
    {
        return @move_uploaded_file($source, $destination);
    }

    /**
     * Imports the question file with the classic import helper. The cached survey details are cleared
     * also when the import fails halfway, as rows may have been saved already.
     *
     * @param string $path Path of the LSQ file
     * @param int $surveyId Id of the target survey
     * @param int $groupId Id of the target group
     * @param array{autorename: bool, translinkfields: bool} $options Whether to rename clashing codes and convert resource links
     * @return array The results of XMLImportQuestion(), with 'fatalerror' set if the import was refused
     */
    protected function importFile(string $path, int $surveyId, int $groupId, array $options): array
    {
        \Yii::app()->loadHelper('admin.import');
        try {
            $result = XMLImportQuestion($path, $surveyId, $groupId, $options);
            fixLanguageConsistency($surveyId);
            return $result;
        } finally {
            $this->surveyDetailService->removeCache($surveyId);
        }
    }

    /**
     * Turns an error message of the classic import, which can be HTML, into plain text.
     *
     * @param string $message The error message
     * @return string The message without tags and entities, on one line
     */
    private function toPlainText(string $message): string
    {
        $text = strip_tags((string) preg_replace('/<(br|\/p|\/li)\b[^>]*>/i', ' ', $message));
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * Reads a posted option as a boolean.
     *
     * @param mixed $value The posted value
     * @return bool Whether the value means "yes"
     */
    private function toBoolean($value): bool
    {
        return in_array($value, [true, 1, '1', 'true', 'on'], true);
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
