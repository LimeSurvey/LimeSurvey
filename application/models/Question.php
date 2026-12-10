<?php

/*
* LimeSurvey
* Copyright (C) 2013-2022 The LimeSurvey Project Team
* All rights reserved.
* License: GNU/GPL License v2 or later, see LICENSE.php
* LimeSurvey is free software. This version may have been modified pursuant
* to the GNU General Public License, and as distributed it includes or
* is derivative of works licensed under the GNU General Public License or
* other free or open source software licenses.
* See COPYRIGHT.php for copyright notices and details.
*
*/

use LimeSurvey\Models\Services\SurveyDetailService;

/**
 * Class Question
 *
 * @property integer $qid Question ID.
 * @property integer $sid Survey ID
 * @property integer $gid QuestionGroup ID where question is displayed
 * @property string $type
 * @property string $title Question Code
 * @property string $preg
 * @property string $other Other option enabled for question (Y/N)
 * @property string $mandatory Whether question is mandatory (Y/S/N)
 * @property string $encrypted Whether question is encrypted (Y/N)
 * @property string $question_theme_name
 * @property integer $question_order Question order in greoup
 * @property integer $parent_qid Questions parent question ID eg for subquestions
 * @property integer $scale_id  The scale ID
 * @property integer $same_default Saves if user set to use the same default value across languages in default options dialog ('Edit default answers')
 * @property string $relevance Questions relevance equation
 * @property string $modulename
 * @property integer $same_script Whether the same script should be used for all languages
 * @property integer|null $random_salt Fixed random number that gives the question its own random order of subquestions, see prepareRandomSalt()
 *
 * @property Survey $survey
 * @property QuestionGroup $group
 * @property Question $parent
 * @property Question[] $subquestions
 * @property QuestionAttribute[] $questionattributes NB! returns all QuestionAttribute Models for this QID regardless of the specified language
 * @property QuestionL10n[] $questionl10ns Question Languagesettings indexd by language code
 * @property string[] $quotableTypes Question types that can be used for quotas
 * @property Answer[] $answers
 * @property QuestionType $questionType
 * @property array $allSubQuestionIds QID-s of all question subquestions, empty array returned if no subquestions
 * @inheritdoc
 */
class Question extends LSActiveRecord
{
    public const QT_1_ARRAY_DUAL = '1'; // Array Dual scale
    public const QT_5_POINT_CHOICE = '5';
    public const QT_A_ARRAY_5_POINT = 'A'; // Array of 5 point choice questions
    public const QT_B_ARRAY_10_CHOICE_QUESTIONS = 'B'; // Array of 10 point choice questions
    public const QT_C_ARRAY_YES_UNCERTAIN_NO = 'C'; // ARRAY OF YES\No\gT("Uncertain") QUESTIONS
    public const QT_D_DATE = 'D';
    public const QT_E_ARRAY_INC_SAME_DEC = 'E';
    public const QT_F_ARRAY = 'F';
    public const QT_G_GENDER = 'G';
    public const QT_H_ARRAY_COLUMN = 'H';
    public const QT_I_LANGUAGE = 'I';
    public const QT_J_MAP = 'J';
    public const QT_K_MULTIPLE_NUMERICAL = 'K';
    public const QT_L_LIST = 'L';
    public const QT_M_MULTIPLE_CHOICE = 'M';
    public const QT_N_NUMERICAL = 'N';
    public const QT_O_LIST_WITH_COMMENT = 'O';
    public const QT_P_MULTIPLE_CHOICE_WITH_COMMENTS = 'P';
    public const QT_Q_MULTIPLE_SHORT_TEXT = 'Q';
    public const QT_R_RANKING = 'R';
    public const QT_S_SHORT_FREE_TEXT = 'S';
    public const QT_T_LONG_FREE_TEXT = 'T';
    public const QT_U_HUGE_FREE_TEXT = 'U';
    public const QT_X_TEXT_DISPLAY = 'X';
    public const QT_Y_YES_NO_RADIO = 'Y';
    public const QT_EXCLAMATION_LIST_DROPDOWN = '!';
    public const QT_VERTICAL_FILE_UPLOAD = '|';
    public const QT_ASTERISK_EQUATION = '*';
    public const QT_COLON_ARRAY_NUMBERS = ':';
    public const QT_SEMICOLON_ARRAY_TEXT = ';';

    public const ORDER_TYPES_SUBQUESTION = [
        self::QT_M_MULTIPLE_CHOICE,
        self::QT_P_MULTIPLE_CHOICE_WITH_COMMENTS,
        self::QT_R_RANKING,
    ];
    public const ORDER_TYPES_ANSWER = [
        self::QT_L_LIST,
        self::QT_EXCLAMATION_LIST_DROPDOWN,
        self::QT_O_LIST_WITH_COMMENT
    ];

    public const START_SORTING_VALUE = 1; //this is the start value for question_order

    public const DEFAULT_QUESTION_THEME = 'core';  // The question theme name to use when no theme is specified

    /** @var string $group_name Stock the active group_name for questions list filtering */
    public $group_name;
    public $gid;
    /** Default relevance **/
    public $relevance = '';
    /** Default same_script , avoid public break during update **/
    public $same_script = 0;

    /** The highest random salt, the limit of an integer column */
    public const MAX_RANDOM_SALT = 2147483647;

    /** @var integer|null The random salt, declared so the survey runtime works before the database update added the column */
    public $random_salt = null;

    /** @var QuestionTheme cached question theme*/
    private $relatedQuestionTheme;

    /** @var string|null The "Other" setting as loaded or last saved, see validateOtherNotUsedInConditions() */
    private $savedOther;

    /** @var string|null The type as loaded or last saved, see validateOtherNotUsedInConditions() */
    private $savedType;

    /** @var string[] The codes of the questions whose conditions use "Other", see validateOtherNotUsedInConditions() */
    private $otherConditionQuestionCodes = [];

    /**
     * @inheritdoc
     * @return Question
     */
    public static function model($className = __CLASS__)
    {
        /** @var self $model */
        $model = parent::model($className);
        return $model;
    }

    /** @inheritdoc */
    public function tableName()
    {
        return '{{questions}}';
    }

    /** @inheritdoc */
    public function primaryKey()
    {
        return 'qid';
    }

    /** @inheritdoc */
    public function relations()
    {
        return array(
            'survey' => array(self::BELONGS_TO, 'Survey', 'sid'),
            'group' => array(self::BELONGS_TO, 'QuestionGroup', 'gid', 'together' => true),
            'parent' => array(self::HAS_ONE, 'Question', array("qid" => "parent_qid")),
            'questionattributes' => array(self::HAS_MANY, 'QuestionAttribute', 'qid'),
            'questionl10ns' => array(self::HAS_MANY, 'QuestionL10n', 'qid', 'together' => true),
            'subquestions' => array(
                self::HAS_MANY,
                'Question',
                array('parent_qid' => 'qid'),
                'order' => 'subquestions.question_order ASC',
                'together' => false
            ),
            'conditions' => array(self::HAS_MANY, 'Condition', 'qid'),
            'answers' => array(self::HAS_MANY, 'Answer', 'qid'),
            // This relation will fail for non saved questions, which is often the case
            // when using question editor on create mode. Better use getQuestionTheme()
            'question_theme' => [self::HAS_ONE, 'QuestionTheme', ['question_type' => 'type', 'name' => 'question_theme_name']],
        );
    }

    /**
     * @inheritdoc
     * replace under condition $oQuestion->survey to use Survey::$findByPkCache
     */
    public function getRelated($name, $refresh = false, $params = array())
    {
        if ($name == 'survey' && !$refresh && empty($params)) {
            return Survey::model()->findByPk($this->sid);
        }
        return parent::getRelated($name, $refresh, $params);
    }

