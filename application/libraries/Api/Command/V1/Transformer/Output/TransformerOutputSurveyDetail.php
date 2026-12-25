<?php

namespace LimeSurvey\Api\Command\V1\Transformer\Output;

use Survey;
use LimeSurvey\Models\Services\QuestionAggregateService\QuestionService;
use LimeSurvey\Models\Services\SurveyCondition;
use LimeSurvey\Models\Services\SurveyThemeConfiguration;
use LimeSurvey\Api\Transformer\Output\TransformerOutputActiveRecord;
use SurveysGroups;
use TemplateConfiguration;

/**
 * TransformerOutputSurveyDetail
 */
class TransformerOutputSurveyDetail extends TransformerOutputActiveRecord
{
    /**
     * All these values are inherited values. For inherited values the output has to be different.
     */
    public const AFFECTED_INHERITED_SETTINGS = [
        'admin', 'adminemail', 'alloweditaftercompletion', 'allowprev', 'allowsave', 'allowregister','anonymized',
        'assessments', 'autoredirect', 'bounce_email', 'datestamp', 'emailnotificationto', 'emailresponseto',
        'format', 'googleanalyticsapikey', 'htmlemail', 'ipaddr', 'ipanonymize', 'listpublic', 'navigationdelay',
        'printanswers', 'publicgraphs', 'publicstatistics', 'questionindex', 'refurl',
        'savetimings', 'sendconfirmation', 'showgroupinfo', 'shownoanswer', 'preselectnoanswer', 'showprogress', 'showqnumcode',
        'showwelcome', 'showxquestions', 'template', 'tokenanswerspersistence', 'tokenlength', 'usecookie',
        'savequotaexit'
    ];

    private TransformerOutputSurvey $transformerSurvey;
    private TransformerOutputSurveyGroup $transformerSurveyGroup;
    private TransformerOutputQuestionGroup $transformerQuestionGroup;
    private TransformerOutputQuestionGroupL10ns $transformerQuestionGroupL10ns;
    private TransformerOutputQuestion $transformerQuestion;
    private TransformerOutputQuestionL10ns $transformerQuestionL10ns;
    private TransformerOutputQuestionAttribute $transformerQuestionAttribute;
    private TransformerOutputAnswer $transformerAnswer;
    private TransformerOutputSurveyOwner $transformerSurveyOwner;
    private QuestionService $questionService;
    private SurveyThemeConfiguration $surveyThemeConfiguration;
    private TransformerOutputAnswerL10ns $transformerAnswerL10ns;
    private TransformerOutputSurveyMenus $transformerOutputSurveyMenus;
    private TransformerOutputSurveyMenuItems $transformerOutputSurveyMenuItems;
    private SurveyCondition $surveyCondition;

    /**
     * Construct
     */
    public function __construct(
        TransformerOutputSurvey $transformerOutputSurvey,
        TransformerOutputSurveyGroup $transformerOutputSurveyGroup,
        TransformerOutputQuestionGroup $transformerOutputQuestionGroup,
        TransformerOutputQuestionGroupL10ns $transformerOutputQuestionGroupL10ns,
        TransformerOutputQuestion $transformerOutputQuestion,
        TransformerOutputQuestionL10ns $transformerOutputQuestionL10ns,
        TransformerOutputQuestionAttribute $transformerOutputQuestionAttribute,
        TransformerOutputAnswer $transformerOutputAnswer,
        TransformerOutputAnswerL10ns $transformerOutputAnswerL10ns,
        TransformerOutputSurveyOwner $transformerOutputSurveyOwner,
        TransformerOutputSurveyMenus $transformerOutputSurveyMenus,
        TransformerOutputSurveyMenuItems $transformerOutputSurveyMenuItems,
        QuestionService $questionService,
        SurveyCondition $surveyCondition,
        SurveyThemeConfiguration $surveyThemeConfiguration
    ) {
        $this->transformerSurvey = $transformerOutputSurvey;
        $this->transformerSurveyGroup = $transformerOutputSurveyGroup;
        $this->transformerQuestionGroup = $transformerOutputQuestionGroup;
        $this->transformerQuestionGroupL10ns = $transformerOutputQuestionGroupL10ns;
        $this->transformerQuestion = $transformerOutputQuestion;
        $this->transformerQuestionL10ns = $transformerOutputQuestionL10ns;
        $this->transformerQuestionAttribute = $transformerOutputQuestionAttribute;
        $this->transformerAnswer = $transformerOutputAnswer;
        $this->transformerAnswerL10ns = $transformerOutputAnswerL10ns;
        $this->transformerSurveyOwner = $transformerOutputSurveyOwner;
        $this->transformerOutputSurveyMenus = $transformerOutputSurveyMenus;
        $this->transformerOutputSurveyMenuItems = $transformerOutputSurveyMenuItems;
        $this->questionService = $questionService;
        $this->surveyCondition = $surveyCondition;
        $this->surveyThemeConfiguration = $surveyThemeConfiguration;
    }

