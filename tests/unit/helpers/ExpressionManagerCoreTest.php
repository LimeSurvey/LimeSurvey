<?php

namespace ls\tests\unit\helpers;

use ls\tests\TestBaseClass;

/**
 * Test expression evaluation in PHP vs JS.
 *
 * @see https://bugs.limesurvey.org/view.php?id=12613
 * @since 2017-06-16
 * @group em
 */
class ExpressionManagerCoreTest extends TestBaseClass
{
    /**
     * Expression evaluation test cases.
     * Each entry: [variable value, expression, expected boolean result]
     * The SGQA variable 563168X136X5376 is registered with the given value before evaluation.
     * Note: many "false" results come from the EM's type-mismatch rules (numeric vs string).
     * @var array
     */
    public function expressionProvider(): array
    {
        return [
            'empty == space'       => ['', '((563168X136X5376.NAOK == " "))', false],
            'zero == space'        => ['0', '((563168X136X5376.NAOK == " "))', false],
            'zero == empty'        => ['0', '((563168X136X5376.NAOK == ""))', false],
            'empty != space'       => ['', '((563168X136X5376.NAOK != " "))', true],
            'three != space'       => ['3', '((563168X136X5376.NAOK != " "))', true],
            'three != empty'       => ['3', '((563168X136X5376.NAOK != ""))', true],
            'empty != empty'       => ['', '((563168X136X5376.NAOK != ""))', false],
            'empty < space'        => ['', '((563168X136X5376.NAOK < " "))', true],
            'three < space'        => ['3', '((563168X136X5376.NAOK < " "))', false],
            'three < A'            => ['3', '((563168X136X5376.NAOK < "A"))', false],
            'three <= space'       => ['3', '((563168X136X5376.NAOK <= " "))', false],
            'three <= empty'       => ['3', '((563168X136X5376.NAOK <= ""))', false],
            'empty <= space'       => ['', '((563168X136X5376.NAOK <= " "))', true],
            'empty > space'        => ['', '((563168X136X5376.NAOK > " "))', false],
            'three > space'        => ['3', '((563168X136X5376.NAOK > " "))', false],
            'space > space'        => [' ', '((563168X136X5376.NAOK > " "))', false],
            'empty >= empty'       => ['', '((563168X136X5376.NAOK >= ""))', true],
            'empty >= space'       => ['', '((563168X136X5376.NAOK >= " "))', false],
            'three >= space'       => ['3', '((563168X136X5376.NAOK >= " "))', false],
        ];
    }

    public function testBasicEvaluation(): void
    {
        // Verify the core evaluator works with a simple arithmetic expression.
        $em = new \ExpressionManager();
        $result = $em->RDP_Evaluate('1 + 2');
        $this->assertTrue($result, 'Expression "1 + 2" should evaluate without errors');
        $this->assertEquals(3, $em->GetResult());
    }

    /**
     * Each entry: [expression, expected result]
     * @return array
     */
    public function leadingDotNumberProvider(): array
    {
        return [
            'alone'                  => ['.5', 0.5],
            'after an operator'      => ['2*.5', 1.0],
            'before an operator'     => ['.5+.25', 0.75],
            'as function argument'   => ['sum(1, .5)', 1.5],
            'equation of the report' => ['sum(500,350,500,500)/100/20*.1*100', 9.25],
        ];
    }

    /**
     * A number written without the leading zero (.5) is a number, not an unknown variable.
     *
     * @see https://bugs.limesurvey.org/view.php?id=8342
     * @dataProvider leadingDotNumberProvider
     * @param string $expression
     * @param float $expected
     * @return void
     */
    public function testNumberWithLeadingDot(string $expression, float $expected): void
    {
        $em = new \ExpressionManager();
        $result = $em->RDP_Evaluate($expression);
        $this->assertTrue($result, 'Expression should evaluate without errors (errors: ' . implode('; ', array_column($em->GetErrors(), 0)) . ')');
        $this->assertEqualsWithDelta($expected, $em->GetResult(), 1e-12);
    }