    /**
     * @inheritdoc
     * TODO: make it easy to read (if possible)
     */
    public function rules()
    {
        /* Basic rules */
        $aRules = array(
            array('title', 'required', 'on' => 'update, insert, saveall', 'message' => gT('The question code is mandatory.', 'unescaped')),
            array('title', 'length', 'min' => 1, 'max' => 20, 'on' => 'update, insert, saveall'),
            array('qid,sid,gid,parent_qid', 'numerical', 'integerOnly' => true),
            array('qid', 'unique', 'message' => sprintf(gT("Question id (qid) : '%s' is already in use."), $this->qid)), // Still needed ?
            array('other', 'in', 'range' => array('Y', 'N'), 'allowEmpty' => true),
            array('mandatory', 'in', 'range' => array('Y', 'S', 'N'), 'allowEmpty' => true),
            array('encrypted', 'in', 'range' => array('Y', 'N'), 'allowEmpty' => true),
            array('question_order', 'numerical', 'integerOnly' => true, 'allowEmpty' => true),
            array('scale_id', 'numerical', 'integerOnly' => true, 'allowEmpty' => true),
            array('same_default', 'numerical', 'integerOnly' => true, 'allowEmpty' => true),
            array('type', 'length', 'min' => 1, 'max' => 1),
            array('relevance', 'LSYii_FilterValidator', 'filter' => 'trim', 'skipOnEmpty' => true),
            array('preg', 'safe'),
            array('modulename', 'length', 'max' => 255),
            array('same_script', 'numerical', 'integerOnly' => true, 'allowEmpty' => true),
        );
        /* Filtering */
        /* other must be no when other is not allowed */
        $aRules[] = array('other', 'filter', 'filter' => function ($value) {
            if ($this->getAllowOther()) {
                return $value;
            }
            return 'N';
        });
        /* After the filter: "Other" can't be switched off while conditions use it */
        $aRules[] = array('other', 'validateOtherNotUsedInConditions');
        /* Don't save empty or 'core' question theme name */
        $aRules[] = ['question_theme_name', 'filter', 'filter' =>  [$this, 'questionThemeNameValidator']];
        /* Specific rules to avoid collapse with column name in database */
        if ($this->parent_qid) {
            /* Subquestion specific rules */
            /* unicity of title by scale */
            $aRules[] = array(
                'title',
                'unique',
                'caseSensitive' => false,
                'criteria' => array(
                    'condition' => 'sid=:sid AND parent_qid=:parent_qid and scale_id=:scale_id',
                    'params' => array(
                        ':sid' => $this->sid,
                        ':parent_qid' => $this->parent_qid,
                        ':scale_id' => $this->scale_id
                    )
                ),
                'message' => gT('Subquestion codes must be unique.'),
                'except' => 'saveall'
            );
            /* Disallow other title if question allow other */
            $oParentQuestion = Question::model()->findByPk(array("qid" => $this->parent_qid));
            if ($oParentQuestion->other == "Y") {
                $aRules[] = array(
                    'title',
                    'LSYii_CompareInsensitiveValidator',
                    'compareValue' => 'other',
                    'operator' => '!=',
                    'message' => sprintf(gT("'%s' can not be used if the 'Other' option for this question is activated."), "other"),
                    'except' => 'archiveimport'
                );
            }
            /* #14495: comment suffix can't be used with P Question */
            if ($oParentQuestion->type == "P") {
                $aRules[] = array('title', 'match', 'pattern' => '/comment$/', 'not' => true, 'message' => gT("'comment' suffix can not be used with multiple choice with comments."));
            }
        } else {
            /* Question specific rules*/
            if ($this->getHasOtherSubquestions()) {
                // Disallow other if sub question have 'other' for title
                $aRules[] = array('other', 'compare', 'compareValue' => 'Y', 'operator' => '!=', 'message' => sprintf(gT("'%s' can not be used if the 'Other' option for this question is activated."), 'other'));
            }
        }
        if (!empty($this->survey) && $this->survey->isActive) {
            $aRules = array_merge($aRules, $this->rulesForActiveSurvey());
        }
        /* When question exist and are already set with title, allow keep bad title */
        if (!$this->isNewRecord) {
            $oActualValue = Question::model()->findByPk(array("qid" => $this->qid));
            if ($oActualValue && $oActualValue->title == $this->title) {
                /* We don't change title, then don't put rules on title */
                /* We don't want to broke existing survey,  We only disallow to set it or update it according to this value */
                return $aRules;
            }
        }
        /**
         * Question was new or title was updated : we add minor rules.
         * This rules don't broke DB, only potential “ExpressionScript Engine” issue.
         * usage of 'archiveimport' scenaruio for import LSA (survey archive) file
         **/
        if (empty($this->parent_qid)) {
            /* Unicity for ExpressionManager */
            $aRules[] = array(
                'title',
                'unique',
                'caseSensitive' => true,
                'criteria' => array(
                    'condition' => 'sid=:sid AND parent_qid=0',
                    'params' => array(
                        ':sid' => $this->sid
                    )
                ),
                'message' => gT('Question codes must be unique.'),
                'except' => 'archiveimport'
            );
            /* ExpressionManager basic rule */
            $aRules[] = array(
                'title',
                'match',
                'pattern' => '/^[a-z,A-Z][[:alnum:]]*$/',
                'message' => gT('Question codes must start with a letter and may only contain alphanumeric characters.'),
                'except' => 'archiveimport'
            );
            /* ExpressionManager reserved word (partial) */
            $aRules[] = array(
                'title',
                'in',
                'not' => true,
                'range' => array(
                    'LANG',
                    'SID', // Global var
                    'SAVEDID',
                    'TOKEN', // current survey related var
                    'QID',
                    'GID',
                    'SGQ', // current question related var
                    'self',
                    'that',
                    'this', // EM reserved variables
                    /* Standard replacement fields (getStandardsReplacementFields): They take precedence over question codes in ExpressionManager */
                    'ACTIVE','ADMINEMAIL','ADMINNAME','DATESTAMP','EXPIRY',
                    'MOVENEXTBUTTON','MOVEPREVBUTTON','NAVIGATOR','NUMBEROFGROUPS','NUMBEROFQUESTIONS',
                    'PERCENTCOMPLETE','PRIVACYHEADING','PRIVACYMESSAGE','SURVEYCONTACT','SURVEYDESCRIPTION',
                    'SURVEYFORMAT','SURVEYLANGUAGE','SURVEYNAME','SURVEYRESOURCESURL','TEMPLATEURL',
                    'URL','WELCOME',
                ),
                'message' => sprintf(gT("Code: '%s' is a reserved word."), $this->title), // Usage of {attribute} need attributeLabels, {value} never exist in message
                'except' => 'archiveimport'
            );
        } else {
            $aRules[] = array(
                'title',
                'compare',
                'compareValue' => 'time',
                'operator' => '!=',
                'message' => gT("'time' is a reserved word and can not be used for a subquestion."),
                'except' => 'archiveimport'
            );
            $aRules[] = array(
                'title',
                'match',
                'pattern' => '/^[a-zA-Z0-9]*$/',
                'message' => gT('Subquestion codes may only contain alphanumeric characters.'),
                'except' => 'archiveimport'
            );
        }
        return $aRules;
    }

    /**
     * return rules specific for activated survey
     * @return array
     */
    private function rulesForActiveSurvey()
    {
        $aRules = array();
        /* can not update group */
        $aRules[] = array('gid', 'LSYii_DisableUpdateValidator');
        return $aRules;
    }

    /**
     * Rewrites sort order for questions in a group
     *
     * @static
     * @access public
     * @param int $gid
     * @param int $surveyid
     * @return void
     */
    public static function updateSortOrder($gid, $surveyid)
    {
        $questions = self::model()->findAllByAttributes(
            array('gid' => $gid, 'sid' => $surveyid, 'parent_qid' => 0),
            array('order' => 'question_order')
        );
        $p = 0;
        foreach ($questions as $question) {
            $question->question_order = $p;
            $question->save();
            $p++;
        }
    }


    /**
     * Fix sort order for questions in a group (or, for a given parent question and
     * scale, its subquestions). All matching questions will be assigned a sequential
     * question order, starting at the specified value, ordered by their current
     * question_order and using the question code (title) as a tiebreaker for
     * questions that currently share the same question_order.
     *
     * @param int $gid
     * @param int $startingOrder the starting question order.
     * @param int $parentQid 0 for top-level questions, or a question's qid to
     *            reorder its subquestions instead.
     * @param int|null $scaleId restrict to this scale_id; null to not filter by it,
     *            matching this method's original (top-level questions only) behavior.
     */
    public function updateQuestionOrder($gid, $startingOrder = 1, $parentQid = 0, $scaleId = null)
    {
        $criteria = array(':gid' => $gid, ':parent_qid' => $parentQid);
        $condition = 'gid=:gid AND parent_qid=:parent_qid';
        if ($scaleId !== null) {
            $condition .= ' AND scale_id=:scale_id';
            $criteria[':scale_id'] = $scaleId;
        }

        $data = Yii::app()->db->createCommand()->select('qid')
            ->where($condition, $criteria)
            ->order('question_order, title ASC')
            ->from('{{questions}}')
            ->query();

        $position = intval($startingOrder);
        foreach ($data->readAll() as $row) {
            Yii::app()->db->createCommand()->update(
                $this->tableName(),
                array('question_order' => $position),
                'qid=' . $row['qid']
            );
            $position++;
        }
    }

    /**
     * This function returns an array of the advanced attributes for the particular question
     * including their values set in the database
     *
     * @param string|null $sLanguage If you give a language then only the attributes for that language are returned
     * @param string|null $sQuestionThemeOverride   Name of the question theme to use instead of the question's current theme
     * @return array
     */
    public function getAdvancedSettingsWithValues($sLanguage = null, $sQuestionThemeOverride = null)
    {
        $questionAttributeHelper = new LimeSurvey\Models\Services\QuestionAttributeHelper();
        $aAttributes = $questionAttributeHelper->getQuestionAttributesWithValues($this, $sLanguage, $sQuestionThemeOverride, true);
        return $aAttributes;
    }

//    /**
//     * TODO: replace this function call by $oSurvey->questions defining a relation in SurveyModel
//     * @param integer $sid
//     * @param integer $gid
//     * @return CDbDataReader
//     */
//    public function getQuestions($sid, $gid)
//    {
//        return Yii::app()->db->createCommand()
//            ->select()
//            ->from(self::tableName())
//            ->where(array('and', 'sid=:sid', 'gid=:gid', 'parent_qid=0'))
//            ->order('question_order asc')
//            ->bindParam(":sid", $sid, PDO::PARAM_INT)
//            ->bindParam(":gid", $gid, PDO::PARAM_INT)
//            //->bindParam(":language", $language, PDO::PARAM_STR)
//            ->query();
//    }

