<?php

namespace ls\tests\unit\helpers;

use LayoutHelper;
use ls\tests\TestBaseClass;

/**
 * Test the document title (browser page title) of admin pages.
 */
class LayoutHelperDocumentTitleTest extends TestBaseClass
{
    /**
     * The topbar title is used first.
     */
    public function testTopbarTitle()
    {
        $title = LayoutHelper::getDocumentTitle([
            'topbar' => ['title' => '<b>Global settings</b>'],
            'pageTitle' => 'Other title',
        ]);
        $this->assertSame('Global settings', $title);
    }

    /**
     * Names encoded in the topbar title are not encoded twice in the document title.
     */
    public function testTopbarTitleWithEncodedName()
    {
        $title = LayoutHelper::getDocumentTitle([
            'topbar' => ['title' => 'User group: ' . \CHtml::encode("Grp '1' & <i>")],
        ]);
        $this->assertSame("User group: Grp '1' & <i>", $title);
    }

    /**
     * Parent pages of the topbar title follow it, most specific first; their plain text is not decoded.
     */
    public function testTopbarTitleWithParents()
    {
        $title = LayoutHelper::getDocumentTitle([
            'topbar' => [
                'title' => \CHtml::encode('Audit & log'),
                'titleParents' => [
                    ['text' => 'Plugins &amp; more', 'href' => '/admin/pluginmanager'],
                    ['text' => 'Settings', 'href' => '/admin/settings'],
                ],
            ],
        ]);
        $this->assertSame('Audit & log - Settings - Plugins &amp; more', $title);
    }

    /**
     * Parents without text or link are left out of the topbar and the document title.
     */
    public function testTopbarTitleParentsWithoutTextOrLink()
    {
        $pageData = [
            'topbar' => [
                'title' => 'AuditLog',
                'titleParents' => [
                    ['href' => '/admin/a'],
                    ['text' => '', 'href' => '/admin/b'],
                    ['text' => 'No link'],
                    'not an array',
                    ['text' => 'Plugins', 'href' => '/admin/pluginmanager'],
                ],
            ],
        ];
        $this->assertSame(
            [['text' => 'Plugins', 'href' => '/admin/pluginmanager']],
            LayoutHelper::getTitleParents($pageData)
        );
        $this->assertSame('AuditLog - Plugins', LayoutHelper::getDocumentTitle($pageData));
    }

    /**
     * Parents are not shown with a survey title bar, so the document title doesn't get them either.
     */
    public function testTopbarTitleParentsIgnoredWithTitleBar()
    {
        $pageData = [
            'topbar' => [
                'title' => 'AuditLog',
                'titleParents' => [['text' => 'Plugins', 'href' => '/admin/pluginmanager']],
            ],
            'title_bar' => ['title' => 'My survey'],
        ];
        $this->assertSame([], LayoutHelper::getTitleParents($pageData));
        $this->assertSame('AuditLog', LayoutHelper::getDocumentTitle($pageData));
    }

    /**
     * Pages without topbar or title bar title (e.g. the dashboard) use the page title.
     */
    public function testPageTitleWithoutTopbarAndTitleBar()
    {
        $title = LayoutHelper::getDocumentTitle(['pageTitle' => 'Dashboard']);
        $this->assertSame('Dashboard', $title);
    }

    /**
     * Pages without any title get none (only the site name is shown).
     */
    public function testNoTitle()
    {
        $this->assertNull(LayoutHelper::getDocumentTitle([]));
        $this->assertNull(LayoutHelper::getDocumentTitle(['pageTitle' => '']));
    }

    /**
     * The subaction is put in front of the survey title of the title bar.
     */
    public function testSubactionBeforeSurveyTitle()
    {
        $title = LayoutHelper::getDocumentTitle([
            'title_bar' => ['title' => 'My survey (ID:123456)'],
            'subaction' => 'Survey theme options',
            'pageTitle' => 'Other title',
        ]);
        $this->assertSame('Survey theme options - My survey (ID:123456)', $title);
    }
}
