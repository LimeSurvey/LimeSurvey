<?php

namespace ls\tests;

use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverKeys;

/**
 * Test for issue #20283: Ranking questions could not be answered with the keyboard.
 * The drag-and-drop lists get buttons to add, move and remove items, the dropdowns only keep the values.
 *
 * @group question
 */
class RankingKeyboardTest extends TestBaseClassWeb
{
    /**
     * Import and activate the survey with two ranking questions on one page:
     * RankSame stays an advanced ranking question (list view), RankFree becomes a core ranking question.
     *
     * @return void
     */
    public static function setupBeforeClass(): void
    {
        parent::setUpBeforeClass();

        $surveyFile = self::$surveysFolder . '/limesurvey_survey_718245_ranking_advanced_heights.lss';
        self::importSurvey($surveyFile);
        \Question::model()->updateAll(
            ['question_theme_name' => 'ranking'],
            "sid = :sid AND parent_qid = 0 AND title = 'RankFree'",
            [':sid' => self::$surveyId]
        );
        self::$testHelper->activateSurvey(self::$surveyId);
    }

    /**
     * Rank, reorder and remove items of both questions with the keyboard only.
     *
     * @return void
     */
    public function testRankWithKeyboard()
    {
        $web = self::$webDriver;
        $questions = [];
        foreach (\Question::model()->findAll("sid = :sid AND parent_qid = 0", [":sid" => self::$surveyId]) as $question) {
            $questions[$question->title] = $question->qid;
        }

        try {
            $web->get($this->getSurveyUrl());
            $web->findById('sortable-choice-' . $questions['RankSame']);
            sleep(1);
            $this->assertKeyboardRanking($questions['RankFree'], 'core ranking');
            $this->assertKeyboardRanking($questions['RankSame'], 'advanced ranking');
        } catch (\Exception $ex) {
            self::$testHelper->takeScreenshot($web, __CLASS__ . '_' . __FUNCTION__);
            $this->assertFalse(
                true,
                self::$testHelper->javaTrace($ex)
            );
        }
    }

    /**
     * Go through a ranking question with the keyboard and check the lists, the dropdowns and the focus after each step
     * @param int $questionId
     * @param string $context Shown in the failure messages
     * @return void
     */
    private function assertKeyboardRanking($questionId, $context)
    {
        $web = self::$webDriver;
        $state = $this->getState($questionId);
        $codes = $state['choice'];
        $this->assertGreaterThanOrEqual(3, count($codes), $context . ': the question needs at least three items');
        $this->assertNull($state['listsHidden'], $context . ': the lists must be exposed to screen readers');
        $this->assertFalse($state['dropdownsDisplayed'], $context . ': the dropdowns must not be reachable by keyboard or screen reader');
        $this->assertSame('Add ' . $state['firstItemText'] . ' to your ranking', $state['firstAddName'], $context . ': the "Add" button must be named with the item text');

        // Add the first item, the focus goes on with the next available item
        $web->findElement(WebDriverBy::cssSelector('#sortable-choice-' . $questionId . ' .ls-rank-action-add'))->sendKeys(WebDriverKeys::ENTER);
        $state = $this->getState($questionId);
        $this->assertSame([$codes[0]], $state['rank'], $context . ': Enter on "Add" must rank the item');
        $this->assertSame($codes[0], $state['dropdowns'][0], $context . ': the first dropdown must have the ranked item');
        $this->assertSame('add:' . $codes[1], $state['focus'], $context . ': the focus must be on "Add" of the next available item');

        // Add the second item with the space bar
        $web->switchTo()->activeElement()->sendKeys(WebDriverKeys::SPACE);
        $state = $this->getState($questionId);
        $this->assertSame([$codes[0], $codes[1]], $state['rank'], $context . ': Space on "Add" must rank the item');

        // Move the second item up, the focus stays on the moved item
        $web->findElement(WebDriverBy::cssSelector('#sortable-rank-' . $questionId . ' > .sortable-item:nth-child(2) .ls-rank-action-up'))->sendKeys(WebDriverKeys::ENTER);
        usleep(300000);
        $state = $this->getState($questionId);
        $this->assertSame([$codes[1], $codes[0]], $state['rank'], $context . ': "Move up" must change the order');
        $this->assertSame([$codes[1], $codes[0]], array_slice($state['dropdowns'], 0, 2), $context . ': the dropdowns must follow the order');
        $this->assertSame('down:' . $codes[1], $state['focus'], $context . ': "Move up" is disabled on the first item, the focus must be on its "Move down"');
        $this->assertNotSame('', $state['status'], $context . ': the move must be announced to screen readers');

        // Remove the first item, the focus goes on with the other ranked item
        $web->findElement(WebDriverBy::cssSelector('#sortable-rank-' . $questionId . ' > .sortable-item:nth-child(1) .ls-rank-action-remove'))->sendKeys(WebDriverKeys::ENTER);
        $state = $this->getState($questionId);
        $this->assertSame([$codes[0]], $state['rank'], $context . ': "Remove" must take the item out of the ranking');
        $this->assertSame([$codes[0], ''], array_slice($state['dropdowns'], 0, 2), $context . ': the dropdowns must follow the removal');
        $this->assertSame('remove:' . $codes[0], $state['focus'], $context . ': the focus must be on "Remove" of the remaining ranked item');
    }

    /**
     * Read the lists, the dropdowns and the focus of a ranking question from the browser
     * @param int $questionId
     * @return array With keys choice, rank, dropdowns, dropdownsDisplayed, listsHidden, firstItemText, firstAddName, focus and status
     */
    private function getState($questionId)
    {
        return self::$webDriver->executeScript(
            "var question = document.getElementById('question' + arguments[0]);
            var questionId = arguments[0];
            var getCodes = function (list) {
                return Array.prototype.map.call(
                    document.querySelectorAll('#sortable-' + list + '-' + questionId + ' > .sortable-item'),
                    function (item) { return item.getAttribute('data-value'); }
                );
            };
            var selects = question.querySelectorAll('.select-item select');
            var firstItem = document.querySelector('#sortable-choice-' + questionId + ' > .sortable-item');
            var active = document.activeElement;
            var activeItem = active && active.closest ? active.closest('.sortable-item') : null;
            return {
                choice: getCodes('choice'),
                rank: getCodes('rank'),
                dropdowns: Array.prototype.map.call(selects, function (select) { return select.value; }),
                dropdownsDisplayed: question.querySelector('.select-list').getClientRects().length > 0,
                firstItemText: firstItem ? firstItem.querySelector('.ls-rank-item-label').textContent.replace(/\s+/g, ' ').trim() : '',
                firstAddName: firstItem ? firstItem.querySelector('.ls-rank-action-add').getAttribute('aria-label') : '',
                listsHidden: document.getElementById('sortable-choice-' + questionId).closest('.answers-list').getAttribute('aria-hidden'),
                focus: activeItem ? active.getAttribute('data-rank-action') + ':' + activeItem.getAttribute('data-value') : '',
                status: question.querySelector('.ls-rank-status').textContent
            };",
            [$questionId]
        );
    }
}
