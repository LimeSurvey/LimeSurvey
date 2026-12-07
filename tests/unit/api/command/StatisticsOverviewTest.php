<?php

namespace ls\tests\unit\api\command;

use LimeSurvey\Api\Command\Request\Request;
use LimeSurvey\Libraries\Api\Command\V1\StatisticsOverview;
use LimeSurvey\DI;
use ls\tests\TestBaseClass;

/**
 * Tests the results overview endpoint.
 */
class StatisticsOverviewTest extends TestBaseClass
{
    /**
     * Imports and activates the test survey.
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
}
