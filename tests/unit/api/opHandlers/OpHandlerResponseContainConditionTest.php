<?php

namespace ls\tests\unit\api\opHandlers;

use LimeSurvey\Libraries\Api\Command\V1\SurveyResponses\conditions\ContainConditionHandler;
use ls\tests\TestCondition;

class OpHandlerResponseContainConditionTest extends TestCondition
{
    public function testCanHandleContain(): void
    {
        $handler = new ContainConditionHandler();
        // Expect case-insensitive handling (mirrors EqualConditionHandler test style)
        $this->assertTrue($handler->canHandle('contain'));
        $this->assertTrue($handler->canHandle('CONTAIN'));
        $this->assertTrue($handler->canHandle('CoNtAiN'));
    }

    public function testCanHandleOther(): void
    {
        $handler = new ContainConditionHandler();
        $this->assertFalse($handler->canHandle('not_contain'));
        $this->assertFalse($handler->canHandle('equal'));
        $this->assertFalse($handler->canHandle(''));
    }

    public function testExecuteSingleKeyBuildsConditionAndParams(): void
    {
        $handler = new ContainConditionHandler();

        // Includes whitespace to verify value trimming inside execute()
        $criteria = $handler->execute('status', '  active  ');


        $this->assertInstanceOf(\CDbCriteria::class, $criteria);
        $paramName = array_key_first($criteria->params);
        $this->assertFieldConditions($criteria->condition, "[0] LIKE $paramName", ['status']);
        $this->assertSame([$paramName => '%active%'], $criteria->params);
    }

    public function testExecuteArrayKeysBuildsOrConditionAndIndexedParams(): void
    {
        $handler = new ContainConditionHandler();

        $criteria = $handler->execute(['first_name', 'last_name'], 'Name');

        $this->assertInstanceOf(\CDbCriteria::class, $criteria);

        // Expect OR chain with unique placeholders
        $paramNames = array_keys($criteria->params);
        $this->assertCount(2, $paramNames);
        $this->assertNotSame($paramNames[0], $paramNames[1]);
        $this->assertFieldConditions(
            $criteria->condition,
            "[0] LIKE {$paramNames[0]} OR [1] LIKE {$paramNames[1]}",
            ['first_name', 'last_name']
        );

        $this->assertSame(
            [
                $paramNames[0] => '%Name%',
                $paramNames[1] => '%Name%',
            ],
            $criteria->params
        );
    }

    /**
     * Regression: ensure dangerous characters are stripped from keys and not passed through to quoting.
     * Input key like "name; DROP TABLE" should become `nameDROPTABLE`.
     */
    public function testKeySanitizationRegression(): void
    {
        $handler = new ContainConditionHandler();

        $criteria = $handler->execute('name; DROP TABLE responses--', 'ok');

        $this->assertStringNotContainsString(';', $criteria->condition, 'Semicolon should be removed from condition.');

        // Expect the sanitized, quoted column name and LIKE placeholder
        $paramName = array_key_first($criteria->params);
        $this->assertFieldConditions(
            $criteria->condition,
            "[0] LIKE $paramName",
            ['nameDROPTABLEresponses--']
        );
        $this->assertSame([$paramName => '%ok%'], $criteria->params);
    }

    /**
     * Regression: when array keys are provided, confirm unique param placeholders are used
     * and each receives the same %value% payload.
     */
    public function testArrayKeysUniquePlaceholdersRegression(): void
    {
        $handler = new ContainConditionHandler();

        $criteria = $handler->execute(['fieldA', 'fieldB', 'fieldC'], 'shared');
        $paramNames = array_keys($criteria->params);
        $this->assertCount(3, $paramNames);
        $this->assertSame($paramNames, array_unique($paramNames));
        $pattern = '/(?:"|`|\[)?fieldA(?:"|`|\])?\s+LIKE\s+' . preg_quote($paramNames[0], '/')
            . '.*?\s+OR\s+(?:"|`|\[)?fieldB(?:"|`|\])?\s+LIKE\s+' . preg_quote($paramNames[1], '/')
            . '.*?\s+OR\s+(?:"|`|\[)?fieldC(?:"|`|\])?\s+LIKE\s+' . preg_quote($paramNames[2], '/') . '/s';
        $this->assertTrue(
            (bool)preg_match($pattern, $criteria->condition),
            "Failed asserting OR chain uses unique placeholders: {$criteria->condition}"
        );

        $this->assertSame(
            [
                $paramNames[0] => '%shared%',
                $paramNames[1] => '%shared%',
                $paramNames[2] => '%shared%',
            ],
            $criteria->params
        );
    }

