<?php

namespace ls\tests;


class SurveyMenuEntriesTest extends BaseModelTestCase
{
    protected $modelClassName = \SurveymenuEntries::class;

    /**
     * Build a menu entry with the given icon.
     * @param string $iconType the menu icon type (remix, fontawesome or image)
     * @param string $icon the icon class or image URL
     * @return \SurveymenuEntries
     */
    private function menuEntryWithIcon($iconType, $icon)
    {
        $menuEntry = new \SurveymenuEntries();
        $menuEntry->menu_icon_type = $iconType;
        $menuEntry->menu_icon = $icon;
        return $menuEntry;
    }

    /**
     * Font icons are named by their icon name.
     */
    public function testFontIconIsNamedByItsIconName()
    {
        $this->assertSame(
            "<i class='icon ri-tools-line' role='img' aria-label='ri-tools-line'></i>",
            \SurveymenuEntries::returnMenuIcon($this->menuEntryWithIcon('remix', 'ri-tools-line'))
        );
        $this->assertSame(
            "<i class='fa fa-star' role='img' aria-label='star'></i>",
            \SurveymenuEntries::returnMenuIcon($this->menuEntryWithIcon('fontawesome', 'star'))
        );
    }

    /**
     * Image icons have the file name, without path, extension, query and fragment, as alternative text.
     */
    public function testImageIconAlternativeTextIsTheFileName()
    {
        $images = [
            '/upload/images/star.svg',
            'star.svg',
            'https://example.org/img/star.svg?v=1.2',
            'https://example.org/img/star.png#part.2',
        ];
        foreach ($images as $image) {
            $this->assertStringContainsString(
                'alt="star"',
                \SurveymenuEntries::returnMenuIcon($this->menuEntryWithIcon('image', $image)),
                $image
            );
        }
    }

    /**
     * The icon name and the alternative text are HTML encoded.
     */
    public function testIconNamesAreEncoded()
    {
        $html = \SurveymenuEntries::returnMenuIcon($this->menuEntryWithIcon('remix', 'ri-a "b" & <c>'));
        $this->assertStringContainsString("aria-label='ri-a &quot;b&quot; &amp; &lt;c&gt;'", $html);
        $this->assertStringNotContainsString('<c>', $html);

        $html = \SurveymenuEntries::returnMenuIcon($this->menuEntryWithIcon('image', '/upload/a"b<c>.png'));
        $this->assertStringContainsString('alt="a&quot;b&lt;c&gt;"', $html);
    }
}
