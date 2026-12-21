<?php

namespace LimeSurvey\Helpers\Update;

/**
 * Deletes archives of respondents' uploaded files that earlier versions left in the public survey upload folders
 */
class Update_726 extends DatabaseUpdateBase
{
    /**
     * Delete the leftover archives. An archive that can't be deleted is logged and doesn't stop the update.
     *
     * @return void
     */
    #[\Override]
    public function up()
    {
        $surveysDir = \Yii::app()->getConfig('uploaddir') . '/surveys';
        foreach (@scandir($surveysDir) ?: [] as $surveyId) {
            if (!ctype_digit($surveyId)) {
                continue;
            }
            $filesDir = "$surveysDir/$surveyId/files";
            foreach (@scandir($filesDir) ?: [] as $fileName) {
                if (!preg_match('/^Files_for_survey_\d+(_response_\d+)?\.zip$/', $fileName)) {
                    continue;
                }
                if (!@unlink("$filesDir/$fileName")) {
                    \Yii::log("Could not delete the leftover archive $filesDir/$fileName", \CLogger::LEVEL_ERROR, 'application.db.update');
                }
            }
        }
    }
}
