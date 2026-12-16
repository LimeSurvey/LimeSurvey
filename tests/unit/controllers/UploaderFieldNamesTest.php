<?php

namespace ls\tests;

use CHttpException;
use LimeSurvey\Models\Services\SurveySessionState;
use UploaderController;
use Question;
use Survey;
use ReflectionMethod;

/**
 * Regression test for the file-upload authorization fix (issue #20954).
 *
 * UploaderController::getUploadFieldNames() returns the response fields whose
 * stored value is trusted to establish ownership of a saved "fu_" file. The
 * companion "_Cfilecount" field shares the file upload question type but only
 * holds a file count, and its value is written to the response unfiltered.
 * It must therefore be excluded from the ownership field list: otherwise a
 * participant could post a forged file list to the count field and claim,
 * download or delete another respondent's uploaded file.
 *
 * @group fileupload
 */
class UploaderFieldNamesTest extends TestBaseClass
{
    /**
     * Import a survey that has a single file upload question (Q00).
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_561859.lss');
    }

    /**
     * The count field shares the upload type, so it is in the field map with
     * that type, but it must not appear in the ownership field list.
     *
     * @testdox getUploadFieldNames keeps the upload answer field but drops _Cfilecount
     */
    public function testCountFieldIsExcludedFromOwnershipFields()
    {
        $survey = Survey::model()->findByPk(self::$surveyId);
        $language = $survey->language;

        // Build the same field map the controller uses.
        $fieldMap = createFieldMap($survey, 'short', false, false, $language);

        // Collect every field that carries the file upload question type.
        $uploadTypedFields = [];
        $countFieldName = null;
        foreach ($fieldMap as $fieldName => $fieldInfo) {
            if (isset($fieldInfo['type']) && $fieldInfo['type'] === Question::QT_VERTICAL_FILE_UPLOAD) {
                $uploadTypedFields[] = $fieldName;
                if (($fieldInfo['aid'] ?? '') === 'filecount') {
                    $countFieldName = $fieldName;
                }
            }
        }

        // The field map must contain both the answer field and the count field,
        // otherwise this test would silently stop guarding against the bypass.
        $this->assertNotNull($countFieldName, 'Field map has no _Cfilecount field to guard against');
        $this->assertGreaterThan(1, count($uploadTypedFields), 'Expected an answer field and a count field');

        // Invoke the private static method under test (reflection can call a
        // non-public method directly since PHP 8.1, no setAccessible() needed).
        $method = new ReflectionMethod(UploaderController::class, 'getUploadFieldNames');
        $ownershipFields = $method->invoke(null, $survey, $language);

        $this->assertNotEmpty($ownershipFields, 'The real upload answer field must be trusted');

        // The count field must NOT be trusted for ownership.
        $this->assertNotContains(
            $countFieldName,
            $ownershipFields,
            'The _Cfilecount field must not establish file ownership'
        );

        // No trusted field may be a count field, by name or by aid.
        foreach ($ownershipFields as $fieldName) {
            $this->assertStringEndsNotWith('_Cfilecount', $fieldName);
            $this->assertNotSame('filecount', $fieldMap[$fieldName]['aid'] ?? '');
        }

        // Every upload-typed field other than the count field is still trusted.
        $expected = array_values(array_diff($uploadTypedFields, [$countFieldName]));
        $this->assertSame($expected, array_values($ownershipFields));
    }

    /**
     * @testdox resolveOwnedUploadDir gives the temp or files directory, or refuses a foreign or unknown file
     */
    public function testResolveOwnedUploadDir()
    {
        $survey = Survey::model()->findByPk(self::$surveyId);
        $sessionState = new SurveySessionState(self::$surveyId);
        $sessionState->setFieldValue('Q1', '[{"filename":"fu_own"}]');
        $method = new ReflectionMethod(UploaderController::class, 'resolveOwnedUploadDir');

        // A pending upload is looked up in the temp directory
        $this->assertSame(
            '/tmpdir/upload/',
            $method->invoke(null, 'futmp_abc_txt', $sessionState, '/tmpdir', '/uploaddir', $survey, ['Q1'])
        );
        // A saved file of this response is looked up in the survey's files directory
        $this->assertSame(
            '/uploaddir/surveys/' . self::$surveyId . '/files/',
            $method->invoke(null, 'fu_own', $sessionState, '/tmpdir', '/uploaddir', $survey, ['Q1'])
        );
        // A file a plugin stored under a fu_ name during an upload of this session is accepted
        $sessionState->addSessionUpload('fu_plugin');
        $this->assertSame(
            '/uploaddir/surveys/' . self::$surveyId . '/files/',
            $method->invoke(null, 'fu_plugin', $sessionState, '/tmpdir', '/uploaddir', $survey, ['Q1'])
        );
        // A saved file of another response is refused
        $this->assertHttpException(403, function () use ($method, $sessionState, $survey) {
            $method->invoke(null, 'fu_foreign', $sessionState, '/tmpdir', '/uploaddir', $survey, ['Q1']);
        });
        // Any other file name is a bad request
        $this->assertHttpException(400, function () use ($method, $sessionState, $survey) {
            $method->invoke(null, 'other', $sessionState, '/tmpdir', '/uploaddir', $survey, ['Q1']);
        });
    }

    /**
     * @testdox A deleted saved file is removed from the answer, a failed delete keeps it
     */
    public function testDeleteUploadFileKeepsAnswerWhenDeleteFails()
    {
        $fileDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ls_upload_delete_' . bin2hex(random_bytes(6)) . DIRECTORY_SEPARATOR;
        mkdir($fileDir);
        file_put_contents($fileDir . 'fu_present', 'content');
        $sessionState = new SurveySessionState(self::$surveyId);
        $sessionState->setFieldValue('Q1', '[{"filename":"fu_present"},{"filename":"fu_missing"}]');
        $sessionState->addSessionUpload('fu_present');
        $sessionState->addSessionUpload('fu_missing');
        $method = new ReflectionMethod(UploaderController::class, 'deleteUploadFile');

        try {
            // The file is gone from disk, from the answer and from the uploads of this session
            $this->assertTrue($method->invoke(null, $fileDir, 'fu_present', $sessionState, ['Q1']));
            $this->assertFileDoesNotExist($fileDir . 'fu_present');
            $this->assertSame([['filename' => 'fu_missing']], json_decode($sessionState->getFieldValue('Q1'), true));
            $this->assertFalse($sessionState->isSessionUpload('fu_present'));

            // The delete fails (here: no such file), so the file stays in the answer and can be retried
            $this->assertFalse($method->invoke(null, $fileDir, 'fu_missing', $sessionState, ['Q1']));
            $this->assertSame([['filename' => 'fu_missing']], json_decode($sessionState->getFieldValue('Q1'), true));
            $this->assertTrue($sessionState->isSessionUpload('fu_missing'));
        } finally {
            @unlink($fileDir . 'fu_present');
            rmdir($fileDir);
        }
    }

    /**
     * Asserts that the callback throws a CHttpException with the given status code.
     *
     * @param int $statusCode the expected HTTP status code
     * @param callable $callback the code to run
     * @return void
     */
    private function assertHttpException(int $statusCode, callable $callback): void
    {
        try {
            $callback();
        } catch (CHttpException $exception) {
            $this->assertSame($statusCode, $exception->statusCode);
            return;
        }
        $this->fail("Expected a CHttpException with status code $statusCode");
    }
}
