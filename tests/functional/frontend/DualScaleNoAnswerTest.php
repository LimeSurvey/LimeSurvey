<?php

namespace ls\tests;

use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverKeys;

/**
 * Array dual scale with radio buttons: the "No answer" column applies to both
 * scales, can always be reached with the keyboard and tells what it clears (#21000).
 *
 * @group question
 */
class DualScaleNoAnswerTest extends TestBaseClassWeb
{
    /** @var \Question */
    private static $question;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_677328.lss');

        $survey = \Survey::model()->findByPk(self::$surveyId);
        $survey->template = 'fruity_twentythree';
        $survey->showwelcome = 'N';
        $survey->shownoanswer = 'Y';
        $survey->preselectnoanswer = 'Y';
        $survey->save();
        \Survey::model()->resetCache();

        self::$question = \Question::model()->findByAttributes(
            ['sid' => self::$surveyId, 'type' => \Question::QT_1_ARRAY_DUAL, 'parent_qid' => 0]
        );
        $attributes = \QuestionAttribute::model();
        $attributes->setQuestionAttributeWithLanguage(self::$question->qid, 'dualscale_headerA', 'Before', 'en');
        $attributes->setQuestionAttributeWithLanguage(self::$question->qid, 'dualscale_headerB', 'After', 'en');
    }

    public function setUp(): void
    {
        parent::setUp();
        self::$webDriver->get($this->getSurveyUrl());
    }

    public function testTabOrderFollowsTheRow(): void
    {
        $this->assertTrue($this->radio('noAnswer')->isSelected(), '"No answer" must be preselected');
        $this->focus('scale0');
        $this->press(WebDriverKeys::TAB);
        $this->assertFocus('scale1');
        $this->press(WebDriverKeys::TAB);
        $this->assertFocus('noAnswer');
    }

    public function testNoAnswerIsReachableAfterAChoiceAndClearsBothScales(): void
    {
        $this->focus('scale0');
        $this->press(WebDriverKeys::SPACE);
        $this->press(WebDriverKeys::TAB);
        $this->press(WebDriverKeys::SPACE);
        $this->assertTrue($this->radio('scale0')->isSelected());
        $this->assertTrue($this->radio('scale1')->isSelected());
        $this->assertFalse($this->radio('noAnswer')->isSelected(), 'A choice must uncheck "No answer"');
        $this->assertSame(['A1', 'A1'], $this->expressionValues());

        $this->press(WebDriverKeys::TAB);
        $this->assertFocus('noAnswer');
        $this->press(WebDriverKeys::SPACE);
        $this->assertTrue($this->radio('noAnswer')->isSelected());
        $this->assertFalse($this->radio('scale0')->isSelected(), '"No answer" must clear the first scale');
        $this->assertFalse($this->radio('scale1')->isSelected(), '"No answer" must clear the second scale');
        $this->assertSame(['', ''], $this->expressionValues());
    }

    public function testNoAnswerNameContainsBothScales(): void
    {
        $name = self::$webDriver->executeScript(
            'return arguments[0].getAttribute("aria-labelledby").split(/\s+/)'
            . '.map(id => document.getElementById(id).textContent.trim()).join(" ");',
            [$this->radio('noAnswer')]
        );
        $this->assertStringContainsString('No answer', $name);
        $this->assertStringContainsString('Before', $name);
        $this->assertStringContainsString('After', $name);
    }

    /**
     * Radio button of the first row.
     */
    private function radio(string $which)
    {
        $selectors = [
            'scale0' => '.answer_cell_1_A1 input',
            'scale1' => '.answer_cell_2_A1 input',
            'noAnswer' => '.answer_cell_2_ input',
        ];
        return self::$webDriver->findElement(
            WebDriverBy::cssSelector('#question' . self::$question->qid . ' tr.answers-list ' . $selectors[$which])
        );
    }

    private function focus(string $which): void
    {
        self::$webDriver->executeScript('arguments[0].focus();', [$this->radio($which)]);
    }

    private function press(string $key): void
    {
        self::$webDriver->switchTo()->activeElement()->sendKeys($key);
    }

    private function assertFocus(string $which): void
    {
        $this->assertSame(
            $this->radio($which)->getAttribute('id'),
            self::$webDriver->switchTo()->activeElement()->getAttribute('id')
        );
    }

    /**
     * Values of both scales of the first row as the expressions see them.
     */
    private function expressionValues(): array
    {
        return self::$webDriver->executeScript(
            'return [...document.querySelector(arguments[0]).querySelectorAll("input[id^=java]")].map(e => e.value);',
            ['#question' . self::$question->qid . ' tr.answers-list']
        );
    }
}