    /**
     * Transforms a survey with its groups, questions and settings for the editor.
     *
     * @param ?mixed $data The survey model, anything else returns null
     * @param ?mixed $options The transformer options
     * @return ?mixed The transformed survey, null if $data is no survey
     * @throws \LimeSurvey\Api\Transformer\TransformerException
     * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
     */
    public function transform($data, $options = [])
    {
        if (!$data instanceof Survey) {
            return null;
        }

        $options = $options ?? [];

        $data = $this->setInheritedBetaOptions($data);
        $survey = $this->transformerSurvey->transform($data);
        $survey['templateInherited'] = $data->oOptions->template;
        $survey['formatInherited'] = $data->oOptions->format;
        $survey['isEditorCompatible'] = $data->getIsEditorCompatible();
        $survey['languages'] = $data->allLanguages;
        $survey['hasTokens'] = $data->hasTokensTable;
        $survey['hasResponsesTable'] = (bool) $data->hasResponsesTable;
        $survey['previewLink'] = App()->createUrl(
            "survey/index",
            array(
                'sid' => $data->sid,
                'newtest' => "Y",
                'lang' => $data->language
            )
        );
        $survey['surveyGroup'] = $this->transformerSurveyGroup->transform(
            $data->surveygroup
        );
        $survey['owner'] = $this->getPublicOwnerFields(
            $this->transformerSurveyOwner->transform($data->owner)
        );
        $survey['ownerInherited'] = $this->getPublicOwnerFields(
            $this->transformerSurveyOwner->transform($data->oOptions->owner)
        );
        $survey['questionTypeDefaultAttributeValues'] = $this->questionService
            ->getDefaultAttributeValuesByQuestionType();
        $survey['answerOptionLayouts'] = $this->questionService->getAnswerOptionLayouts();
        $survey['subquestionScales'] = $this->questionService->getSubquestionScales();

        // transformAll() can apply required entity sort so we must retain the sort order going forward
        // - We use a lookup array later to access entities without needing to know their position in the collection
        $survey['questionGroups'] = $this->transformerQuestionGroup->transformAll(
            $data->groups,
            $options
        );

        // An array of groups indexed by gid for easy look up
        // - helps us to retain sort order when looping over models
        $groupLookup = $this->createCollectionLookup(
            'gid',
            $survey['questionGroups']
        );

        foreach ($data->groups as $questionGroupModel) {
            // Order of groups from the model relation may be different than from the transformed data
            // - so we use the lookup to get a reference to the required entity without needing to
            // - know its position in the output array
            // If we don't assign by reference here the, additions to $group will create a new array
            // - rather than modifying the original array
            $group = &$groupLookup[$questionGroupModel->gid];

            $group['l10ns'] = $this->transformerQuestionGroupL10ns->transformAll(
                $questionGroupModel->questiongroupl10ns,
                $options
            );

            // transformAll() can apply required entity sort so we must retain the sort order going forward
            // - We use a lookup array later to access entities without needing to know their position in the collection
            $group['questions'] = $this->transformerQuestion->transformAll(
                $questionGroupModel->questions,
                $options
            );
            $questionLookup = $this->createCollectionLookup(
                'qid',
                $group['questions']
            );

            $this->transformQuestions(
                $questionLookup,
                $questionGroupModel->questions,
                $options,
                $this->surveyCondition->getScenariosAndConditionsOfQuestions(
                    array_map(static fn($questionModel) => (int) $questionModel->qid, $questionGroupModel->questions)
                )
            );
        }
        $survey['googleAnalyticsApiKeySetting'] = $data->getGoogleanalyticsapikeysetting();
        $survey['attributeDescriptions'] = $data->getDecodedAttributedescriptions();

        $survey['participantEncryptedAttributes'] = $data->getAllEncryptedAttributes($data->sid, 'TokenDynamic');

        $survey['participantAttributes'] = $this->getParticipantAttributes($data);

        $survey['themesettings'] = [];
        $survey['templatePreview'] = '';
        $this->transformThemeSettings($survey['themesettings'], $survey['templatePreview'], $data);

        return $survey;
    }

