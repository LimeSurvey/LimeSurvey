<?php

namespace ls\tests;

/**
 * After the login, users get to the page they asked for. An editor in another
 * tab that ends by itself does not replace it (issue #21008).
 */
class RequestedPageTest extends TestBaseClass
{
    /** @var string A page the user opened in another tab before */
    private const OTHER_PAGE = '/index.php/editorLink/index?route=survey/1';

    /** @var array The GET data before the test */
    private $originalGet;

    /** @var string|null The request method before the test */
    private $originalMethod;

    /** @var \CController|null The controller before the test */
    private $originalController;

    /**
     * Start without a login.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->originalGet = $_GET;
        $this->originalMethod = $_SERVER['REQUEST_METHOD'] ?? null;
        $this->originalController = App()->getController();
        App()->session->clear();
        $_GET = [];
    }

    /**
     * Restore the session and the request.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        unset($_SERVER['HTTP_X_REQUESTED_WITH'], $_SERVER['REQUEST_METHOD']);
        if ($this->originalMethod !== null) {
            $_SERVER['REQUEST_METHOD'] = $this->originalMethod;
        }
        App()->session->clear();
        $_GET = $this->originalGet;
        App()->setController($this->originalController);
        parent::tearDown();
    }

    /**
     * The controllers an ending editor may lead to: with a survey, and without one.
     *
     * @return array<string, array<string>> The class names
     */
    public function controllers(): array
    {
        return [
            'survey' => [\LSBaseController::class],
            'administration' => [\AdminController::class],
        ];
    }

    /**
     * Open a page without a login.
     *
     * @param string $class The class of the controller
     * @return string The page that opens after the login
     */
    private function openPage(string $class): string
    {
        $controller = $this->getMockBuilder($class)
            ->setConstructorArgs(['test'])
            ->onlyMethods(['redirect'])
            ->getMock();
        $controller->method('redirect')->willReturnCallback(function ($url) {
            throw new \RuntimeException($url[0]);
        });
        App()->setController($controller);
        $controller->init();
        try {
            $controller->run('view');
            $this->fail('The page opened without a login');
        } catch (\RuntimeException $redirect) {
            $this->assertSame('/admin/authentication/sa/login', $redirect->getMessage());
        }
        return App()->user->getReturnUrl();
    }

    /**
     * The page the user asked for last opens after the login.
     *
     * @dataProvider controllers
     * @param string $class The class of the controller
     * @return void
     */
    public function testLastRequestedPageOpens(string $class): void
    {
        App()->user->setReturnUrl(self::OTHER_PAGE);

        $this->assertSame(App()->request->requestUri, $this->openPage($class));
    }

    /**
     * An editor that ends by itself does not replace a page the user asked for.
     *
     * @dataProvider controllers
     * @param string $class The class of the controller
     * @return void
     */
    public function testEndedEditorKeepsTheRequestedPage(string $class): void
    {
        App()->user->setReturnUrl(self::OTHER_PAGE);
        $_GET['editorEnded'] = '1';

        $this->assertSame(self::OTHER_PAGE, $this->openPage($class));
    }

    /**
     * Without such a page, the user returns to the survey of the editor.
     *
     * @dataProvider controllers
     * @param string $class The class of the controller
     * @return void
     */
    public function testEndedEditorOpensAgainWithoutARequestedPage(string $class): void
    {
        $_GET['editorEnded'] = '1';

        $this->assertSame(App()->request->requestUri, $this->openPage($class));
    }

    /**
     * An open editor can write its user into the session after the first page. The page opened next still counts.
     *
     * @dataProvider controllers
     * @param string $class The class of the controller
     * @return void
     */
    public function testLastRequestedPageOpensAfterAnEditorRequest(string $class): void
    {
        App()->user->setReturnUrl(self::OTHER_PAGE);
        App()->session['loginID'] = 1;
        App()->user->setId(1);

        $this->assertSame(App()->request->requestUri, $this->openPage($class));
        $this->assertEmpty(App()->session['loginID']);
    }

    /**
     * A background request is no page to open after the login.
     *
     * @return void
     */
    public function testBackgroundRequestIsNoRequestedPage(): void
    {
        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
        App()->user->rememberRequestedPage();
        $this->assertFalse(App()->user->hasState('__returnUrl'));

        unset($_SERVER['HTTP_X_REQUESTED_WITH']);
        $_GET['ajax'] = '1';
        App()->user->rememberRequestedPage();
        $this->assertFalse(App()->user->hasState('__returnUrl'));
    }

    /**
     * A submitted form is no page to open after the login: many of these addresses only accept a form. The page the
     * user opened before still counts.
     *
     * @return void
     */
    public function testSubmittedFormIsNoRequestedPage(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        App()->user->rememberRequestedPage();
        $this->assertFalse(App()->user->hasState('__returnUrl'));

        App()->user->setReturnUrl(self::OTHER_PAGE);
        App()->user->rememberRequestedPage();
        $this->assertSame(self::OTHER_PAGE, App()->user->getReturnUrl());
    }
}
