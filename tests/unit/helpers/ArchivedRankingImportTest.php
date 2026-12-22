<?php

namespace ls\tests;

/**
 * Ranking answers restored from an archived response table are stored the way the survey expects them, whatever form
 * the archive holds them in
 *
 * @see https://bugs.limesurvey.org/view.php?id=20944
 */
class ArchivedRankingImportTest extends TestBaseClass
{
    /** @var int ID of the ranking question */
    private static $qid;

    /** @var string[] The rank columns an archive from LimeSurvey 6 has, in rank order */
    private static $rankColumns;

    /** @var string Name of the archived response table, with table prefix */
    private $archive;

    /**
     * Imports a survey with a ranking question, makes the question encrypted and activates the survey
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once \Yii::app()->basePath . '/helpers/admin/import_helper.php';
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_583654_ranking_response_table.lss');
        $question = \Question::model()->findByAttributes(
            ['sid' => self::$surveyId, 'parent_qid' => 0, 'type' => \Question::QT_R_RANKING]
        );
        self::$qid = (int) $question->qid;
        self::setEncrypted('Y');
        self::$rankColumns = array_map(
            function ($itemQid) {
                return 'Q' . self::$qid . '_S' . $itemQid;
            },
            \Yii::app()->db->createCommand()
                ->select('qid')
                ->from('{{questions}}')
                ->where('parent_qid = :qid', [':qid' => self::$qid])
                ->order('question_order')
                ->queryColumn()
        );
        (new \SurveyActivator(self::$testSurvey))->activate();
    }

    /**
     * Drops the archive, removes the imported responses and makes the question encrypted again
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $db = \Yii::app()->db;
        if ($this->archive && $db->schema->getTable($this->archive, true)) {
            $db->createCommand()->dropTable($this->archive);
        }
        $db->createCommand()->delete('{{responses_' . self::$surveyId . '}}');
        self::setEncrypted('Y');
        parent::tearDown();
    }

    /**
     * @return array[] Archived values, whether the question is encrypted, and the expected ranking, null for none
     */
    public static function rankingValueProvider(): array
    {
        return [
            'LimeSurvey 6, encrypted items' => [['encrypt:SQ002', 'encrypt:SQ001', ''], null, true, ['SQ002', 'SQ001']],
            'LimeSurvey 6, encrypted items, question not encrypted anymore' => [
                ['encrypt:SQ002', 'encrypt:SQ001', null], null, false, ['SQ002', 'SQ001']
            ],
            'LimeSurvey 6, plain items, question encrypted now' => [['SQ002', 'SQ001'], null, true, ['SQ002', 'SQ001']],
            'LimeSurvey 6, not answered' => [['', ''], null, true, null],
            'encrypted items in a plain array' => [[], '["encrypt:SQ002","encrypt:SQ001"]', true, ['SQ002', 'SQ001']],
            'encrypted items in a plain array, question not encrypted anymore' => [
                [], '["encrypt:SQ002","encrypt:SQ001"]', false, ['SQ002', 'SQ001']
            ],
            'empty plain array of an encrypted question' => [[], '[]', true, []],
            'encrypted array' => [[], 'encrypt:["SQ002","SQ001"]', true, ['SQ002', 'SQ001']],
            'encrypted array, question not encrypted anymore' => [
                [], 'encrypt:["SQ002","SQ001"]', false, ['SQ002', 'SQ001']
            ],
            'plain array, question encrypted now' => [[], '["SQ002","SQ001"]', true, ['SQ002', 'SQ001']],
            'plain array' => [[], '["SQ002","SQ001"]', false, ['SQ002', 'SQ001']],
        ];
    }

    /**
     * The ranking is stored as a JSON array of plain item codes, encrypted as a whole if the question is encrypted
     *
     * @dataProvider rankingValueProvider
     * @param array<int, string|null> $rankValues Values of the rank columns, "encrypt:" values are encrypted
     * @param string|null $storedValue Value of the ranking column, an "encrypt:" value is encrypted
     * @param bool $encrypted Whether the question is encrypted
     * @param string[]|null $expected The expected ranking, null if the question must have no answer
     * @return void
     */
    public function testGetArchivedRankingValue(array $rankValues, $storedValue, bool $encrypted, $expected): void
    {
        $value = getArchivedRankingValue(
            array_map([$this, 'prepareValue'], $rankValues),
            $this->prepareValue($storedValue),
            $encrypted
        );
        $this->assertRanking($expected, $value, $encrypted);
    }

