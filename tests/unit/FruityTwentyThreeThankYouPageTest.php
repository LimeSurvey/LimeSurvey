<?php

namespace ls\tests;

/**
 * Tests for the thank you page of the survey theme fruity_twentythree.
 *
 * @group template
 */
class FruityTwentyThreeThankYouPageTest extends TestBaseClass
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
     * Plugins find the page by its class, and the styles find the end url by its class.
     *
     * @dataProvider templateProvider
     * @param string $template File name of the page
     * @return void
     */
    public function testMarkup(string $template): void
    {
        $link = ['show' => true, 'sUrl' => 'https://example.invalid/answers', 'sTitle' => ''];
        $surveyInfo = [
            'class' => ['submitwrapper' => 'completed-wrapper', 'submitwrappertext' => 'completed-text'],
            'aCompleted' => [
                'showDefault' => false,
                'sEndText' => '<a href="https://example.invalid/custom">Custom end message</a>',
                'aPrintAnswers' => $link,
                'aPublicStatistics' => $link,
                'sSurveylsUrl' => 'https://example.invalid/end',
                'sSurveylsUrlDescription' => 'Back to our website',
            ],
            'aAssessments' => ['show' => false],
        ];
        \Template::resetInstance();
        $theme = \Template::getInstance(self::THEME);
        // Passed to the include, as the renderer sets the classes and attributes of the current theme
        $html = App()->twigRenderer->convertTwigToHtml(
            "{{ include('./subviews/content/$template', test) }}",
            ['test' => ['aSurveyInfo' => $surveyInfo]],
            $theme
        );
        $document = new \DOMDocument();
        @$document->loadHTML($html);
        $xpath = new \DOMXPath($document);
        $page = '//div[@class="completed-wrapper ls-thank-you-page"]/div[@class="completed-text"]';

        $this->assertCount(1, $xpath->query($page));
        $endUrls = $xpath->query($page . '/a[@class="ls-end-url"]');
        $this->assertCount(1, $endUrls);
        $this->assertSame('Back to our website', $endUrls->item(0)->textContent);
        $this->assertCount(1, $xpath->query('//a/span[contains(@class, "ri-printer-line")]'));
        $this->assertCount(1, $xpath->query('//a/span[contains(@class, "ri-bar-chart-2-line")]'));
        $this->assertSame(substr_count($html, '<a '), substr_count($html, '</a>'));
    }

    /**
     * Templates of the thank you page.
     *
     * @return array[] Arguments of testMarkup()
     */
    public function templateProvider(): array
    {
        return [
            'active survey' => ['submit.twig'],
            'inactive survey' => ['submit_preview.twig'],
        ];
    }
}
