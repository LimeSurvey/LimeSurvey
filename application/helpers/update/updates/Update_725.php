<?php

namespace LimeSurvey\Helpers\Update;

use Yii;

/**
 * Repairs the answers of ranking questions that Update_709 converted without taking encryption into account
 *
 * Update_709 merged the per-rank columns of a ranking question into one JSON column with SQL only. For encrypted
 * questions it put the separately encrypted item codes into a plain JSON array (an empty ranking became a plain "[]"),
 * and it created the column as JSON, which can't hold encrypted values. Survey activation and saving a response
 * instead store the encrypted JSON array of plain item codes in a text column.
 *
 * This update changes the column of encrypted ranking questions to text, decrypts the item codes and encrypts the
 * whole array again. It also decrypts the item codes of ranking questions whose encryption was turned off after the
 * conversion, and leaves values that are already correct alone, so it can run on any installation.
 */
class Update_725 extends DatabaseUpdateBase
{
    /** @var int Number of responses read at once */
    private const BATCH_SIZE = 1000;

    /**
     * Shortest possible encrypted value: the base64 encoded 16 byte MAC plus at least one byte of data
     */
    private const MIN_ENCRYPTED_LENGTH = 24;

    /**
     * Repairs the ranking answers of all active surveys, one response table at a time
     *
     * A table that can't be repaired is logged and skipped, so it doesn't block the update of the others.
     *
     * @inheritDoc
     * @return void
     */
    #[\Override]
    public function up()
    {
        $rankingQuestions = $this->db->createCommand()
            ->select('q.sid AS sid, q.qid AS qid, q.encrypted AS encrypted')
            ->from('{{questions}} q')
            ->join('{{surveys}} s', 's.sid = q.sid')
            ->where(
                "s.active = 'Y' AND q.parent_qid = 0 AND q." . $this->db->quoteColumnName('type') . " = :type",
                [':type' => 'R']
            )
            ->order('q.sid, q.qid')
            ->queryAll();
        $questionsBySurvey = [];
        foreach ($rankingQuestions as $rankingQuestion) {
            $questionsBySurvey[(int) $rankingQuestion['sid']][(int) $rankingQuestion['qid']] =
                $rankingQuestion['encrypted'] === 'Y';
        }
        foreach ($questionsBySurvey as $surveyId => $questions) {
            try {
                setTransactionBookmark();
                $this->repairTable($surveyId, $questions);
            } catch (\Exception $e) {
                rollBackToTransactionBookmark();
                Yii::log(
                    sprintf(
                        "Could not repair the ranking answers of responses_%d: %s",
                        $surveyId,
                        $e->getMessage()
                    ),
                    \CLogger::LEVEL_ERROR,
                    'application.db.update'
                );
            }
        }
    }

    /**
     * Repairs the column types and the stored answers of the ranking questions of one survey
     *
     * @param int $surveyId ID of the survey
     * @param array<int, bool> $questions Whether each ranking question is encrypted, indexed by question ID
     * @return void
     */
    protected function repairTable(int $surveyId, array $questions)
    {
        $tableName = "{{responses_{$surveyId}}}";
        $table = $this->db->schema->getTable($tableName, true);
        if (!$table) {
            return;
        }
        $columns = [];
        $columnsToConvert = [];
        foreach ($questions as $qid => $encrypted) {
            $columnName = "Q{$qid}";
            if (!isset($table->columns[$columnName])) {
                continue;
            }
            $columns[$columnName] = $encrypted;
            // An encrypted value isn't valid JSON: MySQL and PostgreSQL reject it in a JSON column, and MariaDB in
            // the longtext column with a JSON check that it creates for JSON
            if ($encrypted && strtolower((string) $table->columns[$columnName]->dbType) !== 'text') {
                $columnsToConvert[] = $columnName;
            }
        }
        $this->convertColumnsToText($table, $columnsToConvert);
        foreach ($columns as $columnName => $encrypted) {
            $this->repairColumn($tableName, $columnName, $encrypted);
        }
    }

