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
     * Node script evaluating the JavaScript of an expression in a page.
     * Arguments: root folder, answers by jsName as JSON (null: the question is hidden), JavaScript of the expression.
     * Prints true or false.
     */
    private const NODE_SCRIPT = <<<'JS'
        const fs = require('fs'), vm = require('vm');
        const [root, fields, expression] = process.argv.slice(1);
        const answers = JSON.parse(fields);
        const field = {on: () => field, trigger: () => field, val: () => field};
        const elements = {relevanceG0: {value: 1}};
        const context = {
            $: () => field,
            window: {},
            document: {getElementById: (id) => id in elements ? elements[id] : null},
            console: {ls: {log() {}, warn() {}, error() {}}},
            setTimeout: (callback) => { callback(); return 1; },
            clearTimeout() {},
            LSvar: {sLEMradix: '.', bFixNumAuto: 1, bNumRealValue: 0},
            LEMradix: '.',
            LEMmode: 'survey',
            LEMalias2varName: {},
            LEMvarNameAttr: {}
        };
        Object.keys(answers).forEach((jsName, index) => {
            const code = jsName.substring(4);
            const qid = String(index + 1);
            elements[jsName] = {value: answers[jsName] === null ? '' : answers[jsName]};
            elements['relevance' + qid] = {value: answers[jsName] === null ? 0 : 1};
            context.LEMalias2varName[code] = jsName;
            context.LEMvarNameAttr[jsName] = {jsName: jsName, jsName_on: jsName, sgqa: code, qid: qid, type: 'S', default: '', gseq: 0};
        });
        vm.createContext(context);
        ['node_modules/decimal.js/decimal.js', 'assets/packages/expressions/em_javascript.js'].forEach(
            (file) => vm.runInContext(fs.readFileSync(root + '/' + file, 'utf8'), context)
        );
        console.log(vm.runInContext(expression, context) ? 'true' : 'false');
