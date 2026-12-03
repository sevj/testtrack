<?php

declare(strict_types=1);

namespace Testtrack\Verify;

/**
 * One call of a scenario and its answer.
 */
final readonly class Exchange
{
    public function __construct(public string $request, public int $status, public string $type, private string $body)
    {
    }

    /**
     * A value of the JSON answer: "id", or "results.0.id".
     */
    public function value(string $path): string
    {
        $value = $this->json();
        foreach (explode('.', $path) as $key) {
            $value = \is_array($value) ? $value[$key] ?? null : null;
        }

        return \is_scalar($value) ? (string) $value : throw new \RuntimeException(\sprintf('%s answered %d without "%s"', $this->request, $this->status, $path));
    }

    /**
     * @return array<string, string> what each field of the answer holds, by path: "results[].id" => "string"
     */
    public function shape(): array
    {
        if (!json_validate($this->body)) {
            return [];
        }

        $shape = [];
        self::describe(json_decode($this->body), '', $shape);

        return array_map(static function (array $types): string {
            ksort($types);

            return implode('|', array_keys($types));
        }, $shape);
    }

    private function json(): mixed
    {
        return json_validate($this->body) ? json_decode($this->body, true) : null;
    }

    /**
     * @param array<string, array<string, true>> $shape
     */
    private static function describe(mixed $value, string $path, array &$shape): void
    {
        $type = match (true) {
            \is_object($value) => 'object',
            \is_array($value) => 'list',
            \is_int($value), \is_float($value) => 'number',
            \is_bool($value) => 'boolean',
            null === $value => 'null',
            default => 'string',
        };
        $shape['' === $path ? '(answer)' : $path][$type] = true;

        if (\is_object($value)) {
            foreach (get_object_vars($value) as $name => $item) {
                self::describe($item, ltrim($path.'.'.$name, '.'), $shape);
            }
        } elseif (\is_array($value)) {
            foreach ($value as $item) {
                self::describe($item, $path.'[]', $shape);
            }
        }
    }
}
