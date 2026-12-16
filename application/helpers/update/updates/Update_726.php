<?php

namespace LimeSurvey\Helpers\Update;

/**
 * Deletes archives of respondents' uploaded files that earlier versions left in the survey upload folders
 *
 * Earlier versions built the archive in upload/surveys/<sid>/files/ under a predictable name and deleted it
 * only after sending it. A cancelled or failed download left it there, where it can be downloaded without login.
 */
class Update_726 extends DatabaseUpdateBase
{
    /**
     * Names of the archives that earlier versions created
     */
    private const LEFTOVER_ARCHIVE_PATTERN = '/^(Files_for_survey_\d+(_response_\d+)?|Responses_for_survey_\d+|Files_for_responses_\d+|LS_Responses_for_\d+)\.zip$/';

    /**
     * Delete the leftover archives in the files folder of every survey.
     *
     * @return void
     */
    #[\Override]
    public function up()
    {
        $surveysDir = \Yii::app()->getConfig('uploaddir') . DIRECTORY_SEPARATOR . 'surveys';
        $zipFiles = glob(
            $surveysDir . DIRECTORY_SEPARATOR . '*' . DIRECTORY_SEPARATOR . 'files' . DIRECTORY_SEPARATOR . '*.zip',
            GLOB_NOSORT
        );
        if (empty($zipFiles)) {
            return;
        }
        foreach ($zipFiles as $zipFile) {
            if (!preg_match(self::LEFTOVER_ARCHIVE_PATTERN, basename($zipFile)) || !is_file($zipFile)) {
                continue;
            }
            if (!@unlink($zipFile)) {
                \Yii::log(
                    sprintf("Could not delete the leftover archive of uploaded files %s", $zipFile),
                    \CLogger::LEVEL_ERROR,
                    'application.db.update'
                );
            }
        }
    }
}