    /**
     * The custom attributes of the survey's participant table, with their descriptions.
     * Unlike the saved attribute descriptions, this lists only the columns the table has,
     * including columns that have no description yet.
     *
     * @param Survey $survey The survey
     * @return array<int, array{name: string, description: string}> The attribute columns in table order,
     *     with the column name as description when there is none
     */
    private function getParticipantAttributes(Survey $survey): array
    {
        if (!$survey->hasTokensTable) {
            return [];
        }

        $attributes = [];
        foreach (getTokenFieldsAndNames($survey->sid, true) as $name => $attribute) {
            $attributes[] = ['name' => (string) $name, 'description' => (string) $attribute['description']];
        }
        return $attributes;
    }

    /**
     * Transforms the parts of a survey's data that depend on the current user:
     * Their permission, the menu entries they may see and the lists of the
     * General settings page. Not part of transform(), whose result is cached
     * for every user of the survey.
     *
     * @param Survey $data The survey model.
     * @param bool $withSettingsLists Whether to add the lists of the General
     *     settings page (owners, survey groups, themes), e.g. only for users
     *     who may read the survey settings.
     * @param ?mixed $options The transformer options.
     * @return array The user's parts of the survey's data.
     * @throws \LimeSurvey\Api\Transformer\TransformerException
     */
    public function transformUserData(Survey $data, bool $withSettingsLists, $options = []): array
    {
        $options = $options ?? [];
        $userData = [
            'hasSurveyUpdatePermission' => $data->hasPermission('surveycontent', 'update'),
        ];

        // Only the entries the user may see, as in the classic editor
        $surveyMenuModels = $data->getSurveyMenus();
        $surveyMenus = $this->transformerOutputSurveyMenus->transformAll($surveyMenuModels, $options);
        $userData['surveyMenus'] = $this->createCollectionLookup('name', $surveyMenus);
        $this->transformSurveyMenuItems($userData['surveyMenus'], $surveyMenuModels, $options);

        if ($withSettingsLists) {
            $userData['ownersList'] = array_map(function ($user) {
                return ['value' => $user['uid'], 'label' => $user['user'] . ($user['full_name'] ? ' - ' . $user['full_name'] : '')];
            }, getUserList());
            $userData['availableThemes'] = array_map(function ($template) {
                $themeConf = TemplateConfiguration::getInstanceFromTemplateName($template['name']);
                return [
                    'value' => $template['name'],
                    'label' => $template['name'],
                    'preview' => $themeConf->getPreview(true),
                ];
            }, $this->surveyThemeConfiguration->getAvailableTemplates('fruity_twentythree', $this->getCurrentTemplate($data)));
            //todo: later this should be done with an separate endpoint or service
            $userData['groupsList'] = SurveysGroups::getSurveyGroupsList();
        }

        return $userData;
    }

