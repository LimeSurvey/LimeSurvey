<?php

namespace ls\tests;

use LimeSurvey\DI;
use LimeSurvey\Models\Services\SurveyResponseService;

/**
 * Tests for the AuditLog core plugin.
 */
class AuditLogTest extends TestBaseClass
{
    /** @var \AuditLog */
    private static $plugin;

    /** @var bool Whether AuditLog was already active before this test class ran */
    private static $wasActive;

    /** @var mixed The web user id before this test class ran */
    private static $previousUserId;

    /**
     * Activate and load AuditLog, create its log table and act as the superadmin.
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        $pluginRecord = \Plugin::model()->findByAttributes(['name' => 'AuditLog']);
        self::$wasActive = $pluginRecord && $pluginRecord->active == 1;
        $pluginRecord = self::installAndActivatePlugin('AuditLog');
        self::$plugin = App()->getPluginManager()->loadPlugin('AuditLog', $pluginRecord->id);
        // Creates the log table if it does not exist yet
        self::dispatchPluginEvent('AuditLog', 'beforeActivate', []);

        \Yii::app()->session['loginID'] = 1;
        self::$previousUserId = \Yii::app()->user->getId();
        \Yii::app()->user->setId(1);
    }

    /**
     * Leave AuditLog and the web user as they were found, so they do not affect other test classes.
     */
    public static function tearDownAfterClass(): void
    {
        \Yii::app()->user->setId(self::$previousUserId);
        if (!self::$wasActive) {
            // Every handler is subscribed under its own method name
            foreach (get_class_methods(self::$plugin) as $method) {
                App()->getPluginManager()->unsubscribe(self::$plugin, $method);
            }
            self::deActivatePlugin('AuditLog');
        }
        parent::tearDownAfterClass();
    }

    /**
     * Restore the default of the global setting a test may have switched off.
     */
    protected function tearDown(): void
    {
        self::$plugin->saveSettings(['AuditLog_Log_SurveyDelete' => '1']);
        parent::tearDown();
    }

    /**
     * A deleted survey leaves one entry saying who deleted which survey,
     * with its titles in all languages so it can still be identified.
     */
    public function testSurveyDeletionIsLoggedWithSurveyIdAndTitles()
    {
        $surveyId = $this->importTestSurvey();
        $this->setSurveyTitles($surveyId, ['en' => 'Audit log test (en)', 'es' => 'Audit log test (es)']);
        $lastLogId = $this->getLastLogId();

        $this->deleteSurvey($surveyId);

        $rows = $this->getLogRowsAfter($lastLogId);
        $this->assertCount(1, $rows);
        $this->assertSame('survey', $rows[0]['entity']);
        $this->assertSame((string) $surveyId, $rows[0]['entityid']);
        $this->assertSame('delete', $rows[0]['action']);
        $this->assertSame('1', $rows[0]['uid']);
        $oldValues = json_decode($rows[0]['oldvalues'], true);
        $this->assertEquals($surveyId, $oldValues['sid']);
        $this->assertEquals(['en' => 'Audit log test (en)', 'es' => 'Audit log test (es)'], $oldValues['titles']);
    }

    /**
     * The bounce account password is a credential: the entry only shows that one was set, masked.
     */
    public function testSurveyDeletionLogMasksBounceAccountPassword()
    {
        $surveyId = $this->importTestSurvey();
        $encryptedPassword = $this->setBounceAccountPassword($surveyId, 'bounce-secret-123');
        $lastLogId = $this->getLastLogId();

        $this->deleteSurvey($surveyId);

        $rows = $this->getLogRowsAfter($lastLogId);
        $this->assertCount(1, $rows);
        $this->assertSame('*MASKED*PASSWORD*', json_decode($rows[0]['oldvalues'], true)['bounceaccountpass']);
        $this->assertStringNotContainsString($encryptedPassword, $rows[0]['oldvalues']);
    }

    /**
     * The global "Survey deleted" setting switches the entry off.
     */
    public function testSurveyDeletionIsNotLoggedWhenGlobalSettingIsOff()
    {
        self::$plugin->saveSettings(['AuditLog_Log_SurveyDelete' => '0']);
        $surveyId = $this->importTestSurvey();
        $lastLogId = $this->getLastLogId();

        $this->deleteSurvey($surveyId);

        $this->assertSame([], $this->getLogRowsAfter($lastLogId));
    }

