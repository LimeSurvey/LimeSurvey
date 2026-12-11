<?php

namespace ls\tests\unit\helpers;

use ls\tests\TestBaseClass;
use LimeSurvey\Helpers\Update\Update_724;

/**
 * Response tables without the quota_exit column, as left by an upgrade from a version before 7.0.
 *
 * @see https://bugs.limesurvey.org/view.php?id=20820
 */
class QuotaExitColumnTest extends TestBaseClass
{
    /**
     * Import and activate the test survey.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        \Yii::app()->loadHelper('update.updatedb');
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_854771.lss');
        (new \SurveyActivator(self::$testSurvey))->activate();
    }

    /**
     * Remove the quota_exit column from the response table of the test survey.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $db = \Yii::app()->db;
        $db->schema->refresh();
        if ($this->hasQuotaExitColumn()) {
            $db->createCommand()->dropColumn($this->getResponseTableName(), 'quota_exit');
        }
        $db->schema->refresh();
        \SurveyDynamic::model(self::$surveyId)->refreshMetaData();
    }

    /**
     * The update to version 724 adds the missing column, even when the table names were read before
     * the response tables got their current name, as when Update_700 renamed them in the same run.
     *
     * @return void
     */
    public function testUpdate724AddsMissingQuotaExitColumn()
    {
        $db = \Yii::app()->db;
        $tableName = $this->getResponseTableName();
        $tempTableName = '{{responses_tmp' . self::$surveyId . '}}';
        $db->createCommand()->renameTable($tableName, $tempTableName);
        // Read the table names while the response table has another name, they stay cached after renaming it back
        $db->schema->refresh();
        $tableNames = $db->schema->getTableNames();
        $db->createCommand()->renameTable($tempTableName, $tableName);
        $this->assertNotContains($db->tablePrefix . 'responses_' . self::$surveyId, $tableNames);
        $this->assertSame($tableNames, $db->schema->getTableNames());

        $this->runUpdate(new Update_724($db, ''));
        $this->assertTrue($this->hasQuotaExitColumn());
    }

    /**
     * The answer table of the admin notification does not fail when the column is missing.
     *
     * @return void
     */
    public function testFullResponseTableWithoutQuotaExitColumn()
    {
        $responseId = (int) \SurveyDynamic::model(self::$surveyId)->insertRecords(['startlanguage' => 'en']);
        $table = getFullResponseTable(self::$surveyId, $responseId, 'en', false);
        $this->assertArrayHasKey('startlanguage', $table);
        $this->assertArrayNotHasKey('quota_exit', $table);
    }

    /**
     * Runs the up() method of a database update inside a transaction, as DatabaseUpdateBase::safeUp() does.
     *
     * @param \LimeSurvey\Helpers\Update\DatabaseUpdateBase $update
     * @return void
     */
    private function runUpdate($update): void
    {
        $transaction = \Yii::app()->db->beginTransaction();
        $update->up();
        $transaction->commit();
        \Yii::app()->db->schema->refresh();
    }

    /**
     * @return string
     */
    private function getResponseTableName(): string
    {
        return '{{responses_' . self::$surveyId . '}}';
    }

    /**
     * @return bool
     */
    private function hasQuotaExitColumn(): bool
    {
        $table = \Yii::app()->db->schema->getTable($this->getResponseTableName(), true);
        return isset($table->columns['quota_exit']);
    }
}
