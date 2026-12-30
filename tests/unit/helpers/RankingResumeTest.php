<?php

namespace ls\tests;

use LimeSurvey\Models\Services\SurveySessionState;

/**
 * Resuming a response (e.g. participant-based response persistence) with a
 * ranking question whose items are filtered by an array filter.
 *
 * @see https://bugs.limesurvey.org/view.php?id=20943
 */
class RankingResumeTest extends TestBaseClass
{
    /** @var \Question The ranking question */
    private static $rankingQuestion;

    /** @var \Question The multiple choice question that filters the ranking items */
    private static $filterQuestion;

    /**
     * Imports and activates the survey: group 1 has a multiple choice question,
     * group 2 a ranking question filtered by it, group 3 a text display.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        \Yii::app()->loadHelper('common');
        \Yii::app()->loadHelper('frontend');
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_15385_ranking_array_filter.lss', 1, 920943);
        self::$testHelper->activateSurvey(self::$surveyId);
        self::$rankingQuestion = \Question::model()->findByAttributes(['sid' => self::$surveyId, 'parent_qid' => 0, 'type' => \Question::QT_R_RANKING]);
        self::$filterQuestion = \Question::model()->findByAttributes(['sid' => self::$surveyId, 'parent_qid' => 0, 'type' => \Question::QT_M_MULTIPLE_CHOICE]);
    }

    /**
     * Resets the request and session state before each test.
     *
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();
        $_POST = [];
        $_SESSION = [];
    }

    /**
     * The stored ranking is loaded into the rank fields of the session, rank 1
     * first, and the remaining rank fields are empty.
     *
     * @return void
     */
    public function testResumeLoadsStoredRankingIntoRankFields(): void
    {
        $ranking = $this->getRankingFromFilteredItems();
        $responseId = $this->insertResponse($ranking);

        $this->resumeResponse($responseId);

        $sessionState = SurveySessionState::forSurvey(self::$surveyId);
        $rankFields = $this->getRankFields();
        foreach ($rankFields as $index => $rankField) {
            $this->assertSame($ranking[$index] ?? null, $sessionState->getFieldValue($rankField), "Rank " . ($index + 1));
        }
    }

    /**
     * Opening the resumed response on the ranking page keeps the stored ranking,
     * although the ranks hidden by the array filter are cleared.
     *
     * @return void
     */
    public function testResumeOnRankingPageKeepsStoredRanking(): void
    {
        $ranking = $this->getRankingFromFilteredItems();
        $responseId = $this->insertResponse($ranking);

        $this->resumeResponse($responseId);
        $this->startSurvey();
        \LimeExpressionManager::JumpTo(2, false, false);

        $this->assertSame($ranking, $this->getStoredRanking($responseId));
    }

    /**
     * If the maximum number of answers was lowered after a longer ranking was
     * saved, the ranks beyond it are not shown: They are ignored by the validation,
     * so that the participant can submit the resumed response. They are kept, as
     * the participant did not submit the ranking page again.
     *
     * @param string $maxAnswers The new value of the "Maximum answers" setting
     * @param int[] $filteredRanks The indexes of the saved ranks whose items are now hidden by the array filter
     * @param int[] $keptRanks The indexes of the saved ranks expected in the submitted response
     * @return void
     * @dataProvider loweredMaxAnswersProvider
     */
    public function testResumeAfterMaxAnswersWasLoweredCanBeSubmitted(string $maxAnswers, array $filteredRanks, array $keptRanks): void
    {
        $ranking = $this->getRankingFromFilteredItems();
        $responseId = $this->insertResponse($ranking, array_values(array_diff_key($ranking, array_flip($filteredRanks))));
        $this->setRankingAttribute('max_answers', $maxAnswers);

        try {
            $this->resumeResponse($responseId);
            $this->startSurvey();
            // The survey has two pages: Jumping past the last one validates all pages and submits
            $result = \LimeExpressionManager::JumpTo(3, false, false);
        } finally {
            $this->setRankingAttribute('max_answers', '');
        }

        $this->assertTrue($result['finished'], 'The survey is submitted');
        $expected = array_map(function ($index) use ($ranking) {
            return $ranking[$index];
        }, $keptRanks);
        $this->assertSame($expected, $this->getStoredRanking($responseId));
    }

