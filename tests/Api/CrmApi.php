<?php

declare(strict_types=1);

namespace Testtrack\Tests\Api;

use Testtrack\Api;
use Testtrack\ApiDefinition;
use Testtrack\Auth\Auth;
use Testtrack\Ids;

/**
 * A plain CRUD API: numbered records, unique emails.
 */
final class CrmApi implements ApiDefinition
{
    public function define(Api $api): void
    {
        $api->auth(Auth::bearer());
        $api->format(new LooplineFormat());
        $api->resource('people', '/people')->crud()->ids(Ids::sequence(1001))->unique('Email');
    }
}
