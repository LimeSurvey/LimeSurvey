<?php

namespace ls\tests;

require_once APPPATH . 'extensions/admin/survey/SurveySidemenuWidget/SideMenuActiveItemMapper.php';

/**
 * The survey side menu marks the entry of the current page, also on sub-pages
 * and on installations in a subdirectory.
 */
class SideMenuActiveItemMapperTest extends TestBaseClass
{
    /** @var string|null Request URI of the request before the test */
    private $originalRequestUri;

    /** @var string Base URL of the request before the test */
    private $originalBaseUrl;

    /**
     * Saves the request URI and base URL, which the tests change.
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->originalRequestUri = $this->requestUriProperty()->getValue(\Yii::app()->request);
        $this->originalBaseUrl = \Yii::app()->request->getBaseUrl();
    }

    /**
     * Restores the request URI and base URL.
     * @return void
     */
    public function tearDown(): void
    {
        $this->requestUriProperty()->setValue(\Yii::app()->request, $this->originalRequestUri);
        \Yii::app()->request->setBaseUrl($this->originalBaseUrl);
        parent::tearDown();
    }

    /**
     * Pages of an installation in a subdirectory and their side menu entries.
     * @return array<string, array{string, string, string}> Current URL, entry URL and entry name
     */
    public static function subdirectoryPagesProvider(): array
    {
        return [
            'Participants sub-page' => [
                '/limesurvey/index.php/admin/tokens/sa/browse/surveyid/123',
                '/limesurvey/index.php/admin/tokens/sa/index/surveyid/123',
                'Participants',
            ],
            'Quotas sub-page' => [
                '/limesurvey/index.php/quotas/editQuota?surveyid=123&quota_id=1',
                '/limesurvey/index.php/quotas/index?surveyid=123',
                'Quotas',
            ],
            'Assessments page' => [
                '/limesurvey/index.php/assessment/index?surveyid=123',
                '/limesurvey/index.php/assessment/index?surveyid=123',
                'Assessments',
            ],
        ];
    }

    /**
     * On an installation in a subdirectory, the entry of the current page matches.
     * @dataProvider subdirectoryPagesProvider
     * @param string $currentUrl URL of the current page
     * @param string $menuItemUrl URL of the side menu entry
     * @param string $menuItemName Name of the side menu entry
     * @return void
     */
    public function testEntryOfCurrentPageMatchesInSubdirectory($currentUrl, $menuItemUrl, $menuItemName)
    {
        $this->setRequest('/limesurvey', $currentUrl);

        $this->assertTrue((new \SideMenuActiveItemMapper())->match($menuItemUrl, $menuItemName, 123));
    }

    /**
     * On an installation in a subdirectory, the Participants entry matches participant pages only.
     * @return void
     */
    public function testParticipantsEntryMatchesParticipantPagesOnlyInSubdirectory()
    {
        $this->setRequest('/limesurvey', '/limesurvey/index.php/assessment/index?surveyid=123');

        $this->assertFalse((new \SideMenuActiveItemMapper())->match(
            '/limesurvey/index.php/admin/tokens/sa/index/surveyid/123',
            'Participants',
            123
        ));
    }

    /**
     * On an installation in the web root, the entry of a sub-page matches.
     * @return void
     */
    public function testEntryOfSubPageMatchesInWebRoot()
    {
        $this->setRequest('', '/index.php/admin/tokens/sa/browse/surveyid/123');

        $this->assertTrue((new \SideMenuActiveItemMapper())->match(
            '/index.php/admin/tokens/sa/index/surveyid/123',
            'Participants',
            123
        ));
    }

    /**
     * Sets the base URL and the URI of the current request.
     * @param string $baseUrl Installation directory, empty for the web root
     * @param string $requestUri URI of the current page
     * @return void
     */
    private function setRequest($baseUrl, $requestUri)
    {
        \Yii::app()->request->setBaseUrl($baseUrl);
        $this->requestUriProperty()->setValue(\Yii::app()->request, $requestUri);
    }

    /**
     * Gets the private property that holds the URI of the current request.
     * @return \ReflectionProperty Accessible request URI property of CHttpRequest
     */
    private function requestUriProperty()
    {
        $property = new \ReflectionProperty(\CHttpRequest::class, '_requestUri');
        $property->setAccessible(true);
        return $property;
    }
}