    /**
     * Decodes the stored value of a ranking question (a JSON array of ranked
     * subquestion codes, rank 1 first) into a list of code strings, or null if
     * it isn't one.
     *
     * Integer codes are accepted and returned as strings. Anything else that is
     * not a non-empty JSON array of strings or integers (invalid JSON, an
     * object, an empty array, or floats, booleans, nulls, nested arrays or
     * objects as elements) returns null, so it never reaches ranking or
     * subquestion-title resolution.
     *
     * @param mixed $rawValue The raw ranking column value
     * @return string[]|null
     */
    public static function decodeRankedCodes($rawValue)
    {
        if (!is_string($rawValue) || $rawValue === '') {
            return null;
        }
        // Not decoded as associative arrays, so a JSON object stays a stdClass and is rejected below.
        $decoded = json_decode($rawValue);
        if (!is_array($decoded) || $decoded === []) {
            return null;
        }
        foreach ($decoded as $index => $code) {
            if (is_int($code)) {
                $decoded[$index] = (string) $code;
            } elseif (!is_string($code)) {
                return null;
            }
        }
        return $decoded;
    }

    /**
     * Returns the item texts of all ranking questions of a survey in one
     * language, as [ranking question qid][item code] => item text.
     *
     * Ranking items are subquestions; exports use this to resolve ranked codes
     * to their texts the same way as answer options.
     *
     * @param int $surveyId
     * @param string $language
     * @return array<int, array<string, string>>
     */
    public static function getRankingItemTexts($surveyId, $language)
    {
        $rows = Yii::app()->db->createCommand()
            ->select('sq.parent_qid, sq.title, l10n.question')
            ->from('{{questions}} sq')
            ->join('{{questions}} q', 'q.qid = sq.parent_qid')
            ->join('{{question_l10ns}} l10n', 'l10n.qid = sq.qid')
            ->where(
                'q.sid = :sid AND q.type = :type AND l10n.language = :language',
                [':sid' => (int) $surveyId, ':type' => self::QT_R_RANKING, ':language' => $language]
            )
            ->queryAll();
        $texts = [];
        foreach ($rows as $row) {
            $texts[(int) $row['parent_qid']][$row['title']] = $row['question'];
        }
        return $texts;
    }

    /**
     * Return the key=>value answer for a given $qid
     *
     * @staticvar array $questionCache
     * @param integer $parent_qid
     * @param string $title
     * @param string $sLanguage
     * @param integer $iScaleID
     * @return string|null The answer text
     */
    public function getQuestionFromTitle($parent_qid, $title, $sLanguage, $iScaleID = 0)
    {
        static $questionCache = array();

        if (
            array_key_exists($parent_qid, $questionCache)
            && array_key_exists($title, $questionCache[$parent_qid])
            && array_key_exists($sLanguage, $questionCache[$parent_qid][$title])
            && array_key_exists($iScaleID, $questionCache[$parent_qid][$title][$sLanguage])
        ) {
            // We have a hit :)
            return $questionCache[$parent_qid][$title][$sLanguage][$iScaleID];
        } else {
            $aQuestion = Question::model()->findByAttributes(array('parent_qid' => $parent_qid, 'title' => $title, 'scale_id' => $iScaleID));
            if (is_null($aQuestion)) {
                return null;
            }
            if (!isset($aQuestion->questionl10ns[$sLanguage])) {
                Yii::log("QuestionL10n record missing for language \"{$sLanguage}\" and qid {$aQuestion->qid}", 'warning', 'application.models.Question.getQuestionFromTitle');
                return null;
            }
            $questionCache[$parent_qid][$title][$sLanguage][$iScaleID] = $aQuestion->questionl10ns[$sLanguage]->question;
            return $questionCache[$parent_qid][$title][$sLanguage][$iScaleID];
        }
    }

    /**
     * Delete a bunch of questions in one go, including their subquestions, answers, default values
     * and the texts (l10ns) of all of them
     *
     * @param int|int[] $questionsIds
     * @return void
     */
    public static function deleteAllById($questionsIds)
    {
        if (!is_array($questionsIds)) {
            $questionsIds = array($questionsIds);
        }
        $db = Yii::app()->db;

        // The texts are deleted first, the subqueries need the questions, answers and default values they belong to
        $subquestionIdsSql = $db->createCommand()
            ->select('qid')
            ->from(Question::model()->tableName())
            ->where(array('in', 'parent_qid', $questionsIds))
            ->getText();
        $answerIdsSql = $db->createCommand()
            ->select('aid')
            ->from(Answer::model()->tableName())
            ->where(array('in', 'qid', $questionsIds))
            ->getText();
        $defaultValueIdsSql = $db->createCommand()
            ->select('dvid')
            ->from(DefaultValue::model()->tableName())
            ->where(array('in', 'qid', $questionsIds))
            ->getText();
        $db->createCommand()->delete(
            QuestionL10n::model()->tableName(),
            array('or', array('in', 'qid', $questionsIds), "qid IN ($subquestionIdsSql)")
        );
        $db->createCommand()->delete(AnswerL10n::model()->tableName(), "aid IN ($answerIdsSql)");
        $db->createCommand()->delete(DefaultValueL10n::model()->tableName(), "dvid IN ($defaultValueIdsSql)");

        Yii::app()->db->createCommand()->delete(Condition::model()->tableName(), array('in', 'qid', $questionsIds));
        Yii::app()->db->createCommand()->delete(QuestionAttribute::model()->tableName(), array('in', 'qid', $questionsIds));
        Yii::app()->db->createCommand()->delete(Answer::model()->tableName(), array('in', 'qid', $questionsIds));
        Yii::app()->db->createCommand()->delete(Question::model()->tableName(), array('in', 'parent_qid', $questionsIds));
        Yii::app()->db->createCommand()->delete(Question::model()->tableName(), array('in', 'qid', $questionsIds));
        Yii::app()->db->createCommand()->delete(DefaultValue::model()->tableName(), array('in', 'qid', $questionsIds));
        Yii::app()->db->createCommand()->delete(QuotaMember::model()->tableName(), array('in', 'qid', $questionsIds));
        SurveyURLParameter::removeTargetQuestions($questionsIds);
    }

    /**
     * Deletes a question and ALL its relations (subquestions, answers, etc, etc)
     * @return bool
     * @throws CDbException
     */
    public function delete()
    {
        $ids = array_merge([$this->qid], $this->allSubQuestionIds);
        $qidsCriteria = (new CDbCriteria())->addInCondition('qid', $ids);

        self::model()->deleteAll((new CDbCriteria())->addInCondition('parent_qid', $ids));
        QuestionAttribute::model()->deleteAll($qidsCriteria);
        QuestionL10n::model()->deleteAll($qidsCriteria);
        QuotaMember::model()->deleteAll($qidsCriteria);
        Condition::model()->deleteAll($qidsCriteria);
        SurveyURLParameter::removeTargetQuestions($ids);

        // delete defaultvalues and defaultvalueL10ns
        $oDefaultValues = DefaultValue::model()->findAll((new CDbCriteria())->addInCondition('qid', $ids));
        foreach ($oDefaultValues as $defaultvalue) {
            DefaultValue::model()->deleteAll('dvid = :dvid', array(':dvid' => $defaultvalue->dvid));
            DefaultValueL10n::model()->deleteAll('dvid = :dvid', array(':dvid' => $defaultvalue->dvid));
        }

        $this->deleteAllAnswers();
        $this->removeFromLastVisited();

        if (parent::delete()) {
            Question::model()->updateQuestionOrder($this->gid);
            if (!empty($this->sid)) {
                (new SurveyDetailService())->touchSurveyLastModified((int) $this->sid);
            }
            return true;
        }
        return false;
    }

    /**
     * remove question from lastVisited
     */
    public function removeFromLastVisited()
    {
        $oCriteria = new CDbCriteria();
        $oCriteria->compare('stg_name', 'last_question');
        $oCriteria->compare('stg_value', $this->qid);
        SettingsUser::model()->deleteAll($oCriteria);
    }

    /**
     * Delete all subquestions that belong to this question.
     *
     * @param ?array $exceptIds Don't delete subquestions with these ids.
     * @return void
     */
    public function deleteAllSubquestions($exceptIds = [])
    {
        $ids = !empty($exceptIds)
            ? array_diff($this->allSubQuestionIds, $exceptIds)
            : $this->allSubQuestionIds;

        $questions = Question::model()->findAll((new CDbCriteria())->addInCondition('qid', $ids));
        foreach ($questions as $question) {
            $question->delete();
        }
    }

    /**
     * Delete all question and its subQuestion Answers
     * @param array $exceptIds Don't delete answers with these ids.
     * @return void
     */
    public function deleteAllAnswers(array $exceptIds = [])
    {
        $ids = array_merge([$this->qid], $this->allSubQuestionIds);
        $qidsCriteria = (new CDbCriteria())->addInCondition('qid', $ids);
        $qidsCriteria->addNotInCondition('aid', $exceptIds);
        $answers = Answer::model()->findAll($qidsCriteria);
        if (!empty($answers)) {
            foreach ($answers as $answer) {
                $answerId = $answer->aid;
                if ($answer->delete()) {
                    AnswerL10n::model()->deleteAllByAttributes(['aid' => $answerId]);
                }
            }
        }
    }