    /**
     * Provides lowered maximum numbers of answers for a saved ranking of five items.
     *
     * @return array<string, array{string, int[], int[]}> [maximum answers, filtered ranks, kept ranks]
     */
    public function loweredMaxAnswersProvider(): array
    {
        return [
            'number' => ['3', [], [0, 1, 2, 3, 4]],
            'decimal number' => ['3.0', [], [0, 1, 2, 3, 4]],
            'number with a decimal point only' => ['3.', [], [0, 1, 2, 3, 4]],
            'number with a plus sign' => ['+3', [], [0, 1, 2, 3, 4]],
            'first rank hidden by the array filter' => ['3', [0], [1, 2, 3, 4]],
            'exactly the maximum' => ['5', [], [0, 1, 2, 3, 4]],
        ];
    }

    /**
     * If the maximum number of answers is an expression, no ranks are cleared:
     * The page can show more rank fields than the current result of the
     * expression, so exceeding it stays an error the participant has to correct.
     *
     * @param string $maxAnswers The new value of the "Maximum answers" setting
     * @return void
     * @testWith ["1 + 2"]
     *           ["3e0"]
     */
    public function testRanksAreKeptIfMaxAnswersIsAnExpression(string $maxAnswers): void
    {
        $ranking = $this->getRankingFromFilteredItems();
        $responseId = $this->insertResponse($ranking);
        $this->setRankingAttribute('max_answers', $maxAnswers);

        try {
            $this->resumeResponse($responseId);
            $this->startSurvey();
            $result = \LimeExpressionManager::JumpTo(3, false, false);
        } finally {
            $this->setRankingAttribute('max_answers', '');
        }

        $this->assertFalse($result['finished'], 'The survey is not submitted');
        $this->assertSame($ranking, $this->getStoredRanking($responseId));
    }

    /**
     * Ranks beyond the maximum are kept if the group of the ranking question is
     * irrelevant and the answers of irrelevant questions are not deleted.
     *
     * @return void
     */
    public function testRanksInIrrelevantGroupAreKept(): void
    {
        $ranking = $this->getRankingFromFilteredItems();
        $responseId = $this->insertResponse($ranking);
        $this->setRankingAttribute('max_answers', '3');
        \QuestionGroup::model()->updateByPk(self::$rankingQuestion->gid, ['grelevance' => '0']);
        \Survey::model()->resetCache();

        try {
            $this->resumeResponse($responseId);
            $this->startSurvey(0);
            $result = \LimeExpressionManager::JumpTo(3, false, false);
        } finally {
            $this->setRankingAttribute('max_answers', '');
            \QuestionGroup::model()->updateByPk(self::$rankingQuestion->gid, ['grelevance' => '']);
            \Survey::model()->resetCache();
        }

        $this->assertTrue($result['finished'], 'The survey is submitted');
        $this->assertSame($ranking, $this->getStoredRanking($responseId));
    }

    /**
     * Resuming a response keeps the ranks beyond a lowered maximum, until the
     * participant submits the ranking page again.
     *
     * @param bool $isCompleted Whether the response was already completed
     * @return void
     * @testWith [false]
     *           [true]
     */
    public function testRanksBeyondMaxAnswersAreKeptUntilPageIsSubmitted(bool $isCompleted): void
    {
        $ranking = $this->getRankingFromFilteredItems();
        $responseId = $this->insertResponse($ranking);
        if ($isCompleted) {
            \SurveyDynamic::model(self::$surveyId)->updateByPk($responseId, ['submitdate' => date('Y-m-d H:i:s')]);
        }
        $this->setRankingAttribute('max_answers', '3');
        \Survey::model()->updateByPk(self::$surveyId, ['alloweditaftercompletion' => 'Y']);
        \Survey::model()->resetCache();

        try {
            $this->resumeResponse($responseId);
            $this->startSurvey();
            \LimeExpressionManager::JumpTo(2, false, false);
            $reopenedRanking = $this->getStoredRanking($responseId);

            // Submitted from another page (e.g. with the question index), without showing the ranking page again
            $skippedResult = \LimeExpressionManager::JumpTo(3, false, false);
            $skippedRanking = $this->getStoredRanking($responseId);

            $this->resumeResponse($responseId);
            $this->startSurvey();
            \LimeExpressionManager::JumpTo(2, false, false);
            $_POST = ['relevance' . self::$rankingQuestion->qid => 1, 'relevanceG1' => 1];
            foreach (array_slice($this->getRankFields(), 0, 3) as $index => $rankField) {
                $_POST[$rankField] = $ranking[$index];
            }
            $result = \LimeExpressionManager::NavigateForwards();
        } finally {
            $this->setRankingAttribute('max_answers', '');
            \Survey::model()->updateByPk(self::$surveyId, ['alloweditaftercompletion' => 'N']);
            \Survey::model()->resetCache();
        }

        $this->assertSame($ranking, $reopenedRanking, 'Reopening the response does not change the ranking');
        $this->assertTrue($skippedResult['finished'], 'The survey can be submitted without the ranking page');
        $this->assertSame($ranking, $skippedRanking, 'Submitting without the ranking page does not change the ranking');
        $this->assertTrue($result['finished'], 'The survey is submitted again');
        $this->assertSame(array_slice($ranking, 0, 3), $this->getStoredRanking($responseId));
    }

