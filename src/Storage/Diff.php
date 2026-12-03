<?php

declare(strict_types=1);

namespace Testtrack\Storage;

/**
 * What differs between a snapshot and the moment it was compared.
 */
final readonly class Diff
{
    /**
     * @param list<Difference> $differences
     * @param int              $calls       received since the snapshot, or since it was last restored
     * @param int              $since       the last call before that
     */
    public function __construct(public string $snapshot, public string $at, public array $differences, public int $unchanged, public int $calls, public int $since)
    {
    }

    public function isEmpty(): bool
    {
        return [] === $this->differences;
    }

    /**
     * @param 'added'|'changed'|'deleted' $kind
     */
    public function count(string $kind): int
    {
        return \count(array_filter($this->differences, static fn (Difference $difference): bool => $kind === $difference->kind()));
    }

    /**
     * For a failed assertion's message.
     */
    public function describe(): string
    {
        return implode("\n", array_map(static fn (Difference $difference): string => $difference->describe(), $this->differences));
    }
}