    /**
     * A failing audit entry must not block the deletion (e.g. bulk delete or RemoteControl):
     * the survey is deleted and the error is written to the plugin log.
     */
    public function testSurveyIsDeletedAndErrorLoggedWhenAuditEntryCannotBeWritten()
    {
        $surveyId = $this->importTestSurvey();
        $db = \Yii::app()->db;
        // Load the log table schema first, so the write fails on insert like on a database failure.
        // Loading it while the table is missing would keep a broken model cached for the rest of the run.
        \PluginDynamic::model($db->tablePrefix . 'auditlog_log');
        // Empty the in-memory log, so only messages logged during this deletion are read below
        \Yii::getLogger()->flush();
        $db->createCommand()->renameTable('{{auditlog_log}}', '{{auditlog_log_unavailable}}');
        try {
            $this->deleteSurvey($surveyId);
        } finally {
            $db->createCommand()->renameTable('{{auditlog_log_unavailable}}', '{{auditlog_log}}');
        }

        $errors = \Yii::getLogger()->getLogs(\CLogger::LEVEL_ERROR, 'plugin.auditlog');
        $this->assertCount(1, $errors);
        $this->assertStringContainsString((string) $surveyId, $errors[0][0]);
    }

    /**
     * Invalid UTF-8 (e.g. from legacy data) must not turn the entry into an empty one:
     * the invalid bytes are replaced and the rest of the survey data is kept.
     */
    public function testSurveyDeletionLogReplacesInvalidUtf8()
    {
        $surveyId = $this->importTestSurvey();
        $survey = \Survey::model()->findByPk($surveyId);
        // "\xB1" on its own is not valid UTF-8
        $survey->admin = "Survey admin \xB1";
        $lastLogId = $this->getLastLogId();

        $this->assertTrue($survey->delete(), 'Survey could not be deleted');
        self::$testSurvey = null;

        $rows = $this->getLogRowsAfter($lastLogId);
        $this->assertCount(1, $rows);
        $oldValues = json_decode($rows[0]['oldvalues'], true);
        $this->assertIsArray($oldValues, 'The entry has no survey data');
        $this->assertEquals($surveyId, $oldValues['sid']);
        $this->assertSame("Survey admin \u{FFFD}", $oldValues['admin']);
    }

    /**
     * A changed bounce account password is logged as changed in the "Settings changed" entry, masked.
     */
    public function testSurveySettingsChangeLogMasksChangedBounceAccountPassword()
    {
        $surveyId = $this->importTestSurvey();
        $oldEncryptedPassword = $this->setBounceAccountPassword($surveyId, 'old-bounce-secret-123');
        $survey = \Survey::model()->findByPk($surveyId);
        $newEncryptedPassword = \LSActiveRecord::encryptSingle('new-bounce-secret-456');
        $survey->bounceaccountpass = $newEncryptedPassword;
        $survey->admin = 'New survey admin';
        $lastLogId = $this->getLastLogId();

        // Same event the survey general settings service dispatches before saving the survey
        self::dispatchPluginEvent('AuditLog', 'beforeSurveySettingsSave', ['modifiedSurvey' => $survey]);

        $rows = $this->getLogRowsAfter($lastLogId);
        $this->assertCount(1, $rows);
        $this->assertSame('update', $rows[0]['action']);
        $this->assertSame('admin,bounceaccountpass', $rows[0]['fields']);
        $this->assertSame('*MASKED*OLD*PASSWORD*', json_decode($rows[0]['oldvalues'], true)['bounceaccountpass']);
        $this->assertSame('*MASKED*NEW*PASSWORD*', json_decode($rows[0]['newvalues'], true)['bounceaccountpass']);
        $this->assertStringNotContainsString($oldEncryptedPassword, $rows[0]['oldvalues'] . $rows[0]['newvalues']);
        $this->assertStringNotContainsString($newEncryptedPassword, $rows[0]['oldvalues'] . $rows[0]['newvalues']);

        // The changes above were never saved
        \Survey::model()->resetCache();
        $this->deleteSurvey($surveyId);
    }

