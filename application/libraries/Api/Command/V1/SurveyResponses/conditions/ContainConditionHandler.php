<?php

namespace LimeSurvey\Libraries\Api\Command\V1\SurveyResponses\conditions;

use CDbCriteria;
use InvalidArgumentException;
use LimeSurvey\Libraries\Api\Command\V1\SurveyResponses\HandlerInterface;

/**
 * A column contains a text, or for several columns: any of them does.
 *
 * Encrypted response columns hold ciphertext, so SQL LIKE can never match
 * them. For those the distinct stored values are decrypted in PHP and the
 * column is matched against the ciphertexts whose plain text contains the
 * search term. Encryption is deterministic, so equal answers share one
 * ciphertext and the IN list only grows with the number of distinct answers.
 */
class ContainConditionHandler implements HandlerInterface, SurveyContextAwareInterface
{
    use ConditionHandlerHelperTrait;

    /** A condition that matches no row. */
    private const NO_MATCH = '1=0';

    /** Ciphertexts per IN (...) list, so no driver chokes on a huge list. */
    private const IN_CHUNK_SIZE = 500;

    /** Set by the caller; needed only to know which columns are encrypted. */
    private ?int $surveyId = null;

    /** @var array<string, true>|null Encrypted response columns of the survey, lowercased */
    private ?array $encryptedFields = null;

    /**
     * Set the survey whose response columns are searched.
     *
     * @param int|null $surveyId The survey ID, or null when unknown
     * @return void
     */
    public function setSurveyId(?int $surveyId): void
    {
        $this->surveyId = $surveyId;
        $this->encryptedFields = null;
    }

    /**
     * Whether this handler builds the given filter method.
     *
     * @param string $operation The filter method, case-insensitive
     * @return bool True for "contain"
     */
    public function canHandle(string $operation): bool
    {
        if (strtolower($operation) == 'contain') {
            return true;
        }
        return false;
    }

    /**
     * Build the criteria for one column, or for several joined with OR.
     *
     * @param string|array $key Column name or list of column names
     * @param string|array $value The text to search for
     * @return object The CDbCriteria
     * @throws InvalidArgumentException When several values are given
     */
    public function execute($key, $value): object
    {
        if (is_array($value)) {
            throw new InvalidArgumentException('Multiple values are not supported for contain conditions.');
        }
        $value = trim($value);
        $criteria = new CDbCriteria();

        $conditions = [];
        $params = [];
        foreach ((array) $key as $rawKey) {
            if ($value !== '' && $this->isEncryptedField($rawKey)) {
                $conditions[] = $this->encryptedCondition($rawKey, $value);
                continue;
            }
            $paramName = $this->nextParamName();
            $conditions[] = $this->sanitizeKey($rawKey) . " LIKE $paramName";
            $params[$paramName] = "%$value%";
        }

        $criteria->condition = is_array($key)
            ? '(' . implode(' OR ', $conditions) . ')'
            : (string) reset($conditions);
        $criteria->params = $params;

        return $criteria;
    }

    /**
     * Condition matching the rows of an encrypted column whose decrypted
     * value contains the search term, case-insensitively like LIKE on the
     * default MySQL collation.
     *
     * @param string $key The encrypted response column
     * @param string $value The trimmed, non-empty search term
     * @return string SQL condition with the matching ciphertexts inlined
     */
    private function encryptedCondition(string $key, string $value): string
    {
        $matches = [];
        foreach ($this->distinctStoredValues($key) as $stored) {
            try {
                $plain = \LSActiveRecord::decryptSingle($stored);
            } catch (\Throwable $e) {
                // A value that cannot be decrypted cannot match either.
                continue;
            }
            if (mb_stripos($plain, $value) !== false) {
                $matches[] = $stored;
            }
        }

        if ($matches === []) {
            return self::NO_MATCH;
        }

        // Values are inlined, not bound: SQL Server allows only ~2100 bound
        // parameters per statement. Ciphertexts are base64, and quoteValue()
        // escapes them for the driver.
        $db = App()->db;
        $quotedKey = $this->sanitizeKey($key);
        $lists = [];
        foreach (array_chunk($matches, self::IN_CHUNK_SIZE) as $chunk) {
            $lists[] = "$quotedKey IN (" . implode(', ', array_map([$db, 'quoteValue'], $chunk)) . ')';
        }

        return count($lists) === 1 ? $lists[0] : '(' . implode(' OR ', $lists) . ')';
    }

    /**
     * The distinct non-empty values stored in a response column.
     *
     * One grouped query per searched column: its cost depends on the number
     * of responses, and decrypting only runs once per distinct answer.
     *
     * Seam for tests, which cannot create encrypted response tables.
     *
     * @param string $key The response column
     * @return string[] The stored (encrypted) values
     */
    protected function distinctStoredValues(string $key): array
    {
        $db = App()->db;
        $table = $db->quoteTableName('{{responses_' . $this->surveyId . '}}');
        $column = $db->quoteColumnName($this->columnName($key));

        return $db->createCommand(
            "SELECT DISTINCT $column FROM $table WHERE $column IS NOT NULL AND $column <> ''"
        )->queryColumn();
    }

    /**
     * Whether a key names an encrypted column of the survey's responses.
     *
     * Compared case-insensitively, like the filter key validation, so "q1"
     * is treated as the encrypted column "Q1" and not searched as ciphertext.
     *
     * @param string $key The column name, optionally prefixed with a table alias
     * @return bool True when the column stores encrypted answers
     */
    protected function isEncryptedField(string $key): bool
    {
        if ($this->surveyId === null) {
            return false;
        }
        if ($this->encryptedFields === null) {
            $this->encryptedFields = array_fill_keys(
                array_map('strtolower', $this->encryptedAttributes()),
                true
            );
        }

        return isset($this->encryptedFields[strtolower($this->columnName($key))]);
    }

    /**
     * The encrypted response columns of the survey.
     *
     * Seam for tests, which cannot create encrypted surveys.
     *
     * @return string[] The column names, as stored in the survey's field map
     */
    protected function encryptedAttributes(): array
    {
        return \Response::getEncryptedAttributes($this->surveyId);
    }

    /**
     * The bare column name of a key that may be prefixed with a table alias.
     *
     * @param string $key The column name, optionally as "alias.column"
     * @return string The column name without alias
     */
    private function columnName(string $key): string
    {
        $dot = strrpos($key, '.');
        return $dot === false ? $key : substr($key, $dot + 1);
    }
}
