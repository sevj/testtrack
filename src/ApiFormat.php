<?php

declare(strict_types=1);

namespace Testtrack;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Testtrack\Storage\Page;
use Testtrack\Storage\Record;

/**
 * How an API wraps what it receives and answers.
 */
interface ApiFormat
{
    /**
     * @return array<string, mixed> the fields sent
     */
    public function read(Request $request): array;

    /**
     * @return array<array-key, mixed>
     */
    public function record(Record $record): array;

    /**
     * @return array<array-key, mixed>
     */
    public function page(Page $page): array;

    public function error(ApiError $error): Response;
}
