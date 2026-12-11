<?php

use LimeSurvey\Models\Services\SurveySessionState;

/**
 * RenderClass for Boilerplate Question
 *  * The ia Array contains the following
 *  0 => string qid
 *  1 => string sgqa
 *  2 => string questioncode
 *  3 => string question
 *  4 => string type
 *  5 => string gid
 *  6 => string mandatory,
 *  7 => string conditionsexist,
 *  8 => string usedinconditions
 *  0 => string used in group.php for question count
 * 10 => string new group id for question in randomization group (GroupbyGroup Mode)
 *
 */
class RenderRanking extends QuestionBaseRenderer
{
    private $inputnames = [];
    private $aDisplayAnswers = [];

    private $iMaxSubquestions;
    private $mMaxAnswers;
    private $mMinAnswers;
    private $sLabeltext;

    public function __construct($aFieldArray, $bRenderDirect = false)
    {
        parent::__construct($aFieldArray, $bRenderDirect);
        $this->setSubquestions();  // Get ranking items as subquestions

        $maxSubquestionsAttribute = (int) $this->getQuestionAttribute('max_subquestions');
        $this->iMaxSubquestions = $maxSubquestionsAttribute > 0
            ? $maxSubquestionsAttribute
            : $this->getQuestionCount();

        $maxAnswersAttribute = trim((string) $this->getQuestionAttribute('max_answers'));
        $this->mMaxAnswers = $maxAnswersAttribute != ''
            ? (
                ($this->iMaxSubquestions < $this->getQuestionCount())
                ? min($this->iMaxSubquestions, (int) $maxAnswersAttribute)
                : (int) $maxAnswersAttribute
              )
            : $this->iMaxSubquestions;

        $this->mMinAnswers = $this->setDefaultIfEmpty($this->getQuestionAttribute('min_answers'), 0);
    }

    public function getMainView()
    {
        return '/survey/questions/answer/ranking';
    }

    /**
     * Renders the select boxes of the ranking items.
     *
     * @return string
     */
    public function getRows()
    {
        // Get the max number of line needed
        $iMaxLine = (
            (ctype_digit((string) $this->mMaxAnswers) && intval($this->mMaxAnswers) < $this->iMaxSubquestions)
                ? $this->mMaxAnswers
                : $this->iMaxSubquestions
        );
        $iMaxLine = min($iMaxLine, $this->getQuestionCount());

        $subQuestions = $this->aSubQuestions[0];

        // Prepare display subquestions for ranking interface
        $this->aDisplayAnswers = [];
        foreach ($subQuestions as $oSubQuestion) {
            $this->aDisplayAnswers[$oSubQuestion->qid] = array(
                'title' => (string)$oSubQuestion->title,
                //The renderer still believes it is an answer
                'answer' => $oSubQuestion->questionl10ns[$this->sLanguage]->question,
                'sqid' => $oSubQuestion->qid
            );
        }

        // Sort subquestions by question_order if available
        usort($subQuestions, function ($a, $b) {
            return ($a->question_order ?? 0) <=> ($b->question_order ?? 0);
        });

        $sSelects = '';

        // Iterate through subquestions instead of answer options
        for ($i = 1; $i <= $iMaxLine; $i++) {
            $oSubQuestion = $subQuestions[$i - 1];
            $myfname = $this->sSGQA . '_S' . $oSubQuestion->qid;
            $this->sLabeltext = $oSubQuestion->questionl10ns[$this->sLanguage]->question;
            $aItemData = [];

            $mSessionValue = $this->setDefaultIfEmpty(SurveySessionState::forSurvey((int) Yii::app()->getConfig('surveyID'))->getFieldValue($myfname), false);

            if (!$mSessionValue) {
                $aItemData[] = array(
                    'value'      => '',
                    'selected'   => 'SELECTED',
                    'classes'    => '',
                    'id'         => '',
                    'optiontext' => gT('Please choose...'),
                );
            }

            // Show ranking positions (1, 2, 3, ...)
            foreach ($subQuestions as $oSubQuestion) {
                if ($mSessionValue == $oSubQuestion->title) {
                    $selected = SELECTED;
                } else {
                    $selected = '';
                }

                $aItemData[] = array(
                    'value' => $oSubQuestion->title,
                    'selected' => $selected,
                    'classes' => '',
                    'optiontext' => sprintf(gT('Rank %s'), $oSubQuestion->questionl10ns[$this->sLanguage]->question)
                );
            }

            $sSelects .= Yii::app()->twigRenderer->renderQuestion(
                $this->getMainView() . '/rows/answer_row',
                array(
                    'myfname' => $myfname,
                    'labeltext' => $this->sLabeltext,
                    'options' => $aItemData,
                    'thisvalue' => $mSessionValue ?? '',
                ),
                true
            );

            $this->inputnames[] = $myfname;
        }

        return $sSelects;
    }

