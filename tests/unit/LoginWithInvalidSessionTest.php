<?php

namespace ls\tests;

use LimeSurvey\Api\Authentication\SessionUtil;
use LimeSurvey\PluginManager\PluginManager;

/**
 * A request of an open React editor writes its user into the PHP session, also
 * when nobody is logged in to the administration there. The login form has to
 * work nevertheless (issue #21008).
 */
class LoginWithInvalidSessionTest extends TestBaseClass
{
    /** @var array The POST data before the test */
    private $originalPost;

    /** @var array The GET data before the test */
    private $originalGet;

    /** @var \CController|null The controller before the test */
    private $originalController;

    /** @var string The page the last request showed */
    private $page = '';

    /**
     * Let the session look like after a request of the editor.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        \Yii::import('application.controllers.admin.Authentication', true);
        $this->originalPost = $_POST;
        $this->originalGet = $_GET;
        $this->originalController = \Yii::app()->getController();

        \Yii::app()->session->clear();
        \Yii::app()->session['loginID'] = 1;
        \Yii::app()->user->setId(1);
        $_GET = ['sa' => 'login'];
    }

    /**
     * Restore the session and the request, and forget the failed login.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        \FailedLoginAttempt::model()->deleteAttempts(\FailedLoginAttempt::TYPE_LOGIN);
        \Yii::app()->session->clear();
        $_POST = $this->originalPost;
        $_GET = $this->originalGet;
        \Yii::app()->setController($this->originalController);
        parent::tearDown();
    }

    /**
     * Run the login action.
     *
     * @return string The route of the first redirect, empty if a page was shown
     */
    private function runLogin(): string
    {
        $controller = new class ('admin') extends \AdminController {
            /**
             * Stop with the target instead of ending the request.
             *
             * @param mixed $url The target
             * @param bool $terminate Not used
             * @param int $statusCode Not used
             * @return void
             */
            public function redirect($url, $terminate = true, $statusCode = 302)
            {
                throw new \RuntimeException(is_array($url) ? $url[0] : $url);
            }
        };
        \Yii::app()->setController($controller);
        $controller->init();
        ob_start();
        try {
            $controller->run('authentication');
        } catch (\RuntimeException $redirect) {
            return $redirect->getMessage();
        } finally {
            $this->page = ob_get_clean();
        }
        return '';
    }

    /**
     * Get the message the login page shows next.
     *
     * @return string|null The message, null without an error
     */
    private function getErrorMessage(): ?string
    {
        return \Yii::app()->session['LSWebUser']['flash']['error'] ?? null;
    }

    /**
     * The submitted login form is processed: a wrong password is reported. A
     * successful login would change the configuration of the installation.
     *
     * @return void
     */
    public function testLoginFormIsProcessed(): void
    {
        $_POST = [
            'authMethod' => 'Authdb',
            'user' => 'admin',
            'password' => 'wrong',
            'loginlang' => 'default',
            'login_submit' => 'login',
        ];

        $this->assertSame('/admin/authentication/sa/login', $this->runLogin());
        $this->assertNotEmpty($this->getErrorMessage());
        $this->assertEmpty(\Yii::app()->session['loginID']);
    }

    /**
     * An open editor may send requests while the form is submitted. If the session was closed in between, they would
     * write their user into it again, and the form would be skipped.
     *
     * @return void
     */
    public function testLoginFormIsProcessedWhileTheEditorSendsRequests(): void
    {
        $originalSession = \Yii::app()->getComponent('session');
        $session = new class extends \CHttpSession {
            /** @var bool Whether another request could use the session */
            private $wasClosed = false;

            /**
             * Close the session, so other requests can use it.
             *
             * @return void
             */
            public function close()
            {
                parent::close();
                $this->wasClosed = true;
            }

            /**
             * Open the session as a request of the editor left it.
             *
             * @return void
             */
            public function open()
            {
                parent::open();
                if ($this->wasClosed) {
                    $_SESSION['loginID'] = 1;
                    $_SESSION['LSWebUser']['__id'] = 1;
                }
            }
        };
        \Yii::app()->setComponent('session', $session);
        $_POST = [
            'authMethod' => 'Authdb',
            'user' => 'admin',
            'password' => 'wrong',
            'loginlang' => 'default',
            'login_submit' => 'login',
        ];

        try {
            $this->assertSame('/admin/authentication/sa/login', $this->runLogin());
            $this->assertNotEmpty($this->getErrorMessage(), 'The form was skipped');
        } finally {
            \Yii::app()->setComponent('session', $originalSession);
        }
    }

    /**
     * The pages for users without a login.
     *
     * @return array<string, array<string>> The sub-action and a field of its form
     */
    public function guestPages(): array
    {
        return [
            'login' => ['login', 'name="password"'],
            'forgotten password' => ['forgotpassword', 'name="email"'],
        ];
    }

