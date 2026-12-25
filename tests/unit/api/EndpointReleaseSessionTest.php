<?php

namespace ls\tests\unit\api;

use LimeSurvey\Api\Authentication\AuthenticationTokenSimple;
use LimeSurvey\Api\Command\CommandInterface;
use LimeSurvey\Api\Command\Request\Request;
use LimeSurvey\Api\Command\Response\Response;
use LimeSurvey\Api\Command\Response\ResponseFactory;
use LimeSurvey\Api\Command\Response\Status\StatusErrorUnauthorised;
use LimeSurvey\Api\Rest\Endpoint;
use LimeSurvey\Api\Rest\Renderer\RendererBasic;
use ls\tests\TestBaseClass;
use Psr\Container\ContainerInterface;

/**
 * @testdox REST endpoint releases the PHP session after token authentication (issue #20992)
 */
class EndpointReleaseSessionTest extends TestBaseClass
{
    /**
     * Creates an endpoint whose authenticator, command and renderer are test doubles.
     * The endpoint records when it would release the PHP session, instead of releasing it.
     *
     * @param bool $needsAuth Whether the endpoint needs a token
     * @param bool $tokenIsValid What the authenticator answers
     * @param Response[] $rendered Receives the responses the renderer returns
     * @return Endpoint Endpoint with a public "steps" list and a releaseSessionOfParent() method
     */
    private function makeEndpoint(bool $needsAuth, bool $tokenIsValid, array &$rendered): Endpoint
    {
        $authenticator = $this->createMock(AuthenticationTokenSimple::class);
        $authenticator->method('isAuthenticated')->willReturn($tokenIsValid);

        $command = $this->createMock(CommandInterface::class);
        $renderer = $this->createMock(RendererBasic::class);
        $renderer->method('returnResponse')->willReturnCallback(
            function (Response $response) use (&$rendered) {
                $rendered[] = $response;
            }
        );

        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->willReturnCallback(
            function (string $id) use ($authenticator, $command, $renderer) {
                return [
                    AuthenticationTokenSimple::class => $authenticator,
                    'TestCommand' => $command,
                    RendererBasic::class => $renderer,
                ][$id];
            }
        );

        $endpoint = new class (
            ['commandClass' => 'TestCommand', 'auth' => $needsAuth],
            ['authToken' => 'test-token'],
            new ResponseFactory(),
            $container
        ) extends Endpoint {
            /** @var string[] Steps of the request, in the order they happened */
            public $steps = [];

            /**
             * Records that the session would be released.
             *
             * @return void
             */
            protected function releaseSession()
            {
                $this->steps[] = 'releaseSession';
            }

            /**
             * Calls the real method of the parent class.
             *
             * @return void
             */
            public function releaseSessionOfParent()
            {
                parent::releaseSession();
            }
        };
        $command->method('run')->willReturnCallback(
            function (Request $request) use ($endpoint) {
                $endpoint->steps[] = 'command';
                return (new ResponseFactory())->makeSuccess([]);
            }
        );
        return $endpoint;
    }

    /**
     * @testdox An accepted token releases the session before the command runs.
     * @return void
     */
    public function testSessionIsReleasedBeforeTheCommandRuns()
    {
        $rendered = [];
        $endpoint = $this->makeEndpoint(true, true, $rendered);

        $endpoint->run();

        $this->assertSame(['releaseSession', 'command'], $endpoint->steps);
        $this->assertCount(1, $rendered);
    }

    /**
     * @testdox A refused token keeps the session and does not run the command.
     * @return void
     */
    public function testRefusedTokenDoesNotReleaseTheSession()
    {
        $rendered = [];
        $endpoint = $this->makeEndpoint(true, false, $rendered);

        $endpoint->run();

        $this->assertSame([], $endpoint->steps);
        $this->assertCount(1, $rendered);
        $this->assertInstanceOf(StatusErrorUnauthorised::class, $rendered[0]->getStatus());
    }

    /**
     * @testdox An endpoint without authentication keeps the session.
     * @return void
     */
    public function testEndpointWithoutAuthenticationDoesNotReleaseTheSession()
    {
        $rendered = [];
        $endpoint = $this->makeEndpoint(false, false, $rendered);

        $endpoint->run();

        $this->assertSame(['command'], $endpoint->steps);
    }

    /**
     * @testdox Releasing writes and closes a started session, its data stays readable.
     * @return void
     */
    public function testReleaseSessionClosesAStartedSession()
    {
        $useCookies = null;
        if (session_status() !== PHP_SESSION_ACTIVE) {
            // No cookie and no cache headers: The test output has already started
            $useCookies = ini_get('session.use_cookies');
            ini_set('session.use_cookies', '0');
            $cacheLimiter = session_cache_limiter('');
            session_start();
        }
        $_SESSION['loginID'] = 1;

        $rendered = [];
        $this->makeEndpoint(true, true, $rendered)->releaseSessionOfParent();
        $status = session_status();

        if ($useCookies !== null && $status !== PHP_SESSION_ACTIVE) {
            ini_set('session.use_cookies', $useCookies);
            session_cache_limiter($cacheLimiter);
        }
        $this->assertSame(PHP_SESSION_NONE, $status);
        $this->assertSame(1, $_SESSION['loginID'] ?? null);
    }
}