    /**
     * If the page was opened before the maximum was lowered, it still submits the
     * ranks beyond it: They are not saved.
     *
     * @param bool $isCompleted Whether the response was already completed
     * @return void
     * @testWith [false]
     *           [true]
     */
    public function testSubmittedRanksBeyondMaxAnswersAreNotSaved(bool $isCompleted): void
    {
        $ranking = $this->getRankingFromFilteredItems();
        $responseId = $this->insertResponse($ranking);
        if ($isCompleted) {
            \SurveyDynamic::model(self::$surveyId)->updateByPk($responseId, ['submitdate' => date('Y-m-d H:i:s')]);
        }
        $this->setRankingAttribute('max_answers', '3');
        \Survey::model()->updateByPk(self::$surveyId, ['alloweditaftercompletion' => 'Y']);
        \Survey::model()->resetCache();

        try {
            $this->resumeResponse($responseId);
            $this->startSurvey();
            \LimeExpressionManager::JumpTo(2, false, false);
            $_POST = ['relevance' . self::$rankingQuestion->qid => 1, 'relevanceG1' => 1];
            foreach ($ranking as $index => $code) {
                $_POST[$this->getRankFields()[$index]] = $code;
            }
            $result = \LimeExpressionManager::NavigateForwards();
        } finally {
            $this->setRankingAttribute('max_answers', '');
            \Survey::model()->updateByPk(self::$surveyId, ['alloweditaftercompletion' => 'N']);
            \Survey::model()->resetCache();
        }

        $this->assertTrue($result['finished'], 'The survey is submitted again');
        $this->assertSame(array_slice($ranking, 0, 3), $this->getStoredRanking($responseId));
    }

    /**
     * Leaving the ranking page with "Previous" saves the submitted ranks without
     * validating them: Ranks beyond the maximum are not saved either.
     *
     * @return void
     */
    public function testSubmittedRanksBeyondMaxAnswersAreNotSavedWhenGoingBack(): void
    {
        $ranking = $this->getRankingFromFilteredItems();
        $responseId = $this->insertResponse($ranking);
        $this->setRankingAttribute('max_answers', '3');

        try {
            $this->resumeResponse($responseId);
            $this->startSurvey();
            \LimeExpressionManager::JumpTo(2, false, false);
            $_POST = ['relevance' . self::$rankingQuestion->qid => 1, 'relevanceG1' => 1];
            foreach ($ranking as $index => $code) {
                $_POST[$this->getRankFields()[$index]] = $code;
            }
            \LimeExpressionManager::NavigateBackwards();
            $_POST = [];
            $result = \LimeExpressionManager::JumpTo(3, false, false);
        } finally {
            $this->setRankingAttribute('max_answers', '');
        }

        $this->assertTrue($result['finished'], 'The survey is submitted');
        $this->assertSame(array_slice($ranking, 0, 3), $this->getStoredRanking($responseId));
    }

