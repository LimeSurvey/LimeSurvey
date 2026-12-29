<?php

namespace ls\tests\unit\helpers;

use LimeSurvey\Helpers\Update\Update_730;
use ls\tests\TestBaseClass;
use Yii;

/**
 * Tests that Update_730 repairs the settings of response archives made before LimeSurvey 7.0.5: misnamed settings
 * are renamed to the response archive's name, and legacy encrypted column names are replaced by the columns of their
 * question in the archived table.
 * The update runs on all archive settings of the database, so the settings that existed before a test are restored
 * afterwards (a transaction wouldn't help on MyISAM tables).
 */
class Update730ArchivedResponseSettingsTest extends TestBaseClass
{
    /** @var int Survey ID of the test data */
    private const SID = 987654;

    /** @var int Group of the multiple short text question */
    private const GID_1 = 99001;

    /** @var int Group of the short text question */
    private const GID_2 = 99002;

    /** @var int Multiple short text question in group 1 */
    private const QID_MULTI = 2000001;

    /** @var int Subquestion "2A" of the multiple short text question: its legacy name looks like question 20000012 */
    private const QID_SUB_2A = 2000002;

    /** @var int Subquestion of the multiple short text question that was deleted after the archive was made */
    private const QID_SUB_DELETED = 2000003;

    /** @var int Short text question in group 2, whose ID starts with the ID of the multiple short text question */
    private const QID_SHORT = 20000012;

    /** @var string Archived response table, without the table prefix */
    private const ARCHIVE = 'old_responses_987654_20260101000000';

    /** @var string Archived question table of the same deactivation, without the table prefix */
    private const QUESTION_ARCHIVE = 'old_questions_987654_20260101000000';

    /** @var array[] Archive settings that existed before the test, indexed by ID */
    private $existingSettings = [];

    /** @var bool Whether the test dropped the archived question table itself */
    private $questionArchiveDropped = false;

    /**
     * Remembers the existing archive settings and creates the archived response and question tables of the test.
     * The archived questions have the groups of the deactivation; the current questions table isn't used. The deleted
     * subquestion has a column in the archived response table, but no archived question row.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $db = Yii::app()->db;
        $existingSettings = $db->createCommand()
            ->select('id, tbl_name, properties')
            ->from('{{archived_table_settings}}')
            ->queryAll();
        $this->existingSettings = array_column($existingSettings, null, 'id');
        $db->createCommand()->createTable('{{' . self::ARCHIVE . '}}', [
            'id' => 'pk',
            'Q' . self::QID_MULTI . '_S' . self::QID_SUB_2A => 'text',
            'Q' . self::QID_MULTI . '_S' . self::QID_SUB_DELETED => 'text',
            'Q' . self::QID_SHORT => 'text',
        ]);
        // Same columns as SurveyDeactivate archives
        $db->createCommand()->createTable('{{' . self::QUESTION_ARCHIVE . '}}', [
            'qid' => 'integer NOT NULL',
            'parent_qid' => 'integer NOT NULL',
            'sid' => 'integer NOT NULL',
            'gid' => 'integer NOT NULL',
            'type' => 'string(30) NOT NULL',
        ]);
        $questions = [
            [self::QID_MULTI, 0, self::GID_1, 'Q'],
            [self::QID_SUB_2A, self::QID_MULTI, self::GID_1, 'T'],
            [self::QID_SHORT, 0, self::GID_2, 'S'],
        ];
        foreach ($questions as [$qid, $parentQid, $gid, $type]) {
            $db->createCommand()->insert('{{' . self::QUESTION_ARCHIVE . '}}', [
                'qid' => $qid,
                'parent_qid' => $parentQid,
                'sid' => self::SID,
                'gid' => $gid,
                'type' => $type,
            ]);
        }
        $db->schema->refresh();
    }

    /**
     * Restores the archive settings that existed before the test, removes the test settings and drops the archived
     * tables.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $db = Yii::app()->db;
        foreach ($this->existingSettings as $id => $settings) {
            $db->createCommand()->update(
                '{{archived_table_settings}}',
                ['tbl_name' => $settings['tbl_name'], 'properties' => $settings['properties']],
                'id = :id',
                [':id' => $id]
            );
        }
        $db->createCommand()->delete('{{archived_table_settings}}', 'survey_id = :sid', [':sid' => self::SID]);
        $db->createCommand()->dropTable('{{' . self::ARCHIVE . '}}');
        // Not via getTable(): reading this table without primary key fails on MSSQL
        if (!$this->questionArchiveDropped) {
            $db->createCommand()->dropTable('{{' . self::QUESTION_ARCHIVE . '}}');
        }
        $db->schema->refresh();
        parent::tearDown();
    }

    /**
     * Saves the settings of an archived table.
     *
     * @param string $tblName Archived table name, without the table prefix
     * @param string $tblType Table type: response, token or timings
     * @param array $properties Encrypted column names for response archives
     * @return int ID of the settings
     */
    private function saveSettings(string $tblName, string $tblType, array $properties): int
    {
        // The model gets the new ID on every database; getLastInsertID() needs a sequence name on PostgreSQL
        $settings = new \ArchivedTableSettings();
        $settings->survey_id = self::SID;
        $settings->user_id = 1;
        $settings->tbl_name = $tblName;
        $settings->tbl_type = $tblType;
        $settings->created = date('Y-m-d H:i:s');
        $settings->properties = json_encode($properties);
        $this->assertTrue($settings->save(), 'Archive settings could not be saved');
        return (int) $settings->id;
    }

