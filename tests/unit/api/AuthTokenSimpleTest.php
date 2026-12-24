<?php

namespace ls\tests\unit\api;

use ls\tests\TestBaseClass;
use LimeSurvey\Api\Authentication\AuthenticationTokenSimple;
use LimeSurvey\Api\Authentication\SessionUtil;
use LimeSurvey\Api\Command\Request\Request;
use LimeSurvey\Api\Command\Response\Response;
use LimeSurvey\Api\Command\Response\ResponseFactory;
use LimeSurvey\Api\Command\V1\AuthTokenSimpleRefresh;
use LimeSurvey\Api\Command\V1\AuthTokenSimpleRelease;
use LimeSurvey\Api\Rest\Endpoint;
use LimeSurvey\Api\Rest\Renderer\RendererBasic;
use LimeSurvey\Api\Transformer\Formatter\FormatterDateTimeToJson;
use LimeSurvey\DI;
use LimeSurvey\PluginManager\PluginManager;
use Session;


/**
 * @testdox Authentication Token Simple
 */
class AuthTokenSimpleTest extends TestBaseClass
{
    /** @var string[] Ids of the sessions table rows to delete after each test */
    private $sessionIds = [];

    /** @var mixed The configured session lifetime, restored after each test */
    private $sessionLifetime;

    public static function tearDownAfterClass(): void
    {
        $_SESSION = [];
        $_POST    = [];
    }

    public function setUp(): void
    {
        parent::setUp();
        $this->sessionLifetime = App()->getConfig('iSessionExpirationTime');
    }

    public function tearDown(): void
    {
        App()->setConfig('iSessionExpirationTime', $this->sessionLifetime);
        foreach ($this->sessionIds as $id) {
            Session::model()->deleteByPk($id);
        }
        parent::tearDown();
    }

    /**
     * Creates an editor token for the admin user, deleted after the test.
     *
     * @return Session The sessions table row of the token
     */
    private function createToken()
    {
        $session = $this->makeAuth()->createEditorSession($this->getAdminName());
        $this->sessionIds[] = $session->id;
        return $session;
    }

    /**
     * Returns the login name of the administrator of the test installation.
     *
     * @return string The login name
     */
    private function getAdminName()
    {
        return getenv('ADMINUSERNAME') ?: 'admin';
    }

    /**
     * Creates the authenticator under test.
     *
     * @return AuthenticationTokenSimple The authenticator
     */
    private function makeAuth()
    {
        return new AuthenticationTokenSimple(
            new SessionUtil(),
            new FormatterDateTimeToJson()
        );
    }

