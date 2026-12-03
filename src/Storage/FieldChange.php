<?php

declare(strict_types=1);

namespace Testtrack\Storage;

final readonly class FieldChange
{
    /**
     * @param string|null $before as text, null when the field was not there
     */
    private function __construct(public string $field, public ?string $before, public ?string $after)
    {
    }

    /**
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     *
     * @return list<self>
     */
    public static function between(?array $before, ?array $after): array
    {
        $changes = [];
        foreach (array_keys(($before ?? []) + ($after ?? [])) as $field) {
            $was = \array_key_exists($field, $before ?? []) ? self::text($before[$field]) : null;
            $is = \array_key_exists($field, $after ?? []) ? self::text($after[$field]) : null;
            if ($was !== $is || ($before[$field] ?? null) !== ($after[$field] ?? null)) {
                $changes[] = new self((string) $field, $was, $is);
            }
        }

        return $changes;
    }

    public static function text(mixed $value): string
    {
        return \is_string($value) ? $value : json_encode($value, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
    }
}
