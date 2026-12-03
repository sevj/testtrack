<?php

declare(strict_types=1);

namespace Testtrack;

use Symfony\Component\HttpFoundation\Exception\JsonException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Testtrack\Fault\Fault;
use Testtrack\Storage\Database;

/**
 * Answers one API's calls: request in, reply out, no server needed.
 */
final readonly class Engine
{
    public function __construct(private Api $api, private Database $db, private bool $checkCredentials = true)
    {
        $db->useRules($api->resources);
    }

    /**
     * @param string $path the path inside the API, without the prefix that led to it
     */
    public function handle(Request $request, string $path): Reply
    {
        $method = $request->getMethod();
        $query = $request->getQueryString();
        $call = $this->db->startCall($method, $path.(null === $query ? '' : '?'.$query), self::mask($request->getContent()));

        [$route, $parameters] = $this->route($method, $path);
        $fault = null === $route ? null : $this->fault($route);

        $simulated = true;
        try {
            $response = $this->failure($fault) ?? $this->answer($request, $route ?? throw new NotSimulated($method.' '.$path), $parameters, $call);
        } catch (NotSimulated $e) {
            $simulated = false;
            $response = $this->problem(501, 'Not simulated', $e->getMessage().' is not simulated. Add it to '.$this->api->definition::class.'.');
        } catch (\Throwable $e) {
            $response = $this->problem(500, 'The definition failed', \sprintf('%s: %s (%s:%d)', $e::class, $e->getMessage(), $e->getFile(), $e->getLine()));
        }

        $this->db->endCall($call, $response->getStatusCode(), self::mask((string) $response->getContent()), $fault?->kind, $simulated);

        return new Reply($response, Fault::SLOW === $fault?->kind ? $fault->seconds : 0, Fault::LOST_ANSWER === $fault?->kind);
    }

    /**
     * @param array<string, string> $parameters
     */
    private function answer(Request $request, Route $route, array $parameters, int $call): Response
    {
        try {
            return $this->db->transaction(function () use ($request, $route, $parameters): Response {
                if ($this->checkCredentials && !$route->public) {
                    $this->api->authentication?->check($request, $this->db);
                }

                return ($route->handler)($request, $this->db, $parameters);
            }, $call);
        } catch (ApiError $e) {
            return $this->api->formatter()->error($e);
        } catch (JsonException $e) {
            return $this->api->formatter()->error(new ApiError(400, 'INVALID_JSON', $e->getMessage()));
        }
    }

    /**
     * @return array{?Route, array<string, string>}
     */
    private function route(string $method, string $path): array
    {
        foreach ($this->api->routes() as $route) {
            if (null !== $parameters = $route->match($method, $path)) {
                return [$route, $parameters];
            }
        }

        return [null, []];
    }

    private function fault(Route $route): ?Fault
    {
        // Without a route, a fault concerns the API's calls, not the ones that give a token.
        $taken = $this->db->takeFault(static fn (?string $on): bool => null === $on ? !$route->public : $on === $route->name());

        return null === $taken ? null : new Fault($taken['kind'], $taken['seconds']);
    }

    /**
     * The answer of a fault that stops the call before it is handled.
     */
    private function failure(?Fault $fault): ?Response
    {
        switch ($fault?->kind) {
            case null:
            case Fault::SLOW:
            case Fault::LOST_ANSWER:
                return null;
            case Fault::REVOKE_TOKENS:
                $this->db->transaction(fn () => $this->api->authentication?->revoke($this->db));

                return null;
            case Fault::HTML:
                return new Response('<!doctype html><html><head><title>502 Bad Gateway</title></head><body><h1>502 Bad Gateway</h1></body></html>', 502, ['Content-Type' => 'text/html']);
            case Fault::RATE_LIMITED:
                $response = $this->api->formatter()->error(new ApiError(429, 'RATE_LIMITED', 'Too many requests'));
                $response->headers->set('Retry-After', (string) $fault->seconds);

                return $response;
            default:
                return $this->api->formatter()->error(new ApiError((int) $fault->kind, 'SIMULATED_FAILURE', 'Failure simulated by Testtrack'));
        }
    }

    private function problem(int $status, string $title, string $detail): Response
    {
        $body = json_encode(['title' => $title, 'status' => $status, 'detail' => $this->api->name.': '.$detail], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_INVALID_UTF8_SUBSTITUTE);

        return new Response($body, $status, ['Content-Type' => 'application/problem+json', 'Testtrack-Error' => '1']);
    }

    private static function mask(string $body): string
    {
        $secrets = 'client_secret|access_token|refresh_token|password';

        return preg_replace(['/(\b(?:'.$secrets.')=)[^&]*/', '/("(?:'.$secrets.')"\s*:\s*")(?:[^"\\\\]|\\\\.)*/'], '$1***', $body) ?? '';
    }
}
