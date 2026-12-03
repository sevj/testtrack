<?php

declare(strict_types=1);

namespace Testtrack\Verify;

use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Where the real API is, and how to call it.
 */
final readonly class RealApi
{
    /**
     * @param array<string, mixed>|\Closure(HttpClientInterface): array<string, mixed> $options HttpClient options (auth_bearer, headers…); a closure when a token must be asked first
     */
    public function __construct(public string $url, private array|\Closure $options = [])
    {
    }

    public function client(): HttpClientInterface
    {
        $client = HttpClient::createForBaseUri(rtrim($this->url, '/').'/', ['timeout' => 30, 'max_redirects' => 0]);

        return $client->withOptions($this->options instanceof \Closure ? ($this->options)($client) : $this->options);
    }
}
