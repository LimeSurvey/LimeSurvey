<?php

namespace ls\tests\unit\helpers\admin\export;

use ExportSurveyResultsService;
use FormattingOptions;
use LimeSurvey\Helpers\SpreadsheetFormulaHelper;
use ls\tests\TestBaseClass;
use Plugin;
use Question;
use SurveyActivator;
use SurveyDynamic;
use Token;
use Yii;

/**
 * Regression test for bug #20957: with "Quote equations for CSV export", the CSV response export
 * must put an apostrophe before every value a spreadsheet would run as a formula (starting with
 * =, +, - or @), in answers and in participant columns, and leave numbers and other formats unchanged.
 *
 * @group services
 */
class CsvEquationExportTest extends TestBaseClass
{
    /** @var string Response column of the text question */
    private static $textFieldName;

    /**
     * Imports a survey, adds a participant table, activates it and adds responses.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Yii::import('application.helpers.admin.export.*', true);
        Yii::app()->loadHelper('export');
        Yii::app()->loadHelper('admin.exportresults');
        // The core plugin that registers the CSV and JSON writers.
        $plugin = Plugin::model()->findByAttributes(['name' => 'Authdb']);
        App()->getPluginManager()->loadPlugin('Authdb', $plugin->id);

        // Own survey ID: other tests import this fixture too, and models like SurveyDynamic are
        // cached per survey ID for the whole PHP process.
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_917744.lss', 1, 209570);
        Token::createTable(self::$surveyId);
        (new SurveyActivator(self::$testSurvey))->activate();
        Yii::app()->db->schema->refresh();

        $participant = Token::create(self::$surveyId);
        $participant->firstname = '=1+1';
        $participant->lastname = '@SUM(1+1)';
        $participant->token = 'tok20957';
        $participant->save();

        $textQuestion = Question::model()->findByAttributes(['sid' => self::$surveyId, 'title' => 'dummy']);
        self::$textFieldName = 'Q' . $textQuestion->qid;
        foreach (['+1+1', '-1+1', '-5', 'Plain text'] as $answer) {
            SurveyDynamic::model(self::$surveyId)->insertRecords([
                'startlanguage' => 'en',
                'startdate' => date('Y-m-d H:i:s'),
                'datestamp' => date('Y-m-d H:i:s'),
                'submitdate' => date('Y-m-d H:i:s'),
                'token' => 'tok20957',
                self::$textFieldName => $answer,
            ]);
        }
    }

    /**
     * Values starting with =, +, -, @, a tab or a carriage return are formulas, unless they are numbers.
     *
     * @return void
     */
    public function testIsFormula()
    {
        foreach (['=1+1', '+1+1', '-1+1', '@SUM(1+1)', "\t=1+1", "\r=1+1"] as $value) {
            $this->assertTrue(SpreadsheetFormulaHelper::isFormula($value), $value);
        }
        foreach (['-5', '+1', '-1.5', '42', 'Plain text', 'a=1+1', '', null, 5] as $value) {
            $this->assertFalse(SpreadsheetFormulaHelper::isFormula($value), var_export($value, true));
        }
    }

    /**
     * With the option set, the CSV export quotes formulas in answers and participant columns, but not numbers.
     *
     * @return void
     */
    public function testCsvExportQuotesFormulas()
    {
        $rows = $this->exportCsv(true);
        $this->assertSame(['dummy', 'firstname', 'lastname'], $rows[0]);
        $this->assertSame(["'+1+1", "'=1+1", "'@SUM(1+1)"], $rows[1]);
        $this->assertSame("'-1+1", $rows[2][0]);
        $this->assertSame('-5', $rows[3][0]);
        $this->assertSame('Plain text', $rows[4][0]);
    }

    /**
     * Without the option, the CSV export keeps all values unchanged.
     *
     * @return void
     */
    public function testCsvExportWithoutOptionKeepsValues()
    {
        $rows = $this->exportCsv(false);
        $this->assertSame(['+1+1', '=1+1', '@SUM(1+1)'], $rows[1]);
        $this->assertSame('-1+1', $rows[2][0]);
    }

    /**
     * The option is for CSV only: Other formats, such as JSON, keep all values unchanged.
     *
     * @return void
     */
    public function testJsonExportDoesNotQuoteFormulas()
    {
        $options = $this->getOptions(true);
        $file = (new ExportSurveyResultsService())->exportResponses(self::$surveyId, 'en', 'json', $options);
        $json = json_decode(file_get_contents($file), true);
        unlink($file);
        $this->assertSame(['dummy' => '+1+1', 'firstname' => '=1+1', 'lastname' => '@SUM(1+1)'], $json['responses'][0]);
        $this->assertSame('-1+1', $json['responses'][1]['dummy']);
    }

    /**
     * Exports the responses to CSV and returns the rows.
     *
     * @param boolean $maskEquations Whether "Quote equations for CSV export" is set
     * @return array[] The CSV rows, the first one is the header
     */
    private function exportCsv($maskEquations)
    {
        $options = $this->getOptions($maskEquations);
        $file = (new ExportSurveyResultsService())->exportResponses(self::$surveyId, 'en', 'csv', $options);
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', file_get_contents($file));
        unlink($file);
        return array_map(function ($line) {
            return str_getcsv($line, ';', '"', '\\');
        }, array_values(array_filter(explode("\r\n", $csv))));
    }

    /**
     * Returns the export options for the text question and the participant names.
     *
     * @param boolean $maskEquations Whether "Quote equations for CSV export" is set
     * @return FormattingOptions The export options
     */
    private function getOptions($maskEquations)
    {
        $options = new FormattingOptions();
        $options->selectedColumns = [self::$textFieldName, 'firstname', 'lastname'];
        $options->responseMinRecord = 1;
        $options->responseMaxRecord = SurveyDynamic::model(self::$surveyId)->getMaxId();
        $options->responseCompletionState = 'all';
        $options->headingFormat = 'code';
        $options->answerFormat = 'short';
        $options->output = 'file';
        $options->csvMaskEquations = $maskEquations;
        return $options;
    }
}
