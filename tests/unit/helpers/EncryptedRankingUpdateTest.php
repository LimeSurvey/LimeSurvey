<?php

namespace ls\tests;

use LimeSurvey\Helpers\Update\Update_709;
use LimeSurvey\Helpers\Update\Update_725;

/**
 * DB update 725 repairs the ranking answers that update 709 converted without taking encryption into account
 *
 * @see https://bugs.limesurvey.org/view.php?id=20944
 */
class EncryptedRankingUpdateTest extends TestBaseClass
{
    /** @var int ID of the ranking question */
    private static $qid;

    /** @var int[] IDs of the ranking items (subquestions), in question order */
    private static $itemQids;

    /** @var string The response table name with prefix */
    private static $table;

    /**
     * Imports a survey with a ranking question, makes the question encrypted and activates the survey
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        \Yii::import('application.helpers.update.updatedb_helper', true);
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_583654_ranking_response_table.lss');
        $question = \Question::model()->findByAttributes(
            ['sid' => self::$surveyId, 'parent_qid' => 0, 'type' => \Question::QT_R_RANKING]
        );
        self::$qid = (int) $question->qid;
        self::$itemQids = array_map(
            'intval',
            \Yii::app()->db->createCommand()
                ->select('qid')
                ->from('{{questions}}')
                ->where('parent_qid = :qid', [':qid' => self::$qid])
                ->order('question_order')
                ->queryColumn()
        );
        self::setEncrypted('Y');
        $activator = new \SurveyActivator(self::$testSurvey);
        $activator->activate();
        self::$table = \Yii::app()->db->tablePrefix . 'responses_' . self::$surveyId;
    }

    /**
     * Makes the ranking question encrypted again after each test
     *
     * @return void
     */
    protected function tearDown(): void
    {
        self::setEncrypted('Y');
        parent::tearDown();
    }

    /**
     * An encrypted ranking question gets a text column, and its answers are stored like a response saved in
     * LimeSurvey 7: the JSON array of plain item codes, encrypted as a whole
     *
     * @return void
     */
    public function testRepairsEncryptedRankingAnswers()
    {
        $ids = $this->createLegacyResponses();
        $this->runUpdates();

        $this->assertNotSame('json', strtolower((string) $this->getColumn()->dbType));
        $answered = $this->getStoredValue($ids['answered']);
        $this->assertNull(json_decode($answered), 'The stored answer must be encrypted as a whole');
        $this->assertSame('["SQ002","SQ001"]', \Yii::app()->sodium->decrypt($answered));
        $this->assertSame('[]', \Yii::app()->sodium->decrypt($this->getStoredValue($ids['empty'])));
        $this->assertNull($this->getStoredValue($ids['notReached']));

        // Running the update again changes nothing
        $storedValues = array_map([$this, 'getStoredValue'], $ids);
        (new Update_725(\Yii::app()->db, []))->safeUp();
        $this->assertSame($storedValues, array_map([$this, 'getStoredValue'], $ids));

        // A new encrypted answer can be saved
        $newValue = \Yii::app()->sodium->encrypt('["SQ001","SQ002"]');
        \Yii::app()->db->createCommand()->update(
            self::$table,
            ['Q' . self::$qid => $newValue],
            'id = :id',
            [':id' => $ids['notReached']]
        );
        $this->assertSame($newValue, $this->getStoredValue($ids['notReached']));
    }

    /**
     * MariaDB creates a JSON column as longtext with a JSON check on the column: it's changed to text too, which
     * drops the check, so encrypted values fit
     *
     * MySQL 8 would keep such a check as a table constraint, so the test only uses a longtext column.
     *
     * @group mysql
     * @return void
     */
    public function testRepairsMariaDbJsonColumn()
    {
        $ids = $this->createLegacyResponses();
        (new Update_709(\Yii::app()->db, []))->safeUp();
        $column = \Yii::app()->db->quoteColumnName('Q' . self::$qid);
        \Yii::app()->db->createCommand(
            'ALTER TABLE ' . \Yii::app()->db->quoteTableName(self::$table) . " MODIFY {$column} LONGTEXT NULL"
        )->execute();

        (new Update_725(\Yii::app()->db, []))->safeUp();

        $this->assertSame('text', strtolower((string) $this->getColumn()->dbType));
        $this->assertSame('["SQ002","SQ001"]', \Yii::app()->sodium->decrypt($this->getStoredValue($ids['answered'])));
        $this->assertSame('[]', \Yii::app()->sodium->decrypt($this->getStoredValue($ids['empty'])));
    }