    /**
     * Renders the ranking question: the dropdowns (used without JavaScript) and the drag-and-drop lists.
     *
     * @param string $sCoreClasses CSS classes to add to the answer container
     * @return array The answer HTML and the list of input names
     */
    public function render($sCoreClasses = '')
    {
        $answer = '';

        $sCoreClasses = "ls-answers answers-lists select-sortable-lists " . $sCoreClasses;
        if (!empty($this->getQuestionAttribute('time_limit'))) {
            $answer .= $this->getTimeSettingRender();
        }

        $rankingTranslation = 'LSvar.lang.rankhelp="' . gT("Double-click or drag-and-drop items from the available items to your ranking - your highest ranking item should be at the top.", 'js') . '";';
        $rankingTranslation .= 'LSvar.lang.rankadvancedhelp="' . gT("Drag or double-click items to put them in order.", 'js') . '";';
        $rankingTranslation .= 'LSvar.lang.rankbuttonshelp="' . gT("You can also use the buttons of each item.", 'js') . '";';
        // Button tooltips, button names and screen reader announcements of the lists, set as text by ranking-accessibility.js
        $rankingActions = [
            'add' => gT("Add", 'unescaped'),
            'up' => gT("Move up", 'unescaped'),
            'down' => gT("Move down", 'unescaped'),
            'remove' => gT("Remove", 'unescaped'),
            // Item text
            'addItem' => gT("Add %s to your ranking", 'unescaped'),
            'upItem' => gT("Move %s up", 'unescaped'),
            'downItem' => gT("Move %s down", 'unescaped'),
            'removeItem' => gT("Remove %s from your ranking", 'unescaped'),
            // Item text, new position, number of ranked items
            'position' => gT('%1$s is now at position %2$s of %3$s.', 'unescaped'),
            'removed' => gT("%s was removed from your ranking.", 'unescaped'),
        ];
        $rankingTranslation .= 'LSvar.lang.rankactions=' . json_encode($rankingActions, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) . ';';
        $this->addScript("rankingTranslation", $rankingTranslation, CClientScript::POS_BEGIN);
        //$this->applyScripts();

        if (trim((string) $this->getQuestionAttribute('choice_title', App()->language)) != '') {
            $choice_title = htmlspecialchars(trim((string) $this->getQuestionAttribute('choice_title', App()->language)), ENT_QUOTES);
        } else {
            $choice_title = gT("Available items", 'html');
        }

        if (trim((string) $this->getQuestionAttribute('rank_title', App()->language)) != '') {
            $rank_title = htmlspecialchars(trim((string) $this->getQuestionAttribute('rank_title', App()->language)), ENT_QUOTES);
        } else {
            $rank_title = gT("Your ranking", 'html');
        }
        $answer .=  Yii::app()->twigRenderer->renderQuestion($this->getMainView() . '/answer', array(
            'coreClass'         => $sCoreClasses,
            'sSelects'          => $this->getRows(),
            'thisvalue'         => $this->mSessionValue,
            'answers'           => $this->aDisplayAnswers,
            'myfname'           => $this->sSGQA,
            'labeltext'         => $this->sLabeltext,
            'qId'               => $this->oQuestion->qid,
            'rankingName'       => $this->sSGQA,
            'basename'          => $this->sSGQA,
            'max_answers'       => $this->mMaxAnswers,
            'min_answers'       => $this->mMinAnswers,
            'choice_title'      => $choice_title,
            'rank_title'        => $rank_title,
            'showpopups'        => $this->getQuestionAttribute("showpopups"),
            'samechoiceheight'  => $this->getQuestionAttribute("samechoiceheight"),
            'samelistheight'    => $this->getQuestionAttribute("samelistheight"),
        ), true);

        // Registered here and not in the view: question themes with their own view and script need it too
        $this->aPackages[] = 'question-ranking-accessibility';
        $this->registerAssets();
        $inputnames[] = $this->sSGQA;
        return array($answer, $this->inputnames);
    }
}