    /**
     * TODO: replace it everywhere by Answer::model()->findAll([Criteria Object])
     * @param string $fields
     * @param mixed $condition
     * @param string|false $orderby
     * @return array
     */
    public function getQuestionsForStatistics($fields, $condition, $orderby = false)
    {
        if ($orderby === false) {
            $oQuestions = Question::model()->with('questionl10ns')->findAll(array('condition' => $condition));
        } else {
            $oQuestions = Question::model()->with('questionl10ns')->findAll(array('condition' => $condition, 'order' => $orderby));
        }
        $arr = array();
        foreach ($oQuestions as $key => $question) {
            $arr[$key] = array_merge($question->attributes, current($question->questionl10ns)->attributes);
        }
        return $arr;
    }

    /**
     * @param integer $surveyid
     * @param string $language
     * @return Question[]
     */
    public function getQuestionList($surveyid)
    {
        return Question::model()
            ->with('group')
            ->findAll(
                array(
                    'condition' => 't.sid=:sid',
                    /* table name not needed , see #17777 */
                    'order'     => 'group_order,question_order',
                    'params'    => array(':sid' => $surveyid)
                )
            );
    }

    /**
     * This function return the class by question type
     * @param string question type
     * @return string Question class to be added to the container
     *
     * Maybe move class in typeList ?
     * //TODO move to QuestionType
     */
    public static function getQuestionClass($sType)
    {
        switch ($sType) {
            case Question::QT_1_ARRAY_DUAL:
                return 'array-flexible-dual-scale';
            case Question::QT_5_POINT_CHOICE:
                return 'choice-5-pt-radio';
            case Question::QT_A_ARRAY_5_POINT:
                return 'array-5-pt';
            case Question::QT_B_ARRAY_10_CHOICE_QUESTIONS:
                return 'array-10-pt';
            case Question::QT_C_ARRAY_YES_UNCERTAIN_NO:
                return 'array-yes-uncertain-no';
            case Question::QT_D_DATE:
                return 'date';
            case Question::QT_E_ARRAY_INC_SAME_DEC:
                return 'array-increase-same-decrease';
            case Question::QT_F_ARRAY:
                return 'array-flexible-row';
            case Question::QT_G_GENDER:
                return 'gender';
            case Question::QT_H_ARRAY_COLUMN:
                return 'array-flexible-column';
            case Question::QT_I_LANGUAGE:
                return 'language';
            case Question::QT_J_MAP:
                return 'map';
            case Question::QT_K_MULTIPLE_NUMERICAL:
                return 'numeric-multi';
            case Question::QT_L_LIST:
                return 'list-radio';
            case Question::QT_M_MULTIPLE_CHOICE:
                return 'multiple-opt';
            case Question::QT_N_NUMERICAL:
                return 'numeric';
            case Question::QT_O_LIST_WITH_COMMENT:
                return 'list-with-comment';
            case Question::QT_P_MULTIPLE_CHOICE_WITH_COMMENTS:
                return 'multiple-opt-comments';
            case Question::QT_Q_MULTIPLE_SHORT_TEXT:
                return 'multiple-short-txt';
            case Question::QT_R_RANKING:
                return 'ranking';
            case Question::QT_S_SHORT_FREE_TEXT:
                return 'text-short';
            case Question::QT_T_LONG_FREE_TEXT:
                return 'text-long';
            case Question::QT_U_HUGE_FREE_TEXT:
                return 'text-huge';
            case Question::QT_X_TEXT_DISPLAY:
                return 'boilerplate';
            case Question::QT_Y_YES_NO_RADIO:
                return 'yes-no';
            case Question::QT_EXCLAMATION_LIST_DROPDOWN:
                return 'list-dropdown';
            case Question::QT_COLON_ARRAY_NUMBERS:
                return 'array-multi-flexi';
            case Question::QT_SEMICOLON_ARRAY_TEXT:
                return 'array-multi-flexi-text';
            case Question::QT_VERTICAL_FILE_UPLOAD:
                return 'upload-files';
            case Question::QT_ASTERISK_EQUATION:
                return 'equation';
            default:
                return 'generic_question'; // fallback
        };
    }


    public function getbuttons()
    {
        $url         = App()->createUrl("questionAdministration/view/surveyid/$this->sid/gid/$this->gid/qid/$this->qid");
        $previewUrl  = Yii::app()->createUrl("survey/index/action/previewquestion/sid/");
        $previewUrl .= '/' . $this->sid . '/gid/' . $this->gid . '/qid/' . $this->qid;
        $editurl     = Yii::app()->createUrl("questionAdministration/edit/questionId/$this->qid/tabOverviewEditor/editor");

        $permission_edit_question = Permission::model()->hasSurveyPermission($this->sid, 'surveycontent', 'update');
        $permission_summary_question = Permission::model()->hasSurveyPermission($this->sid, 'surveycontent', 'read');
        $permission_delete_question = Permission::model()->hasSurveyPermission($this->sid, 'surveycontent', 'delete');

        $dropdownItems = [];
        $dropdownItems[] = [
            'title'            => gT('Edit question'),
            'iconClass'        => 'ri-pencil-fill',
            'url'              => $editurl,
            'enabledCondition' => $permission_edit_question
        ];
        $dropdownItems[] = [
            'title'            => gT('Question preview'),
            'iconClass'        => 'ri-eye-fill',
            'linkClass'        => 'open-preview',
            'linkAttributes'   => [
                'data-bs-toggle' => 'tooltip',
                'aria-data-url' => $previewUrl,
                'aria-data-sid' => $this->sid,
                'aria-data-gid' => $this->gid,
                'aria-data-qid' => $this->qid,
                'aria-data-language' => $this->survey->language
            ]
        ];
        $dropdownItems[] = [
            'title'            => gT('Question summary'),
            'iconClass'        => 'ri-list-unordered',
            'url'              => $url,
            'enabledCondition' => $permission_summary_question,
            'linkAttributes'   => [
                'data-bs-toggle' => 'tooltip',
            ]
        ];

        $oSurvey = Survey::model()->findByPk($this->sid);
        $surveyIsNotActive = $oSurvey->active !== 'Y';
        $dropdownItems[] = [
            'title'            => gT('Delete question'),
            'iconClass'        => 'ri-delete-bin-fill text-danger',
            'enabledCondition' => $surveyIsNotActive && $permission_delete_question,
            'linkAttributes'   => [
                'data-bs-toggle' => 'tooltip',
                'onclick' => '$.fn.bsconfirm("'
                    . CHtml::encode(gT("Deleting will also delete any answer options and subquestions it includes. Are you sure you want to continue?"))
                    . '", {"confirm_ok": "'
                    . gT("Delete")
                    . '", "confirm_cancel": "'
                    . gT("Cancel")
                    . '"}, function() {'
                    . convertGETtoPOST(Yii::app()->createUrl("questionAdministration/delete/", ["qid" => $this->qid]))
                    . "});"
            ]
        ];

        return App()->getController()->widget(
            'ext.admin.grid.GridActionsWidget.GridActionsWidget',
            ['dropdownItems' => $dropdownItems],
            true
        );
    }

    public function getMandatoryIcon()
    {
        if ($this->type != Question::QT_X_TEXT_DISPLAY && $this->type != Question::QT_VERTICAL_FILE_UPLOAD) {
            if ($this->mandatory == "Y") {
                $sIcon = '<span class="ri-star-fill text-danger"></span>';
            } elseif ($this->mandatory == "S") {
                $sIcon = '<span class="ri-star-fill text-danger"> ' . gT('Soft') . '</span>';
            } else {
                $sIcon = '<span></span>';
            }
        } else {
            $sIcon = '<span class="ri-forbid-2-line text-danger" data-bs-toggle="tooltip" title="' . gT('Not relevant for this question type') . '"></span>';
        }
        return $sIcon;
    }

    /**
     * Return other icon according to state
     * @return boolean
     */
    public function getOtherIcon()
    {
        if ($this->getAllowOther()) {
            $sIcon = ($this->other === "Y") ? '<span class="ri-record-circle-line"></span>' : '<span></span>';
        } else {
            $sIcon = '<span class="ri-forbid-2-line text-danger" data-bs-toggle="tooltip" title="' . gT('Not relevant for this question type') . '"></span>';
        }
        return $sIcon;
    }


    /**
     * Return if question allow other
     * @return boolean
     */
    public function getAllowOther()
    {
        return (
            !$this->parent_qid
            && $this->getQuestionType()->other
        );
    }

    /**
     * Return if question has managed subquestions
     * usage in rules : allow set other even if existing subquestions 'other' exist (but deleted after)
     * @return boolean
     */
    public function getAllowSubquestions()
    {
        return (
            !$this->parent_qid
            && $this->getQuestionType()->subquestions
        );
    }

    /**
     * Return true if the question type supports answer options
     * @return boolean
     */
    public function getAllowAnswerOptions()
    {
        return (
            !$this->parent_qid
            && $this->getQuestionType()->answerscales > 0
        );
    }

    /**
     * Get an new title/code for a question
     * @param integer $index base for question code (example : inde of question when survey import)
     * @return string|null : new title, null if impossible
     */
    public function getNewTitle($index = 0)
    {
        $sOldTitle = $this->title;
        if ($this->validate(array('title'))) {
            return $sOldTitle;
        }
        /* Maybe it's an old invalid title : try to fix it */
        $sNewTitle = preg_replace("/[^A-Za-z0-9]/", '', $sOldTitle);
        if (is_numeric(substr($sNewTitle, 0, 1))) {
            $sNewTitle = 'q' . $sNewTitle;
        }
        $this->title = $sNewTitle;
        /* Maybe there are another question with same title try to fix it 10 times */
        $attempts = 0;
        while (!$this->validate(array('title'))) {
            $rand = mt_rand(0, 1024);
            $sNewTitle = 'q' . $index . 'r' . $rand;
            $this->title = $sNewTitle;
            $attempts++;
            if ($attempts > 10) {
                $this->addError('title', 'Failed to resolve question code problems after 10 attempts.');
                return null;
            }
        }
        return $sNewTitle;
    }

