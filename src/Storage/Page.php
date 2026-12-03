<?php

declare(strict_types=1);

namespace Testtrack\Storage;

final readonly class Page
{
    /**
     * @param list<Record> $records
     * @param string|null  $next    what to send as the cursor to get the next page
     */
    public function __construct(public array $records, public int $total, public ?string $next = null)
    {
    }
}
