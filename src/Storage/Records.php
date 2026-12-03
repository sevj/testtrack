<?php

declare(strict_types=1);

namespace Testtrack\Storage;

use Testtrack\ApiError;
use Testtrack\Collection;
use Testtrack\Ids;

/**
 * The records of one resource. Writes follow the resource's rules and are journaled.
 */
final readonly class Records
{
    public function __construct(private Database $db, private string $resource, private ?Collection $rules = null)
    {
    }

    /**
     * @param array<string, mixed> $fields
     */
    public function insert(array $fields): Record
    {
        $this->rules?->validate($fields, $this, null);

        return $this->put($this->nextId(), $fields);
    }

    public function nextId(): string
    {
        return ($this->rules->ids ?? Ids::sequence())->next($this->db, $this->resource);
    }

    /**
     * Replaces a record's fields, where update() merges them.
     *
     * @param array<string, mixed> $fields
     */
    public function replace(string $id, array $fields): Record
    {
        $this->get($id);
        $this->rules?->validate($fields, $this, $id);

        return $this->put($id, $fields);
    }

    /**
     * Merges the fields into the record's.
     *
     * @param array<string, mixed> $fields
     */
    public function update(string $id, array $fields): Record
    {
        $merged = array_replace($this->get($id)->fields, $fields);
        $this->rules?->validate($merged, $this, $id);

        return $this->put($id, $merged);
    }

    /**
     * Creates or replaces a record under a known id, without the resource's rules.
     *
     * @param array<string, mixed> $fields
     */
    public function put(string $id, array $fields): Record
    {
        return $this->db->write($this->resource, $id, $fields);
    }

    public function delete(string $id): void
    {
        $this->get($id);
        $this->db->remove($this->resource, $id);
    }

    public function find(string $id): ?Record
    {
        return $this->db->read($this->resource, $id);
    }

    public function get(string $id): Record
    {
        return $this->find($id) ?? throw new ApiError(404, 'NOT_FOUND', \sprintf('%s %s not found', $this->resource, $id));
    }

    public function findOneBy(string $field, mixed $value): ?Record
    {
        return array_find($this->all(), static fn (Record $record): bool => ($record->fields[$field] ?? null) === $value);
    }

    /**
     * @return list<Record> in the order of their creation
     */
    public function all(): array
    {
        return $this->db->all($this->resource);
    }

    public function page(int $limit, int $offset = 0): Page
    {
        $all = $this->all();
        $end = $offset + $limit;

        return new Page(\array_slice($all, $offset, $limit), \count($all), $end < \count($all) ? (string) $end : null);
    }
}