    /*public function language($sLanguage)
    {
        $this->with(
            array(
                'questionl10ns'=>array('condition'=>"language='".$sLanguage."'"),
                'group'=>array('condition'=>"language='".$sLanguage."'")
            )
        );
        return $this;
    }*/

    public function getQuestionListColumns()
    {
        return array(
            array(
                'id' => 'id',
                'class' => 'CCheckBoxColumn',
                'selectableRows' => '100',
            ),
            array(
                'header' => gT('Question ID'),
                'name' => 'question_id',
                'value' => '$data->qid',
            ),
            array(
                'header' => gT("Group / Question order"),
                'name' => 'question_order',
                'value' => '$data->group->group_order ." / ". $data->question_order',
            ),
            array(
                'header' => gT('Code'),
                'name' => 'title',
                'value' => '$data->title',
                'htmlOptions' => array('class' => ''),
            ),
            array(
                'header' => gT('Question'),
                'name' => 'question',
                'value' => 'array_key_exists($data->survey->language, $data->questionl10ns) ? viewHelper::flatEllipsizeText($data->questionl10ns[$data->survey->language]->question,true,0) : ""',
                'htmlOptions' => array('class' => ''),
            ),
            array(
                'header' => gT('Question type'),
                'name' => 'type',
                'type' => 'raw',
                'value' => 'gT($data->question_theme->title) . (YII_DEBUG ? " <em>{$data->type}</em>" : "")',
                'htmlOptions' => array('class' => ''),
            ),

            array(
                'header' => gT('Group'),
                'name' => 'group',
                'value' => '$data->group->questiongroupl10ns[$data->survey->language]->group_name',
            ),

            array(
                'header' => gT('Mandatory'),
                'type' => 'raw',
                'name' => 'mandatory',
                'value' => '$data->mandatoryIcon',
                'htmlOptions' => array('class' => 'text-center'),
            ),

            array(
                'header' => gT('Other'),
                'type' => 'raw',
                'name' => 'other',
                'value' => '$data->otherIcon',
                'htmlOptions' => array('class' => 'text-center'),
            ),
            array(
                'header' => gT('Action'),
                'name' => 'actions',
                'type' => 'raw',
                'value' => '$data->buttons',
                'headerHtmlOptions' => ['class' => 'ls-sticky-column'],
                'htmlOptions'       => ['class' => 'text-center button-column ls-sticky-column'],
            ),
        );
    }

    public function search()
    {
        $pageSize = Yii::app()->user->getState('pageSize', Yii::app()->params['defaultPageSize']);

        $sort = new CSort();
        $sort->attributes = array(
            'question_id' => array(
                'asc' => 't.qid asc',
                'desc' => 't.qid desc',
            ),
            'question_order' => array(
                'asc' => 'g.group_order asc, t.question_order asc, t.title asc',
                'desc' => 'g.group_order desc,t.question_order desc, t.title desc',
            ),
            'title' => array(
                'asc' => 't.title asc',
                'desc' => 't.title desc',
            ),
            'question' => array(
                'asc' => 'ql10n.question asc',
                'desc' => 'ql10n.question desc',
            ),

            'group' => array(
                'asc' => 'g.gid asc',
                'desc' => 'g.gid desc',
            ),

            'mandatory' => array(
                'asc' => 't.mandatory asc',
                'desc' => 't.mandatory desc',
            ),

            'encrypted' => array(
                'asc' => 't.encrypted asc',
                'desc' => 't.encrypted desc',
            ),

            'other' => array(
                'asc' => 't.other asc',
                'desc' => 't.other desc',
            ),
        );

        $sort->defaultOrder = array(
            'question_order' => CSort::SORT_ASC,
        );

        $criteria = new LSDbCriteria();
        $criteria->compare("t.sid", $this->sid, false, 'AND');
        $criteria->compare("t.parent_qid", 0, false, 'AND');
        //$criteria->group = 't.qid, t.parent_qid, t.sid, t.gid, t.type, t.title, t.preg, t.other, t.mandatory, t.question_order, t.scale_id, t.same_default, t.relevance, t.modulename, t.encrypted';
        $criteria->with = [
            'group' => ['alias' => 'g'],
            'questionl10ns' => ['alias' => 'ql10n', 'condition' => "language='" . $this->survey->language . "'"],
            'question_theme' => ['alias' => 'qt']
        ];

        if (!empty($this->title)) {
            $criteria2 = new LSDbCriteria();
            $criteria2->compare('t.title', $this->title, true, 'OR');
            $criteria2->compare('ql10n.question', $this->title, true, 'OR');
            $criteria2->compare('t.type', $this->title, true, 'OR');
            $criteria2->compare('qt.description', $this->title, true, 'OR');
            /* search exact qid and make sure it's a numeric */
            if (is_numeric($this->title)) {
                $criteria2->compare('t.qid', $this->title, false, 'OR');
            }
            $criteria->mergeWith($criteria2, 'AND');
        }

        /* make sure gid is a numeric */
        if ($this->gid != '' and is_numeric($this->gid)) {
            $criteria->compare('g.gid', $this->gid, false, 'AND');
        }

        $dataProvider = new CActiveDataProvider('Question', array(
            'criteria' => $criteria,
            'sort' => $sort,
            'pagination' => array(
                'pageSize' => $pageSize,
            ),
        ));
        return $dataProvider;
    }

    /** @inheritdoc */
    public function scopes()
    {
        return array(
            'primary' => array('condition' => "parent_qid = 0"),
        );
    }

    /**
     * Make sure we don't save a new question
     * or change the question type while the survey is active,
     * and that a new question has its random salt.
     *
     * @return bool Whether the question may be saved
     */
    protected function beforeSave()
    {
        if (parent::beforeSave()) {
            /* No update when surey activated */
            $survey = Survey::model()->findByPk($this->sid);
            $surveyIsActive = !empty($survey) && $survey->active !== 'N';
            if ($surveyIsActive && $this->getIsNewRecord()) {
                return false;
            }
            if ($surveyIsActive) {
                //don't override questiontype when survey is active, set it back to what it was...
                $oActualValue = Question::model()->findByPk(array("qid" => $this->qid));
                if (!empty($oActualValue) && $this->type !== $oActualValue->type) {
                    $this->type = $oActualValue->type;
                    // The theme was validated for the refused type: Keep it only if it fits the stored type, else the stored theme
                    $themeName = $this->question_theme_name;
                    if ($this->questionThemeNameValidator() !== $themeName) {
                        $this->question_theme_name = $oActualValue->question_theme_name;
                    }
                }
            }
            $this->prepareRandomSalt();
            return true;
        } else {
            return false;
        }
    }

    /**
     * Sets the random salt of a new question before it is saved.
     *
     * The salt is a fixed random number. Combined with the seed of a response it sets the random order of the
     * subquestions, so every question of a survey gets its own order, and that order stays the same when the
     * question is renamed or moved, or when the survey is exported and imported again.
     * - A new question gets a new salt, unless it comes with a valid one (survey import).
     * - A saved question keeps its salt, whatever is assigned to the model: update() never writes it.
     * - Subquestions have no salt.
     * A question saved before the salt existed has none and keeps the old order, the same for all questions
     * of the survey with as many subquestions. So does a question without a salt that is imported from a
     * survey archive (scenario "archiveimport"), as its responses can come with it. Such questions get their
     * salt when the survey is activated, see addMissingRandomSalts(), and lose it again when responses from
     * before are restored, see restoreRandomSaltsFromArchive().
     *
     * @return void
     */
    private function prepareRandomSalt()
    {
        if (!$this->getIsNewRecord()) {
            return;
        }
        $salt = is_numeric($this->random_salt) ? (int) $this->random_salt : 0;
        if ($this->parent_qid != 0) {
            $this->random_salt = null;
        } elseif ($salt > 0 && $salt <= self::MAX_RANDOM_SALT) {
            $this->random_salt = $salt;
        } elseif ($this->getScenario() === 'archiveimport') {
            $this->random_salt = null;
        } else {
            $this->random_salt = random_int(1, self::MAX_RANDOM_SALT);
        }
    }

