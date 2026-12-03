<?php

declare(strict_types=1);

namespace Testtrack\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Testtrack\Fault\Fault;
use Testtrack\Testing\SimulatedApi;
use Testtrack\Tests\Api\CrmApi;
use Testtrack\Tests\Api\LooplineApi;

final class SimulatedApiTest extends TestCase
{
    private SimulatedApi $crm;
    private HttpClientInterface $client;

    protected function setUp(): void
    {
        $this->crm = new SimulatedApi(new CrmApi());
        $this->client = $this->crm->client('https://crm.test/v1/')->withOptions(['auth_bearer' => 'any']);
    }

    public function testCrud(): void
    {
        self::assertSame(201, $this->send('POST', 'people', ['Email' => 'a@example.com', 'Phone' => '1']));
        self::assertSame(200, $this->send('PATCH', 'people/1001', ['Phone' => '2']));
        self::assertSame([['Id' => '1001', 'Email' => 'a@example.com', 'Phone' => '2']], $this->client->request('GET', 'people')->toArray());
        self::assertSame(409, $this->send('POST', 'people', ['Email' => 'a@example.com']));
        self::assertSame(200, $this->send('PATCH', 'people/1001', ['Email' => 'a@example.com']), 'its own value is not a conflict');
        self::assertSame(204, $this->send('DELETE', 'people/1001'));
        self::assertSame(404, $this->send('GET', 'people/1001'));
        self::assertSame('GET /people/1001 404', $this->crm->calls()[6]);
    }

    public function testTheDiffComparesStatesAndNamesTheCalls(): void
    {
        $this->send('POST', 'people', ['Email' => 'changed@example.com', 'Phone' => '1']);
        $this->send('POST', 'people', ['Email' => 'deleted@example.com']);
        $this->send('POST', 'people', ['Email' => 'same@example.com']);
        $this->crm->snapshot();
        $this->send('PATCH', 'people/1001', ['Phone' => '2']);
        $this->send('DELETE', 'people/1002');
        $this->send('POST', 'people', ['Email' => 'added@example.com']);
        $this->send('POST', 'people', ['Email' => 'passing@example.com']);
        $this->send('DELETE', 'people/1005');
        $this->send('PATCH', 'people/1003', ['Email' => 'other@example.com']);
        $this->send('PATCH', 'people/1003', ['Email' => 'same@example.com']);

        $diff = $this->crm->diff();

        self::assertSame("~ people 1001  Phone: 1 → 2\n- people 1002  Email: deleted@example.com\n+ people 1004  Email: added@example.com", $diff->describe());
        self::assertSame([1, 1, 1, 1, 7], [$diff->count('added'), $diff->count('changed'), $diff->count('deleted'), $diff->unchanged, $diff->calls]);
        self::assertSame('PATCH /people/1001', $diff->differences[0]->last?->request);
    }

    public function testRestoringLetsTheSameScriptRunAgain(): void
    {
        $this->send('POST', 'people', ['Email' => 'first@example.com']);
        $this->crm->snapshot();
        $this->send('POST', 'people', ['Email' => 'second@example.com']);
        $this->send('DELETE', 'people/1001');

        $this->crm->restore();

        self::assertTrue($this->crm->diff()->isEmpty());
        self::assertSame(0, $this->crm->diff()->calls);
        $this->send('POST', 'people', ['Email' => 'second@example.com']);
        self::assertSame(['1001', '1002'], array_column($this->crm->records('people'), 'id'), 'the sequence went back too');
    }

    public function testALostAnswerIsSavedAndTheRetryDoesNotDuplicate(): void
    {
        $this->crm->fail(Fault::LOST_ANSWER, on: 'POST /people');

        try {
            $this->send('POST', 'people', ['Email' => 'a@example.com']);
            self::fail('The answer must be lost.');
        } catch (TransportExceptionInterface) {
        }

        self::assertSame(409, $this->send('POST', 'people', ['Email' => 'a@example.com']));
        self::assertCount(1, $this->crm->records('people'));
    }

    public function testACallNotSimulatedFailsTheTest(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('PUT /people/1 is not simulated');

        $this->send('PUT', 'people/1');
    }

    public function testAListWithParametersIsNotGuessed(): void
    {
        $this->expectExceptionMessage('listing people with the parameters limit');

        $this->send('GET', 'people?limit=1');
    }

    public function testSeedsAndFormTokens(): void
    {
        $loopline = new SimulatedApi(new LooplineApi())->seed('customers');
        $client = $loopline->client();
        $token = $client->request('POST', 'oauth/token', ['body' => ['grant_type' => 'client_credentials'], 'auth_basic' => ['ember-shop', 'ember-shop-secret']])->toArray()['access_token'];
        self::assertIsString($token);

        self::assertSame('jean@exemple.fr', $client->request('GET', 'contacts/'.$loopline->records('contacts')[0]->id, ['auth_bearer' => $token])->toArray()['Email']);
    }

    /**
     * @param array<string, mixed>|null $json
     */
    private function send(string $method, string $url, ?array $json = null): int
    {
        return $this->client->request($method, $url, null === $json ? [] : ['json' => $json])->getStatusCode();
    }
}
