<?php

declare(strict_types=1);

namespace Testtrack\Verify;

use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * What a scenario makes its calls with: the same scenario runs on the simulated API, then on the real one.
 */
final class Calls
{
    /** @var list<Exchange> */
    public private(set) array $exchanges = [];

    /** @var list<array{string, string}> */
    private array $cleanups = [];

    public function __construct(private readonly HttpClientInterface $client)
    {
    }

    /**
     * @param string               $path    relative to the API's URL, without a leading slash
     * @param array<string, mixed> $options Symfony HttpClient's; the credentials are added
     */
    public function request(string $method, string $path, array $options = []): Exchange
    {
        $response = $this->client->request($method, $path, $options);

        return $this->exchanges[] = new Exchange(
            $method.' '.$path,
            $response->getStatusCode(),
            trim(explode(';', $response->getHeaders(false)['content-type'][0] ?? '')[0]),
            $response->getContent(false),
        );
    }

    /**
     * A call made once the scenario is over, even when it failed: to delete what it created. The last one goes first.
     */
    public function after(string $method, string $path): void
    {
        $this->cleanups[] = [$method, $path];
    }

    /**
     * @return list<string> the cleanups that failed
     */
    public function cleanUp(): array
    {
        $failed = [];
        foreach (array_reverse($this->cleanups) as [$method, $path]) {
            try {
                $status = $this->client->request($method, $path)->getStatusCode();
                if ($status >= 400) {
                    $failed[] = \sprintf('%s %s answered %d', $method, $path, $status);
                }
            } catch (\Throwable $e) {
                $failed[] = \sprintf('%s %s: %s', $method, $path, $e->getMessage());
            }
        }
        $this->cleanups = [];

        return $failed;
    }
}
