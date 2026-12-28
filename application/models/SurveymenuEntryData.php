<?php

class SurveymenuEntryData extends CFormModel
{
    use TwigSandboxIteratorTrait;

    /** @var string[] the schemes a menu entry can't link to, they can run code in the side menu */
    const BLOCKED_LINK_SCHEMES = ['javascript', 'vbscript', 'data'];

    public $rawData = null;
    public $render = null;
    public $link = "surveyAdministration/rendersidemenulink";
    public $linkData  = array();
    public $linkExternal = false;
    public $surveyid  = 0;
    public $menuEntry = null;
    public $placeholder = false;
    public $pjaxed = true;
    public $isActive  = null;

    /**
     * @param integer|null $surveyid
     */
    public function apply($menuEntry, $surveyid = null)
    {
        $this->surveyid = $surveyid;
        $this->menuEntry = $menuEntry;

        $oData = json_decode(stripcslashes((string)$this->menuEntry->data));
        $jsonError = json_last_error();
        if ($jsonError) {
            $this->rawData = [];
        } else {
            $this->rawData = $oData;
            $this->parseDataAttribute();
        }
        $this->parseLink();
    }

    public function createOptionJson($addSurveyID = false, $addQuestionGroupId = false, $addQuestionId = false)
    {

        $dataArray = array();
        if ($addSurveyID) {
                    $dataArray['surveyid'] = ['survey', 'sid'];
        }
        if ($addQuestionGroupId) {
                    $dataArray['gid'] = ['questiongroup', 'gid'];
        }
        if ($addQuestionId) {
                    $dataArray['qid'] = ['question', 'qid'];
        }

        $dataArray = array_merge($dataArray, $this->linkData);

        $baseArray = array(
            'link' => array(
                'external' => $this->linkExternal,
                'pjaxed' => $this->pjaxed,
                'data' => $dataArray
            )
        );

        if ($this->isActive === true || $this->isActive === false) {
                    $baseArray['isActive'] = $this->isActive;
        }


        return json_encode(array('render' => $baseArray));
    }

    /**
     * Build the URL of the menu entry.
     * A full URL (https://, slack://, …) or a protocol-relative URL set as an external link
     * is used as is, with the link data appended as query parameters.
     * Any other link, including one with a blocked scheme (javascript:, data:, …), is treated as a route.
     * @return string the URL to put in the href of the menu entry
     */
    public function linkCreator()
    {
        if (
            $this->linkExternal
            && preg_match('#^(?:([a-z][a-z0-9+.-]*):)?//#i', (string)$this->link, $matches)
            && !in_array(strtolower($matches[1] ?? ''), self::BLOCKED_LINK_SCHEMES)
        ) {
            if (empty($this->linkData)) {
                return $this->link;
            }
            $separator = strpos((string)$this->link, '?') === false ? '?' : '&';
            return $this->link . $separator . http_build_query($this->linkData);
        }
        if ($this->linkExternal) {
            return  Yii::app()->getController()->createAbsoluteUrl($this->link, $this->linkData);
        }
        return  Yii::app()->getController()->createUrl($this->link, $this->linkData);
    }

    private function parseDataAttribute()
    {

        $this->isActive = $this->recursiveIssetWithDefault($this->rawData, array('render', 'isActive'), 0, $this->isActive);
        $this->linkExternal = (bool)$this->recursiveIssetWithDefault($this->rawData, array('render', 'link', 'external'), 0, $this->linkExternal);
        // External links open in a new window and can never be loaded with pjax
        $this->pjaxed = !$this->linkExternal && (bool)$this->recursiveIssetWithDefault($this->rawData, array('render', 'link', 'pjaxed'), 0, $this->pjaxed);
        $alinkData = $this->recursiveIssetWithDefault($this->rawData, array('render', 'link', 'data'), 0, $this->linkData);

        foreach ($alinkData as $key => $value) {
            if (is_array($value)) {
                $value = $this->getValueForLinkData($value);
            }
            $this->linkData[$key] = $value;
        }
    }

    private function parseLink()
    {

        if (empty($this->menuEntry->menu_link)) {
            $this->linkData['subaction'] = $this->menuEntry->name;
            $this->linkData['surveyid'] = $this->surveyid;
        } else {
            $this->link = $this->menuEntry->menu_link;
        }
    }

    /**
     * @param $variable
     * @param string[] $checkArray
     * @param int $i
     * @param callable $fallback
     * @return mixed|null
     */
    private function recursiveIssetWithDefault($variable, $checkArray, $i = 0, $fallback = null)
    {
        $default = null;
        if (is_array($variable) && array_key_exists($checkArray[$i], $variable)) {
                    $default = $variable[$checkArray[$i]];
        } elseif (is_object($variable) && property_exists($variable, $checkArray[$i])) {
                    $default = $variable->{$checkArray[$i]};
        }
        if (!isset($default)) {
                    return $fallback;
        } elseif (count($checkArray) > $i + 1) {
                    return $this->recursiveIssetWithDefault($default, $checkArray, $i + 1, $fallback);
        } else {
                    return $default;
        }
    }

    private function getValueForLinkData($getDataPair)
    {
        $oSurvey = Survey::model()->findByPk($this->surveyid);
        list($type, $attribute) = $getDataPair;
        $oTypeObject = null;
        switch ($type) {
            case 'survey':
                $oTypeObject = &$oSurvey;
                break;
            case 'template':
                $oTypeObject = Template::model()->findByPk($oSurvey->template);
                break;
            case 'questiongroup':
                if (App()->getRequest()->getParam('gid')) {
                    $oTypeObject = QuestionGroup::model()->findByPk(array('gid' => App()->getRequest()->getParam('gid'),'language' => App()->getLanguage()));
                }
                break;
            case 'question':
                if (App()->getRequest()->getParam('qid')) {
                    $oTypeObject = QuestionGroup::model()->findByPk(array('gid' => App()->getRequest()->getParam('qid'),'language' => App()->getLanguage()));
                }
                break;
            break;
        }

        $result = $oTypeObject != null ? $oTypeObject->{$attribute} : null;
        return $result;
    }
}
