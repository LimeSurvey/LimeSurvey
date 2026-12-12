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
        $surveyOptions = self::$testHelper->getSurveyOptions(self::$surveyId);
        // The ranks hidden by the array filter are only cleared, and saved, when non-values are deleted
        $surveyOptions['deletenonvalues'] = 1;
        \LimeExpressionManager::StartSurvey(self::$surveyId, 'group', $surveyOptions, true, 0);
        \LimeExpressionManager::JumpTo(2, false, false);

        $response = \SurveyDynamic::model(self::$surveyId)->findByPk($responseId);
        $this->assertSame($ranking, \Question::decodeRankedCodes($response->getAttribute('Q' . self::$rankingQuestion->qid)));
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
     * @return int The response ID
     */
    private function insertResponse(array $ranking): int
    {
        $attributes = [
            'startdate' => date('Y-m-d H:i:s'),
            'datestamp' => date('Y-m-d H:i:s'),
            'startlanguage' => 'en',
            'lastpage' => 2,
            'Q' . self::$rankingQuestion->qid => json_encode($ranking),
        ];
        foreach ($this->getSubquestions(self::$filterQuestion) as $subquestion) {
            $checked = in_array($subquestion->title, $ranking, true);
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
