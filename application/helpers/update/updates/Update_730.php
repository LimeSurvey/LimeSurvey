<?php

namespace LimeSurvey\Helpers\Update;

/**
 * Repairs the settings of archived response tables, so that restoring or importing an archive made before
 * LimeSurvey 7.0.5 knows which answers are encrypted and doesn't encrypt them a second time.
 *
 * - LimeSurvey 6.6.0 to 6.16.x saved the settings of the response archive under the name of the participant archive
 *   (old_tokens_<sid>_<date>), and LimeSurvey 7.0.0 to 7.0.4 under old_survey_<sid>_<date>. They are renamed to the
 *   name of the response archive, which also keeps the data integrity check from deleting them as orphans.
 * - Update_700 renamed the columns of archived response tables (123X4X56SQ001 to Q56_S78) but not the encrypted
 *   columns listed in their settings. Encryption is a question setting and LimeSurvey 6 listed every column of an
 *   encrypted question, so a legacy name is replaced by all columns of its question in the archived table. This
 *   doesn't depend on the current subquestions, which may have been changed since Update_700 ran. A name that fits
 *   several questions of the archive is resolved with the groups of the archived question table (since LimeSurvey
 *   6.15.0), never with the current groups; without archived questions, the name is kept.
 *
 * Running it again on repaired settings leaves them as they are: some installations already ran this repair as
 * database version 729.
 */
class Update_730 extends DatabaseUpdateBase
{
    /** @var int Number of archive settings whose archived tables' columns are read with one query */
    private const TABLE_CHUNK_SIZE = 50;

    /**
     * Renames the misnamed settings of archived response tables and translates their legacy encrypted column names.
     *
     * @return void
     * @throws \CException If a database query fails
     */
    #[\Override]
    public function up()
    {
        $this->renameMisnamedResponseSettings();
        $this->translateLegacyEncryptedColumns();
    }

    /**
     * Renames response archive settings saved under old_tokens_<sid>_<date> or old_survey_<sid>_<date> to
     * old_responses_<sid>_<date>, unless settings with that name already exist.
     * There is one settings row per archived table, and only the misnamed ones are updated.
     *
     * @return void
     * @throws \CException If a database query fails
     */
    private function renameMisnamedResponseSettings(): void
    {
        $rows = $this->db->createCommand()
            ->select('id, tbl_name')
            ->from('{{archived_table_settings}}')
            ->where("tbl_type = 'response'")
            ->queryAll();
        $responseTableNames = array_fill_keys(array_column($rows, 'tbl_name'), true);
        foreach ($rows as $row) {
            if (!preg_match('/^old_(?:tokens|survey)_(\d+_\d+)$/', (string) $row['tbl_name'], $matches)) {
                continue;
            }
            $newName = "old_responses_{$matches[1]}";
            if (isset($responseTableNames[$newName])) {
                continue;
            }
            $this->db->createCommand()->update(
                '{{archived_table_settings}}',
                ['tbl_name' => $newName],
                'id = :id',
                [':id' => $row['id']]
            );
            $responseTableNames[$newName] = true;
        }
    }

