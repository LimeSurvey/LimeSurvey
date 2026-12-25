<?php

namespace ls\tests;

/**
 * The login page and the logout link remove the survey data the React editor
 * stored in the browser, so it can't be read after a logout (issue #21008).
 */
class StoredEditorDataTest extends TestBaseClass
{
    /**
     * The key is the one the editor stores its data with, see
     * editor/src/helpers/tests/authState.test.js. It is set first, as open
     * editors are only notified when there is something to remove.
     */
    private const REMOVE_DATA = "localStorage.setItem('REACT_QUERY_OFFLINE_CACHE', '');"
        . " window.localStorage.removeItem('REACT_QUERY_OFFLINE_CACHE');";

    /** @var \CController|null The controller before the test */
    private $originalController;

    /** @var mixed The logged in user before the test */
    private $originalLoginId;

    /**
     * Remember the current controller and user, and use a controller that can
     * render views.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->originalController = \Yii::app()->getController();
        $this->originalLoginId = \Yii::app()->session['loginID'];
        \Yii::app()->setController(new DummyController('dummyid'));
    }

    /**
     * Restore the controller and user.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        \Yii::app()->setController($this->originalController);
        \Yii::app()->session['loginID'] = $this->originalLoginId;
        parent::tearDown();
    }

    /**
     * This covers a logout or an expired session without an open editor.
     *
     * @return void
     */
    public function testLoginPageRemovesStoredEditorData(): void
    {
        $html = \Yii::app()->getController()->renderPartial(
            '/admin/authentication/login',
            [
                'pluginContent' => ['Authdb' => new \LimeSurvey\PluginManager\PluginEventContent()],
                'language' => 'default',
            ],
            true
        );

        $this->assertStringContainsString('id="loginform"', $html);
        $this->assertStringContainsString(self::REMOVE_DATA, $html);
    }

    /**
     * A single sign-on plugin may skip the login page after a logout.
     *
     * @return void
     */
    public function testLogoutLinkRemovesStoredEditorData(): void
    {
        \Yii::app()->session['loginID'] = 1;

        $html = \Yii::app()->getController()->renderPartial(
            '/layouts/adminmenu',
            [
                'sitename' => 'Test',
                'activesurveyscount' => 0,
                'showupdate' => false,
                'extraMenus' => [],
                'adminNotifications' => '',
                'dataForConfigMenu' => [
                    'activesurveyscount' => 0,
                    'surveyscount' => 0,
                    'userscount' => 1,
                    'comfortUpdateKey' => '',
                ],
            ],
            true
        );

        $document = new \DOMDocument();
        $document->loadHTML($html, LIBXML_NOERROR);
        $links = (new \DOMXPath($document))->query('//a[contains(@href, "logout")]');

        $this->assertCount(1, $links);
        $this->assertStringContainsString(self::REMOVE_DATA, $links->item(0)->getAttribute('onclick'));
    }
}