    /**
     * Gives a random salt to the questions of a survey that have none, see prepareRandomSalt().
     *
     * Only to be called while the survey has no responses, as the salt changes the order of the subquestions.
     * When archived responses are restored afterwards, restoreRandomSaltsFromArchive() takes the salts back
     * to what these responses were answered with.
     * It is one query for the whole survey.
     *
     * @param int $surveyId The survey ID
     * @return int The number of questions that got a salt
     */
    public static function addMissingRandomSalts(int $surveyId): int
    {
        // Not there yet when the survey is activated before the database update ran
        if (!self::model()->hasAttribute('random_salt')) {
            return 0;
        }
        $db = App()->db;
        // A number from 1 to MAX_RANDOM_SALT, calculated for each row
        switch ($db->getDriverName()) {
            case 'dblib':
            case 'mssql':
            case 'sqlsrv':
                $randomSalt = 'ABS(CHECKSUM(NEWID()) % ' . self::MAX_RANDOM_SALT . ') + 1';
                break;
            case 'pgsql':
                $randomSalt = 'CAST(FLOOR(1 + RANDOM() * ' . (self::MAX_RANDOM_SALT - 1) . ') AS integer)';
                break;
            default:
                $randomSalt = 'FLOOR(1 + RAND() * ' . (self::MAX_RANDOM_SALT - 1) . ')';
        }
        return $db->createCommand(
            "UPDATE {{questions}} SET random_salt = $randomSalt WHERE sid = :sid AND parent_qid = 0 AND random_salt IS NULL"
        )->execute([':sid' => $surveyId]);
    }

    /**
     * Sets the random salts of a survey's questions back to the ones in the questions snapshot of a response
     * archive (old_questions_<sid>_<date>), see prepareRandomSalt().
     *
     * To be called when the responses of that archive are restored: Their participants keep the order of
     * subquestions they have seen. A snapshot made before the salt existed has no salt column, its questions
     * get an empty salt, the old order. Questions that are not in the snapshot keep their salt.
     * It is one query for the whole survey.
     *
     * @param int $surveyId The survey ID
     * @param string $archiveTable The name of the questions snapshot table, including the table prefix
     * @return int The number of questions that are in the snapshot
     */
    public static function restoreRandomSaltsFromArchive(int $surveyId, string $archiveTable): int
    {
        $db = App()->db;
        $archiveSchema = $db->schema->getTable($archiveTable, true);
        if ($archiveSchema === null || !self::model()->hasAttribute('random_salt')) {
            return 0;
        }
        $archive = $db->quoteTableName($archiveTable);
        $archivedQuestion = "FROM $archive WHERE $archive.qid = {{questions}}.qid";
        $archivedSalt = isset($archiveSchema->columns['random_salt'])
            ? "(SELECT $archive.random_salt $archivedQuestion)"
            : 'NULL';
        return $db->createCommand(
            "UPDATE {{questions}} SET random_salt = $archivedSalt
            WHERE sid = :sid AND parent_qid = 0 AND EXISTS (SELECT 1 $archivedQuestion)"
        )->execute([':sid' => $surveyId]);
    }

    /**
     * Update the survey's lastmodified timestamp after the question was saved,
     * remember its saved "Other" setting and type for the next validation,
     * and forget its attribute values kept for this request (type and theme decide which attributes it has).
     *
     * @return void
     */
    protected function afterSave()
    {
        parent::afterSave();
        $this->savedOther = $this->other;
        $this->savedType = $this->type;
        QuestionAttribute::clearRequestCache($this->qid);
        if (!empty($this->sid)) {
            (new SurveyDetailService())->touchSurveyLastModified((int) $this->sid);
        }
    }

    /**
     * Remembers the loaded "Other" setting and type, so the validation knows
     * when "Other" is switched off.
     *
     * @return void
     */
    protected function afterFind()
    {
        parent::afterFind();
        $this->savedOther = $this->other;
        $this->savedType = $this->type;
    }

    /**
     * Validates that "Other" isn't switched off while conditions of other
     * questions use it, whoever saves the question (editors, mass action,
     * RemoteControl). A type change that deletes these conditions does so
     * before the save, see QuestionService::removeAnswersAndDependentConditions().
     *
     * @param string $attribute The validated attribute, "other"
     * @return void
     */
    public function validateOtherNotUsedInConditions($attribute)
    {
        $this->otherConditionQuestionCodes = [];
        if ($this->getIsNewRecord() || $this->parent_qid || $this->savedOther !== 'Y' || $this->other === 'Y') {
            return;
        }
        [$where, $queryParams] = self::getOtherConditionsCriteria((int) $this->qid, (int) $this->sid, (string) $this->savedType);
        // Runs only when "Other" is switched off: One query for all dependent questions
        $questionCodes = Yii::app()->db->createCommand()
            ->selectDistinct('q.title')
            ->from('{{conditions}} c')
            ->join('{{questions}} q', 'q.qid = c.qid')
            ->where($where, $queryParams)
            ->order('q.title')
            ->queryColumn();
        if (!empty($questionCodes)) {
            $this->otherConditionQuestionCodes = $questionCodes;
            // Plain text: The editors show it as text, the classic save without Ajax encodes it for its HTML flash message
            $this->addError($attribute, sprintf(
                gT('"Other" is used in conditions of: %s. Remove them first.', 'unescaped'),
                implode(', ', $questionCodes)
            ));
        }
    }

    /**
     * Returns the codes of the questions whose conditions use "Other", if the
     * last validation refused to switch "Other" off.
     *
     * @return string[] The question codes, empty if "Other" wasn't refused
     */
    public function getOtherConditionQuestionCodes(): array
    {
        return $this->otherConditionQuestionCodes;
    }

    /**
     * Returns the criteria of the conditions on the "Other" option of a question:
     * On its "Other" text field, on its "Other" answer option, or comparing to
     * its "Other" text field. The conditions are "c", joined with their
     * questions as "q": The survey limits the search to its questions.
     *
     * @param int $questionId The question with the "Other" option
     * @param int $surveyId The survey of the question
     * @param string $type The type of the question: Only a type with answer options has the "Other" answer option (-oth-),
     *                     for other types -oth- can be a typed value
     * @return array{0: string, 1: array<string, int|string>} The where clause and its parameters
     */
    public static function getOtherConditionsCriteria(int $questionId, int $surveyId, string $type): array
    {
        $questionType = QuestionType::findOne($type);
        $hasOtherAnswer = !empty($questionType?->other) && $questionType->answerscales > 0;
        $otherFieldname = "Q{$questionId}_Cother";
        $params = [
            ':sid' => $surveyId,
            ':qid' => $questionId,
            ':otherfield' => $otherFieldname,
            ':otherreference' => "@{$otherFieldname}@",
        ];
        $onQuestion = 'c.cfieldname = :otherfield';
        if ($hasOtherAnswer) {
            $onQuestion .= ' OR c.value = :otheranswer';
            $params[':otheranswer'] = '-oth-';
        }
        return [
            "q.sid = :sid AND ((c.cqid = :qid AND ({$onQuestion})) OR c.value = :otherreference)",
            $params,
        ];
    }

    /**
     * Fix sub question of a parent question
     * Must be call after base language subquestion is set
     * @todo : move other fix here ?
     * @return void
     */
    public function fixSubQuestions()
    {
        if ($this->parent_qid) {
            return;
        }
        $oSurvey = $this->survey;

        /* Delete subquestion l10n for unknown languages */
        $criteria = new CDbCriteria();
        $criteria->with = array("question", array('condition' => array('sid' => $this->qid)));
        $criteria->together = true;
        $criteria->addNotInCondition('language', $oSurvey->getAllLanguages());
        QuestionL10n::model()->deleteAll($criteria);

        /* Delete invalid subquestions (not in primary language */
        $validSubQuestion = Question::model()->findAll(array(
            'select' => 'title',
            'condition' => 'parent_qid=:parent_qid',
            'params' => array('parent_qid' => $this->qid)
        ));
        $criteria = new CDbCriteria();
        $criteria->compare('parent_qid', $this->qid);
        $criteria->addNotInCondition('title', CHtml::listData($validSubQuestion, 'title', 'title'));
        Question::model()->deleteAll($criteria);
    }
    /** @return string[] */
    public static function getQuotableTypes()
    {
        return array('G', 'M', 'Y', 'A', 'B', 'I', 'L', 'O', '!', '*');
    }


    public function getBasicFieldName()
    {
        return ($this->parent_qid != 0) ? "Q{$this->parent_qid}" : "Q{$this->qid}";
    }

    /**
     * @return mixed
     */
    public function getQuestionAttribute($sAttribute)
    {
        $criteria = new CDbCriteria();
        $criteria->addCondition('qid=:qid');
        $criteria->addCondition('attribute=:attribute');
        $criteria->params = [':qid' => $this->qid, ':attribute' => $sAttribute];
        $oQuestionAttribute =  QuestionAttribute::model()->find($criteria);

        if ($oQuestionAttribute != null) {
            return $oQuestionAttribute->value;
        }

        return null;
    }

    /**
     * @return null|QuestionType
     */
    public function getQuestionType()
    {
        $model = QuestionType::findOne($this->type);
        if (!empty($model)) {
            $model->applyToQuestion($this);
        }
        return $model;
    }

    /**
     * @return array
     */
    public function getAllSubQuestionIds()
    {
        $result = [];
        if (!empty($this->subquestions)) {
            foreach ($this->subquestions as $subquestion) {
                $result[] = $subquestion->qid;
            }
        }
        return $result;
    }

