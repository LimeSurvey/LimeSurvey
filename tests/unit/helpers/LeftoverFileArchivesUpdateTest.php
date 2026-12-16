<?php

namespace ls\tests;

use LimeSurvey\Helpers\Update\Update_726;

/**
 * DB update 726 deletes the archives of respondents' uploaded files that earlier versions left in the
 * upload folder of a survey
 *
 * @see https://bugs.limesurvey.org/view.php?id=20990
 */
class LeftoverFileArchivesUpdateTest extends TestBaseClass
{
    /** @var string The upload folder of a survey that does not exist */
    private static $surveyDir;

    /**
     * Sets the upload folder used by the tests
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$surveyDir = \Yii::app()->getConfig('uploaddir') . DIRECTORY_SEPARATOR . 'surveys' . DIRECTORY_SEPARATOR . '199990';
    }

    /**
     * Removes the upload folder of the test survey
     *
     * @return void
     */
    protected function tearDown(): void
    {
        if (is_dir(self::$surveyDir)) {
            rmdirr(self::$surveyDir);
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
        $filesDir = self::$surveyDir . DIRECTORY_SEPARATOR . 'files';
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
