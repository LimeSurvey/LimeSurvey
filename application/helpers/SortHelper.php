<?php

/**
* This file is part of LimeSurvey
* Offer some helper for sorting
* @since 6.3.7
*/

namespace LimeSurvey\Helpers;

use Yii;

/**
 * Language-aware string sorting
 *
 * PHP's native sort functions compare strings byte by byte, so text with accented or other
 * non-ASCII characters is ordered incorrectly (e.g. "États-Unis" sorts after "Zambie").
 * This helper was introduced to fix that for alphabetically ordered answer options and
 * subquestions (issue #19206, used by QuestionOrderingService).
 *
 * When the php-intl extension is available, sorting is done by \Collator using the locale
 * (CLDR code) of the given LimeSurvey language, which gives correct, language-specific
 * alphabetical order. php-intl is not a hard requirement of LimeSurvey, so without it the
 * helper falls back to PHP's native sort functions (case-insensitive for strings) and logs
 * a warning; accented characters are then not ordered correctly.
 *
 * Usage: SortHelper::getInstance($language)->asort($array, SortHelper::SORT_STRING);
 * The instance is a singleton that is recreated whenever a different language is requested.
 */
class SortHelper
{
    /** @var integer flag for regular sort */
    public const SORT_REGULAR = 0;
    /** @var integer flag for numeric sort */
    public const SORT_NUMERIC = 1;
    /** @var integer flag for string sort */
    public const SORT_STRING = 2;

    /**
     * @var self Singleton
     */
    private static $instance = null;

    /**
     * @var string current language
     */
    private static $language = null;
    /**
     * @var \Collator if possible
     */
    private static $collator = null;
    /**
     * @var \Transliterator|null lowercases by the case rules of the language, set together with the collator
     */
    private static $lowercaser = null;

    /**
     * Set the language when construct
     *
     * @param string $language LimeSurvey language code used to pick the collation locale
     * @return void
     */
    private function __construct($language)
    {
        self::$language = $language;
        if (class_exists('Collator')) {
            $locale = $language;
            $languageData = getLanguageData();
            if (isset($languageData[$language]['cldr'])) {
                $locale = $languageData[$language]['cldr'];
            }
            self::$collator = new \Collator($locale);
            // ICU only has lowercase rules of its own for a few languages (e.g. Turkish), others use the general rules
            try {
                self::$lowercaser = \Transliterator::create(\Locale::getPrimaryLanguage($locale) . '-Lower');
            } catch (\IntlException $e) {
                // Thrown instead of returning null when intl.use_exceptions is on
                self::$lowercaser = null;
            }
            self::$lowercaser = self::$lowercaser ?: \Transliterator::create('Any-Lower');
        } else {
            Yii::log(
                "For better alphabetical ordering : you need php-intl.",
                'warning',
                'application.helpers.sorthelper.construct'
            );
        }
    }

    /**
     * Get the sort helper for a language, (re)creating it when the language changes
     *
     * @param string $language LimeSurvey language code used to pick the collation locale
     * @return self
     */
    public static function getInstance($language)
    {
        if (empty(self::$instance) || $language !== self::$language) {
            self::$instance = new self($language);
        }

        return self::$instance;
    }

    /**
     * Sort array maintaining index association
     * @see asort and Collator::asort
     * @param string[] $array to sort
     * @param integer $flags in self::SORT_REGULAR (default or invalid), self::SORT_NUMERIC, self::SORT_STRING
     * @return boolean, see Collator::asort
     */
    public function asort(array &$array, int $flags = self::SORT_REGULAR): bool
    {
        if (is_null(self::$collator)) {
            return asort($array, self::getFlag($flags));
        }
        return self::$collator->asort($array, self::getFlag($flags));
    }

    /**
     * Sort array maintaining index association in reverse order
     * @param string[] $array to sort
     * @param integer $flags in self::SORT_REGULAR (default or invalid), self::SORT_NUMERIC, self::SORT_STRING
     * @return boolean, see Collator::asort
     * @see arsort and Collator::asort
     */
    public function arsort(array &$array, int $flags = self::SORT_REGULAR): bool
    {
        if (is_null(self::$collator)) {
            return arsort($array, self::getFlag($flags));
        }

        // Use our own asort method and then reverse the array
        $result = $this->asort($array, $flags);
        if ($result) {
            $array = array_reverse($array, true); // true preserves keys
        }
        return $result;
    }

    /**
     * Compare two strings in alphabetical order of the language.
     *
     * Strings that isEqualIgnoringCase() treats as equal are adjacent in this order, so a sorted
     * list keeps them together. With php-intl, the strings are therefore compared lowercased
     * first, and only strings equal apart from case are ordered by their case. Otherwise the
     * collator would put e.g. the full-width "ａ" between "a" and "A". Without php-intl, the
     * strings are compared lowercased, which also keeps case variants of non-ASCII letters together.
     *
     * @param string $a First string
     * @param string $b Second string
     * @return int Negative if $a comes first, positive if $b comes first, 0 if they are equal
     */
    public function compare(string $a, string $b): int
    {
        if (is_null(self::$collator)) {
            return strcmp(mb_strtolower($a), mb_strtolower($b));
        }
        $result = (int) self::$collator->compare(
            self::$lowercaser->transliterate($a),
            self::$lowercaser->transliterate($b)
        );
        return $result !== 0 ? $result : (int) self::$collator->compare($a, $b);
    }

    /**
     * Whether two strings are the same text, ignoring case.
     *
     * With php-intl, both strings are lowercased by the case rules of the language (e.g. Turkish
     * "I" and "ı") and then compared by the collator, which treats differently encoded but
     * identical characters (e.g. a precomposed and a decomposed "é") as equal, but keeps other
     * differences such as small and large kana or full-width and normal letters. Without
     * php-intl, the strings are compared lowercased.
     *
     * @param string $a First string
     * @param string $b Second string
     * @return bool True if the strings are equal apart from case
     */
    public function isEqualIgnoringCase(string $a, string $b): bool
    {
        if (is_null(self::$collator)) {
            return mb_strtolower($a) === mb_strtolower($b);
        }
        return self::$collator->compare(
            self::$lowercaser->transliterate($a),
            self::$lowercaser->transliterate($b)
        ) === 0;
    }

    /**
     * Returns the sort flag for the sort function in use (Collator or PHP fallback)
     *
     * String sorting in the PHP fallback is case-insensitive.
     *
     * @param integer $type One of self::SORT_REGULAR, self::SORT_NUMERIC, self::SORT_STRING
     * @return integer Collator::SORT_* flag when Collator is available, else PHP SORT_* flag(s)
     */
    private static function getFlag($type)
    {
        if (is_null(self::$collator)) {
            switch ($type) {
                case self::SORT_STRING:
                    return SORT_STRING | SORT_FLAG_CASE;
                case self::SORT_NUMERIC:
                    return SORT_NUMERIC;
                case self::SORT_REGULAR:
                default:
                    return SORT_REGULAR;
            }
        }
        switch ($type) {
            case self::SORT_STRING:
                return \Collator::SORT_STRING;
            case self::SORT_NUMERIC:
                return \Collator::SORT_NUMERIC;
            case self::SORT_REGULAR:
            default:
                return \Collator::SORT_REGULAR;
        }
    }
}
