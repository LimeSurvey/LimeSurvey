<?php

namespace LimeSurvey\Helpers\Update;

/**
 * Deletes archives of respondents' uploaded files that earlier versions left in the survey upload folders
 *
 * Earlier versions built the archive in upload/surveys/<sid>/files/ under a predictable name and deleted it
 * only after sending it. A cancelled or failed download left it there, where it can be downloaded without login.
 *
 * An archive that can't be deleted (e.g. because the update runs as another system user) doesn't stop the
 * database update: The superadministrators get a notification listing the archives to delete manually.
 */
class Update_726 extends DatabaseUpdateBase
{
    /**
     * Names of the archives that earlier versions created
     */
    private const LEFTOVER_ARCHIVE_PATTERN = '/^(Files_for_survey_\d+(_response_\d+)?|Responses_for_survey_\d+|Files_for_responses_\d+|LS_Responses_for_\d+)\.zip$/';

    /**
     * Delete the leftover archives in the files folder of every survey, and tell the superadministrators
     * about the archives that could not be deleted.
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
        $undeletedFiles = [];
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
                $undeletedFiles[] = $zipFile;
            }
        }
        if (!empty($undeletedFiles)) {
            $this->notifySuperAdmins($undeletedFiles);
        }
    }

    /**
     * Add a notification that pops up for every superadministrator, listing the archives that could not be
     * deleted. Uses plain queries, because models must not be used while the database is being updated.
     *
     * @param string[] $undeletedFiles Full paths of the archives that could not be deleted
     * @return void
     */
    private function notifySuperAdmins(array $undeletedFiles)
    {
        $superAdminIds = $this->db->createCommand()
            ->selectDistinct('uid')
            ->from('{{permissions}}')
            ->where("entity = 'global' AND permission = 'superadmin' AND read_p = 1")
            ->queryColumn();
        $forcedSuperAdminIds = array_map('intval', (array) \Yii::app()->getConfig('forcedsuperadmin'));
        $userIds = array_unique(array_merge(array_map('intval', $superAdminIds), $forcedSuperAdminIds));
        if (empty($userIds)) {
            return;
        }
        $existingUserIds = $this->db->createCommand()
            ->select('uid')
            ->from('{{users}}')
            ->where(['in', 'uid', $userIds])
            ->queryColumn();

        $fileList = '<ul>';
        foreach ($undeletedFiles as $undeletedFile) {
            $fileList .= '<li>' . htmlspecialchars($undeletedFile) . '</li>';
        }
        $fileList .= '</ul>';
        $title = gT("Archives of uploaded files could not be deleted");
        $message = sprintf(
            gT("The database update could not delete these archives of respondents' uploaded files. Anyone who knows their address may be able to download them. Please delete them manually: %s"),
            $fileList
        );
        foreach ($existingUserIds as $userId) {
            $this->db->createCommand()->insert('{{notifications}}', [
                'entity' => 'user',
                'entity_id' => (int) $userId,
                'title' => $title,
                'message' => $message,
                'status' => 'new',
                'importance' => \Notification::HIGH_IMPORTANCE,
                'display_class' => 'danger',
                'created' => date('Y-m-d H:i:s'),
            ]);
        }
    }
}
