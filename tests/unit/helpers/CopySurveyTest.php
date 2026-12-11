<?php

namespace ls\tests\unit\helpers;

use Condition;
use LimeSurvey\Models\Services\CopySurveyOptions;
use ls\tests\TestBaseClass;
use Answer;
use AnswerL10n;
use PluginSetting;
use Question;
use QuestionAttribute;
use QuestionL10n;
use Survey;
use SurveyLanguageSetting;
use SurveyURLParameter;
use TemplateConfiguration;

class CopySurveyTest extends TestBaseClass
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        $surveyFile = self::$surveysFolder . '/limesurvey_survey_373616_copySurvey.lss';
        self::importSurvey($surveyFile);
    }

    /**
     * Test the copy survey functionality.
     *
     * @return void
     * @throws \Exception
     */
    public function testCopySurvey()
    {
        $survey = Survey::model()->findByPk(self::$testSurvey->sid);
        $result = $this->copySurvey($survey);

        $this->assertEquals($result->getErrors(), []);

        $copiedSurvey = $result->getCopiedSurvey();
        $this->assertNotNull($copiedSurvey);
        $this->assertTrue($copiedSurvey->delete(), 'Copied survey should be removable during test cleanup.');
    }

    /**
     * Test that survey-scoped plugin settings are copied with the survey.
     *
     * @return void
     * @throws \Exception
     */
    public function testCopySurveyCopiesSurveyPluginSettings()
    {
        $survey = Survey::model()->findByPk(self::$testSurvey->sid);
        $plugin = self::installAndActivatePlugin('expressionFixedDbVar');
        $sourceSettings = [
            'SEED' => '0',
            'STARTDATE' => '1',
        ];

        $this->assertNotNull($plugin, 'Expected core plugin expressionFixedDbVar to exist for plugin setting copy test.');

        foreach ($sourceSettings as $key => $value) {
            $pluginSetting = new PluginSetting();
            $pluginSetting->plugin_id = $plugin->id;
            $pluginSetting->model = 'Survey';
            $pluginSetting->model_id = $survey->sid;
            $pluginSetting->key = $key;
            $pluginSetting->value = json_encode($value);

            $this->assertTrue($pluginSetting->save(), json_encode($pluginSetting->errors));

            $savedSourceSetting = PluginSetting::model()->findByAttributes([
                'plugin_id' => $plugin->id,
                'model' => 'Survey',
                'model_id' => $survey->sid,
                'key' => $key,
            ]);

            $this->assertNotNull($savedSourceSetting, "Expected source plugin setting '{$key}' to be saved.");
            $this->assertSame(json_encode($value), $savedSourceSetting->value);
        }

        $copiedSurvey = null;
        try {
            $result = $this->copySurvey($survey);

            $this->assertEquals($result->getErrors(), []);

            $copiedSurvey = $result->getCopiedSurvey();
            $this->assertNotNull($copiedSurvey);

            foreach ($sourceSettings as $key => $value) {
                $copiedPluginSetting = PluginSetting::model()->findByAttributes([
                    'plugin_id' => $plugin->id,
                    'model' => 'Survey',
                    'model_id' => $copiedSurvey->sid,
                    'key' => $key,
                ]);

                $this->assertNotNull($copiedPluginSetting, "Survey-scoped plugin setting '{$key}' should be copied with the survey.");
                $this->assertSame(json_encode($value), $copiedPluginSetting->value);
            }
        } finally {
            PluginSetting::model()->deleteAllByAttributes([
                'plugin_id' => $plugin->id,
                'model' => 'Survey',
                'model_id' => $survey->sid,
            ]);

            if ($copiedSurvey instanceof Survey) {
                $copiedSurvey->delete();
            }

            self::deActivatePlugin('expressionFixedDbVar');
        }
    }

    /**
     * Test that survey-specific theme options are copied with the survey.
     *
     * @return void
     * @throws \Exception
     */
    public function testCopySurveyCopiesSurveyThemeOptions()
    {
        $survey = Survey::model()->findByPk(self::$testSurvey->sid);
        $sourceConfiguration = TemplateConfiguration::model()->findByAttributes([
            'sid' => $survey->sid,
            'template_name' => 'vanilla',
        ]);
        $this->assertNotNull($sourceConfiguration, 'Expected the imported test survey to have a vanilla theme configuration.');

        $originalOptions = $sourceConfiguration->options;
        $customOptions = json_encode(['container' => 'off', 'ajaxmode' => 'off']);
        $sourceConfiguration->options = $customOptions;
        $this->assertTrue($sourceConfiguration->save(), json_encode($sourceConfiguration->errors));

        $copiedSurvey = null;
        try {
            $result = $this->copySurvey($survey);

            $this->assertEquals($result->getErrors(), []);

            $copiedSurvey = $result->getCopiedSurvey();
            $this->assertNotNull($copiedSurvey);

            $copiedConfiguration = TemplateConfiguration::model()->findByAttributes([
                'sid' => $copiedSurvey->sid,
                'template_name' => 'vanilla',
            ]);
            $this->assertNotNull($copiedConfiguration, 'Survey theme configuration should be copied with the survey.');
            $this->assertSame($customOptions, $copiedConfiguration->options);
            $this->assertSame('inherit', $copiedConfiguration->files_css);
        } finally {
            $sourceConfiguration->options = $originalOptions;
            $sourceConfiguration->save();

            if ($copiedSurvey instanceof Survey) {
                $copiedSurvey->delete();
            }
        }
    }

    /**
     * Test that multilingual (i18n) question attributes (e.g. 'printable_help', which has one
     * row per survey language) are all copied, not just one language.
     *
     * Regression test: QuestionAttribute's defaultScope indexes findAll results by the
     * 'attribute' column, so fetching a question's attributes without resetScope() collapses
     * rows sharing the same attribute name (i.e. the per-language rows of an i18n attribute)
     * down to a single entry, silently dropping the other languages during copy.
     *
     * @return void
     * @throws \Exception
     */
    public function testCopySurveyCopiesMultilingualQuestionAttributes()
    {
        $survey = Survey::model()->findByPk(self::$testSurvey->sid);
        $sourceQuestion = Question::model()->findByAttributes(['sid' => $survey->sid, 'title' => 'G01Q03']);
        $this->assertNotNull($sourceQuestion, 'Expected source question G01Q03 to exist.');

        // 'printable_help' is an i18n attribute: fixture already has one row per language for this question.
        $languageValues = ['de' => 'Hilfetext DE', 'en' => 'Help text EN'];
        foreach ($languageValues as $language => $value) {
            QuestionAttribute::model()->setQuestionAttributeWithLanguage($sourceQuestion->qid, 'printable_help', $value, $language);
        }

        $copiedSurvey = null;
        try {
            $result = $this->copySurvey($survey);
            $this->assertEquals($result->getErrors(), []);

            $copiedSurvey = $result->getCopiedSurvey();
            $this->assertNotNull($copiedSurvey);

            $copiedQuestion = Question::model()->findByAttributes(['sid' => $copiedSurvey->sid, 'title' => 'G01Q03']);
            $this->assertNotNull($copiedQuestion, 'Expected copied question G01Q03 to exist.');

            foreach ($languageValues as $language => $expectedValue) {
                $copiedAttribute = QuestionAttribute::model()->findByAttributes([
                    'qid' => $copiedQuestion->qid,
                    'attribute' => 'printable_help',
                    'language' => $language,
                ]);
                $this->assertNotNull($copiedAttribute, "Expected copied question attribute 'printable_help' for language '{$language}' to exist.");
                $this->assertSame($expectedValue, $copiedAttribute->value);
            }
        } finally {
            if ($copiedSurvey instanceof Survey) {
                $copiedSurvey->delete();
            }
            foreach ($languageValues as $language => $value) {
                QuestionAttribute::model()->setQuestionAttributeWithLanguage($sourceQuestion->qid, 'printable_help', '', $language);
            }
        }
    }

    /**
     * Test that links to the survey upload folder are adjusted to the new survey id
     * in answer options, subquestion help texts and the survey end text.
     *
     * Regression test for issue #18701.
     *
     * @return void
     * @throws \Exception
     */
    public function testCopySurveyTranslatesResourceLinks()
    {
        $survey = Survey::model()->findByPk(self::$testSurvey->sid);
        $link = static function ($surveyId) {
            return '<img src="/upload/surveys/' . $surveyId . '/images/test.png" />';
        };

        $answerL10n = AnswerL10n::model()->find(
            'aid IN (SELECT aid FROM {{answers}} a JOIN {{questions}} q ON q.qid = a.qid WHERE q.sid = :sid)',
            [':sid' => $survey->sid]
        );
        $this->assertNotNull($answerL10n, 'Expected the test survey to contain an answer option.');
        $subquestion = Question::model()->find('sid = :sid AND parent_qid > 0', [':sid' => $survey->sid]);
        $this->assertNotNull($subquestion, 'Expected the test survey to contain a subquestion.');
        $subquestionL10n = QuestionL10n::model()->findByAttributes(['qid' => $subquestion->qid]);
        $languageSetting = SurveyLanguageSetting::model()->findByAttributes(['surveyls_survey_id' => $survey->sid]);

        $originalValues = [$answerL10n->answer, $subquestionL10n->help, $languageSetting->surveyls_endtext];
        $copiedSurvey = null;
        try {
            $answerL10n->answer = $link($survey->sid);
            $this->assertTrue($answerL10n->save());
            $subquestionL10n->help = $link($survey->sid);
            $this->assertTrue($subquestionL10n->save());
            $languageSetting->surveyls_endtext = $link($survey->sid);
            $this->assertTrue($languageSetting->save());

            $result = $this->copySurvey($survey);
            $this->assertEquals($result->getErrors(), []);
            $copiedSurvey = $result->getCopiedSurvey();
            $this->assertNotNull($copiedSurvey);

            $copiedAnswerL10n = AnswerL10n::model()->find(
                'language = :language AND aid IN (SELECT aid FROM {{answers}} a JOIN {{questions}} q ON q.qid = a.qid WHERE q.sid = :sid AND a.code = :code)',
                [':sid' => $copiedSurvey->sid, ':code' => Answer::model()->findByPk($answerL10n->aid)->code, ':language' => $answerL10n->language]
            );
            $this->assertNotNull($copiedAnswerL10n);
            $this->assertStringContainsString('/upload/surveys/' . $copiedSurvey->sid . '/', $copiedAnswerL10n->answer);

            $copiedSubquestion = Question::model()->findByAttributes(['sid' => $copiedSurvey->sid, 'title' => $subquestion->title]);
            $copiedSubquestionL10n = QuestionL10n::model()->findByAttributes([
                'qid' => $copiedSubquestion->qid,
                'language' => $subquestionL10n->language,
            ]);
            $this->assertStringContainsString('/upload/surveys/' . $copiedSurvey->sid . '/', $copiedSubquestionL10n->help);

            $copiedLanguageSetting = SurveyLanguageSetting::model()->findByPk([
                'surveyls_survey_id' => $copiedSurvey->sid,
                'surveyls_language' => $languageSetting->surveyls_language,
            ]);
            $this->assertStringContainsString('/upload/surveys/' . $copiedSurvey->sid . '/', $copiedLanguageSetting->surveyls_endtext);
        } finally {
            if ($copiedSurvey instanceof Survey) {
                $copiedSurvey->delete();
            }
            [$answerL10n->answer, $subquestionL10n->help, $languageSetting->surveyls_endtext] = $originalValues;
            $answerL10n->save();
            $subquestionL10n->save();
            $languageSetting->save();
        }
    }

    /**
     * Test that survey URL parameters are copied and their target question/subquestion ids remapped.
     *
     * @return void
     * @throws \Exception
     */
    public function testCopySurveyCopiesUrlParameters()
    {
        $survey = Survey::model()->findByPk(self::$testSurvey->sid);
        $subquestion = Question::model()->find(
            'sid = :sid AND parent_qid > 0',
            [':sid' => $survey->sid]
        );
        $this->assertNotNull($subquestion, 'Expected the test survey to contain a subquestion.');
        $parentQuestion = Question::model()->findByPk($subquestion->parent_qid);

        $this->createUrlParameter($survey->sid, 'withoutTarget');
        $this->createUrlParameter($survey->sid, 'withSubquestion', $parentQuestion->qid, $subquestion->qid);

        $copiedSurvey = null;
        try {
            $result = $this->copySurvey($survey);
            $this->assertEquals($result->getErrors(), []);

            $copiedSurvey = $result->getCopiedSurvey();
            $this->assertNotNull($copiedSurvey);
            $this->assertSame(2, $result->getCntUrlParameters());

            $withoutTarget = SurveyURLParameter::model()->findByAttributes([
                'sid' => $copiedSurvey->sid,
                'parameter' => 'withoutTarget',
            ]);
            $this->assertNotNull($withoutTarget, 'Expected URL parameter without target to be copied.');
            $this->assertEmpty($withoutTarget->targetqid);
            $this->assertEmpty($withoutTarget->targetsqid);

            $withSubquestion = SurveyURLParameter::model()->findByAttributes([
                'sid' => $copiedSurvey->sid,
                'parameter' => 'withSubquestion',
            ]);
            $this->assertNotNull($withSubquestion, 'Expected URL parameter with target to be copied.');

            $copiedParentQuestion = Question::model()->findByAttributes([
                'sid' => $copiedSurvey->sid,
                'title' => $parentQuestion->title,
                'parent_qid' => 0,
            ]);
            $copiedSubquestion = Question::model()->findByAttributes([
                'sid' => $copiedSurvey->sid,
                'title' => $subquestion->title,
                'parent_qid' => $copiedParentQuestion->qid,
            ]);
            $this->assertEquals($copiedParentQuestion->qid, $withSubquestion->targetqid);
            $this->assertEquals($copiedSubquestion->qid, $withSubquestion->targetsqid);
        } finally {
            SurveyURLParameter::model()->deleteAllByAttributes(['sid' => $survey->sid]);
            if ($copiedSurvey instanceof Survey) {
                $copiedSurvey->delete();
            }
        }
    }

    /**
     * @param int $surveyId
     * @param string $parameterName
     * @param int|null $targetQid
     * @param int|null $targetSqid
     * @return void
     */
    private function createUrlParameter($surveyId, $parameterName, $targetQid = null, $targetSqid = null)
    {
        $urlParameter = new SurveyURLParameter();
        $urlParameter->sid = $surveyId;
        $urlParameter->parameter = $parameterName;
        $urlParameter->targetqid = $targetQid;
        $urlParameter->targetsqid = $targetSqid;
        $this->assertTrue($urlParameter->save(), json_encode($urlParameter->getErrors()));
    }

    /**
     * Copy the imported test survey using the default copy options.
     *
     * @param Survey $survey
     * @return \LimeSurvey\Models\Services\CopySurveyResult
     * @throws \Exception
     */
    /**
     * Regression test for #20420: copying a survey whose survey group the current
     * user is not allowed to use must not fail, but place the copy in the default group.
     *
     * @return void
     * @throws \Exception
     */
    public function testCopySurveyFallsBackToDefaultGroupWhenSourceGroupIsNotUsable()
    {
        $survey = Survey::model()->findByPk(self::$testSurvey->sid);
        $originalAttributes = $survey->getAttributes(['gsid', 'anonymized', 'adminemail']);

        $restrictedGroup = new \SurveysGroups();
        $restrictedGroup->name = 'copytest' . bin2hex(random_bytes(4));
        $restrictedGroup->title = 'Restricted copy test group';
        $restrictedGroup->alwaysavailable = 0;
        $restrictedGroup->sortorder = $restrictedGroup->getNextOrderPosition();
        $restrictedGroup->owner_id = 1;
        $restrictedGroup->created_by = 1;
        $this->assertTrue($restrictedGroup->save(), json_encode($restrictedGroup->getErrors()));
        $restrictedGroupSettings = new \SurveysGroupsettings();
        $restrictedGroupSettings->setToInherit();
        $restrictedGroupSettings->gsid = $restrictedGroup->gsid;
        $restrictedGroupSettings->anonymized = 'Y';
        $restrictedGroupSettings->adminemail = 'restricted-group@example.org';
        $this->assertTrue($restrictedGroupSettings->save(), json_encode($restrictedGroupSettings->getErrors()));

        // Source survey inherits these settings from its (restricted) survey group
        $survey->gsid = $restrictedGroup->gsid;
        $survey->anonymized = 'I';
        $survey->adminemail = 'inherit';
        $this->assertTrue($survey->save(false));
        $survey = Survey::model()->findByPk($survey->sid);

        $userName = \Yii::app()->securityManager->generateRandomString(8);
        $user = self::createUserWithPermissions(
            [
                'full_name'  => $userName,
                'users_name' => $userName,
                'email'      => $userName . '@example.org',
                'password'   => 'testpassword123',
            ],
            [
                'surveys' => ['create' => 'on', 'read' => 'on', 'export' => 'on'],
            ]
        );

        $copiedSurvey = null;
        try {
            \Yii::app()->session['loginID'] = $user->uid;
            $result = $this->copySurvey($survey);
            \Yii::app()->session['loginID'] = 1;

            $copiedSurvey = $result->getCopiedSurvey();
            $this->assertNotNull($copiedSurvey, 'Copy should succeed even if the source survey group is not usable.');
            $this->assertEquals(1, $copiedSurvey->gsid, 'Copy should be placed in the default survey group.');
            $this->assertNotEmpty($result->getWarnings(), 'A warning about the changed survey group is expected.');
            $this->assertSame('Y', $copiedSurvey->anonymized, 'Inherited settings must be kept on the copy.');
            $this->assertSame('restricted-group@example.org', $copiedSurvey->adminemail, 'Inherited settings must be kept on the copy.');
        } finally {
            \Yii::app()->session['loginID'] = 1;
            if ($copiedSurvey instanceof Survey) {
                $copiedSurvey->delete();
            }
            $survey->setAttributes($originalAttributes, false);
            $survey->save(false);
            $restrictedGroupSettings->delete();
            $restrictedGroup->delete();
            \Permission::model()->deleteAllByAttributes(['uid' => $user->uid]);
            \User::model()->deleteByPk($user->uid);
        }
    }

    /**
     * Test that the conditions of a copied survey stay in their scenarios.
     *
     * Regression test for #20951: all copied conditions were put into scenario 1, so conditions that
     * were combined with "or" (different scenarios) became combined with "and" (same scenario).
     *
     * @return void
     * @throws \Exception
     */
    public function testCopySurveyKeepsConditionScenarios()
    {
        $survey = Survey::model()->findByPk(self::$testSurvey->sid);
        $question = $this->getQuestion($survey->sid, 'G01Q03');
        $genderQuestion = $this->getQuestion($survey->sid, 'Q00');
        $listQuestion = $this->getQuestion($survey->sid, 'G01Q02');

        $conditionIds = [
            $this->createCondition($question->qid, $genderQuestion->qid, 'Q' . $genderQuestion->qid, 'F', 2),
            $this->createCondition($question->qid, $listQuestion->qid, 'Q' . $listQuestion->qid, 'A1', 2),
            $this->createCondition($question->qid, $genderQuestion->qid, 'Q' . $genderQuestion->qid, 'M', 5),
        ];

        $copiedSurvey = null;
        try {
            $result = $this->copySurvey($survey);
            $this->assertEquals($result->getErrors(), []);

            $copiedSurvey = $result->getCopiedSurvey();
            $this->assertNotNull($copiedSurvey);

            $copiedQuestion = $this->getQuestion($copiedSurvey->sid, 'G01Q03');
            $copiedGenderQuestion = $this->getQuestion($copiedSurvey->sid, 'Q00');
            $copiedListQuestion = $this->getQuestion($copiedSurvey->sid, 'G01Q02');

            $this->assertSame(
                [
                    ['cqid' => (int) $copiedGenderQuestion->qid, 'cfieldname' => 'Q' . $copiedGenderQuestion->qid, 'value' => 'F', 'scenario' => 2],
                    ['cqid' => (int) $copiedListQuestion->qid, 'cfieldname' => 'Q' . $copiedListQuestion->qid, 'value' => 'A1', 'scenario' => 2],
                    ['cqid' => (int) $copiedGenderQuestion->qid, 'cfieldname' => 'Q' . $copiedGenderQuestion->qid, 'value' => 'M', 'scenario' => 5],
                ],
                $this->getConditions($copiedQuestion->qid)
            );
        } finally {
            if ($copiedSurvey instanceof Survey) {
                $copiedSurvey->delete();
            }
            Condition::model()->deleteByPk($conditionIds);
        }
    }

    /**
     * Test that conditions on participant attributes are copied unchanged.
     *
     * These conditions have no source question (cqid 0) and their field name ("{TOKEN:ATTRIBUTE_1}")
     * holds no survey, group or question ID, so there is nothing to map.
     *
     * @return void
     * @throws \Exception
     */
    public function testCopySurveyKeepsParticipantAttributeConditions()
    {
        $survey = Survey::model()->findByPk(self::$testSurvey->sid);
        $question = $this->getQuestion($survey->sid, 'G01Q03');

        $conditionIds = [
            $this->createCondition($question->qid, 0, '{TOKEN:ATTRIBUTE_1}', 'abc', 1),
            $this->createCondition($question->qid, 0, '{TOKEN:FIRSTNAME}', 'def', 3),
        ];

        $copiedSurvey = null;
        try {
            $result = $this->copySurvey($survey);
            $this->assertEquals($result->getErrors(), []);

            $copiedSurvey = $result->getCopiedSurvey();
            $this->assertNotNull($copiedSurvey);

            $copiedQuestion = $this->getQuestion($copiedSurvey->sid, 'G01Q03');
            $this->assertSame(
                [
                    ['cqid' => 0, 'cfieldname' => '{TOKEN:ATTRIBUTE_1}', 'value' => 'abc', 'scenario' => 1],
                    ['cqid' => 0, 'cfieldname' => '{TOKEN:FIRSTNAME}', 'value' => 'def', 'scenario' => 3],
                ],
                $this->getConditions($copiedQuestion->qid)
            );
        } finally {
            if ($copiedSurvey instanceof Survey) {
                $copiedSurvey->delete();
            }
            Condition::model()->deleteByPk($conditionIds);
        }
    }

    /**
     * Test that a condition on a subquestion points to the copy of that subquestion, also when
     * other questions of the survey have a subquestion with the same code, and that the scale of a
     * dual scale array ("#1") is kept.
     *
     * @return void
     * @throws \Exception
     */
    public function testCopySurveyMapsConditionToSubquestionOfTheSameQuestion()
    {
        $survey = Survey::model()->findByPk(self::$testSurvey->sid);
        $question = $this->getQuestion($survey->sid, 'G01Q02');
        $groupId = (int) $question->gid;

        // G01Q03 of the fixture already has a subquestion "SQ001"
        $multipleChoice = $this->createQuestion($survey->sid, $groupId, 'G01Q04', 'M', 0);
        $multipleChoiceSubquestion = $this->createQuestion($survey->sid, $groupId, 'SQ001', 'T', (int) $multipleChoice->qid);
        $dualScale = $this->createQuestion($survey->sid, $groupId, 'G01Q05', '1', 0);
        $dualScaleSubquestion = $this->createQuestion($survey->sid, $groupId, 'SQ001', 'T', (int) $dualScale->qid);
        $conditionIds = [
            $this->createCondition(
                $question->qid,
                $multipleChoice->qid,
                '+Q' . $multipleChoice->qid . '_S' . $multipleChoiceSubquestion->qid,
                'Y',
                1
            ),
            $this->createCondition(
                $question->qid,
                $dualScale->qid,
                'Q' . $dualScale->qid . '_S' . $dualScaleSubquestion->qid . '#1',
                'A1',
                1
            ),
        ];

        $copiedSurvey = null;
        try {
            $result = $this->copySurvey($survey);
            $this->assertEquals($result->getErrors(), []);

            $copiedSurvey = $result->getCopiedSurvey();
            $this->assertNotNull($copiedSurvey);

            $copiedQuestion = $this->getQuestion($copiedSurvey->sid, 'G01Q02');
            $copiedMultipleChoice = $this->getQuestion($copiedSurvey->sid, 'G01Q04');
            $copiedDualScale = $this->getQuestion($copiedSurvey->sid, 'G01Q05');
            $copiedSubquestionIds = [];
            foreach ([$copiedMultipleChoice, $copiedDualScale] as $copiedParent) {
                $copiedSubquestion = Question::model()->findByAttributes([
                    'sid' => $copiedSurvey->sid,
                    'parent_qid' => $copiedParent->qid,
                    'title' => 'SQ001',
                ]);
                $this->assertNotNull($copiedSubquestion, 'Expected subquestion SQ001 of ' . $copiedParent->title . ' to be copied.');
                $copiedSubquestionIds[$copiedParent->title] = $copiedSubquestion->qid;
            }

            $copiedConditions = array_values(array_filter(
                $this->getConditions($copiedQuestion->qid),
                function ($condition) use ($copiedMultipleChoice, $copiedDualScale) {
                    return in_array($condition['cqid'], [(int) $copiedMultipleChoice->qid, (int) $copiedDualScale->qid], true);
                }
            ));
            $this->assertSame(
                [
                    [
                        'cqid' => (int) $copiedMultipleChoice->qid,
                        'cfieldname' => '+Q' . $copiedMultipleChoice->qid . '_S' . $copiedSubquestionIds['G01Q04'],
                        'value' => 'Y',
                        'scenario' => 1,
                    ],
                    [
                        'cqid' => (int) $copiedDualScale->qid,
                        'cfieldname' => 'Q' . $copiedDualScale->qid . '_S' . $copiedSubquestionIds['G01Q05'] . '#1',
                        'value' => 'A1',
                        'scenario' => 1,
                    ],
                ],
                $copiedConditions
            );
        } finally {
            if ($copiedSurvey instanceof Survey) {
                $copiedSurvey->delete();
            }
            Condition::model()->deleteByPk($conditionIds);
            Question::model()->deleteByPk([
                $multipleChoiceSubquestion->qid,
                $multipleChoice->qid,
                $dualScaleSubquestion->qid,
                $dualScale->qid,
            ]);
        }
    }

    /**
     * Test that a condition comparing with the answer of another question ("@Q123@" as value)
     * compares with the copy of that question.
     *
     * @return void
     * @throws \Exception
     */
    public function testCopySurveyMapsQuestionInConditionValue()
    {
        $survey = Survey::model()->findByPk(self::$testSurvey->sid);
        $question = $this->getQuestion($survey->sid, 'G01Q03');
        $genderQuestion = $this->getQuestion($survey->sid, 'Q00');
        $listQuestion = $this->getQuestion($survey->sid, 'G01Q02');

        $conditionIds = [
            $this->createCondition($question->qid, $genderQuestion->qid, 'Q' . $genderQuestion->qid, '@Q' . $listQuestion->qid . '@', 1),
        ];

        $copiedSurvey = null;
        try {
            $result = $this->copySurvey($survey);
            $this->assertEquals($result->getErrors(), []);

            $copiedSurvey = $result->getCopiedSurvey();
            $this->assertNotNull($copiedSurvey);

            $copiedQuestion = $this->getQuestion($copiedSurvey->sid, 'G01Q03');
            $copiedGenderQuestion = $this->getQuestion($copiedSurvey->sid, 'Q00');
            $copiedListQuestion = $this->getQuestion($copiedSurvey->sid, 'G01Q02');

            $this->assertSame(
                [[
                    'cqid' => (int) $copiedGenderQuestion->qid,
                    'cfieldname' => 'Q' . $copiedGenderQuestion->qid,
                    'value' => '@Q' . $copiedListQuestion->qid . '@',
                    'scenario' => 1,
                ]],
                $this->getConditions($copiedQuestion->qid)
            );
        } finally {
            if ($copiedSurvey instanceof Survey) {
                $copiedSurvey->delete();
            }
            Condition::model()->deleteByPk($conditionIds);
        }
    }

    /**
     * Returns the main question of a survey by its code.
     *
     * @param int $surveyId The survey ID
     * @param string $title The question code
     * @return Question
     */
    private function getQuestion($surveyId, $title)
    {
        $question = Question::model()->findByAttributes(['sid' => $surveyId, 'title' => $title, 'parent_qid' => 0]);
        $this->assertNotNull($question, "Expected question {$title} to exist in survey {$surveyId}.");

        return $question;
    }

    /**
     * Creates a question or subquestion in the test survey.
     *
     * @param int $surveyId The survey ID
     * @param int $groupId The question group ID
     * @param string $title The question code
     * @param string $type The question type
     * @param int $parentQuestionId The ID of the parent question, 0 for a main question
     * @return Question
     */
    private function createQuestion($surveyId, $groupId, $title, $type, $parentQuestionId)
    {
        $question = new Question();
        $question->sid = $surveyId;
        $question->gid = $groupId;
        $question->parent_qid = $parentQuestionId;
        $question->title = $title;
        $question->type = $type;
        $question->question_order = 10;
        $this->assertTrue($question->save(), 'Expected question ' . $title . ' to be saved: ' . json_encode($question->getErrors()));

        return $question;
    }

    /**
     * Creates a condition.
     *
     * @param int $questionId The ID of the question the condition belongs to
     * @param int $sourceQuestionId The ID of the question the condition is based on, 0 for a participant attribute
     * @param string $fieldName The field the condition is based on
     * @param string $value The value to compare with
     * @param int $scenario The scenario number
     * @return int The ID of the new condition
     */
    private function createCondition($questionId, $sourceQuestionId, $fieldName, $value, $scenario)
    {
        $condition = new Condition();
        $condition->qid = $questionId;
        $condition->cqid = $sourceQuestionId;
        $condition->cfieldname = $fieldName;
        $condition->method = '==';
        $condition->value = $value;
        $condition->scenario = $scenario;
        $this->assertTrue($condition->save(), 'Expected the condition to be saved: ' . json_encode($condition->getErrors()));

        return (int) $condition->cid;
    }

    /**
     * Returns the conditions of a question in the order they were created.
     *
     * @param int $questionId The question ID
     * @return array<int, array{cqid: int, cfieldname: string, value: string, scenario: int}>
     */
    private function getConditions($questionId)
    {
        $conditions = Condition::model()->findAllByAttributes(['qid' => $questionId], ['order' => 'cid']);

        return array_map(
            function ($condition) {
                return [
                    'cqid' => (int) $condition->cqid,
                    'cfieldname' => (string) $condition->cfieldname,
                    'value' => (string) $condition->value,
                    'scenario' => (int) $condition->scenario,
                ];
            },
            $conditions
        );
    }

    /**
     * Runs the copy survey service with default options.
     *
     * @param Survey $survey The source survey
     * @return \LimeSurvey\Models\Services\CopySurveyResult
     * @throws \Exception
     */
    private function copySurvey(Survey $survey)
    {
        $copySurveyService = new \LimeSurvey\Models\Services\CopySurvey(
            $survey,
            new CopySurveyOptions(),
            null
        );

        return $copySurveyService->copy();
    }
}
