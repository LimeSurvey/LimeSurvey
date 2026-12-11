<?php

namespace ls\tests;

use FormattingOptions;
use Plugin;
use Question;
use QuestionL10n;
use SPSS\Sav\Reader;
use SPSS\Sav\Record\Info\LongStringValueLabels;
use SPSS\Sav\Record\Info\LongVariableNames;
use SurveyActivator;
use SurveyDynamic;
use Yii;

/**
 * ExportSPSSsav plugin: the value labels of the question types with fixed answers match the exported data.
 *
 * @group plugins
 */
class ExportSPSSsavTest extends TestBaseClass
{
    /** @var int Order of the last added question */
    private static $questionOrder = 0;

    /** @var array<string,string> Response column of each test question, by its SPSS variable name */
    private static $columns = [];

    /**
     * Import a survey, add one question of each type with fixed answers, activate it and add a response
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        Yii::import('application.helpers.admin.export.*', true);
        Yii::app()->loadHelper('export');
        Yii::app()->loadHelper('admin.exportresults');
        $plugin = Plugin::model()->findByAttributes(['name' => 'ExportSPSSsav']);
        App()->getPluginManager()->loadPlugin('ExportSPSSsav', $plugin->id);

        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_718593_list_with_comment.lss');
        $gid = Question::model()->findByAttributes(['sid' => self::$surveyId, 'parent_qid' => 0])->gid;

        $gender = self::addQuestion($gid, Question::QT_G_GENDER, 'Gender');
        $yesNo = self::addQuestion($gid, Question::QT_Y_YES_NO_RADIO, 'YesNo');
        $uncertain = self::addQuestion($gid, Question::QT_C_ARRAY_YES_UNCERTAIN_NO, 'Uncertain');
        $uncertainSub = self::addQuestion($gid, Question::QT_C_ARRAY_YES_UNCERTAIN_NO, 'SQ001', $uncertain->qid);
        $increase = self::addQuestion($gid, Question::QT_E_ARRAY_INC_SAME_DEC, 'Increase');
        $increaseSub = self::addQuestion($gid, Question::QT_E_ARRAY_INC_SAME_DEC, 'SQ001', $increase->qid);
        $multiple = self::addQuestion($gid, Question::QT_M_MULTIPLE_CHOICE, 'Multiple');
        $multipleSub1 = self::addQuestion($gid, Question::QT_M_MULTIPLE_CHOICE, 'SQ001', $multiple->qid);
        $multipleSub2 = self::addQuestion($gid, Question::QT_M_MULTIPLE_CHOICE, 'SQ002', $multiple->qid);

        $activator = new SurveyActivator(self::$testSurvey);
        $activator->activate();
        Yii::app()->db->schema->refresh();

        self::$columns = [
            'Gender' => 'Q' . $gender->qid,
            'YesNo' => 'Q' . $yesNo->qid,
            'Uncertain_SQ001' => 'Q' . $uncertain->qid . '_S' . $uncertainSub->qid,
            'Increase_SQ001' => 'Q' . $increase->qid . '_S' . $increaseSub->qid,
            'Multiple_SQ001' => 'Q' . $multiple->qid . '_S' . $multipleSub1->qid,
            'Multiple_SQ002' => 'Q' . $multiple->qid . '_S' . $multipleSub2->qid,
        ];
        SurveyDynamic::model(self::$surveyId)->insertRecords([
            'startlanguage' => 'en',
            'submitdate' => date('Y-m-d H:i:s'),
            self::$columns['Gender'] => 'F',
            self::$columns['YesNo'] => 'N',
            self::$columns['Uncertain_SQ001'] => 'U',
            self::$columns['Increase_SQ001'] => 'D',
            self::$columns['Multiple_SQ001'] => 'Y',
        ]);
        // An option that was shown but not selected is an empty string, insertRecords() would save it as NULL
        Yii::app()->db->createCommand()->update(
            SurveyDynamic::model(self::$surveyId)->tableName(),
            [self::$columns['Multiple_SQ002'] => '']
        );
    }

    /**
     * Every exported value has the label of its answer, also with the default "Convert N to" value
     */
    public function testValueLabelsMatchTheExportedValues()
    {
        $labels = $this->exportLabelsOfValues(['convertY' => true, 'yValue' => '1', 'convertN' => true, 'nValue' => '2']);

        $this->assertSame('Female', $labels['Gender']);
        $this->assertSame('No', $labels['YesNo']);
        $this->assertSame('Uncertain', $labels['Uncertain_SQ001']);
        $this->assertSame('Decrease', $labels['Increase_SQ001']);
        $this->assertSame('Yes', $labels['Multiple_SQ001']);
        $this->assertSame('Not selected', $labels['Multiple_SQ002']);
    }

