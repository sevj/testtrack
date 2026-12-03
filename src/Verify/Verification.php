<?php

declare(strict_types=1);

namespace Testtrack\Verify;

/**
 * What a scenario showed: where the simulated API does not answer like the real one.
 */
final readonly class Verification
{
    /**
     * @param list<string> $differences
     * @param list<string> $leftovers   what the scenario could not delete from the real API
     */
    public function __construct(public string $scenario, public int $calls, public array $differences, public array $leftovers)
    {
    }
}
