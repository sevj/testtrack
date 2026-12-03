<?php

declare(strict_types=1);

namespace Testtrack\Tests\Functional;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\Process\Process;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Testtrack\Storage\Database;

/**
 * The real server, called over HTTP.
 */
final class ServerTest extends TestCase
{
    private const string URL = 'http://127.0.0.1:8199';

    private static Process $server;
    private static string $directory;
    private Database $db;
    private HttpClientInterface $http;

    public static function setUpBeforeClass(): void
    {
        self::$directory = sys_get_temp_dir().'/testtrack-'.bin2hex(random_bytes(4));
        self::$server = new Process(self::command('serve', '--port=8199'), env: self::environment());
        self::$server->start();
        for ($i = 0; $i < 100; ++$i) {
            if (false !== $socket = @fsockopen('127.0.0.1', 8199)) {
                fclose($socket);

                return;
            }
            usleep(50_000);
        }
        self::fail('The server did not start: '.self::$server->getErrorOutput());
    }

    public static function tearDownAfterClass(): void
    {
        self::$server->stop();
        array_map(unlink(...), glob(self::$directory.'/*') ?: []);
        rmdir(self::$directory);
    }

    protected function setUp(): void
    {
        $this->db = new Database(self::$directory.'/loopline.sqlite');
        $this->db->reset();
        $this->http = HttpClient::create(['timeout' => 5]);
    }

    public function testARecordCreatedByACallIsReadByTheNext(): void
    {
        $token = $this->token();
        $created = $this->create($token, 'lena@example.com');
        self::assertSame(201, $created->getStatusCode());

        $id = $created->toArray()['id'];
        self::assertIsString($id);
        $read = $this->http->request('GET', self::URL.'/loopline/contacts/'.$id, ['auth_bearer' => $token]);

        self::assertSame(['Id' => $id, 'Email' => 'lena@example.com'], $read->toArray());
    }

    public function testTheHostNameCanNameTheApi(): void
    {
        $response = $this->http->request('GET', self::URL.'/contacts/none', ['auth_bearer' => $this->token(), 'headers' => ['Host' => 'loopline.localhost:8199']]);

        self::assertSame(404, $response->getStatusCode());
        self::assertStringContainsString('"errorCode":"NOT_FOUND"', $response->getContent(false));
    }

    public function testRefusalsUseTheFormatOfTheApiAndKeepNothing(): void
    {
        $response = $this->create($this->token(), 'lena@example');

        self::assertSame(400, $response->getStatusCode());
        self::assertSame([['message' => 'Email: invalid email address: lena@example', 'errorCode' => 'INVALID_EMAIL_ADDRESS', 'fields' => ['Email']]], $response->toArray(false));
        self::assertSame([], $this->db->all('contacts'));
    }

    public function testANewTokenRevokesThePreviousOne(): void
    {
        $first = $this->token();
        $second = $this->token();

        self::assertSame(401, $this->create($first, 'lena@example.com')->getStatusCode());
        self::assertSame(201, $this->create($second, 'lena@example.com')->getStatusCode());
    }

    public function testACallTheDefinitionDoesNotCoverSaysSo(): void
    {
        $response = $this->http->request('DELETE', self::URL.'/loopline/contacts/1');

        self::assertSame(501, $response->getStatusCode());
        self::assertStringContainsString('DELETE /contacts/1 is not simulated', $response->getContent(false));
        self::assertSame(0, $this->db->calls()[0]['simulated']);
    }

    public function testALostAnswerIsSavedAndFailsForTheClient(): void
    {
        $token = $this->token();
        self::fault('lost-answer', '--on=POST /contacts');

        try {
            $this->create($token, 'lena@example.com')->getContent();
            self::fail('The client must not get a usable answer.');
        } catch (TransportExceptionInterface) {
        }

        self::assertCount(1, $this->db->all('contacts'));
        self::assertSame(201, $this->create($token, 'lena@example.com')->getStatusCode(), 'the fault is used up');
        self::assertCount(2, $this->db->all('contacts'), 'this API has no unique email: the retry duplicates');
    }