    /**
     * Returns only what the classic survey overview shows of the survey's
     * owner: Their sign-in times and preferences are private.
     *
     * @param mixed $owner The owner, as transformed by TransformerOutputSurveyOwner.
     * @return mixed The owner's ID, user name, full name and email, or the value unchanged if it isn't an owner.
     */
    private function getPublicOwnerFields($owner)
    {
        if (!is_array($owner)) {
            return $owner;
        }
        return array_intersect_key($owner, array_flip(['uid', 'name', 'fullName', 'email']));
    }

    /**
     * Returns the survey's theme, with an inherited theme resolved: When the
     * survey comes from the cache, transform() hasn't resolved it.
     *
     * @param Survey $data The survey model.
     * @return string|null The name of the theme the survey uses.
     */
    private function getCurrentTemplate(Survey $data)
    {
        if (in_array($data->template, ['inherit', 'I'], true) && property_exists($data->oOptions, 'template')) {
            return $data->oOptions->template;
        }
        return $data->template;
    }

    /**
     * Transform Questions
     *
     * Adds the related data of the questions to their transformed entities.
     *
     * @param array $questionLookup The transformed questions indexed by question ID, see createCollectionLookup()
     * @param \Question[] $questions The question models
     * @param ?array $options The transformer options
     * @param array<int, array> $scenariosOfQuestions The scenarios of the questions indexed by question ID, see
     * SurveyCondition::getScenariosAndConditionsOfQuestions(): Subquestions have none
     * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
     * @return void
     */
    private function transformQuestions(
        $questionLookup,
        $questions,
        $options = [],
        array $scenariosOfQuestions = []
    ) {
        foreach ($questions as $questionModel) {
            // questions from the model relation may be different than from the transformed data
            // - so we use the lookup to get a reference to the required entity without needing to
            // - know its position in the output array
            // If we don't assign by reference here the, additions to $question will create a new array
            // - rather than modifying the original array
            $question = &$questionLookup[$questionModel->qid];

            $question['l10ns'] = $this->transformerQuestionL10ns->transformAll(
                $questionModel->questionl10ns,
                $options
            );

            $question['attributes'] = $this->transformerQuestionAttribute->transformAll(
                $this->questionService->getQuestionAttributes(
                    $questionModel->qid
                ),
                $options
            );
            $question['scenarios'] = $scenariosOfQuestions[(int) $questionModel->qid] ?? [];

            $question['conditiontext'] = $this->surveyCondition->getConditionText($questionModel);

            $question['showAssessmentValue'] = $questionModel->survey->isAssessments
                && $questionModel->getAllowAnswerOptions();

            if ($questionModel->subquestions) {
                $question['subquestions'] = $this->transformerQuestion->transformAll(
                    $questionModel->subquestions,
                    $options
                );

                $subQuestionLookup = $this->createCollectionLookup(
                    'qid',
                    $question['subquestions']
                );
                $this->transformQuestions(
                    $subQuestionLookup,
                    $questionModel->subquestions,
                    $options
                );
            }

            $question['answers'] = $this->transformerAnswer->transformAll(
                $questionModel->answers,
                $options
            );

            $answerLookup = $this->createCollectionLookup(
                'aid',
                $question['answers']
            );

            $this->transformAnswersL10n(
                $answerLookup,
                $questionModel->answers,
                $options
            );
        }
    }