    /**
     * An unchanged bounce account password does not show up in the "Settings changed" entry.
     */
    public function testSurveySettingsChangeLogLeavesOutUnchangedBounceAccountPassword()
    {
        $surveyId = $this->importTestSurvey();
        $this->setBounceAccountPassword($surveyId, 'bounce-secret-123');
        $survey = \Survey::model()->findByPk($surveyId);
        $survey->admin = 'New survey admin';
        $lastLogId = $this->getLastLogId();

        self::dispatchPluginEvent('AuditLog', 'beforeSurveySettingsSave', ['modifiedSurvey' => $survey]);

        $rows = $this->getLogRowsAfter($lastLogId);
        $this->assertCount(1, $rows);
        $this->assertSame('admin', $rows[0]['fields']);

        \Survey::model()->resetCache();
        $this->deleteSurvey($surveyId);
    }

    /**
     * A response deleted in the new survey editor is logged like one deleted in the classic response list.
     *
     * @return void
     */
    public function testResponseDeletionInNewEditorIsLogged()
    {
        [$surveyId, $responseId] = $this->importSurveyWithResponse('Great support');
        $lastLogId = $this->getLastLogId();

        DI::getContainer()->get(SurveyResponseService::class)->delete($surveyId, [$responseId]);

        $this->assertNull(\Response::model($surveyId)->findByPk($responseId));
        $rows = $this->getLogRowsAfter($lastLogId);
        $this->assertCount(1, $rows);
        $this->assertSame('responses_' . $surveyId, $rows[0]['entity']);
        $this->assertSame((string) $responseId, $rows[0]['entityid']);
        $this->assertSame('delete', $rows[0]['action']);
        $this->assertSame('1', (string) $rows[0]['uid']);
        $this->assertContains('Great support', json_decode($rows[0]['oldvalues'], true));

        $this->deleteSurvey($surveyId);
    }

    /**
     * A response edited in the new survey editor is logged with the edited answer only.
     *
     * @dataProvider editedAnswers
     * @param string|null $oldAnswer The answer before the edit
     * @param string|null $newAnswer The answer after the edit
     * @return void
     */
    public function testResponseUpdateInNewEditorLogsTheEditedAnswer($oldAnswer, $newAnswer)
    {
        [$surveyId, $responseId, $column] = $this->importSurveyWithResponse($oldAnswer);
        $lastLogId = $this->getLastLogId();

        DI::getContainer()->get(SurveyResponseService::class)->update($surveyId, $responseId, [$column => $newAnswer]);

        $this->assertSame($newAnswer, \Response::model($surveyId)->findByPk($responseId)->$column);
        $rows = $this->getLogRowsAfter($lastLogId);
        $this->assertCount(1, $rows);
        $this->assertSame('responses_' . $surveyId, $rows[0]['entity']);
        $this->assertSame((string) $responseId, $rows[0]['entityid']);
        $this->assertSame('update', $rows[0]['action']);
        $this->assertSame('1', (string) $rows[0]['uid']);
        $this->assertSame($column, $rows[0]['fields']);
        $this->assertSame([$column => $oldAnswer], json_decode($rows[0]['oldvalues'], true));
        $this->assertSame([$column => $newAnswer], json_decode($rows[0]['newvalues'], true));

        $this->deleteSurvey($surveyId);
    }

    /**
     * Provides the edits made to the answer of a text question.
     *
     * @return array[] Old and new answer
     */
    public function editedAnswers(): array
    {
        return [
            'text' => ['Great support', 'Great support, thank you'],
            'phone number without its leading zero' => ['01701234567', '1701234567'],
            'answer added' => [null, '0'],
            'answer removed' => ['-1,5', null],
        ];
    }

    /**
     * Saving a response in the new survey editor without a change is not logged.
     *
     * @return void
     */
    public function testUnchangedResponseUpdateInNewEditorIsNotLogged()
    {
        [$surveyId, $responseId, $column] = $this->importSurveyWithResponse('Great support');
        $lastLogId = $this->getLastLogId();

        DI::getContainer()->get(SurveyResponseService::class)->update($surveyId, $responseId, [$column => 'Great support']);

        $this->assertSame([], $this->getLogRowsAfter($lastLogId));

        $this->deleteSurvey($surveyId);
    }

