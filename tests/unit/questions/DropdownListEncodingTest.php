<?php

namespace ls\tests;

/**
 * The category names and answer texts of a dropdown list can't add attributes to the survey page, the data entry pages
 * and the printable survey (#21012).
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
     * Stored answer texts with the text to be shown, for answers with and without a category on both data entry pages.
     * Only data entry of a new response evaluates expressions.
     * @return array<string, array{string, string, string}>
     */
    public function dataEntryAnswerTexts(): array
    {
        $texts = [
            // The category separator is in the alternative text, so the text of the option is only a part of the tag
            'part of a tag' => ['<img src="image.png" alt="|" />', ''],
            'quote' => ['Test " title="added', 'Test " title="added'],
            'HTML tags' => ['<b>Bold</b> &lt;i&gt;', 'Bold <i>'],
            'less-than sign' => ['Age <18', 'Age <18'],
            'encoded ampersand' => ['Salt &amp; pepper', 'Salt & pepper'],
            'expression with quotes' => ['{if(1 == 1, "Cars", "Bikes")}', 'Cars', '{if(1 == 1, "Cars", "Bikes")}'],
            'expression with a tag in the result' => ['{if(1 == 1, "<b>Cars</b>", "")}', 'Cars', '{if(1 == 1, "Cars", "")}'],
            'disabled expression' => ['&#123;strtoupper(TEXT.question)&#125;', '{strtoupper(TEXT.question)}'],
        ];
        $data = [];
        foreach ($texts as $description => $text) {
            foreach (['with category' => 'Category', 'without category' => ''] as $variant => $category) {
                $data["$description, $variant, new response"] = ['view', "$category|$text[0]", $text[1]];
                $data["$description, $variant, existing response"] = ['editdata', "$category|$text[0]", $text[2] ?? $text[1]];
            }
        }
        return $data;
    }

    /**
     * The answer text is only text in the options of the data entry pages, and adds nothing else to the page.
     * @dataProvider dataEntryAnswerTexts
     * @param string $page "view" for data entry of a new response, "editdata" for an existing one
     * @param string $stored Answer text as stored, with the category
     * @param string $shown Answer text as shown to the user, TEXT stands for the code of the text question
     * @return void
     */
    public function testAnswerTextInDataEntryIsOnlyText(string $page, string $stored, string $shown): void
    {
        $answers = $this->saveTexts($stored);
        $texts = [];
        foreach ($this->loadHtml($this->getDataEntryPage($page))->getElementsByTagName('select') as $list) {
            if (strpos($list->getAttribute('name'), 'Q' . self::$question->qid) === false) {
                continue;
            }
            foreach ($list->getElementsByTagName('option') as $option) {
                if ($option->getAttribute('value') !== '') {
                    $this->assertSame(['value'], array_keys($this->getAttributes($option)));
                    $this->assertSame(0, $option->getElementsByTagName('*')->length);
                    $texts[] = $option->textContent;
                }
            }
        }
        $this->assertSame(array_fill(0, count($answers), str_replace('TEXT', self::$textQuestion->title, $shown)), $texts);
    }

    /**
     * Stored answer texts with the text to be shown in the printable survey, which doesn't evaluate expressions.
     * @return array<string, array{string, string}>
     */
    public function printedAnswerTexts(): array
    {
        return [
            'part of a tag as answer' => ['Category|<img src="image.png" alt="|" />', '(Category)'],
            'part of a tag as category' => ['<img src="image.png" alt="|" title="added" />', '" title="added" />'],
            'quote' => ['Test " title="added|Test " title="added', '(Test " title="added) Test " title="added'],
            'HTML tags' => ['<b>Cars</b>|<b>Bold</b> &lt;i&gt;', '(Cars) Bold <i>'],
            'less-than sign' => ['Age <18|Age <18', '(Age <18) Age <18'],
            'encoded ampersand' => ['Salt &amp; pepper|Salt &amp; pepper', '(Salt & pepper) Salt & pepper'],
            'no category' => ['|<b>Bold</b>', 'Bold'],
            'expression' => ['Category|{if(1 == 1, "Cars", "Bikes")}', '(Category) {if(1 == 1, "Cars", "Bikes")}'],
        ];
    }

    /**
     * The category name and the answer text are only text in the printable survey, and add nothing else to the page.
     * @dataProvider printedAnswerTexts
     * @param string $stored Answer text as stored, with the category
     * @param string $shown Text as shown to the user
     * @return void
     */
    public function testAnswerTextInPrintableSurveyIsOnlyText(string $stored, string $shown): void
    {
        $answers = $this->saveTexts($stored);
        \Yii::import('application.controllers.admin.PrintableSurvey', true);
        $controller = new DummyController('dummyid');
        \Yii::app()->setController($controller);
        $html = (new \PrintableSurvey($controller, 'printablesurvey'))->index(self::$surveyId, 'en', true);

        $texts = [];
        $items = (new \DOMXPath($this->loadHtml($html)))->query('//ul[contains(@class, "list-print-answers")]/li');
        foreach ($items as $item) {
            $elements = [];
            foreach ($item->getElementsByTagName('*') as $element) {
                $elements[] = $element->nodeName;
            }
            // The empty radio button in front of the text
            $this->assertSame(['div', 'span'], $elements);
            $texts[] = trim(preg_replace('/\s+/', ' ', $item->textContent));
        }
        $this->assertSame(array_fill(0, count($answers), $shown), array_slice($texts, 0, count($answers)));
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
            // The search has to find the text as it is shown, so an entity is decoded for the search token, too
            'entity shown as a character' => ['Joe &apos;s', 'Joe &apos;s', "Joe 's"],
            // The browser collapses whitespace when it shows the text, so the search token collapses it, too
            'collapsed whitespace' => ['Salt   &amp; pepper', 'Salt   &amp; pepper', 'Salt & pepper'],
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
