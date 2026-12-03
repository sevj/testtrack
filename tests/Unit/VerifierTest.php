<?php

declare(strict_types=1);

namespace Testtrack\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use Testtrack\Api;
use Testtrack\Testing\SimulatedApi;
use Testtrack\Tests\Api\CrmApi;
use Testtrack\Tests\Api\LooplineApi;
use Testtrack\Verify\Calls;
use Testtrack\Verify\Verifier;

final class VerifierTest extends TestCase
{
    private const string SCENARIO = 'create, read, refuse';

    public function testADefinitionIsTheSameAsItself(): void
    {
        $result = Verifier::verify(new Api('loopline', new LooplineApi()), self::SCENARIO, new SimulatedApi(new LooplineApi(), checkCredentials: false)->client());

        self::assertSame([3, [], []], [$result->calls, $result->differences, $result->leftovers]);
    }

    public function testItTellsWhereTheRealApiAnswersOtherwise(): void
    {
        $real = new MockHttpClient([
            new JsonMockResponse(['id' => 12, 'success' => true, 'warnings' => []], ['http_code' => 201]),
            new JsonMockResponse(['Id' => '12'], ['http_code' => 200]),
            new JsonMockResponse([], ['http_code' => 422]),
        ], 'https://real.test/');

        self::assertSame([
            'call 1, POST contacts: "warnings" (list) is missing from the simulation',
            'call 1, POST contacts: "id" is really number, not string',
            'call 2, GET contacts/12: "Email" (string) is only in the simulation',
            'call 3, POST contacts: the real API answers 422, the simulated one 400',
        ], Verifier::verify(new Api('loopline', new LooplineApi()), self::SCENARIO, $real)->differences);
    }

    public function testAScenarioThatStopsIsReportedAndCleansUp(): void
    {
        $api = new Api('crm', new CrmApi());
        $api->addScenario('create', static function (Calls $calls): void {
            $id = $calls->request('POST', 'people', ['json' => ['Email' => 'a@example.com']])->value('id');
            $calls->after('DELETE', 'people/'.$id);
            $calls->request('GET', 'people/'.$id)->value('Nothing');
        });
        $asked = [];
        $real = new MockHttpClient(static function (string $method, string $url) use (&$asked): MockResponse {
            $asked[] = $method.' '.$url;

            return match ($method) {
                'DELETE' => new MockResponse('', ['http_code' => 403]),
                'POST' => new JsonMockResponse(['id' => '7', 'success' => true], ['http_code' => 201]),
                default => new JsonMockResponse(['Id' => '7', 'Email' => 'a@example.com']),
            };
        }, 'https://real.test/');

        $result = Verifier::verify($api, 'create', $real);

        self::assertSame('DELETE https://real.test/people/7', $asked[2]);
        self::assertSame(['DELETE people/7 answered 403'], $result->leftovers);
        self::assertSame([
            'stopped on the simulated API: GET people/1001 answered 200 without "Nothing"',
            'stopped on the real API: GET people/7 answered 200 without "Nothing"',
        ], $result->differences);
    }
}
