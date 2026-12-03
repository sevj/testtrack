<?php

declare(strict_types=1);

namespace Testtrack\Testing;

use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Testtrack\Api;
use Testtrack\ApiDefinition;
use Testtrack\Engine;
use Testtrack\Fault\Fault;
use Testtrack\Storage\Database;
use Testtrack\Storage\Diff;
use Testtrack\Storage\Record;

/**
 * An API simulated inside the test's process, on a database in memory: no server, nothing to clean up.
 */
final readonly class SimulatedApi
{
    private Api $api;
    private Database $db;
    private Engine $engine;

    /**
     * @param bool $checkCredentials false answers calls without credentials too
     */
    public function __construct(ApiDefinition $definition, bool $checkCredentials = true)
    {
        $this->api = new Api('api', $definition);
        $this->db = new Database();
        $this->engine = new Engine($this->api, $this->db, $checkCredentials);
    }

    /**
     * What the tested code calls the API with. A slow or lost answer throws at once instead of waiting, and a call the
     * definition does not cover throws a LogicException.
     */
    public function client(string $baseUri = 'https://api.test/'): HttpClientInterface
    {
        $root = rtrim((string) parse_url($baseUri, \PHP_URL_PATH), '/');

        return new MockHttpClient(function (string $method, string $url, array $options) use ($root): MockResponse {
            /** @var array{headers?: list<string>, body?: mixed} $options */
            $reply = $this->engine->handle($request = self::request($method, $url, $options), substr($request->getPathInfo(), \strlen($root)));
            $response = $reply->response;

            if ($response->headers->has('Testtrack-Error')) {
                throw new \LogicException((string) $response->getContent());
            }
            if ($reply->cut || $reply->delay > 0) {
                return new MockResponse('', ['error' => $reply->cut ? 'Answer lost, simulated by Testtrack' : 'Timeout simulated by Testtrack']);
            }

            /** @var array<string, list<string>> $headers */
            $headers = $response->headers->all();

            return new MockResponse((string) $response->getContent(), ['http_code' => $response->getStatusCode(), 'response_headers' => $headers]);
        }, $baseUri);
    }

    public function seed(string $name): self
    {
        $this->api->load($name, $this->db);

        return $this;
    }

    /**
     * @return list<Record>
     */
    public function records(string $resource): array
    {
        return $this->db->all($resource);
    }

    public function fail(string $fault, int $times = 1, ?string $on = null, int $seconds = 5): void
    {
        $this->api->addFault($this->db, new Fault($fault, $seconds), $times, $on);
    }

    public function snapshot(string $name = 'snapshot'): void
    {
        $this->db->snapshot($name);
    }

    public function diff(string $name = 'snapshot'): Diff
    {
        return $this->db->diff($name);
    }

    public function restore(string $name = 'snapshot'): void
    {
        $this->db->restore($name);
    }

    /**
     * @return list<string> the calls received, oldest first: "POST /contacts 201"
     */
    public function calls(): array
    {
        return array_map(static fn (array $call): string => \sprintf('%s %s %s', $call['method'], $call['path'], $call['status']), array_reverse($this->db->calls(1000)));
    }

    /**
     * @param array{headers?: list<string>, body?: mixed} $options as MockHttpClient gives them
     */
    private static function request(string $method, string $url, array $options): Request
    {
        $body = $options['body'] ?? '';
        if ($body instanceof \Closure) {
            [$read, $body] = [$body, ''];
            while (\is_string($chunk = $read(16384)) && '' !== $chunk) {
                $body .= $chunk;
            }
        }
        $body = \is_string($body) ? $body : '';

        // As a server would give them: the Basic credentials are read from there.
        $server = [];
        foreach ($options['headers'] ?? [] as $header) {
            [$name, $value] = explode(':', $header, 2) + [1 => ''];
            $name = strtoupper(strtr($name, '-', '_'));
            $server[\in_array($name, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true) ? $name : 'HTTP_'.$name] = trim($value);
        }
        $request = Request::create($url, $method, server: $server, content: $body);
        if (str_starts_with((string) $request->headers->get('Content-Type'), 'application/x-www-form-urlencoded')) {
            parse_str($body, $form);
            $request->request->replace($form);
        }

        return $request;
    }
}
