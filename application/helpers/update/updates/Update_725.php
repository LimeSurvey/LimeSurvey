<?php

namespace LimeSurvey\Helpers\Update;

/**
 * Converts questions of the legacy Slider type '^' to Multiple numerical input questions with slider layout
 *
 * PHPSurveyor offered the Slider type from October 2005 until January 2006. Its questions were still shown until
 * June 2008, then nothing rendered them any more. Update_143 did not convert their answers to subquestions,
 * so they are still stored as answers, and the slider settings are question attributes that are no longer defined.
 * The label set that held the texts above the sliders was unlinked from the question by Update_143 and is not
 * migrated. Responses are not converted.
 */
class Update_725 extends DatabaseUpdateBase
{
    /** @var string Type code of the legacy Slider question */
    public const LEGACY_TYPE = '^';

    /** @var int Number of questions whose attributes are inserted in one query */
    private const BATCH_SIZE = 200;

    /** @var string[] Attributes of the legacy Slider question */
    private const LEGACY_ATTRIBUTES = ['minimum_value', 'maximum_value', 'default_value', 'answer_width'];

    /** @var string[] Attributes this update writes for each converted question */
    private const NEW_ATTRIBUTES = [
        'slider_layout',
        'slider_min',
        'slider_max',
        'slider_default',
        'slider_default_set',
        'slider_accuracy',
        'label_input_columns',
    ];

    /**
     * @inheritDoc
     */
    #[\Override]
    public function up()
    {
        // The question type changes last: if a run stops earlier, the next run finds the same questions again.
        $this->convertAnswersToSubquestions();
        $this->convertAttributes();
        $this->deleteLegacyAnswers();
        // update() binds the new values as :type and :question_theme_name, the condition needs another name
        $this->db->createCommand()->update(
            '{{questions}}',
            ['type' => 'K', 'question_theme_name' => 'multiplenumeric'],
            'type = :legacyType AND parent_qid = 0',
            [':legacyType' => self::LEGACY_TYPE]
        );
    }

    /**
     * Creates a subquestion with its texts for each answer of a legacy Slider question
     *
     * An answer whose code already exists as a subquestion of the same question is skipped.
     * If two answers have the same code, only the one with the lowest aid is used.
     *
     * @return void
     */
    private function convertAnswersToSubquestions()
    {
        $firstAnswerOfCode = "a.aid = (SELECT MIN(a2.aid) FROM {{answers}} a2"
            . " WHERE a2.qid = a.qid AND a2.code = a.code AND a2.scale_id = 0)";
        $this->db->createCommand(
            "INSERT INTO {{questions}}"
            . " (parent_qid, sid, gid, type, title, other, encrypted, question_order, scale_id, same_default, relevance, same_script)"
            . " SELECT q.qid, q.sid, q.gid, 'K', a.code, 'N', 'N', a.sortorder, 0, 0, '1', 0"
            . " FROM {{answers}} a"
            . " JOIN {{questions}} q ON q.qid = a.qid"
            . " WHERE q.type = :legacyType AND q.parent_qid = 0 AND a.scale_id = 0 AND $firstAnswerOfCode"
            . " AND NOT EXISTS (SELECT 1 FROM {{questions}} sq WHERE sq.parent_qid = q.qid AND sq.title = a.code)"
        )->execute([':legacyType' => self::LEGACY_TYPE]);

        $this->db->createCommand(
            "INSERT INTO {{question_l10ns}} (qid, question, help, language)"
            . " SELECT sq.qid, al.answer, '', al.language"
            . " FROM {{questions}} sq"
            . " JOIN {{questions}} q ON q.qid = sq.parent_qid"
            . " JOIN {{answers}} a ON a.qid = q.qid AND a.code = sq.title AND a.scale_id = 0"
            . " JOIN {{answer_l10ns}} al ON al.aid = a.aid"
            . " WHERE q.type = :legacyType AND q.parent_qid = 0 AND $firstAnswerOfCode"
            . " AND NOT EXISTS (SELECT 1 FROM {{question_l10ns}} ql WHERE ql.qid = sq.qid AND ql.language = al.language)"
        )->execute([':legacyType' => self::LEGACY_TYPE]);
    }

