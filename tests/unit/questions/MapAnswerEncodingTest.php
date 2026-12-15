<?php

namespace ls\tests;

/**
 * A stored map answer is HTML encoded when the question is displayed again,
 * in the Map question type as well as in the map variants of Short free text.
 */
class MapAnswerEncodingTest extends TestBaseClass
{
    /** @var string latitude part with HTML special characters */
    private const LATITUDE = '1"><b>\'lat\'</b> & more';

    /** @var string longitude part with HTML special characters */
    private const LONGITUDE = '2"><b>\'lng\'</b> & more';

    /** @var string a valid Google Maps API key format, needed to render the Google Maps variant */
    private const API_KEY = 'TestKey';

    /** @var string|null Google Maps API key before the test */
    private $googleMapsAPIKey;

    /**
     * Import a survey with a short free text question
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_922301_typeChangeOtherConditions.lss');
    }

    /**
     * Set the configuration needed by the renderers
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();
        \Yii::import('application.helpers.qanda_helper', true);
        $this->googleMapsAPIKey = \Yii::app()->getConfig('googleMapsAPIKey');
        \Yii::app()->setConfig('googleMapsAPIKey', self::API_KEY);
        \Yii::app()->setConfig('surveyID', self::$surveyId);
        \Yii::app()->setController(new DummyController('dummyid'));
    }

    /**
     * Reset configuration and session data
     * @return void
     */
    public function tearDown(): void
    {
        \Yii::app()->setConfig('googleMapsAPIKey', $this->googleMapsAPIKey);
        $_SESSION = [];
        parent::tearDown();
    }

    /**
     * Provide every map variant of both question types.
     * @return array<string, array{0: string, 1: int}> Question type and map service id
     */
    public static function rendererProvider(): array
    {
        return [
            'Map, Google Maps'               => ['J', 1],
            'Map, OpenStreetMap'             => ['J', 100],
            'Short free text, Google Maps'   => ['S', 1],
            'Short free text, OpenStreetMap' => ['S', 100],
        ];
    }

    /**
     * Special characters stay inside the value attributes and the values are unchanged for the browser.
     * @param string $type the question type
     * @param int $mapService the map service id
     * @dataProvider rendererProvider
     * @return void
     */
    public function testStoredAnswerIsEncoded($type, $mapService)
    {
        $answer = self::LATITUDE . ';' . self::LONGITUDE;
        [$html, $values] = $this->renderAnswer($type, $mapService, $answer);

        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringContainsString('&lt;b&gt;', $html);
        $this->assertSame($answer, $values['']);
        $this->assertSame(self::LATITUDE . ' ' . self::LONGITUDE, $values['_c']);
        if ($mapService === 100) {
            $this->assertSame(self::LATITUDE, $values['_c1']);
            $this->assertSame(self::LONGITUDE, $values['_c2']);
        }
    }

    /**
     * Regular coordinates are displayed unchanged.
     * @param string $type the question type
     * @param int $mapService the map service id
     * @dataProvider rendererProvider
     * @return void
     */
    public function testCoordinatesAreUnchanged($type, $mapService)
    {
        [, $values] = $this->renderAnswer($type, $mapService, '53.5503;-10.0006');

        $this->assertSame('53.5503;-10.0006', $values['']);
        $this->assertSame('53.5503 -10.0006', $values['_c']);
    }

    /**
     * Render a map with a stored answer
     * @param string $type the question type
     * @param int $mapService the map service id
     * @param string $answer the stored answer
     * @return array{0: string, 1: array<string, string>} HTML and input values by input name suffix
     */
    private function renderAnswer($type, $mapService, $answer)
    {
        $question = \Question::model()->findByAttributes(
            ['sid' => self::$surveyId, 'parent_qid' => 0, 'type' => \Question::QT_S_SHORT_FREE_TEXT]
        );
        $sgqa = 'Q' . $question->qid;
        \LimeExpressionManager::SetSurveyId(self::$surveyId);
        $_SESSION['responses_' . self::$surveyId] = ['s_lang' => 'en', $sgqa => $answer];

        $question->type = $type;
        $renderer = $question->getRenderererObject(
            [$question->qid, $sgqa, $question->title, '', $type, $question->gid, 'N', 'N']
        );
        // Short free text only has map settings if a custom question theme defines them
        $attributes = new \ReflectionProperty(\QuestionBaseRenderer::class, 'aQuestionAttributes');
        $attributes->setAccessible(true);
        $attributes->setValue($renderer, array_merge(
            $attributes->getValue($renderer),
            ['location_mapservice' => $mapService, 'location_mapzoom' => 11, 'location_mapheight' => 300]
        ));
        [$html] = $renderer->render();

        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();
        $values = [];
        foreach ($dom->getElementsByTagName('input') as $input) {
            if (strpos($input->getAttribute('name'), $sgqa) === 0) {
                $values[substr($input->getAttribute('name'), strlen($sgqa))] = $input->getAttribute('value');
            }
        }
        return [$html, $values];
    }
}
