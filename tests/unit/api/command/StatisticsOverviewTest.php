<?php

namespace ls\tests\unit\api\command;

use LimeSurvey\Api\Command\Request\Request;
use LimeSurvey\Api\Command\Response\Status\StatusSuccess;
use LimeSurvey\Libraries\Api\Command\V1\StatisticsOverview;
use LimeSurvey\DI;
use ls\tests\TestBaseClass;

/**
 * Tests the results overview endpoint.
 */
class StatisticsOverviewTest extends TestBaseClass
{
    /** @var int A user who may see the statistics, but not the responses */
    private static int $statisticsUserId;

    /** @var int A user who may see the statistics and the responses */
    private static int $statisticsResponsesUserId;

    /**
     * Imports and activates the test survey, and creates the test users.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        \Yii::app()->session['loginID'] = 1;
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_376789_quotas.lss');
        $activator = new \SurveyActivator(self::$testSurvey);
        $activator->activate();

        $login = ['auth_db' => ['read' => 'on']];
        self::$statisticsUserId = (int) self::createUserWithPermissions(
            [
                'users_name' => 'overviewstats',
                'full_name' => 'Overview statistics',
                'email' => 'overviewstats@example.org',
            ],
            $login
        )->uid;
        self::$statisticsResponsesUserId = (int) self::createUserWithPermissions(
            [
                'users_name' => 'overviewresponses',
                'full_name' => 'Overview responses',
                'email' => 'overviewresponses@example.org',
            ],
            $login
        )->uid;
        foreach (['survey', 'statistics'] as $permission) {
            self::addSurveyReadPermission(self::$statisticsUserId, $permission);
            self::addSurveyReadPermission(self::$statisticsResponsesUserId, $permission);
        }
        self::addSurveyReadPermission(self::$statisticsResponsesUserId, 'responses');
    }

    /**
     * Deletes the test users.
     *
     * @return void
     */
    public static function tearDownAfterClass(): void
    {
        \Yii::app()->session['loginID'] = 1;
        foreach ([self::$statisticsUserId, self::$statisticsResponsesUserId] as $userId) {
            \Permission::model()->deleteAllByAttributes(['uid' => $userId]);
            \User::model()->deleteByPk($userId);
        }
        parent::tearDownAfterClass();
    }

    /**
     * Logs the admin in again for the next test.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        \Yii::app()->session['loginID'] = 1;
        parent::tearDown();
    }

    /**
     * The overview also returns the question map of its latest responses: Users
     * who may only see the statistics can't load it from the responses list.
     *
     * @return void
     */
    public function testOverviewReturnsTheQuestionsOfItsResponses(): void
    {
        \Yii::app()->session['loginID'] = 1;
        $command = DI::getContainer()->get(StatisticsOverview::class);

        $response = $command->run(new Request(['_id' => self::$surveyId]));

        $overview = $response->getData()['overview'] ?? null;
        $this->assertIsArray($overview);
        $this->assertArrayHasKey('responses', $overview);
        $this->assertArrayHasKey('surveyQuestions', $overview);
        $this->assertNotEmpty($overview['surveyQuestions']);
    }

    /**
     * Users who may see the statistics but not the responses get the
     * statistics, without the latest responses.
     *
     * @return void
     */
    public function testOverviewWithoutTheResponsesPermissionHasNoResponses(): void
    {
        \Yii::app()->session['loginID'] = self::$statisticsUserId;

        $overview = $this->runOverview();

        $this->assertArrayHasKey('statistics', $overview);
        $this->assertArrayHasKey('dailyActivity', $overview);
        $this->assertSame([], $overview['responses']);
        $this->assertSame([], $overview['surveyQuestions']);
    }

    /**
     * Users who may also see the responses get the latest responses with the
     * statistics.
     *
     * @return void
     */
    public function testOverviewWithTheResponsesPermissionHasTheResponses(): void
    {
        \Yii::app()->session['loginID'] = self::$statisticsResponsesUserId;

        $overview = $this->runOverview();

        $this->assertArrayHasKey('statistics', $overview);
        $this->assertArrayHasKey('responses', $overview);
        $this->assertNotEmpty($overview['surveyQuestions']);
    }

    /**
     * Runs the overview of the test survey as the logged in user.
     *
     * @return array The overview.
     */
    private function runOverview(): array
    {
        $command = DI::getContainer()->get(StatisticsOverview::class);
        $response = $command->run(new Request(['_id' => self::$surveyId]));

        $this->assertInstanceOf(StatusSuccess::class, $response->getStatus());
        $overview = $response->getData()['overview'] ?? null;
        $this->assertIsArray($overview);

        return $overview;
    }

    /**
     * Gives a user read permission on the test survey.
     *
     * @param int $userId The user.
     * @param string $permission The survey permission, e.g. statistics.
     * @return void
     */
    private static function addSurveyReadPermission(int $userId, string $permission): void
    {
        $row = new \Permission();
        $row->entity = 'survey';
        $row->entity_id = self::$surveyId;
        $row->uid = $userId;
        $row->permission = $permission;
        $row->read_p = 1;
        $row->save();
    }
}
