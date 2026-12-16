<?php

namespace ls\tests;

use LimeSurvey\Helpers\Update\Update_726;

/**
 * DB update 726 deletes the archives of respondents' uploaded files that earlier versions left in the
 * upload folder of a survey
 *
 * The tests use a temporary upload folder, so the uploads of the installation that runs them are not touched.
 *
 * @see https://bugs.limesurvey.org/view.php?id=20990
 */
class LeftoverFileArchivesUpdateTest extends TestBaseClass
{
    /** @var string The upload folder configured before the test */
    private $originalUploadDir;

    /** @var string The temporary upload folder used by the test */
    private $tempUploadDir;

    /** @var string The upload folder of the test survey, inside the temporary upload folder */
    private $surveyDir;

    /**
     * Points the upload folder to a new temporary folder
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->originalUploadDir = \Yii::app()->getConfig('uploaddir');
        $this->tempUploadDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ls-leftoverarchivestest-' . uniqid();
        $this->surveyDir = $this->tempUploadDir . DIRECTORY_SEPARATOR . 'surveys' . DIRECTORY_SEPARATOR . '199990';
        \Yii::app()->setConfig('uploaddir', $this->tempUploadDir);
    }

    /**
     * Restores the original upload folder and removes the temporary one
     *
     * @return void
     */
    protected function tearDown(): void
    {
        \Yii::app()->setConfig('uploaddir', $this->originalUploadDir);
        if (is_dir($this->tempUploadDir)) {
            rmdirr($this->tempUploadDir);
        }
        parent::tearDown();
    }

    /**
     * The update deletes the archives created by earlier versions and keeps all other files
     *
     * @return void
     */
    public function testDeletesOnlyLeftoverArchives()
    {
        $filesDir = $this->surveyDir . DIRECTORY_SEPARATOR . 'files';
        $this->assertTrue(mkdir($filesDir, 0777, true));
        $leftovers = [
            'Files_for_survey_199990.zip',
            'Files_for_survey_199990_response_12.zip',
            'Responses_for_survey_199990.zip',
            'Files_for_responses_12.zip',
            'LS_Responses_for_12.zip',
        ];
        $kept = [
            'fu_abcdefghijklmnopq',
            'documents.zip',
            'Files_for_survey_199990.zip.txt',
            'Files_for_survey_199990_copy.zip',
        ];
        foreach (array_merge($leftovers, $kept) as $fileName) {
            file_put_contents($filesDir . DIRECTORY_SEPARATOR . $fileName, 'test');
        }

        (new Update_726(\Yii::app()->db, ''))->up();

        foreach ($leftovers as $fileName) {
            $this->assertFileDoesNotExist($filesDir . DIRECTORY_SEPARATOR . $fileName);
        }
        foreach ($kept as $fileName) {
            $this->assertFileExists($filesDir . DIRECTORY_SEPARATOR . $fileName);
        }
    }
}
