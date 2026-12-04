<?php

namespace ls\tests;

class CsrfHttpRequestTest extends TestBaseClass
{
    public static $noCsrfValidationRoutes;

    public static function setUpBeforeClass(): void
    {
        self::$noCsrfValidationRoutes = \Yii::app()->request->noCsrfValidationRoutes;
    }

    /**
     * Testing that rest routes skip CSRF validation.
     */
    public function testRestRoutesSkipCsrfValidation()
    {
        $routes = array(
            'rest/v1/actionOnItemById/15',
            'rest/v1/action',
            '/rest/v1/actionOnItemById/25',
            '/rest/v1/action',
        );

        foreach ($routes as $route) {
            $skipValidation = \LSHttpRequest::routeMatchesNoCsrfValidationRule(
                $route,
                self::$noCsrfValidationRoutes[0]
            );

            $this->assertSame(
                1,
                $skipValidation,
                'CSRF validation should be skipped since the route ' . $route . ' is a rest route.'
            );
        }
    }

    /**
     * Testing that remotecontrol routes skip CSRF validation.
     */
    public function testRemoteControlRoutesSkipCsrfValidation()
    {
        $routes = array(
            'admin/remotecontrol/actionOnItemById/15',
            'admin/remotecontrol/action',
            '/admin/remotecontrol/actionOnItemById/25',
            '/admin/remotecontrol',
        );

        foreach ($routes as $route) {
            $skipValidation = \LSHttpRequest::routeMatchesNoCsrfValidationRule(
                $route,
                self::$noCsrfValidationRoutes[1]
            );

            $this->assertSame(
                1,
                $skipValidation,
                'CSRF validation should be skipped since the route ' . $route . ' is a remote control route.'
            );
        }
    }

    /**
     * Testing that plugins/unsecure routes skip CSRF validation.
     */
    public function testPluginsUnsecureRoutesSkipCsrfValidation()
    {
        $routes = array(
            'plugins/unsecure/action',
            'plugins/unsecure/actionOnItemById/15',
            '/plugins/unsecure/action',
            '/plugins/unsecure/actionOnItemById/25',
        );

        foreach ($routes as $route) {
            $skipValidation = \LSHttpRequest::routeMatchesNoCsrfValidationRule(
                $route,
                self::$noCsrfValidationRoutes[2]
            );

            $this->assertSame(
                1,
                $skipValidation,
                'CSRF validation should be skipped since the route ' . $route . ' is a plugins/unsecure route.'
            );
        }
    }

    /**
     * Testing that a POST request larger than post_max_size is detected,
     * and a request within the limit or a GET request is not.
     * @return void
     */
    public function testIsPostSizeExceeded()
    {
        $postMaxSize = \Yii::app()->request->getPostMaxSize();
        $this->assertGreaterThan(0, $postMaxSize, 'The test needs a post_max_size limit.');
        $server = $_SERVER;
        try {
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_SERVER['CONTENT_LENGTH'] = $postMaxSize + 1;
            $this->assertTrue(\Yii::app()->request->isPostSizeExceeded());

            $_SERVER['CONTENT_LENGTH'] = $postMaxSize;
            $this->assertFalse(\Yii::app()->request->isPostSizeExceeded());

            $_SERVER['REQUEST_METHOD'] = 'GET';
            $_SERVER['CONTENT_LENGTH'] = $postMaxSize + 1;
            $this->assertFalse(\Yii::app()->request->isPostSizeExceeded());
        } finally {
            $_SERVER = $server;
        }
    }

