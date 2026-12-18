<?php

namespace LimeSurvey\Models\Services\SurveyStatistics\Charts\Questions\Processors;

use CDbConnection;
use InvalidArgumentException;
use LimeSurvey\Libraries\Api\Command\V1\SurveyResponses\CompletionFilter;
use LimeSurvey\Models\Services\ResponseFilters\NumericRangeSql;
use Exception;
use LSActiveRecord;
use PDO;
use LimeSurvey\Models\Services\ResponseFilters\ResolvedFilter;
use LimeSurvey\Models\Services\ResponseFilters\ResponseFilterSqlBuilder;
use LimeSurvey\Models\Services\SurveyStatistics\ResponseConditionValues;
use LimeSurvey\Models\Services\SurveyStatistics\StatisticsResponseFilters;
use Response;
use SurveyDynamic;

/**
 * Collects every aggregate needed for survey statistics and executes them
 * as conditional aggregates over a single scan of the responses table.
 *
 * Usage is two-phased:
 *  1. Registration: countValue()/countBlank()/countNonEmpty()/countTotal()
 *     each return an alias for the requested aggregate (deduplicated).
 *  2. execute() runs the merged SELECT (chunked only when the expression
 *     list is very large), after which value($alias) returns the count.
 *
 *  @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 */
final class ResponseAggregateBatch
{
    /** Hard cap of SELECT expressions per query to bound per-row CASE cost */
    public const MAX_EXPRESSIONS_PER_QUERY = 1500;

    private const MAX_MEDIANS_PER_QUERY = 100;
    private const MAX_PARAMS_PER_QUERY = 2000;

    private const MAX_DAY_COUNTS_PER_QUERY = 50;

    private const KIND_VALUE = 'value';
    private const KIND_JSON_ELEMENT = 'jsonElement';
    private const KIND_BLANK = 'blank';
    private const KIND_NON_EMPTY = 'nonEmpty';
    private const KIND_ANY_NON_EMPTY = 'anyNonEmpty';
    private const KIND_NUMERIC = 'numeric';
    private const KIND_TOTAL = 'total';
    private const KIND_SUM = 'sum';
    private const KIND_SUM_SQUARES = 'sumSquares';
    private const KIND_MIN = 'min';
    private const KIND_MAX = 'max';

    /** Plain decimal test for numeric answers stored in text columns */
    private const NUMERIC_PATTERN = NumericRangeSql::PATTERN;
    /** What TRY_CAST(... AS DECIMAL) accepts: surrounding spaces, a sign, "1." and ".5" */
    private const SQL_SERVER_NUMERIC_PATTERN = '^\s*[+-]?([0-9]+\.?[0-9]*|\.[0-9]+)\s*$';

    /** Separator joining the columns of a multi-field aggregate into one field key */
    private const FIELD_SEPARATOR = "\x1E";

    private int $surveyId;

    /** @var StatisticsResponseFilters|null */
    private $filters;

    /** @var ResolvedFilter[] The filter the user built in the modal, resolved. */
    private array $resolvedFilters;

    private ResponseFilterSqlBuilder $filterSqlBuilder;

    /** @var array<string, array{kind: string, field: string, value: string, numeric?: bool}> alias => request */
    private array $requests = [];

    /**
     * Median cannot be expressed as a one-scan conditional aggregate, so these
     * run as one ordered LIMIT/OFFSET query per field after the main pass.
     *
     * @var array<string, array{field: string, countAlias: string, numeric?: bool}> alias => request
     */
    private array $medianRequests = [];

    /**
     * Per-day counts need a GROUP BY, so like medians they run as separate
     * grouped queries after the main pass.
     *
     * @var array<string, string> alias => field
     */
    private array $dayCountRequests = [];

    /** @var array<string, string> dedup key => alias */
    private array $aliasIndex = [];

    /**
     * @var array<string, int|float|array<string, int>> alias => count, fractional
     * sum for KIND_SUM, or a 'Y-m-d' => count map for countByDay()
     */
    private array $results = [];

    private bool $executed = false;

    /** @var array<string, true>|null Response columns whose values are encrypted at rest */
    private ?array $encryptedFields = null;

    /**
     * @param ResolvedFilter[] $resolvedFilters
     */
    public function __construct(
        int $surveyId,
        ?StatisticsResponseFilters $filters = null,
        array $resolvedFilters = []
    ) {
        $this->surveyId = $surveyId;
        $this->filters = $filters;
        $this->resolvedFilters = $resolvedFilters;
        $this->filterSqlBuilder = new ResponseFilterSqlBuilder($surveyId);
    }

    /**
     * Count of rows where the column equals the given value.
     */
    public function countValue(string $field, string $value): string
    {
        return $this->register(self::KIND_VALUE, $field, $value);
    }

    /**
     * Count of rows where the JSON-array column holds the given value at the
     * given zero-based position (rankings store the whole answer as one JSON
     * array of codes, the element index being the rank).
     */
    public function countJsonArrayValue(string $field, int $position, string $value): string
    {
        return $this->register(
            self::KIND_JSON_ELEMENT,
            $field . self::FIELD_SEPARATOR . $position,
            $value
        );
    }

    /**
     * Count of rows where the column is NULL or empty.
     */
    public function countBlank(string $field, bool $numericColumn = false): string
    {
        return $this->register(self::KIND_BLANK, $field, '', $numericColumn);
    }

    /**
     * Count of rows where the column is neither NULL nor empty.
     */
    public function countNonEmpty(string $field, bool $numericColumn = false): string
    {
        return $this->register(self::KIND_NON_EMPTY, $field, '', $numericColumn);
    }

