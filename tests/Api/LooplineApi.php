<?php

declare(strict_types=1);

namespace Testtrack\Tests\Api;

use Testtrack\Api;
use Testtrack\ApiDefinition;
use Testtrack\ApiError;
use Testtrack\Auth\Auth;
use Testtrack\Ids;
use Testtrack\Source;
use Testtrack\Storage\Database;
use Testtrack\Verify\Calls;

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

        $api->fact(Source::Documented, 'A new token revokes the previous one');
        $api->fact(Source::Assumed, 'Two contacts may have the same email');

        $api->addScenario('create, read, refuse', static function (Calls $calls): void {
            $id = $calls->request('POST', 'contacts', ['json' => ['Email' => 'testtrack@example.com']])->value('id');
            $calls->request('GET', 'contacts/'.$id);
            $calls->request('POST', 'contacts', ['json' => ['Email' => 'nope']]);
        });

        $api->seed('customers', static function (Database $db): void {
            foreach (['jean@exemple.fr', 'paul@exemple.fr'] as $email) {
                $db->records('contacts')->insert(['Email' => $email]);
            }
        });
    }
}
