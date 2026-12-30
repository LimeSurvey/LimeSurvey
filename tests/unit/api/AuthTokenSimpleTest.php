<?php

namespace ls\tests\unit\api;

use ls\tests\TestBaseClass;
use LimeSurvey\Api\Authentication\AuthenticationTokenSimple;
use LimeSurvey\Api\Authentication\SessionUtil;
use LimeSurvey\Api\Command\Response\Response;
use LimeSurvey\Api\Command\Response\ResponseFactory;
use LimeSurvey\Api\Command\V1\AuthTokenSimpleRelease;
use LimeSurvey\Api\Rest\Endpoint;
use LimeSurvey\Api\Rest\Renderer\RendererBasic;
use LimeSurvey\Api\Transformer\Formatter\FormatterDateTimeToJson;
use LimeSurvey\DI;
use LimeSurvey\PluginManager\PluginManager;
use Session;
use User;

/**
 * @testdox Authentication Token Simple
 */
class AuthTokenSimpleTest extends TestBaseClass
{
    /** @var string[] Ids of the sessions table rows to delete after each test */
    private $sessionIds = [];

    /** @var mixed The configured session lifetime, restored after each test */
    private $sessionLifetime;

    /**
     * Remember the configured session lifetime.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->sessionLifetime = App()->getConfig('iSessionExpirationTime');
    }

    /**
     * Restore the session lifetime, and delete the tokens and the session of the test.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        App()->setConfig('iSessionExpirationTime', $this->sessionLifetime);
        foreach ($this->sessionIds as $id) {
            Session::model()->deleteByPk($id);
        }
        $_SESSION = [];
        parent::tearDown();
    }

    public static function tearDownAfterClass(): void
    {
        $_SESSION = [];
        $_POST    = [];
    }

    /**
     * @testdox doLogin() Returns boolean token if login successful.
     */
    public function testDoLogin()
    {
        $username = getenv('ADMINUSERNAME');
        if (!$username) {
            $username = 'admin';
        }

        $password = getenv('PASSWORD');
        if (!$password) {
            $password = 'password';
        }

        $authTokenSimple = new AuthenticationTokenSimple(
            new SessionUtil,
            new FormatterDateTimeToJson
        );
        $result = $authTokenSimple->login(
            $username,
            $password
        );

        $this->assertNotEmpty($result);
        $this->assertIsString($result['token']);
        $this->assertIsString($result['expires']);
        $this->assertIsInt($result['userId']);
    }

    /**
     * @testdox checkKey() returns false on valid key.
     */
    public function testCheckKeySessionNotFound()
    {
        $authTokenSimple = new AuthenticationTokenSimple(
            new SessionUtil,
            new FormatterDateTimeToJson
        );
        $result = $authTokenSimple->isAuthenticated('invalid-key');
        $this->assertFalse($result);
    }

    /**
     * Returns the administrator of the test installation.
     *
     * @return User The user
     */
    private function getAdmin(): User
    {
        return User::model()->findByAttributes(['users_name' => getenv('ADMINUSERNAME') ?: 'admin']);
    }

    /**
     * Creates the authenticator under test.
     *
     * @return AuthenticationTokenSimple The authenticator
     */
    private function makeAuth(): AuthenticationTokenSimple
    {
        return new AuthenticationTokenSimple(new SessionUtil(), new FormatterDateTimeToJson());
    }

    /**
     * Creates a token of the administrator, deleted after the test.
     *
     * @param bool $isEditorToken Whether it is a token of the editor, otherwise one of an API client
     * @return Session The sessions table row of the token
     */
    private function createToken(bool $isEditorToken = true): Session
    {
        $admin = $this->getAdmin();
        $session = $isEditorToken
            ? $this->makeAuth()->createEditorSession($admin->uid, $admin->users_name)
            : $this->makeAuth()->createSession($admin->users_name);
        $this->sessionIds[] = $session->id;
        return $session;
    }

    /**
     * Logs the administrator in to the administration.
     *
     * @return void
     */
    private function logIn(): void
    {
        $admin = $this->getAdmin();
        App()->user->setId($admin->uid);
        App()->user->setName($admin->users_name);
        App()->session['user'] = $admin->users_name;
        App()->session['session_hash'] = hash(
            'sha256',
            App()->getConfig('SessionName') . App()->user->getName() . App()->user->getId()
        );
    }