    /**
     * Count of rows where at least one of the given columns is neither NULL
     * nor empty
     *
     * @param string[] $fields
     */
    public function countAnyNonEmpty(array $fields): string
    {
        return $this->register(self::KIND_ANY_NON_EMPTY, implode(self::FIELD_SEPARATOR, $fields), '');
    }

    /**
     * Smallest numeric value in a column (empty cells ignored).
     */
    public function minValue(string $field, bool $numericColumn = false): string
    {
        return $this->register(self::KIND_MIN, $field, '', $numericColumn);
    }

    /**
     * Largest numeric value in a column (empty cells ignored).
     */
    public function maxValue(string $field, bool $numericColumn = false): string
    {
        return $this->register(self::KIND_MAX, $field, '', $numericColumn);
    }

    /**
     * Count of rows whose cell holds a numeric value. For numeric columns this
     * equals countNonEmpty(); for text columns non-numeric cells are excluded.
     * Use as the denominator of mean/variance so junk cells cannot skew them.
     */
    public function countNumeric(string $field, bool $numericColumn = false): string
    {
        return $this->register(self::KIND_NUMERIC, $field, '', $numericColumn);
    }

    public function medianValue(string $field, bool $numericColumn = false): string
    {
        $key = 'median' . "\x1F" . $field . "\x1F" . ($numericColumn ? 'n' : '');
        if (isset($this->aliasIndex[$key])) {
            return $this->aliasIndex[$key];
        }

        $alias = 'm' . count($this->medianRequests);
        $this->aliasIndex[$key] = $alias;
        $this->medianRequests[$alias] = [
            'field' => $field,
            'numeric' => $numericColumn,
            'countAlias' => $this->countNumeric($field, $numericColumn),
        ];

        return $alias;
    }

    /**
     * Register a count of answers per calendar day of a date column.
     *
     * @param string $field The response column
     * @return string Alias to read the result with, as [day => count]
     */
    public function countByDay(string $field): string
    {
        $key = 'day' . "\x1F" . $field;
        if (isset($this->aliasIndex[$key])) {
            return $this->aliasIndex[$key];
        }

        $alias = 'd' . count($this->dayCountRequests);
        $this->aliasIndex[$key] = $alias;
        $this->dayCountRequests[$alias] = $field;

        return $alias;
    }

    /**
     * Total row count (with the response filters applied).
     */
    public function countTotal(): string
    {
        return $this->register(self::KIND_TOTAL, '', '');
    }

    /**
     * Sum of the numeric values in a column (non-numeric/empty cells count as
     * 0). Combined with countNonEmpty() this yields a column mean. The result
     * preserves up to 4 decimal places, so fractional answers (e.g. 1.5) are
     * not lost.
     */
    public function sumValues(string $field, bool $numericColumn = false): string
    {
        return $this->register(self::KIND_SUM, $field, '', $numericColumn);
    }

    /**
     * Sum of the squared numeric values in a column (non-numeric/empty cells
     * count as 0). Combined with sumValues() and countNonEmpty() this yields
     * the population variance/standard deviation without a second scan.
     */
    public function sumSquares(string $field, bool $numericColumn = false): string
    {
        return $this->register(self::KIND_SUM_SQUARES, $field, '', $numericColumn);
    }

    /**
     * Execute all registered aggregates over the responses table.
     */
    public function execute(): void
    {
        if ($this->executed) {
            return;
        }

        $db = $this->getDb();
        $table = $db->quoteTableName('{{responses_' . $this->surveyId . '}}');
        [$where, $whereParams] = $this->buildWhere();

        $plainRequests = [];
        $encryptedRequests = [];
        foreach ($this->requests as $alias => $request) {
            if ($this->requestUsesEncryptedField($request)) {
                $encryptedRequests[$alias] = $request;
            } else {
                $plainRequests[$alias] = $request;
            }
        }

        foreach (array_chunk($plainRequests, self::MAX_EXPRESSIONS_PER_QUERY, true) as $chunk) {
            $selects = [];
            foreach ($chunk as $alias => $request) {
                $selects[] = $this->buildExpression($db, $request)
                    . ' AS ' . $db->quoteColumnName($alias);
            }

            $sql = 'SELECT ' . implode(', ', $selects) . ' FROM ' . $table . $where;
            $row = $db->createCommand($sql)->queryRow(true, $whereParams) ?: [];

            foreach (array_keys($chunk) as $alias) {
                $value = $row[$alias] ?? 0;
                // Counts come back as whole numbers; KIND_SUM may be fractional.
                // "+ 0" yields an int or float, preserving decimal precision.
                $this->results[$alias] = is_numeric($value) ? $value + 0 : 0;
            }
        }

        if ($encryptedRequests !== []) {
            $this->executeEncrypted($db, $table, $where, $whereParams, $encryptedRequests);
        }

        $this->executeMedians($db, $table);
        $this->executeDayCounts($db, $table);

        $this->executed = true;
    }

    /**
     * Per-day counts via one GROUP BY sub-select per field
     *
     * @param CDbConnection $db
     * @param string $table The quoted response table
     */
    private function executeDayCounts(CDbConnection $db, string $table): void
    {
        $selects = [];
        $params = [];
        foreach ($this->dayCountRequests as $alias => $field) {
            $this->results[$alias] = [];
            [$filterWhere, $filterParams] = $this->buildWhere();
            $col = $db->quoteColumnName($field);
            $where = $filterWhere === '' ? " WHERE $col IS NOT NULL" : "$filterWhere AND $col IS NOT NULL";
            $selects[] = 'SELECT ' . $db->quoteValue($alias) . ' AS ' . $db->quoteColumnName('alias')
                . ", CAST($col AS DATE) AS " . $db->quoteColumnName('day')
                . ', COUNT(*) AS ' . $db->quoteColumnName('total')
                . " FROM $table$where GROUP BY CAST($col AS DATE)";
            $params[] = $filterParams;
        }

        foreach (array_chunk($selects, self::MAX_DAY_COUNTS_PER_QUERY, true) as $chunk) {
            $chunkParams = [];
            foreach (array_keys($chunk) as $index) {
                $chunkParams += $params[$index];
            }

            $rows = $db->createCommand(implode(' UNION ALL ', $chunk))->queryAll(true, $chunkParams);
            foreach ($rows as $row) {
                $day = substr((string)$row['day'], 0, 10);
                // Skips MySQL zero dates and anything else that is no real day.
                if (!$this->isValidDay($day)) {
                    continue;
                }
                $this->results[$row['alias']][$day] = (int)$row['total'];
            }
        }

        foreach (array_keys($this->dayCountRequests) as $alias) {
            ksort($this->results[$alias]);
        }
    }

