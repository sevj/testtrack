<?php

declare(strict_types=1);

namespace Testtrack\Storage;

final readonly class Record
{
    /**
     * @param array<string, mixed> $fields
     */
    public function __construct(
        public string $resource,
        public string $id,
        public array $fields,
        public \DateTimeImmutable $createdAt,
        public \DateTimeImmutable $updatedAt,
    ) {
    }
}
