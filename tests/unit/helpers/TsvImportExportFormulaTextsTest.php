<?php

namespace ls\tests\unit\helpers;

use ls\tests\TestBaseClass;
use Question;
use QuestionL10n;
use Survey;
use Yii;

/**
 * Tests that texts starting with "=" keep their exact value when a survey is exported to and imported from the
 * tab-separated-values format, although the export masks them for spreadsheets.
 */
class TsvImportExportFormulaTextsTest extends TestBaseClass
{
    /** @var int|null Survey ID of the survey imported from the tab-separated-values file */
    private static $tsvSurveyId;

    /**
     * Loads the export and import helpers.
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Yii::import('application.helpers.admin.import_helper', true);
        Yii::import('application.helpers.export_helper', true);
    }

    /**
     * Removes the survey imported from the tab-separated-values file.
     */
    public static function tearDownAfterClass(): void
    {
        if (self::$tsvSurveyId) {
            Yii::app()->session['loginID'] = 1;
            Survey::model()->findByPk(self::$tsvSurveyId)->delete();
        }
        parent::tearDownAfterClass();
    }

    /**
     * Provides values and their masked form.
     *
     * @return array<string,array{0:mixed,1:mixed}> Value and expected masked value
     */
    public function maskProvider(): array
    {
        return [
            'formula' => ['=1+2', "'=1+2"],
            'apostrophe and formula' => ["'=1+2", "''=1+2"],
            'two apostrophes and formula' => ["''=1+2", "'''=1+2"],
            'plain text' => ['Some text', 'Some text'],
            'apostrophe only' => ["'quoted'", "'quoted'"],
            'equal sign inside' => ['a=b', 'a=b'],
            'empty string' => ['', ''],
            'null' => [null, null],
            'integer' => [12, 12],
            'empty array' => [[], ''],
        ];
    }

    /**
     * Values are masked so that a spreadsheet doesn't read them as formulas.
     *
     * @dataProvider maskProvider
     * @param mixed $value The exported value
     * @param mixed $expected The expected masked value
     * @return void
     */
    public function testMaskTsvFormula($value, $expected): void
    {
        $this->assertSame($expected, MaskTsvFormula($value));
    }

    /**
     * The participant export keeps masking only values that start with "=", as its import doesn't unmask them.
     *
     * @return void
     */
    public function testMaskFormulaKeepsParticipantExportMasking(): void
    {
        $this->assertSame("'=1+2", MaskFormula('=1+2'));
        $this->assertSame("'=1+2", MaskFormula("'=1+2"));
        $this->assertSame('Some text', MaskFormula('Some text'));
        $this->assertSame('', MaskFormula([]));
    }

    /**
     * Unmasking a masked string value gives back the original value.
     *
     * @dataProvider maskProvider
     * @param mixed $value The exported value
     * @return void
     */
    public function testUnmaskFormulaRestoresValue($value): void
    {
        if (!is_string($value)) {
            $this->assertTrue(true);
            return;
        }
        $this->assertSame($value, unmaskFormula(MaskTsvFormula($value)));
    }

    /**
     * Subquestion texts starting with "=" or "'=" are the same after an export and import as tab-separated values.
     *
     * @return void
     */
    public function testTsvRoundTripKeepsFormulaTexts(): void
    {
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_858561_formula_texts.lss');

        $subquestion = Question::model()->findByAttributes(['sid' => self::$surveyId, 'title' => 'SQ002']);
        QuestionL10n::model()->updateAll(['question' => "'=3+12"], 'qid = :qid', [':qid' => $subquestion->qid]);
        $question = Question::model()->findByAttributes(['sid' => self::$surveyId, 'title' => 'Q00']);
        Yii::app()->db->createCommand()->insert(
            '{{question_attributes}}',
            ['qid' => $question->qid, 'attribute' => '=custom', 'value' => 'custom value', 'language' => null]
        );

        ob_start();
        tsvSurveyExport(self::$surveyId);
        $tsv = ob_get_clean();
        $this->assertStringContainsString("\t'=1+2\t", $tsv);
        $this->assertStringContainsString("\t''=3+12\t", $tsv);
        $this->assertStringContainsString("\t'=custom\t", strtok($tsv, "\n") . "\t");

        $tsvFile = Yii::app()->getConfig('tempdir') . DIRECTORY_SEPARATOR . 'limesurvey_survey_tsv_' . uniqid() . '.txt';
        file_put_contents($tsvFile, $tsv);
        Yii::app()->session['loginID'] = 1;
        $results = importSurveyFile($tsvFile, false);
        if (file_exists($tsvFile)) {
            unlink($tsvFile);
        }
        $this->assertArrayNotHasKey('error', $results);
        self::$tsvSurveyId = $results['newsid'];

        $texts = [];
        foreach (Question::model()->findAllByAttributes(['sid' => self::$tsvSurveyId]) as $question) {
            $texts[$question->title] = $question->questionl10ns['en']->question;
        }
        $this->assertSame('=1+2', $texts['SQ001'] ?? null);
        $this->assertSame("'=3+12", $texts['SQ002'] ?? null);
        $this->assertSame('Please evaluate', $texts['Q00'] ?? null);

        $importedQuestion = Question::model()->findByAttributes(['sid' => self::$tsvSurveyId, 'title' => 'Q00']);
        $customAttribute = \QuestionAttribute::model()->findByAttributes(['qid' => $importedQuestion->qid, 'attribute' => '=custom']);
        $this->assertNotNull($customAttribute);
        $this->assertSame('custom value', $customAttribute->value);
    }
}