JS;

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
     * Comparisons with == and != and their result, which must be the same in the browser and on the server.
     * @return array[] Each entry: answers by question code (null: the question is hidden), expression, expected result
     */
    public function equalityProvider(): array
    {
        return [
            // An empty answer is not the answer 0
            'empty == 0'                    => [['Q1' => ''], 'Q1.NAOK == 0', false],
            '0 == empty'                    => [['Q1' => ''], '0 == Q1.NAOK', false],
            'empty eq 0'                    => [['Q1' => ''], 'Q1.NAOK eq 0', false],
            'empty != 0'                    => [['Q1' => ''], 'Q1.NAOK != 0', true],
            'empty ne 0'                    => [['Q1' => ''], 'Q1.NAOK ne 0', true],
            'empty == 0.0'                  => [['Q1' => ''], 'Q1.NAOK == 0.0', false],
            'empty == 0 without NAOK'       => [['Q1' => ''], 'Q1 == 0', false],
            'blank == 0'                    => [['Q1' => ' '], 'Q1.NAOK == 0', false],
            'blank != 0'                    => [['Q1' => ' '], 'Q1.NAOK != 0', true],
            'empty == answer 0'             => [['Q1' => '', 'Q2' => '0'], 'Q1.NAOK == Q2.NAOK', false],
            'empty != answer 0'             => [['Q1' => '', 'Q2' => '0'], 'Q1.NAOK != Q2.NAOK', true],
            'empty texts joined == 0'       => [['Q1' => '', 'Q2' => ''], 'Q1.NAOK + Q2.NAOK == 0', false],
            'trimmed empty == 0'            => [['Q1' => ''], 'trim(Q1.NAOK) == 0', false],
            'empty == calculated 0'         => [['Q1' => ''], 'Q1.NAOK == 0 + 0', false],
            // The answer 0 is not empty
            'answer 0 == empty text'        => [['Q1' => '0'], 'Q1.NAOK == ""', false],
            'answer 0 != empty text'        => [['Q1' => '0'], 'Q1.NAOK != ""', true],
            'answer 0 == blank text'        => [['Q1' => '0'], 'Q1.NAOK == " "', false],
            'answer 0 == empty answer'      => [['Q1' => '0', 'Q2' => ''], 'Q1.NAOK == Q2.NAOK', false],
            // Unchanged comparisons
            'empty == empty text'           => [['Q1' => ''], 'Q1.NAOK == ""', true],
            'empty != empty text'           => [['Q1' => ''], 'Q1.NAOK != ""', false],
            'empty == text 0'               => [['Q1' => ''], 'Q1.NAOK == "0"', false],
            'empty == empty answer'         => [['Q1' => '', 'Q2' => ''], 'Q1.NAOK == Q2.NAOK', true],
            'answer 0 == 0'                 => [['Q1' => '0'], 'Q1.NAOK == 0', true],
            'answer 0 != 0'                 => [['Q1' => '0'], 'Q1.NAOK != 0', false],
            'answer 0 == text 0'            => [['Q1' => '0'], 'Q1.NAOK == "0"', true],
            'answer 0 == answer 0'          => [['Q1' => '0', 'Q2' => '0'], 'Q1.NAOK == Q2.NAOK', true],
            'answer 1 == 1'                 => [['Q1' => '1'], 'Q1.NAOK == 1', true],
            'answer 1 == text 1'            => [['Q1' => '1'], 'Q1.NAOK == "1"', true],
            'answer 1 == 1.0'               => [['Q1' => '1'], 'Q1.NAOK == 1.0', true],
            'answer 1 == 0'                 => [['Q1' => '1'], 'Q1.NAOK == 0', false],
            'text == same text'             => [['Q1' => 'a'], 'Q1.NAOK == "a"', true],
            'text == 0'                     => [['Q1' => 'a'], 'Q1.NAOK == 0', false],
            'text != 0'                     => [['Q1' => 'a'], 'Q1.NAOK != 0', true],
            'sum of empty answers == 0'     => [['Q1' => '', 'Q2' => ''], 'sum(Q1.NAOK, Q2.NAOK) == 0', true],
            // The answer of a hidden question is empty: it is not the answer 0 either
            'hidden == 0'                   => [['Q1' => null], 'Q1.NAOK == 0', false],
            'hidden != 0'                   => [['Q1' => null], 'Q1.NAOK != 0', true],
            'hidden == empty text'          => [['Q1' => null], 'Q1.NAOK == ""', true],
            'hidden == answer 0'            => [['Q1' => null, 'Q2' => '0'], 'Q1.NAOK == Q2.NAOK', false],
            'hidden == empty answer'        => [['Q1' => null, 'Q2' => ''], 'Q1.NAOK == Q2.NAOK', true],
            'hidden == hidden'              => [['Q1' => null, 'Q2' => null], 'Q1.NAOK == Q2.NAOK', true],
            'hidden == sum 0'               => [['Q1' => null, 'Q2' => ''], 'Q1.NAOK == sum(Q2.NAOK)', false],
            'hidden != sum 0'               => [['Q1' => null, 'Q2' => ''], 'Q1.NAOK != sum(Q2.NAOK)', true],
            'sum 0 == (hidden)'             => [['Q1' => null, 'Q2' => ''], '(sum(Q2.NAOK) == (Q1.NAOK))', false],
            'hidden == difference 0'        => [['Q1' => null, 'Q2' => '2', 'Q3' => '2'], 'Q1.NAOK == Q2.NAOK - Q3.NAOK', false],
            'hidden == calculated text'     => [['Q1' => null, 'Q2' => ''], 'Q1.NAOK == trim(Q2.NAOK)', true],
            'empty == sum 0'                => [['Q1' => '', 'Q2' => ''], 'Q1.NAOK == sum(Q2.NAOK)', false],
            // Without NAOK a hidden question makes the whole expression false
            'hidden == 0 without NAOK'      => [['Q1' => null], 'Q1 == 0', false],
            'hidden != 0 without NAOK'      => [['Q1' => null], 'Q1 != 0', false],
            'hidden == sum without NAOK'    => [['Q1' => null, 'Q2' => ''], 'Q1 == sum(Q2.NAOK)', false],
            // The functions comparing their arguments follow the same rules
            'countif 0'                     => [['Q1' => '', 'Q2' => '0', 'Q3' => null], 'countif(0, Q1.NAOK, Q2.NAOK, Q3.NAOK) == 1', true],
            'countif empty text'            => [['Q1' => '', 'Q2' => '0', 'Q3' => null], 'countif("", Q1.NAOK, Q2.NAOK, Q3.NAOK) == 2', true],
            'countif text'                  => [['Q1' => 'a', 'Q2' => '0', 'Q3' => 'a'], 'countif("a", Q1.NAOK, Q2.NAOK, Q3.NAOK) == 2', true],
            'countifop == 0'                => [['Q1' => '', 'Q2' => '0', 'Q3' => null], 'countifop("==", 0, Q1.NAOK, Q2.NAOK, Q3.NAOK) == 1', true],
            'countifop != 0'                => [['Q1' => '', 'Q2' => '0', 'Q3' => '1'], 'countifop("!=", 0, Q1.NAOK, Q2.NAOK, Q3.NAOK) == 2', true],
            'countifop > 0'                 => [['Q1' => '2', 'Q2' => '0', 'Q3' => '1'], 'countifop(">", 0, Q1.NAOK, Q2.NAOK, Q3.NAOK) == 2', true],
            // The operands are found in longer expressions
            'or, first part'                => [['Q1' => '', 'Q2' => '0'], 'Q1.NAOK == 0 or Q2.NAOK == 5', false],
            'or, second part'               => [['Q1' => '', 'Q2' => '5'], 'Q1.NAOK == 0 or Q2.NAOK == 5', true],
            'and'                           => [['Q1' => '0', 'Q2' => ''], 'Q1.NAOK == 0 and Q2.NAOK == 0', false],
            'and with !='                   => [['Q1' => '0', 'Q2' => ''], 'Q1.NAOK == 0 and Q2.NAOK != 0', true],
            'chain, empty'                  => [['Q1' => ''], 'Q1.NAOK == 0 == 1', false],
            'chain, answer 0'               => [['Q1' => '0'], 'Q1.NAOK == 0 == 1', true],
            'chain with !=, empty'          => [['Q1' => ''], 'Q1.NAOK == 0 != 1', true],
            'chain with !=, answer 0'       => [['Q1' => '0'], 'Q1.NAOK == 0 != 1', false],
            'brackets, empty'               => [['Q1' => '', 'Q2' => '0'], '(Q1.NAOK == 0) == (Q2.NAOK == 0)', false],
            'brackets, answer 0'            => [['Q1' => '0', 'Q2' => '0'], '(Q1.NAOK == 0) == (Q2.NAOK == 0)', true],
            'nested brackets'               => [['Q1' => '', 'Q2' => '3'], '((Q1.NAOK == 0) or ((Q2.NAOK + 1) * 2 == 8))', true],
            'function argument, empty'      => [['Q1' => ''], 'if(Q1.NAOK == 0, 1, 0)', false],
            'function argument, answer 0'   => [['Q1' => '0'], 'if(Q1.NAOK == 0, 1, 0)', true],
            'function arguments'            => [['Q1' => '', 'Q2' => '0'], 'sum(Q1.NAOK == 0, Q2.NAOK == 0, Q2.NAOK != 0) == 1', true],
            'function as operand'           => [['Q1' => '2', 'Q2' => '3'], 'sum(Q1.NAOK, Q2.NAOK) == max(Q1.NAOK, 5)', true],
            'calculations as operands'      => [['Q1' => '2', 'Q2' => '3'], 'Q1.NAOK * 3 - 1 == Q2.NAOK + 2', true],
            'relations as operands'         => [['Q1' => '2', 'Q2' => '3'], 'Q1.NAOK < 3 == Q2.NAOK > 5', false],
            'negated operand'               => [['Q1' => ''], '!Q1.NAOK == 1', true],
            'negative operand'              => [['Q1' => '5'], '-Q1.NAOK == -5', true],
        ];
    }

    /**
     * A comparison with == or != gives the same result in the browser as on the server: the browser must not show
     * a question the server treats as hidden. JavaScript alone takes an empty answer as equal to 0, PHP does not.
     *
     * @see https://bugs.limesurvey.org/view.php?id=20599
     * @dataProvider equalityProvider
     * @param array $answers The answers by question code, null when the question is hidden
     * @param string $expression The expression to evaluate
     * @param bool $expected The expected result
     * @return void
     */
    public function testEqualityIsTheSameInBrowserAndOnServer(array $answers, string $expression, bool $expected): void
    {
        $vars = [];
        $fields = [];
        foreach ($answers as $code => $answer) {
            $vars[$code] = [
                'code' => (string) $answer,
                'jsName' => 'java' . $code,
                'jsName_on' => 'java' . $code,
                'readWrite' => 'Y',
                'type' => 'S',
            ];
            if ($answer === null) {
                // A question of the survey without relevance information in the session: it is hidden
                $vars[$code] += ['sgqa' => $code, 'qid' => count($vars), 'gseq' => 0];
            }
            $fields['java' . $code] = $answer;
        }
        $this->withKnownVars(
            $vars,
            function () use ($fields, $expression, $expected) {
                $em = new \ExpressionManager();
                // As a relevance equation is evaluated
                $result = $em->ProcessBooleanExpression($expression);
                $this->assertSame([], array_column($em->GetErrors(), 0));
                $this->assertSame($expected, $result, 'Result on the server');
                $js = $em->GetJavaScriptEquivalentOfExpression();
                $this->assertSame($expected, $this->evaluateInNode($js, $fields), 'Result in the browser of ' . $js);
            }
        );
    }

    /**
     * Expressions with == and != and their JavaScript.
     * @return array[] Each entry: expression, the expected JavaScript without whitespace
     */
    public function equalityJavaScriptProvider(): array
    {
        return [
            '=='                  => ['Q1.NAOK == 0', "(LEMisEqual(LEMval('Q1.NAOK'),0))"],
            'eq'                  => ['Q1.NAOK eq 0', "(LEMisEqual(LEMval('Q1.NAOK'),0))"],
            '!='                  => ['Q1.NAOK != 0', "(!LEMisEqual(LEMval('Q1.NAOK'),0))"],
            'ne'                  => ['Q1.NAOK ne 0', "(!LEMisEqual(LEMval('Q1.NAOK'),0))"],
            'and, or'             => [
                'Q1.NAOK == 0 or Q2.NAOK != 1 and Q1.NAOK == "a"',
                "(LEMisEqual(LEMval('Q1.NAOK'),0)||!LEMisEqual(LEMval('Q2.NAOK'),1)&&LEMisEqual(LEMval('Q1.NAOK'),\"a\"))"
            ],
            'chain'               => ['Q1.NAOK == 0 != 1', "(!LEMisEqual(LEMisEqual(LEMval('Q1.NAOK'),0),1))"],
            'brackets'            => [
                '(Q1.NAOK == 0) == (Q2.NAOK != 0)',
                "(LEMisEqual((LEMisEqual(LEMval('Q1.NAOK'),0)),(!LEMisEqual(LEMval('Q2.NAOK'),0))))"
            ],
            'function arguments'  => [
                'if(Q1.NAOK == 0, Q2.NAOK != 1, 0)',
                "(LEMif(LEMisEqual(LEMval('Q1.NAOK'),0),!LEMisEqual(LEMval('Q2.NAOK'),1),0))"
            ],
            'longer operands'     => [
                '(Q1.NAOK + 1) * 2 == sum(Q2.NAOK, 3) - 1',
                "(LEMisEqual((LEMval('Q1.NAOK')+1)*2,LEMsum(LEMval('Q2.NAOK'),3)-1))"
            ],
            'relations'           => ['Q1.NAOK < 2 == Q2.NAOK >= 1', "(LEMisEqual(LEMval('Q1.NAOK')<2,LEMval('Q2.NAOK')>=1))"],
            'unary operators'     => ['!Q1.NAOK == -Q2.NAOK', "(LEMisEqual(!LEMval('Q1.NAOK'),-LEMval('Q2.NAOK')))"],
            'static function'     => [
                'staticUpper("a") == "A" and Q1.NAOK != staticUpper(if("b" == "b", "c", "d"))',
                "(LEMisEqual('A',\"A\")&&!LEMisEqual(LEMval('Q1.NAOK'),'C'))"
            ],
            'no equality'         => ['Q1.NAOK >= 0 and Q2.NAOK < 1', "(LEMval('Q1.NAOK')>=0&&LEMval('Q2.NAOK')<1)"],
        ];
    }

    /**
     * The == and != operators are written as a function call around their two operands in the JavaScript of an expression.
     *
     * @see https://bugs.limesurvey.org/view.php?id=20599
     * @dataProvider equalityJavaScriptProvider
     * @param string $expression The expression to convert
     * @param string $expectedJs The expected JavaScript without whitespace
     * @return void
     */
    public function testEqualityIsAFunctionCallInJavaScript(string $expression, string $expectedJs): void
    {
        $vars = [];
        foreach (['Q1', 'Q2'] as $code) {
            $vars[$code] = [
                'code' => '1',
                'jsName' => 'java' . $code,
                'jsName_on' => 'java' . $code,
                'readWrite' => 'Y',
                'type' => 'S',
            ];
        }
        $this->withKnownVars(
            $vars,
            function () use ($expression, $expectedJs) {
                $em = new \ExpressionManager();
                // A function without JavaScript equivalent: its result is a static value in the page
                $em->RegisterFunctions(['staticUpper' => ['strtoupper', null, '', 'string staticUpper(string)', '', 1]]);
                $this->assertTrue($em->RDP_Evaluate($expression), implode('; ', array_column($em->GetErrors(), 0)));
                $this->assertSame($expectedJs, preg_replace('/\s+/', '', $em->GetJavaScriptEquivalentOfExpression()));
            }
        );
    }

    /**
     * Evaluate the JavaScript of an expression with the survey JavaScript in Node.
     * @param string $js The JavaScript of the expression
     * @param array $fields The answers in the page by the jsName of their variable, null when the question is hidden
     * @return bool Whether the result is true
     */
    private function evaluateInNode(string $js, array $fields): bool
    {
        $arguments = [self::NODE_SCRIPT, dirname(__DIR__, 3), json_encode($fields), $js];
        exec('node -e ' . implode(' ', array_map('escapeshellarg', $arguments)) . ' 2>&1', $output, $exitCode);
        $this->assertSame(0, $exitCode, implode("\n", $output));
        return json_decode(end($output));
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