    /**
     * Replaces the legacy (SGQA) column names in the encrypted columns of response archive settings by the columns
     * of their question in the archived table. Names that are still columns of the table, or whose question can't be
     * determined, are kept. The settings are processed in chunks: one query reads the columns of the chunk's archived
     * response and question tables. Only an archive with a legacy name that fits several of its questions needs one
     * more query, on its archived question table.
     *
     * @return void
     * @throws \CException If a database query fails
     */
    private function translateLegacyEncryptedColumns(): void
    {
        $rows = $this->db->createCommand()
            ->select('id, tbl_name, properties')
            ->from('{{archived_table_settings}}')
            ->where("tbl_type = 'response'")
            ->queryAll();
        $pending = [];
        foreach ($rows as $row) {
            if (!preg_match('/^old_responses_(\d+_\d+)$/', (string) $row['tbl_name'], $matches)) {
                continue;
            }
            $encryptedColumns = json_decode((string) $row['properties'], true);
            if (!is_array($encryptedColumns) || !preg_grep('/^\d+X\d+X\d/', array_filter($encryptedColumns, 'is_string'))) {
                continue;
            }
            $row['tableName'] = $this->db->tablePrefix . $row['tbl_name'];
            // Archived with the response table since LimeSurvey 6.15.0, with the groups the questions had then
            $row['questionTableName'] = $this->db->tablePrefix . "old_questions_{$matches[1]}";
            $row['encryptedColumns'] = $encryptedColumns;
            // Indexed by ID: several settings rows may name the same table
            $pending[$row['id']] = $row;
        }
        unset($rows);

        foreach (array_chunk($pending, self::TABLE_CHUNK_SIZE, true) as $chunk) {
            $columnsByTable = $this->getColumnsOfTables(array_unique(array_merge(
                array_column($chunk, 'tableName'),
                array_column($chunk, 'questionTableName')
            )));
            foreach ($chunk as $row) {
                if (empty($columnsByTable[$row['tableName']])) {
                    continue;
                }
                $columnsByQid = $this->groupColumnsByQid($columnsByTable[$row['tableName']]);
                $legacyCandidates = $this->getLegacyCandidates($row['encryptedColumns'], $columnsByTable[$row['tableName']], $columnsByQid);
                $archivedGroups = $this->getArchivedQuestionGroups(
                    $legacyCandidates,
                    isset($columnsByTable[$row['questionTableName']]) ? $row['questionTableName'] : null
                );
                $translated = [];
                foreach ($row['encryptedColumns'] as $index => $encryptedColumn) {
                    $qid = isset($legacyCandidates[$index])
                        ? $this->resolveQuestionId($legacyCandidates[$index], $archivedGroups)
                        : null;
                    if ($qid === null) {
                        $translated[] = $encryptedColumn;
                        continue;
                    }
                    foreach ($columnsByQid[$qid] as $column) {
                        $translated[] = $column;
                    }
                }
                $translated = array_values(array_unique($translated, SORT_REGULAR));
                if ($translated !== $row['encryptedColumns']) {
                    $this->db->createCommand()->update(
                        '{{archived_table_settings}}',
                        ['properties' => json_encode($translated)],
                        'id = :id',
                        [':id' => $row['id']]
                    );
                }
            }
        }
    }

    /**
     * Groups the columns of an archived response table by the ID of their question (Q56, Q56_S78, Q56_Cother, ...).
     *
     * @param string[] $columns Column names of the archived table
     * @return array<string,string[]> Column names indexed by question ID
     */
    private function groupColumnsByQid(array $columns): array
    {
        $columnsByQid = [];
        foreach ($columns as $column) {
            if (preg_match('/^Q(\d+)(?:_|$)/', $column, $matches)) {
                $columnsByQid[$matches[1]][] = $column;
            }
        }
        return $columnsByQid;
    }

    /**
     * Returns the candidate questions of the legacy names among the encrypted columns. The question ID in a legacy
     * name is followed by the subquestion code, which may start with a digit, so every leading number that is a
     * question of the archived table is a candidate. Names that are still columns of the table are not legacy names.
     *
     * @param array $encryptedColumns Encrypted column names stored in the archive settings
     * @param string[] $columns Column names of the archived table
     * @param array<string,string[]> $columnsByQid Column names of the archived table indexed by question ID
     * @return array<int|string,array{gid:int,qids:string[]}> Group ID and candidate question IDs, indexed like the
     *     encrypted columns, for the legacy names only
     */
    private function getLegacyCandidates(array $encryptedColumns, array $columns, array $columnsByQid): array
    {
        $isColumn = array_fill_keys($columns, true);
        $legacyCandidates = [];
        foreach ($encryptedColumns as $index => $encryptedColumn) {
            if (
                !is_string($encryptedColumn)
                || isset($isColumn[$encryptedColumn])
                || !preg_match('/^\d+X(\d+)X(\d+)/', $encryptedColumn, $matches)
            ) {
                continue;
            }
            $qids = [];
            for ($length = strlen($matches[2]); $length > 0; $length--) {
                $qid = substr($matches[2], 0, $length);
                if (isset($columnsByQid[$qid])) {
                    $qids[] = $qid;
                }
            }
            $legacyCandidates[$index] = ['gid' => (int) $matches[1], 'qids' => $qids];
        }
        return $legacyCandidates;
    }

