<?php

namespace IpwSystems\OAuth2\Client\Provider;

use League\OAuth2\Client\Provider\AbstractProvider;
use League\OAuth2\Client\Provider\Exception\IdentityProviderException;
use League\OAuth2\Client\Token\AccessToken;
use League\OAuth2\Client\Tool\BearerAuthorizationTrait;
use Psr\Http\Message\ResponseInterface;

class EntraID extends AbstractProvider
{
    use BearerAuthorizationTrait;

    protected string $tenantId = '';

    /**
     * Default scopes
     */
    public array $defaultScopes = [
        'https://outlook.office.com/SMTP.Send',
        'offline_access',
    ];

    /**
     * Base url for authorization.
     */
    protected string $urlAuthorize;

    /**
     * Base url for resource owner details.
     */
    protected string $urlResourceOwnerDetails;

    /**
     * PKCE method for the authorization code flow. Pass 'pkceMethod' => null
     * in the options to disable PKCE.
     */
    protected ?string $pkceMethod = self::PKCE_METHOD_S256;

    public function __construct(
        array $options = [],
        array $collaborators = [],
        string $urlAuthorize = 'https://login.microsoftonline.com',
        string $urlResourceOwnerDetails  = 'https://graph.microsoft.com/v1.0/me'
    ) {
        $this->urlAuthorize = $urlAuthorize;
        $this->urlResourceOwnerDetails = $urlResourceOwnerDetails;
        parent::__construct($options, $collaborators);
    }

    /**
     * Get authorization url to begin OAuth flow
     */
    public function getBaseAuthorizationUrl(): string
    {
        return $this->urlAuthorize . '/' . $this->tenantId . '/oauth2/v2.0/authorize';
    }

    /**
     * Get access token url to retrieve token
     */
    public function getBaseAccessTokenUrl(array $params): string
    {
        return $this->urlAuthorize . '/' . $this->tenantId . '/oauth2/v2.0/token';
    }

    /**
     * @return array<string, string|int>
     */
    protected function getAuthorizationParameters(array $options): array
    {
        $options += [
            'response_mode' => 'query',
        ];
        return parent::getAuthorizationParameters($options);
    }

    protected function getPkceMethod(): ?string
    {
        return $this->pkceMethod;
    }

    /**
     * Get default scopes
     */
    protected function getDefaultScopes(): array
    {
        return $this->defaultScopes;
    }

    /**
     * Check a provider response for errors.
     *
     * @throws IdentityProviderException
     */
    protected function checkResponse(ResponseInterface $response, $data): void
    {
        if (isset($data['error'])) {
            throw new IdentityProviderException(
                ($data['error_description'] ?? $response->getReasonPhrase()),
                $response->getStatusCode(),
                (string) $response->getBody(),
            );
        }
    }

    /**
     * Generate a user object from a successful user details request.
     */
    protected function createResourceOwner(array $response, AccessToken $token): EntraIDResourceOwner
    {
        return new EntraIDResourceOwner($response);
    }

    /**
     * Get provider url to fetch user details
     */
    public function getResourceOwnerDetailsUrl(AccessToken $token): string
    {
        // The token is sent in the Authorization header, never in the URL.
        return $this->urlResourceOwnerDetails;
    }

    /**
     * Get the scope separator.
     */
    protected function getScopeSeparator(): string
    {
        return ' ';
    }
}
