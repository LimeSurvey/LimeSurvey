<?php

namespace LimeSurvey\Models\Services;

use App;
use Assessment;
use CDbCriteria;
use Condition;
use DefaultValue;
use DefaultValueL10n;
use LimeSurvey\Datavalueobjects\CopyQuestionValues;
use LimeSurvey\Models\Services\Exception\PersistErrorException;
use PluginSetting;
use Question;
use QuestionGroup;
use QuestionL10n;
use Survey;
use Permission;
use SurveyLanguageSetting;
use SurveysGroupsettings;
use SurveyURLParameter;
use Template;
use TemplateConfiguration;
use Yii;
use Answer;

/**
 * This class is responsible for copying a survey.
 *
 * Class CopySurvey
 * @package LimeSurvey\Models\Services
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 */
class CopySurvey
{
    /** @var ?int */
    private $newSurveyId;

    /** @var CopySurveyOptions */
    private $options;

    /**
     * @var Survey
     */
    private $sourceSurvey;

    /**
     * @param Survey $sourceSurvey
     * @param CopySurveyOptions $options
     * @param int|null $newSurveyId
     */
    public function __construct($sourceSurvey, $options, $newSurveyId = null)
    {
        $this->sourceSurvey = $sourceSurvey;
        $this->options = $options;
        $this->newSurveyId = $newSurveyId;
    }

