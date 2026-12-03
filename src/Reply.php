<?php

declare(strict_types=1);

namespace Testtrack;

use Symfony\Component\HttpFoundation\Response;

/**
 * An answer and how it must reach the client.
 */
final readonly class Reply
{
    public function __construct(public Response $response, public int $delay = 0, public bool $cut = false)
    {
    }
}
