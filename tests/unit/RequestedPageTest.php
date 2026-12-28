<?php

namespace ls\tests;

/**
 * After the login, users get to the page they asked for (issue #21008).
 */
class RequestedPageTest extends TestBaseClass
{
    /** @var string A page the user opened in another tab before */
    private const OTHER_PAGE = '/index.php/editorLink/index?route=survey/1';

    /** @var array The GET data before the test */
    private $originalGet;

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
        unset($_SERVER['HTTP_X_REQUESTED_WITH']);
        App()->session->clear();
        $_GET = $this->originalGet;
        App()->setController($this->originalController);
        parent::tearDown();
    }

    /**
     * The controllers of the administration.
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
}
