<?php

namespace ls\tests;

/**
 * Short text settings the browser detection question theme does not offer anymore have no effect
 * on a browser detection question, even when values were saved for them before.
 *
 * @see https://bugs.limesurvey.org/view.php?id=18721
 */
class BrowserDetectionRemovedSettingsTest extends TestBaseClass
{
    /** @var \Question The browser detection question */
    private static $question;

    /**
     * Imports a survey and turns its short text question into a browser detection question
     * with saved values for the removed settings.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        $_POST = [];
        $_SESSION = [];

        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_PrefillBeforeSurveyPolicy.lss');

        self::$question = \Question::model()->findByAttributes(
            ['sid' => self::$surveyId, 'parent_qid' => 0, 'type' => \Question::QT_S_SHORT_FREE_TEXT]
        );
        self::$question->question_theme_name = 'browserdetect';
        self::$question->save();

        $qid = self::$question->qid;
        $settings = [
            'add_platform_info' => 'yes',
            'numbers_only' => '1',
            'display_rows' => '3',
            'maximum_chars' => '5',
            'input_size' => '7',
            'text_input_width' => '6',
            'time_limit' => '10',
        ];
        foreach ($settings as $name => $value) {
            \QuestionAttribute::model()->setQuestionAttribute($qid, $name, $value);
        }
        \QuestionAttribute::model()->setQuestionAttributeWithLanguage($qid, 'prefix', 'removedprefix', 'en');
        \QuestionAttribute::model()->setQuestionAttributeWithLanguage($qid, 'suffix', 'removedsuffix', 'en');
        \QuestionAttribute::clearRequestCache();
    }

    /**
     * Resets the request and session data.
     *
     * @return void
     */
    public function tearDown(): void
    {
        $_GET = [];
        $_POST = [];
        $_SESSION = [];
        parent::tearDown();
    }

    /**
     * The saved values of the removed settings are not returned for the question.
     *
     * @return void
     */
    public function testRemovedSettingsAreNotReturned(): void
    {
        $attributes = \QuestionAttribute::model()->getQuestionAttributes(self::$question->qid);

        $this->assertSame('yes', $attributes['add_platform_info']);
        $this->assertArrayHasKey('hidden', $attributes, 'Questions without "hidden" are not shown in the survey');
        foreach (['numbers_only', 'display_rows', 'maximum_chars', 'input_size', 'text_input_width', 'time_limit', 'prefix', 'suffix'] as $name) {
            $this->assertArrayNotHasKey($name, $attributes);
        }
    }

    /**
     * The values passed to the theme view only hold the settings of the theme,
     * the removed settings are not loaded.
     *
     * @return void
     */
    public function testRemovedSettingsAreNotPassedToTheThemeView(): void
    {
        $customAttributes = \QuestionTemplate::getNewInstance(self::$question)->getCustomAttributes();

        $this->assertSame(['add_platform_info' => 'yes'], $customAttributes);
    }

    /**
     * The question is rendered as the read-only input the detection script fills,
     * not as a number-only textarea with prefix, suffix, size limits and timer.
     *
     * @return void
     */
    public function testQuestionIsRenderedWithoutRemovedSettings(): void
    {
        $this->startSurvey();

        $question = self::$question;
        $sgqa = 'Q' . $question->qid;
        $fieldArray = [
            $question->qid, $sgqa, $question->title, $question->title, $question->type, $question->gid, $question->mandatory, 'N'
        ];
        list($html) = $question->getRenderererObject($fieldArray)->render();

        $this->assertStringContainsString('readonly="readonly"', $html);
        $this->assertStringContainsString('id="answer' . $sgqa . '"', $html);
        $this->assertStringNotContainsString('<textarea', $html);
        $this->assertStringNotContainsString('numeric-item', $html);
        $this->assertStringNotContainsString('removedprefix', $html);
        $this->assertStringNotContainsString('removedsuffix', $html);
        $this->assertStringNotContainsString('maxlength', $html);
        $this->assertStringNotContainsString('size=', $html);
        $this->assertStringNotContainsString('col-md-6', $html);
        $this->assertStringNotContainsString('ls-timer', $html);
    }

    /**
     * Starts the survey in group by group mode.
     *
     * @return void
     */
    private function startSurvey(): void
    {
        \Yii::app()->setConfig('surveyID', self::$surveyId);
        \Yii::app()->setController(new DummyController('dummyid'));
        \Yii::app()->loadHelper('qanda');
        // Set by the survey runtime and needed by the renderers
        $GLOBALS['thissurvey'] = getSurveyInfo(self::$surveyId);
        \buildsurveysession(self::$surveyId);
        // The session is reset after each test, the renderers need the survey ID of EM in it
        \LimeExpressionManager::SetSurveyId(self::$surveyId);
        \LimeExpressionManager::StartSurvey(
            self::$surveyId,
            'group',
            self::$testHelper->getSurveyOptions(self::$surveyId),
            false,
            0
        );
        \LimeExpressionManager::NavigateForwards();
    }
}