    /**
     * If a submitted item is hidden by the array filter, it is removed before the
     * ranks beyond the maximum: The remaining items move up and fill the maximum.
     *
     * @param string $move The navigation method that submits the page
     * @return void
     * @testWith ["NavigateForwards"]
     *           ["NavigateBackwards"]
     */
    public function testFilteredItemsAreRemovedBeforeSubmittedRanksBeyondMaxAnswers(string $move): void
    {
        $ranking = $this->getRankingFromFilteredItems();
        $responseId = $this->insertResponse($ranking, array_slice($ranking, 1));
        $this->setRankingAttribute('max_answers', '3');

        try {
            $this->resumeResponse($responseId);
            $this->startSurvey();
            \LimeExpressionManager::JumpTo(2, false, false);
            $_POST = ['relevance' . self::$rankingQuestion->qid => 1, 'relevanceG1' => 1];
            foreach (array_slice($ranking, 0, 4) as $index => $code) {
                $_POST[$this->getRankFields()[$index]] = $code;
            }
            \LimeExpressionManager::$move();
        } finally {
            $this->setRankingAttribute('max_answers', '');
        }

        $this->assertSame(array_slice($ranking, 1, 3), $this->getStoredRanking($responseId));
    }

    /**
     * The updates returned for a submitted page do not contain the ranks beyond
     * the maximum either.
     *
     * @return void
     */
    public function testReturnedUpdatesDoNotContainRanksBeyondMaxAnswers(): void
    {
        $ranking = $this->getRankingFromFilteredItems();
        $responseId = $this->insertResponse($ranking);
        $this->setRankingAttribute('max_answers', '3');

        try {
            $this->resumeResponse($responseId);
            $this->startSurvey();
            \LimeExpressionManager::JumpTo(2, false, false);
            $rankFields = $this->getRankFields();
            $_POST = ['relevance' . self::$rankingQuestion->qid => 1, 'relevanceG1' => 1];
            foreach ($ranking as $index => $code) {
                $_POST[$rankFields[$index]] = $code;
            }
            $updatedValues = \LimeExpressionManager::ProcessCurrentResponses();
        } finally {
            $this->setRankingAttribute('max_answers', '');
        }

        $this->assertSame($ranking[2], $updatedValues[$rankFields[2]]['value']);
        $this->assertSame('', $updatedValues[$rankFields[3]]['value']);
    }

    /**
     * Another page can have hidden inputs for the ranks, if one of its
     * expressions uses them: Submitting it does not count as submitting the
     * ranking.
     *
     * @param bool $isCompleted Whether the response was already completed
     * @return void
     * @testWith [false]
     *           [true]
     */
    public function testRanksAreKeptIfAnotherPageSubmitsThemAsHiddenInputs(bool $isCompleted): void
    {
        $ranking = $this->getRankingFromFilteredItems();
        $responseId = $this->insertResponse($ranking);
        if ($isCompleted) {
            \SurveyDynamic::model(self::$surveyId)->updateByPk($responseId, ['submitdate' => date('Y-m-d H:i:s')]);
        }
        $this->setRankingAttribute('max_answers', '3');
        \Survey::model()->updateByPk(self::$surveyId, ['alloweditaftercompletion' => 'Y']);
        \Survey::model()->resetCache();

        try {
            $this->resumeResponse($responseId);
            $this->startSurvey();
            \LimeExpressionManager::JumpTo(1, false, false);
            $_POST = ['relevance' . self::$filterQuestion->qid => 1, 'relevanceG0' => 1];
            foreach ($this->getSubquestions(self::$filterQuestion) as $subquestion) {
                if (in_array($subquestion->title, $ranking, true)) {
                    $_POST['Q' . self::$filterQuestion->qid . '_S' . $subquestion->qid] = 'Y';
                }
            }
            foreach ($ranking as $index => $code) {
                $_POST[$this->getRankFields()[$index]] = $code;
            }
            $result = \LimeExpressionManager::NavigateForwards();
        } finally {
            $this->setRankingAttribute('max_answers', '');
            \Survey::model()->updateByPk(self::$surveyId, ['alloweditaftercompletion' => 'N']);
            \Survey::model()->resetCache();
        }

        $this->assertSame(2, $result['seq'] + 1, 'The ranking page is shown');
        $this->assertSame($ranking, $this->getStoredRanking($responseId));
    }

