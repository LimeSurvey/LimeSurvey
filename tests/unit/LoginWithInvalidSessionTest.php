<?php

namespace ls\tests;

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

    /**
     * Let the session look like after a request of the editor.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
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
     * @return string The route of the first redirect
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
        try {
            $controller->run('authentication');
        } catch (\RuntimeException $redirect) {
            return $redirect->getMessage();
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
     * Without the login form such a session still is no login.
     *
     * @return void
     */
    public function testSessionIsNoLogin(): void
    {
        $this->assertSame('/admin/authentication/sa/login', $this->runLogin());
        $this->assertNull($this->getErrorMessage());
        $this->assertEmpty(\Yii::app()->session['loginID']);
    }
}
