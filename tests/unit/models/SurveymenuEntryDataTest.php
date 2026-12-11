<?php

namespace ls\tests;

class SurveymenuEntryDataTest extends TestBaseClass
{
    /**
     * Build a SurveymenuEntryData from a fake menu entry.
     * @param string $menuLink
     * @param string $data
     * @return \SurveymenuEntryData
     */
    private function applyData($menuLink, $data)
    {
        $menuEntry = new \SurveymenuEntries();
        $menuEntry->name = 'testentry';
        $menuEntry->menu_link = $menuLink;
        $menuEntry->data = $data;

        $entryData = new \SurveymenuEntryData();
        $entryData->apply($menuEntry);
        return $entryData;
    }

    /**
     * An external link is never loaded with pjax, even if pjaxed is not set or set to true.
     */
    public function testExternalLinkIsNotPjaxed()
    {
        $entryData = $this->applyData('https://www.example.org', '{"render":{"link":{"external":1,"data":{}}}}');
        $this->assertTrue($entryData->linkExternal);
        $this->assertFalse($entryData->pjaxed);

        $entryData = $this->applyData('https://www.example.org', '{"render":{"link":{"external":true,"pjaxed":true}}}');
        $this->assertFalse($entryData->pjaxed);
    }

    /**
     * Internal links are pjaxed by default, unless pjaxed is set to false.
     */
    public function testInternalLinkPjaxSetting()
    {
        $entryData = $this->applyData('admin/index', '{"render":{"link":{"data":{}}}}');
        $this->assertFalse($entryData->linkExternal);
        $this->assertTrue($entryData->pjaxed);

        $entryData = $this->applyData('admin/index', '{"render":{"link":{"pjaxed":false}}}');
        $this->assertFalse($entryData->pjaxed);
    }

    /**
     * A full URL set as external link is used as is.
     */
    public function testExternalFullUrlIsKept()
    {
        $entryData = $this->applyData('https://www.example.org/path', '{"render":{"link":{"external":1,"data":{}}}}');
        $this->assertSame('https://www.example.org/path', $entryData->linkCreator());

        $entryData = $this->applyData('https://www.example.org/path?a=1', '{"render":{"link":{"external":1,"data":{"b":"2"}}}}');
        $this->assertSame('https://www.example.org/path?a=1&b=2', $entryData->linkCreator());

        $entryData = $this->applyData('//www.example.org/path', '{"render":{"link":{"external":1,"data":{}}}}');
        $this->assertSame('//www.example.org/path', $entryData->linkCreator());
    }

    /**
     * An external link with another scheme than http(s) is never used as is.
     * @dataProvider unsafeLinkProvider
     * @param string $link
     * @return void
     */
    public function testExternalLinkWithUnsafeSchemeIsNotKept($link)
    {
        // Routes are made absolute by the controller, independent of the host of the test environment
        $previousController = \Yii::app()->getController();
        \Yii::app()->setController(new class ('dummy') extends \CController {
            /**
             * Builds a fake absolute URL from the route.
             * @param string $route
             * @param array $params
             * @param string $schema
             * @param string $ampersand
             * @return string
             */
            public function createAbsoluteUrl($route, $params = array(), $schema = '', $ampersand = '&')
            {
                return 'https://limesurvey.example.org/index.php/' . $route;
            }
        });
        try {
            $entryData = $this->applyData($link, '{"render":{"link":{"external":1,"data":{}}}}');
            $this->assertSame('https://limesurvey.example.org/index.php/' . $link, $entryData->linkCreator());
        } finally {
            \Yii::app()->setController($previousController);
        }
    }

    /**
     * The menu entry refuses links with another scheme than http(s).
     * @dataProvider unsafeLinkProvider
     * @param string $link
     * @return void
     */
    public function testMenuEntryRefusesUnsafeScheme($link)
    {
        $menuEntry = new \SurveymenuEntries();
        $menuEntry->menu_link = $link;
        $menuEntry->validate(['menu_link']);
        $this->assertTrue($menuEntry->hasErrors('menu_link'));
    }

    /**
     * The menu entry accepts routes and http(s) URLs.
     * @return void
     */
    public function testMenuEntryAcceptsRoutesAndHttpUrls()
    {
        foreach (['', 'surveyAdministration/view', 'https://www.example.org/path?a=1', 'HTTP://www.example.org', '//www.example.org'] as $link) {
            $menuEntry = new \SurveymenuEntries();
            $menuEntry->menu_link = $link;
            $menuEntry->validate(['menu_link']);
            $this->assertFalse($menuEntry->hasErrors('menu_link'), $link);
        }
    }

    /**
     * Links with a scheme that must not be used in the side menu.
     * @return array
     */
    public static function unsafeLinkProvider()
    {
        return [
            ['javascript://%0aalert(document.cookie)'],
            ['JavaScript://comment'],
            [' javascript://comment'],
            ["java\tscript://comment"],
            ['data://text/html,test'],
            ['vbscript://comment'],
        ];
    }
}