    /**
     * Returns the question a legacy name belongs to: the only candidate, or among several the only one that was in the
     * group of the legacy name when the survey was deactivated. Doesn't guess otherwise, e.g. for archives without
     * archived questions (before LimeSurvey 6.15.0): the current groups may have changed since, and marking unencrypted
     * columns as encrypted would make restoring the archive fail.
     *
     * @param array{gid:int,qids:string[]} $candidates Group ID and candidate question IDs of the legacy name
     * @param array<int,int> $archivedGroups Group IDs at deactivation, indexed by question ID
     * @return string|null Question ID, or null if it can't be determined
     */
    private function resolveQuestionId(array $candidates, array $archivedGroups): ?string
    {
        if (count($candidates['qids']) <= 1) {
            return $candidates['qids'][0] ?? null;
        }
        $inGroup = array_filter($candidates['qids'], function ($qid) use ($candidates, $archivedGroups) {
            return ($archivedGroups[(int) $qid] ?? null) === $candidates['gid'];
        });
        return count($inGroup) === 1 ? (string) reset($inGroup) : null;
    }

    /**
     * Returns the groups the ambiguous candidates had when the survey was deactivated, read from the archived
     * question table with one query. Archives without ambiguous legacy names or without archived questions need none.
     *
     * @param array<int|string,array{gid:int,qids:string[]}> $legacyCandidates Candidates of the legacy names
     * @param string|null $questionTableName Archived question table, including the table prefix, null if there is none
     * @return array<int,int> Group IDs indexed by question ID
     * @throws \CException If a database query fails
     */
    private function getArchivedQuestionGroups(array $legacyCandidates, ?string $questionTableName): array
    {
        $ambiguousQids = [];
        foreach ($legacyCandidates as $candidates) {
            if (count($candidates['qids']) > 1) {
                $ambiguousQids = array_merge($ambiguousQids, array_map('intval', $candidates['qids']));
            }
        }
        if ($questionTableName === null || empty($ambiguousQids)) {
            return [];
        }
        $rows = $this->db->createCommand()
            ->select('qid, gid')
            ->from($questionTableName)
            ->where(['and', 'parent_qid = 0', ['in', 'qid', array_values(array_unique($ambiguousQids))]])
            ->queryAll();
        $archivedGroups = [];
        foreach ($rows as $row) {
            $archivedGroups[(int) $row['qid']] = (int) $row['gid'];
        }
        return $archivedGroups;
    }

    /**
     * Returns the column names of the given tables with one query on the information schema.
     *
     * @param string[] $tableNames Table names, including the table prefix
     * @return array<string,string[]> Column names indexed by table name
     * @throws \CException If a database query fails
     */
    private function getColumnsOfTables(array $tableNames): array
    {
        switch ($this->db->getDriverName()) {
            case 'mysql':
            case 'mysqli':
                $databaseCondition = 'TABLE_SCHEMA = DATABASE()';
                break;
            case 'pgsql':
                $databaseCondition = 'TABLE_CATALOG = current_database() AND TABLE_SCHEMA = current_schema()';
                break;
            case 'sqlsrv':
            case 'mssql':
            case 'dblib':
                $databaseCondition = 'TABLE_CATALOG = db_name() AND TABLE_SCHEMA = SCHEMA_NAME()';
                break;
            default:
                return [];
        }
        // Unquoted identifiers: the query builder would quote them, which doesn't match PostgreSQL's lowercase names
        $placeholders = [];
        $params = [];
        foreach (array_values($tableNames) as $index => $tableName) {
            $placeholders[] = ":table{$index}";
            $params[":table{$index}"] = $tableName;
        }
        $rows = $this->db->createCommand(
            'SELECT TABLE_NAME AS tablename, COLUMN_NAME AS columnname FROM information_schema.columns'
            . " WHERE {$databaseCondition} AND TABLE_NAME IN (" . implode(', ', $placeholders) . ')'
        )->queryAll(true, $params);
        $columnsByTable = [];
        foreach ($rows as $row) {
            $columnsByTable[$row['tablename']][] = $row['columnname'];
        }
        return $columnsByTable;
    }
}
