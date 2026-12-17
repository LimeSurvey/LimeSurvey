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
        $archives = glob(\Yii::app()->getConfig('uploaddir') . '/surveys/*/files/Files_for_survey_*.zip') ?: [];
        foreach ($archives as $archive) {
            if (!preg_match('/^Files_for_survey_\d+(_response_\d+)?\.zip$/', basename($archive))) {
                continue;
            }
            if (!@unlink($archive)) {
                \Yii::log("Could not delete the leftover archive $archive", \CLogger::LEVEL_ERROR, 'application.db.update');
            }
        }
    }
}
