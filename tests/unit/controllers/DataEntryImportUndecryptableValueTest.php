<?php

namespace ls\tests\controllers;

use ls\tests\DummyController;
use ls\tests\TestBaseClass;

/**
 * Importing responses from a deactivated survey table decrypts the archived encrypted values.
 * A value that can not be decrypted must not stop the import: the response is reported,
 * the other responses are imported (#19645).
 */
class DataEntryImportUndecryptableValueTest extends TestBaseClass
{
    /** @var string Timestamp part of the archive table name */
    private const ARCHIVE_TIMESTAMP = '20200101000000';

    /** @var DummyController */
    private $dummyController;

    /** @var \DataEntry Keeps the data of the import summary in its public $renderedData */
    private $controller;

    /** @var string Name of the archived response table, without table prefix */
    private $archive;

    /**
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        // The archive holds an active survey, so the responses table exists
        static::importSurvey(self::$surveysFolder . '/limesurvey_survey_969899_ImportResponses.lsa');
    }

    /**
     * Creates the controller and an archived response table with an encrypted column:
     * the first response has a value that can not be decrypted, the second one a valid value.
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        \Yii::import('application.controllers.admin.DataEntry', true);
        $this->dummyController = new DummyController('dummyid');
        // Keeps the data of the import summary instead of rendering it in the admin layout
        $this->controller = new class ($this->dummyController, 'dataentry') extends \DataEntry {
            /** @var array Data of the last rendered view */
            public $renderedData = [];

            /** @inheritdoc */
            protected function renderWrappedTemplate($sAction = 'dataentry', $aViewUrls = [], $aData = [], $sRenderFile = false)
            {
                $this->renderedData = $aData;
            }
        };
        \Yii::app()->user->setId(1);
        \Yii::app()->session['loginID'] = 1;
        \Yii::app()->session['aFlashMessage'] = [];
        $_SERVER['REQUEST_METHOD'] = 'POST';

        $db = \Yii::app()->db;
        $this->archive = 'old_responses_' . self::$surveyId . '_' . self::ARCHIVE_TIMESTAMP;
        $db->createCommand()->createTable("{{{$this->archive}}}", [
            'id' => 'pk',
            'startlanguage' => 'text',
        ]);
        $db->createCommand()->insert("{{{$this->archive}}}", ['startlanguage' => 'not encrypted']);
        $db->createCommand()->insert("{{{$this->archive}}}", ['startlanguage' => \LSActiveRecord::encryptSingle('en', 'B')]);
        $db->createCommand()->insert('{{archived_table_settings}}', [
            'survey_id' => self::$surveyId,
            'user_id' => 1,
            'tbl_name' => $this->archive,
            'tbl_type' => 'response',
            'created' => date('Y-m-d H:i:s'),
            'properties' => json_encode(['startlanguage']),
        ]);
        $db->schema->refresh();
    }

    /**
     * Drops the archive of the test and restores the request.
     * @return void
     */
    protected function tearDown(): void
    {
        $db = \Yii::app()->db;
        $db->createCommand()->delete('{{archived_table_settings}}', 'tbl_name = :tbl_name', [':tbl_name' => $this->archive]);
        $db->createCommand()->dropTable("{{{$this->archive}}}");
        $db->schema->refresh();
        \Yii::app()->session['aFlashMessage'] = [];
        $_POST = [];
        unset($_SERVER['REQUEST_METHOD']);
        parent::tearDown();
    }

    /**
     * The start languages of the responses of the test survey, by response ID.
     * @return string[]
     */
    private function getStartLanguages(): array
    {
        $rows = \Yii::app()->db->createCommand()
            ->select('id, startlanguage')
            ->from('{{responses_' . self::$surveyId . '}}')
            ->queryAll();
        return array_column($rows, 'startlanguage', 'id');
    }

    /**
     * The response with the value that can not be decrypted is reported in the import summary,
     * the response after it is imported with its decrypted value.
     * @return void
     */
    public function testImportContinuesAfterAValueThatCanNotBeDecrypted(): void
    {
        $responsesBefore = $this->getStartLanguages();
        $_POST['table'] = \Yii::app()->db->tablePrefix . $this->archive;
        $_POST['insertmethod'] = 'renumber';

        $this->controller->import(self::$surveyId);

        $imported = array_diff_key($this->getStartLanguages(), $responsesBefore);
        $this->assertSame(['en'], array_values($imported), 'Only the response with the valid value is imported');
        $summaryData = $this->controller->renderedData;
        $this->assertSame(1, $summaryData['imported']);
        $this->assertSame([1], array_keys($summaryData['aWarnings']), 'Only the first archived response is reported');
        // The summary view shows the reported response and links to the responses of the survey
        $summary = $this->dummyController->renderPartial('/admin/dataentry/import_result', $summaryData, true);
        $this->assertStringContainsString('Error on response ID 1', $summary);
        $this->assertStringContainsString('responses/browse', $summary);
        $this->assertStringContainsString((string) self::$surveyId, $summary);
    }
}
