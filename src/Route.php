<?php

declare(strict_types=1);

namespace Testtrack;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Testtrack\Storage\Database;

final readonly class Route
{
    /**
     * @param \Closure(Request, Database, array<string, string>): Response $handler gets the path's parameters last
     */
    public function __construct(public string $method, public string $path, public \Closure $handler, public bool $public = false)
    {
    }

    /**
     * @return array<string, string>|null the path's parameters, or null when it is another route's
     */
    public function match(string $method, string $path): ?array
    {
        if ($method !== $this->method) {
            return null;
        }

        $names = [];
        $pattern = preg_replace_callback('/\\\\\{(\w+)\\\\\}/', static function (array $m) use (&$names): string {
            $names[] = $m[1];

            return '([^/]+)';
        }, preg_quote($this->path, '#'));

        if (1 !== preg_match('#^'.$pattern.'$#D', $path, $values)) {
            return null;
        }

        return array_combine($names, array_map(rawurldecode(...), \array_slice($values, 1)));
    }

    public function name(): string
    {
        return $this->method.' '.$this->path;
    }
}
