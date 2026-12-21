<?php

namespace ls\tests;

use Facebook\WebDriver\WebDriverBy;

/**
 * Question help with an expression that is empty when the page is loaded:
 * the help is shown as soon as the expression has a result (#20950).
 *
 * @group expression
 */
class QuestionHelpExpressionTest extends TestBaseClassWeb
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_groupEMupdateAndGoodQID.lss');
    }

    public function helpProvider(): array
    {
        $text = 'LimeSurvey: made in Europe';
        $image = "<img src='#' alt='Made in Europe'>";
        return [
            'vanilla, text' => ['vanilla', $text],
            'vanilla, image' => ['vanilla', $image],
            'fruity_twentythree, text' => ['fruity_twentythree', $text],
            'fruity_twentythree, image' => ['fruity_twentythree', $image],
        ];
    }

    /**
     * @dataProvider helpProvider
     */
    public function testHelpFollowsExpression(string $theme, string $help): void
    {
        $survey = \Survey::model()->findByPk(self::$surveyId);
        $survey->template = $theme;
        $survey->showwelcome = 'N';
        $this->assertTrue($survey->save());
        \Survey::model()->resetCache();

        $questions = $this->getAllSurveyQuestions();
        $l10n = \QuestionL10n::model()->findByAttributes(['qid' => $questions['G1Q00003']->qid, 'language' => 'en']);
        $l10n->help = '{if(!is_empty(G1Q00001.NAOK), "' . $help . '")}';
        $this->assertTrue($l10n->save());

        $web = self::$webDriver;
        $web->get($this->getSurveyUrl());
        $container = $web->findElement(
            WebDriverBy::cssSelector('#question' . $questions['G1Q00003']->qid . ' .question-help-container')
        );
        $this->assertStringContainsString('d-none', $container->getAttribute('class'), 'Empty help must be hidden');

        $input = 'Q' . $questions['G1Q00001']->qid;
        $web->answerTextQuestion($input, 'Yes');
        $this->assertStringNotContainsString('d-none', $container->getAttribute('class'), 'Help with content must be shown');

        $web->findElement(WebDriverBy::name($input))->clear();
        $this->assertStringContainsString('d-none', $container->getAttribute('class'), 'Help must be hidden when it is empty again');
    }
}