    /**
     * Returns the renderer object for this question type (or theme).
     *
     * @param array $aFieldArray Question field array
     * @param string|null $type Question type code, defaults to the type of this question
     * @return QuestionBaseRenderer
     * @throws InvalidArgumentException If the question type is unknown
     */
    public function getRenderererObject($aFieldArray, $type = null)
    {
        $type = $type ?? $this->type;
        LoadQuestionTypes::load($type);
        switch ($type) {
            case Question::QT_X_TEXT_DISPLAY:
                $oRenderer = new RenderBoilerplate($aFieldArray);
                break;
            case Question::QT_5_POINT_CHOICE:
                $oRenderer = new RenderFivePointChoice($aFieldArray);
                break;
            case Question::QT_ASTERISK_EQUATION:
                $oRenderer = new RenderEquation($aFieldArray);
                break;
            case Question::QT_D_DATE:
                $oRenderer = new RenderDate($aFieldArray);
                break;
            case Question::QT_1_ARRAY_DUAL:
                $oRenderer = new RenderArrayMultiscale($aFieldArray);
                break;
            case Question::QT_L_LIST:
                $oRenderer = new RenderListRadio($aFieldArray);
                break;
            case Question::QT_EXCLAMATION_LIST_DROPDOWN:
                $oRenderer = new RenderListDropdown($aFieldArray);
                break;
            case Question::QT_O_LIST_WITH_COMMENT:
                $oRenderer = new RenderListComment($aFieldArray);
                break;
            case Question::QT_R_RANKING:
                $oRenderer = new RenderRanking($aFieldArray);
                break;
            case Question::QT_M_MULTIPLE_CHOICE:
                $oRenderer = new RenderMultipleChoice($aFieldArray);
                break;
            case Question::QT_P_MULTIPLE_CHOICE_WITH_COMMENTS:
                $oRenderer = new RenderMultipleChoiceWithComments($aFieldArray);
                break;
            case Question::QT_I_LANGUAGE:
                $oRenderer = new RenderLanguageSelector($aFieldArray);
                break;
            case Question::QT_Q_MULTIPLE_SHORT_TEXT:
                $oRenderer = new RenderMultipleShortText($aFieldArray);
                break;
            case Question::QT_T_LONG_FREE_TEXT:
                $oRenderer = new RenderLongFreeText($aFieldArray);
                break;
            case Question::QT_U_HUGE_FREE_TEXT:
                $oRenderer = new RenderHugeFreeText($aFieldArray);
                break;
            case Question::QT_K_MULTIPLE_NUMERICAL:
                $oRenderer = new RenderMultipleNumerical($aFieldArray);
                break;
            case Question::QT_A_ARRAY_5_POINT:
                $oRenderer = new RenderArray5ChoiceQuestion($aFieldArray);
                break;
            case Question::QT_B_ARRAY_10_CHOICE_QUESTIONS:
                $oRenderer = new RenderArray10ChoiceQuestion($aFieldArray);
                break;
            case Question::QT_C_ARRAY_YES_UNCERTAIN_NO:
                $oRenderer = new RenderArrayYesUncertainNo($aFieldArray);
                break;
            case Question::QT_E_ARRAY_INC_SAME_DEC:
                $oRenderer = new RenderArrayOfIncSameDecQuestions($aFieldArray);
                break;
            case Question::QT_F_ARRAY:
                $oRenderer = new RenderArrayFlexibleRow($aFieldArray);
                break;
            case Question::QT_G_GENDER:
                $oRenderer = new RenderGenderDropdown($aFieldArray);
                break;
            case Question::QT_H_ARRAY_COLUMN:
                $oRenderer = new RendererArrayFlexibleColumn($aFieldArray);
                break;
            case Question::QT_N_NUMERICAL:
                $oRenderer = new RenderNumerical($aFieldArray);
                break;
            case Question::QT_S_SHORT_FREE_TEXT:
                $oRenderer = new RenderShortFreeText($aFieldArray);
                break;
            case Question::QT_J_MAP:
                $oRenderer = new RenderMap($aFieldArray);
                break;
            case Question::QT_Y_YES_NO_RADIO:
                $oRenderer = new RenderYesNoRadio($aFieldArray);
                break;
            case Question::QT_COLON_ARRAY_NUMBERS:
                $oRenderer = new RenderArrayMultiFlexNumbers($aFieldArray);
                break;
            case Question::QT_SEMICOLON_ARRAY_TEXT:
                $oRenderer = new RenderArrayMultiFlexText($aFieldArray);
                break;
            case Question::QT_VERTICAL_FILE_UPLOAD:
                $oRenderer = new RenderFileUpload($aFieldArray);
                break;
            default:
                throw new InvalidArgumentException('Missing question type in getRenderererObject');
                break;
        };

        return $oRenderer;
    }

    /**
     * Returns the data set object for this question type (or theme).
     *
     * @param string|null $type Question type code, defaults to the type of this question
     * @return QuestionBaseDataSet
     */
    public function getDataSetObject($type = null)
    {
        $type = $type ?? $this->type;
        LoadQuestionTypes::load($type);

        switch ($type) {
            case Question::QT_X_TEXT_DISPLAY:
                return new DataSetBoilerplate($this->qid);
            case Question::QT_5_POINT_CHOICE:
                return new DataSetFivePointChoice($this->qid);
            case Question::QT_ASTERISK_EQUATION:
                return new DataSetEquation($this->qid);
            case Question::QT_D_DATE:
                return new DataSetDate($this->qid);
            case Question::QT_1_ARRAY_DUAL:
                return new DataSetArrayMultiscale($this->qid);
            case Question::QT_L_LIST:
                return new DataSetListRadio($this->qid);
            case Question::QT_EXCLAMATION_LIST_DROPDOWN:
                return new DataSetListDropdown($this->qid);
            case Question::QT_O_LIST_WITH_COMMENT:
                return new DataSetListWithComment($this->qid);
            case Question::QT_R_RANKING:
                return new DataSetRanking($this->qid);
            case Question::QT_M_MULTIPLE_CHOICE:
                return new DataSetMultipleChoice($this->qid);
            case Question::QT_P_MULTIPLE_CHOICE_WITH_COMMENTS:
                return new DataSetMultipleChoiceWithComments($this->qid);
            case Question::QT_I_LANGUAGE:
                return new DataSetLanguage($this->qid);
            case Question::QT_Q_MULTIPLE_SHORT_TEXT:
                return new DataSetMultipleShortText($this->qid);
            case Question::QT_T_LONG_FREE_TEXT:
                return new DataSetLongFreeText($this->qid);
            case Question::QT_U_HUGE_FREE_TEXT:
                return new DataSetHugeFreeText($this->qid);
            case Question::QT_K_MULTIPLE_NUMERICAL:
                return new DataSetMultipleNumerical($this->qid);
            case Question::QT_A_ARRAY_5_POINT:
                return new DataSetArray5ChoiceQuestion($this->qid);
            case Question::QT_B_ARRAY_10_CHOICE_QUESTIONS:
                return new DataSetArray10ChoiceQuestion($this->qid);
            case Question::QT_C_ARRAY_YES_UNCERTAIN_NO:
                return new DataSetArrayYesUncertainNo($this->qid);
            case Question::QT_E_ARRAY_INC_SAME_DEC:
                return new DataSetArrayOfIncSameDecQuestions($this->qid);
            case Question::QT_F_ARRAY:
                return new DataSetArrayFlexibleRow($this->qid);
            case Question::QT_G_GENDER:
                return new DataSetGenderDropdown($this->qid);
            case Question::QT_H_ARRAY_COLUMN:
                return new DataSetArrayFlexibleColumn($this->qid);
            case Question::QT_N_NUMERICAL:
                return new DataSetNumerical($this->qid);
            case Question::QT_S_SHORT_FREE_TEXT:
                return new DataSetShortFreeText($this->qid);
            case Question::QT_J_MAP:
                return new DataSetMap($this->qid);
            case Question::QT_Y_YES_NO_RADIO:
                return new DataSetYesNoRadio($this->qid);
            case Question::QT_COLON_ARRAY_NUMBERS:
                return new DataSetArrayMultiFlexNumbers($this->qid);
            case Question::QT_SEMICOLON_ARRAY_TEXT:
                return new DataSetArrayMultiFlexText($this->qid);
            case Question::QT_VERTICAL_FILE_UPLOAD:
                return new DataSetFileUpload($this->qid);
            default:
                throw new InvalidArgumentException('Missing question type in getDataSetObject');
        };
    }

    /**
     * @param array $data
     * @return boolean|null
     */
    public function insertRecords($data)
    {
        $oRecord = new self();
        foreach ($data as $k => $v) {
            $oRecord->$k = $v;
        }
        if ($oRecord->validate()) {
            return $oRecord->save();
        }
        Yii::log(\CVarDumper::dumpAsString($oRecord->getErrors()), 'warning', 'application.models.Question.insertRecords');
    }

    /**
     * In some cases question have o wrong questio_sort=0, The sort number should always be
     * greater then 0, starting with 1. For this reason, the question_order has to be checked
     * for a specific group and question_sort has be set correctly.
     *
     * @param $questionGroupId
     *
     * @return boolean true if sort numbers had to be set, false otherwise
     */
    public static function setQuestionOrderForGroup($questionGroupId)
    {
        $criteriaHighestOrderNumber = new CDbCriteria();
        $criteriaHighestOrderNumber->condition = 't.gid=:gid';
        $criteriaHighestOrderNumber->addCondition("parent_qid=0"); //no subquestions here ...
        $criteriaHighestOrderNumber->addCondition('t.question_order=0'); //find only those which has to be set
        $criteriaHighestOrderNumber->params = ['gid' => $questionGroupId];
        $criteriaHighestOrderNumber->order = 't.qid ASC';

        $questionsWithZeroSortNumber = Question::model()->findAll($criteriaHighestOrderNumber);
        $isAlreadySorted = count($questionsWithZeroSortNumber) === 0; //means no questions, so resort needed
        if (!$isAlreadySorted) {
            $sortValue = self::START_SORTING_VALUE;
            /* @var Question $question  */
            foreach ($questionsWithZeroSortNumber as $question) {
                $question->question_order = $sortValue;
                $question->save();
                $sortValue++;
            }
        }

        return !$isAlreadySorted;
    }