    /**
     * The check for a number with a leading dot must not change how variables with attributes are read.
     *
     * @return void
     */
    public function testVariableWithAttributeIsStillOneWord(): void
    {
        $em = new \ExpressionManager();
        foreach (['Q1.NAOK', 'self.sq_1.value', 'that.Q1.sq_1.shown', 'TOKEN:ATTRIBUTE_1', 'Q1.1'] as $name) {
            $tokens = $em->Tokenize($name, false);
            $this->assertCount(1, $tokens, $name);
            $this->assertSame($name, $tokens[0][0], $name);
            $this->assertSame('WORD', $tokens[0][2], $name);
        }
        $tokens = $em->Tokenize('Q1*.5', false);
        $this->assertSame(['WORD', 'BINARYOP', 'NUMBER'], array_column($tokens, 2));
    }

    /**
     * A non-breaking space (as inserted by the HTML editor) is whitespace between tokens.
     *
     * @see https://bugs.limesurvey.org/view.php?id=18493
     * @return void
     */
    public function testNonBreakingSpaceIsWhitespace(): void
    {
        $em = new \ExpressionManager();
        $result = $em->RDP_Evaluate("1\u{00A0}OR 0");
        $this->assertTrue($result, 'Expression should evaluate without errors (errors: ' . implode('; ', array_column($em->GetErrors(), 0)) . ')');
        $this->assertTrue($em->GetResult());

        $em = new \ExpressionManager();
        $result = $em->RDP_Evaluate("1\u{00A0}\u{00A0}+ 2");
        $this->assertTrue($result, 'Expression should evaluate without errors (errors: ' . implode('; ', array_column($em->GetErrors(), 0)) . ')');
        $this->assertEquals(3, $em->GetResult());
    }

    /**
     * Non-breaking spaces inside a quoted string are kept.
     *
     * @return void
     */
    public function testNonBreakingSpaceInStringIsKept(): void
    {
        $em = new \ExpressionManager();
        $result = $em->RDP_Evaluate("\"a\u{00A0}b\"");
        $this->assertTrue($result);
        $this->assertSame("a\u{00A0}b", $em->GetResult());
    }

    /**
     * Expressions with an on-page question variable, and how often the generated JavaScript
     * reads it as entered (LEMval with keepText) and converted to a number (plain LEMval).
     * @return array
     */
    public function regexMatchJavaScriptProvider(): array
    {
        return [
            'regexMatch argument'              => ['regexMatch("/^\\+[0-9]+$/", Q1.NAOK)', 1, 0],
            'regex validation equation'        => ['(if(is_empty(Q1.NAOK),0,!regexMatch("/^\\+[0-9]+$/", Q1.NAOK)))', 1, 1],
            'arithmetic inside regexMatch'     => ['regexMatch("/^[0-9]+$/", Q1.NAOK + 1)', 0, 1],
            'other function inside regexMatch' => ['regexMatch("/^[0-9]+$/", sum(Q1.NAOK))', 0, 1],
            'comparison'                       => ['Q1.NAOK > 1', 0, 1],
        ];
    }

