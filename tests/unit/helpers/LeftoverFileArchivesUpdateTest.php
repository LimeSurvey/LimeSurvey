<?php

namespace ls\tests;

use LimeSurvey\Helpers\Update\Update_726;

/**
 * DB update 726 deletes the archives of respondents' uploaded files that earlier versions left behind
 *
 * @see https://bugs.limesurvey.org/view.php?id=20990
 */
class LeftoverFileArchivesUpdateTest extends TestBaseClass
{
    /**
     * Only the leftover archives are deleted. Uses a temporary upload folder, so real uploads are not touched.
     *
     * @return void
     */
    public function testDeletesOnlyLeftoverArchives()
    {
        $originalUploadDir = \Yii::app()->getConfig('uploaddir');
        // Special characters in the path must be taken literally
        $testDir = sys_get_temp_dir() . '/ls[prod]-leftoverarchivestest-' . uniqid();
        $filesDir = $testDir . '/upload/surveys/199990/files/';
        $this->assertTrue(mkdir($filesDir, 0777, true));
        $leftovers = ['Files_for_survey_199990.zip', 'Files_for_survey_199990_response_12.zip'];
        $kept = ['fu_abcdefghijklmnopq', 'documents.zip', 'Files_for_survey_199990_copy.zip'];
        foreach (array_merge($leftovers, $kept) as $fileName) {
            file_put_contents($filesDir . $fileName, 'test');
        }

        try {
            \Yii::app()->setConfig('uploaddir', $testDir . '/upload');
            (new Update_726(\Yii::app()->db, ''))->up();

            $remaining = array_values(array_diff(scandir($filesDir), ['.', '..']));
            $this->assertEqualsCanonicalizing($kept, $remaining);
        } finally {
            \Yii::app()->setConfig('uploaddir', $originalUploadDir);
            rmdirr($testDir);
        }
    }
}
