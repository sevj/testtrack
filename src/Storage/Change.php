<?php

declare(strict_types=1);

namespace Testtrack\Storage;

/**
 * One write to one record, and what made it: a call, or an origin (a seed, the screens, a restoration).
 */
final readonly class Change
{
    /**
     * @param array<string, mixed>|null $before null when the record was added
     * @param array<string, mixed>|null $after  null when it was deleted
     */
    public function __construct(
        public string $at,
        public string $resource,
        public string $record,
        public ?array $before,
        public ?array $after,
        public ?int $call,
        public ?string $request,
        public ?string $origin,
    ) {
    }

    /**
     * @return list<FieldChange>
     */
    public function fields(): array
    {
        return FieldChange::between($this->before, $this->after);
    }
}