    /**
     * A text answer like '+123' must be matched by regexMatch in the browser as entered, as on the server.
     *
     * @see https://bugs.limesurvey.org/view.php?id=19212
     * @dataProvider regexMatchJavaScriptProvider
     * @param string $expression
     * @param int $keepTextCount Expected number of LEMval calls with keepText
     * @param int $convertedCount Expected number of plain LEMval calls
     * @return void
     */
    public function testRegexMatchJavaScriptKeepsTextAnswer(string $expression, int $keepTextCount, int $convertedCount): void
    {
        \Yii::import('application.helpers.expressions.em_manager_helper', true);
        $lem = \LimeExpressionManager::singleton();
        $knownVars = new \ReflectionProperty($lem, 'knownVars');
        $savedKnownVars = $knownVars->getValue($lem);
        $lem->setKnownVars([
            'Q1' => [
                'code' => '+123',
                'jsName' => 'java563168X136X5376',
                'jsName_on' => 'java563168X136X5376',
                'readWrite' => 'Y',
                'type' => 'T',
            ],
        ]);
        try {
            $em = new \ExpressionManager();
            $this->assertTrue($em->RDP_Evaluate($expression), "Expression should evaluate without errors: $expression");
            $js = $em->GetJavaScriptEquivalentOfExpression();
        } finally {
            $knownVars->setValue($lem, $savedKnownVars);
        }
        $this->assertSame($keepTextCount, substr_count($js, "LEMval('Q1.NAOK', true)"), $js);
        $this->assertSame($convertedCount, substr_count($js, "LEMval('Q1.NAOK') "), $js);
    }

    /**
     * Each entry: [expression, whether the page must round the result like PHP prints it]
     * @return array
     */
    public function roundedReplacementProvider(): array
    {
        return [
            'calculation'            => ['Q1 / 100 * 0.1', true],
            'function'               => ['sqrt(Q1)', true],
            'plain variable'         => ['Q1', false],
            'variable with attribute' => ['Q1.NAOK', false],
        ];
    }

    /**
     * A calculated result is rounded in the page to the digits PHP prints (9.25, not 9.250000000000002),
     * an answer shown as it was entered is not.
     *
     * @see https://bugs.limesurvey.org/view.php?id=8342
     * @dataProvider roundedReplacementProvider
     * @param string $expression
     * @param bool $rounded
     * @return void
     */
    public function testCalculatedResultIsRoundedInPage(string $expression, bool $rounded): void
    {
        $this->withKnownVars(
            [
                'Q1' => [
                    'code' => '1850',
                    'jsName' => 'java563168X136X5376',
                    'jsName_on' => 'java563168X136X5376',
                    'readWrite' => 'Y',
                    'type' => 'N',
                ],
            ],
            function () use ($expression, $rounded) {
                $em = new \ExpressionManager();
                $this->assertTrue($em->RDP_Evaluate($expression), "Expression should evaluate without errors: $expression");
                $js = $em->GetJavaScriptFunctionForReplacement(1, 'LEMtailor_Q_1_1', $expression);
                $this->assertStringContainsString('.html(LEMfixnum(', $js);
                $this->assertSame($rounded ? 1 : 0, substr_count($js, 'LEMroundFloat('), $js);
            }
        );
    }

    /**
     * A dual scale cell can be referenced by its field name (Q123_S456#0) as it could by its SGQA code before 7.0.
     *
     * @see https://bugs.limesurvey.org/view.php?id=20836
     * @return void
     */
    public function testDualScaleFieldNameIsOneVariable(): void
    {
        \Yii::import('application.helpers.expressions.em_manager_helper', true);
        $lem = \LimeExpressionManager::singleton();
        $knownVars = new \ReflectionProperty($lem, 'knownVars');
        $savedKnownVars = $knownVars->getValue($lem);
        $vars = [];
        foreach ([0 => 'A2', 1 => 'B3'] as $scale => $code) {
            $vars['Q1_S2#' . $scale] = [
                'code' => $code,
                'jsName' => 'javaQ1_S2_' . $scale,
                'jsName_on' => 'javaQ1_S2_' . $scale,
                'readWrite' => 'Y',
                'type' => '1',
            ];
        }
        $lem->setKnownVars($vars);
        try {
            $em = new \ExpressionManager();
            $this->assertTrue($em->RDP_Evaluate('Q1_S2#0'), implode('; ', $em->GetErrors()));
            $this->assertSame('A2', $em->GetResult());
            $this->assertTrue($em->RDP_Evaluate('Q1_S2#1.NAOK == "B3"'), implode('; ', $em->GetErrors()));
            $this->assertTrue($em->GetResult());
            $this->assertStringContainsString("LEMval('Q1_S2#1.NAOK')", $em->GetJavaScriptEquivalentOfExpression());
            // A plain field name without a scale suffix is still an unknown word, not part of a '#' variable
            $this->assertFalse($em->RDP_Evaluate('Q1_S2'));
        } finally {
            $knownVars->setValue($lem, $savedKnownVars);
        }
    }

