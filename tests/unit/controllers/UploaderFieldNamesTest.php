<?php

namespace ls\tests;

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
}