    /**
     * Testing that a file upload request PHP dropped for exceeding post_max_size
     * fails with a message about the size, not the generic CSRF error.
     * @return void
     */
    public function testOversizedPostShowsSizeError()
    {
        $postMaxSize = \Yii::app()->request->getPostMaxSize();
        $this->assertGreaterThan(0, $postMaxSize, 'The test needs a post_max_size limit.');
        $server = $_SERVER;
        $post = $_POST;
        try {
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_SERVER['CONTENT_LENGTH'] = $postMaxSize + 1;
            $_SERVER['CONTENT_TYPE'] = 'multipart/form-data; boundary=----test';
            $_POST = [];
            \Yii::app()->request->validateCsrfToken(null);
            $this->fail('An oversized POST request should not pass CSRF validation.');
        } catch (\CHttpException $exception) {
            $this->assertSame(400, $exception->statusCode);
            $this->assertSame(
                sprintf(gT("No file was uploaded or the request exceeded %01.2f MB.", 'unescaped'), $postMaxSize / 1048576),
                $exception->getMessage()
            );
        } finally {
            $_SERVER = $server;
            $_POST = $post;
        }
    }

    /**
     * Testing that a form without files PHP dropped for exceeding post_max_size
     * gets a message that does not mention files.
     * @return void
     */
    public function testOversizedFormWithoutFilesShowsNeutralSizeError()
    {
        $postMaxSize = \Yii::app()->request->getPostMaxSize();
        $this->assertGreaterThan(0, $postMaxSize, 'The test needs a post_max_size limit.');
        $server = $_SERVER;
        $post = $_POST;
        try {
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_SERVER['CONTENT_LENGTH'] = $postMaxSize + 1;
            $_SERVER['CONTENT_TYPE'] = 'application/x-www-form-urlencoded';
            $_POST = [];
            $this->assertSame(
                sprintf(gT('The data sent is larger than the server accepts (%01.2f MB). Please contact your system administrator.', 'unescaped'), $postMaxSize / 1048576),
                \Yii::app()->request->getIncompletePostDataMessage()
            );
        } finally {
            $_SERVER = $server;
            $_POST = $post;
        }
    }

    /**
     * Testing that a complete POST request gets no incomplete data message,
     * so it keeps the generic CSRF error.
     * @return void
     */
    public function testCompletePostHasNoIncompleteDataMessage()
    {
        $server = $_SERVER;
        $post = $_POST;
        try {
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_SERVER['CONTENT_LENGTH'] = 100;
            $_POST = ['answer' => 'value'];
            $this->assertNull(\Yii::app()->request->getIncompletePostDataMessage());
        } finally {
            $_SERVER = $server;
            $_POST = $post;
        }
    }

    /**
     * Testing that similar routes don't skip CSRF validation.
     */
    public function testSimilarRoutesDoNotSkipCsrfValidation()
    {
        $routes = array(
            'admin/menus/sa/restore',
            'admin/remote/action',
            'plugins/settings',
            '/admin/menus/sa/restore',
            '/admin/remote/action',
            '/plugins/settings',
        );

        // Asserting that a restlike route doesn't skip validation.
        $restRouteValidation = \LSHttpRequest::routeMatchesNoCsrfValidationRule(
            $routes[0],
            self::$noCsrfValidationRoutes[0]
        );

        $this->assertSame(
            0,
            $restRouteValidation,
            'CSRF validation should not be skipped since the route ' . $routes[0] . ' is not a rest route.'
        );

        // Asserting that a remotecontrol-like route doesn't skip validation.
        $remoteControlRouteValidation = \LSHttpRequest::routeMatchesNoCsrfValidationRule(
            $routes[1],
            self::$noCsrfValidationRoutes[1]
        );

        $this->assertSame(
            0,
            $remoteControlRouteValidation,
            'CSRF validation should not be skipped since the route ' . $routes[1] . ' is not a remote control route.'
        );

        // Asserting that a plugins/unsecure-like route doesn't skip validation.
        $pluginUnsecureRouteValidation = \LSHttpRequest::routeMatchesNoCsrfValidationRule(
            $routes[2],
            self::$noCsrfValidationRoutes[2]
        );

        $this->assertSame(
            0,
            $pluginUnsecureRouteValidation,
            'CSRF validation should not be skipped since the route ' . $routes[2] . ' is not a remote control route.'
        );
    }
}