    /**
     * Opens the logout link of the administration.
     *
     * @return void
     */
    private function logOut(): void
    {
        \Yii::import('application.controllers.AdminController', true);
        $controller = $this->getMockBuilder('AdminController')
            ->setConstructorArgs(['admin'])
            ->onlyMethods(['redirect'])
            ->getMock();
        $controller->method('redirect')->willThrowException(new \RuntimeException('redirected'));
        $originalController = App()->getController();
        App()->setController($controller);
        $_GET['sa'] = 'logout';
        try {
            $controller->run('authentication');
            $this->fail('The user was not sent to the login page');
        } catch (\RuntimeException $e) {
            $this->assertSame('redirected', $e->getMessage());
        } finally {
            App()->setController($originalController);
            unset($_GET['sa']);
        }
    }

    /**
     * @testdox An editor token expires after the configured session lifetime, an API token after 7 days.
     *
     * @return void
     */
    public function testTokenLifetime(): void
    {
        App()->setConfig('iSessionExpirationTime', 1800);

        $this->assertEqualsWithDelta(time() + 1800, (int) $this->createToken()->expire, 5);
        $this->assertEqualsWithDelta(time() + 604800, (int) $this->createToken(false)->expire, 5);
    }

    /**
     * @testdox An editor token is usable when the configured session lifetime is not positive.
     *
     * @return void
     */
    public function testEditorTokenIgnoresInvalidLifetime(): void
    {
        foreach ([0, -5] as $lifetime) {
            App()->setConfig('iSessionExpirationTime', $lifetime);
            $this->assertEqualsWithDelta(time() + 7200, (int) $this->createToken()->expire, 5);
        }
    }

    /**
     * @testdox The editor also opens with a session lifetime that is too long for the database.
     *
     * @return void
     */
    public function testLongLifetimeIsLimited(): void
    {
        App()->setConfig('iSessionExpirationTime', 2147483647);

        $stored = Session::model()->findByPk($this->createToken()->id);

        $this->assertEqualsWithDelta(time() + 31536000, (int) $stored->expire, 5);
    }

    /**
     * @testdox refresh() extends the same editor token by the configured session lifetime.
     *
     * @return void
     */
    public function testRefreshExtendsTheSameEditorToken(): void
    {
        App()->setConfig('iSessionExpirationTime', 1800);
        $session = $this->createToken();
        $session->saveAttributes(['expire' => time() + 60]);

        $result = $this->makeAuth()->refresh($session->id);

        $this->assertSame($session->id, $result['token']);
        $stored = Session::model()->findByPk($session->id);
        $this->assertEqualsWithDelta(time() + 1800, (int) $stored->expire, 5);
        $this->assertSame($this->getAdmin()->users_name, $stored->data);
        $this->assertTrue($this->makeAuth()->isAuthenticated($session->id));
    }

    /**
     * @testdox refresh() still replaces an API token by a new one that is valid for 7 days.
     *
     * @return void
     */
    public function testRefreshReplacesAnApiToken(): void
    {
        $session = $this->createToken(false);

        $result = $this->makeAuth()->refresh($session->id);
        $this->sessionIds[] = $result['token'];

        $this->assertNotSame($session->id, $result['token']);
        $new = Session::model()->findByPk($result['token']);
        $this->assertEqualsWithDelta(time() + 604800, (int) $new->expire, 5);
    }

    /**
     * @testdox Logging out ends the editor of the user in all browsers, but no API token and no editor of another user.
     *
     * @return void
     */
    public function testLogoutEndsTheEditorOfTheUser(): void
    {
        $admin = $this->getAdmin();
        $first = $this->createToken();
        // Another browser has its own PHP session
        $_SESSION = [];
        $second = $this->createToken();
        $apiToken = $this->createToken(false);
        // The ID of the other user starts with the one of the administrator
        $other = $this->makeAuth()->createEditorSession($admin->uid . '2', $admin->users_name);
        $this->sessionIds[] = $other->id;

        $this->logIn();
        $this->logOut();

        $auth = $this->makeAuth();
        $this->assertFalse($auth->isAuthenticated($first->id));
        $this->assertFalse($auth->isAuthenticated($second->id));
        $this->assertTrue($auth->isAuthenticated($apiToken->id));
        $this->assertTrue($auth->isAuthenticated($other->id));
    }

