<?php

namespace LimeSurvey\Models\Services;

use CException;
use LimeSurvey\Datavalueobjects\CopyQuestionValues;

/**
 * Class CopyQuestion
 *
 * This class is responsible for the copy question process.
 *
 * @package LimeSurvey\Models\Services
 */
class CopyQuestion
{
    /**
     * @var CopyQuestionValues values needed to copy a question (e.g. questioncode, questionGroupId ...)
     */
    private $copyQuestionValues;

    /**
     * @var \Question the new question
     */
    private $newQuestion;

    /**
     * @var array mapping between original subquestion id and new subquestion id
     */
    private $mappedSubquestionIds = [];

    /**
     * @var array options when copying the question
     *                           ['copySubquestions']  --> true if subquestions should be copied
     *                           ['copyAnswerOptions'] --> true if answer options should be copied
     *                           ['copyDefaultAnswers'] --> true if default answers should be copied
     *                           ['copySettings'] --> generalSettings and advancedSettings
     *                           ['adjustLinks']  --> true if links should be adjusted to a new survey id
     *                                                (e.g. /upload/348592/images)
     */
    private array $copyOptions = [];

    /**
     * @var string[] HTML safe messages about parts of the question that could not be copied
     */
    private array $copyErrors = [];

    /**
     * CopyQuestion constructor.
     *
     * @param CopyQuestionValues $copyQuestionValues
     */
    public function __construct($copyQuestionValues, $copyOptions)
    {
        $this->copyQuestionValues = $copyQuestionValues;
        $this->newQuestion = null;
        $this->copyOptions = $copyOptions;
    }

    /**
     * Copies the question and all necessary values/parameters
     * (languages, subquestions, answeroptions, defaultanswers, settings)
     *
     * @param int|null $surveyId The id of the survey to which the new question should be added. If null, it will be added to the current survey.
     *
     * @return boolean True if new copied question could be saved, false otherwise
     */
    public function copyQuestion($surveyId = null)
    {
        $copySuccessful = $this->createNewCopiedQuestion(
            $this->copyQuestionValues->getQuestionCode(),
            $this->copyQuestionValues->getQuestionGroupId(),
            $this->copyQuestionValues->getQuestiontoCopy(),
            $surveyId
        );
        if ($copySuccessful) {
            //copy question languages
            $this->copyQuestionLanguages(
                $this->copyQuestionValues->getQuestiontoCopy(),
                $this->copyQuestionValues->getQuestionL10nData(),
                $surveyId
            );

            //copy subquestions
            if (!empty($this->copyOptions['copySubquestions'])) {
                $this->copyQuestionsSubQuestions($this->copyQuestionValues->getQuestiontoCopy()->qid, $surveyId);
            }

            //copy answer options
            if (!empty($this->copyOptions['copyAnswerOptions'])) {
                $this->copyQuestionsAnswerOptions($this->copyQuestionValues->getQuestiontoCopy()->qid, $surveyId);
            }

            //copy default answers
            if (!empty($this->copyOptions['copyDefaultAnswers'])) {
                $this->copyQuestionsDefaultAnswers($this->copyQuestionValues->getQuestiontoCopy()->qid);
            }

            //copy question settings (generalsettings and advanced settings)
            if (!empty($this->copyOptions['copySettings'])) {
                $this->copyQuestionsSettings($this->copyQuestionValues->getQuestiontoCopy()->qid, $surveyId);
            }
        }
        return $copySuccessful;
    }


    /**
     * Creates a new question copying the values from questionToCopy
     *
     * @param string $questionCode
     * @param int $groupId
     * @param \Question $questionToCopy the question that should be copied
     * @param int $surveyId null if copied to same survey
     *
     * @return bool true if question could be saved, false otherwise
     */
    public function createNewCopiedQuestion($questionCode, $groupId, $questionToCopy, $surveyId = null)
    {
        $this->newQuestion = new \Question();
        // We need to use setAttributes here with $safeOnly=false to avoid issue #18323.
        // Otherwise validators are loaded before setting the attributes.
        // Right now, probably a bug, some rules are added as validators conditionally, depending on the attribute values.
        // Then the rules set (final validators loaded) may not match the attributes which are later set.
        $this->newQuestion->setAttributes($questionToCopy->attributes, false);
        $this->newQuestion->title = $questionCode;
        $this->newQuestion->gid = $groupId;
        $this->newQuestion->question_order = $this->copyQuestionValues->getQuestionPositionInGroup();
        $this->newQuestion->qid = null;
        if ($surveyId != null) {
            $this->newQuestion->sid = $surveyId;
        } else {
            $this->newQuestion->sid = $this->copyQuestionValues->getOSurvey()->sid;
        }


        return $this->newQuestion->save();
    }

