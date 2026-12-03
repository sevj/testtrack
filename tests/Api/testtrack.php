<?php

declare(strict_types=1);

use Symfony\Contracts\HttpClient\HttpClientInterface;
use Testtrack\Tests\Api\CrmApi;
use Testtrack\Tests\Api\LooplineApi;
use Testtrack\Testtrack;

return static function (Testtrack $testtrack): void {
    $testtrack->api('crm', new CrmApi());
    $testtrack->api('loopline', new LooplineApi());
    $testtrack->real('loopline', (string) getenv('LOOPLINE_URL'), static fn (HttpClientInterface $http): array => [
        'auth_bearer' => $http->request('POST', 'oauth/token', ['body' => ['grant_type' => 'client_credentials', 'client_id' => 'ember-shop', 'client_secret' => 'ember-shop-secret']])->toArray()['access_token'],
    ]);
};