    /**
     * An encrypted answer edited in the new survey editor is logged encrypted, and only if it was changed.
     *
     * @return void
     */
    public function testEncryptedAnswerUpdateInNewEditorIsLoggedEncrypted()
    {
        $oldAnswer = \LSActiveRecord::encryptSingle('Great support');
        [$surveyId, $responseId, $column] = $this->importSurveyWithResponse($oldAnswer);
        \Question::model()->updateAll(['encrypted' => 'Y'], 'sid = :sid', [':sid' => $surveyId]);
        // The field map is cached and says which questions are encrypted
        $survey = \Survey::model()->findByPk($surveyId);
        createFieldMap($survey, 'full', true, false, $survey->language);
        $service = DI::getContainer()->get(SurveyResponseService::class);
        $lastLogId = $this->getLastLogId();

        $service->update($surveyId, $responseId, [$column => 'Great support']);
        $this->assertSame([], $this->getLogRowsAfter($lastLogId));

        $service->update($surveyId, $responseId, [$column => 'Great support, thank you']);
        $newAnswer = \Response::model($surveyId)->findByPk($responseId)->$column;
        $this->assertSame('Great support, thank you', \LSActiveRecord::decryptSingle($newAnswer));
        $rows = $this->getLogRowsAfter($lastLogId);
        $this->assertCount(1, $rows);
        $this->assertSame([$column => $oldAnswer], json_decode($rows[0]['oldvalues'], true));
        $this->assertSame([$column => $newAnswer], json_decode($rows[0]['newvalues'], true));

        // A removed answer is logged the way it is stored
        $lastLogId = $this->getLastLogId();
        $service->update($surveyId, $responseId, [$column => '']);
        $this->assertSame('', \Response::model($surveyId)->findByPk($responseId)->$column);
        $rows = $this->getLogRowsAfter($lastLogId);
        $this->assertCount(1, $rows);
        $this->assertSame([$column => $newAnswer], json_decode($rows[0]['oldvalues'], true));
        $this->assertSame([$column => ''], json_decode($rows[0]['newvalues'], true));

        $this->deleteSurvey($surveyId);
    }

    /**
     * A number is stored with padding zeros, saving the same number in the new survey editor is not logged.
     *
     * @dataProvider sameNumbers
     * @param string $number The number before the edit
     * @param string $sameNumber The same number as entered in the editor
     * @return void
     */
    public function testNumberUpdateInNewEditorIsLoggedOnlyIfChanged($number, $sameNumber)
    {
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_563168.lss');
        $surveyId = (int) self::$surveyId;
        $column = 'Q' . \Question::model()->findByAttributes(['sid' => $surveyId, 'title' => 'q1'])->qid;
        $responseId = $this->activateSurveyWithResponse($surveyId, [$column => $number]);
        $service = DI::getContainer()->get(SurveyResponseService::class);
        $lastLogId = $this->getLastLogId();

        $service->update($surveyId, $responseId, [$column => $sameNumber]);
        $this->assertSame([], $this->getLogRowsAfter($lastLogId));

        $service->update($surveyId, $responseId, [$column => '50']);
        $rows = $this->getLogRowsAfter($lastLogId);
        $this->assertCount(1, $rows);
        $this->assertSame([$column => '50'], json_decode($rows[0]['newvalues'], true));

        $this->deleteSurvey($surveyId);
    }

    /**
     * Provides different ways to enter the same number.
     *
     * @return array[] Number and the same number as entered in the editor
     */
    public function sameNumbers(): array
    {
        return [
            'unchanged' => ['5', '5'],
            'leading zero' => ['5', '05'],
            'negative with leading zero' => ['-5', '-05'],
            'no digit before the point' => ['0.5', '.5'],
            'zero' => ['0', '0.0'],
        ];
    }

    /**
     * Entering a multiple choice Other text in the new survey editor also ticks Other, both are logged.
     *
     * @return void
     */
    public function testOtherTextUpdateInNewEditorAlsoLogsTheTick()
    {
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_213203_other_checked.lss');
        $surveyId = (int) self::$surveyId;
        $column = 'Q' . \Question::model()->findByAttributes(['sid' => $surveyId, 'title' => 'q1'])->qid . '_Cother';
        $responseId = $this->activateSurveyWithResponse($surveyId, []);
        $lastLogId = $this->getLastLogId();

        DI::getContainer()->get(SurveyResponseService::class)->update($surveyId, $responseId, [$column => 'By bike']);

        $rows = $this->getLogRowsAfter($lastLogId);
        $this->assertCount(1, $rows);
        $this->assertEquals(
            [$column => 'By bike', $column . 'checked' => 'Y'],
            json_decode($rows[0]['newvalues'], true)
        );

        $this->deleteSurvey($surveyId);
    }

