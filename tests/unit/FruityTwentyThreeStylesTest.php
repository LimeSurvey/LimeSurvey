<?php

namespace ls\tests;

/**
 * Tests for the style files of the survey theme fruity_twentythree that are only loaded on some pages.
 *
 * @group template
 */
class FruityTwentyThreeStylesTest extends TestBaseClass
{
    private const ARROWS = '/\.ls-navigator-arrows\b/';

    /**
     * Finds the selectors that can match elements outside of the survey.
     *
     * @param string $css The styles
     * @param string $surveyElement Regular expression for the elements of the survey
     * @return string[] The selectors that don't require one of these elements
     */
    private function findUnlimitedSelectors(string $css, string $surveyElement): array
    {
        // Without comments, and without the conditions around rules, e.g. @media
        $css = preg_replace(['~/\*.*?\*/~s', '/@[^{;]+\{/'], '', $css);
        // An element in these brackets is only an alternative or excluded. This also removes the commas in them.
        $css = preg_replace('/:(?:is|where|not)(\((?:[^()]++|(?1))*\))/', '', $css);
        preg_match_all('/([^{};]+)\{/', $css, $matches);
        $selectors = array_map('trim', explode(',', implode(',', $matches[1])));
        return array_values(preg_grep($surveyElement, $selectors, PREG_GREP_INVERT));
    }

    /**
     * The styles are also loaded into the website around an embedded survey, so every rule must be limited to the survey.
     *
     * @dataProvider styleProvider
     * @param string $file Name of the style file
     * @param string $surveyElement Regular expression for the elements of the survey
     * @return void
     */
    public function testStylesDoNotReachTheEmbeddingWebsite(string $file, string $surveyElement): void
    {
        $css = file_get_contents(App()->getConfig('standardthemerootdir') . '/fruity_twentythree/css/' . $file);
        $this->assertNotEmpty($css);
        $this->assertSame([], $this->findUnlimitedSelectors($css, $surveyElement));
    }

    /**
     * The style files.
     *
     * @return array[] Arguments of testStylesDoNotReachTheEmbeddingWebsite()
     */
    public function styleProvider(): array
    {
        return [
            'arrows' => ['navigator-arrows.css', self::ARROWS],
            'thank you page' => ['thank-you-page.css', '/#dynamicReloadContainer\b|\.completed-(wrapper|text)\b/'],
        ];
    }

    /**
     * The check above recognizes rules that are not limited to the survey.
     *
     * @dataProvider unlimitedSelectorProvider
     * @param string $selector A selector that also matches elements outside of the survey
     * @return void
     */
    public function testUnlimitedSelectorsAreFound(string $selector): void
    {
        $css = '.ls-navigator-arrows > :is(a, b:not(.c)) {top: 0} @media print { ' . $selector . ' {top: 0} }';
        $this->assertCount(1, $this->findUnlimitedSelectors($css, self::ARROWS));
    }

    /**
     * Selectors that also match elements outside of the survey.
     *
     * @return array[] Arguments of testUnlimitedSelectorsAreFound()
     */
    public function unlimitedSelectorProvider(): array
    {
        return [
            'page' => ['html body .btn'],
            'one of a list' => ['.ls-navigator-arrows .btn, :root .btn'],
            'survey is only an alternative' => [':is(.ls-navigator-arrows, .other:not(.btn))'],
            'survey is excluded' => ['div:not(.ls-navigator-arrows)'],
        ];
    }
}
