<?php

declare(strict_types=1);

namespace Testtrack\Storage;

use Testtrack\Collection;

/**
 * One API's memory: its records, its state (sequences, tokens), the calls it received and what each one changed.
 * Every write goes through write() and remove(), which journal it.
 */
final class Database
{
    private const int CALLS_KEPT = 1000;

    private readonly \PDO $pdo;
    private ?int $call = null;

    /** @var array<string, Collection> */
    private array $resources = [];

    public function __construct(string $file = ':memory:')
    {
        $this->pdo = new \PDO('sqlite:'.$file, options: [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC]);
        // First: several workers open a new file at the same time.
        $this->pdo->exec('PRAGMA busy_timeout = 10000');
        $this->pdo->exec('PRAGMA journal_mode = WAL');
        $this->pdo->exec('PRAGMA synchronous = NORMAL');
        $this->pdo->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS record (position INTEGER PRIMARY KEY, resource TEXT NOT NULL, id TEXT NOT NULL, fields TEXT NOT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL, UNIQUE (resource, id));
            CREATE TABLE IF NOT EXISTS state (name TEXT PRIMARY KEY, value TEXT NOT NULL);
            CREATE TABLE IF NOT EXISTS call (id INTEGER PRIMARY KEY AUTOINCREMENT, at TEXT NOT NULL, method TEXT NOT NULL, path TEXT NOT NULL, request TEXT NOT NULL, status INTEGER, response TEXT, fault TEXT, simulated INTEGER NOT NULL DEFAULT 1);
            CREATE TABLE IF NOT EXISTS change (id INTEGER PRIMARY KEY AUTOINCREMENT, at TEXT NOT NULL, call INTEGER, resource TEXT NOT NULL, record TEXT NOT NULL, before TEXT, after TEXT);
            CREATE TABLE IF NOT EXISTS fault (id INTEGER PRIMARY KEY AUTOINCREMENT, kind TEXT NOT NULL, route TEXT, remaining INTEGER NOT NULL, seconds INTEGER NOT NULL);
            SQL);
    }

    /**
     * @param array<string, Collection> $resources
     */
    public function useRules(array $resources): void
    {
        $this->resources = $resources;
    }

    public function records(string $resource): Records
    {
        return new Records($this, $resource, $this->resources[$resource] ?? null);
    }

    /**
     * @template T
     *
     * @param \Closure(): T $work
     *
     * @return T
     */
    public function transaction(\Closure $work, ?int $call = null): mixed
    {
        // IMMEDIATE: a deferred transaction that reads, then writes, fails at once when another call wrote meanwhile.
        $this->pdo->exec('BEGIN IMMEDIATE');
        $this->call = $call;
        try {
            $result = $work();
            $this->pdo->exec('COMMIT');

            return $result;
        } catch (\Throwable $e) {
            $this->pdo->exec('ROLLBACK');
            throw $e;
        } finally {
            $this->call = null;
        }
    }

    public function state(string $name): mixed
    {
        $row = $this->rows('SELECT value FROM state WHERE name = ?', [$name])[0] ?? null;

        return null === $row ? null : json_decode((string) $row['value'], true, flags: \JSON_THROW_ON_ERROR);
    }

    public function setState(string $name, mixed $value): void
    {
        $this->run('INSERT INTO state (name, value) VALUES (?, ?) ON CONFLICT (name) DO UPDATE SET value = excluded.value', [$name, self::json($value)]);
    }

    public function read(string $resource, string $id): ?Record
    {
        $row = $this->rows('SELECT * FROM record WHERE resource = ? AND id = ?', [$resource, $id])[0] ?? null;

        return null === $row ? null : self::record($row);
    }

    /**
     * @return list<Record>
     */
    public function all(string $resource): array
    {
        return array_map(self::record(...), $this->rows('SELECT * FROM record WHERE resource = ? ORDER BY position', [$resource]));
    }

    /**
     * @return array<string, int> the number of records of each resource
     */
    public function counts(): array
    {
        $counts = [];
        foreach ($this->rows('SELECT resource, COUNT(*) AS n FROM record GROUP BY resource ORDER BY resource') as $row) {
            $counts[(string) $row['resource']] = (int) $row['n'];
        }

        return $counts;
    }

    /**
     * @param array<string, mixed> $fields
     */
    public function write(string $resource, string $id, array $fields): Record
    {
        $before = $this->read($resource, $id);
        if (null !== $before && $before->fields === $fields) {
            return $before;
        }

        $now = self::now();
        $this->run('INSERT INTO record (resource, id, fields, created_at, updated_at) VALUES (?, ?, ?, ?, ?) ON CONFLICT (resource, id) DO UPDATE SET fields = excluded.fields, updated_at = excluded.updated_at', [$resource, $id, self::json($fields), $now, $now]);
        $this->journal($resource, $id, $before?->fields, $fields);

        return $this->read($resource, $id) ?? throw new \LogicException('A record just written must be there.');
    }

    public function remove(string $resource, string $id): void
    {
        $before = $this->read($resource, $id);
        if (null !== $before) {
            $this->run('DELETE FROM record WHERE resource = ? AND id = ?', [$resource, $id]);
            $this->journal($resource, $id, $before->fields, null);
        }
    }

    /**
     * Forgets everything: records, state, calls and faults.
     */
    public function reset(): void
    {
        $this->transaction(function (): void {
            foreach (['record', 'state', 'call', 'change', 'fault'] as $table) {
                $this->pdo->exec('DELETE FROM '.$table);
            }
        });
    }

    public function startCall(string $method, string $path, string $request): int
    {
        $this->run('INSERT INTO call (at, method, path, request) VALUES (?, ?, ?, ?)', [self::now(), $method, $path, $request]);
        $id = (int) $this->pdo->lastInsertId();
        if (0 === $id % 100) {
            $this->run('DELETE FROM change WHERE call <= ?', [$id - self::CALLS_KEPT]);
            $this->run('DELETE FROM call WHERE id <= ?', [$id - self::CALLS_KEPT]);
        }

        return $id;
    }

    public function endCall(int $id, int $status, string $response, ?string $fault, bool $simulated): void
    {
        $this->run('UPDATE call SET status = ?, response = ?, fault = ?, simulated = ? WHERE id = ?', [$status, $response, $fault, (int) $simulated, $id]);
    }

    /**
     * @return list<array<string, scalar|null>> the last calls, newest first, with the number of records each changed
     */
    public function calls(int $limit = 50): array
    {
        return $this->rows('SELECT call.*, (SELECT COUNT(*) FROM change WHERE change.call = call.id) AS changes FROM call ORDER BY id DESC LIMIT '.$limit);
    }

    public function addFault(string $kind, ?string $route, int $times, int $seconds): void
    {
        $this->run('INSERT INTO fault (kind, route, remaining, seconds) VALUES (?, ?, ?, ?)', [$kind, $route, $times, $seconds]);
    }

    public function clearFaults(): void
    {
        $this->run('DELETE FROM fault');
    }

    /**
     * Takes one use of the oldest fault that applies.
     *
     * @param \Closure(?string): bool $matches whether a fault's route is the call's
     *
     * @return array{kind: string, seconds: int}|null
     */
    public function takeFault(\Closure $matches): ?array
    {
        if ([] === $this->rows('SELECT id FROM fault LIMIT 1')) {
            return null;
        }

        return $this->transaction(function () use ($matches): ?array {
            foreach ($this->rows('SELECT * FROM fault ORDER BY id') as $row) {
                if ($matches(null === $row['route'] ? null : (string) $row['route'])) {
                    $this->run('UPDATE fault SET remaining = remaining - 1 WHERE id = ?', [$row['id']]);
                    $this->run('DELETE FROM fault WHERE remaining <= 0');

                    return ['kind' => (string) $row['kind'], 'seconds' => (int) $row['seconds']];
                }
            }

            return null;
        });
    }

    /**
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     */
    private function journal(string $resource, string $id, ?array $before, ?array $after): void
    {
        $this->run('INSERT INTO change (at, call, resource, record, before, after) VALUES (?, ?, ?, ?, ?, ?)', [self::now(), $this->call, $resource, $id, null === $before ? null : self::json($before), null === $after ? null : self::json($after)]);
    }

    /**
     * @param list<scalar|null> $parameters
     */
    private function run(string $sql, array $parameters = []): void
    {
        $this->pdo->prepare($sql)->execute($parameters);
    }

    /**
     * @param list<scalar|null> $parameters
     *
     * @return list<array<string, scalar|null>>
     */
    private function rows(string $sql, array $parameters = []): array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);
        /** @var list<array<string, scalar|null>> $rows */
        $rows = $statement->fetchAll();

        return $rows;
    }

    /**
     * @param array<string, scalar|null> $row
     */
    private static function record(array $row): Record
    {
        /** @var array<string, mixed> $fields */
        $fields = json_decode((string) $row['fields'], true, flags: \JSON_THROW_ON_ERROR);

        return new Record((string) $row['resource'], (string) $row['id'], $fields, new \DateTimeImmutable((string) $row['created_at']), new \DateTimeImmutable((string) $row['updated_at']));
    }

    private static function json(mixed $value): string
    {
        return json_encode($value, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_PRESERVE_ZERO_FRACTION);
    }

    private static function now(): string
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }
}
