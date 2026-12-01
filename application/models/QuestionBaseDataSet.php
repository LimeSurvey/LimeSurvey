<?php

use LimeSurvey\Datavalueobjects\GeneralOption;
use LimeSurvey\Datavalueobjects\SwitchOption;
use LimeSurvey\Datavalueobjects\FormElement;
use LimeSurvey\Models\Services\QuestionTypeRegistry;

/**
 * This is a base class to enable all question types to extend the general settings.
 * @TODO: Create an xml based solution to use external question type definitions as well
 */
abstract class QuestionBaseDataSet extends StaticModel
{
    private $iQuestionId;
    private $sQuestionType;
    private $sLanguage;
    private $oQuestion;

    public function __construct($iQuestionId)
    {
        $this->iQuestionId = $iQuestionId;
        $this->oQuestion = Question::model()->findByPk($iQuestionId);
    }

    /**
     * Returns a preformatted block of the general settings for the question editor. Only the settings listed in
     * the config.xml of the base question theme of the type are shown.
     *
     * @param int|null $iQuestionID the question, or null for a new question of the survey in the request
     * @param string|null $sQuestionType the question type code, or null for the type of the question
     * @param string|null $sLanguage the language, or null for the survey's base language
     * @param string|null $questionThemeName the question theme (not used)
     *
     * @return array<string, mixed> the general setting objects, indexed by setting name
     * @throws CException
     */
    public function getGeneralSettingsArray($iQuestionID = null, $sQuestionType = null, $sLanguage = null, $questionThemeName = null)
    {
        Yii::import('ext.GeneralOptionWidget.settings.*');
        if ($iQuestionID != null) {
            $this->oQuestion = Question::model()->findByPk($iQuestionID);
        } else {
            $iSurveyId = Yii::app()->request->getParam('sid') ??
                Yii::app()->request->getParam('surveyid') ??
                Yii::app()->request->getParam('surveyId');
            $this->oQuestion = $oQuestion = QuestionCreate::create($iSurveyId, $sQuestionType);
        }

        $this->sQuestionType = $sQuestionType == null ? $this->oQuestion->type : $sQuestionType;
        $this->sLanguage = $sLanguage == null ? $this->oQuestion->survey->language : $sLanguage;

        /*
        @todo Discussion:
        General options currently are
        - Question theme => this should have a separate advanced tab in my opinion
        - Question group
        - Mandatory switch
        - Save as default switch
        - Clear default switch (if default value record exists)
        - Relevance equation
        - Validation => this is clearly a logic function
        Better add to general options:
        - Hide Tip => VERY OFTEN asked for
        - Always hide question => if available
        */
        $generalOptions = [
            /*
            'question_template' => QuestionThemeGeneralOption::make(
                $this->oQuestion,
                $this->sQuestionType,
                $question_template
            ),*/
            'gid'             => GroupSelectorGeneralOption::make($this->oQuestion, $this->sLanguage),
            'other'           => new OtherGeneralOption($this->oQuestion),
            'mandatory'       => new MandatoryGeneralOption($this->oQuestion),
            'relevance'       => new RelevanceEquationGeneralOption($this->oQuestion),
            'encrypted'       => new EncryptionGeneralOption($this->oQuestion),
            'preg'            => new ValidationGeneralOption($this->oQuestion),
            'save_as_default' => new SaveAsDefaultGeneralOption($this->oQuestion)
        ];

        $userSetting = SettingsUser::getUserSettingValue('question_default_values_' . $this->sQuestionType);
        if ($userSetting !== null) {
            $generalOptions['clear_default'] = new ClearDefaultGeneralOption();
        }

        // load visible general settings from config.xml
        $sXmlFilePath = self::getBaseThemeConfigPath((string) $this->sQuestionType);
        if ($sXmlFilePath !== null && file_exists($sXmlFilePath)) {
            // load xml file
            $xml_config = simplexml_load_file($sXmlFilePath);
            $aXmlAttributes = json_decode(json_encode((array)$xml_config->generalattributes), true);
        }

        foreach ($generalOptions as $key => $generalOption) {
            if (
                (isset($aXmlAttributes['attribute']) && in_array($key, $aXmlAttributes['attribute']))
                || !isset($aXmlAttributes['attribute'])
            ) {
                $generalOptionsFiltered[$key] = $generalOption;
            };
        }

        return $generalOptionsFiltered;
    }

    /**
     * Returns the config.xml of the base question theme of a question type: The one in the theme folder a plugin
     * gives for its question type (see QuestionTypeRegistry), else the one in the core view folder of the type.
     *
     * @param string $questionType the question type code
     * @return string|null the absolute path of the config.xml, or null for a type without a theme folder
     */
    private static function getBaseThemeConfigPath(string $questionType): ?string
    {
        $themeFolder = (new QuestionTypeRegistry())->getImplementation($questionType)['themeFolder'] ?? null;
        if (is_string($themeFolder) && $themeFolder !== '') {
            return $themeFolder . '/config.xml';
        }
        $sFolderName = QuestionTemplate::getFolderName($questionType);
        if ($sFolderName === null) {
            return null;
        }
        return App()->getConfig('rootdir') . '/application/views/survey/questions/answer/' . $sFolderName . '/config.xml';
    }
}
