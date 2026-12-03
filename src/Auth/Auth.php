<?php

declare(strict_types=1);

namespace Testtrack\Auth;

final class Auth
{
    /**
     * @param string|null $token null accepts any token, as long as one is sent
     */
    public static function bearer(?string $token = null): Authentication
    {
        return new StaticCredentials('Authorization', $token, 'Bearer ');
    }

    public static function apiKey(string $header, ?string $key = null): Authentication
    {
        return new StaticCredentials($header, $key);
    }

    /**
     * @param bool $onlyLatest whether a new token revokes the previous ones
     */
    public static function clientCredentials(string $tokenPath, string $clientId, string $clientSecret, int $ttl = 3600, bool $onlyLatest = false): Authentication
    {
        return new ClientCredentials($tokenPath, $clientId, $clientSecret, $ttl, $onlyLatest);
    }
}