    /**
     * Opens the link to the editor.
     *
     * @return string|null The token in the cookie for the editor, null if the link leads to the login page
     */
    private function openEditorLink(): ?string
    {
        \Yii::import('application.controllers.EditorLinkController', true);
        $controller = $this->getMockBuilder('EditorLinkController')
            ->setConstructorArgs(['editorLink'])
            ->onlyMethods(['redirect'])
            ->getMock();
        $controller->method('redirect')->willReturnCallback(function ($url) {
            throw new \RuntimeException(is_array($url) ? $url[0] : $url);
        });

        try {
            $controller->run('index');
        } catch (\RuntimeException $redirect) {
            if ($redirect->getMessage() === '/admin/authentication/sa/login') {
                return null;
            }
            $this->assertStringContainsString('/editor/#/', $redirect->getMessage());
        }

        $cookie = json_decode(App()->request->cookies['LS_AUTH_INIT']->value, true);
        App()->request->cookies->remove('LS_AUTH_INIT');
        $this->sessionIds[] = $cookie['token'];
        return $cookie['token'];
    }

    /**
     * @testdox The link to the editor creates a token that a logout ends.
     *
     * @return void
     */
    public function testEditorLinkCreatesAnEditorToken(): void
    {
        $this->logIn();
        $token = $this->openEditorLink();

        $this->assertTrue($this->makeAuth()->isAuthenticated($token));
        $this->logOut();
        $this->assertFalse($this->makeAuth()->isAuthenticated($token));
    }

    /**
     * @testdox Without a login, the link leads to the login page and is opened again after the login.
     *
     * @return void
     */
    public function testEditorLinkNeedsALogin(): void
    {
        $this->assertNull($this->openEditorLink());
        $this->assertSame(App()->request->requestUri, App()->user->getReturnUrl());
    }

    /**
     * @testdox A session that only comes from requests with a token gets no new token, as it can outlive a logout.
     *
     * @return void
     */
    public function testEditorLinkRefusesTheSessionOfATokenRequest(): void
    {
        $this->assertTrue($this->makeAuth()->isAuthenticated($this->createToken()->id));

        $this->assertNull($this->openEditorLink());

        $this->assertEmpty(App()->session['loginID']);
        $this->assertSame(App()->request->requestUri, App()->user->getReturnUrl());
    }

    /**
     * @testdox Logging out ends the editor of the user even if another user left an editor open in the same browser.
     *
     * @return void
     */
    public function testLogoutEndsTheEditorDespiteAnotherOpenEditor(): void
    {
        $this->logIn();
        $session = $this->createToken();
        // A request of the other editor replaces the user of the session
        App()->session['loginID'] = 999999;

        $this->logOut();

        $this->assertNull(Session::model()->findByPk($session->id));
    }

    /**
     * @testdox Logging out ends the editor even if its requests have replaced the lost session of the administration.
     *
     * @return void
     */
    public function testLogoutEndsTheEditorAfterALostSession(): void
    {
        $session = $this->createToken();
        $this->assertTrue($this->makeAuth()->isAuthenticated($session->id));

        $this->logOut();

        $this->assertNull(Session::model()->findByPk($session->id));
    }

    /**
     * @testdox The editor has already ended when plugins handle the logout, as those may end the request.
     *
     * @return void
     */
    public function testLogoutEndsTheEditorBeforePluginsRun(): void
    {
        $session = $this->createToken();
        $tokenExists = null;
        $pluginManager = App()->getPluginManager();
        $mock = $this->createMock(PluginManager::class);
        $mock->method('dispatchEvent')->willReturnCallback(
            function ($event) use (&$tokenExists, $session) {
                if ($event->getEventName() === 'beforeLogout') {
                    $tokenExists = Session::model()->findByPk($session->id) !== null;
                }
                return $event;
            }
        );

        App()->setComponent('pluginManager', $mock);
        try {
            $this->logIn();
            $this->logOut();
        } finally {
            App()->setComponent('pluginManager', $pluginManager);
        }

        $this->assertFalse($tokenExists);
    }

    /**
     * @testdox A request with an invalid token gets an error code that differs from a missing permission.
     *
     * @return void
     */
    public function testInvalidTokenIsReportedWithItsOwnErrorCode(): void
    {
        $response = null;
        $renderer = $this->createMock(RendererBasic::class);
        $renderer->method('returnResponse')->willReturnCallback(
            function (Response $rendered) use (&$response) {
                $response = $rendered;
            }
        );
        $container = DI::makeContainer();
        $container->set(RendererBasic::class, $renderer);
        $endpoint = new Endpoint(
            ['auth' => true, 'commandClass' => AuthTokenSimpleRelease::class],
            ['authToken' => 'invalid-key'],
            new ResponseFactory(),
            $container
        );

        $endpoint->run();

        $this->assertSame('error_unauthorised', $response->getStatus()->getCode());
        $this->assertSame('INVALID_SESSION_KEY', $response->getData()['error']['code'] ?? null);
    }
}