    public function testASlowAnswerTimesOutAndDoesNotBlockTheOthers(): void
    {
        $token = $this->token();
        self::fault('slow', '--seconds=3');
        $start = microtime(true);
        $slow = $this->http->request('POST', self::URL.'/loopline/contacts', ['auth_bearer' => $token, 'json' => ['Email' => 'slow@example.com'], 'timeout' => 1]);

        try {
            $slow->getStatusCode();
            self::fail('The client must time out.');
        } catch (TransportExceptionInterface) {
        }
        self::assertSame(201, $this->create($token, 'fast@example.com')->getStatusCode());
        self::assertLessThan(2.5, microtime(true) - $start);
        self::assertCount(2, $this->db->all('contacts'));
    }

    public function testStatusFaultsStopTheCallAndRunOut(): void
    {
        $token = $this->token();
        self::fault('503', '--times=2');
        self::fault('rate-limited', '--seconds=7');
        self::fault('html');

        $statuses = [];
        for ($i = 0; $i < 2; ++$i) {
            $statuses[] = $this->create($token, 'a@example.com')->getStatusCode();
        }
        self::assertSame([503, 503], $statuses);
        $limited = $this->create($token, 'a@example.com');
        self::assertSame([429, '7'], [$limited->getStatusCode(), $limited->getHeaders(false)['retry-after'][0]]);
        self::assertStringContainsString('<h1>502 Bad Gateway</h1>', $this->create($token, 'a@example.com')->getContent(false));
        self::assertSame([], $this->db->all('contacts'));
        self::assertSame(201, $this->create($token, 'a@example.com')->getStatusCode());
    }

    public function testRevokedTokens(): void
    {
        $token = $this->token();
        self::fault('revoke-tokens');

        self::assertSame(401, $this->create($token, 'a@example.com')->getStatusCode());
        self::assertSame(201, $this->create($this->token(), 'a@example.com')->getStatusCode());
    }

    public function testParallelCallsAreAllKept(): void
    {
        $token = $this->token();
        $responses = [];
        for ($i = 0; $i < 200; ++$i) {
            $responses[] = $this->create($token, "user$i@example.com");
        }

        $statuses = array_count_values(array_map(static fn (ResponseInterface $response): int => $response->getStatusCode(), $responses));

        self::assertSame([201 => 200], $statuses);
        self::assertCount(200, $this->db->all('contacts'));
    }

    public function testTheVerifyCommandComparesWithTheRealApi(): void
    {
        $verify = static function (string ...$arguments): Process {
            $process = new Process(self::command('verify', 'loopline', ...$arguments), env: self::environment() + ['LOOPLINE_URL' => self::URL.'/loopline']);
            $process->run();

            return $process;
        };

        self::assertSame(0, $verify('--yes')->getExitCode());
        self::assertCount(1, $this->db->all('contacts'));
        self::assertSame(2, $verify('--no-interaction')->getExitCode(), 'it does not write to the real API without a yes');
        self::assertCount(1, $this->db->all('contacts'));
    }

    public function testSecretsAreNotLogged(): void
    {
        $token = $this->token();
        $log = json_encode($this->db->calls(), \JSON_THROW_ON_ERROR);

        self::assertStringNotContainsString('ember-shop-secret', $log);
        self::assertStringNotContainsString($token, $log);
    }

    private function token(): string
    {
        $token = $this->http->request('POST', self::URL.'/loopline/oauth/token', ['body' => ['grant_type' => 'client_credentials', 'client_id' => 'ember-shop', 'client_secret' => 'ember-shop-secret']])->toArray()['access_token'];
        self::assertIsString($token);

        return $token;
    }

    private function create(string $token, string $email): ResponseInterface
    {
        return $this->http->request('POST', self::URL.'/loopline/contacts', ['auth_bearer' => $token, 'json' => ['Email' => $email]]);
    }

    private static function fault(string ...$arguments): void
    {
        new Process(self::command('fail', 'loopline', ...$arguments), env: self::environment())->mustRun();
    }

    /**
     * @return list<string>
     */
    private static function command(string ...$arguments): array
    {
        return [\PHP_BINARY, \dirname(__DIR__, 2).'/bin/testtrack', ...array_values($arguments)];
    }

    /**
     * @return array<string, string>
     */
    private static function environment(): array
    {
        return ['TESTTRACK_CONFIG' => \dirname(__DIR__).'/Api/testtrack.php', 'TESTTRACK_DIR' => self::$directory];
    }
}