    /**
     * Copy the survey and return the results.
     *
     * @return CopySurveyResult  Returns results, success and error messages
     * @throws \Exception
     *
     * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
     */
    public function copy()
    {
        $destinationSurvey = new Survey();
        $destinationSurvey->attributes = $this->sourceSurvey->attributes;
        if ($this->newSurveyId !== null) {
            $destinationSurvey->sid = $this->newSurveyId;
        }
        $copySurveyResult = new CopySurveyResult();
        if (Survey::model()->findByPk($destinationSurvey->sid) !== null) {
            $copySurveyResult->setWarnings(gT("The desired survey ID was already in use, therefore a random one was assigned."));
        }
        $destinationSurvey = $this->getValidSurveyId($destinationSurvey);
        $destinationSurvey->active = 'N'; //don't activate the survey !!!
        $destinationSurvey->owner_id = Yii::app()->session['loginID'];
        //reset creation date and last modified date for the copied survey (cache issues...)
        $destinationSurvey->datecreated = date("Y-m-d H:i:s");
        $destinationSurvey->lastmodified = date("Y-m-d H:i:s");
        $destinationSurvey->attributedescriptions = $this->sourceSurvey->attributedescriptions;
        $this->ensureUsableSurveyGroup($copySurveyResult, $destinationSurvey);
        $transaction = App()->db->beginTransaction();

        try {
            if (!$destinationSurvey->save()) {
                throw new \Exception(
                    gT("Failed to copy survey") . ': ' . implode(' ', array_merge(...array_values($destinationSurvey->getErrors())))
                );
            }

            $this->copySurveyThemeConfigurations($destinationSurvey);
            //this call is necessary to prevent errors when copying the survey with the configured template
            Template::model()->getTemplateConfiguration(null, $destinationSurvey->sid)->getApiVersion();
            $this->copySurveyPluginSettings($destinationSurvey);

            $transaction->commit();
        } catch (\Throwable $exception) {
            if ($transaction->getActive()) {
                $transaction->rollBack();
            }

            throw $exception;
        }

        $copySurveyResult->setCopiedSurvey($destinationSurvey);

        $this->copySurveyLanguages($copySurveyResult, $destinationSurvey);
        $newTitle = $this->options->getNewTitle();
        if ($newTitle !== null && $newTitle !== '') {
            $destinationSurvey->currentLanguageSettings->surveyls_title = $newTitle;
        } else {
            $destinationSurvey->currentLanguageSettings->surveyls_title = sprintf(gT('%s - Copy', 'unescaped', $this->sourceSurvey->language), $this->sourceSurvey->currentLanguageSettings->surveyls_title);
        }
        $destinationSurvey->currentLanguageSettings->save();
        $mappingGroupIdsAndQuestionIds = $this->copyGroupsAndQuestions($copySurveyResult, $destinationSurvey);
        $this->copySurveyAssessments($copySurveyResult, $destinationSurvey, $mappingGroupIdsAndQuestionIds['questionGroupIds']);
        if ($this->options->isUrlParameters()) {
            $this->copySurveyUrlParameters(
                $copySurveyResult,
                $destinationSurvey,
                $mappingGroupIdsAndQuestionIds['questionIds'],
                $mappingGroupIdsAndQuestionIds['subquestionIds']
            );
        }

        if ($this->options->isQuotas()) {
            $copySurveyQuotas = new CopySurveyQuotas($this->sourceSurvey, $destinationSurvey);
            $copySurveyResult->setCntQuotas($copySurveyQuotas->copyQuotas(
                $mappingGroupIdsAndQuestionIds['questionIds'],
                $this->options->isResourcesAndLinks()
            ));
        }

        if ($this->options->isConditions()) {
            $hasQuestionMap = !empty($mappingGroupIdsAndQuestionIds['questionIds']) && is_array($mappingGroupIdsAndQuestionIds['questionIds']);
            $hasGroupMap = !empty($mappingGroupIdsAndQuestionIds['questionGroupIds']) && is_array($mappingGroupIdsAndQuestionIds['questionGroupIds']);
            if ($hasQuestionMap && $hasGroupMap) {
                $this->copyConditions(
                    $mappingGroupIdsAndQuestionIds['questionIds'],
                    $mappingGroupIdsAndQuestionIds['questionGroupIds'],
                    $destinationSurvey->sid,
                    $mappingGroupIdsAndQuestionIds['subquestionIds'] ?? []
                );
            } else {
                $copySurveyResult->setWarnings(gT("Conditions were not copied because question/group mappings are missing."));
                Question::model()->updateAll(['relevance' => '1'], 'sid=' . (int)$destinationSurvey->sid);
                QuestionGroup::model()->updateAll(['grelevance' => '1'], 'sid=' . (int)$destinationSurvey->sid);
            }
        } else {
            Question::model()->updateAll(['relevance' => '1'], 'sid=' . (int)$destinationSurvey->sid);
            QuestionGroup::model()->updateAll(['grelevance' => '1'], 'sid=' . (int)$destinationSurvey->sid);
        }

        if (!$this->options->isStartAndEndDate()) {
            //reset start and end dates when option is not selected
            $destinationSurvey->startdate = null;
            $destinationSurvey->expires = null;
            $destinationSurvey->save();
        }

        if ($this->options->isResetResponseStartId()) {
            $destinationSurvey->autonumber_start = 0;
            $destinationSurvey->save();
        } elseif ($this->sourceSurvey->isActive) {
            $lastResponse = Yii::app()->db->createCommand()
                ->select("MAX(id) as maxrecordid")
                ->from("{{responses_" . $this->sourceSurvey->sid . "}}")
                ->queryAll()
            ;
            $result = $lastResponse[0]['maxrecordid'] ?? null;
            if ($result) {
                $destinationSurvey->autonumber_start = $lastResponse[0]['maxrecordid'] + 1;
                $destinationSurvey->save();
            }
        }

        if ($this->options->isPermissions()) {
            Permission::model()->copySurveyPermissions($this->sourceSurvey->sid, $destinationSurvey->sid);
        }

        if ($this->options->isResourcesAndLinks()) {
            $resourceCopier = new CopySurveyResources();
            [, $errorFilesInfo] = $resourceCopier->copyResources($this->sourceSurvey->sid, $destinationSurvey->sid);
            if (!empty($errorFilesInfo)) {
                $copySurveyResult->setWarnings(gT("Some resources could not be copied from the source survey"));
            }
        }
        return $copySurveyResult;
    }

