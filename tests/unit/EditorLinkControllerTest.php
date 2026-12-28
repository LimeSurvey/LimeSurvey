<?php

namespace ls\tests;

use Session;
use User;

/**
 * The link to the new editor creates a login of the editor, so it needs a valid
 * login to the administration (issue #21008).
 */
class EditorLinkControllerTest extends TestBaseClass
{
    /** @var User The logged-in user */
    private $user;

    /**
     * Log a new user in.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        \Yii::import('application.controllers.EditorLinkController', true);
        $_SESSION = [];
        $this->user = new User();
        $this->user->users_name = 'editor_link_21008';
        $this->user->full_name = 'Editor link';
        $this->user->email = 'editor-link@example.org';
        $this->user->parent_id = 1;
        $this->user->lang = 'en';
        $this->user->setPassword('Test-21008-password');
        $this->assertTrue($this->user->save(false));

        App()->user->setId($this->user->uid);
        App()->session['loginID'] = (int) $this->user->uid;
        App()->session['user'] = $this->user->users_name;
        App()->session['session_token'] = $this->user->session_token;
        App()->session['session_hash'] = hash(
            'sha256',
            App()->getConfig('SessionName') . App()->user->getName() . App()->user->getId()
        );
    }

    /**
     * Delete the user and the tokens.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        foreach ($this->getTokens() as $token) {
            $token->delete();
        }
        $this->user->delete();
        App()->request->cookies->remove('LS_EDITOR_BROWSER');
        App()->request->cookies->remove('LS_AUTH_INIT');
        $_SESSION = [];
        $this->forgetCurrentUser();
        parent::tearDown();
    }

    /**
     * Forget the user, who is only read once per request.
     *
     * @return void
     */
    private function forgetCurrentUser(): void
    {
        $forget = function () {
            $this->currentUserId = null;
        };
        $forget->call(App());
    }

    /**
     * Get the editor tokens of the user.
     *
     * @return Session[] The tokens
     */
    private function getTokens(): array
    {
        return array_filter(
            Session::model()->findAll("id LIKE 'editor-%'"),
            function ($token) {
                return $token->data === $this->user->users_name;
            }
        );
    }

    /**
     * Open the link to a survey in the editor.
     *
     * @return string The target of the redirect
     */
    private function openLink(): string
    {
        $this->forgetCurrentUser();
        $controller = new class ('editorLink') extends \EditorLinkController {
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
        try {
            $controller->run('index');
        } catch (\RuntimeException $redirect) {
            return $redirect->getMessage();
        }
        return '';
    }

    /**
     * Expect the login page, no token, and that the user returns to the link after the login.
     *
     * @return void
     */
    private function assertLoginNeeded(): void
    {
        $this->assertSame('/admin/authentication/sa/login', $this->openLink());
        $this->assertEmpty($this->getTokens());
        $this->assertEmpty(App()->session['loginID']);
        $this->assertSame(App()->request->requestUri, App()->user->getReturnUrl());
    }

    /**
     * A logged-in user gets to the editor.
     *
     * @return void
     */
    public function testLoginOpensTheEditor(): void
    {
        $this->assertStringContainsString('/editor/#', $this->openLink());
        $this->assertCount(1, $this->getTokens());
    }

    /**
     * Without a login, the link leads to the login page, not to an error.
     *
     * @return void
     */
    public function testGuestGetsTheLoginPage(): void
    {
        App()->session->clear();

        $this->assertLoginNeeded();
    }

    /**
     * After the PHP session was lost, a request of an open editor writes its user into a new one. This is no login.
     *
     * @return void
     */
    public function testSessionOfAnEditorRequestIsNoLogin(): void
    {
        unset(App()->session['session_hash'], App()->session['session_token']);

        $this->assertLoginNeeded();
    }

    /**
     * After the password was changed in another browser, the old login creates no new token.
     *
     * @return void
     */
    public function testLoginBeforeAPasswordChangeIsRefused(): void
    {
        $this->user->setPassword('Changed-21008-password', true);

        $this->assertLoginNeeded();
    }

    /**
     * A user who was disabled meanwhile gets no token.
     *
     * @return void
     */
    public function testDisabledUserIsRefused(): void
    {
        $this->user->saveAttributes(['user_status' => 0]);

        $this->assertLoginNeeded();
    }

    /**
     * A participant keeps the answers of a survey in progress when opening the link without a login.
     *
     * @return void
     */
    public function testGuestKeepsASurveyInProgress(): void
    {
        App()->session->clear();
        App()->session['survey_123456'] = ['step' => 3];

        $this->assertLoginNeeded();
        $this->assertSame(['step' => 3], App()->session['survey_123456']);
    }
}
