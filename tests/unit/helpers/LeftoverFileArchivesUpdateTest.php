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

    /** @var int The highest notification ID before the test */
    private $lastNotificationId;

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
        $this->lastNotificationId = $this->getLastNotificationId();
    }

    /**
     * Restores the original upload folder, removes the temporary one and deletes the notifications the test created
     *
     * @return void
     */
    protected function tearDown(): void
    {
        \Yii::app()->setConfig('uploaddir', $this->originalUploadDir);
        $filesDir = $this->surveyDir . DIRECTORY_SEPARATOR . 'files';
        if (is_dir($filesDir)) {
            chmod($filesDir, 0777);
        }
        if (is_dir($this->tempUploadDir)) {
            rmdirr($this->tempUploadDir);
        }
        \Yii::app()->db->createCommand()->delete('{{notifications}}', 'id > :id', [':id' => $this->lastNotificationId]);
        parent::tearDown();
    }

    /**
     * Returns the highest notification ID
     *
     * @return int The highest ID in the notifications table, 0 if it is empty
     */
    private function getLastNotificationId(): int
    {
        return (int) \Yii::app()->db->createCommand()->select('MAX(id)')->from('{{notifications}}')->queryScalar();
    }

    /**
     * Returns the notifications created since the test started
     *
     * @return array<int, array<string, mixed>> The new rows of the notifications table
     */
    private function getNewNotifications(): array
    {
        return \Yii::app()->db->createCommand()
            ->select('entity, entity_id, title, message, importance')
            ->from('{{notifications}}')
            ->where('id > :id', [':id' => $this->lastNotificationId])
            ->queryAll();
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
        $this->assertSame([], $this->getNewNotifications());
    }

    /**
     * An archive that can't be deleted doesn't stop the update: The superadministrators get a notification
     * listing it
     *
     * @return void
     */
    public function testNotifiesSuperAdminsAboutUndeletedArchives()
    {
        $filesDir = $this->surveyDir . DIRECTORY_SEPARATOR . 'files';
        $this->assertTrue(mkdir($filesDir, 0777, true));
        $archive = $filesDir . DIRECTORY_SEPARATOR . 'Files_for_survey_199990.zip';
        file_put_contents($archive, 'test');
        // Files in a read-only folder can't be deleted
        chmod($filesDir, 0555);
        $this->assertFalse(is_writable($filesDir), 'The test must not run as root');

        (new Update_726(\Yii::app()->db, ''))->up();

        $this->assertFileExists($archive);
        $notifications = $this->getNewNotifications();
        $this->assertNotEmpty($notifications);
        $notifiedUserIds = array_map('intval', array_column($notifications, 'entity_id'));
        // The default administrator is a forced superadministrator
        $this->assertContains(1, $notifiedUserIds);
        $this->assertSame(count($notifiedUserIds), count(array_unique($notifiedUserIds)));
        foreach ($notifications as $notification) {
            $this->assertSame('user', $notification['entity']);
            $this->assertSame(\Notification::HIGH_IMPORTANCE, (int) $notification['importance']);
            $this->assertStringContainsString(htmlspecialchars($archive), $notification['message']);
        }
    }
}