    /**
     * Activate a survey and add a response.
     *
     * @param int $surveyId The survey ID
     * @param array $answers Answers indexed by column name
     * @return int The response ID
     */
    private function activateSurveyWithResponse(int $surveyId, array $answers): int
    {
        self::$testHelper->activateSurvey($surveyId);
        $this->refreshResponseColumns($surveyId);
        $response = \Response::create($surveyId);
        $date = date('Y-m-d H:i:s');
        $response->setAllAttributes($answers + ['startlanguage' => 'en', 'startdate' => $date, 'datestamp' => $date]);
        $this->assertTrue($response->encryptSave());
        return (int) $response->id;
    }

    /**
     * Forget the known columns of a response table: a survey ID is reused by later imports, but with other questions.
     *
     * @param int $surveyId The survey ID
     * @return void
     */
    private function refreshResponseColumns(int $surveyId): void
    {
        \Yii::app()->db->schema->getTable('{{responses_' . $surveyId . '}}', true);
        \Response::model($surveyId)->refreshMetaData();
        \SurveyDynamic::model($surveyId)->refreshMetaData();
    }

    /**
     * Import an active survey with one text question, and set the answer of its first response.
     *
     * @param string|null $answer The answer to set
     * @return array Survey ID, response ID and column name of the question
     */
    private function importSurveyWithResponse($answer): array
    {
        self::importSurvey(self::$surveysFolder . '/survey_archive_deleteResponseTest.lsa');
        $surveyId = (int) self::$surveyId;
        $this->refreshResponseColumns($surveyId);
        $column = 'Q' . \Question::model()->findByAttributes(['sid' => $surveyId])->qid;
        $responseId = (int) \Response::model($surveyId)->find(['order' => 'id'])->id;
        \Response::model($surveyId)->updateByPk($responseId, [$column => $answer]);
        return [$surveyId, $responseId, $column];
    }

    /**
     * Import a survey with English as base language and Spanish as additional language.
     * @return int
     */
    private function importTestSurvey(): int
    {
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_854771.lss');
        return (int) self::$surveyId;
    }

    /**
     * @param int $surveyId
     * @param string[] $titles Titles indexed by language code
     */
    private function setSurveyTitles(int $surveyId, array $titles): void
    {
        foreach ($titles as $language => $title) {
            \SurveyLanguageSetting::model()->updateAll(
                ['surveyls_title' => $title],
                'surveyls_survey_id = :sid AND surveyls_language = :language',
                [':sid' => $surveyId, ':language' => $language]
            );
        }
        \Survey::model()->resetCache();
    }

    /**
     * Store a bounce account password encrypted, as the bounce settings page does.
     * @param int $surveyId
     * @param string $password
     * @return string The stored (encrypted) value
     */
    private function setBounceAccountPassword(int $surveyId, string $password): string
    {
        $encryptedPassword = \LSActiveRecord::encryptSingle($password);
        \Survey::model()->updateByPk($surveyId, ['bounceaccountpass' => $encryptedPassword]);
        \Survey::model()->resetCache();
        return $encryptedPassword;
    }

    /**
     * Delete the survey the way the admin interface and RemoteControl do.
     * @param int $surveyId
     */
    private function deleteSurvey(int $surveyId): void
    {
        $this->assertTrue(\Survey::model()->deleteSurvey($surveyId), 'Survey could not be deleted');
        // Already gone, so tearDownAfterClass must not try to delete it again
        self::$testSurvey = null;
    }

    /**
     * @return int Id of the most recent audit log entry, 0 if there is none
     */
    private function getLastLogId(): int
    {
        return (int) \Yii::app()->db->createCommand()
            ->select('MAX(id)')
            ->from('{{auditlog_log}}')
            ->queryScalar();
    }

    /**
     * @param int $lastLogId
     * @return array[]
     */
    private function getLogRowsAfter(int $lastLogId): array
    {
        return \Yii::app()->db->createCommand()
            ->select('*')
            ->from('{{auditlog_log}}')
            ->where('id > :id', [':id' => $lastLogId])
            ->order('id')
            ->queryAll();
    }
}
