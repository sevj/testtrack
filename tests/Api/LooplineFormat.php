<?php

declare(strict_types=1);

namespace Testtrack\Tests\Api;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Testtrack\ApiError;
use Testtrack\CreatedFormat;
use Testtrack\Storage\Page;
use Testtrack\Storage\Record;

final class LooplineFormat implements CreatedFormat
{
    public function read(Request $request): array
    {
        /** @var array<string, mixed> $fields */
        $fields = $request->toArray();

        return $fields;
    }

    public function record(Record $record): array
    {
        return ['Id' => $record->id] + $record->fields;
    }

    public function created(Record $record): array
    {
        return ['id' => $record->id, 'success' => true];
    }

    public function page(Page $page): array
    {
        return array_map($this->record(...), $page->records);
    }

    public function error(ApiError $error): Response
    {
        if (401 === $error->status) {
            return new JsonResponse(['error' => 'invalid_token', 'error_description' => 'Session expired or invalid'], 401);
        }

        return new JsonResponse([['message' => $error->getMessage(), 'errorCode' => $error->code(), 'fields' => $error->fields]], $error->status);
    }
}