    /**
     * When the encryption of the question was turned off after update 709, the item codes are decrypted and the
     * answers stay plain JSON
     *
     * @return void
     */
    public function testDecryptsItemCodesOfUnencryptedRanking()
    {
        $ids = $this->createLegacyResponses();
        self::setEncrypted('N');
        $this->runUpdates();

        $this->assertSame(['SQ002', 'SQ001'], json_decode($this->getStoredValue($ids['answered']), true));
        $this->assertSame([], json_decode($this->getStoredValue($ids['empty']), true));
        $this->assertNull($this->getStoredValue($ids['notReached']));
    }

    /**
     * Rebuilds the response table columns of the ranking question as LimeSurvey 6 had them (one encrypted column per
     * rank), and adds an answered response, a response with the question left empty, and one that never reached it
     *
     * @return int[] Response IDs indexed by 'answered', 'empty' and 'notReached'
     */
    private function createLegacyResponses(): array
    {
        $db = \Yii::app()->db;
        $db->createCommand()->delete(self::$table);
        $columns = $db->schema->getTable(self::$table, true)->columns;
        if (isset($columns['Q' . self::$qid])) {
            dropColumn(self::$table, 'Q' . self::$qid);
        }
        $rankColumns = [];
        foreach (self::$itemQids as $itemQid) {
            $rankColumn = 'Q' . self::$qid . '_S' . $itemQid;
            if (!isset($columns[$rankColumn])) {
                addColumn(self::$table, $rankColumn, 'text');
            }
            $rankColumns[] = $rankColumn;
        }
        $db->schema->getTable(self::$table, true);

        $sodium = \Yii::app()->sodium;
        $rows = [
            'answered' => [$sodium->encrypt('SQ002'), $sodium->encrypt('SQ001')],
            'empty' => ['', ''],
            'notReached' => [null, null],
        ];
        $ids = [];
        foreach ($rows as $key => $values) {
            $db->createCommand()->insert(
                self::$table,
                array_merge(['startlanguage' => 'fr'], array_combine($rankColumns, $values))
            );
            $ids[$key] = (int) getLastInsertID(self::$table);
        }
        return $ids;
    }

    /**
     * Runs the ranking conversion of LimeSurvey 7 and the repair
     *
     * @return void
     */
    private function runUpdates(): void
    {
        (new Update_709(\Yii::app()->db, []))->safeUp();
        (new Update_725(\Yii::app()->db, []))->safeUp();
        \Yii::app()->db->schema->getTable(self::$table, true);
    }

    /**
     * Sets whether the ranking question and its items are encrypted
     *
     * @param string $encrypted 'Y' or 'N'
     * @return void
     */
    private static function setEncrypted(string $encrypted): void
    {
        \Yii::app()->db->createCommand()->update(
            '{{questions}}',
            ['encrypted' => $encrypted],
            // MSSQL doesn't allow the same named parameter twice
            'qid = :qid OR parent_qid = :parentqid',
            [':qid' => self::$qid, ':parentqid' => self::$qid]
        );
    }

    /**
     * Returns the ranking column of the response table
     *
     * @return \CDbColumnSchema
     */
    private function getColumn(): \CDbColumnSchema
    {
        $column = \Yii::app()->db->schema->getTable(self::$table, true)->getColumn('Q' . self::$qid);
        $this->assertNotNull($column);
        return $column;
    }

    /**
     * Returns the raw stored ranking answer of a response
     *
     * @param int $id The response ID
     * @return string|null The stored value
     */
    private function getStoredValue(int $id): ?string
    {
        $value = \Yii::app()->db->createCommand()
            ->select('Q' . self::$qid)
            ->from(self::$table)
            ->where('id = :id', [':id' => $id])
            ->queryScalar();
        return $value === null ? null : (string) $value;
    }
}
