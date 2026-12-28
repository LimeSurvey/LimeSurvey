<?php

namespace ls\tests;

/**
 * The category names and answer texts of a dropdown list can't add attributes to the survey page and the data entry
 * pages (#21012).
 */
class DropdownListEncodingTest extends TestBaseClass
{
    /** @var int ID of the response to edit */
    private static $responseId;

    /** @var \Question Dropdown list with categories */
    private static $question;

    /** @var \Question Short text question, category names can show its text */
    private static $textQuestion;

    /** @var \CController|null Controller before the test */
    private $previousController;

    /**
     * Activates a survey with a dropdown list that uses categories, and adds a response.
     * @return void
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        \Yii::import('application.controllers.admin.DataEntry', true);
        \Yii::app()->user->setId(1);
        \Yii::app()->session['loginID'] = 1;
        static::importSurvey(self::$surveysFolder . '/limesurvey_survey_PrefillStartingValues.lss');

        self::$question = \Question::model()->findByAttributes([
            'sid' => self::$surveyId,
            'type' => \Question::QT_EXCLAMATION_LIST_DROPDOWN,
        ]);
        self::$textQuestion = \Question::model()->findByAttributes([
            'sid' => self::$surveyId,
            'type' => \Question::QT_S_SHORT_FREE_TEXT,
        ]);
        \QuestionAttribute::model()->setQuestionAttribute(self::$question->qid, 'category_separator', '|');

        self::$testHelper->activateSurvey(self::$surveyId);
        $response = \Response::create(self::$surveyId);
        $response->startlanguage = 'en';
        foreach (['startdate', 'datestamp'] as $column) {
            if ($response->hasAttribute($column)) {
                $response->$column = '2026-12-28 10:00:00';
            }
        }
        self::assertTrue($response->save(false));
        self::$responseId = $response->id;
    }

    /**
     * Sets up the session values and remembers the controller.
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        \Yii::app()->user->setId(1);
        \Yii::app()->session['loginID'] = 1;
        \Yii::app()->session['dateformat'] = 1;
        \Yii::app()->session['adminlang'] = 'en';
        $this->previousController = \Yii::app()->getController();
    }

    /**
     * Restores the controller.
     * @return void
     */
    protected function tearDown(): void
    {
        \Yii::app()->setController($this->previousController);
        parent::tearDown();
    }

    /**
     * Stored category names with the name to be shown, for all pages. Only data entry of a new response evaluates
     * expressions, and only the survey page removes HTML tags, or what looks like one.
     * @return array<string, array{string, string, string}>
     */
    public function categoryNames(): array
    {
        $names = [
            'quote' => ['Test " title="added', 'Test " title="added'],
            'encoded quote' => ['Test &quot; title=&quot;added', 'Test " title="added'],
            'ampersand' => ['Salt & pepper', 'Salt & pepper'],
            'encoded ampersand' => ['Salt &amp; pepper', 'Salt & pepper'],
            'encoded apostrophe' => ['Kid&apos;s menu', "Kid's menu"],
            'less-than sign' => ['Age <18', 'Age <18', 'Age <18', 'Age'],
            'less-than sign at the start' => ['<18 years', '<18 years', '<18 years', ''],
            'HTML tags' => ['<b>Cars</b>', '<b>Cars</b>', '<b>Cars</b>', 'Cars'],
            'expression with quotes' => ['{if(1 == 1, "Cars", "Bikes")}', 'Cars', '{if(1 == 1, "Cars", "Bikes")}'],
            'expression with a quote in the result' => ['{TEXT.question}', 'Test " title="added', '{TEXT.question}'],
            // The text filter turns an expression off by encoding its curly braces
            'disabled expression' => ['&#123;strtoupper(TEXT.question)&#125;', '{strtoupper(TEXT.question)}'],
        ];
        $data = [];
        foreach ($names as $description => $name) {
            $data["$description, new response"] = ['view', $name[0], $name[1]];
            $data["$description, existing response"] = ['editdata', $name[0], $name[2] ?? $name[1]];
            $data["$description, survey page"] = ['survey', $name[0], $name[3] ?? $name[2] ?? $name[1]];
        }
        return $data;
    }

    /**
     * The name is the label of the category, and adds nothing else to the page.
     * @dataProvider categoryNames
     * @param string $page "view" and "editdata" for data entry of a new or an existing response, "survey" for the survey
     * @param string $stored Category name as stored in the answer option, TEXT stands for the code of the text question
     * @param string $shown Category name as shown to the user
     * @return void
     */
    public function testCategoryNameIsOnlyText(string $page, string $stored, string $shown): void
    {
        $answers = $this->saveTexts($stored . '|Answer');
        $html = $page === 'survey' ? $this->getSurveyQuestion() : $this->getDataEntryPage($page);
        $groups = $this->loadHtml($html)->getElementsByTagName('optgroup');
        $this->assertSame(1, $groups->length);
        $label = str_replace('TEXT', self::$textQuestion->title, $shown);
        $this->assertSame(['class' => 'dropdowncategory', 'label' => $label], $this->getAttributes($groups->item(0)));
        $this->assertSame(count($answers), $groups->item(0)->getElementsByTagName('option')->length);
    }

