<?php

namespace ls\tests;

/**
 * The quota screens must encode question and answer codes, since a survey archive import keeps them unfiltered.
 */
class QuotaViewsQuestionCodeTest extends TestBaseClass
{
    private const CODE = '<b>"1"&</b>';

    /** @var \QuotasController */
    private $controller;

    /** @var mixed */
    private $originalController;

    /** @var mixed */
    private $originalLoginId;

    /**
     * Import a survey with quotas.
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::importSurvey(self::$surveysFolder . '/limesurvey_survey_376789_quotas.lss');
    }

    /**
     * Log in as superadmin and prepare the quota controller.
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        \Yii::import('application.controllers.QuotasController');
        $this->originalLoginId = \Yii::app()->session['loginID'] ?? null;
        $this->originalController = \Yii::app()->getController();
        \Yii::app()->session['loginID'] = 1;
        $this->controller = new \QuotasController('quotas');
        \Yii::app()->setController($this->controller);
    }

    /**
     * Restore the session and the controller.
     * @return void
     */
    protected function tearDown(): void
    {
        \Yii::app()->session['loginID'] = $this->originalLoginId;
        \Yii::app()->setController($this->originalController);
        parent::tearDown();
    }

    /**
     * The quota rules table encodes the question code and the answer code.
     * @return void
     */
    public function testQuotaRuleRowIsEncoded()
    {
        $member = \QuotaMember::model()->findByAttributes(['sid' => self::$surveyId]);
        $member->question->title = self::CODE;
        $member->code = self::CODE;

        $html = $this->controller->renderPartial('viewquotas_quota_members_item', [
            'oQuotaMember' => $member,
            'data' => ['valid' => true, 'answer_title' => 'Answer', 'oQuotaMember' => $member],
            'sBaseLang' => self::$testSurvey->language,
        ], true);

        $this->assertStringNotContainsString(self::CODE, $html);
        $this->assertSame(2, substr_count($html, \CHtml::encode(self::CODE)));
    }

    /**
     * The question select of "Add answer" encodes the question code.
     * @return void
     */
    public function testQuestionSelectIsEncoded()
    {
        $quota = \Quota::model()->findByAttributes(['sid' => self::$surveyId]);
        $member = \QuotaMember::model()->findByAttributes(['sid' => self::$surveyId]);
        $originalTitle = $member->question->title;
        \Question::model()->updateByPk($member->qid, ['title' => self::CODE]);
        try {
            $html = $this->controller->renderPartial('newanswer_view', [
                'oQuota' => $quota,
                'surveyid' => self::$surveyId,
                'sBaseLang' => self::$testSurvey->language,
            ], true);
        } finally {
            \Question::model()->updateByPk($member->qid, ['title' => $originalTitle]);
        }

        $this->assertStringNotContainsString(self::CODE, $html);
        $this->assertStringContainsString(\CHtml::encode(self::CODE), $html);
    }

    /**
     * The answer select of "Add answer" encodes the answer code.
     * @return void
     */
    public function testAnswerSelectIsEncoded()
    {
        $quota = \Quota::model()->findByAttributes(['sid' => self::$surveyId]);
        $member = \QuotaMember::model()->findByAttributes(['sid' => self::$surveyId]);
        $originalPost = $_POST;
        $_POST['quota_id'] = $quota->id;
        try {
            $html = $this->controller->renderPartial('newanswertwo_view', [
                'oQuota' => $quota,
                'oQuestion' => $member->question,
                'isAllAnswersSelected' => false,
                'question_answers' => [self::CODE => ['Display' => 'Answer']],
            ], true);
        } finally {
            $_POST = $originalPost;
        }

        $this->assertStringContainsString('<option value="' . \CHtml::encode(self::CODE) . '">Answer</option>', $html);
    }

    /**
     * The breadcrumb of the "Add answer" page encodes the question code.
     * @return void
     */
    public function testBreadcrumbIsEncoded()
    {
        $member = \QuotaMember::model()->findByAttributes(['sid' => self::$surveyId]);
        $member->question->title = self::CODE;

        $html = $this->controller->widget('ext.BreadcrumbWidget.BreadcrumbWidget', [
            'breadCrumbConfigArray' => [
                'oSurvey' => self::$testSurvey,
                'oQuestion' => $member->question,
                'oQuestionGroup' => null,
                'sSubaction' => null,
                'mode' => 'short',
                'token' => null,
                'active' => null,
                'module_subaction' => null,
                'module_subaction_url' => null,
                'module_current_action' => null,
            ],
        ], true);

        $this->assertStringNotContainsString(self::CODE, $html);
        $this->assertStringContainsString(\CHtml::encode(self::CODE) . ' - ', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);
        $this->assertStringNotContainsString('&amp;lt;', $html);
    }
}
