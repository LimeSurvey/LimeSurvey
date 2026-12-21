<?php

namespace ls\tests\unit\helpers;

use LimeSurvey\Helpers\SortHelper;
use ls\tests\TestBaseClass;

/**
 * Comparison of strings by the language-aware sort helper.
 */
class SortHelperTest extends TestBaseClass
{
    /**
     * Forget the sort helper, so the next test gets a fresh instance with the collator.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        (new \ReflectionProperty(SortHelper::class, 'instance'))->setValue(null, null);
        parent::tearDown();
    }

    /**
     * Turkish words are sorted with "I" among the words with a dotless "ı", not after the dotted "İ".
     *
     * @testdox Turkish order keeps capital I with the dotless i
     * @requires extension intl
     * @return void
     */
    public function testTurkishOrder(): void
    {
        $words = ['İnci', 'inek', 'Irmak', 'ılık'];
        usort($words, [SortHelper::getInstance('tr'), 'compare']);
        $this->assertSame(['ılık', 'Irmak', 'İnci', 'inek'], $words);
    }

    /**
     * Pairs of strings and whether they are the same text apart from case.
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: bool}> Case name => language,
     *     first string, second string and the expected result
     */
    public function equalIgnoringCaseProvider(): array
    {
        return [
            'case differs' => ['en', 'Banana', 'BANANA', true],
            'other text' => ['en', 'Banana', 'Bananas', false],
            'accent differs' => ['en', 'resume', 'résumé', false],
            'precomposed and decomposed accent' => ['en', "\u{00E9}t\u{00E9}", "e\u{0301}te\u{0301}", true],
            'Turkish capital I and dotless i' => ['tr', 'Irmak', 'ırmak', true],
            'Turkish capital I and dotted i' => ['tr', 'Irmak', 'irmak', false],
            'Turkish capital dotted I and dotted i' => ['tr', 'İnci', 'inci', true],
            'Japanese small and large kana' => ['ja', 'キャノン', 'キヤノン', false],
            'full-width and normal letters' => ['en', 'ＡＢＣ', 'ABC', false],
        ];
    }

    /**
     * The collator compares the strings without case, by the rules of the language.
     *
     * @testdox Strings are equal ignoring case by the rules of the language
     * @dataProvider equalIgnoringCaseProvider
     * @requires extension intl
     * @param string $language LimeSurvey language code
     * @param string $a First string
     * @param string $b Second string
     * @param bool $expected Whether the strings should be equal
     * @return void
     */
    public function testIsEqualIgnoringCase(string $language, string $a, string $b, bool $expected): void
    {
        $this->assertSame($expected, SortHelper::getInstance($language)->isEqualIgnoringCase($a, $b));
    }

    /**
     * Case variants stay next to each other even when another variant of the letter, such as
     * a full-width one, would sort between them.
     *
     * @testdox Case variants are sorted next to each other
     * @requires extension intl
     * @return void
     */
    public function testCaseVariantsStayAdjacent(): void
    {
        $words = ['Ａ', 'A', 'ａ', 'a'];
        usort($words, [SortHelper::getInstance('en'), 'compare']);
        $this->assertSame(['a', 'A', 'ａ', 'Ａ'], $words);
    }

    /**
     * Comparing without case must not change how the helper sorts afterwards.
     *
     * @testdox The equality check leaves the sort order case-sensitive
     * @requires extension intl
     * @return void
     */
    public function testEqualityCheckKeepsSortStrength(): void
    {
        $sorter = SortHelper::getInstance('en');
        $this->assertTrue($sorter->isEqualIgnoringCase('Banana', 'BANANA'));
        $this->assertNotSame(0, $sorter->compare('Banana', 'BANANA'));
    }

    /**
     * A language without lowercase rules of its own falls back to the general rules, also when
     * intl throws exceptions instead of returning null.
     *
     * @testdox The helper works when intl throws exceptions
     * @requires extension intl
     * @return void
     */
    public function testIntlExceptions(): void
    {
        $previous = ini_set('intl.use_exceptions', '1');
        try {
            $sorter = SortHelper::getInstance('en');
            $this->assertTrue($sorter->isEqualIgnoringCase('Banana', 'BANANA'));
        } finally {
            ini_set('intl.use_exceptions', (string) $previous);
        }
    }

    /**
     * Without php-intl, case variants of non-ASCII letters are compared as equal and sorted next to each other.
     *
     * @testdox Without php-intl, strings are compared lowercased
     * @return void
     */
    public function testFallbackWithoutIntl(): void
    {
        $sorter = SortHelper::getInstance('en');
        (new \ReflectionProperty(SortHelper::class, 'collator'))->setValue(null, null);

        $this->assertTrue($sorter->isEqualIgnoringCase('Äpfel', 'äpfel'));
        $this->assertFalse($sorter->isEqualIgnoringCase('Äpfel', 'Öl'));
        $words = ['Äpfel', 'Öl', 'äpfel'];
        usort($words, [$sorter, 'compare']);
        $this->assertSame(['Äpfel', 'äpfel', 'Öl'], $words);
    }
}
