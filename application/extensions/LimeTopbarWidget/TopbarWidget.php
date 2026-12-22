<?php

class TopbarWidget extends CWidget
{
    /**
     * @var string this can be a simple text (string) or a breadcrumb
     */
    public $leftSide = null;

    public $titleBackLink = null;

    /**
     * @var array Parent pages of the title, shown in front of it as breadcrumb navigation.
     * Each parent is an array with 'text' (plain text) and 'href'. Only used when leftSide is a simple text.
     */
    public $titleParents = [];

    /**
     * @var bool true if leftSide is a breadcrumb, defaults to false
     */
    public $isBreadCrumb = false;

    /**
     * @var ButtonWidget[] the menu buttons in the middle
     */
    public $middle = null;

    /**
     * @var ButtonWidget[] the menu buttons on the right side
     */
    public $rightSide = null;

    /**
     * Initializes and renders the widget
     */
    public function init()
    {
        parent::init();

        $this->registerClientScript();
        // Render the topbar
        $this->renderTopbar();
    }

    /**
     * Renders the topbar
     * @return void
     */
    protected function renderTopbar()
    {
        $this->render(
            'topbar',
            [
                'leftSide' => $this->leftSide,
                'middle' => $this->middle,
                'rightSide' => $this->rightSide,
                'isBreadCrumb' => $this->isBreadCrumb,
                'titleBackLink' => $this->titleBackLink,
                'titleParents' => $this->titleParents,
                'editorEnabled' => Yii::app()->getConfig('editorEnabled') ?? false,
            ]
        );
    }

    /**
     * Registers required script files
     * @return void
     */
    public function registerClientScript()
    {
        App()->getClientScript()->registerScriptFile(
            App()->getConfig('adminscripts') . 'topbar.js',
            CClientScript::POS_END
        );
    }
}
