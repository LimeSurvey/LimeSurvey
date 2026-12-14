<?php

namespace ls\tests;

use Facebook\WebDriver\WebDriverBy;

/**
 * Accessibility: answer rows of single choice (L), 5 point choice (5) and multiple numerical (K)
 * questions are a list (<ul> with <li> rows). The group role ("radiogroup" or "group") and its
 * name belong to a wrapper element around the list; a role on the <ul> itself removes its list
 * semantics and leaves each <li> as a list item without a list (WCAG 1.3.1, ARIA "listitem"
 * required context role).
 *
 * @group question
 */
class AnswerListItemRoleTest extends TestBaseClassWeb
{
    public function tearDown(): void
    {
        if (self::$testSurvey) {
            self::$testHelper->deactivateSurvey(self::$surveyId);
            self::$testSurvey->delete();
            self::$testSurvey = null;
        }
        parent::tearDown();
    }

    public function testListRadioAnswersAreListInGroup(): void
    {
        $this->assertAnswersAreListInGroup('limesurvey_survey_88881.lss', 'L', 'radiogroup');
    }

    public function testListRadioBootstrapButtonsAnswersAreListInGroup(): void
    {
        $this->assertAnswersAreListInGroup('limesurvey_survey_88881.lss', 'L', 'radiogroup', 'bootstrap_buttons');
    }

    public function testListRadioImageSelectAnswersAreListInGroup(): void
    {
        $this->assertAnswersAreListInGroup('limesurvey_survey_88881.lss', 'L', 'radiogroup', 'image_select-listradio');
    }

    public function testFivePointChoiceAnswersAreListInGroup(): void
    {
        $this->assertAnswersAreListInGroup('limesurvey_survey_OldCodes.lss', '5', 'radiogroup');
    }

    public function testMultipleNumericalAnswersAreListInGroup(): void
    {
        $this->assertAnswersAreListInGroup('limesurvey_survey_MinMaxCompareTest.lss', 'K', 'group');
    }

    /**
     * Imports the survey, shows all questions on one page and checks the answer list
     * of the first question of the given type.
     */
    private function assertAnswersAreListInGroup(string $surveyFile, string $questionType, string $groupRole, ?string $questionTheme = null): void
    {
        self::importSurvey(self::$surveysFolder . '/' . $surveyFile);
        $survey = \Survey::model()->findByPk(self::$surveyId);
        $survey->format = 'A';
        $survey->showwelcome = 'N';
        $this->assertTrue($survey->save());
        \Survey::model()->resetCache();

        $question = \Question::model()->findByAttributes(
            ['sid' => self::$surveyId, 'type' => $questionType, 'parent_qid' => 0],
            ['order' => 'qid']
        );
        $this->assertNotNull($question, 'No question of type ' . $questionType . ' found');
        if ($questionTheme) {
            \QuestionAttribute::model()->setQuestionAttribute($question->qid, 'question_template', $questionTheme);
            $question->question_theme_name = $questionTheme;
            $this->assertTrue($question->save());
        }
        self::$testHelper->activateSurvey(self::$surveyId);

        $web = self::$webDriver;
        $web->get($this->getSurveyUrl());
        $groups = $web->findElements(
            WebDriverBy::cssSelector('#question' . $question->qid . ' div[role="' . $groupRole . '"]')
        );
        $this->assertCount(1, $groups, 'No ' . $groupRole . ' wrapper for question type ' . $questionType);
        $group = $groups[0];
        $this->assertNotEmpty($group->getAttribute('aria-labelledby'), 'The ' . $groupRole . ' has no name');

        $lists = $group->findElements(WebDriverBy::cssSelector('ul'));
        $this->assertNotEmpty($lists, 'No answer list inside the ' . $groupRole);
        $this->assertNull($lists[0]->getAttribute('role'), 'The answer list must keep its list role');

        $rows = $lists[0]->findElements(WebDriverBy::xpath('./li'));
        $this->assertNotEmpty($rows, 'No answer rows found for question type ' . $questionType);
        foreach ($rows as $row) {
            $this->assertNotEquals(
                'none',
                $row->getAttribute('role'),
                'Answer row ' . $row->getAttribute('id') . ' must stay a list item'
            );
        }
    }
}