    /**
     * Expressions using the variable Q1 of an irrelevant question, and their expected result.
     * @return array
     */
    public function irrelevantVariableProvider(): array
    {
        return [
            'variable is null'          => ['is_null(Q1)', true],
            'regexMatch no match'       => ["regexMatch('/^[A-Za-z]+$/', Q1)", 0],
            'regexMatch empty match'    => ["regexMatch('/^$/', Q1)", 1],
            'is_int'                    => ['is_int(Q1)', 0],
            'htmlspecialchars'          => ['htmlspecialchars(Q1)', ''],
            'built-in string function'  => ['trim(Q1)', ''],
            'built-in string parameter' => ["str_replace('a', 'b', Q1)", ''],
            'built-in float parameter'  => ['number_format(Q1)', '0'],
            'built-in int parameter'    => ["str_pad('a', Q1)", 'a'],
            'numeric check kept'        => ['sqrt(Q1)', NAN],
            'substr start'              => ["substr('abc', Q1)", 'abc'],
        ];
    }

    /**
     * Functions get null for a variable of an irrelevant question and must handle it like PHP did before 8.1, without deprecation notices.
     *
     * @see https://bugs.limesurvey.org/view.php?id=20867
     * @dataProvider irrelevantVariableProvider
     * @param string $expression
     * @param mixed $expected
     * @return void
     */
    public function testFunctionWithIrrelevantVariable(string $expression, $expected): void
    {
        $this->withKnownVars(
            [
                'Q1' => [
                    'code' => 'abc',
                    'sgqa' => '1X1X1',
                    'qid' => 1,
                    'gseq' => 0,
                    'jsName' => 'java1X1X1',
                    'jsName_on' => 'java1X1X1',
                    'readWrite' => 'Y',
                    'type' => 'S',
                ],
            ],
            function () use ($expression, $expected) {
                $em = new \ExpressionManager();
                $this->assertTrue($em->RDP_Evaluate($expression), implode('; ', array_column($em->GetErrors(), 0)));
                if (is_float($expected) && is_nan($expected)) {
                    $this->assertNan($em->GetResult());
                } else {
                    $this->assertSame($expected, $em->GetResult());
                }
            }
        );
    }

    /**
     * A participant attribute that is NULL in the database is an empty value, without a "null as array offset" notice.
     *
     * @return void
     */
    public function testParticipantAttributeWithNullValue(): void
    {
        $this->withKnownVars(
            [
                'TOKEN:VALIDFROM' => [
                    'code' => null,
                    'jsName' => '',
                    'jsName_on' => '',
                    'readWrite' => 'N',
                ],
            ],
            function () {
                $em = new \ExpressionManager();
                $this->assertTrue($em->RDP_Evaluate('TOKEN:VALIDFROM'), implode('; ', array_column($em->GetErrors(), 0)));
                $this->assertSame('', $em->GetResult());
            }
        );
    }

    /**
     * A function call PHP rejects with a TypeError is an expression error, whatever the number of arguments, instead of an error page.
     *
     * @return void
     */
    public function testFunctionTypeErrorIsExpressionError(): void
    {
        foreach (["number_format('abc')", "str_repeat('a', 'abc')", "substr('abc', 1, 'abc')"] as $expression) {
            $em = new \ExpressionManager();
            $this->assertFalse($em->RDP_Evaluate($expression), $expression);
            $this->assertNotEmpty($em->GetErrors(), $expression);
        }
    }

