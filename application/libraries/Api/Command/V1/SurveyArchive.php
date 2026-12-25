<?php

namespace LimeSurvey\Api\Command\V1;

use CHttpSession;
use Survey;
use Token;
use LimeSurvey\Api\Command\{
    CommandInterface,
    Request\Request,
    Response\Response,
    Response\ResponseFactory,
    ResponseData\ResponseDataError
};
use LimeSurvey\Api\Command\Mixin\Auth\AuthPermissionTrait;

class SurveyArchive implements CommandInterface
{
    use AuthPermissionTrait;

    protected CHttpSession $session;

    protected ResponseFactory $responseFactory;

    protected Survey $survey;

    /**
     * Constructor
     * @param \CHttpSession $session
     * @param \LimeSurvey\Api\Command\Response\ResponseFactory $responseFactory
     * @param \Survey $survey
     */
    public function __construct(
        CHttpSession $session,
        ResponseFactory $responseFactory,
        Survey $survey
    ) {
        $this->session = $session;
        $this->responseFactory = $responseFactory;
        $this->survey = $survey;
    }

    /**
     * Processes data and returns aggregate summary of the archives
     * @param \Survey $survey
     * @param array $rawData
     * @return array
     */
    protected function processData(Survey $survey, array $rawData): array
    {
        $hasTokens = false;
        try {
            $hasTokens = ($survey->isActive && (Token::model($survey->sid)->find('1=1') !== null));
        } catch (\Exception $ex) {
            //Tokens table exists, proceed
        }
        $data = [];
        for ($index = 0; $index < count($rawData); $index++) {
            $newData = ['newformat' => false];
            $split = explode(",", $rawData[$index]['tables']);
            $types = [];
            foreach ($split as $tbl) {
                $tbl = $this->withoutTablePrefix($tbl);
                if (strpos($tbl, 'questions') !== false) {
                    $types[] = 'questions';
                    $newData['newformat'] = true;
                } elseif (strpos($tbl, 'timings') !== false) {
                    $types[] = 'timings';
                } elseif (strpos($tbl, 'tokens') !== false) {
                    $types[] = 'tokens';
                } elseif (strpos($tbl, 'survey') !== false) {
                    $types[] = 'survey';
                }
            }
            $newData['types'] = $types;
            $newData['count'] = $rawData[$index]['cnt'];
            $newData['timestamp'] = $rawData[$index]['timestamp'];
            $newData['hastokens'] = $hasTokens;
            $data[] = $newData;
        }
        if ($survey->isActive) {
            $data[] = [
                'timestamp' => 0,
                'count' => 0,
                'types' => [],
                'hastokens' => $hasTokens
            ];
        }
        return $data;
    }

    /**
     * Removes the table prefix from an archived table's name: The prefix is
     * chosen freely and may contain a word the archive types are told by,
     * e.g. "questions".
     *
     * @param string $tableName The table name, with the prefix.
     * @return string The table name without the prefix.
     */
    private function withoutTablePrefix(string $tableName): string
    {
        $prefix = (string) \Yii::app()->db->tablePrefix;
        if ($prefix !== '' && strpos($tableName, $prefix) === 0) {
            return substr($tableName, strlen($prefix));
        }
        return $tableName;
    }

    /**
     * Processes the request
     * @param \LimeSurvey\Api\Command\Request\Request $request
     * @psalm-suppress PossiblyInvalidCast
     */
    public function run(Request $request)
    {
        $surveyId = (int)$request->getData('_id');
        if (!$surveyId) {
            $surveyId = intval($_GET['id']);
        }
        if ($response = $this->ensurePermissions($surveyId)) {
            return $response;
        }
        $survey = $this->survey->findByPk($surveyId);
        if (!$survey) {
            return $this->responseFactory->makeErrorNotFound(
                (new ResponseDataError(
                    'SURVEY_NOT_FOUND',
                    'Survey not found'
                )
                )->toArray()
            );
        }
        require_once "application/helpers/admin/import_helper.php";
        $result = getTableArchivesAndTimestamps($surveyId);
        return $this->responseFactory->makeSuccess($this->processData($survey, $result));
    }

    /**
     * Checks that the user may see the survey's archives: With read permission on
     * the survey content, or with the activation permission, which needs the
     * archives to offer restoring the archived responses.
     *
     * This runs before the survey lookup on purpose: An unknown survey id
     * gives a 403 as well, so users cannot probe which survey ids exist.
     *
     * @param int $surveyId The id of the survey.
     * @return Response|false Forbidden response, or false if access is allowed
     */
    private function ensurePermissions($surveyId)
    {
        if (
            !$this->hasSurveyPermission($surveyId, 'surveycontent', 'read')
            && !$this->hasSurveyPermission($surveyId, 'surveyactivation', 'update')
        ) {
            return $this->responseFactory
                ->makeErrorForbidden();
        }

        return false;
    }
}
