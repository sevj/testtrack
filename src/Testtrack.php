<?php

declare(strict_types=1);

namespace Testtrack;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Testtrack\Screens\Screens;
use Testtrack\Storage\Database;
use Testtrack\Verify\RealApi;

/**
 * The simulated APIs of a project, as its testtrack.php names them.
 */
final class Testtrack
{
    /** @var array<string, Api> */
    private array $apis = [];

    /** @var array<string, RealApi> */
    private array $real = [];

    public function __construct(private readonly string $directory)
    {
    }

    public static function load(string $config, string $directory): self
    {
        if (!is_file($config)) {
            throw new \RuntimeException(\sprintf('%s does not exist: it must return a function that receives a %s.', $config, self::class));
        }

        $configure = require $config;
        if (!$configure instanceof \Closure) {
            throw new \RuntimeException(\sprintf('%s must return a function that receives a %s.', $config, self::class));
        }
        $configure($testtrack = new self($directory));

        return $testtrack;
    }

    public function api(string $name, ApiDefinition $definition): void
    {
        if ('assets' === $name || 1 !== preg_match('/^[a-z0-9-]+$/D', $name)) {
            throw new \InvalidArgumentException(\sprintf('"%s" cannot name an API: use lowercase letters, digits and hyphens, and not "assets".', $name));
        }
        $this->apis[$name] = new Api($name, $definition);
    }

    /**
     * Where the real API is, for "testtrack verify": a sandbox or a test account, since the scenarios write to it.
     *
     * @param array<string, mixed>|\Closure(HttpClientInterface): array<string, mixed> $options HttpClient options (auth_bearer, headers…); a closure when a token must be asked first
     */
    public function real(string $name, string $url, array|\Closure $options = []): void
    {
        $this->get($name);
        $this->real[$name] = new RealApi($url, $options);
    }

    public function realApi(string $name): RealApi
    {
        $real = $this->real[$this->get($name)->name] ?? null;

        return null !== $real && '' !== $real->url ? $real : throw new \InvalidArgumentException(\sprintf('Where is the real %s? Call $testtrack->real(\'%s\', $url, $options) in testtrack.php, with a URL that is not empty.', $name, $name));
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->apis);
    }

    public function get(string $name): Api
    {
        return $this->apis[$name] ?? throw new \InvalidArgumentException(\sprintf('No API "%s". Known: %s.', $name, implode(', ', $this->names())));
    }

    public function database(string $name): Database
    {
        $this->get($name);
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0o777, true) && !is_dir($this->directory)) {
            throw new \RuntimeException(\sprintf('Cannot create %s.', $this->directory));
        }

        return new Database($this->directory.'/'.$name.'.sqlite');
    }

    /**
     * The API is the first label of the host name (loopline.localhost), else the first segment of the path.
     */
    public function handle(Request $request): Reply
    {
        $path = $request->getPathInfo();
        if (Screens::PREFIX === $path || str_starts_with($path, Screens::PREFIX.'/')) {
            return new Reply(new Screens($this, $request)->handle($request));
        }

        $name = explode('.', $request->getHost())[0];
        if (!isset($this->apis[$name])) {
            [, $name, $rest] = [...explode('/', $path, 3), '', ''];
            $path = '/'.$rest;
        }

        if (!isset($this->apis[$name])) {
            return new Reply(new JsonResponse(['title' => 'No such API', 'status' => 501, 'detail' => \sprintf('Neither the host "%s" nor the path "%s" names one of: %s.', $request->getHost(), $request->getPathInfo(), implode(', ', $this->names()))], 501, ['Content-Type' => 'application/problem+json', 'Testtrack-Error' => '1']));
        }

        return new Engine($this->apis[$name], $this->database($name))->handle($request, $path);
    }
}
