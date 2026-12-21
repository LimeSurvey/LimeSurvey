<?php

namespace ls\tests\unit\helpers;

use ls\tests\TestBaseClass;

/**
 * Test Expression manager PHP function
 *
 * @since 2022-09-30
 * @group em
 */
class ExpressionCoreFunctionsTest extends TestBaseClass
{
    /**
     * @group me
     */
    public function testIntFunction()
    {
        /* array : result must be true */
        $isIntValue = array(
            "3",
            "0",
            "3.00000",
            "300000",
            "000" // situation on 2022-09-30
        );
        /* array : result must be false */
        $isNotIntValue = array(
            "3.1",
            "a1",
            "3.000001",
            "",
        );
        foreach ($isIntValue as $value) {
            $this->assertEquals(1, exprmgr_int($value), "{$value} is not an integer with exprmgr_int");
        }
        foreach ($isNotIntValue as $value) {
            $this->assertEquals(0, exprmgr_int($value), "{$value} is not an integer with exprmgr_int");
        }
    }

    /**
     * exprmgr_convert_value maps a value using from/to lists. An exact match must
     * return the mapped value in strict mode, including for decimal scale points:
     * abs() then yields a float 0.0, and in PHP `0.0 === 0` is false, which used to
     * make strict mode return null for exact decimal matches.
     *
     * @group em
     * @return void
     */
    public function testConvertValueStrictMode()
    {
        // Exact decimal match in strict mode must return the mapped value
        // (regression: previously returned null because abs() produced float 0.0).
        $this->assertSame(
            "20",
            exprmgr_convert_value(2.5, 1, "1.5,2.5,3.5", "10,20,30"),
            "convert_value should map an exact decimal match in strict mode"
        );
        // Expression manager passes literals and answers as strings.
        $this->assertSame(
            "20",
            exprmgr_convert_value("2.5", "1", "1.5,2.5,3.5", "10,20,30"),
            "convert_value should map an exact decimal match in strict mode with string parameters"
        );
        // "2" and "2.0" are the same number.
        $this->assertSame(
            "20",
            exprmgr_convert_value("2", 1, "1.0,2.0,3.0", "10,20,30"),
            "convert_value should map a whole number to a decimal list entry in strict mode"
        );
        // Exact integer match in strict mode (was already working).
        $this->assertSame(
            "20",
            exprmgr_convert_value(2, 1, "1,2,3", "10,20,30"),
            "convert_value should map an exact integer match in strict mode"
        );
        // No exact match in strict mode returns null.
        $this->assertNull(
            exprmgr_convert_value(2.4, 1, "1.5,2.5,3.5", "10,20,30"),
            "convert_value strict mode returns null when there is no exact match"
        );
    }

    /**
     * In non-strict mode exprmgr_convert_value returns the entry of the closest value.
     * Every $iStrict value except 1 and null is non-strict, including a computed 0 or false
     * (for example `1 - 1` or `Q1 > 5`), as in the JavaScript function LEMconvert_value.
     *
     * @group em
     * @return void
     */
    public function testConvertValueNonStrictMode()
    {
        $nonStrictValues = [
            'int 2' => 2,
            'string 0' => "0",
            'int 0' => 0,
            'float 0' => 0.0,
            'false' => false,
        ];
        foreach ($nonStrictValues as $label => $strict) {
            $this->assertSame(
                "20",
                exprmgr_convert_value(2.4, $strict, "1.5,2.5,3.5", "10,20,30"),
                "convert_value should return the closest value with iStrict {$label}"
            );
            $this->assertSame(
                "20",
                exprmgr_convert_value(2.5, $strict, "1.5,2.5,3.5", "10,20,30"),
                "convert_value should return an exact match with iStrict {$label}"
            );
        }
        // Values below the first and above the last entry.
        $this->assertSame("10", exprmgr_convert_value(-4, 0, "1.5,2.5,3.5", "10,20,30"));
        $this->assertSame("30", exprmgr_convert_value(99, 0, "1.5,2.5,3.5", "10,20,30"));
        // The lists do not need to be sorted.
        $this->assertSame("30", exprmgr_convert_value(3.4, 0, "2.5,1.5,3.5", "20,10,30"));
    }

    /**
     * exprmgr_convert_value returns the mapped value without the spaces around it,
     * so the lists can be written with a space after each comma.
     * Only the default characters of PHP trim() are removed, a no-break space (U+00A0) is kept:
     * LEMconvert_value removes the same characters.
     *
     * @group em
     * @return void
     */
    public function testConvertValueTrimsMappedValue()
    {
        $this->assertSame(
            "20",
            exprmgr_convert_value(2.5, 1, "1.5, 2.5, 3.5", "10, 20, 30"),
            "convert_value should trim the mapped value of an exact match"
        );
        $this->assertSame(
            "20",
            exprmgr_convert_value(2.4, 0, "1.5, 2.5, 3.5", "10, 20, 30"),
            "convert_value should trim the mapped value of the closest value"
        );
        $this->assertSame(
            "B",
            exprmgr_convert_value(2, 1, "1,2,3", "A,\t B \n,C"),
            "convert_value should trim tabs and line breaks of an exact match"
        );
        $this->assertSame(
            "B",
            exprmgr_convert_value(2.2, 0, "1,2,3", "A,\t B \n,C"),
            "convert_value should trim tabs and line breaks of the closest value"
        );
        $noBreakSpace = "\u{00A0}";
        $this->assertSame(
            $noBreakSpace . "B" . $noBreakSpace,
            exprmgr_convert_value(2, 1, "1,2,3", "A," . $noBreakSpace . "B" . $noBreakSpace . ",C"),
            "convert_value should keep a no-break space around an exact match"
        );
        $this->assertSame(
            $noBreakSpace . "B" . $noBreakSpace,
            exprmgr_convert_value(2.2, 0, "1,2,3", "A," . $noBreakSpace . "B" . $noBreakSpace . ",C"),
            "convert_value should keep a no-break space around the closest value"
        );
    }

    /**
     * exprmgr_convert_value returns null when a parameter is not valid.
     *
     * @group em
     * @return void
     */
    public function testConvertValueInvalidParameters()
    {
        $this->assertNull(
            exprmgr_convert_value("", 0, "1,2,3", "10,20,30"),
            "convert_value returns null for an empty value"
        );
        $this->assertNull(
            exprmgr_convert_value("abc", 0, "1,2,3", "10,20,30"),
            "convert_value returns null for a non-numeric value"
        );
        $this->assertNull(
            exprmgr_convert_value(2, null, "1,2,3", "10,20,30"),
            "convert_value returns null without iStrict"
        );
        $this->assertNull(
            exprmgr_convert_value(2, 0, "1,2,3", "10,20"),
            "convert_value returns null when the lists have a different length"
        );
        $this->assertNull(
            exprmgr_convert_value(2, 0, "1,b,3", "10,20,30"),
            "convert_value returns null when the from list has a non-numeric entry before the match"
        );
    }
}
