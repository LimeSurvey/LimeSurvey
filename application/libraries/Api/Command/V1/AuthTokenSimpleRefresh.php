<?php

namespace LimeSurvey\Api\Command\V1;

use LimeSurvey\Api\Authentication\AuthenticationTokenSimple;
use LimeSurvey\Api\Command\V1\Exception\ExceptionInvalidUser;
use LimeSurvey\Api\Command\{
    CommandInterface,
    Request\Request,
    Response\Response,
    Response\ResponseFactory
};

class AuthTokenSimpleRefresh implements CommandInterface
{
    protected AuthenticationTokenSimple $auth;
    protected ResponseFactory $responseFactory;

    /**
     * Constructor
     *
     * @param AuthenticationTokenSimple $auth
     * @param ResponseFactory $responseFactory
     */
    public function __construct(
        AuthenticationTokenSimple $auth,
        ResponseFactory $responseFactory
    ) {
        $this->auth = $auth;
        $this->responseFactory = $responseFactory;
    }

    /**
     * Run refresh token command
     *
     * @param Request $request The request with the token, and whether an editor only checks it in the background
     * @return Response The data of the refreshed token, or an error if the token is invalid
     */
    public function run(Request $request)
    {
        $authToken = (string) $request->getData('authToken');
        $isBackground = !empty($request->getData('background'));

        try {
            return $this->responseFactory->makeSuccess(
                $this->auth->refresh(
                    $authToken,
                    $isBackground
                )
            );
        } catch (ExceptionInvalidUser $e) {
            return $this->responseFactory->makeErrorInvalidToken();
        }
    }
}
