<?php

namespace ls\tests\unit\helpers;

use LimeSurvey\Helpers\Update\Update_723;
use ls\tests\TestBaseClass;
use Yii;

/**
 * Tests that Update_723 repairs the settings of response archives made before LimeSurvey 7.0.5: misnamed settings
 * are renamed to the response archive's name, and legacy encrypted column names are replaced by the columns of their
 * question in the archived table.
 * The update runs on all archive settings of the database, so the settings that existed before a test are restored
 * afterwards (a transaction wouldn't help on MyISAM tables).
 */
class Update723ArchivedResponseSettingsTest extends TestBaseClass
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

    /** @var array[] Archive settings that existed before the test, indexed by ID */
    private $existingSettings = [];

    /**
     * Remembers the existing archive settings, creates the archived response table and adds the questions of the test.
     * The deleted subquestion has a column in the archived table, but no question row.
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
        $db->schema->refresh();

        $questions = [
            [self::QID_MULTI, 0, self::GID_1, 'Q', 'Multi'],
            [self::QID_SUB_2A, self::QID_MULTI, self::GID_1, 'T', '2A'],
            [self::QID_SHORT, 0, self::GID_2, 'S', 'Short'],
        ];
        switchMSSQLIdentityInsert('questions', true);
        foreach ($questions as $order => [$qid, $parentQid, $gid, $type, $title]) {
            $db->createCommand()->insert('{{questions}}', [
                'qid' => $qid,
                'parent_qid' => $parentQid,
                'sid' => self::SID,
                'gid' => $gid,
                'type' => $type,
                'title' => $title,
                'question_order' => $order,
            ]);
        }
        switchMSSQLIdentityInsert('questions', false);
    }

    /**
     * Restores the archive settings that existed before the test, removes the test data and drops the archived
     * response table.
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
        $db->createCommand()->delete('{{questions}}', 'sid = :sid', [':sid' => self::SID]);
        $db->createCommand()->dropTable('{{' . self::ARCHIVE . '}}');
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
        (new Update_723(Yii::app()->db, ''))->up();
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
     * A legacy name that fits several questions of the archived table is kept when the group in the name doesn't
     * decide (e.g. the question was moved to another group since): guessing wrong would mark plain columns encrypted.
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
}
