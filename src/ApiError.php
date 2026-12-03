<?php

declare(strict_types=1);

namespace Testtrack;

/**
 * A refusal by the simulated API, answered in its own format. Nothing the call wrote is kept.
 */
final class ApiError extends \RuntimeException
{
    /**
     * @param list<string> $fields the fields at fault
     */
    public function __construct(
        public readonly int $status,
        private readonly string $errorCode,
        string $message,
        public readonly array $fields = [],
    ) {
        parent::__construct($message);
    }

    public function code(): string
    {
        return $this->errorCode;
    }
}
