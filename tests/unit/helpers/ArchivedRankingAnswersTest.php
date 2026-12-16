<?php

namespace ls\tests\unit\helpers;

use LSActiveRecord;
use ls\tests\TestBaseClass;
use PluginDynamic;
use Yii;

/**
 * Tests that getArchivedRankingAnswers() decrypts encrypted ranks of an archived response table made before
 * LimeSurvey 7, and encrypts the ranking answer if the survey's column is encrypted.
 */
class ArchivedRankingAnswersTest extends TestBaseClass
{
    /** @var string Archived response table, without the table prefix */
    private const ARCHIVE = 'old_responses_987655_20260101000000';

    /** @var array<string,string> Question column names indexed by rank column name */
    private const RANKING_MAP = [
        'Q5_S70' => 'Q5',
        'Q5_S71' => 'Q5',
        'Q5_S72' => 'Q5',
        'Q6_S80' => 'Q6',
        'Q6_S81' => 'Q6',
    ];

    /** @var PluginDynamic Archived response with encrypted ranks for Q5 and plain ranks for Q6 */
    private $archivedResponse;

    /**
     * Loads the import helper.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        Yii::import('application.helpers.admin.import_helper', true);
    }

    /**
     * Creates the archived response table and a response with three ranks, the last one empty.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $columns = ['id' => 'pk'];
        foreach (array_keys(self::RANKING_MAP) as $column) {
            $columns[$column] = 'text';
        }
        Yii::app()->db->createCommand()->createTable('{{' . self::ARCHIVE . '}}', $columns);
        Yii::app()->db->schema->refresh();

        $this->archivedResponse = new PluginDynamic('{{' . self::ARCHIVE . '}}');
        $this->archivedResponse->Q5_S70 = LSActiveRecord::encryptSingle('A1');
        $this->archivedResponse->Q5_S71 = LSActiveRecord::encryptSingle('A2');
        $this->archivedResponse->Q5_S72 = '';
        // Answer code "0" is a valid rank
        $this->archivedResponse->Q6_S80 = '0';
        $this->archivedResponse->Q6_S81 = 'B2';
    }

    /**
     * Drops the archived response table.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        Yii::app()->db->createCommand()->dropTable('{{' . self::ARCHIVE . '}}');
        Yii::app()->db->schema->refresh();
        parent::tearDown();
    }

    /**
     * Encrypted ranks are decrypted for an unencrypted question column, plain ranks are kept.
     *
     * @return void
     */
    public function testRanksAreDecryptedForUnencryptedQuestion(): void
    {
        $answers = getArchivedRankingAnswers($this->archivedResponse, self::RANKING_MAP, ['Q5_S70', 'Q5_S71', 'Q5_S72'], []);

        $this->assertSame(['Q5' => '["A1","A2"]', 'Q6' => '["0","B2"]'], $answers);
    }

    /**
     * The ranking answer of an encrypted question column is encrypted as a whole, whether the ranks were encrypted
     * in the archive or not.
     *
     * @return void
     */
    public function testAnswerIsEncryptedForEncryptedQuestion(): void
    {
        $answers = getArchivedRankingAnswers($this->archivedResponse, self::RANKING_MAP, ['Q5_S70', 'Q5_S71', 'Q5_S72'], ['Q5', 'Q6']);

        $this->assertSame('["A1","A2"]', LSActiveRecord::decryptSingle($answers['Q5']));
        $this->assertSame('["0","B2"]', LSActiveRecord::decryptSingle($answers['Q6']));
    }
}