    /**
     * A value that isn't a ranking answer isn't imported, only an encrypted value that can't be decrypted is kept for
     * an encrypted question
     *
     * @return void
     */
    public function testHandlesUnknownValues(): void
    {
        $this->assertNull(getArchivedRankingValue([], 'a text answer', true));
        $this->assertNull(getArchivedRankingValue([], 'a text answer', false));
        $this->assertNull(getArchivedRankingValue([], '{"1":"SQ001"}', false));
        $this->assertNull(getArchivedRankingValue([], null, true));
        // Valid base64 of the length of an encrypted value, which can't be decrypted with the current key
        $undecryptable = base64_encode(str_repeat('x', 40));
        $this->assertSame($undecryptable, getArchivedRankingValue([], $undecryptable, true));
        $this->assertNull(getArchivedRankingValue([], $undecryptable, false));
    }

    /**
     * A ranking with an encrypted item that can't be decrypted isn't imported, in any of the archive forms
     *
     * @return void
     */
    public function testSkipsRankingWithUndecryptableItem(): void
    {
        // Valid base64 of the length of an encrypted value, which can't be decrypted with the current key
        $undecryptable = base64_encode(str_repeat('x', 40));
        $readable = \Yii::app()->sodium->encrypt('SQ001');
        foreach ([true, false] as $encrypted) {
            $this->assertNull(getArchivedRankingValue([$readable, $undecryptable], null, $encrypted));
            $this->assertNull(getArchivedRankingValue([], json_encode([$readable, $undecryptable]), $encrypted));
            $this->assertNull(
                getArchivedRankingValue([], \Yii::app()->sodium->encrypt(json_encode([$undecryptable])), $encrypted)
            );
        }
    }

    /**
     * An item code "0" in a rank column is kept
     *
     * @return void
     */
    public function testKeepsItemCodeZero(): void
    {
        $this->assertSame('["0","A1"]', getArchivedRankingValue(['0', 'A1', ''], null, false));
    }

    /**
     * When restoring on activation, a ranking column of a question that had another type in the archive isn't read
     *
     * @return void
     */
    public function testRecoverSurveyResponsesSkipsQuestionWithChangedType(): void
    {
        $column = 'Q' . self::$qid;
        $this->createArchive('20200103000000', [$column => 'text'], [[$column => '["SQ002","SQ001"]']]);

        recoverSurveyResponses(self::$surveyId, $this->archive, false, ['old_c' => [], 'new_c' => []]);

        $this->assertSame([null], $this->getStoredValues());
    }

    /**
     * Restoring an archive on activation repairs the ranking answers left by the first LimeSurvey 7 database update
     *
     * @return void
     */
    public function testRecoverSurveyResponsesRepairsRankingColumn(): void
    {
        $column = 'Q' . self::$qid;
        $this->createArchive('20200101000000', [$column => 'text'], [
            [$column => $this->prepareValue('["encrypt:SQ002","encrypt:SQ001"]')],
            [$column => '[]'],
            [$column => null],
        ]);

        recoverSurveyResponses(self::$surveyId, $this->archive, false, ['old_c' => [$column], 'new_c' => [$column]]);

        $values = $this->getStoredValues();
        $this->assertCount(3, $values);
        $this->assertRanking(['SQ002', 'SQ001'], $values[0], true);
        $this->assertRanking([], $values[1], true);
        $this->assertNull($values[2]);
    }