    /**
     * Copies survey languages
     *
     * @param CopySurveyResult $copySurveyResult
     * @param Survey $destinationSurvey
     *
     * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
     * @return void
     */
    private function copySurveyLanguages($copySurveyResult, $destinationSurvey)
    {
        //copy survey languages
        $sourceLanguageSettings = SurveyLanguageSetting::model()->findAllByAttributes(
            ['surveyls_survey_id' => $this->sourceSurvey->sid]
        );
        $cntCopiedLanguageSettings = 0;
        foreach ($sourceLanguageSettings as $sourceLanguageSetting) {
            $destLangSet = new SurveyLanguageSetting('copy');
            $destLangSet->attributes = $sourceLanguageSetting->attributes;
            $destLangSet->surveyls_attributecaptions = $sourceLanguageSetting->surveyls_attributecaptions;
            if ($this->options->isResourcesAndLinks()) {
                $destLangSet->surveyls_description = translateLinks(
                    'survey',
                    $this->sourceSurvey->sid,
                    $destinationSurvey->sid,
                    $destLangSet->surveyls_description
                );
                $destLangSet->surveyls_welcometext = translateLinks(
                    'survey',
                    $this->sourceSurvey->sid,
                    $destinationSurvey->sid,
                    $destLangSet->surveyls_welcometext
                );
                $destLangSet->surveyls_endtext = translateLinks(
                    'survey',
                    $this->sourceSurvey->sid,
                    $destinationSurvey->sid,
                    $destLangSet->surveyls_endtext
                );
                $destLangSet->surveyls_policy_notice = translateLinks(
                    'survey',
                    $this->sourceSurvey->sid,
                    $destinationSurvey->sid,
                    $destLangSet->surveyls_policy_notice
                );
                $destLangSet->surveyls_policy_error = translateLinks(
                    'survey',
                    $this->sourceSurvey->sid,
                    $destinationSurvey->sid,
                    $destLangSet->surveyls_policy_error
                );
                $destLangSet->surveyls_email_invite = translateLinks(
                    'survey',
                    $this->sourceSurvey->sid,
                    $destinationSurvey->sid,
                    $destLangSet->surveyls_email_invite
                );
                $destLangSet->surveyls_email_remind = translateLinks(
                    'survey',
                    $this->sourceSurvey->sid,
                    $destinationSurvey->sid,
                    $destLangSet->surveyls_email_remind
                );
                $destLangSet->surveyls_email_register = translateLinks(
                    'survey',
                    $this->sourceSurvey->sid,
                    $destinationSurvey->sid,
                    $destLangSet->surveyls_email_register
                );
                $destLangSet->surveyls_email_confirm = translateLinks(
                    'survey',
                    $this->sourceSurvey->sid,
                    $destinationSurvey->sid,
                    $destLangSet->surveyls_email_confirm
                );
                $destLangSet->email_admin_notification = translateLinks(
                    'survey',
                    $this->sourceSurvey->sid,
                    $destinationSurvey->sid,
                    $destLangSet->email_admin_notification
                );
                $destLangSet->email_admin_responses = translateLinks(
                    'survey',
                    $this->sourceSurvey->sid,
                    $destinationSurvey->sid,
                    $destLangSet->email_admin_responses
                );
                $destLangSet->attachments = translateJsonLinks(
                    $this->sourceSurvey->sid,
                    $destinationSurvey->sid,
                    $destLangSet->attachments
                );
            }
            $destLangSet->surveyls_survey_id = $destinationSurvey->sid;
            $destLangSet->surveyls_language = $sourceLanguageSetting->surveyls_language;
            if ($destLangSet->surveyls_alias !== null) {
                $destLangSet->surveyls_alias = null;
            }
            if ($destLangSet->save()) {
                $cntCopiedLanguageSettings++;
            }
        }
        $copySurveyResult->setCntSurveyLanguages($cntCopiedLanguageSettings);
    }

    /**
     * Copy survey-scoped plugin settings to the destination survey.
     *
     * @param Survey $destinationSurvey
     * @return void
     * @throws PersistErrorException
     */
    private function copySurveyPluginSettings($destinationSurvey)
    {
        $sourcePluginSettings = PluginSetting::model()->findAllByAttributes([
            'model' => 'Survey',
            'model_id' => $this->sourceSurvey->sid,
        ]);

        foreach ($sourcePluginSettings as $sourcePluginSetting) {
            $destinationPluginSetting = new PluginSetting();
            $destinationPluginSetting->plugin_id = $sourcePluginSetting->plugin_id;
            $destinationPluginSetting->model = $sourcePluginSetting->model;
            $destinationPluginSetting->model_id = $destinationSurvey->sid;
            $destinationPluginSetting->key = $sourcePluginSetting->key;
            $destinationPluginSetting->value = $sourcePluginSetting->value;

            if (!$destinationPluginSetting->save()) {
                throw new PersistErrorException(
                    gT("Failed to copy survey plugin settings")
                    . ': '
                    . json_encode($destinationPluginSetting->getErrors())
                );
            }
        }
    }