    /**
     * Copies the languages of a question.
     *
     * @param \Question $oQuestion old question from where to copy the languages (see table questions_l10ns)
     * @param array<string,\LimeSurvey\Datavalueobjects\CopyQuestionTextValues> $newQuestionL10nData the text values to override
     *
     * @before $this->newQuestion must exist and should not be null
     *
     * @return bool true if all languages could be copied,
     *              false if no language was copied or save failed for one language
     */
    private function copyQuestionLanguages($oQuestion, $newQuestionL10nData = [], $surveyId = null)
    {
        $allLanguagesAreCopied = false;
        if ($oQuestion !== null) {
            $allLanguagesAreCopied = true;
            foreach ($oQuestion->questionl10ns as $questionL10n) {
                $copyLanguage = new \QuestionL10n();
                $copyLanguage->attributes = $questionL10n->attributes;
                $copyLanguage->id = null; //new id needed
                $copyLanguage->qid = $this->newQuestion->qid;
                if (isset($newQuestionL10nData[$questionL10n->language])) {
                    $copyLanguage->question = $newQuestionL10nData[$questionL10n->language]->getQuestionText();
                    $copyLanguage->help = $newQuestionL10nData[$questionL10n->language]->getHelp();
                    if ($surveyId !== null && !empty($this->copyOptions['adjustLinks'])) {
                        $copyLanguage->question = translateLinks(
                            'survey',
                            $this->copyQuestionValues->getSourceSurveyId(),
                            $surveyId,
                            $copyLanguage->question
                        );
                        $copyLanguage->help = translateLinks(
                            'survey',
                            $this->copyQuestionValues->getSourceSurveyId(),
                            $surveyId,
                            $copyLanguage->help
                        );
                    }
                }
                if (!$copyLanguage->save()) {
                    $allLanguagesAreCopied = false;
                    $this->addSaveErrors(
                        $copyLanguage,
                        gT("The question text for language '%s' could not be copied: %s"),
                        $questionL10n->language
                    );
                }
            }
        }

        return $allLanguagesAreCopied;
    }

    /**
     * Copy subquestions of a question
     *
     * @param int $parentId id of question to be copied
     * @param int|null $surveyId The id of the survey to which the new subquestion should be added.
     *                           If null, it will be added to the survey the original question belongs to.
     *
     * * @before $this->newQuestion must exist and should not be null
     *
     * @return bool true if all subquestions could be copied&saved, false if a subquestion could not be saved
     */
    private function copyQuestionsSubQuestions($parentId, $surveyId = null)
    {
        //copy subquestions
        $areSubquestionsCopied = true;
        $subquestions = \Question::model()->findAllByAttributes(['parent_qid' => $parentId]);

        foreach ($subquestions as $subquestion) {
            $copiedSubquestion = new \Question();
            // We need to use setAttributes here with $safeOnly=false to avoid issue #18323.
            // Otherwise validators are loaded before setting the attributes.
            // Right now, probably a bug, some rules are added as validators conditionally, depending on the attribute values.
            // Then the rules set (final validators loaded) may not match the attributes which are later set.
            $copiedSubquestion->setAttributes($subquestion->attributes, false);
            $copiedSubquestion->parent_qid = $this->newQuestion->qid;
            $copiedSubquestion->qid = null; //new question id needed ...
            if ($surveyId !== null) {
                $copiedSubquestion->sid = $surveyId;
            }
            if (!$copiedSubquestion->save()) {
                $areSubquestionsCopied = false;
                $this->addSaveErrors(
                    $copiedSubquestion,
                    gT("Subquestion '%s' could not be copied: %s"),
                    $subquestion->title
                );
                continue;
            }
            $this->mappedSubquestionIds[$subquestion->qid] = $copiedSubquestion->qid; // map old subquestion id to new subquestion id
            foreach ($subquestion->questionl10ns as $subquestLanguage) {
                $substituteSurveyInQuestionText = $subquestLanguage->question;
                $substituteSurveyInHelpText = $subquestLanguage->help;
                if ($surveyId !== null && !empty($this->copyOptions['adjustLinks'])) {
                    $substituteSurveyInQuestionText = translateLinks(
                        'survey',
                        $this->copyQuestionValues->getSourceSurveyId(), //oldID
                        $surveyId, //newId
                        $subquestLanguage->question, //the original question text
                    );
                    $substituteSurveyInHelpText = translateLinks(
                        'survey',
                        $this->copyQuestionValues->getSourceSurveyId(), //oldID
                        $surveyId, //newId
                        $subquestLanguage->help, //the original help text
                    );
                }
                $newSubquestLanguage = new \QuestionL10n();
                $newSubquestLanguage->attributes = $subquestLanguage->attributes; //if new attributes are added in future
                $newSubquestLanguage->help = $substituteSurveyInHelpText;
                $newSubquestLanguage->question = $substituteSurveyInQuestionText;
                $newSubquestLanguage->script = $subquestLanguage->script;
                $newSubquestLanguage->qid = $copiedSubquestion->qid;
                $newSubquestLanguage->language = $subquestLanguage->language;
                if (!$newSubquestLanguage->save()) {
                    $areSubquestionsCopied = false;
                    $this->addSaveErrors(
                        $newSubquestLanguage,
                        gT("The text of subquestion '%s' for language '%s' could not be copied: %s"),
                        $subquestion->title,
                        $subquestLanguage->language
                    );
                }
            }
        }

        return $areSubquestionsCopied;
    }

