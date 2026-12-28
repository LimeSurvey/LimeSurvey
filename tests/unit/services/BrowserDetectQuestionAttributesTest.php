<?php

namespace ls\tests;

use LimeSurvey\Api\Command\Request\Request;
use LimeSurvey\Api\Command\V1\QuestionAttributesDetail;
use LimeSurvey\DI;
use LimeSurvey\Models\Services\QuestionAttributeFetcher;

/**
 * The browser detection question theme extends the short text question type,
 * but its answer is set by a script: the short text settings without use for it must not be offered.
 */
class BrowserDetectQuestionAttributesTest extends TestBaseClass
{
    /** Short text settings the browser detection theme removes */
    private const REMOVED_ATTRIBUTES = [
        'prefix',
        'suffix',
        'placeholder',
        'text_input_width',
        'input_size',
        'display_rows',
        'maximum_chars',
        'numbers_only',
        'time_limit',
        'time_limit_action',
        'time_limit_disable_next',
        'time_limit_disable_prev',
        'time_limit_countdown_message',
        'time_limit_timer_style',
        'time_limit_message_delay',
        'time_limit_message',
        'time_limit_message_style',
        'time_limit_warning',
        'time_limit_warning_display_time',
        'time_limit_warning_message',
        'time_limit_warning_style',
        'time_limit_warning_2',
        'time_limit_warning_2_display_time',
        'time_limit_warning_2_message',
        'time_limit_warning_2_style',
    ];

    /** Settings that stay available, "hidden" is needed to retire a question of an active survey */
    private const KEPT_ATTRIBUTES = [
        'add_platform_info',
        'hidden',
        'hide_tip',
        'cssclass',
        'random_group',
        'em_validation_q',
        'em_validation_q_tip',
        'page_break',
        'statistics_showgraph',
        'statistics_graphtype',
    ];

    /**
     * Returns the attribute definitions used by the classic editor and at survey runtime.
     *
     * @param string $themeName Question theme name
     * @return array<string, array<string, mixed>> Attribute definitions by attribute name
     */
    private function fetchAttributes(string $themeName): array
    {
        $question = new \Question();
        $question->type = \Question::QT_S_SHORT_FREE_TEXT;
        $question->question_theme_name = $themeName;

        $fetcher = new QuestionAttributeFetcher();
        $fetcher->setQuestion($question);

        return $fetcher->fetch();
    }

    /**
     * The short text question type itself still offers the settings: this makes sure
     * the list of removed attributes names existing settings.
     *
     * @return void
     */
    public function testShortTextKeepsItsSettings(): void
    {
        $attributes = $this->fetchAttributes('shortfreetext');

        foreach (self::REMOVED_ATTRIBUTES as $name) {
            $this->assertArrayHasKey($name, $attributes, $name . ' is not a short text setting');
        }
    }

    /**
     * The classic editor and the survey runtime don't get the removed settings.
     *
     * @return void
     */
    public function testBrowserDetectionRemovesUselessShortTextSettings(): void
    {
        $attributes = $this->fetchAttributes('browserdetect');

        foreach (self::REMOVED_ATTRIBUTES as $name) {
            $this->assertArrayNotHasKey($name, $attributes, $name . ' must not be offered for the browser detection');
        }
        foreach (self::KEPT_ATTRIBUTES as $name) {
            $this->assertArrayHasKey($name, $attributes, $name . ' must stay available for the browser detection');
        }
    }

    /**
     * The new editor doesn't get the removed settings either, nor the timer switches built on them.
     *
     * @return void
     */
    public function testNewEditorGetsTheSameSettings(): void
    {
        $command = DI::getContainer()->get(QuestionAttributesDetail::class);
        $data = $command->run(new Request([]))->getData();
        $attributes = $data['attributesDetails']['browserdetect']['attributes'];

        foreach (self::REMOVED_ATTRIBUTES as $name) {
            $this->assertArrayNotHasKey($name, $attributes, $name . ' must not be offered for the browser detection');
        }
        foreach (self::KEPT_ATTRIBUTES as $name) {
            $this->assertArrayHasKey($name, $attributes, $name . ' must stay available for the browser detection');
        }

        $timerAttributes = array_filter($attributes, function ($attribute) {
            return ($attribute['tab'] ?? '') === 'Timer';
        });
        $this->assertSame([], array_keys($timerAttributes), 'No timer setting is left');

        $shortTextAttributes = $data['attributesDetails']['shortfreetext']['attributes'];
        $this->assertArrayHasKey('time_limit', $shortTextAttributes);
        $this->assertArrayHasKey('prefix', $shortTextAttributes);
    }
}
