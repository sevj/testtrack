<?php

declare(strict_types=1);

namespace Testtrack;

use Testtrack\Storage\Database;

/**
 * How an API numbers its records.
 */
final readonly class Ids
{
    /**
     * @param \Closure(Database, string): string $next
     */
    private function __construct(private \Closure $next)
    {
    }

    /**
     * Resources that name the same sequence share it.
     */
    public static function sequence(int $first = 1, ?string $name = null): self
    {
        return new self(static function (Database $db, string $resource) use ($first, $name): string {
            $key = 'sequence.'.($name ?? $resource);
            $next = $db->state($key) ?? $first;
            \assert(\is_int($next));
            $db->setState($key, $next + 1);

            return (string) $next;
        });
    }

    public static function random(string $prefix = '', int $length = 16): self
    {
        return new self(static fn (): string => $prefix.substr(bin2hex(random_bytes(max(1, $length))), 0, $length));
    }

    public function next(Database $db, string $resource): string
    {
        return ($this->next)($db, $resource);
    }
}
