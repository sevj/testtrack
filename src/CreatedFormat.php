<?php

declare(strict_types=1);

namespace Testtrack;

use Testtrack\Storage\Record;

/**
 * A format whose API answers a creation with something else than the record.
 */
interface CreatedFormat extends ApiFormat
{
    /**
     * @return array<array-key, mixed>
     */
    public function created(Record $record): array;
}