    /**
     * Copy survey URL parameters to the destination survey
     *
     * @param CopySurveyResult $copySurveyResult
     * @param Survey $destinationSurvey
     * @param array $mappingQuestionIds old qid => new qid
     * @param array $mappingSubquestionIds old subquestion qid => new subquestion qid
     * @return void
     */
    private function copySurveyUrlParameters($copySurveyResult, $destinationSurvey, $mappingQuestionIds, $mappingSubquestionIds)
    {
        $sourceParameters = SurveyURLParameter::model()->findAllByAttributes(['sid' => $this->sourceSurvey->sid]);
        $cntCopiedUrlParameters = 0;

        foreach ($sourceParameters as $sourceParameter) {
            $destinationParameter = new SurveyURLParameter();
            $destinationParameter->sid = $destinationSurvey->sid;
            $destinationParameter->parameter = $sourceParameter->parameter;
            $destinationParameter->targetqid = !empty($sourceParameter->targetqid)
                ? ($mappingQuestionIds[$sourceParameter->targetqid] ?? null)
                : null;
            $destinationParameter->targetsqid = !empty($sourceParameter->targetsqid)
                ? ($mappingSubquestionIds[$sourceParameter->targetsqid] ?? null)
                : null;

            $hasUnmappedQuestion = !empty($sourceParameter->targetqid) && $destinationParameter->targetqid === null;
            $hasUnmappedSubquestion = !empty($sourceParameter->targetsqid) && $destinationParameter->targetsqid === null;
            if ($hasUnmappedQuestion || $hasUnmappedSubquestion) {
                // clear both to avoid having parameter pointing at the whole question when target subquestion is unmapped
                $destinationParameter->targetqid = null;
                $destinationParameter->targetsqid = null;
                $copySurveyResult->setWarnings(sprintf(
                    gT("The target question of URL parameter '%s' could not be found in the copied survey, the target was removed."),
                    \CHtml::encode($sourceParameter->parameter)
                ));
            }

            if (!$destinationParameter->save()) {
                $copySurveyResult->setWarnings(sprintf(
                    gT("URL parameter '%s' could not be copied: %s"),
                    \CHtml::encode($sourceParameter->parameter),
                    \CHtml::encode(json_encode($destinationParameter->getErrors()))
                ));
                continue;
            }
            $cntCopiedUrlParameters++;
        }
        $copySurveyResult->setCntUrlParameters($cntCopiedUrlParameters);
    }

    /**
     * Copy the survey-specific theme options to the destination survey.
     *
     * Mirrors the survey import (see TemplateManifest::importManifestLss()): only the
     * theme options are copied, all other settings are set to inherit, and configurations
     * of themes which are no longer installed are skipped.
     *
     * @param Survey $destinationSurvey
     * @return void
     * @throws PersistErrorException
     */
    private function copySurveyThemeConfigurations($destinationSurvey)
    {
        $sourceConfigurations = TemplateConfiguration::model()->findAllByAttributes([
            'sid' => $this->sourceSurvey->sid,
        ]);

        foreach ($sourceConfigurations as $sourceConfiguration) {
            if (!Template::checkIfTemplateExists($sourceConfiguration->template_name)) {
                continue;
            }
            $destinationConfiguration = new TemplateConfiguration();
            $destinationConfiguration->setToInherit();
            $destinationConfiguration->template_name = $sourceConfiguration->template_name;
            $destinationConfiguration->sid = $destinationSurvey->sid;
            $destinationConfiguration->options = $sourceConfiguration->options;

            if (!$destinationConfiguration->save()) {
                throw new PersistErrorException(
                    gT("Failed to copy survey theme options")
                    . ': '
                    . json_encode($destinationConfiguration->getErrors())
                );
            }
        }
    }

    /**
     * Copy all question groups of the survey to the destination survey.
     *
     * @param CopySurveyResult $copyResults
     * @param Survey $destinationSurvey
     * @return array
     * @throws \Exception
     */
    private function copyQuestionGroup($copyResults, $destinationSurvey)
    {
        $questionGroups = QuestionGroup::model()->findAllByAttributes(['sid' => $this->sourceSurvey->sid]);
        $mappingQuestionGroupIds = [];
        $cntCopiedQuestionGroups = 0;
        foreach ($questionGroups as $questionGroup) {
            $copyQuestionGroup = new CopyQuestionGroup($questionGroup, $destinationSurvey->sid);
            $destinationQuestionGroup = $copyQuestionGroup->copyQuestionGroup($this->options->isResourcesAndLinks());
            $mappingQuestionGroupIds[$questionGroup->gid] = $destinationQuestionGroup->gid;
            $cntCopiedQuestionGroups++;
        }
        $copyResults->setCntQuestionGroups($cntCopiedQuestionGroups);

        return $mappingQuestionGroupIds;
    }

