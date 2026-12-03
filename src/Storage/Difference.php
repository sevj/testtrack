<?php

declare(strict_types=1);

namespace Testtrack\Storage;

/**
 * A record that is not the same as in a snapshot.
 */
final readonly class Difference
{
    /**
     * @param array<string, mixed>|null $before null when the record was added
     * @param array<string, mixed>|null $after  null when it was deleted
     * @param Change|null               $last   the last write to it
     */
    public function __construct(public string $resource, public string $id, public ?array $before, public ?array $after, public ?Change $last)
    {
    }

    /**
     * @return 'added'|'changed'|'deleted'
     */
    public function kind(): string
    {
        return match (null) {
            $this->before => 'added',
            $this->after => 'deleted',
            default => 'changed',
        };
    }

    /**
     * @return list<FieldChange>
     */
    public function fields(): array
    {
        return FieldChange::between($this->before, $this->after);
    }

    public function describe(): string
    {
        $fields = array_map(static fn (FieldChange $change): string => $change->field.': '.implode(' → ', array_filter([$change->before, $change->after], static fn (?string $value): bool => null !== $value)), $this->fields());

        return \sprintf('%s %s %s  %s', ['added' => '+', 'changed' => '~', 'deleted' => '-'][$this->kind()], $this->resource, $this->id, implode(', ', $fields));
    }
}