    /**
     * With the full question index, the submit date is reset before all pages are
     * validated again: The completed response keeps its ranks.
     *
     * @return void
     */
    public function testRanksOfCompletedResponseAreKeptIfSubmitDateIsResetForValidation(): void
    {
        $ranking = $this->getRankingFromFilteredItems();
        $responseId = $this->insertResponse($ranking);
        \SurveyDynamic::model(self::$surveyId)->updateByPk($responseId, ['submitdate' => date('Y-m-d H:i:s')]);
        $this->setRankingAttribute('max_answers', '3');
        \Survey::model()->updateByPk(self::$surveyId, ['alloweditaftercompletion' => 'Y']);
        \Survey::model()->resetCache();

        try {
            $this->resumeResponse($responseId);
            $this->startSurvey();
            SurveySessionState::forSurvey(self::$surveyId)->setStep(1);
            SurveySessionState::forSurvey(self::$surveyId)->setTotalSteps(2);
            \LimeExpressionManager::JumpTo(1, false, false);
            $_POST = ['relevance' . self::$filterQuestion->qid => 1, 'relevanceG0' => 1];
            foreach ($this->getSubquestions(self::$filterQuestion) as $subquestion) {
                if (in_array($subquestion->title, $ranking, true)) {
                    $_POST['Q' . self::$filterQuestion->qid . '_S' . $subquestion->qid] = 'Y';
                }
            }

            $runtime = new \SurveyRuntimeHelper();
            $properties = [
                'iSurveyid' => self::$surveyId,
                'thissurvey' => ['questionindex' => 2],
                'sMove' => 'movenext',
                'aMoveResult' => ['seq' => 2, 'finished' => true],
            ];
            foreach ($properties as $name => $value) {
                (new \ReflectionProperty($runtime, $name))->setValue($runtime, $value);
            }
            (new \ReflectionMethod($runtime, 'checkIfFinished'))->invoke($runtime);
            $result = (new \ReflectionProperty($runtime, 'aMoveResult'))->getValue($runtime);
        } finally {
            $this->setRankingAttribute('max_answers', '');
            \Survey::model()->updateByPk(self::$surveyId, ['alloweditaftercompletion' => 'N']);
            \Survey::model()->resetCache();
        }

        $this->assertTrue($result['finished'], 'The survey is submitted again');
        $this->assertSame($ranking, $this->getStoredRanking($responseId));
    }

    /**
     * Cleared ranks beyond the maximum are not filled again with the values
     * prefilled by the survey URL.
     *
     * @return void
     */
    public function testClearedRanksAreNotPrefilledAgain(): void
    {
        $ranking = $this->getRankingFromFilteredItems();
        $responseId = $this->insertResponse($ranking);
        $this->setRankingAttribute('max_answers', '3');

        try {
            $this->resumeResponse($responseId);
            $rankFields = $this->getRankFields();
            foreach ($ranking as $index => $code) {
                SurveySessionState::forSurvey(self::$surveyId)->setStartingValue($rankFields[$index], $code);
            }
            $this->startSurvey();
            \LimeExpressionManager::JumpTo(2, false, false);
            $_POST = ['relevance' . self::$rankingQuestion->qid => 1, 'relevanceG1' => 1];
            foreach (array_slice($rankFields, 0, 3) as $index => $rankField) {
                $_POST[$rankField] = $ranking[$index];
            }
            $result = \LimeExpressionManager::NavigateForwards();
        } finally {
            $this->setRankingAttribute('max_answers', '');
        }

        $this->assertTrue($result['finished'], 'The survey is submitted');
        $this->assertSame(array_slice($ranking, 0, 3), $this->getStoredRanking($responseId));
    }

    /**
     * A resumed ranking with fewer ranks than the minimum number of answers
     * can not be submitted: The stored ranking itself does not count as a rank.
     *
     * @return void
     */
    public function testResumedRankingBelowMinAnswersCanNotBeSubmitted(): void
    {
        $responseId = $this->insertResponse(array_slice($this->getRankingFromFilteredItems(), 0, 2));
        $minAnswers = \QuestionAttribute::model()->findByAttributes(['qid' => self::$rankingQuestion->qid, 'attribute' => 'min_answers'])->value ?? '';
        $this->setRankingAttribute('min_answers', '3');

        try {
            $this->resumeResponse($responseId);
            $this->startSurvey();
            $result = \LimeExpressionManager::JumpTo(3, false, false);
        } finally {
            $this->setRankingAttribute('min_answers', $minAnswers);
        }

        $this->assertFalse($result['finished'], 'The survey is not submitted');
        $this->assertFalse($result['valid'], 'The ranking is not valid');
    }

    /**
     * Returns the ranking stored in a response.
     *
     * @param int $responseId The response ID
     * @return string[]|null The ranked item codes, rank 1 first, null if no ranking is stored
     */
    private function getStoredRanking(int $responseId): ?array
    {
        $response = \SurveyDynamic::model(self::$surveyId)->findByPk($responseId);
        return \Question::decodeRankedCodes($response->getAttribute('Q' . self::$rankingQuestion->qid));
    }

