<?php

namespace ls\tests\unit\helpers;

use ls\tests\TestBaseClass;
use LimeSurvey\Helpers\Update\Update_700;

/**
 * The database update to version 7 removes ranking answers whose answer option no longer exists, and moves the
 * remaining ranks to the left. The answers of encrypted ranking questions must survive this.
 *
 * @see https://bugs.limesurvey.org/view.php?id=20944
 */
class Update700RankingCompactionTest extends TestBaseClass
{
    /** @var string Name of the test table, including the table prefix */
    private $table;

    /** @var string[] The rank slot columns, in rank order */
    private $rankColumns = ['rank1', 'rank2', 'rank3'];

    /** @var array<string,int> The answer codes that still exist, as a lookup set */
    private $validTitles = ['A1' => 0, 'A2' => 1, 'A3' => 2];

    /**
     * Creates the test table with three rank slot columns
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->table = \Yii::app()->db->tablePrefix . 'test_ranking_compaction';
        $this->dropTable();
        \Yii::app()->db->createCommand()->createTable(
            $this->table,
            ['id' => 'pk', 'rank1' => 'text', 'rank2' => 'text', 'rank3' => 'text']
        );
    }

    /**
     * Removes the test table
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $this->dropTable();
        parent::tearDown();
    }

    /**
     * Encrypted answers of existing answer options stay as they are, an encrypted answer of a deleted answer option is
     * removed, and a value that can't be decrypted is kept
     *
     * @return void
     */
    public function testKeepsEncryptedRankingAnswers(): void
    {
        $sodium = \Yii::app()->sodium;
        $encryptedA3 = $sodium->encrypt('A3');
        $encryptedA1 = $sodium->encrypt('A1');
        $answered = $this->insertRow([$encryptedA3, $encryptedA1, null]);
        $withDeletedOption = $this->insertRow([$sodium->encrypt('XX'), $encryptedA3, $encryptedA1]);
        $undecryptable = $this->insertRow(['not decryptable at all', $encryptedA1, null]);
        $empty = $this->insertRow(['', '', '']);

        $this->compact(true);

        $this->assertSame([$encryptedA3, $encryptedA1, null], $this->getRow($answered));
        $this->assertSame([$encryptedA3, $encryptedA1, null], $this->getRow($withDeletedOption));
        $this->assertSame(['not decryptable at all', $encryptedA1, null], $this->getRow($undecryptable));
        $this->assertSame(['', '', ''], $this->getRow($empty));
    }

    /**
     * Plain answers of deleted answer options are still removed, and the ranks after them move to the left
     *
     * @return void
     */
    public function testRemovesPlainAnswersOfDeletedAnswerOptions(): void
    {
        $id = $this->insertRow(['XX', 'A2', 'A1']);

        $this->compact(false);

        $this->assertSame(['A2', 'A1', null], $this->getRow($id));
    }

    /**
     * Runs the ranking compaction of update 700 on the test table
     *
     * @param bool $encrypted Whether the ranking question is encrypted
     * @return void
     */
    private function compact(bool $encrypted): void
    {
        $update = new Update_700(\Yii::app()->db, []);
        $method = new \ReflectionMethod($update, 'compactRankingColumns');
        $method->setAccessible(true);
        $method->invoke($update, $this->table, $this->rankColumns, $this->validTitles, $encrypted);
    }

    /**
     * Inserts a row with the given rank slot values
     *
     * @param array<int,string|null> $values The rank slot values, in rank order
     * @return int The ID of the new row
     */
    private function insertRow(array $values): int
    {
        \Yii::app()->db->createCommand()->insert($this->table, array_combine($this->rankColumns, $values));
        return (int) \Yii::app()->db->getLastInsertID();
    }

    /**
     * Returns the rank slot values of a row
     *
     * @param int $id The row ID
     * @return array<int,string|null> The rank slot values, in rank order
     */
    private function getRow(int $id): array
    {
        $row = \Yii::app()->db->createCommand()
            ->select($this->rankColumns)
            ->from($this->table)
            ->where('id = :id', [':id' => $id])
            ->queryRow();
        return array_values($row);
    }

    /**
     * Drops the test table if it exists
     *
     * @return void
     */
    private function dropTable(): void
    {
        if (\Yii::app()->db->schema->getTable($this->table, true)) {
            \Yii::app()->db->createCommand()->dropTable($this->table);
        }
    }
}