    /**
     * Copies the question groups and the questions from the source survey to the destination survey.
     * A mapping of groupIds and questionIds is returned.
     *
     * @param Survey $destinationSurvey
     * @param CopySurveyResult $copyResults
     * @return array mapping of groupIds and questionIds
     * @throws \Exception
     */
    private function copyGroupsAndQuestions($copyResults, $destinationSurvey)
    {
        $mapping = [];
        $mapping['questionGroupIds'] = $this->copyQuestionGroup($copyResults, $destinationSurvey);

        $questions = Question::model()->findAllByAttributes([
            'sid' => $this->sourceSurvey->sid,
            'parent_qid' => 0
        ]);
        $mappingQuestionIds = [];
        $mappedSubquestionIds = [];
        $cntCopiedQuestions = 0;
        foreach ($questions as $question) {
            $copyQuestionValues = $this->getCopyQuestionValues(
                $question,
                $destinationSurvey,
                $mapping['questionGroupIds'][$question->gid]
            );
            $optionsCopyQuestion['copySubquestions'] = true;
            $optionsCopyQuestion['copyAnswerOptions'] = $this->options->isAnswerOptions();
            $optionsCopyQuestion['copyDefaultAnswers'] = false; //we have to do it separately here (id-mapping)
            $optionsCopyQuestion['copySettings'] = true;
            $optionsCopyQuestion['adjustLinks'] = $this->options->isResourcesAndLinks();
            $copyQuestion = new CopyQuestion($copyQuestionValues, $optionsCopyQuestion);
            if ($copyQuestion->copyQuestion($destinationSurvey->sid)) {
                foreach ($copyQuestion->getCopyErrors() as $copyError) {
                    $copyResults->setWarnings(sprintf(
                        gT("Question '%s': %s"),
                        \CHtml::encode($question->title),
                        $copyError
                    ));
                }
                $destinationQuestion = $copyQuestion->getNewCopiedQuestion();
                //change sid and gip for the new question
                $destinationQuestion->sid = $destinationSurvey->sid;
                $destinationQuestion->gid = $mapping['questionGroupIds'][$question->gid];
                if ($destinationQuestion->save()) {
                    $this->mapGroupIdsToSubquestions( //subquestion need mapping of groupids
                        $destinationQuestion,
                        $destinationSurvey->sid,
                        $mapping['questionGroupIds'][$question->gid]
                    );
                    $mappingQuestionIds[$question->qid] = $destinationQuestion->qid;
                    $cntCopiedQuestions++;
                    if (!empty($copyQuestion->getMappedSubquestionIds()) && is_array($copyQuestion->getMappedSubquestionIds())) {
                        $mappedSubquestionIds += $copyQuestion->getMappedSubquestionIds();
                    }
                }
            }
        }
        $copyResults->setCntQuestions($cntCopiedQuestions);
        $mapping['questionIds'] = $mappingQuestionIds;
        $mapping['subquestionIds'] = $mappedSubquestionIds;
        $this->copyDefaultAnswers($mappingQuestionIds, $mappedSubquestionIds);

        return $mapping;
    }

    /**
     * Collects the values needed to copy a question (including its texts) to the destination survey.
     *
     * @param Question $question the question to copy
     * @param Survey $destinationSurvey
     * @param int $destinationGroupId id of the question group in the destination survey
     * @return CopyQuestionValues
     */
    private function getCopyQuestionValues($question, $destinationSurvey, $destinationGroupId)
    {
        $copyQuestionValues = new CopyQuestionValues();
        $copyQuestionValues->setSourceSurveyId($this->sourceSurvey->sid);
        $copyQuestionValues->setQuestiontoCopy($question);
        $copyQuestionValues->setQuestionGroupId($destinationGroupId);
        $copyQuestionValues->setOSurvey($destinationSurvey);
        $copyQuestionValues->setQuestionCode($question->title);
        $copyQuestionValues->setQuestionPositionInGroup($question->question_order);
        $copyQuestionTextValues = [];
        $questionLanguages = QuestionL10n::model()->findAllByAttributes(['qid' => $question->qid]);
        foreach ($questionLanguages as $questionL10n) {
            $questionText = $questionL10n->question ?? '';
            $questionHelp = $questionL10n->help ?? '';
            $copyQuestionTextValues[$questionL10n->language] = new \LimeSurvey\Datavalueobjects\CopyQuestionTextValues($questionText, $questionHelp);
        }
        $copyQuestionValues->setQuestionL10nData($copyQuestionTextValues);

        return $copyQuestionValues;
    }

    /**
     * Assigns the correct group ids to the subquestions of the main question.
     *
     * @param Question $parentQuestion
     * @param int $destinationSurveyId
     * @param int $groupId
     * @return void
     */
    public function mapGroupIdsToSubquestions($parentQuestion, $destinationSurveyId, $groupId)
    {
        //search for all subquestions for the main question
        $subquestions = Question::model()->findAllByAttributes([
            'parent_qid' => $parentQuestion->qid,
           'sid' => $destinationSurveyId,
        ]);

        foreach ($subquestions as $subquestion) {
            $subquestion->gid = $groupId;
            $subquestion->save();   //update the group id for the subquestion
        }
    }