    /**
     * Stored answer texts with the HTML that the bootstrap_dropdown theme shows for them, and the text for its search.
     * @return array<string, array{string, string, string}>
     */
    public function answerTexts(): array
    {
        return [
            'quote' => ['Test " title="added', 'Test " title="added', 'Test " title="added'],
            'encoded characters' => ['Salt &amp; pepper &lt;b&gt;', 'Salt &amp; pepper &lt;b&gt;', 'Salt & pepper <b>'],
            'expression with quotes' => ['{if(1 == 1, "Cars", "Bikes")}', 'Cars', 'Cars'],
            'expression with a quote in the result' => ['{TEXT.question}', 'Test " title="added', 'Test " title="added'],
        ];
    }

    /**
     * The bootstrap_dropdown theme has the answer text as HTML in an attribute, and as plain text in another one for its
     * search. It adds no other attribute to the page.
     * @dataProvider answerTexts
     * @param string $stored Answer text as stored, TEXT stands for the code of the text question
     * @param string $shown HTML that the theme shows
     * @param string $searched Text that the search of the theme finds
     * @return void
     */
    public function testAnswerTextInBootstrapDropdownTheme(string $stored, string $shown, string $searched): void
    {
        $theme = self::$question->question_theme_name;
        $answers = $this->saveTexts('Category|' . $stored);
        try {
            self::$question->question_theme_name = 'bootstrap_dropdown';
            $this->assertTrue(self::$question->save());
            $options = $this->loadHtml($this->getSurveyQuestion())->getElementsByTagName('option');
        } finally {
            self::$question->question_theme_name = $theme;
            self::$question->save();
        }

        $contents = [];
        foreach ($options as $option) {
            if ($option->getAttribute('value') !== '') {
                $this->assertSame(['data-content', 'data-tokens', 'value'], array_keys($this->getAttributes($option)));
                $this->assertSame($searched, $option->getAttribute('data-tokens'));
                $contents[] = $option->getAttribute('data-content');
            }
        }
        $this->assertSame(array_fill(0, count($answers), $shown), $contents);
    }

    /**
     * Saves a text for all answer options, and a text with a quote for the text question.
     * @param string $text Text of the answer options, TEXT stands for the code of the text question
     * @return \Answer[] The answer options
     */
    private function saveTexts(string $text): array
    {
        foreach (self::$textQuestion->questionl10ns as $translation) {
            $translation->question = 'Test " title="added';
            $this->assertTrue($translation->save());
        }
        $answers = \Answer::model()->findAllByAttributes(['qid' => self::$question->qid]);
        foreach ($answers as $answer) {
            foreach ($answer->answerl10ns as $translation) {
                $translation->answer = str_replace('TEXT', self::$textQuestion->title, $text);
                $this->assertTrue($translation->save());
            }
        }
        \LimeExpressionManager::SetDirtyFlag();
        return $answers;
    }

    /**
     * Parses HTML like a browser.
     * @param string $html HTML
     * @return \DOMDocument
     */
    private function loadHtml(string $html): \DOMDocument
    {
        $document = new \DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
        return $document;
    }

    /**
     * Returns the attributes of an element.
     * @param \DOMElement $element Element
     * @return array<string, string> Values by name
     */
    private function getAttributes(\DOMElement $element): array
    {
        $attributes = [];
        foreach ($element->attributes as $attribute) {
            $attributes[$attribute->name] = $attribute->value;
        }
        return $attributes;
    }

    /**
     * Returns the HTML of the dropdown list on the survey page.
     * @return string
     */
    private function getSurveyQuestion(): string
    {
        global $thissurvey;
        $thissurvey = getSurveyInfo(self::$surveyId, 'en');
        \Yii::app()->setConfig('surveyID', self::$surveyId);
        \Yii::app()->setController(new DummyController('dummyid'));
        $sessionKey = 'responses_' . self::$surveyId;
        unset($_SESSION[$sessionKey]);
        buildsurveysession(self::$surveyId);
        $options = self::$testHelper->getSurveyOptions(self::$surveyId);
        \LimeExpressionManager::StartSurvey(self::$surveyId, 'survey', $options, true);
        $_SESSION[$sessionKey]['maxstep'] = 1;
        $_SESSION[$sessionKey]['step'] = 1;
        $_SESSION[$sessionKey]['s_lang'] = 'en';
        \LimeExpressionManager::NavigateForwards();
        foreach ($_SESSION[$sessionKey]['fieldarray'] as $field) {
            if ((int) $field[0] === (int) self::$question->qid) {
                return retrieveAnswers($field)[0][1];
            }
        }
        $this->fail('The dropdown list is missing in the survey');
    }

    /**
     * Returns the HTML of a data entry page, without the layout around it.
     * @param string $page Method of the page
     * @return string
     */
    private function getDataEntryPage(string $page): string
    {
        $dummyController = new DummyController('dummyid');
        \Yii::app()->setController($dummyController);
        $dataEntry = new class ($dummyController, 'dataentry') extends \DataEntry {
            /** @var string HTML of the page */
            public $output = '';

            /**
             * Keeps the HTML instead of showing it.
             * @param string $sAction Action
             * @param array $aViewUrls Views, with the HTML of the page as "output"
             * @param array $aData Data of the views
             * @param bool|string $sRenderFile File to be rendered
             * @return void
             */
            protected function renderWrappedTemplate($sAction = 'dataentry', $aViewUrls = [], $aData = [], $sRenderFile = false)
            {
                $this->output = $aViewUrls['output'];
            }
        };
        if ($page === 'view') {
            $dataEntry->view(self::$surveyId);
        } else {
            $dataEntry->editdata('edit', self::$responseId, self::$surveyId);
        }
        return $dataEntry->output;
    }
}