    /**
     * Returns the stored settings of an archived table.
     *
     * @param int $id ID of the settings
     * @return array Settings row
     */
    private function getSettings(int $id): array
    {
        return Yii::app()->db->createCommand()
            ->select('tbl_name, tbl_type, properties')
            ->from('{{archived_table_settings}}')
            ->where('id = :id', [':id' => $id])
            ->queryRow();
    }

    /**
     * Runs the update.
     *
     * @return void
     */
    private function runUpdate(): void
    {
        (new Update_730(Yii::app()->db, ''))->up();
    }

    /**
     * Settings saved by LimeSurvey 6.6.0 to 6.16.x under the participant archive's name are renamed. A legacy name
     * is replaced by all columns of its question, including the column of a subquestion deleted since; the group in
     * the name decides between questions whose IDs start alike. The participant archive's own settings stay.
     *
     * @return void
     */
    public function testLegacySettingsUnderParticipantArchiveNameAreRepaired(): void
    {
        $sid = self::SID;
        $unknownQuestion = "{$sid}X" . self::GID_1 . "X3000001";
        $responseSettings = $this->saveSettings('old_tokens_987654_20260101000000', 'response', [
            // Subquestion "2A" of question 2000001, which reads like question 20000012 of the other group
            "{$sid}X" . self::GID_1 . "X" . self::QID_MULTI . "2A",
            "{$sid}X" . self::GID_2 . "X" . self::QID_SHORT,
            // No column of this question in the archived table: kept as it is
            $unknownQuestion,
        ]);
        $tokenSettings = $this->saveSettings('old_tokens_987654_20260101000000', 'token', ['columns' => ['email' => 'Y']]);

        $this->runUpdate();

        $settings = $this->getSettings($responseSettings);
        $this->assertSame(self::ARCHIVE, $settings['tbl_name']);
        $this->assertEqualsCanonicalizing(
            [
                'Q' . self::QID_MULTI . '_S' . self::QID_SUB_2A,
                'Q' . self::QID_MULTI . '_S' . self::QID_SUB_DELETED,
                'Q' . self::QID_SHORT,
                $unknownQuestion,
            ],
            json_decode($settings['properties'], true)
        );
        $this->assertSame('old_tokens_987654_20260101000000', $this->getSettings($tokenSettings)['tbl_name']);
    }

    /**
     * Without archived questions (archives made before LimeSurvey 6.15.0), a legacy name that fits several questions
     * of the archived table is kept: the current groups may have changed since the deactivation.
     *
     * @return void
     */
    public function testAmbiguousNameIsKeptWithoutArchivedQuestions(): void
    {
        Yii::app()->db->createCommand()->dropTable('{{' . self::QUESTION_ARCHIVE . '}}');
        $this->questionArchiveDropped = true;
        Yii::app()->db->schema->refresh();
        $sid = self::SID;
        $ambiguousName = "{$sid}X" . self::GID_1 . "X" . self::QID_MULTI . "2A";
        $unambiguousName = "{$sid}X" . self::GID_1 . "X" . self::QID_MULTI . "SQ9";
        $id = $this->saveSettings(self::ARCHIVE, 'response', [$ambiguousName, $unambiguousName]);

        $this->runUpdate();

        $this->assertEqualsCanonicalizing(
            [
                $ambiguousName,
                'Q' . self::QID_MULTI . '_S' . self::QID_SUB_2A,
                'Q' . self::QID_MULTI . '_S' . self::QID_SUB_DELETED,
            ],
            json_decode($this->getSettings($id)['properties'], true)
        );
    }

