<?php

namespace ls\tests\unit\services\Export;

use LimeSurvey\DI;
use LimeSurvey\Models\Services\Export\CsvExportWriter;
use LimeSurvey\Models\Services\ExportSurveyResultsService;
use ls\tests\TestBaseClass;
use Question;
use SurveyActivator;
use SurveyDynamic;
use Yii;

/**
 * Regression test for bug #21013: The CSV export of the new editor must put an apostrophe before every
 * value a spreadsheet would run as a formula, in headers, metadata columns and answers, and leave all
 * other values unchanged.
 *
 * @group services
 */
class CsvExportWriterTest extends TestBaseClass
{
    /** @var string[] Values that a spreadsheet would run as a formula */
    private const FORMULAS = ['=2+5', '+SUM(2+5)', '-SUM(2+5)', '@SUM(2+5)', '@team_events', "\t=2+5", '-oth-x'];

    /** @var string[] Numbers, coordinates, phone numbers, the code of the "Other" option and plain texts */
    private const HARMLESS = [
        '-5', '+5', '-1.5', '-1,5', '-33.8688;151.2093', '+49 170 1234567', '-', '-oth-', '42', 'Plain text', 'a=2+5'
    ];

    /**
     * Imports a survey with a list question with "Other", activates it and adds a response.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        // Own survey ID: Other tests import this fixture too, and models like SurveyDynamic are
        // cached per survey ID for the whole PHP process.
        self::importSurvey(
            self::$surveysFolder . '/limesurvey_survey_767665_ListRadioOtherPositionTest.lss',
            1,
            210131
        );
        (new SurveyActivator(self::$testSurvey))->activate();
        Yii::app()->db->schema->refresh();

        SurveyDynamic::model(self::$surveyId)->insertRecords([
            'startlanguage' => 'en',
            'submitdate' => date('Y-m-d H:i:s'),
            self::getFieldName() => '-oth-',
            self::getFieldName('other') => '=2+5',
        ]);
    }

    /**
     * Formulas get an apostrophe in the header, the metadata columns and the answers.
     *
     * @dataProvider outputProvider
     * @param string $outputMode The output mode, 'memory' or 'file'
     * @param string $separator The CSV field separator
     * @return void
     */
    public function testFormulasAreQuoted(string $outputMode, string $separator)
    {
        foreach (self::FORMULAS as $value) {
            // The heading of a question is trimmed, so a leading tab is only possible in the other columns.
            $quoted = "'" . $value;
            $this->assertSame(
                [[$quoted, "'" . trim($value)], [$quoted, $quoted]],
                $this->export($value, $outputMode, $separator)
            );
        }
    }

    /**
     * Numbers, coordinates, phone numbers, the answer code "-oth-" and plain texts are exported unchanged.
     *
     * @dataProvider outputProvider
     * @param string $outputMode The output mode, 'memory' or 'file'
     * @param string $separator The CSV field separator
     * @return void
     */
    public function testOtherValuesStayUnchanged(string $outputMode, string $separator)
    {
        foreach (self::HARMLESS as $value) {
            $this->assertSame(
                [[$value, $value], [$value, $value]],
                $this->export($value, $outputMode, $separator)
            );
        }
    }

    /**
     * All output modes and CSV field separators of the export.
     *
     * @return array[] The output mode and the separator
     */
    public static function outputProvider(): array
    {
        return [
            'memory, comma' => ['memory', ','],
            'memory, semicolon' => ['memory', ';'],
            'memory, tab' => ['memory', "\t"],
            'file, comma' => ['file', ','],
            'file, semicolon' => ['file', ';'],
            'file, tab' => ['file', "\t"],
        ];
    }

    /**
     * A formula after a leading line break gets an apostrophe. All line breaks are exported as \n.
     *
     * @return void
     */
    public function testFormulasAfterLineBreakAreQuoted()
    {
        foreach (["\r", "\r\n", "\n", "\x0B", "\x0C", "\u{85}", "\u{2028}", "\u{2029}"] as $lineBreak) {
            $rows = $this->export($lineBreak . '=2+5', 'memory', ',');
            $this->assertSame(["'\n=2+5", "'\n=2+5"], $rows[1], 'Line break: ' . bin2hex($lineBreak));
        }
        $this->assertSame(["'\n\n@SUM(2+5)", "'\n\n@SUM(2+5)"], $this->export("\n\n@SUM(2+5)", 'memory', ',')[1]);
    }

