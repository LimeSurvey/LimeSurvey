<?php

namespace ls\tests;

use LimeSurvey\Models\Services\SurveySessionState;

/**
 * Tests that the file count of a file upload question follows the files kept on
 * submit, not the posted count (issue #20954): the min/max number of files checks
 * use the count, so a dropped file must not still be counted.
 *
 * @group fileupload
 */
class FileUploadCountTest extends TestBaseClass
{
    /**
     * Import and activate the survey with a single file upload question (Q00).
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $_POST = [];
        $_SESSION = [];
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_561859.lss');
        self::$testHelper->activateSurvey(self::$surveyId);
    }

    /**
     * Starts the survey, shows the group of the upload question and submits the posted answer.
     *
     * @param string $postedAnswer the posted JSON file list
     * @param string $postedCount the posted file count
     * @param string|null $savedAnswer the answer already stored in the session, if any
     * @param string[] $sessionUploads the file names returned by successful uploads in the session
     * @return array the answer and count values that would be saved
     */
    private function submitUploadAnswer(string $postedAnswer, string $postedCount, ?string $savedAnswer = null, array $sessionUploads = []): array
    {
        list($question, $group, $sgqa) = self::$testHelper->getSgqa('Q00', self::$surveyId);
        $_POST = [];

        \Yii::app()->setConfig('surveyID', self::$surveyId);
        \Yii::app()->setController(new DummyController('dummyid'));
        \buildsurveysession(self::$surveyId);
        \LimeExpressionManager::StartSurvey(
            self::$surveyId,
            'group',
            self::$testHelper->getSurveyOptions(self::$surveyId),
            false,
            0
        );
        $sessionState = new SurveySessionState(self::$surveyId);
        if ($savedAnswer !== null) {
            $sessionState->setFieldValue($sgqa, $savedAnswer);
        }
        foreach ($sessionUploads as $filename) {
            $sessionState->addSessionUpload($filename);
        }

        $_POST['relevance' . $question->qid] = 1;
        $_POST['relevanceG0'] = 1;
        $_POST['lastgroup'] = 'Q' . $group->gid;
        $_POST['movenext'] = 'movenext';
        $_POST['thisstep'] = 1;
        $_POST['sid'] = self::$surveyId;
        $_POST[$sgqa] = $postedAnswer;
        $_POST[$sgqa . '_Cfilecount'] = $postedCount;
        $_SESSION['responses_' . self::$surveyId]['maxstep'] = 2;
        $_SESSION['responses_' . self::$surveyId]['step'] = 1;

        \LimeExpressionManager::NavigateForwards();
        $result = \LimeExpressionManager::ProcessCurrentResponses();

        return [
            'answer' => $result[$sgqa]['value'],
            'count' => $result[$sgqa . '_Cfilecount']['value'],
        ];
    }

    /**
     * @testdox A dropped foreign file is not counted
     */
    public function testDroppedFileIsNotCounted()
    {
        $result = $this->submitUploadAnswer('[{"name":"a.txt","filename":"fu_foreign","size":1}]', '1');

        $this->assertSame('', $result['answer']);
        $this->assertSame(0, $result['count']);
    }

    /**
     * @testdox Only the kept saved files are counted
     */
    public function testOnlyKeptFilesAreCounted()
    {
        $result = $this->submitUploadAnswer(
            '[{"name":"a.txt","filename":"fu_own","size":1},{"name":"b.txt","filename":"fu_foreign","size":1}]',
            '2',
            '[{"name":"a.txt","filename":"fu_own","size":1}]'
        );

        $this->assertSame(['fu_own'], array_column(json_decode($result['answer'], true), 'filename'));
        $this->assertSame(1, $result['count']);
    }

    /**
     * @testdox A file a plugin stored itself during an upload of this session is kept and counted
     */
    public function testPluginStoredUploadIsKeptAndCounted()
    {
        $result = $this->submitUploadAnswer(
            '[{"name":"a.txt","filename":"fu_plugin","size":1},{"name":"b.txt","filename":"fu_foreign","size":1}]',
            '2',
            null,
            ['fu_plugin']
        );

        $this->assertSame(['fu_plugin'], array_column(json_decode($result['answer'], true), 'filename'));
        $this->assertSame(1, $result['count']);
    }

    /**
     * @testdox Removing all files sets the count to 0
     */
    public function testNoFilesCountsZero()
    {
        $result = $this->submitUploadAnswer('', '3');

        $this->assertSame('', $result['answer']);
        $this->assertSame(0, $result['count']);
    }
}
