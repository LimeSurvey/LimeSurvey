<?php

namespace ls\tests;

use LimeSurvey\Models\Services\SurveySessionState;

/**
 * The page of a ranking question whose "Maximum answers" setting is an expression.
 */
class RankingMaxAnswersExpressionTest extends TestBaseClass
{
    /**
     * Imports and activates the survey: group 1 has a multiple choice question,
     * group 2 a ranking question with nine items and at most seven ranks.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        \Yii::app()->loadHelper('common');
        \Yii::app()->loadHelper('frontend');
        $_POST = [];
        $_SESSION = [];
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_15385_ranking_array_filter.lss');
        self::$testHelper->activateSurvey(self::$surveyId);
    }

    /**
     * Resets the request and the survey session after each test. The rest of the
     * session is kept: The expression manager only sets its survey ID there once.
     *
     * @return void
     */
    public function tearDown(): void
    {
        $_POST = [];
        unset($_SESSION['responses_' . self::$surveyId]);
        parent::tearDown();
    }

    /**
     * With an expression all rank fields are on the page, because its result can
     * change, and the ranking script gets the result as limit. With a number only
     * the allowed rank fields are on the page.
     *
     * @param string $maxAnswers The "Maximum answers" setting, {checked} stands for the number of checked options in group 1
     * @param int $expectedFields The expected number of rank fields on the page
     * @param string $expectedLimit The expected limit in the ranking script
     * @param string $questionTheme The question theme of the ranking question
     * @return void
     * @dataProvider maxAnswersProvider
     */
    public function testRankFieldsAndLimit(string $maxAnswers, int $expectedFields, string $expectedLimit, string $questionTheme = 'ranking'): void
    {
        $ranking = $this->getQuestion(\Question::QT_R_RANKING);
        $ranking->question_theme_name = $questionTheme;
        $this->assertTrue($ranking->save(), 'The question theme is set');
        $filter = $this->getQuestion(\Question::QT_M_MULTIPLE_CHOICE);
        $filterFields = [];
        foreach (\Question::model()->findAllByAttributes(['parent_qid' => $filter->qid]) as $subquestion) {
            $filterFields[] = 'Q' . $filter->qid . '_S' . $subquestion->qid;
        }
        $checked = 'count(' . implode('.NAOK, ', $filterFields) . '.NAOK)';
        \QuestionAttribute::model()->setQuestionAttribute($ranking->qid, 'max_answers', str_replace('{checked}', $checked, $maxAnswers));

        \Yii::app()->setConfig('surveyID', self::$surveyId);
        \Yii::app()->setController(new DummyController('dummyid'));
        $GLOBALS['thissurvey']['sid'] = self::$surveyId;
        \buildsurveysession(self::$surveyId);
        $sessionState = SurveySessionState::forSurvey(self::$surveyId);
        foreach (array_slice($filterFields, 0, 5) as $filterField) {
            $sessionState->setFieldValue($filterField, 'Y');
        }
        \LimeExpressionManager::StartSurvey(self::$surveyId, 'group', self::$testHelper->getSurveyOptions(self::$surveyId), true, 0);
        \LimeExpressionManager::JumpTo(2, false, false);

        $fieldArray = array_values(array_filter($sessionState->toArray()['fieldarray'], function ($field) use ($ranking) {
            return $field[0] == $ranking->qid;
        }));
        list($answer) = \retrieveAnswers($fieldArray[0]);

        $this->assertSame($expectedFields, substr_count($answer[1], '<select'), 'Rank fields on the page');
        $this->assertSame($expectedLimit, $this->getScriptLimit($ranking->qid), 'Limit of the ranking script');
    }

    /**
     * Provides values of the "Maximum answers" setting.
     *
     * @return array<string, array{0: string, 1: int, 2: string, 3?: string}> [maximum answers, rank fields, limit, question theme]
     */
    public function maxAnswersProvider(): array
    {
        return [
            'number' => ['3', 3, '3'],
            'no maximum' => ['', 7, '7'],
            'constant expression' => ['1 + 2', 7, '3'],
            'expression using another answer' => ['{checked} - 2', 7, '3'],
            'expression above the number of ranks' => ['{checked} + 5', 7, '7'],
            'expression in the advanced ranking theme' => ['{checked} - 2', 7, '3', 'ranking_advanced'],
            'expression using the ranking question itself' => ['count(self.relevanceStatus) - 4', 7, '4'],
            'expression with an error is no maximum' => ['unknownFunction({checked})', 7, '7'],
            'empty expression is no maximum' => ['if({checked} > 5, 3, "")', 7, '7'],
        ];
    }

    /**
     * Returns the maximum number of answers passed to the ranking script.
     *
     * @param int $qid The ranking question ID
     * @return string|null The limit, null if the script is not registered
     */
    private function getScriptLimit(int $qid): ?string
    {
        $scripts = new \ReflectionProperty(\CClientScript::class, 'scripts');
        foreach ($scripts->getValue(\Yii::app()->getClientScript()) as $positionScripts) {
            $script = $positionScripts['RankingQuestion' . $qid] ?? '';
            // Scripts with HTML options are stored as array
            $script = is_array($script) ? $script['content'] : $script;
            if (preg_match('/max_answers\s*:\s*(.*?),?\s*$/m', $script, $matches)) {
                return trim($matches[1], '"');
            }
        }
        return null;
    }

    /**
     * Returns the parent question of a type in the test survey.
     *
     * @param string $type The question type
     * @return \Question The question
     */
    private function getQuestion(string $type): \Question
    {
        return \Question::model()->findByAttributes(['sid' => self::$surveyId, 'parent_qid' => 0, 'type' => $type]);
    }
}
