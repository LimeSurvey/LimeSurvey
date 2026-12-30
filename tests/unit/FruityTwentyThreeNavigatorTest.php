<?php

namespace ls\tests;

/**
 * Tests for the arrow buttons of the survey theme fruity_twentythree.
 *
 * Themes extending it can have own styles for the buttons, so their markup must stay the same.
 *
 * @group template
 */
class FruityTwentyThreeNavigatorTest extends TestBaseClass
{
    private const THEME = 'fruity_twentythree';

    /**
     * Restores the theme instance.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        \Template::resetInstance();
        parent::tearDown();
    }

    /**
     * Renders the navigator of a survey page.
     *
     * @param array $page Differences to a question page with Previous and Next, as survey data
     * @return string The HTML
     */
    private function renderNavigator(array $page = []): string
    {
        $button = static function (string $name) {
            return 'type="submit" id="ls-button-' . $name . '"';
        };
        $surveyInfo = array_replace_recursive([
            'format' => 'G',
            'include_content' => 'main',
            'popupPreview' => false,
            'bShowClearAll' => false,
            'aQuestionIndex' => ['bShow' => false],
            'aNavigator' => [
                'disabled' => '',
                'aMovePrev' => ['show' => true],
                'aMoveNext' => ['show' => true, 'value' => 'movenext'],
                'load' => ['show' => 'N'],
                'save' => ['show' => 'N'],
            ],
            'id' => ['navigatorcontainer' => 'navigator-container'],
            'class' => [
                'navigatorcontainer' => '',
                'navigatorbuttonl' => '',
                'navigatorbuttonr' => '',
                'navigatorbuttonprev' => 'ls-move-previous-btn',
                'navigatorbuttonnext' => 'ls-move-next-btn',
                'navigatorbuttonsubmit' => 'ls-move-submit-btn',
            ],
            'attr' => [
                'navigatorcontainer' => '',
                'navigatorbuttonl' => '',
                'navigatorbuttonprev' => $button('previous'),
                'navigatorbuttonnext' => $button('submit'),
                'navigatorbuttonsubmit' => $button('submit'),
            ],
            'mandViolation' => '',
            'mandSoft' => '',
            'mandNonSoft' => '',
            'showPopups' => 1,
        ], $page);
        \Template::resetInstance();
        $theme = \Template::getInstance(self::THEME);
        // Passed to the include, as the renderer sets the classes and attributes of the current theme
        return App()->twigRenderer->convertTwigToHtml(
            "{{ include('./subviews/navigation/navigator.twig', test) }}",
            ['test' => ['aSurveyInfo' => $surveyInfo]],
            $theme
        );
    }

    /**
     * An arrow that can't be used is shown disabled. "Start survey" and "Submit" are in the row above the arrows.
     *
     * @dataProvider pageProvider
     * @param array $page Differences to a question page with Previous and Next
     * @param bool $isMainButtonAbove Whether "Start survey" or "Submit" is on the page
     * @param string[] $arrows The arrows added to the buttons of the page
     * @return void
     */
    public function testArrows(array $page, bool $isMainButtonAbove, array $arrows): void
    {
        $html = $this->renderNavigator($page);
        $this->assertSame($isMainButtonAbove, strpos($html, 'order-first') !== false);
        preg_match_all('/<(button|label)[^>]*class="ls-arrow ls-arrow-(\w+)[^>]*>/', $html, $matches, PREG_SET_ORDER);
        $added = array_map(static function (array $match) {
            return $match[2] . (strpos($match[0], ' disabled>') !== false ? ' disabled' : ' active');
        }, $matches);
        $this->assertSame($arrows, $added);
    }

    /**
     * Pages of a survey.
     *
     * @return array[] Arguments of testArrows()
     */
    public function pageProvider(): array
    {
        $noPrevious = ['aMovePrev' => ['show' => false]];
        $submit = ['aMoveNext' => ['value' => 'movesubmit']];
        return [
            'question page' => [[], false, []],
            'previous not allowed' => [['aNavigator' => $noPrevious], false, ['previous disabled']],
            'welcome page' => [
                ['include_content' => 'firstpage', 'aNavigator' => $noPrevious],
                true,
                ['previous disabled', 'next active'],
            ],
            'last page' => [['aNavigator' => $submit], true, ['next disabled']],
            'all in one' => [['format' => 'A', 'aNavigator' => $noPrevious + $submit], true, []],
            'preview of a question' => [['popupPreview' => true], false, []],
        ];
    }

    /**
     * The buttons keep the markup that styles and scripts of themes extending fruity_twentythree rely on.
     *
     * @return void
     */
    public function testButtonsKeepTheirMarkup(): void
    {
        $document = new \DOMDocument();
        @$document->loadHTML($this->renderNavigator());
        $xpath = new \DOMXPath($document);
        $columns = '//*[@id="navigator-container"][contains(@class, "row navigator")]/div';
        $previous = $xpath->query(
            $columns . '[1][contains(@class, "col-6 text-start")]/button[@id="ls-button-previous"]'
        );
        $next = $xpath->query($columns . '[2][contains(@class, "col-6 text-end")]/button[@id="ls-button-submit"]');
        $this->assertCount(1, $previous);
        $this->assertCount(1, $next);
        $this->assertSame('Previous', trim($previous->item(0)->textContent));
        $this->assertSame('Next', trim($next->item(0)->textContent));
        $this->assertStringContainsString('ls-move-previous-btn', $previous->item(0)->getAttribute('class'));
        $this->assertStringContainsString('ls-move-next-btn', $next->item(0)->getAttribute('class'));
    }

    /**
     * The quota page has its own navigator, with "End survey" in the row above the arrows.
     *
     * @return void
     */
    public function testQuotaPage(): void
    {
        \Template::resetInstance();
        $theme = \Template::getInstance(self::THEME);
        $surveyInfo = [
            'surveyUrl' => 'https://example.invalid/survey',
            'aQuotas' => ['bShowNavigator' => true, 'sQuotaStep' => 'returnfromquota', 'sUrl' => ''],
            'id' => ['navigator' => 'navigator-container'],
            'class' => [
                'navigatorcollbutton' => 'ls-move-previous-btn',
                'navigatorcolrbutton' => 'ls-move-submit-btn',
            ],
        ];
        $document = new \DOMDocument();
        @$document->loadHTML(App()->twigRenderer->convertTwigToHtml(
            "{{ include('./subviews/content/quotas.twig', test) }}",
            ['test' => ['aSurveyInfo' => $surveyInfo]],
            $theme
        ));
        $xpath = new \DOMXPath($document);
        $navigator = '//*[@id="navigator-container"][contains(@class, "ls-navigator-arrows")]';
        $previous = $xpath->query($navigator . '/div/button[contains(@class, "ls-move-previous-btn")]');
        $endSurvey = $xpath->query($navigator . '/div[contains(@class, "order-first")]/button');

        $this->assertCount(1, $previous);
        $this->assertSame('Previous', trim($previous->item(0)->textContent));
        $this->assertSame('returnfromquota', $previous->item(0)->getAttribute('value'));
        $this->assertCount(1, $endSurvey);
        $this->assertSame('End survey', trim($endSurvey->item(0)->textContent));
        $this->assertCount(1, $xpath->query($navigator . '/button[contains(@class, "ls-arrow-next")][@disabled]'));
    }
}
