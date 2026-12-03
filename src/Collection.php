<?php

declare(strict_types=1);

namespace Testtrack;

use Testtrack\Storage\Record;
use Testtrack\Storage\Records;

/**
 * A collection of records: the calls it answers by itself, and the rules its writes follow.
 */
final class Collection
{
    public private(set) ?Ids $ids = null;

    /** @var array<string, string> operation => HTTP method */
    public private(set) array $operations = [];

    /** @var list<\Closure(array<string, mixed>): void> */
    private array $checks = [];

    /** @var array<string, \Closure(Record): ApiError> */
    private array $unique = [];

    public function __construct(public readonly string $name, public readonly string $path)
    {
    }

    public function crud(string $update = 'PATCH'): self
    {
        $this->operations = ['list' => 'GET', 'create' => 'POST', 'get' => 'GET', 'update' => $update, 'delete' => 'DELETE'];

        return $this;
    }

    /**
     * @param 'list'|'create'|'get'|'update'|'delete' ...$operations
     */
    public function only(string ...$operations): self
    {
        $this->operations = array_intersect_key($this->crud()->operations, array_flip($operations));

        return $this;
    }

    public function ids(Ids $ids): self
    {
        $this->ids = $ids;

        return $this;
    }

    /**
     * @param \Closure(array<string, mixed>): void $check throws an ApiError to refuse the fields
     */
    public function check(\Closure $check): self
    {
        $this->checks[] = $check;

        return $this;
    }

    /**
     * @param (\Closure(Record): ApiError)|null $error from the record that already has the value
     */
    public function unique(string $field, ?\Closure $error = null): self
    {
        $this->unique[$field] = $error ?? static fn (Record $existing): ApiError => new ApiError(409, 'CONFLICT', \sprintf('%s already exists: %s', $field, $existing->id), [$field]);

        return $this;
    }

    /**
     * @param array<string, mixed> $fields
     */
    public function validate(array $fields, Records $records, ?string $id): void
    {
        foreach ($this->checks as $check) {
            $check($fields);
        }
        foreach ($this->unique as $field => $error) {
            $existing = isset($fields[$field]) ? $records->findOneBy($field, $fields[$field]) : null;
            if (null !== $existing && $existing->id !== $id) {
                throw $error($existing);
            }
        }
    }
}