    /**
     * Sets an attribute of the ranking question.
     *
     * @param string $attribute The attribute name, e.g. "max_answers"
     * @param string $value The new value
     * @return void
     */
    private function setRankingAttribute(string $attribute, string $value): void
    {
        \QuestionAttribute::model()->setQuestionAttribute(self::$rankingQuestion->qid, $attribute, $value);
    }

    /**
     * Starts the survey in group by group mode with the current session.
     *
     * @param int $deleteNonValues Whether the answers of irrelevant questions are deleted (1) or kept (0)
     * @return void
     */
    private function startSurvey(int $deleteNonValues = 1): void
    {
        $surveyOptions = self::$testHelper->getSurveyOptions(self::$surveyId);
        // The ranks hidden by the array filter are only cleared, and saved, when non-values are deleted
        $surveyOptions['deletenonvalues'] = $deleteNonValues;
        \LimeExpressionManager::StartSurvey(self::$surveyId, 'group', $surveyOptions, true, 0);
    }

    /**
     * Returns a ranking of the first five ranking items, in reverse order. The
     * response checks the same five items in the filtering question.
     *
     * @return string[] The ranked item codes, rank 1 first
     */
    private function getRankingFromFilteredItems(): array
    {
        $codes = [];
        foreach (array_slice($this->getSubquestions(self::$rankingQuestion), 0, 5) as $subquestion) {
            $codes[] = $subquestion->title;
        }
        return array_reverse($codes);
    }

    /**
     * Inserts an incomplete response whose last page is the ranking page.
     *
     * @param string[] $ranking The ranked item codes, rank 1 first
     * @param string[]|null $checkedCodes The item codes checked in the filtering question, null for all ranked items
     * @return int The response ID
     */
    private function insertResponse(array $ranking, ?array $checkedCodes = null): int
    {
        $attributes = [
            'startdate' => date('Y-m-d H:i:s'),
            'datestamp' => date('Y-m-d H:i:s'),
            'startlanguage' => 'en',
            'lastpage' => 2,
            'Q' . self::$rankingQuestion->qid => json_encode($ranking),
        ];
        foreach ($this->getSubquestions(self::$filterQuestion) as $subquestion) {
            $checked = in_array($subquestion->title, $checkedCodes ?? $ranking, true);
            $attributes['Q' . self::$filterQuestion->qid . '_S' . $subquestion->qid] = $checked ? 'Y' : '';
        }
        return (int) \SurveyDynamic::model(self::$surveyId)->insertRecords($attributes);
    }

    /**
     * Builds a new survey session for a response and loads its answers, as when
     * a participant comes back in a new browser session.
     *
     * @param int $responseId The response ID
     * @return void
     */
    private function resumeResponse(int $responseId): void
    {
        \Yii::app()->setConfig('surveyID', self::$surveyId);
        \Yii::app()->setController(new DummyController('dummyid'));
        $GLOBALS['surveyid'] = self::$surveyId;
        $sessionState = SurveySessionState::forSurvey(self::$surveyId);
        $sessionState->set('srid', $responseId);
        $sessionState->setStep(2);
        \buildsurveysession(self::$surveyId);
        $this->assertTrue(\loadanswers(), 'The response is loaded');
    }

    /**
     * Returns the rank fields of the ranking question in the session field map,
     * rank 1 first.
     *
     * @return string[] The rank field names
     */
    private function getRankFields(): array
    {
        $rankFields = [];
        foreach (SurveySessionState::forSurvey(self::$surveyId)->getFieldMap() as $fieldName => $field) {
            if ($field['qid'] == self::$rankingQuestion->qid && $field['suffix'] !== '') {
                $rankFields[(int) $field['aid']] = $fieldName;
            }
        }
        ksort($rankFields);
        return array_values($rankFields);
    }

    /**
     * Returns the subquestions of a question in the base language, in question order.
     *
     * @param \Question $question The parent question
     * @return \Question[] The subquestions
     */
    private function getSubquestions(\Question $question): array
    {
        return \Question::model()->findAll([
            'condition' => 'parent_qid = :qid',
            'params' => [':qid' => $question->qid],
            'order' => 'question_order',
        ]);
    }
}
