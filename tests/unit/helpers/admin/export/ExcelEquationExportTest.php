<?php

namespace ls\tests\unit\helpers\admin\export;

use CsvWriter;
use ExcelWriter;
use FormattingOptions;
use LSXLSXWriter;
use ls\tests\TestBaseClass;
use Question;
use ReflectionMethod;
use Yii;
use ZipArchive;

/**
 * Regression test for bug #20956: values starting with "=" must be exported to Excel as text, not as formulas.
 */
class ExcelEquationExportTest extends TestBaseClass
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Yii::import('application.helpers.admin.export.*', true);
        Yii::app()->loadHelper('export');
    }

    public function testValuesStartingWithEqualSignAreWrittenAsText()
    {
        $file = tempnam(sys_get_temp_dir(), 'xlsx');
        $workbook = new LSXLSXWriter();
        $workbook->setTempDir(sys_get_temp_dir());
        $workbook->writeSheetRow('Sheet1', ['=Heading', 'First name', 'Answer', 'Number']);
        $workbook->writeSheetRow('Sheet1', ['=1+1', '=SUM(2,3)', 'Plain text', '42']);
        $workbook->writeToFile($file);

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($file));
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $styles = $zip->getFromName('xl/styles.xml');
        $zip->close();
        unlink($file);

        $this->assertStringNotContainsString('<f>', $sheet);
        $this->assertStringContainsString('<c r="A1" s="1" t="inlineStr"><is><t>=Heading</t></is></c>', $sheet);
        $this->assertStringContainsString('<c r="A2" s="1" t="inlineStr"><is><t>=1+1</t></is></c>', $sheet);
        $this->assertStringContainsString('<c r="B2" s="1" t="inlineStr"><is><t>=SUM(2,3)</t></is></c>', $sheet);
        $this->assertStringContainsString('<c r="C2" s="0" t="inlineStr"><is><t>Plain text</t></is></c>', $sheet);
        $this->assertStringContainsString('<c r="D2" s="0" t="n"><v>42</v></c>', $sheet);
        $this->assertStringContainsString('<numFmt numFmtId="165" formatCode="@" />', $styles);
        $this->assertMatchesRegularExpression('/<cellXfs count="2">.*<xf [^>]*numFmtId="165"/s', $styles);
    }

    public function testExcelExportDoesNotQuoteEquations()
    {
        $options = new FormattingOptions();
        $options->csvMaskEquations = true;

        $this->assertSame('=1+1', $this->transform(new ExcelWriter(), '=1+1', $options));
        $this->assertSame("'=1+1", $this->transform(new CsvWriter(), '=1+1', $options));
    }

    private function transform($writer, $value, FormattingOptions $options)
    {
        $method = new ReflectionMethod($writer, 'transformResponseValue');
        return $method->invoke($writer, $value, Question::QT_T_LONG_FREE_TEXT, $options);
    }
}
