<?php

declare(strict_types=1);

namespace Testtrack\Auth;

use Symfony\Component\HttpFoundation\Request;
use Testtrack\ApiError;
use Testtrack\NotSimulated;
use Testtrack\Storage\Database;

/**
 * @internal built by Auth
 */
final readonly class StaticCredentials implements Authentication
{
    public function __construct(private string $header, private ?string $value, private string $prefix = '')
    {
    }

    public function check(Request $request, Database $db): void
    {
        $sent = (string) $request->headers->get($this->header);
        $value = str_starts_with($sent, $this->prefix) ? substr($sent, \strlen($this->prefix)) : '';

        if ('' === $value || (null !== $this->value && $value !== $this->value)) {
            throw new ApiError(401, 'UNAUTHORIZED', \sprintf('Missing or unknown credentials in %s', $this->header));
        }
    }

    public function routes(): array
    {
        return [];
    }

    public function revoke(Database $db): void
    {
        throw new NotSimulated('revoking credentials that are not issued by the API');
    }
}
