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
use User;


/**
 * @testdox Authentication Token Simple
 */
class AuthTokenSimpleTest extends TestBaseClass
{
    /** @var string The cookie that identifies the browser */
    private const BROWSER_COOKIE = 'LS_EDITOR_BROWSER';

    /** @var string[] Ids of the sessions table rows to delete after each test */
    private $sessionIds = [];

    /** @var mixed The configured session lifetime, restored after each test */
    private $sessionLifetime;

    /**
     * Clean up after the last test.
     *
     * @return void
     */
    public static function tearDownAfterClass(): void
    {
        $_SESSION = [];
        $_POST    = [];
    }

    /**
     * Remember the configured session lifetime.
     *
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->sessionLifetime = App()->getConfig('iSessionExpirationTime');
    }

    /**
     * Restore the session lifetime, and delete the tokens and the session of the test.
     *
     * @return void
     */
    public function tearDown(): void
    {
        App()->setConfig('iSessionExpirationTime', $this->sessionLifetime);
        foreach ($this->sessionIds as $id) {
            Session::model()->deleteByPk($id);
        }
        $this->switchBrowser();
        parent::tearDown();
    }

    /**
     * Continues the test in another browser, which has neither the cookies nor the PHP session.
     *
     * @return void
     */
    private function switchBrowser()
    {
        App()->request->cookies->remove(self::BROWSER_COOKIE);
        $_SESSION = [];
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
     *
     * @return void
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
     * @testdox The token of a login with the email address instead of the username is accepted.
     *
     * @return void
     */
    public function testTokenOfLoginWithEmailAddressIsAccepted()
    {
        $user = User::model()->findByAttributes(['users_name' => $this->getAdminName()]);
        $originalEmail = $user->email;
        $user->saveAttributes(['email' => 'login-21008@example.org']);

        try {
            $result = $this->makeAuth()->login(
                'login-21008@example.org',
                getenv('PASSWORD') ?: 'password'
            );
            $this->sessionIds[] = $result['token'];

            $this->assertTrue($this->makeAuth()->isAuthenticated($result['token']));
            $this->assertSame((int) $user->uid, $result['userId']);
            $this->assertSame(
                $this->getAdminName(),
                Session::model()->findByPk($result['token'])->data
            );
        } finally {
            $user->saveAttributes(['email' => $originalEmail]);
        }
    }

    /**
     * @testdox checkKey() returns false on valid key.
     *
     * @return void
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
     *
     * @return void
     */
    public function testTokenExpiresAfterConfiguredSessionLifetime()
    {
        App()->setConfig('iSessionExpirationTime', 1800);

        $session = $this->createToken();

        $this->assertEqualsWithDelta(time() + 1800, (int) $session->expire, 5);
    }

    /**
     * @testdox refresh() extends the same editor token by the configured session lifetime.
     *
     * @return void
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
     *
     * @return void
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
     * @return void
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
     *
     * @return void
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
     *
     * @return void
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
     *
     * @return void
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
     *
     * @return void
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
     * @testdox Logging out revokes a token whose PHP session was lost, without a request of the editor in between.
     *
     * @return void
     */
    public function testWebLogoutRevokesTokenOfALostPhpSession()
    {
        $first = $this->createToken();
        $second = $this->createToken();
        // The browser was closed, then the user logs in to the administration again
        $_SESSION = [];
        (new SessionUtil())->jumpStartSession($this->getAdminName());

        App()->user->logout();

        $this->assertNull(Session::model()->findByPk($first->id));
        $this->assertNull(Session::model()->findByPk($second->id));
    }

    /**
     * @testdox An editor left open by another user is refused and does not touch the current login.
     *
     * @return void
     */
    public function testEditorTokenOfAnotherUserKeepsTheCurrentLogin()
    {
        $left = $this->createToken();
        $_SESSION = [];
        $this->startLoginOf('next-user-21008', 21008);

        $this->assertFalse($this->makeAuth()->isAuthenticated($left->id));

        $this->assertSame('next-user-21008', App()->session['user']);
        $this->assertSame(21008, App()->session['loginID']);
    }

    /**
     * @testdox An editor and an API token are accepted while their user is logged in, an API token also for others.
     *
     * @return void
     */
    public function testTokensAreAcceptedDuringALogin()
    {
        $admin = User::model()->findByAttributes(['users_name' => $this->getAdminName()]);
        $editor = $this->createToken();
        $api = $this->makeAuth()->createSession($this->getAdminName());
        $this->sessionIds[] = $api->id;

        $this->startLoginOf($admin->users_name, $admin->uid);
        $this->assertTrue($this->makeAuth()->isAuthenticated($editor->id));

        $this->startLoginOf('next-user-21008', 21008);
        $this->assertTrue($this->makeAuth()->isAuthenticated($api->id));
    }

    /**
     * Sets the values of the PHP session that a login to the administration sets.
     *
     * @param string $username The login name
     * @param int $userId The ID of the user
     * @return void
     */
    private function startLoginOf($username, $userId)
    {
        App()->session['user'] = $username;
        App()->session['loginID'] = (int) $userId;
        App()->session['session_hash'] = hash('sha256', App()->getConfig('SessionName') . $username . $userId);
    }

    /**
     * @testdox Logging out keeps the editor in another browser of the same user.
     *
     * @return void
     */
    public function testWebLogoutKeepsEditorTokenOfAnotherBrowser()
    {
        $other = $this->createToken();
        $this->switchBrowser();
        $session = $this->createToken();

        App()->user->logout();

        $this->assertNull(Session::model()->findByPk($session->id));
        $this->assertNotNull(Session::model()->findByPk($other->id));
    }

    /**
     * @testdox A manipulated browser cookie revokes no tokens of other browsers.
     * @dataProvider manipulatedBrowserCookies
     *
     * @param mixed $value The value of the cookie
     * @return void
     */
    public function testManipulatedBrowserCookieRevokesNothing($value)
    {
        $other = $this->createToken();
        $this->switchBrowser();
        App()->request->cookies[self::BROWSER_COOKIE] = new \CHttpCookie(self::BROWSER_COOKIE, 'x');
        App()->request->cookies[self::BROWSER_COOKIE]->value = $value;

        App()->user->logout();

        $this->assertNotNull(Session::model()->findByPk($other->id));
    }

    /**
     * Values that must not match the tokens of other browsers.
     *
     * @return array<string, array<mixed>> The cookie values
     */
    public function manipulatedBrowserCookies()
    {
        return [
            'empty' => [''],
            'wildcard' => ['%'],
            'wildcards of the right length' => ['__________'],
            'trailing line break' => ["aaaaaaaaaa\n"],
            'array' => [['a']],
        ];
    }

    /**
     * @testdox The browser cookie is hidden from scripts and valid as long as the token, also after a refresh.
     *
     * @return void
     */
    public function testBrowserCookieLivesAsLongAsTheToken()
    {
        App()->setConfig('iSessionExpirationTime', 1800);
        $session = $this->createToken();
        $cookie = App()->request->cookies[self::BROWSER_COOKIE];
        $this->assertTrue($cookie->httpOnly);
        $this->assertEquals($session->expire, $cookie->expire);
        $this->assertSame(32, strlen($session->id));

        App()->setConfig('iSessionExpirationTime', 3600);
        $this->makeAuth()->refresh($session->id);

        $refreshed = App()->request->cookies[self::BROWSER_COOKIE];
        $this->assertSame($cookie->value, $refreshed->value);
        $this->assertEqualsWithDelta(time() + 3600, $refreshed->expire, 5);
    }

    /**
     * @testdox The path of the browser cookie matches the address of the installation as browsers send it.
     * @dataProvider installationFolders
     *
     * @param string $baseUrl The folder of the installation
     * @param string $path The expected path of the cookie
     */
    public function testBrowserCookiePathMatchesTheInstallation($baseUrl, $path)
    {
        $originalBaseUrl = App()->request->getBaseUrl();
        App()->request->setBaseUrl($baseUrl);
        try {
            $this->createToken();
            $this->assertSame($path, App()->request->cookies[self::BROWSER_COOKIE]->path);
        } finally {
            App()->request->setBaseUrl($originalBaseUrl);
        }
    }

    /**
     * Folders with characters that a cookie path can't contain, or that browsers encode in an address.
     *
     * @return array<string, array<string>> The folder and the expected path
     */
    public function installationFolders()
    {
        return [
            'domain root' => ['', '/'],
            'plain' => ['/tools/limesurvey', '/tools/limesurvey/'],
            'space' => ['/lime survey', '/lime%20survey/'],
            'umlaut' => ['/umfräge', '/umfr%C3%A4ge/'],
            'not encoded by browsers' => ['/lime+survey(7)', '/lime+survey(7)/'],
            'percent sign' => ['/100% surveys', '/100%25%20surveys/'],
            'already encoded' => ['/lime%20survey', '/lime%20survey/'],
            'comma' => ['/tools/a,b/limesurvey', '/tools/'],
            'semicolon' => ['/a;b', '/'],
        ];
    }

    /**
     * @testdox Editors opened at the same time belong to the same browser, although it had no cookie yet.
     *
     * @return void
     */
    public function testEditorsOpenedAtTheSameTimeShareTheBrowser()
    {
        $first = $this->createToken();
        // The second request was sent before the cookie of the first response arrived
        App()->request->cookies->remove(self::BROWSER_COOKIE);
        $second = $this->createToken();
        $_SESSION = [];

        App()->user->logout();

        $this->assertNull(Session::model()->findByPk($first->id));
        $this->assertNull(Session::model()->findByPk($second->id));
    }

    /**
     * @testdox The browser cookie outlives all tokens of the browser, also after the session lifetime was shortened.
     *
     * @return void
     */
    public function testBrowserCookieOutlivesOlderTokens()
    {
        App()->setConfig('iSessionExpirationTime', 3600);
        $older = $this->createToken();
        App()->setConfig('iSessionExpirationTime', 600);
        $newer = $this->createToken();
        $this->assertEquals($older->expire, App()->request->cookies[self::BROWSER_COOKIE]->expire);

        $this->makeAuth()->refresh($newer->id);
        $this->assertEquals($older->expire, App()->request->cookies[self::BROWSER_COOKIE]->expire);
    }

    /**
     * @testdox A refresh restores a missing browser cookie, so a later logout finds the token.
     *
     * @return void
     */
    public function testRefreshRestoresTheBrowserCookie()
    {
        $session = $this->createToken();
        $this->switchBrowser();
        $this->makeAuth()->refresh($session->id);
        $_SESSION = [];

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
     * @return void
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
        $originalController = App()->getController();
        App()->setController($controller);

        try {
            $controller->run($action);
            $this->fail('The user was not sent to the login page');
        } catch (\RuntimeException $e) {
            $this->assertSame('redirected', $e->getMessage());
        } finally {
            App()->setController($originalController);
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
     *
     * @return void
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
     * Logs in to the administration and opens the editor.
     *
     * @param int $lifetime The configured session lifetime in seconds
     * @return Session The sessions table row of the editor token
     */
    private function logInAndOpenEditor($lifetime = 7200)
    {
        App()->setConfig('iSessionExpirationTime', $lifetime);
        $user = User::model()->findByAttributes(['users_name' => $this->getAdminName()]);
        App()->session['session_hash'] = hash('sha256', App()->getConfig('SessionName') . $user->users_name . $user->uid);
        return $this->createToken();
    }

    /**
     * Lets time pass without a use of the editor or the administration.
     *
     * @param Session $token The sessions table row of an editor token
     * @param int $remaining The seconds the token is still valid, negative when it has expired
     * @return void
     */
    private function setRemainingTime($token, $remaining)
    {
        $token->saveAttributes(['expire' => time() + $remaining]);
    }

    /**
     * Returns the time an editor token expires.
     *
     * @param Session $token The sessions table row of the token
     * @return int|null Unix timestamp, null when the token does not exist
     */
    private function getStoredExpiry($token)
    {
        $stored = Session::model()->findByPk($token->id);
        return $stored ? (int) $stored->expire : null;
    }

    /**
     * Starts a request to a page and stops before the page itself.
     *
     * @param string $route The route of the page
     * @return void
     */
    private function requestPage($route)
    {
        $application = App();
        $check = new \ReflectionMethod($application, 'checkEditorUse');
        $check->invoke($application, $route);
    }

    /**
     * @testdox A background check tells when the token expires, but does not extend it.
     *
     * @return void
     */
    public function testBackgroundCheckDoesNotExtendTheToken()
    {
        $token = $this->logInAndOpenEditor();
        $this->setRemainingTime($token, 100);

        $response = DI::getContainer()->get(AuthTokenSimpleRefresh::class)
            ->run(new Request(['authToken' => $token->id, 'background' => '1']));

        $data = $response->getData();
        $this->assertSame($token->id, $data['token']);
        $this->assertEqualsWithDelta(100, strtotime($data['expires']) - strtotime($data['created']), 5);
        $this->assertEqualsWithDelta(time() + 100, $this->getStoredExpiry($token), 5);
    }

    /**
     * @testdox The use of one editor tab keeps the other tabs of the browser, which can have their own tokens.
     *
     * @return void
     */
    public function testUseExtendsAllTokensOfTheBrowser()
    {
        $token = $this->logInAndOpenEditor();
        $otherTab = $this->createToken();
        $this->setRemainingTime($otherTab, 100);

        $this->makeAuth()->refresh($token->id);

        $this->assertEqualsWithDelta(time() + 7200, $this->getStoredExpiry($otherTab), 5);
    }

    /**
     * @testdox The use in one browser does not keep the editor of another browser.
     *
     * @return void
     */
    public function testUseKeepsNoTokenOfAnotherBrowser()
    {
        $otherBrowser = $this->createToken();
        $this->setRemainingTime($otherBrowser, 100);
        $this->switchBrowser();
        $token = $this->logInAndOpenEditor();

        $this->makeAuth()->refresh($token->id);
        $this->setRemainingTime($token, 1000);
        $this->requestPage('surveyAdministration/listsurveys');

        $this->assertEqualsWithDelta(time() + 100, $this->getStoredExpiry($otherBrowser), 5);
    }

    /**
     * @testdox The use by one user does not keep the token of another user in the same browser.
     *
     * @return void
     */
    public function testUseKeepsNoTokenOfAnotherUser()
    {
        $token = $this->logInAndOpenEditor();
        $otherUser = $this->makeAuth()->createEditorSession('other-user-21008');
        $this->sessionIds[] = $otherUser->id;
        $this->setRemainingTime($otherUser, 100);

        $this->makeAuth()->refresh($token->id);
        $this->setRemainingTime($token, 1000);
        $this->requestPage('surveyAdministration/listsurveys');

        $this->assertEqualsWithDelta(time() + 100, $this->getStoredExpiry($otherUser), 5);
        $this->assertEqualsWithDelta(time() + 7200, $this->getStoredExpiry($token), 5);
    }

    /**
     * @testdox A use never brings back an expired token.
     *
     * @return void
     */
    public function testUseDoesNotExtendExpiredTokens()
    {
        $token = $this->logInAndOpenEditor();
        $expired = $this->createToken();
        $this->setRemainingTime($expired, -10);

        $this->makeAuth()->refresh($token->id);

        $this->assertLessThan(time(), $this->getStoredExpiry($expired));
    }

    /**
     * @testdox Work in the administration keeps the editor.
     * @dataProvider pages
     *
     * @param string $route The route of the page
     * @return void
     */
    public function testPagesCountAsUse($route)
    {
        $token = $this->logInAndOpenEditor();
        $this->setRemainingTime($token, 1000);

        $this->requestPage($route);

        $this->assertEqualsWithDelta(time() + 7200, $this->getStoredExpiry($token), 5);
        $this->assertNotEmpty(App()->session['session_hash']);
    }

    /**
     * Requests to a survey, by the user or by participants who use the same browser.
     *
     * @return array<string, array<mixed>> Whether the survey is active, the route, the GET data and whether it is a use
     */
    public function surveyRequests()
    {
        return [
            'preview of an inactive survey' => ['N', 'survey/index/sid/21008', [], true],
            'the same with a parameter' => ['N', 'survey/index', ['sid' => '21008'], true],
            'group preview' => ['Y', 'survey/index/action/previewgroup/sid/21008/gid/1', [], true],
            'question preview' => ['Y', 'survey/index', ['sid' => '21008', 'action' => 'previewquestion'], true],
            'participant' => ['Y', 'survey/index/sid/21008', [], false],
            'participant with a parameter' => ['Y', 'survey/index', ['sid' => '21008'], false],
            'survey that does not exist' => [null, 'survey/index/sid/21008', [], false],
            'survey address with a name' => ['Y', 'customer-survey', [], false],
            'list of surveys' => ['Y', '', [], false],
            'registration' => ['Y', 'register/index/sid/21008', [], false],
            'plugin that a survey uses' => ['Y', 'plugins/direct/plugin/Example', [], false],
            'plugin that other servers use' => ['Y', 'plugins/unsecure', ['plugin' => 'Example'], false],
        ];
    }

    /**
     * @testdox Only the preview of a survey counts as use: Participants may use the browser after the user left.
     * @dataProvider surveyRequests
     *
     * @param string|null $active Whether the survey is active (Y or N), null if it does not exist
     * @param string $route The route of the page
     * @param array<string, string> $get The GET data
     * @param bool $isUse Whether it counts as use
     * @return void
     */
    public function testOnlySurveyPreviewsCountAsUse($active, $route, $get, $isUse)
    {
        $token = $this->logInAndOpenEditor();
        $this->setRemainingTime($token, 1000);
        $originalGet = $_GET;
        $_GET = $get;
        $survey = null;
        if ($active !== null) {
            $survey = \Survey::model()->insertNewSurvey(['sid' => 21008, 'language' => 'en', 'active' => $active]);
            $survey->saveAttributes(['active' => $active]);
        }
        \Survey::model()->resetCache();

        try {
            $this->requestPage($route);
        } finally {
            $_GET = $originalGet;
            if ($survey) {
                \Survey::model()->deleteByPk($survey->sid);
            }
            \Survey::model()->resetCache();
        }

        $this->assertEqualsWithDelta(time() + ($isUse ? 7200 : 1000), $this->getStoredExpiry($token), 5);
        $this->assertNotEmpty(App()->session['session_hash']);
    }

    /**
     * @testdox The administration is logged out when nobody used it or the editor for the session lifetime.
     * @dataProvider pages
     * @dataProvider surveyPages
     *
     * @param string $route The route of the page
     * @return void
     */
    public function testUnusedLoginEnds($route)
    {
        $token = $this->logInAndOpenEditor();
        $this->setRemainingTime($token, -10);

        $this->requestPage($route);

        $this->assertEmpty(App()->session['session_hash']);
        $this->assertEmpty(App()->session['loginID']);
        $this->assertTrue(App()->user->isGuest);
    }

    /**
     * @testdox A browser that lost the browser cookie stays logged in while the login is used.
     *
     * @return void
     */
    public function testLostBrowserCookieKeepsTheLogin()
    {
        $token = $this->logInAndOpenEditor();
        $this->setRemainingTime($token, 1000);
        App()->request->cookies->remove(self::BROWSER_COOKIE);

        $this->requestPage('surveyAdministration/listsurveys');

        $this->assertNotEmpty(App()->session['session_hash']);
        $this->assertEqualsWithDelta(time() + 7200, $this->getStoredExpiry($token), 5);
    }

    /**
     * @testdox A logout still revokes the tokens of the PHP session after an unused login ended.
     *
     * @return void
     */
    public function testLogoutFindsTheTokensAfterAnUnusedLoginEnded()
    {
        $token = $this->logInAndOpenEditor();
        $this->setRemainingTime($token, -10);
        $this->requestPage('surveyAdministration/listsurveys');
        $this->assertEmpty(App()->session['session_hash']);

        App()->request->cookies->remove(self::BROWSER_COOKIE);
        App()->user->logout();

        $this->assertNull(Session::model()->findByPk($token->id));
    }

    /**
     * The addresses of the logout, and of the background request a click on its link sends first.
     *
     * @return array<string, array<mixed>> The route and the GET data
     */
    public function logoutRequests()
    {
        return [
            'logout as route' => ['admin/authentication/sa/logout', []],
            'logout as parameter' => ['admin/authentication', ['sa' => 'logout']],
            'background request' => ['admin/authentication/sa/recordUse', []],
        ];
    }

    /**
     * @testdox A logout after an unused login still knows the user: Plugins need it to end a single sign-on.
     * @dataProvider logoutRequests
     *
     * @param string $route The route of the logout
     * @param array<string, string> $get The GET data
     * @return void
     */
    public function testLogoutAfterAnUnusedLoginKnowsTheUser($route, $get)
    {
        $token = $this->logInAndOpenEditor();
        $this->setRemainingTime($token, -10);
        $userId = App()->session['loginID'];
        $originalGet = $_GET;
        $_GET = $get;

        try {
            $this->requestPage($route);
        } finally {
            $_GET = $originalGet;
        }

        $this->assertNotEmpty($userId);
        $this->assertSame($userId, App()->session['loginID']);
    }

    /**
     * @testdox The background request of an admin page counts as use, but does not renew a login that has expired.
     *
     * @return void
     */
    public function testBackgroundRequestOfAnAdminPage()
    {
        $token = $this->logInAndOpenEditor();
        $this->setRemainingTime($token, 1000);
        $this->requestPage('admin/authentication/sa/recordUse');
        $this->assertEqualsWithDelta(time() + 7200, $this->getStoredExpiry($token), 5);

        $this->setRemainingTime($token, -10);
        $this->requestPage('admin/authentication/sa/recordUse');
        $this->assertEqualsWithDelta(time() - 10, $this->getStoredExpiry($token), 5);

        $this->requestPage('surveyAdministration/listsurveys');
        $this->assertEmpty(App()->session['loginID']);
    }

    /**
     * @testdox A PHP session that only comes from the requests of an open editor ends with the editor.
     * @dataProvider pages
     *
     * @param string $route The route of the page
     * @return void
     */
    public function testSessionOfEditorRequestsEndsWithTheEditor($route)
    {
        $token = $this->createToken();
        $_SESSION = [];
        $this->makeAuth()->isAuthenticated($token->id);
        $this->requestPage($route);
        $this->assertNotEmpty(App()->session['loginID']);

        $this->setRemainingTime($token, -10);
        $this->requestPage($route);

        $this->assertEmpty(App()->session['loginID']);
        $this->assertTrue(App()->user->isGuest);
    }

    /**
     * @testdox The page to open after the login is kept when the editor expires while the login form is open.
     *
     * @return void
     */
    public function testRequestedPageIsKeptWhenTheEditorEnds()
    {
        $token = $this->createToken();
        $_SESSION = [];
        App()->user->setReturnUrl('/index.php/editorLink/index?route=survey/1');
        // A request of the open editor while the login form is shown
        $this->makeAuth()->isAuthenticated($token->id);
        $this->setRemainingTime($token, -10);

        $this->requestPage('admin/authentication');

        $this->assertEmpty(App()->session['loginID']);
        $this->assertSame('/index.php/editorLink/index?route=survey/1', App()->user->getReturnUrl());
    }

    /**
     * @testdox The page opened after the last login is not opened again after an unused login ended.
     *
     * @return void
     */
    public function testPageOfTheLastLoginIsForgottenWhenAnUnusedLoginEnds()
    {
        $token = $this->logInAndOpenEditor();
        App()->user->setReturnUrl('/index.php/editorLink/index?route=survey/1');
        $this->setRemainingTime($token, -10);

        $this->requestPage('surveyAdministration/view');

        $this->assertEmpty(App()->session['loginID']);
        $this->assertFalse(App()->user->hasState('__returnUrl'));
    }

    /**
     * @testdox A very long lifetime, e.g. from the configuration file, is limited to what the database can store.
     *
     * @return void
     */
    public function testLongLifetimeIsLimited()
    {
        $token = $this->logInAndOpenEditor(999999999);
        $this->assertEqualsWithDelta(time() + 31536000, $this->getStoredExpiry($token), 5);

        $this->setRemainingTime($token, 1000);
        $this->requestPage('admin/globalsettings');

        $this->assertEqualsWithDelta(time() + 31536000, $this->getStoredExpiry($token), 5);
    }

    /**
     * @testdox A session of API requests without the editor is kept. The survey-template endpoint loads a survey in it.
     *
     * @return void
     */
    public function testSessionOfApiRequestsIsKept()
    {
        $token = $this->makeAuth()->createSession($this->getAdminName());
        $this->sessionIds[] = $token->id;
        $_SESSION = [];
        $this->makeAuth()->isAuthenticated($token->id);

        $this->requestPage('survey/index');

        $this->assertNotEmpty(App()->session['loginID']);
    }

    /**
     * @testdox The end of an unused login keeps the answers of a survey that is open in the same browser.
     *
     * @return void
     */
    public function testUnusedLoginEndsWithoutLosingAnswers()
    {
        $token = $this->logInAndOpenEditor();
        App()->session['responses_21008'] = ['Q1' => 'answer'];
        App()->session['LEMsingleton'] = 'state';
        $captchaKey = \CCaptchaAction::SESSION_VAR_PREFIX . 'survey.captcha';
        App()->session[$captchaKey] = 'code';
        App()->session['USER_RIGHT_PREVIEW'] = 21008;
        $this->setRemainingTime($token, -10);

        $this->requestPage('survey/index');

        $this->assertSame(['Q1' => 'answer'], App()->session['responses_21008']);
        $this->assertSame('state', App()->session['LEMsingleton']);
        $this->assertSame('code', App()->session[$captchaKey]);
        $this->assertEmpty(App()->session['USER_RIGHT_PREVIEW']);
        $this->assertEmpty(App()->session['loginID']);
        $this->assertTrue(App()->user->isGuest);
    }

    /**
     * Ways to submit a new password in the personal settings.
     *
     * @return array<string, array<mixed>> Additional POST data and whether the password is changed
     */
    public function passwordChanges()
    {
        return [
            'saved' => [[], true],
            'refused because of another field' => [
                ['newemailshown' => '1', 'newemail' => 'changed-21008@example.org'],
                false,
            ],
        ];
    }

    /**
     * @testdox Users who submit a new password in the personal settings stay logged in after using the editor.
     * @dataProvider passwordChanges
     *
     * @param array $post Additional POST data
     * @param bool $isChanged Whether the password is changed
     * @return void
     */
    public function testOwnPasswordChangeKeepsTheLogin($post, $isChanged)
    {
        $user = new User();
        $user->users_name = 'password-21008';
        $user->full_name = 'Password change';
        $user->email = 'password-21008@example.org';
        $user->parent_id = 1;
        $user->lang = 'en';
        $user->setPassword('Test-21008-password');
        $this->assertTrue($user->save(false));
        $originalPost = $_POST;
        try {
            App()->user->setId($user->uid);
            App()->session['loginID'] = (int) $user->uid;
            App()->session['user'] = $user->users_name;
            App()->session['session_token'] = $user->session_token;
            App()->session['session_hash'] = 'hash';
            $this->sessionIds[] = $this->makeAuth()->createEditorSession($user->users_name)->id;
            $_POST = $post + [
                'action' => 'savepersonalsettings',
                'saveandclose' => '1',
                'newpasswordshown' => '1',
                'oldpassword' => 'Test-21008-password',
                'password' => 'Changed-21008-password',
                'repeatpassword' => 'Changed-21008-password',
                'lang' => 'en',
                'dateformat' => '1',
                'htmleditormode' => 'default',
                'questionselectormode' => 'default',
                'templateeditormode' => 'default',
                'fullname' => 'Password change',
            ];
            \Yii::import('application.controllers.AdminController', true);
            \Yii::import('application.controllers.admin.UserAction', true);
            $controller = $this->getMockBuilder('AdminController')
                ->setConstructorArgs(['admin'])
                ->onlyMethods(['redirect'])
                ->getMock();
            $controller->method('redirect')->willThrowException(new \RuntimeException('redirected'));
            try {
                (new \UserAction($controller, 'user'))->personalsettings();
            } catch (\RuntimeException $e) {
                $this->assertSame('redirected', $e->getMessage());
            }
            $this->assertSame(
                $isChanged,
                User::model()->findByPk($user->uid)->checkPassword('Changed-21008-password')
            );

            $this->requestPage('dashboard/view');

            $this->assertSame('hash', App()->session['session_hash']);
        } finally {
            $_POST = $originalPost;
            $user->delete();
        }
    }

    /**
     * Pages the user opens in the browser.
     *
     * @return array<string, array<string>> The routes
     */
    public function pages()
    {
        return [
            'administration' => ['admin/globalsettings'],
            'page of a newer controller' => ['surveyAdministration/listsurveys'],
            'opening the editor again' => ['editorLink/index'],
        ];
    }

    /**
     * Pages for participants.
     *
     * @return array<string, array<string>> The routes
     */
    public function surveyPages()
    {
        return [
            'survey' => ['survey/index/sid/21008'],
            'list of surveys' => [''],
        ];
    }

    /**
     * @testdox The background requests of the editor neither count as use nor end the administration.
     *
     * @return void
     */
    public function testApiRequestsDoNotCountAsUse()
    {
        $token = $this->logInAndOpenEditor();
        $this->setRemainingTime($token, 1000);
        $this->requestPage('rest');
        $this->makeAuth()->isAuthenticated($token->id);
        $this->assertEqualsWithDelta(time() + 1000, $this->getStoredExpiry($token), 5);

        $this->setRemainingTime($token, -10);
        $this->requestPage('rest');
        $this->assertNotEmpty(App()->session['session_hash']);
    }

    /**
     * @testdox A login to the administration without the editor has no additional limit.
     *
     * @return void
     */
    public function testLoginWithoutEditorIsKept()
    {
        $this->logInAndOpenEditor()->delete();
        App()->session->clear();
        App()->session['loginID'] = 1;
        App()->session['session_hash'] = 'hash';

        $this->requestPage('surveyAdministration/listsurveys');

        $this->assertSame('hash', App()->session['session_hash']);
    }

    /**
     * @testdox A new login works after the editor of the same PHP session expired.
     *
     * @return void
     */
    public function testNewLoginIsKeptAfterTheEditorExpired()
    {
        $token = $this->logInAndOpenEditor();
        $this->setRemainingTime($token, -10);

        // The login form is submitted in the same PHP session, without another request in between
        $user = User::model()->findByAttributes(['users_name' => $this->getAdminName()]);
        $identity = new \LSUserIdentity($user->users_name, '');
        $identity->id = $user->uid;
        $identity->user = $user;
        $postLogin = new \ReflectionMethod($identity, 'postLogin');
        $postLogin->invoke($identity);
        $this->requestPage('dashboard/view');

        $this->assertNotEmpty(App()->session['session_hash']);
    }

    /**
     * @testdox The release of an editor token with the API does not end the login to the administration.
     *
     * @return void
     */
    public function testReleasedTokenKeepsTheAdministration()
    {
        $token = $this->logInAndOpenEditor();
        $this->makeAuth()->logout($token->id);

        $this->requestPage('surveyAdministration/listsurveys');

        $this->assertNotEmpty(App()->session['session_hash']);
    }

    /**
     * @testdox The release command deletes the token it is called with.
     *
     * @return void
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
     *
     * @return void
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
     *
     * @return void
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