    /**
     * Whether a day string from the database is a real 'Y-m-d' date.
     *
     * @param string $day
     * @return bool
     */
    private function isValidDay(string $day): bool
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $day, $parts) !== 1) {
            return false;
        }

        return checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1]);
    }

    /**
     * Median via an ordered LIMIT/OFFSET sub-select: the middle value, or the
     * mean of the two middle values for even counts. There is no portable
     * single-scan SQL median, but the per-field sub-selects are merged into
     * chunked UNION ALL statements so resolving N fields (e.g. every cell of
     * an array question) does not cost N round trips.
     */
    private function executeMedians(CDbConnection $db, string $table): void
    {
        $selects = [];
        $params = [];
        foreach ($this->medianRequests as $alias => $request) {
            if ($this->isEncryptedField($request['field'])) {
                // Encrypted medians are calculated during executeEncrypted().
                continue;
            }
            $count = (int)($this->results[$request['countAlias']] ?? 0);
            if ($count > 0) {
                [$select, $selectParams] = $this->buildMedianSelect($db, $table, $request, $count, $alias);
                $selects[] = $select;
                $params[] = $selectParams;
            } else {
                $this->results[$alias] = 0;
            }
        }

        $paramsPerSelect = count($params[0] ?? []);
        foreach (array_chunk($selects, self::medianChunkSize($paramsPerSelect), true) as $chunk) {
            $chunkParams = [];
            foreach (array_keys($chunk) as $index) {
                $chunkParams += $params[$index];
            }

            $rows = $db->createCommand(implode(' UNION ALL ', $chunk))->queryAll(true, $chunkParams);
            foreach ($rows as $row) {
                $value = $row['median'] ?? 0;
                $this->results[$row['alias']] = is_numeric($value) ? $value + 0 : 0;
            }
        }
    }

    private static function medianChunkSize(int $paramsPerSelect): int
    {
        return $paramsPerSelect === 0
            ? self::MAX_MEDIANS_PER_QUERY
            : max(1, min(self::MAX_MEDIANS_PER_QUERY, intdiv(self::MAX_PARAMS_PER_QUERY, $paramsPerSelect)));
    }

    /**
     * Aggregate encrypted response columns in PHP after decrypting each
     * distinct ciphertext. Encryption is deterministic, so grouping in SQL
     * avoids one decrypt per response row while preserving row counts through
     * the group's weight.
     *
     * @param array<string, mixed> $whereParams
     * @param array<string, array{kind: string, field: string, value: string, numeric?: bool}> $requests
     */
    private function executeEncrypted(
        CDbConnection $db,
        string $table,
        string $where,
        array $whereParams,
        array $requests
    ): void {
        $fields = [];
        $requestsByField = [];
        foreach ($requests as $alias => $request) {
            $requestFields = $this->requestFields($request);
            foreach ($requestFields as $field) {
                $fields[$field] = true;
            }
            $requestsByField[$requestFields[0]][$alias] = $request;
        }

        $medianRequestsByField = [];
        $medianValues = [];
        foreach ($this->medianRequests as $alias => $request) {
            if ($this->isEncryptedField($request['field'])) {
                $medianRequestsByField[$request['field']][$alias] = $request;
                $medianValues[$alias] = [];
            }
        }

        $results = [];
        foreach ($requests as $alias => $request) {
            $results[$alias] = $this->initialAggregateValue($request);
        }
        $unreadable = 0;

        foreach (array_keys($fields) as $field) {
            $fieldRequests = $requestsByField[$field] ?? [];
            $fieldMedianRequests = $medianRequestsByField[$field] ?? [];
            $column = $db->quoteColumnName($field);
            $valueAlias = $db->quoteColumnName('encrypted_value');
            $countAlias = $db->quoteColumnName('value_count');
            $sql = "SELECT $column AS $valueAlias, COUNT(*) AS $countAlias"
                . " FROM $table$where GROUP BY $column";
            $reader = $db->createCommand($sql)->query($whereParams);

            while (($group = $reader->read()) !== false) {
                $value = $group['encrypted_value'] ?? null;
                $weight = (int)($group['value_count'] ?? 0);
                if ($value !== null && $value !== '') {
                    try {
                        $value = Response::decryptSingle($value);
                    } catch (\SodiumException $e) {
                        // Can't be read (e.g. the key changed): Still an answer,
                        // so answered and unanswered add up to the total.
                        foreach ($fieldRequests as $alias => $request) {
                            $results[$alias] = $this->accumulateUnreadableValue($results[$alias], $request, $weight);
                        }
                        $unreadable += $weight;
                        continue;
                    }
                }

                $row = [$field => $value];
                foreach ($fieldRequests as $alias => $request) {
                    $results[$alias] = $this->accumulateValue(
                        $results[$alias],
                        $this->valueForRequest($row, $request),
                        $request,
                        $weight
                    );
                }
                foreach ($fieldMedianRequests as $alias => $request) {
                    $numericValue = $this->normalizedNumericValue($value, !empty($request['numeric']));
                    if ($numericValue !== null) {
                        $medianValues[$alias][] = ['value' => $numericValue, 'weight' => $weight];
                    }
                }
            }
        }

        foreach ($results as $alias => $result) {
            $this->results[$alias] = $this->finalizeAggregateValue($result);
        }
        foreach ($medianValues as $alias => $values) {
            $this->results[$alias] = $this->weightedMedian($values);
        }
        if ($unreadable > 0) {
            \Yii::log(
                sprintf('Survey %d: %d encrypted answers could not be decrypted for statistics.', $this->surveyId, $unreadable),
                \CLogger::LEVEL_WARNING,
                'application.statistics'
            );
        }
    }

    /**
     * Add a group of answers that can't be decrypted to an aggregate.
     *
     * The answers exist, so they count as answered and not as blank, but
     * they match no answer option and are no number.
     *
     * @param int|float|null $result The aggregate so far
     * @param array $request The registered aggregate request
     * @param int $weight Number of responses holding this stored value
     * @return int|float|null The updated aggregate
     */
    private function accumulateUnreadableValue($result, array $request, int $weight)
    {
        return $request['kind'] === self::KIND_NON_EMPTY ? $result + $weight : $result;
    }

    /**
     * @param array<int, array{value: float, weight: int}> $values
     * @return int|float
     */
    private function weightedMedian(array $values)
    {
        if ($values === []) {
            return 0;
        }

        usort($values, static fn(array $left, array $right): int => $left['value'] <=> $right['value']);
        $count = array_sum(array_column($values, 'weight'));
        $lowerPosition = intdiv($count - 1, 2);
        $upperPosition = intdiv($count, 2);
        $lower = null;
        $cumulative = 0;
        foreach ($values as $entry) {
            $cumulative += $entry['weight'];
            if ($lower === null && $cumulative > $lowerPosition) {
                $lower = $entry['value'];
            }
            if ($cumulative > $upperPosition) {
                return ($lower + $entry['value']) / 2;
            }
        }

        return 0;
    }

    private function valueForRequest(array $row, array $request)
    {
        if ($request['kind'] === self::KIND_ANY_NON_EMPTY) {
            foreach ($this->requestFields($request) as $field) {
                if (($row[$field] ?? null) !== null && ($row[$field] ?? '') !== '') {
                    return true;
                }
            }
            return false;
        }

        if ($request['kind'] === self::KIND_JSON_ELEMENT) {
            [$field, $position] = explode(self::FIELD_SEPARATOR, $request['field']);
            $decoded = json_decode((string)($row[$field] ?? ''), true);
            return is_array($decoded) ? ($decoded[(int)$position] ?? null) : null;
        }

        return $row[$request['field']] ?? null;
    }

    /** @return int|float|null */
    private function initialAggregateValue(array $request)
    {
        return in_array($request['kind'], [self::KIND_MIN, self::KIND_MAX], true) ? null : 0;
    }

    /** @param int|float|null $result @return int|float|null */
    private function accumulateValue($result, $value, array $request, int $weight = 1)
    {
        switch ($request['kind']) {
            case self::KIND_VALUE:
            case self::KIND_JSON_ELEMENT:
                return $result + ($value !== null && (string)$value === $request['value'] ? $weight : 0);
            case self::KIND_BLANK:
                return $result + ($value === null || $value === '' ? $weight : 0);
            case self::KIND_NON_EMPTY:
            case self::KIND_ANY_NON_EMPTY:
                $answered = $request['kind'] === self::KIND_ANY_NON_EMPTY
                    ? $value === true
                    : $value !== null && $value !== '';
                return $result + ($answered ? $weight : 0);
            case self::KIND_NUMERIC:
                return $result + ($this->isNumericValue($value, !empty($request['numeric'])) ? $weight : 0);
            case self::KIND_SUM:
                $numericValue = $this->normalizedNumericValue($value, !empty($request['numeric']));
                return $result + ($numericValue ?? 0) * $weight;
            case self::KIND_SUM_SQUARES:
                $numericValue = $this->normalizedNumericValue($value, !empty($request['numeric']));
                return $result + ($numericValue === null ? 0 : $numericValue ** 2 * $weight);
            case self::KIND_MIN:
            case self::KIND_MAX:
                $numericValue = $this->normalizedNumericValue($value, !empty($request['numeric']));
                if ($numericValue === null) {
                    return $result;
                }
                return $result === null
                    ? $numericValue
                    : ($request['kind'] === self::KIND_MIN ? min($result, $numericValue) : max($result, $numericValue));
            default:
                return $result + 1;
        }
    }

    /** @param int|float|null $result @return int|float */
    private function finalizeAggregateValue($result)
    {
        return $result === null ? 0 : $result;
    }

    private function isNumericValue($value, bool $numericColumn = false): bool
    {
        if ($value === null || $value === '') {
            return false;
        }

        return $numericColumn
            ? is_numeric($value)
            : preg_match('/' . $this->numericPattern() . '/', (string)$value) === 1;
    }

    private function numericPattern(): string
    {
        return $this->numericPatternForDriver($this->getDb()->getDriverName());
    }

    private function numericPatternForDriver(string $driverName): string
    {
        switch ($driverName) {
            case 'sqlsrv':
            case 'mssql':
            case 'dblib':
                return self::SQL_SERVER_NUMERIC_PATTERN;
            default:
                return self::NUMERIC_PATTERN;
        }
    }

    private function normalizedNumericValue($value, bool $numericColumn = false): ?float
    {
        return $this->isNumericValue($value, $numericColumn)
            ? round((float)$value, 4)
            : null;
    }

    private function requestUsesEncryptedField(array $request): bool
    {
        if ($request['kind'] === self::KIND_ANY_NON_EMPTY) {
            return false;
        }

        foreach ($this->requestFields($request) as $field) {
            if ($this->isEncryptedField($field)) {
                return true;
            }
        }
        return false;
    }

    /** @return string[] */
    private function requestFields(array $request): array
    {
        if ($request['kind'] === self::KIND_JSON_ELEMENT) {
            return [explode(self::FIELD_SEPARATOR, $request['field'], 2)[0]];
        }

        return $request['kind'] === self::KIND_ANY_NON_EMPTY
            ? explode(self::FIELD_SEPARATOR, $request['field'])
            : [$request['field']];
    }

    private function isEncryptedField(string $field): bool
    {
        if ($this->encryptedFields === null) {
            $this->encryptedFields = array_fill_keys(Response::getEncryptedAttributes($this->surveyId), true);
        }
        return isset($this->encryptedFields[$field]);
    }

    /**
     * @return array{0: string, 1: array<string,mixed>}
     */
    private function buildMedianSelect(CDbConnection $db, string $table, array $request, int $count, string $alias): array
    {
        $col = $db->quoteColumnName($request['field']);
        $isNumericCell = $this->numericCellCheck($db, $request['field'], !empty($request['numeric']));
        [$where, $whereParams] = $this->buildWhere('_' . $alias);
        $where = $where === '' ? " WHERE $isNumericCell" : "$where AND $isNumericCell";

        $skip = intdiv($count - 1, 2);
        $take = ($count % 2 === 0) ? 2 : 1;

        // applyLimit() renders the limit/offset in the connection's dialect
        // (LIMIT/OFFSET on MySQL/Postgres, TOP / OFFSET-FETCH on SQL Server).
        $inner = $db->getCommandBuilder()->applyLimit(
            "SELECT CAST($col AS DECIMAL(30, 4)) AS v FROM $table$where ORDER BY v",
            $take,
            $skip
        );

        return [
            'SELECT ' . $db->quoteValue($alias) . ' AS ' . $db->quoteColumnName('alias')
                . ', AVG(v) AS ' . $db->quoteColumnName('median')
                . ' FROM (' . $inner . ') median_values',
            $whereParams,
        ];
    }

    /**
     * Distinct non-empty values of a text column with how often each occurs,
     * most frequent first (e.g. the free-text "other" answers).
     *
     * @return array<int, array{text: string, count: int}>
     */
    public function groupedValueCounts(string $field, bool $encrypted = false): array
    {
        $db = $this->getDb();
        $table = $db->quoteTableName('{{responses_' . $this->surveyId . '}}');
        $col = $db->quoteColumnName($field);
        $nonEmpty = $this->nonEmptyCheck($db, $field, false);
        [$where, $whereParams] = $this->buildWhere();
        $where = $where === '' ? " WHERE $nonEmpty" : "$where AND $nonEmpty";

        $reader = $db->createCommand(
            "SELECT $col FROM $table$where ORDER BY " . $db->quoteColumnName('id')
        )->query($whereParams);
        $reader->setFetchMode(PDO::FETCH_COLUMN, 0);

        $groups = [];
        foreach ($reader as $value) {
            $text = trim($encrypted ? $this->decryptOrKeep((string)$value) : (string)$value);
            if ($text === '') {
                continue;
            }
            $key = mb_strtolower($text);
            if (isset($groups[$key])) {
                $groups[$key]['count']++;
            } else {
                $groups[$key] = ['text' => $text, 'count' => 1];
            }
        }

        $rows = array_values($groups);
        usort(
            $rows,
            static fn(array $a, array $b): int => [$b['count'], $a['text']] <=> [$a['count'], $b['text']]
        );

        return $rows;
    }

    /**
     * A cell that can't be decrypted (e.g. saved before encryption was turned
     * on, or with an older key) keeps its stored value, like
     * LSActiveRecord::decryptSingleOld(), instead of failing the statistics.
     */
    private function decryptOrKeep(string $value): string
    {
        // decryptSingle() treats "0" as empty; ciphertext is never "0".
        if ($value === '0') {
            return $value;
        }
        try {
            return LSActiveRecord::decryptSingle($value);
        } catch (Exception $e) {
            return $value;
        }
    }

    public function isExecuted(): bool
    {
        return $this->executed;
    }

    /**
     * Resolved value for a previously registered alias (0 before execute()).
     * Counts are integers; KIND_SUM aggregates may be fractional; countByDay()
     * resolves to a 'Y-m-d' => count map.
     *
     * @return int|float|array<string, int>
     */
    public function value(string $alias)
    {
        return $this->results[$alias] ?? 0;
    }

    /**
     * Every distinct stored value of a column with its count, ordered by
     * value, with the same response filters as the aggregates. A day range
     * keeps only the values on those days, so only they are read.
     *
     * @param string $field The response column, a datetime column
     * @param string|null $fromDay First day to include, 'Y-m-d'
     * @param string|null $toDay Last day to include, 'Y-m-d'
     * @return array<string, int> stored value => count
     */
    public function groupedValues(string $field, ?string $fromDay = null, ?string $toDay = null): array
    {
        $db = $this->getDb();
        $table = $db->quoteTableName('{{responses_' . $this->surveyId . '}}');
        $col = $db->quoteColumnName($field);
        [$where, $params] = $this->buildWhere();
        $conditions = ["$col IS NOT NULL"];
        if ($fromDay !== null) {
            $conditions[] = "$col >= :dayFrom";
            $params[':dayFrom'] = $fromDay . ' 00:00:00';
        }
        if ($toDay !== null) {
            $conditions[] = "$col < :dayTo";
            $params[':dayTo'] = (new \DateTimeImmutable($toDay))->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
        }
        $condition = implode(' AND ', $conditions);
        $where = $where === '' ? " WHERE $condition" : "$where AND $condition";

        $rows = $db->createCommand(
            "SELECT $col AS " . $db->quoteColumnName('value')
            . ', COUNT(*) AS ' . $db->quoteColumnName('total')
            . " FROM $table$where GROUP BY $col ORDER BY $col"
        )->queryAll(true, $params);

        $counts = [];
        foreach ($rows as $row) {
            $counts[(string)$row['value']] = (int)$row['total'];
        }

        return $counts;
    }

    /**
     * Every non-empty stored value of a column, one at a time, with the same
     * response filters as the aggregates. Read in chunks, so a large table
     * isn't loaded at once.
     *
     * @param string $field The response column
     * @param int $chunkSize Rows read per query
     * @return \Generator<int, string>
     */
    public function eachValue(string $field, int $chunkSize = 1000): \Generator
    {
        $db = $this->getDb();
        $table = $db->quoteTableName('{{responses_' . $this->surveyId . '}}');
        $col = $db->quoteColumnName($field);
        $id = $db->quoteColumnName('id');
        [$where, $params] = $this->buildWhere();
        $condition = "$col IS NOT NULL AND $col <> '' AND $id > :lastResponseId";
        $where = $where === '' ? " WHERE $condition" : "$where AND $condition";

        $sql = $db->getCommandBuilder()->applyLimit(
            "SELECT $id AS " . $db->quoteColumnName('id') . ", $col AS " . $db->quoteColumnName('value')
            . " FROM $table$where ORDER BY $id",
            $chunkSize,
            0
        );

        $lastId = 0;
        do {
            $rows = $db->createCommand($sql)->queryAll(true, $params + [':lastResponseId' => $lastId]);
            foreach ($rows as $row) {
                yield (string)$row['value'];
            }
            $lastId = $rows ? (int)end($rows)['id'] : $lastId;
        } while (count($rows) === $chunkSize);
    }

    private function register(string $kind, string $field, string $value, bool $numeric = false): string
    {
        $key = $kind . "\x1F" . $field . "\x1F" . $value . "\x1F" . ($numeric ? 'n' : '');
        if (isset($this->aliasIndex[$key])) {
            return $this->aliasIndex[$key];
        }

        $alias = 'a' . count($this->requests);
        $this->aliasIndex[$key] = $alias;
        $this->requests[$alias] = ['kind' => $kind, 'field' => $field, 'value' => $value, 'numeric' => $numeric];

        return $alias;
    }

    private function buildExpression(CDbConnection $db, array $request): string
    {
        $numeric = !empty($request['numeric']);
        switch ($request['kind']) {
            case self::KIND_VALUE:
                $col = $db->quoteColumnName($request['field']);
                return 'SUM(CASE WHEN ' . $col . ' = ' . $db->quoteValue($request['value'])
                    . ' THEN 1 ELSE 0 END)';
            case self::KIND_JSON_ELEMENT:
                [$field, $position] = explode(self::FIELD_SEPARATOR, $request['field']);
                return 'SUM(CASE WHEN '
                    . $this->jsonArrayElementCheck($db, $field, (int)$position, $request['value'])
                    . ' THEN 1 ELSE 0 END)';
            case self::KIND_BLANK:
                $col = $db->quoteColumnName($request['field']);
                return $numeric
                    ? "SUM(CASE WHEN $col IS NULL THEN 1 ELSE 0 END)"
                    : "SUM(CASE WHEN $col IS NULL OR $col = '' THEN 1 ELSE 0 END)";
            case self::KIND_NON_EMPTY:
                return 'SUM(CASE WHEN ' . $this->nonEmptyCheck($db, $request['field'], $numeric)
                    . ' THEN 1 ELSE 0 END)';
            case self::KIND_ANY_NON_EMPTY:
                $checks = array_map(
                    static function (string $field) use ($db): string {
                        $col = $db->quoteColumnName($field);
                        return "($col IS NOT NULL AND $col <> '')";
                    },
                    explode(self::FIELD_SEPARATOR, $request['field'])
                );
                return 'SUM(CASE WHEN ' . implode(' OR ', $checks) . ' THEN 1 ELSE 0 END)';
            case self::KIND_NUMERIC:
                return 'SUM(CASE WHEN ' . $this->numericCellCheck($db, $request['field'], $numeric)
                    . ' THEN 1 ELSE 0 END)';
            case self::KIND_SUM:
                $col = $db->quoteColumnName($request['field']);
                return 'SUM(CASE WHEN ' . $this->numericCellCheck($db, $request['field'], $numeric)
                    . " THEN CAST($col AS DECIMAL(30, 4)) ELSE 0 END)";
            case self::KIND_SUM_SQUARES:
                $col = $db->quoteColumnName($request['field']);
                $cast = "CAST($col AS DECIMAL(30, 4))";
                return 'SUM(CASE WHEN ' . $this->numericCellCheck($db, $request['field'], $numeric)
                    . " THEN $cast * $cast ELSE 0 END)";
            case self::KIND_MIN:
            case self::KIND_MAX:
                // No ELSE: empty cells yield NULL, which MIN/MAX ignore.
                $fn = $request['kind'] === self::KIND_MIN ? 'MIN' : 'MAX';
                $col = $db->quoteColumnName($request['field']);
                return "$fn(CASE WHEN " . $this->numericCellCheck($db, $request['field'], $numeric)
                    . " THEN CAST($col AS DECIMAL(30, 4)) END)";
            default:
                return 'COUNT(*)';
        }
    }

    /**
     * Predicate testing the element at a zero-based position of a JSON-array
     * column against a value. Extracting in SQL keeps per-rank counts inside
     * the shared single scan instead of pulling every row into PHP. The
     * merged query must survive cells that are not valid JSON (encrypted
     * rankings live in plain text columns): MySQL/MSSQL guard per row with
     * JSON_VALID()/ISJSON(); Postgres only gets the ->> operator when the
     * column really is json/jsonb, because on a text column the operator
     * itself is a hard SQL error.
     */
    private function jsonArrayElementCheck(CDbConnection $db, string $field, int $position, string $value): string
    {
        $col = $db->quoteColumnName($field);
        $quoted = $db->quoteValue($value);

        switch ($db->getDriverName()) {
            case 'pgsql':
                if (!$this->isJsonColumn($field)) {
                    return '1=0';
                }
                return "($col ->> $position) = $quoted";
            case 'sqlsrv':
            case 'mssql':
            case 'dblib':
                $path = $db->quoteValue('$[' . $position . ']');
                return "(ISJSON($col) = 1 AND JSON_VALUE($col, $path) = $quoted)";
            default:
                $path = $db->quoteValue('$[' . $position . ']');
                return "(JSON_VALID($col) AND JSON_UNQUOTE(JSON_EXTRACT($col, $path)) = $quoted)";
        }
    }

    private function isJsonColumn(string $field): bool
    {
        $column = SurveyDynamic::model($this->surveyId)->getTableSchema()->getColumn($field);
        return $column !== null && preg_match('/^jsonb?$/i', (string)$column->dbType) === 1;
    }

    /**
     * Answered-cell predicate for a column. Numeric response columns (e.g.
     * numerical input's DECIMAL column) must not be compared to '': Postgres
     * rejects the comparison outright and MySQL coerces '' to 0, which would
     * misclassify legitimate 0 answers as blank — for those, blank is NULL.
     */
    private function nonEmptyCheck(CDbConnection $db, string $field, bool $numeric): string
    {
        $col = $db->quoteColumnName($field);
        return $numeric
            ? "$col IS NOT NULL"
            : "$col IS NOT NULL AND $col <> ''";
    }

    /**
     * Castable-cell predicate guarding every CAST(... AS DECIMAL). Numeric
     * answers of array questions live in text columns which may hold
     * non-numeric junk (API-submitted or legacy data); casting that fails the
     * whole query on Postgres and coerces to 0 (skewing sums) on MySQL, so
     * text columns get a per-driver numeric test.
     */
    private function numericCellCheck(CDbConnection $db, string $field, bool $numeric): string
    {
        $col = $db->quoteColumnName($field);
        if ($numeric) {
            return "$col IS NOT NULL";
        }

        switch ($db->getDriverName()) {
            case 'pgsql':
                $test = "$col ~ " . $db->quoteValue(self::NUMERIC_PATTERN);
                break;
            case 'sqlsrv':
            case 'mssql':
            case 'dblib':
                $test = "TRY_CAST($col AS DECIMAL(30, 4)) IS NOT NULL";
                break;
            default:
                $test = "$col REGEXP " . $db->quoteValue(self::NUMERIC_PATTERN);
                break;
        }

        return "($col IS NOT NULL AND $col <> '' AND $test)";
    }

    /**
     * The two filter params combine with AND: each is already a self-contained
     * condition, and the legacy one keeps its meaning.
     *
     * @return array{0: string, 1: array<string,mixed>} Clause, and the values
     *     the caller has to bind. The suffix keeps placeholders unique when
     *     several selects are merged into one statement.
     */
    private function buildWhere(string $suffix = ''): array
    {
        $conditions = $this->legacyConditions();
        $params = [];

        $resolved = $this->filterSqlBuilder->build($this->resolvedFilters);
        if ($resolved['condition'] !== '') {
            $conditions[] = '(' . $resolved['condition'] . ')';
            $params = $resolved['params'];
        }

        if ($this->filters !== null && !empty($this->filters->getFilters()['conditions'])) {
            [$responseConditions, $conditionParams] = $this->buildResponseConditions(
                $this->filters->getFilters()['conditions'],
                $suffix
            );
            $conditions = array_merge($conditions, $responseConditions);
            $params += $conditionParams;
        }

        return [$conditions ? (' WHERE ' . implode(' AND ', $conditions)) : '', $params];
    }

    /**
     * The statistics sidebar's own filters, which inline their values.
     *
     * @return string[]
     */
    private function legacyConditions(): array
    {
        if ($this->filters === null) {
            return [];
        }

        $filters = $this->filters->getFilters();
        $conditions = [];

        if (isset($filters['completed'])) {
            $conditions[] = 'submitdate IS' . ($filters['completed'] ? ' NOT ' : ' ') . 'NULL';
        }
        $completionCondition = $this->buildCompletionCondition($filters);
        if ($completionCondition !== null) {
            $conditions[] = $completionCondition;
        }

        if (isset($filters['minId'])) {
            $conditions[] = 'id >= ' . (int)$filters['minId'];
        }

        if (isset($filters['maxId'])) {
            $conditions[] = 'id <= ' . (int)$filters['maxId'];
        }

        if (!empty($filters['search'])) {
            $conditions = array_merge($conditions, $this->buildSearchConditions($filters['search']));
        }

        return $conditions;
    }

    private function buildCompletionCondition(array $filters): ?string
    {
        if (!isset($filters['completion'])) {
            return null;
        }
        return CompletionFilter::predicate($filters['completion'], CompletionFilter::savesQuotaExit($this->surveyId));
    }

    /**
     * @return array{0: string[], 1: array<string,mixed>}
     * @throws InvalidArgumentException on a column that may not be filtered on or a value
     *     the column cannot hold
     */
    private function buildResponseConditions(array $filters, string $suffix = ''): array
    {
        $schema = SurveyDynamic::model($this->surveyId)->getTableSchema();
        $conditions = [];
        $params = [];
        foreach ($filters as $index => $filter) {
            $key = (string)$filter['key'];
            // Permission for token was checked when the filters were built
            if (!ResponseConditionValues::isTokenKey($key) && !ResponseConditionValues::isAllowedKey($key)) {
                throw new InvalidArgumentException('Responses cannot be filtered on column: ' . $key);
            }
            $field = in_array($key, ['quotaExit', 'quota_exit'], true) ? 'quota_exit' : $key;
            if (!isset($schema->columns[$field])) {
                throw new InvalidArgumentException('Unknown response column: ' . $field);
            }
            $column = $schema->columns[$field];
            $kind = ResponseConditionValues::kindOf((string)$column->type, (string)$column->dbType);
            $bigint = ResponseConditionValues::isBigint((string)$column->dbType);
            $col = $this->getDb()->quoteColumnName($field);
            $prefix = ':condition' . $suffix . '_' . $index . '_';

            if ($filter['filterMethod'] === 'range') {
                [$rangeCondition, $rangeParams] = $this->buildRangeCondition(
                    $col,
                    $kind,
                    ResponseConditionValues::rangeBounds($filter['value'], $kind, $bigint),
                    $prefix
                );
                $conditions[] = $rangeCondition;
                $params += $rangeParams;
                continue;
            }

            $values = $filter['filterMethod'] === 'equal' ? [$filter['value']] : $filter['value'];
            if (!is_array($values) || !$values) {
                throw new InvalidArgumentException('Invalid response condition values');
            }
            $alternatives = [];
            foreach (array_values($values) as $position => $value) {
                $normalized = ResponseConditionValues::equalValue($value, $kind, $bigint);
                $holder = $prefix . $position;
                if ($kind === ResponseConditionValues::KIND_DATETIME && ResponseConditionValues::dateValue($normalized)[1]) {
                    // A date matches the whole day of a datetime column
                    $nextHolder = $holder . 'n';
                    $alternatives[] = "($col >= $holder AND $col < $nextHolder)";
                    $params[$holder] = $normalized;
                    $params[$nextHolder] = date('Y-m-d', strtotime($normalized . ' +1 day'));
                    continue;
                }
                $alternatives[] = "$col = $holder";
                $params[$holder] = $normalized;
            }
            $conditions[] = count($alternatives) === 1 ? $alternatives[0] : '(' . implode(' OR ', $alternatives) . ')';
        }
        return [$conditions, $params];
    }

    /**
     * Range predicate matching RangeConditionHandler: an empty bound leaves
     * that side open, so it is never bound into BETWEEN.
     *
     * Date/datetime and integer columns compare directly, anything else
     * (numeric answers stored as text) goes through NumericRangeSql. The
     * bounds are already validated by ResponseConditionValues::rangeBounds().
     *
     * @param array{0: ?string, 1: ?string, 2: bool} $bounds min, max, max exclusive
     * @return array{0: string, 1: array<string,string>}
     */
    private function buildRangeCondition(string $col, string $kind, array $bounds, string $holderPrefix): array
    {
        [$min, $max, $maxExclusive] = $bounds;
        $number = $kind !== ResponseConditionValues::KIND_TEXT ? $col : NumericRangeSql::expression($this->getDb(), $col);
        $minHolder = $holderPrefix . '0';
        $maxHolder = $holderPrefix . '1';
        $maxOperator = $maxExclusive ? '<' : '<=';

        if ($min === null) {
            return ["$number $maxOperator $maxHolder", [$maxHolder => $max]];
        }
        if ($max === null) {
            return ["$number >= $minHolder", [$minHolder => $min]];
        }
        if ($maxExclusive) {
            return ["($number >= $minHolder AND $number < $maxHolder)", [$minHolder => $min, $maxHolder => $max]];
        }
        return ["$number BETWEEN $minHolder AND $maxHolder", [$minHolder => $min, $maxHolder => $max]];
    }

    /**
     * One condition group per search term: the term must appear
     * (case-insensitively) in at least one free-text answer column; the terms
     * themselves combine with AND. A survey without any text answer column
     * cannot match a term, so the whole filter becomes FALSE.
     *
     * @param string[] $terms
     * @return string[]
     */
    private function buildSearchConditions(array $terms): array
    {
        $db = $this->getDb();
        $columns = $this->getSearchableColumns();
        if (empty($columns)) {
            return ['1=0'];
        }

        $conditions = [];
        // Backslash is the escape char used above for %, _ and \; declare it
        // explicitly so LIKE escapes consistently across drivers (some have no
        // default ESCAPE).
        $escapeClause = ' ESCAPE ' . $db->quoteValue('\\');
        foreach ($terms as $term) {
            $escaped = strtr(mb_strtolower((string)$term), ['%' => '\%', '_' => '\_', '\\' => '\\\\']);
            $pattern = $db->quoteValue('%' . $escaped . '%');

            $likes = [];
            foreach ($columns as $column) {
                $likes[] = 'LOWER(' . $db->quoteColumnName($column) . ') LIKE ' . $pattern . $escapeClause;
            }

            $conditions[] = '(' . implode(' OR ', $likes) . ')';
        }

        return $conditions;
    }

    /**
     * @return string[]
     */
    private function getSearchableColumns(): array
    {
        $metaColumns = [
            'id', 'token', 'submitdate', 'lastpage', 'startlanguage',
            'seed', 'startdate', 'datestamp', 'ipaddr', 'refurl',
        ];

        $columns = [];
        foreach (SurveyDynamic::model($this->surveyId)->getTableSchema()->columns as $name => $column) {
            if (in_array(strtolower((string)$name), $metaColumns, true)) {
                continue;
            }
            if (!preg_match('/char|text/i', (string)$column->dbType)) {
                continue;
            }
            $columns[] = (string)$name;
        }

        return $columns;
    }

    private function getDb(): CDbConnection
    {
        return SurveyDynamic::model($this->surveyId)->getDbConnection();
    }
}