    /**
     * Replaces the legacy attributes of the Slider questions with the slider attributes of Multiple numerical input
     *
     * @return void
     */
    private function convertAttributes()
    {
        $legacyQuestions = "SELECT qid FROM {{questions}} WHERE type = :legacyType AND parent_qid = 0";
        // Attributes from an earlier run that stopped before the question type changed
        $this->db->createCommand()->delete(
            '{{question_attributes}}',
            ['and', ['in', 'attribute', self::NEW_ATTRIBUTES], "qid IN ($legacyQuestions)"],
            [':legacyType' => self::LEGACY_TYPE]
        );

        $reader = $this->db->createCommand()
            ->select('q.qid, qa.attribute, qa.value')
            ->from('{{questions}} q')
            ->leftJoin(
                '{{question_attributes}} qa',
                ['and', 'qa.qid = q.qid', ['in', 'qa.attribute', self::LEGACY_ATTRIBUTES]]
            )
            ->where('q.type = :legacyType AND q.parent_qid = 0', [':legacyType' => self::LEGACY_TYPE])
            ->order('q.qid, qa.qaid')
            ->query();
        $rows = [];
        $questionCount = 0;
        $currentQid = null;
        $legacyValues = [];
        foreach ($reader as $row) {
            $qid = (int) $row['qid'];
            if ($qid !== $currentQid) {
                if ($currentQid !== null) {
                    $rows = array_merge($rows, $this->buildAttributeRows($currentQid, $legacyValues));
                    if (++$questionCount % self::BATCH_SIZE === 0) {
                        $this->insertAttributeRows($rows);
                        $rows = [];
                    }
                }
                $currentQid = $qid;
                $legacyValues = [];
            }
            // The first row wins if an attribute is stored more than once (e.g. for several languages)
            if ($row['attribute'] !== null && !array_key_exists($row['attribute'], $legacyValues)) {
                $legacyValues[$row['attribute']] = $row['value'];
            }
        }
        if ($currentQid !== null) {
            $rows = array_merge($rows, $this->buildAttributeRows($currentQid, $legacyValues));
        }
        $this->insertAttributeRows($rows);

        $this->db->createCommand()->delete(
            '{{question_attributes}}',
            ['and', ['in', 'attribute', self::LEGACY_ATTRIBUTES], "qid IN ($legacyQuestions)"],
            [':legacyType' => self::LEGACY_TYPE]
        );
    }

    /**
     * Returns the rows of the new attributes of one question, for insertion into the question attributes table
     *
     * @param int $qid Question ID
     * @param array<string, string|null> $legacyValues Legacy attribute values, indexed by attribute name
     * @return array<int, array<string, int|string>>
     */
    private function buildAttributeRows(int $qid, array $legacyValues): array
    {
        $rows = [];
        foreach (self::getSliderAttributes($legacyValues) as $attribute => $value) {
            $rows[] = ['qid' => $qid, 'attribute' => $attribute, 'value' => $value, 'language' => ''];
        }
        return $rows;
    }

    /**
     * Inserts question attribute rows in one query
     *
     * @param array<int, array<string, int|string>> $rows
     * @return void
     */
    private function insertAttributeRows(array $rows)
    {
        if (empty($rows)) {
            return;
        }
        $this->db->getCommandBuilder()->createMultipleInsertCommand('{{question_attributes}}', $rows)->execute();
    }

    /**
     * Maps the attributes of a legacy Slider question to the slider attributes of Multiple numerical input
     *
     * Missing, empty or non-numeric legacy values get the defaults of the old slider: minimum 0, maximum 50,
     * initial value 0 and an answer text column of 20% of the row. The initial value is kept inside the range,
     * as the old slider did. It is always set, because the old slider saved its value even when it was not moved.
     *
     * @param array<string, string|null> $legacyValues Legacy attribute values, indexed by attribute name
     * @return array<string, string> New attribute values, indexed by attribute name
     */
    public static function getSliderAttributes(array $legacyValues): array
    {
        $minimum = self::getIntegerValue($legacyValues['minimum_value'] ?? null, 0);
        $maximum = self::getIntegerValue($legacyValues['maximum_value'] ?? null, 50);
        $default = self::getIntegerValue($legacyValues['default_value'] ?? null, 0);
        if ($minimum <= $maximum) {
            $default = max($minimum, min($maximum, $default));
        }
        $answerWidth = self::getIntegerValue($legacyValues['answer_width'] ?? null, 20);
        // The width was a percentage of the row, label_input_columns counts columns of a 12-column grid
        $labelColumns = max(1, min(11, (int) round($answerWidth * 12 / 100)));
        return [
            'slider_layout' => '1',
            'slider_min' => (string) $minimum,
            'slider_max' => (string) $maximum,
            'slider_default' => (string) $default,
            'slider_default_set' => '1',
            'slider_accuracy' => '1',
            'label_input_columns' => (string) $labelColumns,
        ];
    }

    /**
     * Returns a legacy attribute value as an integer, as the old slider read it with parseInt()
     *
     * @param string|null $value Stored value
     * @param int $default Value used when the stored value is missing, empty or not numeric
     * @return int
     */
    private static function getIntegerValue(?string $value, int $default): int
    {
        $value = trim((string) $value);
        if (!is_numeric($value)) {
            return $default;
        }
        return (int) $value;
    }

    /**
     * Deletes the answers of the legacy Slider questions, after they were converted to subquestions
     *
     * @return void
     */
    private function deleteLegacyAnswers()
    {
        $legacyAnswers = "SELECT a.aid FROM {{answers}} a JOIN {{questions}} q ON q.qid = a.qid"
            . " WHERE q.type = :legacyType AND q.parent_qid = 0";
        $this->db->createCommand()->delete(
            '{{answer_l10ns}}',
            "aid IN ($legacyAnswers)",
            [':legacyType' => self::LEGACY_TYPE]
        );
        $this->db->createCommand()->delete(
            '{{answers}}',
            "qid IN (SELECT qid FROM {{questions}} WHERE type = :legacyType AND parent_qid = 0)",
            [':legacyType' => self::LEGACY_TYPE]
        );
    }
}