    /**
     * Adds the language specific data of answer_l10ns to the answers array
     * @param array $answerLookup
     * @param array $answers
     * @param ?array $options
     * @return void
     */
    private function transformAnswersL10n(
        $answerLookup,
        $answers,
        $options = []
    ) {
        foreach ($answers as $answerModel) {
            $answer = &$answerLookup[$answerModel->aid];

            $answer['l10ns'] = $this->transformerAnswerL10ns->transformAll(
                $answerModel->answerl10ns,
                $options
            );
        }
    }

    /**
     * Create collection lookup
     *
     * Returns an array of entity references indexed by the specified key.
     *
     * @param string $key
     * @param array $entityArray
     * @return array Entity reference
     */
    private function createCollectionLookup($key, &$entityArray)
    {
        $output = [];
        foreach ($entityArray as &$entity) {
            if (is_array($entity) && isset($entity[$key])) {
                $output[$entity[$key]] = &$entity;
            }
        }
        return $output;
    }

    /**
     * Some survey settings are inherited from the survey group, so we need to
     * replace the inherited info ("I", "inherit" or "-1") with the real values.
     * This is a temporary solution until we display the inherit option
     * in the new UI.
     *
     * @param Survey $survey
     * @return Survey $survey
     */
    private function setInheritedBetaOptions(Survey $survey)
    {
        foreach (TransformerOutputSurveyDetail::AFFECTED_INHERITED_SETTINGS as $setting) {
            $intBasedSettings = ['questionindex', 'navigationdelay'];
            if (
                isset($survey->$setting)
                && (
                    $survey->$setting === 'I'
                    || $survey->$setting === 'inherit'
                    || (
                        in_array(
                            $setting,
                            $intBasedSettings
                        )
                        && $survey->$setting == '-1'
                    )
                )
            ) {
                if (property_exists($survey->oOptions, $setting)) {
                    $survey->$setting = $survey->oOptions->$setting;
                }
            }
        }
        return $survey;
    }

    /**
     * Transforms survey menu items and puts them into the main survey menus,
     * organized by their unique names.
     * @param array $menuLookup
     * @param array $menus
     * @param array $options
     * @return void
     */
    private function transformSurveyMenuItems(
        array $menuLookup,
        array $menus,
        array $options = []
    ) {
        foreach ($menus as $menuModel) {
            $menu = &$menuLookup[$menuModel['name']];

            $itemsLookup = $this->createCollectionLookup(
                'name',
                $menuModel['entries']
            );
            $menu['entries'] = $this->transformerOutputSurveyMenuItems->transformAll(
                $itemsLookup,
                $options
            );
        }
    }

    /**
     * Prepares the survey's theme settings, including the inherited values,
     * without the paths on the server.
     * @param array<array-key, mixed> $aThemeSettings Set to the theme settings, by attribute.
     * @param string $sTemplatePreview Set to the URL of the theme's preview image.
     * @param Survey $survey The survey whose theme settings are prepared.
     * @param-out array<array-key, mixed> $aThemeSettings
     * @param-out string $sTemplatePreview
     * @return void
     */
    private function transformThemeSettings(array &$aThemeSettings, string &$sTemplatePreview, $survey)
    {
        $themeConfiguration = TemplateConfiguration::getInstance(null, null, $survey->sid);
        // loads all information available for the theme including inheritance
        $themeData = $this->surveyThemeConfiguration->updateCommon($themeConfiguration, $survey->sid, $survey->gsid);
        // parse themeOptions to object
        if (is_string($themeData['aTemplateConfiguration']['options'])) {
            $themeData['aTemplateConfiguration']['options'] = json_decode($themeData['aTemplateConfiguration']['options']);
        }
        $aThemeSettings = $this->surveyThemeConfiguration->getSurveyThemeOptionsAttributes($themeData);
        // Paths on the server, for the classic theme options page only
        foreach ($aThemeSettings as &$attribute) {
            if (is_array($attribute)) {
                unset($attribute['resolvedOptionImagePaths']);
            }
        }
        unset($attribute);
        $sTemplatePreview = $themeConfiguration->getPreview(true);
    }
}
