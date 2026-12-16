<?php

/**
 * This file is part of LimeSurvey
 * Helper to find values that a spreadsheet would run as a formula
 */

namespace LimeSurvey\Helpers;

/**
 * Finds values that a spreadsheet application (Excel, LibreOffice, Google Sheets...) would run
 * as a formula when it opens an exported file, such as a CSV file.
 *
 * Exports use it to put an apostrophe before these values, so that they are shown as text
 * (CSV injection, see https://owasp.org/www-community/attacks/CSV_Injection).
 */
class SpreadsheetFormulaHelper
{
    /** @var string[] First characters that make a spreadsheet read a value as a formula */
    private const FORMULA_START_CHARACTERS = ['=', '+', '-', '@', "\t", "\r"];

    /**
     * Returns whether a spreadsheet would run the value as a formula.
     *
     * Numeric values (for example "-5" or "+1") are not formulas: they stay numbers.
     *
     * @param mixed $value The exported value
     * @return boolean True if the value is a string starting with =, +, -, @, a tab or a carriage return, and is not a number
     */
    public static function isFormula($value)
    {
        if (!is_string($value) || $value === '' || is_numeric($value)) {
            return false;
        }
        return in_array($value[0], self::FORMULA_START_CHARACTERS, true);
    }
}