    /**
     * Without conversion of Y and N the labels match the original Y and N values
     */
    public function testValueLabelsMatchWithoutConversion()
    {
        $labels = $this->exportLabelsOfValues(['convertY' => false, 'convertN' => false]);

        $this->assertSame('No', $labels['YesNo']);
        $this->assertSame('Yes', $labels['Multiple_SQ001']);
    }

    /**
     * Adds a question with an English text
     *
     * @param int $gid Question group ID
     * @param string $type Question type
     * @param string $title Question code
     * @param int $parentQid Parent question ID for a subquestion, 0 for a question
     * @return Question
     */
    private static function addQuestion($gid, $type, $title, $parentQid = 0)
    {
        $question = new Question();
        $question->sid = self::$surveyId;
        $question->gid = $gid;
        $question->type = $type;
        $question->title = $title;
        $question->parent_qid = $parentQid;
        $question->scale_id = 0;
        $question->question_order = ++self::$questionOrder;
        $question->mandatory = 'N';
        $question->other = 'N';
        $question->relevance = '1';
        if (!$question->save()) {
            throw new \Exception(json_encode($question->getErrors()));
        }
        $l10n = new QuestionL10n();
        $l10n->qid = $question->qid;
        $l10n->language = 'en';
        $l10n->question = $title . ' text';
        $l10n->help = '';
        $l10n->save();
        return $question;
    }

    /**
     * Exports the response as SPSS (.sav) and returns the value label of each exported test value
     *
     * @param array<string,mixed> $conversion FormattingOptions settings for Y and N conversion
     * @return array<string,string|null> Value label by SPSS variable name, null if the value has none
     */
    private function exportLabelsOfValues(array $conversion)
    {
        $options = new FormattingOptions();
        // The admin page sends the columns in the order of the survey fields, like the variables of the file
        $fieldNames = array_keys(createFieldMap(self::$testSurvey, 'short', false, false, 'en'));
        $options->selectedColumns = array_values(array_intersect($fieldNames, self::$columns));
        $options->responseMinRecord = 1;
        $options->responseMaxRecord = SurveyDynamic::model(self::$surveyId)->getMaxId();
        $options->responseCompletionState = 'all';
        $options->headingFormat = 'full';
        $options->answerFormat = 'short';
        $options->output = 'file';
        foreach ($conversion as $name => $value) {
            $options->$name = $value;
        }
        // The SPSS library declares optional parameters before required ones, which PHP 8 reports as deprecated
        $errorReporting = error_reporting(error_reporting() & ~E_DEPRECATED);
        try {
            $file = (new \ExportSurveyResultsService())->exportResponses(self::$surveyId, 'en', 'spsssav', $options);
            $reader = Reader::fromFile($file)->read();
        } finally {
            error_reporting($errorReporting);
        }
        unlink($file);

        // Labels of short variables are in value label records, by dictionary position of the variable,
        // labels of long strings are in an info record, by long variable name
        $labelsByPosition = [];
        foreach ($reader->valueLabels as $valueLabel) {
            foreach ($valueLabel->indexes as $position) {
                foreach ($valueLabel->labels as $label) {
                    $labelsByPosition[$position][(string) $label['value']] = $label['label'];
                }
            }
        }
        $longStringLabels = $reader->info[LongStringValueLabels::SUBTYPE]->data ?? [];
        $longNames = $reader->info[LongVariableNames::SUBTYPE]->data;

        $values = $reader->getDataArray()[0];
        $labels = [];
        foreach (array_values($reader->variables) as $index => $variable) {
            $name = $longNames[$variable->name];
            $valueLabels = $labelsByPosition[$variable->realPosition] ?? ($longStringLabels[$name]['values'] ?? []);
            $labels[$name] = $valueLabels[trim((string) $values[$index])] ?? null;
        }
        return $labels;
    }
}