    /**
     * @testdox doLogin() Returns boolean token if login successful.
     */
    public function testDoLogin()
    {
        $username = $this->getAdminName();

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
     * @testdox An editor token uses the configured session lifetime.
     */
    public function testTokenExpiresAfterConfiguredSessionLifetime()
    {
        App()->setConfig('iSessionExpirationTime', 1800);

        $session = $this->createToken();

        $this->assertEqualsWithDelta(time() + 1800, (int) $session->expire, 5);
    }

    /**
     * @testdox refresh() extends the same editor token by the configured session lifetime.
     */
    public function testRefreshExtendsTheSameToken()
    {
        App()->setConfig('iSessionExpirationTime', 1800);
        $session = $this->createToken();
        $session->saveAttributes(['expire' => time() + 60]);

        $result = $this->makeAuth()->refresh($session->id);
        $this->sessionIds[] = $result['token'];

        $this->assertSame($session->id, $result['token']);
        $stored = Session::model()->findByPk($session->id);
        $this->assertEqualsWithDelta(time() + 1800, (int) $stored->expire, 5);
        $this->assertSame($this->getAdminName(), $stored->data);
    }

    /**
     * @testdox refresh() replaces an API token by a new one that is valid for 7 days.
     */
    public function testRefreshReplacesAnApiToken()
    {
        App()->setConfig('iSessionExpirationTime', 1800);
        $session = $this->makeAuth()->createSession($this->getAdminName());
        $this->sessionIds[] = $session->id;
        $this->assertEqualsWithDelta(time() + 604800, (int) $session->expire, 5);

        $result = $this->makeAuth()->refresh($session->id);
        $this->sessionIds[] = $result['token'];

        $this->assertNotSame($session->id, $result['token']);
        $new = Session::model()->findByPk($result['token']);
        $this->assertEqualsWithDelta(time() + 604800, (int) $new->expire, 5);
        $this->assertSame($this->getAdminName(), $new->data);
        // Requests that are already on their way can still use the old token
        $old = Session::model()->findByPk($session->id);
        $this->assertEqualsWithDelta(time() + 5, (int) $old->expire, 5);
    }

    /**
     * @testdox An editor token is usable when the configured session lifetime is not positive.
     * @dataProvider invalidLifetimes
     *
     * @param int $lifetime The configured session lifetime
     */
    public function testEditorTokenIgnoresInvalidLifetime($lifetime)
    {
        App()->setConfig('iSessionExpirationTime', $lifetime);

        $session = $this->createToken();

        $this->assertEqualsWithDelta(time() + 7200, (int) $session->expire, 5);
    }

    /**
     * Session lifetimes that would create an expired token.
     *
     * @return array<string, array<int>> The lifetimes
     */
    public function invalidLifetimes()
    {
        return ['zero' => [0], 'negative' => [-5]];
    }

    /**
     * @testdox The token of a user that no longer exists is refused.
     */
    public function testTokenOfMissingUserIsRefused()
    {
        $session = $this->createToken();
        $session->data = 'no-such-user-21008';
        $session->save();

        $this->assertFalse($this->makeAuth()->isAuthenticated($session->id));
    }

    /**
     * @testdox Logging out of the administration revokes the tokens of that login only.
     */
    public function testWebLogoutRevokesOnlyTheTokensOfThatLogin()
    {
        // e.g. a RemoteControl session key, or the editor in another browser
        $other = new Session();
        $other->id = App()->securityManager->generateRandomString(32);
        $other->expire = time() + 600;
        $other->data = $this->getAdminName();
        $other->save();
        $this->sessionIds[] = $other->id;
        $first = $this->createToken();
        $second = $this->createToken();
        $refreshed = $this->makeAuth()->refresh($first->id);
        $this->sessionIds[] = $refreshed['token'];

        App()->user->logout();

        $auth = $this->makeAuth();
        $this->assertFalse($auth->isAuthenticated($first->id));
        $this->assertFalse($auth->isAuthenticated($refreshed['token']));
        $this->assertFalse($auth->isAuthenticated($second->id));
        $this->assertTrue($auth->isAuthenticated($other->id));
    }

    /**
     * @testdox Logging out keeps an API token valid, even if it was created and used in the same PHP session.
     */
    public function testWebLogoutKeepsApiTokens()
    {
        $session = $this->makeAuth()->createSession($this->getAdminName());
        $this->sessionIds[] = $session->id;
        $this->assertTrue($this->makeAuth()->isAuthenticated($session->id));

        App()->user->logout();

        $this->assertNotNull(Session::model()->findByPk($session->id));
    }

    /**
     * @testdox Logging out also revokes a token that outlived the PHP session it was created in.
     */
    public function testWebLogoutRevokesTokenUsedInANewPhpSession()
    {
        $session = $this->createToken();
        // The PHP session expired while the editor stayed open
        $_SESSION = [];
        $this->assertTrue($this->makeAuth()->isAuthenticated($session->id));

        App()->user->logout();

        $this->assertNull(Session::model()->findByPk($session->id));
    }

    /**
     * @testdox Without its PHP session, a login only loses the editor token when the user logs out.
     * @dataProvider requestsWithoutPhpSession
     *
     * @param string $controllerClass The controller that handles the request
     * @param string $action The requested action
     * @param string|null $subAction The requested sub-action
     * @param bool $keepsToken Whether the editor stays usable
     */
    public function testLostPhpSessionKeepsEditorTokenUntilLogout($controllerClass, $action, $subAction, $keepsToken)
    {
        \Yii::import('application.controllers.' . $controllerClass, true);
        $session = $this->createToken();
        // The request of the editor started a new PHP session, which has no session hash
        unset(App()->session['session_hash']);
        $_GET['sa'] = $subAction;
        $controller = $this->getMockBuilder($controllerClass)
            ->setConstructorArgs(['test'])
            ->onlyMethods(['redirect'])
            ->getMock();
        $controller->method('redirect')->willThrowException(new \RuntimeException('redirected'));

        try {
            $controller->run($action);
            $this->fail('The user was not sent to the login page');
        } catch (\RuntimeException $e) {
            $this->assertSame('redirected', $e->getMessage());
        } finally {
            unset($_GET['sa']);
        }

        $this->assertSame($keepsToken, Session::model()->findByPk($session->id) !== null);

        // The user logs in again and out, without a request of the editor in between
        App()->user->logout();
        $this->assertNull(Session::model()->findByPk($session->id));
    }

    /**
     * Requests to the administration after the PHP session was lost.
     *
     * @return array<string, array<mixed>> Controller, action, sub-action and whether the token is kept
     */
    public function requestsWithoutPhpSession()
    {
        return [
            'admin page' => ['AdminController', 'globalsettings', null, true],
            'page of a newer controller' => ['SurveyAdministrationController', 'listsurveys', null, true],
            'logout' => ['AdminController', 'authentication', 'logout', false],
        ];
    }

    /**
     * @testdox Tokens are already revoked when plugins handle the logout, as those may end the request.
     */
    public function testWebLogoutRevokesTokensBeforePluginsRun()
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
            App()->user->logout();
        } finally {
            App()->setComponent('pluginManager', $pluginManager);
        }

        $this->assertFalse($tokenExists);
    }

    /**
     * @testdox The release command deletes the token it is called with.
     */
    public function testReleaseCommandDeletesTheToken()
    {
        $session = $this->createToken();

        DI::getContainer()->get(AuthTokenSimpleRelease::class)
            ->run(new Request(['authToken' => $session->id]));

        $this->assertNull(Session::model()->findByPk($session->id));
    }

    /**
     * @testdox Refreshing a token that a logout just deleted is reported like any other invalid token.
     */
    public function testRefreshOfADeletedTokenReportsAnInvalidToken()
    {
        $response = DI::getContainer()->get(AuthTokenSimpleRefresh::class)
            ->run(new Request(['authToken' => 'deleted-key']));

        $this->assertSame('error_unauthorised', $response->getStatus()->getCode());
        $this->assertSame('INVALID_SESSION_KEY', $response->getData()['error']['code'] ?? null);
    }

    /**
     * @testdox A request with an invalid token gets an error code that differs from a missing permission.
     */
    public function testInvalidTokenIsReportedWithItsOwnErrorCode()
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
