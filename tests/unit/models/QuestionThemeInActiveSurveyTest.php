<?php

namespace ls\tests;

/**
 * An active survey keeps the question type, but the theme of the question can be changed
 * to another theme of the same type.
 */
class QuestionThemeInActiveSurveyTest extends TestBaseClass
{
    /**
     * Imports a survey with list questions and activates it.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_922301_typeChangeOtherConditions.lss');
        self::$testHelper->activateSurvey(self::$surveyId);
    }

    /**
     * Another theme of the same type is saved.
     *
     * @return void
     */
    public function testThemeOfSameTypeIsSaved()
    {
        $question = $this->getQuestion('Q1');
        $question->question_theme_name = 'bootstrap_buttons';
        $this->assertTrue($question->save());

        $saved = $this->getQuestion('Q1');
        $this->assertSame('L', $saved->type);
        $this->assertSame('bootstrap_buttons', $saved->question_theme_name);
    }

    /**
     * A refused type change keeps the stored theme, not the theme of the refused type.
     *
     * @return void
     */
    public function testThemeOfRefusedTypeIsNotSaved()
    {
        $question = $this->getQuestion('Q4');
        $question->question_theme_name = 'image_select-listradio';
        $this->assertTrue($question->save());

        $question = $this->getQuestion('Q4');
        $question->type = 'M';
        $question->question_theme_name = 'multiplechoice';
        $this->assertTrue($question->save());

        $saved = $this->getQuestion('Q4');
        $this->assertSame('L', $saved->type);
        $this->assertSame('image_select-listradio', $saved->question_theme_name);
    }

    /**
     * Returns the question with the given code, freshly read from the database.
     *
     * @param string $title The question code
     * @return \Question The question
     */
    private function getQuestion(string $title): \Question
    {
        return \Question::model()->resetScope()->findByAttributes(['sid' => self::$surveyId, 'title' => $title]);
    }
}
