<?php

namespace LimeSurvey\Api\Rest;

use LimeSurvey\Api\Rest\Renderer\RendererBasic;
use LimeSurvey\Api\Command\{
    CommandInterface,
    Response\ResponseFactory,
    Request\Request
};
use LimeSurvey\Api\Authentication\{
    AuthenticationInterface,
    AuthenticationTokenSimple
};
use LimeSurvey\Api\Rest\Renderer\RendererInterface;
use Psr\Container\ContainerInterface;

/**
 * RestEndpoint
 *
 */
class Endpoint
{
    /** @var array */
    protected $config = [];
    /** @var array */
    protected $commandParams = [];
    protected ResponseFactory $responseFactory;
    protected ContainerInterface $diContainer;

    /**
     * Constructor
     *
     * @param array $config
     * @param array $commandParams
     * @param ContainerInterface $diContainer
     * @return string|null
     */
    public function __construct(
        $config,
        $commandParams,
        ResponseFactory $responseFactory,
        ContainerInterface $diContainer
    ) {
        $this->config = $config;
        $this->commandParams = $commandParams;
        $this->responseFactory = $responseFactory;
        $this->diContainer = $diContainer;
    }

    /**
     * Get Command
     *
     * @return CommandInterface
     */
    protected function getCommand()
    {
        return $this->diContainer->get($this->config['commandClass']);
    }

    /**
     * Get Authenticator
     *
     * @return AuthenticationInterface
     */
    protected function getAuthenticator()
    {
        $authenticatorClass = !empty($this->config['authenticatorClass'])
            ? $this->config['authenticatorClass']
            : AuthenticationTokenSimple::class;
        return $this->diContainer->get($authenticatorClass);
    }

    /**
     * Get Response Renderer
     *
     * @return RendererInterface
     */
    protected function getResponseRenderer()
    {
        $apiVersion = isset($this->config['apiVersion'])
            ? ucfirst($this->config['apiVersion'])
            : false;
        if ($apiVersion) {
            $class = 'LimeSurvey\Api\Rest\\'
                . $apiVersion
                . '\RestRenderer' . $apiVersion;
        } else {
            // non version specific command use RendererBasic
            $class = RendererBasic::class;
        }
        return $this->diContainer->get($class);
    }

    /**
     * Runs the command of the endpoint and renders its response.
     *
     * Endpoints that need authentication answer with an "unauthorised" error
     * when the token is not valid.
     *
     * @return void
     */
    public function run()
    {
        $renderer = $this->getResponseRenderer();

        if (!empty($this->config['auth'])) {
            if (
                !$this->getAuthenticator()
                ->isAuthenticated(
                    $this->commandParams['authToken']
                )
            ) {
                $renderer->returnResponse(
                    $this->responseFactory
                        ->makeErrorUnauthorised()
                );
                return;
            }
            $this->releaseSession();
        }

        $response = $this->getCommand()->run(
            new Request($this->commandParams)
        );
        $renderer->returnResponse($response);
    }

    /**
     * Saves the PHP session and releases its lock after the token was accepted.
     *
     * The REST API shares the PHP session of the administration, and the token
     * check writes the login data into it. The command keeps this data in
     * memory, so the session can be released before the command runs. Page
     * requests of the same browser then don't wait for the REST requests of
     * the editor. On servers whose session storage does not wait for a locked
     * session, they were even seen as logged out (issue #20992).
     *
     * @return void
     */
    protected function releaseSession()
    {
        $session = \Yii::app()->getSession();
        if ($session->getIsStarted()) {
            $session->close();
        }
    }
}
