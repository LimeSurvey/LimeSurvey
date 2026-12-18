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

        $entryData = $this->applyData('ftp://files.example.org/', '{"render":{"link":{"external":1,"data":{}}}}');
        $this->assertSame('ftp://files.example.org/', $entryData->linkCreator());

        $entryData = $this->applyData('slack://channel?team=T123&id=C123', '{"render":{"link":{"external":1,"data":{}}}}');
        $this->assertSame('slack://channel?team=T123&id=C123', $entryData->linkCreator());
    }

    /**
     * An external link with a blocked scheme is never used as is.
     * @dataProvider unsafeLinkProvider
     * @param string $link the link with a blocked scheme
     * @return void
     */
    public function testExternalLinkWithUnsafeSchemeIsNotKept($link)
    {
        // Routes are made absolute by the controller, independent of the host of the test environment
        $previousController = \Yii::app()->getController();
        \Yii::app()->setController(new class ('dummy') extends \CController {
            /**
             * Builds a fake absolute URL from the route.
             * @param string $route the route of the menu entry
             * @param array $params the query parameters, unused
             * @param string $schema the schema of the URL, unused
             * @param string $ampersand the parameter separator, unused
             * @return string the fake absolute URL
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
     * The menu entry refuses links with a blocked scheme.
     * @dataProvider unsafeLinkProvider
     * @param string $link the link with a blocked scheme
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
     * The menu entry accepts routes and URLs with any scheme that is not blocked, including the links of apps.
     * @return void
     */
    public function testMenuEntryAcceptsRoutesAndAllowedUrls()
    {
        $links = [
            '',
            'surveyAdministration/view',
            'https://www.example.org/path?a=1',
            'HTTP://www.example.org',
            '//www.example.org',
            'ftp://files.example.org/',
            'sftp://files.example.org/',
            'slack://channel?team=T123&id=C123',
            'msteams://teams.microsoft.com/l/channel/1',
            'mailto:survey@example.org',
        ];
        foreach ($links as $link) {
            $menuEntry = new \SurveymenuEntries();
            $menuEntry->menu_link = $link;
            $menuEntry->validate(['menu_link']);
            $this->assertFalse($menuEntry->hasErrors('menu_link'), $link);
        }
    }

    /**
     * An unchanged stored link is not validated again, so other fields and the ordering can still be saved.
     * A changed link is still validated.
     * @return void
     */
    public function testStoredLinkIsOnlyValidatedWhenChanged()
    {
        $menuEntry = \SurveymenuEntries::model()->find();
        $this->assertNotNull($menuEntry, 'The test database has no survey menu entry.');
        $originalLink = $menuEntry->menu_link;
        \SurveymenuEntries::model()->updateByPk($menuEntry->id, ['menu_link' => 'javascript://legacy']);
        try {
            $storedEntry = \SurveymenuEntries::model()->findByPk($menuEntry->id);
            $storedEntry->ordering = (int) $storedEntry->ordering + 1;
            $storedEntry->validate(['menu_link']);
            $this->assertFalse($storedEntry->hasErrors('menu_link'));

            $storedEntry->menu_link = 'javascript://other';
            $storedEntry->validate(['menu_link']);
            $this->assertTrue($storedEntry->hasErrors('menu_link'));
        } finally {
            \SurveymenuEntries::model()->updateByPk($menuEntry->id, ['menu_link' => $originalLink]);
        }
    }

    /**
     * A plugin entry with an allowed link is added, one with a link that is refused is not added and returns null.
     * @return void
     */
    public function testStaticAddMenuEntryOnlyAddsValidEntries()
    {
        $menuEntryArray = [
            'name' => 'testpluginentry',
            'title' => 'Test plugin entry',
            'menu_title' => 'Test plugin entry',
            'menu_description' => 'Test plugin entry',
            'menu_icon' => 'ri-link',
            'menu_icon_type' => 'remix',
            'menu_link' => 'javascript://comment',
            'linkExternal' => true,
            'hideOnSurveyState' => false,
            'manualParams' => '',
            'addSurveyId' => false,
            'addQuestionGroupId' => false,
            'addQuestionId' => false,
        ];
        try {
            $this->assertNull(\SurveymenuEntries::staticAddMenuEntry(1, $menuEntryArray));
            $this->assertNull(\SurveymenuEntries::model()->findByAttributes(['name' => 'testpluginentry']));

            $menuEntryArray['menu_link'] = 'https://www.example.org';
            $entryId = \SurveymenuEntries::staticAddMenuEntry(1, $menuEntryArray);
            $this->assertNotNull($entryId);
            $this->assertSame('https://www.example.org', \SurveymenuEntries::model()->findByPk($entryId)->menu_link);
        } finally {
            // Plain delete: the plugin events of the model are not available when another test left the update mode on
            \Yii::app()->db->createCommand()->delete('{{surveymenu_entries}}', 'name = :name', [':name' => 'testpluginentry']);
        }
    }

    /**
     * Links with a blocked scheme, which must not be used in the side menu.
     * @return array the links, one per data set
     */
    public static function unsafeLinkProvider()
    {
        return [
            ['javascript://comment'],
            ['JavaScript://comment'],
            [' javascript://comment'],
            ["java\tscript://comment"],
            ['data://text/html,test'],
            ['data:text/html,test'],
            ['vbscript://comment'],
        ];
    }
}