    /**
     * Importing responses from a deactivated survey table converts the rank columns of LimeSurvey 6
     *
     * @return void
     */
    public function testDataEntryImportConvertsRankColumns(): void
    {
        $this->createArchive(
            '20200102000000',
            array_fill_keys(self::$rankColumns, 'text'),
            [
                array_combine(
                    self::$rankColumns,
                    $this->padRankValues([$this->prepareValue('encrypt:SQ002'), $this->prepareValue('encrypt:SQ001')])
                ),
                array_combine(self::$rankColumns, $this->padRankValues([])),
            ]
        );
        \Yii::import('application.controllers.admin.DataEntry', true);
        // The result page can't be rendered without a web controller, and isn't tested here
        $controller = new class (new DummyController('dummyid'), 'dataentry') extends \DataEntry {
            /**
             * Renders nothing
             *
             * @param string $sAction Name of the action
             * @param array|string $aViewUrls The views to render
             * @param array $aData The view data
             * @param string|false $sRenderFile The layout file
             * @return void
             */
            protected function renderWrappedTemplate($sAction = '', $aViewUrls = array(), $aData = array(), $sRenderFile = false)
            {
            }
        };
        \Yii::app()->user->setId(1);
        \Yii::app()->session['loginID'] = 1;
        \Yii::app()->session['aFlashMessage'] = [];
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['table' => $this->archive, 'insertmethod' => 'renumber'];
        try {
            $controller->import(self::$surveyId);
        } finally {
            $_POST = [];
            unset($_SERVER['REQUEST_METHOD']);
        }

        $values = $this->getStoredValues();
        $this->assertCount(2, $values);
        $this->assertRanking(['SQ002', 'SQ001'], $values[0], true);
        $this->assertNull($values[1]);
    }

    /**
     * Asserts that a stored ranking answer holds the expected item codes in the expected form
     *
     * @param string[]|null $expected The expected item codes, null if there must be no answer
     * @param string|null $value The stored value
     * @param bool $encrypted Whether the value must be encrypted as a whole
     * @return void
     */
    private function assertRanking($expected, $value, bool $encrypted): void
    {
        if ($expected === null) {
            $this->assertNull($value);
            return;
        }
        $this->assertNotNull($value);
        if ($encrypted) {
            $this->assertNull(json_decode($value), 'The ranking must be encrypted as a whole');
            $value = \Yii::app()->sodium->decrypt($value);
        }
        $this->assertSame($expected, json_decode($value, true));
    }

    /**
     * Encrypts "encrypt:" values and the "encrypt:" items of a JSON array
     *
     * @param string|null $value The value
     * @return string|null The prepared value
     */
    private function prepareValue($value)
    {
        if (!is_string($value)) {
            return $value;
        }
        $sodium = \Yii::app()->sodium;
        if (strpos($value, 'encrypt:') === 0) {
            return $sodium->encrypt(substr($value, strlen('encrypt:')));
        }
        $items = json_decode($value, true);
        if (is_array($items)) {
            foreach ($items as $index => $item) {
                if (strpos((string) $item, 'encrypt:') === 0) {
                    $items[$index] = $sodium->encrypt(substr((string) $item, strlen('encrypt:')));
                }
            }
            return json_encode($items);
        }
        return $value;
    }

    /**
     * Fills the rank values up with empty strings, one per rank column
     *
     * @param string[] $values The rank values
     * @return string[] The values for all rank columns
     */
    private function padRankValues(array $values): array
    {
        return array_pad($values, count(self::$rankColumns), '');
    }

    /**
     * Creates an archived response table of the survey with the given columns and rows
     *
     * Each test uses its own table name: the model of an archive keeps the columns it first read.
     *
     * @param string $timestamp The timestamp part of the table name
     * @param array<string, string> $columns The columns besides id and startlanguage, with their types
     * @param array[] $rows The rows to insert
     * @return void
     */
    private function createArchive(string $timestamp, array $columns, array $rows): void
    {
        $db = \Yii::app()->db;
        $this->archive = $db->tablePrefix . 'old_responses_' . self::$surveyId . '_' . $timestamp;
        $db->createCommand()->createTable(
            $this->archive,
            array_merge(['id' => 'pk', 'startlanguage' => 'string(20)'], $columns)
        );
        foreach ($rows as $row) {
            $db->createCommand()->insert($this->archive, array_merge(['startlanguage' => 'en'], $row));
        }
        // Refreshes the list of tables too, which the import checks the archive name against
        $db->schema->refresh();
    }

    /**
     * Returns the stored ranking answers of the survey's responses, in response order
     *
     * @return array<int, string|null> The stored values
     */
    private function getStoredValues(): array
    {
        return \Yii::app()->db->createCommand()
            ->select('Q' . self::$qid)
            ->from('{{responses_' . self::$surveyId . '}}')
            ->order('id')
            ->queryColumn();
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
}
