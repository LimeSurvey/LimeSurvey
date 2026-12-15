<?php

namespace ls\tests\unit\helpers;

use ls\tests\TestBaseClass;
use Survey;
use Yii;

class TsvImportQuotedNumberTest extends TestBaseClass
{
    /** @var int|null Survey ID of the survey imported from the tab-separated-values file */
    private static $tsvSurveyId;

    /**
     * Loads the import and export helpers.
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Yii::import('application.helpers.admin.import_helper', true);
        Yii::import('application.helpers.export_helper', true);
    }

    /**
     * Deletes the survey imported from the tab-separated-values file.
     */
    public static function tearDownAfterClass(): void
    {
        if (self::$tsvSurveyId) {
            Survey::model()->findByPk(self::$tsvSurveyId)->delete();
        }
        parent::tearDownAfterClass();
    }

    /**
     * Survey settings written as '-1 in a tab-separated-values file are imported as -1, texts keep their apostrophe.
     */
    public function testImportAcceptsQuotedNumericSettings()
    {
        Yii::app()->session['loginID'] = 1;
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_376789_quotas.lss');
        Survey::model()->updateByPk(self::$surveyId, ['tokenlength' => -1, 'questionindex' => -1, 'navigationdelay' => -1]);
        \SurveyLanguageSetting::model()->updateAll(['surveyls_title' => "'2024", 'surveyls_dateformat' => 9], 'surveyls_survey_id = :sid', [':sid' => self::$surveyId]);
        ob_start();
        tsvSurveyExport(self::$surveyId);
        $tsv = preg_replace("/(\tSL?\t\t(tokenlength|questionindex|navigationdelay|surveyls_dateformat)\t\t)(-1|9)\t/", "$1'$3\t", ob_get_clean(), -1, $count);
        $this->assertSame(4, $count);

        $file = Yii::app()->getConfig('tempdir') . '/limesurvey_survey_tsv_' . uniqid() . '.txt';
        file_put_contents($file, $tsv);
        $results = importSurveyFile($file, false);
        $this->assertArrayNotHasKey('error', $results);
        self::$tsvSurveyId = $results['newsid'];

        $survey = Survey::model()->findByPk(self::$tsvSurveyId);
        $this->assertSame(-1, (int) $survey->tokenlength);
        $this->assertSame(-1, (int) $survey->questionindex);
        $this->assertSame(-1, (int) $survey->navigationdelay);
        $this->assertSame("'2024", $survey->languagesettings[$survey->language]->surveyls_title);
        $this->assertSame(9, (int) $survey->languagesettings[$survey->language]->surveyls_dateformat);
    }

    /**
     * Only a number after the apostrophe loses the apostrophe, other text is kept as it is.
     */
    public function testTsvUnquoteNumber()
    {
        $this->assertSame('-1', tsvUnquoteNumber("'-1"));
        $this->assertSame('-1', tsvUnquoteNumber('-1'));
        $this->assertSame("'=1+2", tsvUnquoteNumber("'=1+2"));
        $this->assertSame("'", tsvUnquoteNumber("'"));
        $this->assertSame('', tsvUnquoteNumber(''));
    }
}