    /**
     * Returns the mapping of subquestions
     *
     * @return array the mapping of subquestion ids from the original question to the copied question
     */
    public function getMappedSubquestionIds()
    {
        return $this->mappedSubquestionIds;
    }

    /**
     * Copies the answer options of a question
     *
     * * @before $this->newQuestion must exist and should not be null
     *
     * @param int $questionIdToCopy id of the question whose answer options are copied
     * @param int|null $surveyId The id of the survey the answer options are copied to.
     *                           If null, they stay in the survey of the original question and links are not adjusted.
     *
     * @return void
     */
    private function copyQuestionsAnswerOptions($questionIdToCopy, $surveyId = null)
    {
        $answerOptions = \Answer::model()->findAllByAttributes(['qid' => $questionIdToCopy]);
        foreach ($answerOptions as $answerOption) {
            $copiedAnswerOption = new \Answer();
            $copiedAnswerOption->attributes = $answerOption->attributes;
            $copiedAnswerOption->aid = null;
            $copiedAnswerOption->qid = $this->newQuestion->qid;
            if (!$copiedAnswerOption->save()) {
                $this->addSaveErrors(
                    $copiedAnswerOption,
                    gT("Answer option '%s' could not be copied: %s"),
                    $answerOption->code
                );
                continue;
            }
            //copy the languages
            foreach ($answerOption->answerl10ns as $answerLanguage) {
                $copiedAnswerOptionLanguage = new \AnswerL10n();
                $copiedAnswerOptionLanguage->attributes = $answerLanguage->attributes;
                $copiedAnswerOptionLanguage->id = null;
                $copiedAnswerOptionLanguage->aid = $copiedAnswerOption->aid;
                if ($surveyId !== null && !empty($this->copyOptions['adjustLinks'])) {
                    $copiedAnswerOptionLanguage->answer = translateLinks(
                        'survey',
                        $this->copyQuestionValues->getSourceSurveyId(),
                        $surveyId,
                        $answerLanguage->answer
                    );
                }
                if (!$copiedAnswerOptionLanguage->save()) {
                    $this->addSaveErrors(
                        $copiedAnswerOptionLanguage,
                        gT("The text of answer option '%s' for language '%s' could not be copied: %s"),
                        $answerOption->code,
                        $answerLanguage->language
                    );
                }
            }
        }
    }