    /**
     * Encrypted columns hold ciphertext, so the search runs on the decrypted
     * values and matches the ciphertexts whose plain text contains the term.
     */
    public function testEncryptedKeyMatchesDecryptedValues(): void
    {
        $match = \LSActiveRecord::encryptSingle('2345');
        $other = \LSActiveRecord::encryptSingle('678');
        $handler = $this->encryptedHandler(['Q1'], ['Q1' => [$match, $other]]);

        $criteria = $handler->execute('Q1', '34');

        $this->assertSame([], $criteria->params);
        $this->assertStringContainsString(App()->db->quoteValue($match), $criteria->condition);
        $this->assertStringNotContainsString(App()->db->quoteValue($other), $criteria->condition);
        $this->assertStringContainsString(' IN (', $criteria->condition);
    }

    /**
     * No decrypted value contains the term: the encrypted column matches no row.
     */
    public function testEncryptedKeyWithoutMatchMatchesNothing(): void
    {
        $handler = $this->encryptedHandler(['Q1'], ['Q1' => [\LSActiveRecord::encryptSingle('678')]]);

        $criteria = $handler->execute('Q1', '34');

        $this->assertSame('1=0', $criteria->condition);
        $this->assertSame([], $criteria->params);
    }

    /**
     * Plain and encrypted columns can be searched together.
     */
    public function testMixedKeysKeepLikeForPlainColumns(): void
    {
        $match = \LSActiveRecord::encryptSingle('Abc');
        $handler = $this->encryptedHandler(['Q1'], ['Q1' => [$match]]);

        $criteria = $handler->execute(['Q1', 'Q2'], 'b');

        $paramName = array_key_first($criteria->params);
        $this->assertSame([$paramName => '%b%'], $criteria->params);
        $this->assertStringContainsString(App()->db->quoteValue($match), $criteria->condition);
        $this->assertStringContainsString(' OR ', $criteria->condition);
    }

    /**
     * Filter keys are validated case-insensitively, so a lowercase key of an
     * encrypted column must search the decrypted values too, not ciphertext.
     */
    public function testCaseVariantKeyOfEncryptedColumnMatchesDecryptedValues(): void
    {
        $match = \LSActiveRecord::encryptSingle('alice@example.test');
        $handler = new class ($match) extends ContainConditionHandler {
            /** @var string */
            private string $stored;

            /**
             * @param string $stored The one stored ciphertext
             */
            public function __construct(string $stored)
            {
                $this->stored = $stored;
            }

            /**
             * @return string[] The survey's encrypted columns, in their real case
             */
            protected function encryptedAttributes(): array
            {
                return ['Q1'];
            }

            /**
             * @param string $key Column name
             * @return string[] The given ciphertext
             */
            protected function distinctStoredValues(string $key): array
            {
                return [$this->stored];
            }
        };
        $handler->setSurveyId(1);

        $criteria = $handler->execute('q1', '@');

        $this->assertSame([], $criteria->params);
        $this->assertStringContainsString(App()->db->quoteValue($match), $criteria->condition);
        $this->assertStringNotContainsString(' LIKE ', $criteria->condition);
    }

    /**
     * A handler whose encrypted columns and stored values are given, since
     * tests cannot create encrypted response tables.
     *
     * @param string[] $encrypted Encrypted column names
     * @param array<string, string[]> $stored Stored ciphertexts per column
     * @return ContainConditionHandler
     */
    private function encryptedHandler(array $encrypted, array $stored): ContainConditionHandler
    {
        $handler = new class ($encrypted, $stored) extends ContainConditionHandler {
            /** @var string[] */
            private array $encrypted;
            /** @var array<string, string[]> */
            private array $stored;

            /**
             * @param string[] $encrypted Encrypted column names
             * @param array<string, string[]> $stored Stored ciphertexts per column
             */
            public function __construct(array $encrypted, array $stored)
            {
                $this->encrypted = $encrypted;
                $this->stored = $stored;
            }

            /**
             * @param string $key Column name
             * @return bool Whether the column is listed as encrypted
             */
            protected function isEncryptedField(string $key): bool
            {
                return in_array($key, $this->encrypted, true);
            }

            /**
             * @param string $key Column name
             * @return string[] The given ciphertexts
             */
            protected function distinctStoredValues(string $key): array
            {
                return $this->stored[$key] ?? [];
            }
        };
        $handler->setSurveyId(1);

        return $handler;
    }
}
