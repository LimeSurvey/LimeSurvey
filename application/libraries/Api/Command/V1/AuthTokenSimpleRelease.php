<?php

namespace LimeSurvey\Api\Command\V1;

use LimeSurvey\Api\Authentication\AuthenticationTokenSimple;
use LimeSurvey\Api\Command\{
    CommandInterface,
    Request\Request,
    Response\Response,
    Response\ResponseFactory
};

class AuthTokenSimpleRelease implements CommandInterface
{
    protected AuthenticationTokenSimple $auth;
    protected ResponseFactory $responseFactory;

    /**
     * Constructor
     *
     * @param AuthenticationTokenSimple $auth The authenticator that owns the tokens
     * @param ResponseFactory $responseFactory Creates the response of the command
     */
    public function __construct(
        AuthenticationTokenSimple $auth,
        ResponseFactory $responseFactory
    ) {
        $this->auth = $auth;
        $this->responseFactory = $responseFactory;
    }

    /**
     * Run session key release command.
     *
     * @param Request $request The request with the token to release
     * @return Response The success response
     */
    public function run(Request $request)
    {
        $this->auth->logout((string) $request->getData('authToken'));

        return $this->responseFactory
            ->makeSuccess('OK');
    }
}
