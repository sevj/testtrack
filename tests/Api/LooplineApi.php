<?php

declare(strict_types=1);

namespace Testtrack\Tests\Api;

use Testtrack\Api;
use Testtrack\ApiDefinition;
use Testtrack\ApiError;
use Testtrack\Auth\Auth;
use Testtrack\Ids;
use Testtrack\Storage\Database;

/**
 * The CRM of the Switchyard demo: one-minute tokens, each one revoking the previous, and errors in a list.
 */
final class LooplineApi implements ApiDefinition
{
    public function define(Api $api): void
    {
        $api->auth(Auth::clientCredentials('/oauth/token', 'ember-shop', 'ember-shop-secret', ttl: 60, onlyLatest: true));
        $api->format(new LooplineFormat());

        $api->resource('contacts', '/contacts')
            ->only('create', 'get')
            ->ids(Ids::random('003', 12))
            ->check(static function (array $fields): void {
                $email = $fields['Email'] ?? null;
                if (!\is_string($email) || !filter_var($email, \FILTER_VALIDATE_EMAIL)) {
                    throw new ApiError(400, 'INVALID_EMAIL_ADDRESS', 'Email: invalid email address: '.(\is_string($email) ? $email : '?'), ['Email']);
                }
            });

        $api->seed('customers', static function (Database $db): void {
            foreach (['jean@exemple.fr', 'paul@exemple.fr'] as $email) {
                $db->records('contacts')->insert(['Email' => $email]);
            }
        });
    }
}
