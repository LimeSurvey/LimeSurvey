<?php

namespace ls\tests\controllers;

use ls\tests\DummyController;
use ls\tests\TestBaseClass;

/**
 * Editing a saved response only accepts plain texts as identifier and access code (#21010).
 */
class DataEntryEditSavedTest extends TestBaseClass
{
    /** @var \DataEntry */
    private $controller;

    /** @var int ID of a response of the test survey */
    private $responseId;

    /**
     * Imports an active survey with responses.
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        static::importSurvey(self::$surveysFolder . '/limesurvey_survey_969899_ImportResponses.lsa');
    }

    /**
     * Creates the controller and looks up a response.
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        \Yii::import('application.controllers.admin.DataEntry', true);
        $this->controller = new \DataEntry(new DummyController('dummyid'), 'dataentry');
        \Yii::app()->user->setId(1);
        \Yii::app()->session['loginID'] = 1;
        $response = \Response::model(self::$surveyId)->find();
        $this->assertNotNull($response, 'The test survey needs a response');
        $this->responseId = (int) $response->id;
    }

    /**
     * Restores the request.
     * @return void
     */
    protected function tearDown(): void
    {
        $_GET = [];
        parent::tearDown();
    }

    /**
     * Request parameters that are not two plain texts.
     * @return array<string, array{array}>
     */
    public function invalidParameters(): array
    {
        return [
            'identifier is a list' => [['identifier' => ['name'], 'accesscode' => 'code']],
            'access code is a list' => [['identifier' => 'name', 'accesscode' => ['code']]],
            'public access code is a list' => [['identifier' => 'name', 'accesscode' => ['code'], 'public' => 'true']],
            'no identifier' => [['accesscode' => 'code']],
        ];
    }

    /**
     * The request is refused as invalid.
     * @dataProvider invalidParameters
     * @param array $parameters Request parameters
     * @return void
     */
    public function testInvalidParametersAreRefused(array $parameters): void
    {
        $_GET = $parameters;
        try {
            $this->controller->editdata('editsaved', $this->responseId, self::$surveyId);
            $this->fail('The request was not refused');
        } catch (\CHttpException $exception) {
            $this->assertSame(400, $exception->statusCode);
        }
    }
}