    /**
     * Copies the default answers of the question
     *
     * * @before $this->newQuestion must exist and should not be null
     *
     * @param int $questionIdToCopy
     */
    private function copyQuestionsDefaultAnswers($questionIdToCopy)
    {
        $defaultAnswers = \DefaultValue::model()->findAllByAttributes(['qid' => $questionIdToCopy]);
        foreach ($defaultAnswers as $defaultAnswer) {
            $copiedDefaultAnswer = new \DefaultValue();
            $copiedDefaultAnswer->attributes = $defaultAnswer->attributes;
            $copiedDefaultAnswer->qid = $this->newQuestion->qid;
            $copiedDefaultAnswer->dvid = null;
            if (!$copiedDefaultAnswer->save()) {
                $this->addSaveErrors($copiedDefaultAnswer, gT("A default answer could not be copied: %s"));
                continue;
            }
            //copy languages if needed
            $defaultValLanguages = \DefaultValueL10n::model()
              ->findAllByAttributes(['dvid' => $defaultAnswer->dvid]);
            foreach ($defaultValLanguages as $defaultAnswerL10n) {
                $copieDefaultAnswerLanguage = new \DefaultValueL10n();
                $copieDefaultAnswerLanguage->attributes = $defaultAnswerL10n->attributes;
                $copieDefaultAnswerLanguage->dvid = $copiedDefaultAnswer->dvid;
                $copieDefaultAnswerLanguage->id = null;
                if (!$copieDefaultAnswerLanguage->save()) {
                    $this->addSaveErrors(
                        $copieDefaultAnswerLanguage,
                        gT("A default answer for language '%s' could not be copied: %s"),
                        $defaultAnswerL10n->language
                    );
                }
            }
        }
    }

    /**
     * Copies the question settings (general_settings (on the left in questioneditor) and advanced settings (bottom)
     *
     * The 'image' setting is adjusted to the new survey id only when the 'adjustLinks' option is set.
     *
     * @param int $questionIdToCopy id of the question whose settings are copied
     * @param int|null $surveyId The id of the survey to which the question should be copied.
     *
     * * @before $this->newQuestion must exist and should not be null
     *
     * @return boolean True if settings are copied, false otherwise
     */
    private function copyQuestionsSettings($questionIdToCopy, $surveyId = null)
    {
        // resetScope() is required: QuestionAttribute's defaultScope indexes results by
        // the 'attribute' column, which collapses multilingual (i18n) attribute rows
        // (same attribute name, different language) into a single array entry.
        $settingsFromQuestionToCopy = \QuestionAttribute::model()->resetScope()->findAllByAttributes(['qid' => $questionIdToCopy]);
        $areSettingsCopied = false;
        if ($this->newQuestion !== null) {
            $areSettingsCopied = true;
            foreach ($settingsFromQuestionToCopy as $settingToCopy) {
                $newSetting = new \QuestionAttribute();
                $newSetting->attributes = $settingToCopy->attributes;
                $newSetting->qaid = null;  //create new id
                $newSetting->qid = $this->newQuestion->qid;
                if (
                    $surveyId !== null
                    && $settingToCopy->attribute === 'image'
                    && !empty($this->copyOptions['adjustLinks'])
                ) {
                    //change the image path to the new survey id
                    $newSetting->value = translateLinks(
                        'survey',
                        $this->copyQuestionValues->getSourceSurveyId(), //oldID
                        $surveyId, //newId
                        $settingToCopy->value, //the original value
                    );
                }
                if (!$newSetting->save()) {
                    $areSettingsCopied = false;
                    $this->addSaveErrors(
                        $newSetting,
                        gT("Question setting '%s' could not be copied: %s"),
                        $settingToCopy->attribute
                    );
                }
            }
        }

        return $areSettingsCopied;
    }

    /**
     * Returns the new created question or null if question was not copied.
     *
     * @return \Question|null
     */
    public function getNewCopiedQuestion()
    {
        return $this->newQuestion;
    }

    /**
     * Returns the messages about parts of the question (subquestions, answer options, texts, settings ...)
     * that could not be copied although the question itself was copied.
     *
     * @return string[] HTML safe messages
     */
    public function getCopyErrors()
    {
        return $this->copyErrors;
    }

    /**
     * Adds the validation errors of a model that could not be saved to the copy errors.
     *
     * @param \CActiveRecord $model the model that could not be saved
     * @param string $format translated (HTML escaped) message, its last %s placeholder receives the validation errors
     * @param string ...$args values for the other placeholders of $format, they get HTML encoded
     *
     * @return void
     */
    private function addSaveErrors($model, $format, ...$args)
    {
        $validationErrors = [];
        foreach ($model->getErrors() as $attributeErrors) {
            foreach ($attributeErrors as $attributeError) {
                // Some validation messages are already HTML escaped (gT()), don't encode them twice
                $validationErrors[] = htmlspecialchars($attributeError, ENT_QUOTES, 'UTF-8', false);
            }
        }
        if (empty($validationErrors)) {
            $validationErrors[] = gT("Unknown error");
        }
        $args = array_map([\CHtml::class, 'encode'], $args);
        $args[] = implode(' ', $validationErrors);
        $this->copyErrors[] = vsprintf($format, $args);
    }
}