    /**
     * Such a session still is no login, but the pages for users without a login open.
     *
     * @dataProvider guestPages
     * @param string $subAction The page
     * @param string $field A field of its form
     * @return void
     */
    public function testGuestPagesOpen(string $subAction, string $field): void
    {
        $_GET = ['sa' => $subAction];

        $this->assertSame('', $this->runLogin());
        $this->assertStringContainsString($field, str_replace("'", '"', $this->page));
        $this->assertEmpty(\Yii::app()->session['loginID']);
    }

    /**
     * The second step of a login goes on: a request of an open editor may come between the password and the key.
     *
     * @return void
     */
    public function testSecondStepOfTheLoginIsKept(): void
    {
        $key = \Authentication::SECOND_FACTOR_SESSION_KEY;
        $pending = [
            'uid' => 1,
            'plugin' => 'Authdb',
            'authMethod' => 'Authdb',
            'attempts' => 1,
            'expires' => time() + 60,
            'loginlang' => 'default',
        ];
        \Yii::app()->session[$key] = $pending;
        $_GET = ['sa' => 'secondfactor'];

        $this->assertSame('', $this->runLogin(), 'The login started again');
        $this->assertStringContainsString('login_submit', $this->page);
        $this->assertSame($pending, \Yii::app()->session[$key]);
        $this->assertTrue(\Yii::app()->user->getIsGuest());
    }

    /**
     * Only the user of the editor request is removed from the session, whatever else is in it.
     *
     * @return void
     */
    public function testOnlyTheUserOfTheEditorRequestIsRemoved(): void
    {
        \Yii::app()->session->clear();
        \Yii::app()->session['survey_123456'] = ['step' => 3];
        \Yii::app()->user->setReturnUrl('/index.php/editorLink/index?route=survey/1');
        $before = $_SESSION;
        (new SessionUtil())->jumpStartSession(\User::model()->findByPk(1)->users_name);
        $this->assertNotEquals($before, $_SESSION);

        \Yii::app()->user->endInvalidSession();

        $this->assertEquals($before, $_SESSION);
    }

    /**
     * A logout leaves nothing behind.
     *
     * @return void
     */
    public function testLogoutClearsTheSession(): void
    {
        \Yii::app()->session['survey_123456'] = ['step' => 3];
        $_GET = ['sa' => 'logout'];

        $this->assertSame('/admin/authentication/sa/login', $this->runLogin());
        $this->assertEmpty(\Yii::app()->session['survey_123456'] ?? null);
        $this->assertEmpty(\Yii::app()->session['loginID'] ?? null);
    }

    /**
     * Plugins are told about the logout and its user: a single sign-on plugin would log the user in again otherwise.
     *
     * @return void
     */
    public function testPluginsAreToldAboutTheLogout(): void
    {
        $events = [];
        $originalPluginManager = \Yii::app()->getPluginManager();
        $pluginManager = $this->createMock(PluginManager::class);
        $pluginManager->method('dispatchEvent')->willReturnCallback(function ($event) use (&$events) {
            $events[$event->getEventName()] = \Yii::app()->user->getId();
            return $event;
        });
        $_GET = ['sa' => 'logout'];

        \Yii::app()->setComponent('pluginManager', $pluginManager);
        try {
            $this->assertSame('/admin/authentication/sa/login', $this->runLogin());
        } finally {
            \Yii::app()->setComponent('pluginManager', $originalPluginManager);
        }

        $this->assertEquals(1, $events['beforeLogout'] ?? null);
        $this->assertArrayHasKey('afterLogout', $events);
    }

    /**
     * The page the user wanted to open is kept: a request of an open editor may come between that page and the login.
     *
     * @return void
     */
    public function testRequestedPageIsKept(): void
    {
        \Yii::app()->user->setReturnUrl('/index.php/editorLink/index?route=survey/1');

        $this->runLogin();

        $this->assertEmpty(\Yii::app()->session['loginID']);
        $this->assertSame('/index.php/editorLink/index?route=survey/1', \Yii::app()->user->getReturnUrl());
    }

    /**
     * A page from before a login that has ended is forgotten: it was already opened after that login.
     *
     * @return void
     */
    public function testPageFromBeforeAnEndedLoginIsForgotten(): void
    {
        \Yii::app()->session['session_hash'] = 'hash of another login';
        \Yii::app()->user->setReturnUrl('/index.php/editorLink/index?route=survey/1');

        $this->runLogin();

        $this->assertEmpty(\Yii::app()->session['loginID']);
        $this->assertFalse(\Yii::app()->user->hasState('__returnUrl'));
    }
}
