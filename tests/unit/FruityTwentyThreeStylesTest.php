<?php

namespace ls\tests;

/**
 * Tests for the style files of the survey theme fruity_twentythree that are only loaded on some pages.
 *
 * @group template
 */
class FruityTwentyThreeStylesTest extends TestBaseClass
{
    /**
     * The styles are also loaded into the website around an embedded survey, so every rule must be limited to the survey.
     *
     * @dataProvider styleProvider
     * @param string $file Name of the style file
     * @param string $surveyElement Regular expression for the elements of the survey, one of them must be in each selector
     * @return void
     */
    public function testStylesDoNotReachTheEmbeddingWebsite(string $file, string $surveyElement): void
    {
        $css = file_get_contents(App()->getConfig('standardthemerootdir') . '/fruity_twentythree/css/' . $file);
        $css = preg_replace('~/\*.*?\*/~s', '', $css);
        preg_match_all('/([^{};@]+)\{/', preg_replace('/@[^{;]+\{/', '', $css), $matches);
        $this->assertNotEmpty($matches[1]);
        foreach ($matches[1] as $selectorList) {
            // Not the commas in brackets, e.g. in :is(.a, .b)
            foreach (preg_split('/(\((?:[^()]++|(?1))*\))(*SKIP)(*FAIL)|,/', $selectorList) as $selector) {
                $this->assertMatchesRegularExpression($surveyElement, trim($selector));
            }
        }
    }

    /**
     * The style files.
     *
     * @return array[] Arguments of testStylesDoNotReachTheEmbeddingWebsite()
     */
    public function styleProvider(): array
    {
        return [
            'arrows' => ['navigator-arrows.css', '/\.ls-navigator-arrows\b/'],
            'thank you page' => ['thank-you-page.css', '/#dynamicReloadContainer\b|\.completed-(wrapper|text)\b/'],
        ];
    }
}