    /**
     * Returns the highest question_order value that exists for a questiongroup inside the related questions.
     * ($question->question_order).
     *
     * @param int $questionGroupId  the question group id
     *
     * @return int|null question highest order number or null if there are no questions belonging to the group
     */
    public static function getHighestQuestionOrderNumberInGroup($questionGroupId)
    {
        $criteriaHighestOrderNumber = new CDbCriteria();
        $criteriaHighestOrderNumber->limit = 1;
        $criteriaHighestOrderNumber->condition = 't.gid=:gid';
        $criteriaHighestOrderNumber->addCondition("parent_qid=0"); //no subquestions here ...
        $criteriaHighestOrderNumber->params = ['gid' => $questionGroupId];
        $criteriaHighestOrderNumber->order = 't.question_order DESC';

        $oQuestionHighestOrderNumber = Question::model()->find($criteriaHighestOrderNumber);

        return ($oQuestionHighestOrderNumber === null) ? null : $oQuestionHighestOrderNumber->question_order;
    }

    /**
     * Increases the question_order numbers of the (parent) questions belonging to the group by +1
     *
     * Subquestions are not touched, their order is relative to their parent question.
     *
     * @param int $questionGroupId
     * @param integer|null $after Only questions with a question_order greater than or equal to this value are moved, all of them if empty
     * @return void
     */
    public static function increaseAllOrderNumbersForGroup($questionGroupId, $after = null)
    {
        $condition = 'gid = :gid AND parent_qid = 0';
        $params = [':gid' => $questionGroupId];
        if ($after) {
            $condition .= ' AND question_order >= :after';
            $params[':after'] = (int) $after;
        }
        Question::model()->updateCounters(['question_order' => 1], $condition, $params);
    }

    /**
     * Check if this question have subquestion with other code
     * @return boolean
     */
    public function getHasOtherSubquestions()
    {
        if (!$this->getAllowSubquestions()) {
            return false;
        }
        $otherSubQuestionCount = Question::model()->count(
            "parent_qid=:parent_qid and LOWER(title)='other'",
            array("parent_qid" => $this->qid)
        );
        return boolval($otherSubQuestionCount);
    }

    /**
     * Override update() method to "clean" subquestions after saving a parent question.
     *
     * The random salt is never written for a saved question: It must not change, and a model that was loaded
     * before the question got its salt (see addMissingRandomSalts()) must not empty it again.
     *
     * @param string[]|null $attributes The names of the attributes to save, null for all attributes
     * @return bool Whether the question was saved
     */
    public function update($attributes = null)
    {
        $attributes = array_values(array_diff($attributes ?? $this->attributeNames(), ['random_salt']));
        if (empty($attributes)) {
            // Only the random salt was to be saved
            return true;
        }
        if (parent::update($attributes)) {
            $this->removeInvalidSubquestions();
            $this->removeInvalidAnswerOptions();
            return true;
        } else {
            return false;
        }
    }

    /**
     * Remove subquestion if needed when update question type
     * @return void
     */
    protected function removeInvalidSubquestions()
    {
        if ($this->getAllowSubquestions()) {
            return;
        }

        // Remove subquestions if the question's type doesn't allow subquestions
        $aSubquestions = Question::model()->findAll("parent_qid=:parent_qid", array("parent_qid" => $this->qid));
        if (!empty($aSubquestions)) {
            foreach ($aSubquestions as $oSubquestion) {
                /* Use delete to delete related model */
                $oSubquestion->delete();
            }
        }
    }

    /**
     * Removes all answer options if the question's type doesn't allow answer options.
     * @return void
     */
    protected function removeInvalidAnswerOptions()
    {
        if ($this->getAllowAnswerOptions()) {
            return;
        }

        // Remove answer options if the question's type doesn't allow answer options
        $answerOptions = Answer::model()->findAll("qid=:qid", array("qid" => $this->qid));
        if (!empty($answerOptions)) {
            foreach ($answerOptions as $answerOption) {
                $answerOption->delete();
            }
        }
    }

    /**
     * Used by question create form.
     * The code is the user's subquestion prefix followed by a zero-padded number (e.g. SQ001),
     * or just "1" if the prefix is empty, so purely numeric codes have no leading zeros.
     *
     * @return Question
     */
    public function getEmptySubquestion()
    {
        $question = new Question();
        $question->qid = 0;
        $prefix = SettingsUser::getUserSettingValue('subquestionprefix', App()->user->id) ?? 'SQ';
        $question->title = $prefix === '' ? '1' : $prefix . '001';
        $question->relevance = 1;
        return $question;
    }

    /**
     * Used by question create form.
     * The code is the user's answer option prefix followed by a zero-padded number (e.g. AO01),
     * or just "1" if the prefix is empty, so purely numeric codes have no leading zeros.
     *
     * @return Answer
     */
    public function getEmptyAnswerOption()
    {
        $answer = new Answer();
        // TODO: Assuming no collision.
        $answer->aid = 'new' . rand(1, 100000);
        $answer->sortorder = 0;
        $prefix = SettingsUser::getUserSettingValue('answeroptionprefix', App()->user->id) ?? 'AO';
        $answer->code = $prefix === '' ? '1' : $prefix . '01';

        $l10n = [];
        foreach ($this->survey->allLanguages as $language) {
            $l10n[$language] = new AnswerL10n();
            $l10n[$language]->setAttributes(
                [
                    'aid'      => 0,
                    'answer'   => '',
                    'language' => $language,
                ],
                false
            );
        }
        $answer->answerl10ns = $l10n;

        return $answer;
    }

    /**
     * Get array of answers options, depending on scale count for this question type.
     *
     * @return array Like [0 => Answer[]] or [0 => Answer[], 1 => Answer[]]
     */
    public function getScaledAnswerOptions()
    {
        $answerScales = $this->questionType->answerscales;
        $results = [];
        for ($scale_id = 0; $scale_id < $answerScales; $scale_id++) {
            if (!empty($this->qid)) {
                $criteria = new CDbCriteria();
                $criteria->condition = 'qid = :qid AND scale_id = :scale_id';
                $criteria->params = [':qid' => $this->qid, ':scale_id' => $scale_id];
                $results[$scale_id] = Answer::model()->findAll($criteria);
            }
            if (empty($results[$scale_id])) {
                $results[$scale_id] = [$this->getEmptyAnswerOption()];
            }
        }
        return $results;
    }

    /**
     * Get array of subquestions, depending on scale count for this question type.
     *
     * @return array Like [0 => Question[]] or [0 => Question[], 1 => Question[]]
     */
    public function getScaledSubquestions()
    {
        $subquestionScale = $this->questionType->subquestions;
        $results = [];
        for ($scale_id = 0; $scale_id < $subquestionScale; $scale_id++) {
            if (!empty($this->qid)) {
                $criteria = new CDbCriteria();
                $criteria->condition = 'parent_qid = :parent_qid AND scale_id = :scale_id';
                $criteria->order = 'question_order, title ASC';
                $criteria->params = [':parent_qid' => $this->qid, ':scale_id' => $scale_id];
                $results[$scale_id] = Question::model()->findAll($criteria);
            }
            if (empty($results[$scale_id])) {
                $results[$scale_id] = [$this->getEmptySubquestion()];
            }
        }
        return $results;
    }

    /**
     * Validates the question theme name, making sure it's not empty or 'core'
     */
    public function questionThemeNameValidator()
    {
        /* need a type */
        if (empty($this->type)) {
            return null;
        }
        /* not needed in child question */
        if (!empty($this->parent_qid)) {
            return null;
        }
        if (!empty($this->question_theme_name) && $this->question_theme_name != 'core') {
            $criteria = new CDbCriteria();
            $criteria->addCondition('question_type = :question_type AND name = :name');
            $criteria->params = [':question_type' => $this->type, ':name' => $this->question_theme_name];
            $questionTheme = QuestionTheme::model()->query($criteria, false);
            if ($questionTheme) {
                return $this->question_theme_name;
            }
        }
        /* Get default theme name from type */
        $baseQuestionThemeName = QuestionTheme::model()->getBaseThemeNameForQuestionType($this->type);
        if (!empty($baseQuestionThemeName)) {
            return $baseQuestionThemeName;
        }
        /* Not a valid type ? */
        return null;
    }

    /**
     * Returns the QuestionTheme related to this question.
     * It's not implemented as a relation because relations only work on
     * persisted models.
     *
     * @return QuestionTheme|null
     */
    public function getQuestionTheme()
    {
        return $this->getRelated("question_theme", $this->isNewRecord);
    }

    /**
     * Is it a dual scale type.
     */
    public function getIsDualScale()
    {
        $dualScaleTypes = $this->getDualScaleTypes();
        return in_array($this->type, $dualScaleTypes);
    }

    /**
     * Returns the question types that are dual scale.
     */
    public function getDualScaleTypes()
    {
        $dualScaleTypes = array(
            Question::QT_1_ARRAY_DUAL
        );

        return $dualScaleTypes;
    }
}
