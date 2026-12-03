<?php

declare(strict_types=1);

namespace Testtrack\Auth;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Testtrack\ApiError;
use Testtrack\Route;
use Testtrack\Storage\Database;

/**
 * OAuth2 client credentials (RFC 6749, section 4.4): the client sent in the body or with HTTP Basic.
 *
 * @internal built by Auth
 */
final readonly class ClientCredentials implements Authentication
{
    private const string STATE = 'auth.tokens';

    public function __construct(
        private string $tokenPath,
        private string $clientId,
        private string $clientSecret,
        private int $ttl,
        private bool $onlyLatest,
    ) {
    }

    public function check(Request $request, Database $db): void
    {
        $sent = (string) $request->headers->get('Authorization');
        $token = 0 === stripos($sent, 'Bearer ') ? substr($sent, 7) : '';

        if (($this->tokens($db)[$token] ?? 0) <= time()) {
            throw new ApiError(401, 'INVALID_TOKEN', 'The access token is missing, expired or revoked');
        }
    }

    public function routes(): array
    {
        return [new Route('POST', $this->tokenPath, $this->issue(...), public: true)];
    }

    public function revoke(Database $db): void
    {
        $db->setState(self::STATE, []);
    }

    private function issue(Request $request, Database $db): Response
    {
        $id = $request->request->get('client_id') ?? $request->getUser();
        $secret = $request->request->get('client_secret') ?? $request->getPassword();
        if ($id !== $this->clientId || $secret !== $this->clientSecret) {
            return new JsonResponse(['error' => 'invalid_client', 'error_description' => 'Client authentication failed'], 401);
        }
        if ('client_credentials' !== $request->request->get('grant_type')) {
            return new JsonResponse(['error' => 'unsupported_grant_type'], 400);
        }

        $token = bin2hex(random_bytes(16));
        $valid = $this->onlyLatest ? [] : array_filter($this->tokens($db), static fn (int $expiresAt): bool => $expiresAt > time());
        $db->setState(self::STATE, [...$valid, $token => time() + $this->ttl]);

        return new JsonResponse(['access_token' => $token, 'token_type' => 'Bearer', 'expires_in' => $this->ttl]);
    }

    /**
     * @return array<string, int> token => when it expires
     */
    private function tokens(Database $db): array
    {
        /** @var array<string, int> $tokens */
        $tokens = $db->state(self::STATE) ?? [];

        return $tokens;
    }
}