    /**
     * Numbers and plain texts after a leading line break get no apostrophe. All line breaks are exported as \n.
     *
     * @return void
     */
    public function testOtherValuesAfterLineBreakAreNotQuoted()
    {
        foreach (["\n", "\r", "\r\n", "\u{2028}"] as $lineBreak) {
            foreach (['-5', 'Plain text', ''] as $text) {
                $rows = $this->export($lineBreak . $text, 'memory', ',');
                $this->assertSame(["\n" . $text, "\n" . $text], $rows[1], 'Line break: ' . bin2hex($lineBreak));
            }
        }
    }

    /**
     * Empty and missing values stay empty, and numbers that are not strings stay unchanged.
     *
     * @return void
     */
    public function testEmptyValuesAndNumbersStayUnchanged()
    {
        $this->assertSame(['', ''], $this->export('', 'memory', ',')[1]);
        $this->assertSame(['', ''], $this->export(null, 'memory', ',')[1]);
        $this->assertSame(['-5', '-5'], $this->export(-5, 'memory', ',')[1]);
        $this->assertSame(['-1.5', '-1.5'], $this->export(-1.5, 'memory', ',')[1]);
    }

    /**
     * The export of a survey quotes a formula entered as "Other" text, with full answers and with answer
     * codes, and keeps the code "-oth-" unchanged.
     *
     * @return void
     */
    public function testSurveyExportQuotesFormulas()
    {
        foreach (['long' => 'Other', 'short' => '-oth-'] as $answerFormat => $answer) {
            $result = DI::getContainer()->make(ExportSurveyResultsService::class)
                ->setAnswerFormat($answerFormat)
                ->exportResponses(self::$surveyId, 'csv');
            $rows = $this->parseCsv($result['content'], ',');
            $response = array_combine($rows[0], $rows[1]);
            $this->assertSame($answer, $response['List (radio) - Other first']);
            $this->assertSame("'=2+5", $response['List (radio) - Other first [Other]']);
        }
    }

    /**
     * Exports one response with the value in the header, in a metadata column and in an answer.
     *
     * @param mixed $value The exported value
     * @param string $outputMode The output mode, 'memory' or 'file'
     * @param string $separator The CSV field separator
     * @return array[] The CSV rows, the first one is the header: The metadata column, then the question
     */
    private function export($value, string $outputMode, string $separator): array
    {
        $result = (new CsvExportWriter())->export(
            [['refUrl' => $value, 'answers' => [['key' => 'Q1', 'value' => $value]]]],
            ['Q1' => ['qid' => 1, 'title' => 'Q01', 'question' => (string) $value]],
            [
                'surveyId' => self::$surveyId,
                'outputMode' => $outputMode,
                'csvSeparator' => $separator,
                'metaColumns' => [['key' => 'refUrl', 'header' => $value]],
            ]
        );
        $csv = $result['content'];
        if ($outputMode === 'file') {
            $csv = file_get_contents($result['filePath']);
            unlink($result['filePath']);
        }
        return $this->parseCsv($csv, $separator);
    }

    /**
     * Reads the rows of an exported CSV file.
     *
     * @param string $csv The content of the CSV file
     * @param string $separator The CSV field separator
     * @return array[] The CSV rows, the first one is the header
     */
    private function parseCsv(string $csv, string $separator): array
    {
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, preg_replace('/^\xEF\xBB\xBF/', '', $csv));
        rewind($handle);
        $rows = [];
        while (($row = fgetcsv($handle, 0, $separator, '"', '')) !== false) {
            $rows[] = $row;
        }
        fclose($handle);
        return $rows;
    }

    /**
     * Returns the response column of the first list question.
     *
     * @param string $aid 'other' for the text field of the "Other" option, empty for the question itself
     * @return string The column name
     */
    private static function getFieldName(string $aid = ''): string
    {
        $question = Question::model()->findByAttributes(['sid' => self::$surveyId, 'title' => 'G01Q01']);
        foreach (createFieldMap(self::$testSurvey, 'full', true, false, 'en') as $fieldName => $field) {
            if ($field['qid'] == $question->qid && $field['aid'] === $aid) {
                return $fieldName;
            }
        }
        self::fail('No response column for the question');
    }
}
