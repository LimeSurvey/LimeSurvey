<?php

namespace ls\tests\unit\helpers;

use ls\tests\DummyController;
use ls\tests\TestBaseClass;
use Yii;

/**
 * Tests that the public statistics ignore filters sent with the request or stored in
 * the session, so a visitor cannot filter on non-public questions or response fields
 * and read individual answers from the counts (mantis #20936).
 *
 * The public and the admin statistics helpers declare the same global functions,
 * so this test cannot share a process with tests that load the admin helper.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class UserStatisticsIgnoresFiltersTest extends TestBaseClass
{
    /** @var \Question List question with "Other" option of the test survey */
    private static $listQuestion;

    /** @var \Question Short free text question of the test survey */
    private static $textQuestion;

    /**
     * Loads the public statistics helper and imports the test survey with responses. This runs
     * in the isolated test process only, unlike setUpBeforeClass(), which also runs in the parent.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        Yii::app()->loadHelper('userstatistics');
        Yii::app()->loadHelper('common');
        Yii::app()->setController(new DummyController('dummyid'));

        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_PrefillBeforeSurveyPolicy.lss');
        self::$testHelper->activateSurvey(self::$surveyId);

        self::$listQuestion = \Question::model()->findByAttributes(['sid' => self::$surveyId, 'title' => 'Q00']);
        self::$textQuestion = \Question::model()->findByAttributes(['sid' => self::$surveyId, 'title' => 'uid']);
        StatisticsListOtherCountData::insertResponses(self::$surveyId, self::$listQuestion, self::$textQuestion);
    }

    /**
     * Clears the request filters and deletes the test survey, as tearDownAfterClass()
     * does not run in the isolated test process.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        $_POST = [];
        unset(Yii::app()->session['statistics_selects_' . self::$surveyId]);
        self::tearDownAfterClass();

        parent::tearDown();
    }

    /**
     * Filters on the response id, on a question and on a response field sent with the
     * request do not change the number of records or the counts of the public statistics.
     *
     * @return void
     */
    public function testRequestFiltersAreIgnored()
    {
        $fieldname = 'Q' . self::$listQuestion->qid;
        $textFieldname = 'Q' . self::$textQuestion->qid;

        $unfiltered = $this->generateStatistics($fieldname);
        $this->assertGreaterThan(1, $unfiltered['records'], 'The test survey has too few responses');

        $_POST = [
            // Only the response with id 1
            'idG' => '0',
            'idL' => '2',
            // A question filter, a text filter and a filter on a response field
            $fieldname => ['A1'],
            'T' . $textFieldname => 'no match%',
            'startlanguage' => ['xx'],
        ];
        $filtered = $this->generateStatistics($fieldname);

        $this->assertSame($unfiltered['records'], $filtered['records'], 'A request filter changed the number of records');
        $this->assertSame($unfiltered['counts'], $filtered['counts'], 'A request filter changed the answer counts');
    }

    /**
     * The "noncompleted" option of the admin statistics sent with the request does not
     * remove the "Not completed or not displayed" row nor change the percentages.
     *
     * @return void
     */
    public function testRequestNoncompletedIsIgnored()
    {
        $fieldname = 'Q' . self::$listQuestion->qid;

        $html = (new \userstatistics_helper())->generate_statistics(self::$surveyId, [$fieldname], [$fieldname], 0, 'html', null, 'en', false);
        $_POST['noncompleted'] = 'on';
        $htmlWithOption = (new \userstatistics_helper())->generate_statistics(self::$surveyId, [$fieldname], [$fieldname], 0, 'html', null, 'en', false);

        $this->assertArrayHasKey(gT('Not completed or not displayed'), StatisticsListOtherCountData::countsFromHtml($htmlWithOption));
        $this->assertSame($html, $htmlWithOption, 'The noncompleted option from the request changed the output');
    }

    /**
     * The questions to show come from the caller only: a "summary" sent with the request
     * does not add a question to the statistics.
     *
     * @return void
     */
    public function testRequestSummaryIsIgnored()
    {
        $fieldname = 'Q' . self::$listQuestion->qid;
        $_POST['summary'] = 'TQ' . self::$textQuestion->qid;

        $html = (new \userstatistics_helper())->generate_statistics(self::$surveyId, [$fieldname], $fieldname, 0, 'html', null, 'en', false);
        $counts = StatisticsListOtherCountData::countsFromHtml($html);

        $this->assertArrayHasKey(gT('Other'), $counts, 'The requested list question is missing');
        $this->assertArrayNotHasKey(gT('Answer'), $counts, 'The text question from the request summary is shown');
    }

    /**
     * The listing of text answers does not use the filters the admin statistics store in the session.
     *
     * @return void
     */
    public function testSessionFiltersAreIgnoredInColumnListing()
    {
        $column = 'Q' . self::$textQuestion->qid;
        $helper = new \userstatistics_helper();
        $unfiltered = $helper->_listcolumn(self::$surveyId, $column);
        $this->assertNotEmpty($unfiltered, 'The test survey has no text answer');

        Yii::app()->session['statistics_selects_' . self::$surveyId] = ['1 = 0'];

        $this->assertSame($unfiltered, $helper->_listcolumn(self::$surveyId, $column));
    }

    /**
     * Generates the public statistics of one question and reads the number of records and the answer counts.
     *
     * @param string $fieldname Field name of the question
     * @return array{records: int|null, counts: array<string, int>} Number of records in the query and counts per answer
     */
    private function generateStatistics($fieldname)
    {
        $html = (new \userstatistics_helper())->generate_statistics(self::$surveyId, [$fieldname], [$fieldname], 0, 'html', null, 'en', false);
        $records = null;
        if (preg_match('/' . preg_quote(gT('Number of records in this query:'), '/') . '<\/th><td[^>]*>(\d+)</', $html, $matches)) {
            $records = (int) $matches[1];
        }
        return ['records' => $records, 'counts' => StatisticsListOtherCountData::countsFromHtml($html)];
    }
}