    /**
     * Changes the given columns of a response table to text with a single statement, so the table is rebuilt once
     *
     * Only MySQL/MariaDB and PostgreSQL need it: on MSSQL, both JSON and text columns are nvarchar(max).
     *
     * @param \CDbTableSchema $table The response table
     * @param string[] $columnNames The columns to change
     * @return void
     */
    protected function convertColumnsToText(\CDbTableSchema $table, array $columnNames)
    {
        if (empty($columnNames)) {
            return;
        }
        $alterations = [];
        switch ($this->db->getDriverName()) {
            case 'mysqli':
            case 'mysql':
                foreach ($columnNames as $columnName) {
                    $alterations[] = 'MODIFY ' . $this->db->quoteColumnName($columnName) . ' TEXT NULL';
                }
                break;
            case 'pgsql':
                foreach ($columnNames as $columnName) {
                    $alterations[] = 'ALTER COLUMN ' . $this->db->quoteColumnName($columnName) . ' TYPE text';
                }
                break;
            default:
                return;
        }
        $this->db->createCommand('ALTER TABLE ' . $table->rawName . ' ' . implode(', ', $alterations))->execute();
        $this->db->schema->getTable($table->name, true);
    }

    /**
     * Repairs the stored answers of one ranking question, reading the responses in batches
     *
     * @param string $tableName The response table name, with the {{ }} prefix placeholder
     * @param string $columnName The column of the ranking question
     * @param bool $encrypted Whether the question is encrypted
     * @return void
     */
    protected function repairColumn(string $tableName, string $columnName, bool $encrypted)
    {
        $quotedColumn = $this->db->quoteColumnName($columnName);
        $lastId = 0;
        do {
            $rows = $this->db->createCommand()
                ->select(['id', "{$columnName} AS rankingvalue"])
                ->from($tableName)
                ->where("id > :lastid AND {$quotedColumn} IS NOT NULL", [':lastid' => $lastId])
                ->order('id')
                ->limit(self::BATCH_SIZE)
                ->queryAll();
            foreach ($rows as $row) {
                $lastId = (int) $row['id'];
                $repairedValue = $this->repairValue((string) $row['rankingvalue'], $encrypted);
                if ($repairedValue !== null) {
                    $this->db->createCommand()->update(
                        $tableName,
                        [$columnName => $repairedValue],
                        'id = :id',
                        [':id' => $lastId]
                    );
                }
            }
        } while (count($rows) === self::BATCH_SIZE);
    }

    /**
     * Returns the repaired value of a stored ranking answer, or null if it doesn't need a change
     *
     * Only a plain JSON array can need a repair: encrypted item codes in it are decrypted, and for an encrypted
     * question the whole array is encrypted. Anything else, like a value that is already encrypted as a whole, is
     * left alone.
     *
     * @param string $value The stored ranking answer
     * @param bool $encrypted Whether the question is encrypted
     * @return string|null The repaired value, or null if the stored value stays as it is
     */
    protected function repairValue(string $value, bool $encrypted)
    {
        $codes = json_decode($value, true);
        if (!is_array($codes) || !array_is_list($codes)) {
            return null;
        }
        $changed = false;
        foreach ($codes as $index => $code) {
            $decryptedCode = $this->decryptCode($code);
            if ($decryptedCode !== null) {
                $codes[$index] = $decryptedCode;
                $changed = true;
            }
        }
        if ($encrypted) {
            // Without the sodium library, encrypt() returns the value unchanged: don't write it again on every run
            $repairedValue = Yii::app()->sodium->encrypt(json_encode($codes));
            return $repairedValue === $value ? null : $repairedValue;
        }
        return $changed ? json_encode($codes) : null;
    }

    /**
     * Returns the decrypted item code if the given item is an encrypted value, or null if it isn't
     *
     * @param mixed $code An item of the stored JSON array
     * @return string|null The decrypted item code, or null if the item isn't encrypted
     */
    protected function decryptCode($code)
    {
        // Item codes are short, so only try to decrypt what can be an encrypted value
        if (!is_string($code) || strlen($code) < self::MIN_ENCRYPTED_LENGTH) {
            return null;
        }
        try {
            $decryptedCode = Yii::app()->sodium->decrypt($code);
        } catch (\Throwable $e) {
            return null;
        }
        return ($decryptedCode !== '' && $decryptedCode !== $code) ? $decryptedCode : null;
    }
}