    /**
     * Searches for a valid survey id for the destination survey and retries if necessary.
     *
     * @param Survey $destinationSurvey
     *
     * @return Survey
     * @throws \Exception
     */
    private function getValidSurveyId(Survey $destinationSurvey)
    {
        $attempts = 0;
        /* Validate sid : > 1 and unique */
        while (!$destinationSurvey->validate(['sid'])) {
            $attempts++;
            $destinationSurvey->sid = intval(randomChars(6, '123456789'));
            if ($attempts > CreateSurvey::ATTEMPTS_CREATE_SURVEY_ID) {
                throw new \Exception("Unable to get a valid survey ID after 50 attempts");
            }
        }

        return $destinationSurvey;
    }

    /**
     * Moves the destination survey to the default survey group if the current
     * user is not allowed to use the survey group of the source survey.
     *
     * Settings inherited from the source survey group are replaced by their effective
     * values, so the copy behaves like the source survey despite the changed group.
     *
     * @param CopySurveyResult $copySurveyResult Result container receiving a warning when the group is changed
     * @param Survey $destinationSurvey The survey copy, not yet saved
     * @return void
     */
    private function ensureUsableSurveyGroup(CopySurveyResult $copySurveyResult, Survey $destinationSurvey): void
    {
        if ($destinationSurvey->validate(['gsid'])) {
            return;
        }
        $destinationSurvey->clearErrors('gsid');

        $sourceOptions = $this->sourceSurvey->oOptions;
        if ($sourceOptions === null) {
            $this->sourceSurvey->setOptions($this->sourceSurvey->gsid);
            $sourceOptions = $this->sourceSurvey->oOptions;
        }
        foreach (SurveysGroupsettings::model()->attributeNames() as $attribute) {
            if (in_array($attribute, ['gsid', 'owner_id'])) {
                continue;
            }
            if ($destinationSurvey->hasAttribute($attribute) && property_exists($sourceOptions, $attribute)) {
                $destinationSurvey->$attribute = $sourceOptions->$attribute;
            }
        }
        $destinationSurvey->gsid = 1;

        $copySurveyResult->setWarnings(
            gT("You are not allowed to use the survey group of the source survey, therefore the copy was placed in the default survey group. Settings inherited from the source survey group were applied directly to the copy.")
        );
    }

    /**
     * Copies the assessments of a survey
     *
     * @param CopySurveyResult $copySurveyResult
     * @param Survey $destinationSurvey
     * @param array $mappingGroupIds the mapped ids of question groups
     * @return void
     */
    private function copySurveyAssessments($copySurveyResult, $destinationSurvey, $mappingGroupIds)
    {
        $cntCopiedAssessments = 0;
        //first get all assessments for the survey  for the base language, as id+language is primary key...
        $assessments = Assessment::model()->findAllByAttributes(['sid' => $this->sourceSurvey->sid, 'language' => $this->sourceSurvey->language]);
        foreach ($assessments as $assessment) {
            $destinationAssessment = new Assessment();
            $destinationAssessment->attributes = $assessment->attributes;
            if ($this->options->isResourcesAndLinks()) {
                $destinationAssessment->message = translateLinks(
                    'survey',
                    $this->sourceSurvey->sid,
                    $destinationSurvey->sid,
                    $destinationAssessment->message
                );
            }
            $destinationAssessment->minimum = $assessment->minimum;
            $destinationAssessment->maximum = $assessment->maximum;
            $destinationAssessment->sid = $destinationSurvey->sid;
            $destinationAssessment->gid = $mappingGroupIds[$assessment->gid];
            if ($destinationAssessment->save()) {
                $cntCopiedAssessments++;
            }
            //now copy for other languages
            $assessmentLangEntries = Assessment::model()->findAllByAttributes(['id' => $assessment->id]);
            foreach ($assessmentLangEntries as $assessmentLangEntry) {
                if ($assessmentLangEntry->language != $this->sourceSurvey->language) {
                    $langAssessment = new Assessment();
                    $langAssessment->attributes = $assessmentLangEntry->attributes;
                    $langAssessment->language = $assessmentLangEntry->language;
                    if ($this->options->isResourcesAndLinks()) {
                        $langAssessment->message = translateLinks(
                            'survey',
                            $this->sourceSurvey->sid,
                            $destinationSurvey->sid,
                            $langAssessment->message
                        );
                    }
                    $langAssessment->minimum = $assessmentLangEntry->minimum;
                    $langAssessment->maximum = $assessmentLangEntry->maximum;
                    $langAssessment->sid = $destinationSurvey->sid;
                    $langAssessment->gid = $mappingGroupIds[$assessment->gid];
                    $langAssessment->id = $destinationAssessment->id;
                    $langAssessment->save();
                }
            }
        }
        $copySurveyResult->setCntAssessments($cntCopiedAssessments);
    }

