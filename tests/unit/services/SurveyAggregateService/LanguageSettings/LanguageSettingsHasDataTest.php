<?php

namespace ls\tests\SurveyAggregateService;

use LimeSurvey\Models\Services\SurveyAggregateService\LanguageSettings;
use ls\tests\TestBaseClass;
use Mockery;
use Permission;
use Survey;
use SurveyLanguageSetting;

/**
 * Tests which survey changes contain language settings.
 */
class LanguageSettingsHasDataTest extends TestBaseClass
{
    /**
     * Survey settings without language data don't touch the language settings.
     *
     * @return void
     */
    public function testInputWithoutLanguageDataHasNoLanguageSettings(): void
    {
        $this->assertFalse(
            $this->makeLanguageSettings()->hasLanguageSettingsData(1, ['ipanonymize' => 'Y'])
        );
    }

    /**
     * Data keyed by one of the survey's languages is a language settings change.
     *
     * @return void
     */
    public function testInputWithLanguageDataHasLanguageSettings(): void
    {
        $this->assertTrue(
            $this->makeLanguageSettings()->hasLanguageSettingsData(1, ['de' => ['surveyls_title' => 'Umfrage']])
        );
    }

    /**
     * Data keyed by a language the survey doesn't have isn't a language settings change.
     *
     * @return void
     */
    public function testInputForAnotherLanguageHasNoLanguageSettings(): void
    {
        $this->assertFalse(
            $this->makeLanguageSettings()->hasLanguageSettingsData(1, ['fr' => ['surveyls_title' => 'Enquête']])
        );
    }

    /**
     * Creates the service for a survey in English with German as additional language.
     *
     * @return LanguageSettings The service.
     */
    private function makeLanguageSettings(): LanguageSettings
    {
        $survey = Mockery::mock(Survey::class)->makePartial();
        $survey->language = 'en';
        $survey->shouldReceive('getAdditionalLanguages')->andReturn(['de']);
        $modelSurvey = Mockery::mock(Survey::class)->makePartial();
        $modelSurvey->shouldReceive('findByPk')->andReturn($survey);

        return new LanguageSettings(
            Mockery::mock(Permission::class)->makePartial(),
            $modelSurvey,
            Mockery::mock(SurveyLanguageSetting::class)->makePartial()
        );
    }
}