    /**
     * Each entry: [expression with a static part and the on-page variable Q2, static value expected in its JavaScript]
     * @return array
     */
    public function staticPartProvider(): array
    {
        return [
            'static attribute' => ['join(Q1.question, Q2)', "'Text of Q1'"],
            'static function'  => ['join(staticUpper("text"), Q2)', "'TEXT'"],
        ];
    }

    /**
     * An expression with a static part (.question, a function without JavaScript equivalent) must not turn
     * the following expressions of the same text into static ones, nor lose the dynamic variables of its own JavaScript.
     *
     * @see https://bugs.limesurvey.org/view.php?id=14817
     * @dataProvider staticPartProvider
     * @param string $expression
     * @param string $staticJs
     * @return void
     */
    public function testStaticPartKeepsFollowingExpressionsDynamic(string $expression, string $staticJs): void
    {
        $vars = [];
        foreach (['Q1' => 0, 'Q2' => 1] as $code => $qseq) {
            $vars[$code] = [
                'code' => '',
                'question' => 'Text of ' . $code,
                'gseq' => 0,
                'qseq' => $qseq,
                'jsName' => 'java' . $code,
                'jsName_on' => 'java' . $code,
                'readWrite' => 'Y',
                'type' => 'S',
            ];
        }
        $this->withKnownVars(
            $vars,
            function () use ($expression, $staticJs) {
                $em = new \ExpressionManager();
                // A function without JavaScript equivalent: its result is a static value in the page
                $em->RegisterFunctions(['staticUpper' => ['strtoupper', null, '', 'string staticUpper(string)', '', 1]]);
                $em->sProcessStringContainingExpressions('{' . $expression . '} {Q2}', 1, 1, 1, 0, 1);
                $substitutions = $em->GetCurrentSubstitutionInfo();
                $this->assertSame(
                    ['{' . $expression . '}', '{Q2}'],
                    array_column($substitutions, 'raw'),
                    'Both expressions use an on-page variable and must be updated in the page'
                );
                $this->assertStringContainsString($staticJs, $substitutions[0]['js']);
                $this->assertStringContainsString("LEManyNA('Q2')", $substitutions[0]['js']);
                $this->assertContains('Q2', $em->GetAllVarsUsed());
                $this->assertSame([], $em->GetErrors());
            }
        );
    }

    /**
     * Run $test with the expression manager knowing only $vars, inside a survey session without relevance information
     * @param array $vars
     * @param callable $test
     * @return void
     */
    private function withKnownVars(array $vars, callable $test): void
    {
        \Yii::import('application.helpers.expressions.em_manager_helper', true);
        $lem = \LimeExpressionManager::singleton();
        $knownVars = new \ReflectionProperty($lem, 'knownVars');
        $sessid = new \ReflectionProperty($lem, 'sessid');
        $savedKnownVars = $knownVars->getValue($lem);
        $savedSessid = $sessid->getValue($lem);
        $lem->setKnownVars($vars);
        $sessid->setValue($lem, 'survey_test');
        try {
            $test();
        } finally {
            $knownVars->setValue($lem, $savedKnownVars);
            $sessid->setValue($lem, $savedSessid);
        }
    }

    /**
     * @dataProvider expressionProvider
     */
    public function testExpressionEvaluation(string $varValue, string $expression, bool $expected): void
    {
        \Yii::import('application.helpers.expressions.em_manager_helper', true);
        \LimeExpressionManager::setValueToKnowVar('563168X136X5376', $varValue);

        $em = new \ExpressionManager();
        $success = $em->RDP_Evaluate($expression);
        $this->assertTrue($success, "Expression should evaluate without errors: $expression (errors: " . implode('; ', $em->GetErrors()) . ")");
        $this->assertSame($expected, $em->GetResult(), "With var='$varValue', expression: $expression");
    }
}