    /**
     * Copies the conditions of a survey.
     *
     * Each condition stays in its scenario. A condition on a participant attribute has no source question
     * (cqid 0) and no IDs in its field name ("{TOKEN:ATTRIBUTE_1}"), so both are copied unchanged.
     * A value like "@Q12_S34@" compares with the answer of another question and gets the IDs of the copy.
     *
     * @param array $mappingQuestionIds source question ID => copied question ID
     * @param array $mappingGroupIds source group ID => copied group ID
     * @param int $destinationSurveyId
     * @param array $mappingSubquestionIds source subquestion ID => copied subquestion ID
     * @return int number of conditions copied
     */
    private function copyConditions($mappingQuestionIds, $mappingGroupIds, $destinationSurveyId, $mappingSubquestionIds = [])
    {
        // find all conditions for the source survey
        // the surveyId is in the attribute "cfieldname"
        $conditionRows = Yii::app()->db->createCommand()
            ->select('conditions.*')
            ->from('{{conditions}} conditions')
            ->join('{{questions}} questions', 'questions.qid=conditions.qid')
            ->where('questions.sid=:sid and questions.parent_qid=:parent_qid', [
                ':sid' => $this->sourceSurvey->sid,
                ':parent_qid' => 0
            ])
            ->order('conditions.cid')
            ->queryAll();

        $cntConditions = 0;
        foreach ($conditionRows as $conditionRow) {
            $isParticipantAttribute = ((int) $conditionRow['cqid'] === 0);
            $copiedQuestionId = $mappingQuestionIds[$conditionRow['qid']] ?? null;
            $copiedSourceQuestionId = $isParticipantAttribute ? 0 : ($mappingQuestionIds[$conditionRow['cqid']] ?? null);
            if ($copiedQuestionId === null || $copiedSourceQuestionId === null) {
                // the question of the condition or the question it is based on was not copied
                continue;
            }
            $condition = new Condition();
            $condition->qid = $copiedQuestionId;
            $condition->cqid = $copiedSourceQuestionId;
            $condition->scenario = (int) $conditionRow['scenario'];
            //rebuild the cfieldname --> "$iSurveyID . "X" . $iGroupID . "X" . $iQuestionID"
            $cfieldname = (string) $conditionRow['cfieldname'];
            $qPos = strpos($cfieldname, 'Q');
            if ($isParticipantAttribute) {
                $condition->cfieldname = $cfieldname;
            } elseif (($qPos === false) || ($qPos > 1)) {
                list(, $oldGroupId, $oldQuestionId) = explode("X", $cfieldname, 3);
                //the $oldQuestionId contains the question id from the old question id
                //and could in addition contain a subquestion code or answer option code
                //cut out the question id, which is at the beginning of $oldQuestionId
                $appendSubQuestionOrAnswerOption = substr($oldQuestionId, strlen((string) $conditionRow['cqid']));
                $addPlusSign = (strpos($cfieldname, '+') === 0) ? '+' : '';
                $condition->cfieldname = $addPlusSign . $destinationSurveyId . "X" . $mappingGroupIds[$oldGroupId] .
                    "X" . $copiedSourceQuestionId . $appendSubQuestionOrAnswerOption;
            } else {
                $condition->cfieldname = $this->getCopiedFieldName($cfieldname, $mappingQuestionIds, $mappingSubquestionIds);
            }
            $condition->value = $conditionRow['value'];
            if (preg_match('/^@(Q\d+.*)@$/', (string) $conditionRow['value'], $matches)) {
                $condition->value = '@' . $this->getCopiedFieldName($matches[1], $mappingQuestionIds, $mappingSubquestionIds) . '@';
            }
            $condition->method = $conditionRow['method'];
            if ($condition->save()) {
                $cntConditions++;
            }
        }

        return $cntConditions;
    }