    /**
     * A legacy name that fits several questions of the archived table is kept when the archived group in the name
     * doesn't decide: guessing wrong would mark plain columns encrypted.
     *
     * @return void
     */
    public function testAmbiguousNameIsKeptWhenGroupDoesNotDecide(): void
    {
        $ambiguousName = self::SID . 'X99003X' . self::QID_MULTI . '2A';
        $id = $this->saveSettings(self::ARCHIVE, 'response', [$ambiguousName]);

        $this->runUpdate();

        $this->assertSame([$ambiguousName], json_decode($this->getSettings($id)['properties'], true));
    }

    /**
     * All settings of the same archived table are translated, not only the last one.
     *
     * @return void
     */
    public function testAllSettingsOfTheSameTableAreTranslated(): void
    {
        $legacyName = self::SID . 'X' . self::GID_2 . 'X' . self::QID_SHORT;
        $first = $this->saveSettings(self::ARCHIVE, 'response', [$legacyName]);
        $second = $this->saveSettings(self::ARCHIVE, 'response', [$legacyName]);

        $this->runUpdate();

        $this->assertSame(['Q' . self::QID_SHORT], json_decode($this->getSettings($first)['properties'], true));
        $this->assertSame(['Q' . self::QID_SHORT], json_decode($this->getSettings($second)['properties'], true));
    }

    /**
     * Settings saved by LimeSurvey 7.0.0 to 7.0.4 under old_survey_<sid>_<date> are renamed, their column names stay.
     *
     * @return void
     */
    public function testSettingsUnderOldSurveyNameAreRenamed(): void
    {
        $id = $this->saveSettings('old_survey_987654_20260101000000', 'response', ['Q' . self::QID_SHORT]);

        $this->runUpdate();

        $settings = $this->getSettings($id);
        $this->assertSame(self::ARCHIVE, $settings['tbl_name']);
        $this->assertSame(['Q' . self::QID_SHORT], json_decode($settings['properties'], true));
    }

    /**
     * Misnamed settings are neither renamed nor translated when the response archive already has settings.
     *
     * @return void
     */
    public function testExistingResponseArchiveSettingsAreKept(): void
    {
        $legacyName = self::SID . 'X' . self::GID_2 . 'X' . self::QID_SHORT;
        $existing = $this->saveSettings(self::ARCHIVE, 'response', ['Q' . self::QID_SHORT]);
        $misnamed = $this->saveSettings('old_tokens_987654_20260101000000', 'response', [$legacyName]);

        $this->runUpdate();

        $this->assertSame(self::ARCHIVE, $this->getSettings($existing)['tbl_name']);
        $misnamedSettings = $this->getSettings($misnamed);
        $this->assertSame('old_tokens_987654_20260101000000', $misnamedSettings['tbl_name']);
        $this->assertSame([$legacyName], json_decode($misnamedSettings['properties'], true));
    }

    /**
     * Running the update a second time leaves all settings as the first run left them. Installations that already ran
     * this repair as database version 729 run it again. Covers renamed, translated and kept names and settings.
     *
     * @return void
     */
    public function testSecondRunKeepsRepairedSettings(): void
    {
        $sid = self::SID;
        $shortName = "{$sid}X" . self::GID_2 . "X" . self::QID_SHORT;
        $ids = [
            // Renamed and translated, with an unknown question and an undecidable name that are kept
            $this->saveSettings('old_tokens_987654_20260101000000', 'response', [
                "{$sid}X" . self::GID_1 . "X" . self::QID_MULTI . "2A",
                $shortName,
                "{$sid}X" . self::GID_1 . "X3000001",
                "{$sid}X99003X" . self::QID_MULTI . "2A",
            ]),
            // Misnamed settings of another archive that already has settings: the name is taken in any row order
            $this->saveSettings('old_responses_987654_20260102000000', 'response', ['Q' . self::QID_SHORT]),
            $this->saveSettings('old_survey_987654_20260102000000', 'response', [$shortName]),
            // Encryption status unknown
            $this->saveSettings(self::ARCHIVE . '1', 'response', ['unknown']),
            $this->saveSettings('old_tokens_987654_20260101000000', 'token', ['columns' => ['email' => 'Y']]),
        ];

        $this->runUpdate();
        $afterFirstRun = array_map([$this, 'getSettings'], $ids);
        $this->assertSame(self::ARCHIVE, $afterFirstRun[0]['tbl_name']);
        $this->assertContains('Q' . self::QID_SHORT, json_decode($afterFirstRun[0]['properties'], true));

        $this->runUpdate();

        $this->assertSame($afterFirstRun, array_map([$this, 'getSettings'], $ids));
    }
}
