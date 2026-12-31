<?php

namespace ls\tests\unit\helpers;

use ls\tests\TestBaseClass;

/**
 * The LSQ file of the question export, used by the classic export and the
 * question-export REST command.
 */
class QuestionExportXmlTest extends TestBaseClass
{
    /**
     * Import the survey.
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_19401_subquestion_codes.lss');
    }

    /**
     * The exported file can be imported again as a copy of the question.
     */
    public function testExportedFileCanBeImportedAgain()
    {
        $question = \Question::model()->find(
            'sid = :sid AND parent_qid = 0 ORDER BY qid',
            [':sid' => self::$surveyId]
        );

        \Yii::app()->loadHelper('export');
        $xml = getQuestionExportXml(self::$surveyId, $question->gid, $question->qid);

        $document = simplexml_load_string($xml);
        $this->assertSame('Question', (string) $document->LimeSurveyDocType);
        $this->assertSame($question->title, (string) $document->questions->rows->row[0]->title);

        $path = \Yii::app()->getConfig('tempdir') . DIRECTORY_SEPARATOR . 'question_export_test.lsq';
        file_put_contents($path, $xml);
        try {
            \Yii::app()->loadHelper('admin.import');
            $result = XMLImportQuestion(
                $path,
                self::$surveyId,
                $question->gid,
                ['autorename' => true, 'translinkfields' => true]
            );
        } finally {
            unlink($path);
        }

        $this->assertArrayNotHasKey('fatalerror', $result);
        $copy = \Question::model()->findByPk($result['newqid']);
        $this->assertSame($question->type, $copy->type);
        $this->assertSame(
            count($question->subquestions),
            count($copy->subquestions)
        );
    }
}