    /**
     * Replaces the question, subquestion and answer option IDs of a field name by the IDs of the copied survey.
     *
     * Handles "Q12", "+Q12_S34", "Q12_S34_S56", "Q12_S34#0" (scale of a dual scale array) and "Q12_R78".
     * Other parts ("Q12_Cother") and parts whose question or answer option was not copied stay unchanged.
     *
     * @param string $fieldName field name in the source survey
     * @param array $mappingQuestionIds source question ID => copied question ID
     * @param array $mappingSubquestionIds source subquestion ID => copied subquestion ID
     * @return string field name in the copied survey
     */
    private function getCopiedFieldName($fieldName, $mappingQuestionIds, $mappingSubquestionIds)
    {
        $parts = explode('_', $fieldName);
        foreach ($parts as $index => $part) {
            // prefix, ID and what follows the ID
            if (!preg_match('/^(\+Q|[QSR])(\d+)(.*)$/', $part, $matches)) {
                continue;
            }
            list(, $prefix, $sourceId, $rest) = $matches;
            if ($prefix === 'R') {
                $copiedId = $this->getCopiedAnswerId((int) $sourceId, $mappingQuestionIds);
            } else {
                // question and subquestion IDs come from the same table, so an ID is in one of the mappings only
                $copiedId = $mappingQuestionIds[$sourceId] ?? $mappingSubquestionIds[$sourceId] ?? null;
            }
            if ($copiedId !== null) {
                $parts[$index] = $prefix . $copiedId . $rest;
            }
        }

        return implode('_', $parts);
    }

    /**
     * Returns the ID of the copy of an answer option.
     *
     * @param int $sourceAnswerId ID of the answer option in the source survey
     * @param array $mappingQuestionIds source question ID => copied question ID
     * @return int|null null if the answer option or its question was not copied
     */
    private function getCopiedAnswerId($sourceAnswerId, $mappingQuestionIds)
    {
        $sourceAnswer = Answer::model()->findByPk($sourceAnswerId);
        if ($sourceAnswer === null || !isset($mappingQuestionIds[$sourceAnswer->qid])) {
            return null;
        }
        $copiedAnswer = Answer::model()->findByAttributes([
            'qid' => $mappingQuestionIds[$sourceAnswer->qid],
            'code' => $sourceAnswer->code,
            'scale_id' => $sourceAnswer->scale_id,
        ]);

        return $copiedAnswer === null ? null : (int) $copiedAnswer->aid;
    }

    /**
     * Copy default answers from table "defaultvalues" for the questions.
     *
     * @param array $mappingQuestionIds mapping of question ids
     * @param array $mappedSuquestionIds mapping of subquestion ids (if any)
     * @return int number of default answers copied
     */
    private function copyDefaultAnswers($mappingQuestionIds, $mappedSuquestionIds)
    {
        //get all entries from defaultvalues table where the qid belongs to the source survey
        $criteria = new CDbCriteria();
        $criteria->join = 'JOIN {{questions}} questions ON questions.qid=t.qid';
        $criteria->condition = 'questions.sid=:sid and questions.parent_qid=:parent_qid';
        $criteria->params = [
            ':sid' => $this->sourceSurvey->sid,
            ':parent_qid' => 0
        ];
        $defaultAnswerRows = DefaultValue::model()->findAll($criteria);

        $cntDefaultAnswers = 0;
        //now copy the default answers and map them to the corresponding question ids
        foreach ($defaultAnswerRows as $defaultAnswerRow) {
            $defaultAnswer = new DefaultValue();
            $defaultAnswer->dvid = null; //generate new id
            $defaultAnswer->qid = $mappingQuestionIds[$defaultAnswerRow['qid']];
            //find the correct subquestion id
            if ($defaultAnswerRow['sqid'] === 0) {
                $defaultAnswer->sqid = 0; //this is the case, when an answer option is the default...
            } else {
                if (isset($mappedSuquestionIds[$defaultAnswerRow['sqid']])) {
                    $defaultAnswer->sqid = $mappedSuquestionIds[$defaultAnswerRow['sqid']];
                } else {
                    continue; //in this case there is already broken data in db, so we skip this row
                }
            }
            $defaultAnswer->scale_id = $defaultAnswerRow['scale_id'];
            $defaultAnswer->specialtype = $defaultAnswerRow['specialtype'];
            if ($defaultAnswer->save()) {
                $defaultValLng = DefaultValueL10n::model()->findAllByAttributes(['dvid' => $defaultAnswerRow->dvid]);
                foreach ($defaultValLng as $defaultValLngEntry) {
                    $langDefaultVal = new DefaultValueL10n();
                    $langDefaultVal->attributes = $defaultValLngEntry->attributes;
                    $langDefaultVal->id = null; //new id needed...
                    $langDefaultVal->dvid = $defaultAnswer->dvid;
                    $langDefaultVal->save();
                }
                $cntDefaultAnswers++;
            }
        }

        return $cntDefaultAnswers;
    }
}
