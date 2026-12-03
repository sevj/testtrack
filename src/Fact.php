<?php

declare(strict_types=1);

namespace Testtrack;

/**
 * A rule of the simulated API, and how it is known.
 */
final readonly class Fact
{
    /**
     * @param string|null $where a link, a file, a date, who said it
     */
    public function __construct(public Source $source, public string $rule, public ?string $where = null)
    {
    }
}
