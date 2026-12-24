<?php

namespace IpwSystems\OAuth2\Client\Provider;

use League\OAuth2\Client\Provider\ResourceOwnerInterface;

class EntraIDResourceOwner implements ResourceOwnerInterface
{
    /**
     * Raw response
     */
    protected array $response;

    /**
     * Creates new resource owner.
     */
    public function __construct(array $response = [])
    {
        $this->response = $response;
    }

    /**
     * Get user id
     */
    public function getId(): ?string
    {
        return $this->response['id'] ?: null;
    }

    /**
     * Return all of the owner details available as an array.
     */
    public function toArray(): array
    {
        return $this->response;
    }
}
