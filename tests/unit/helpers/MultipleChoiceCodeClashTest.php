<?php

namespace ls\tests\unit\helpers;

use LimeExpressionManager;
use ls\tests\TestBaseClass;

/**
 * The code of a multiple choice question can be the field name of a single question (code "Q12" and the question
 * with qid 12). The multiple choice question has no variable with its code alone, so "Q12" refers to the single
 * question, in PHP and in the survey JavaScript.
 *
 * @group em
 */
class MultipleChoiceCodeClashTest extends TestBaseClass
{
    /**
     * Surveys with a multiple choice question and a single question after it or before it.
     *
     * @return array<string, string[]> survey file, code of the multiple choice question, code of the single question
     */
    public static function surveyProvider(): array
    {
        return [
            'single question first' => ['limesurvey_survey_373616_copySurvey.lss', 'G01Q03', 'Q00'],
            'multiple choice question first' => ['limesurvey_survey_583999.lss', 'q2', 'q3'],
        ];
    }

    /**
     * The field name of the single question, as code of the multiple choice question, refers to the single question.
     *
     * @dataProvider surveyProvider
     * @param string $file The survey file
     * @param string $multipleChoiceCode Code of the multiple choice question
     * @param string $singleCode Code of the single question
     * @return void
     */
    public function testFieldnameRefersToTheSingleQuestion(
        string $file,
        string $multipleChoiceCode,
        string $singleCode
    ): void {
        self::importSurvey(self::$surveysFolder . '/' . $file);
        $surveyId = (int) self::$surveyId;
        try {
            $multipleChoice = \Question::model()->findByAttributes(
                ['sid' => $surveyId, 'title' => $multipleChoiceCode]
            );
            $single = \Question::model()->findByAttributes(['sid' => $surveyId, 'title' => $singleCode]);
            \Question::model()->updateByPk($multipleChoice->qid, ['title' => 'Q' . $single->qid]);

            LimeExpressionManager::SetDirtyFlag();
            LimeExpressionManager::SetSurveyId($surveyId);
            $LEM = LimeExpressionManager::singleton();
            $LEM->setVariableAndTokenMappingsForExpressionManager($surveyId, true);

            $this->assertSame(
                (int) $single->qid,
                (int) LimeExpressionManager::GetVarAttribute('Q' . $single->qid, 'qid', null, -1, -1),
                'PHP'
            );
            $alias2varName = (new \ReflectionProperty($LEM, 'alias2varName'))->getValue($LEM);
            $this->assertSame('javaQ' . $single->qid, $alias2varName['Q' . $single->qid]['jsName'], 'JavaScript');
        } finally {
            \Yii::app()->session['loginID'] = 1;
            $this->assertTrue(\Survey::model()->findByPk($surveyId)->delete(), 'Survey deleted');
            self::$testSurvey = null;
        }
    }
}
