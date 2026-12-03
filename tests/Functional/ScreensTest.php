<?php

declare(strict_types=1);

namespace Testtrack\Tests\Functional;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Testtrack\Screens\Messages;
use Testtrack\Tests\Api\CrmApi;
use Testtrack\Tests\Api\LooplineApi;
use Testtrack\Testtrack;

final class ScreensTest extends TestCase
{
    private string $directory;
    private Testtrack $testtrack;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/testtrack-'.bin2hex(random_bytes(4));
        $this->testtrack = new Testtrack($this->directory);
        $this->testtrack->api('crm', new CrmApi());
        $this->testtrack->api('loopline', new LooplineApi());
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->directory.'/*') ?: []);
        @rmdir($this->directory);
    }

    public function testARecordIsAddedEditedComparedRestoredAndDeleted(): void
    {
        $this->post('crm/save', ['resource' => 'people', 'json' => '{"Email":"<b>a@example.com"}']);
        $page = $this->get('crm/data?resource=people&record=1001');
        self::assertStringContainsString('people / 1001', $page);
        self::assertStringContainsString('&lt;b&gt;a@example.com', $page);
        self::assertStringNotContainsString('<b>a@example.com', $page);

        $this->post('crm/snapshot', ['name' => 'before']);
        $this->post('crm/save', ['resource' => 'people', 'record' => '1001', 'json' => '{"Email":"b@example.com"}']);
        self::assertStringContainsString('<ins>b@example.com</ins>', $this->get('crm/compare'));

        $this->post('crm/restore', ['name' => 'before']);
        self::assertStringContainsString('Nothing changed.', $this->get('crm/compare'));

        $this->post('crm/delete', ['resource' => 'people', 'record' => '1001']);
        self::assertSame([], $this->testtrack->database('crm')->all('people'));
    }

    public function testAnEditFollowsTheRulesOfTheApiUnlessToldNotTo(): void
    {
        $bad = ['resource' => 'contacts', 'json' => '{"Email":"nope"}'];

        $refused = $this->send('POST', 'loopline/save', $bad);
        self::assertSame(422, $refused->getStatusCode());
        self::assertStringContainsString('invalid email address: nope', (string) $refused->getContent());
        self::assertSame(422, $this->send('POST', 'loopline/save', ['json' => '{'] + $bad)->getStatusCode());

        $this->post('loopline/save', $bad + ['unchecked' => 'on']);
        self::assertCount(1, $this->testtrack->database('loopline')->all('contacts'));
    }

    public function testCallsAndFaults(): void
    {
        $this->post('crm/fail', ['kind' => 'status', 'status' => '503', 'times' => '1', 'on' => 'POST /people']);
        self::assertStringContainsString('POST /people', $this->get('crm/faults'));

        $call = Request::create('http://localhost/crm/people', 'POST', content: '{"Email":"a@example.com"}');
        self::assertSame(503, $this->testtrack->handle($call)->response->getStatusCode());
        $this->testtrack->handle(Request::create('http://localhost/crm/people/1/notes'));

        $page = $this->get('crm/calls?call=1');
        self::assertStringContainsString('Call #1', $page);
        self::assertStringContainsString('1 call not simulated', $page);
    }

    public function testTheScreensSpeakTheLanguageOfTheBrowser(): void
    {
        $this->post('crm/save', ['resource' => 'people', 'json' => '{"Email":"a@example.com"}']);
        foreach (['data?resource=people&record=1001' => 'à la main', 'compare' => 'Aucun snapshot', 'calls' => 'Aucun appel reçu', 'faults' => 'trop de requêtes (429)'] as $page => $text) {
            $html = (string) $this->send('GET', 'crm/'.$page, server: ['HTTP_ACCEPT_LANGUAGE' => 'fr-FR,fr;q=0.9,en;q=0.5'])->getContent();
            self::assertStringContainsString('<html lang="fr">', $html);
            self::assertStringContainsString($text, $html);
        }
    }

    public function testBothLanguagesHaveTheSameTexts(): void
    {
        $texts = array_map(static function (string $locale): array {
            $messages = require Messages::directory().'/testtrack.'.$locale.'.php';
            self::assertIsArray($messages);

            return $messages;
        }, Messages::LOCALES);
        $shape = static fn (array $messages): array => array_map(static function (mixed $message): array {
            self::assertIsString($message);
            preg_match_all('/%\w+%/', substr((string) strrchr('|'.$message, '|'), 1), $parameters);
            sort($parameters[0]);

            return [substr_count($message, '|'), $parameters[0]];
        }, $messages);

        self::assertSame($shape($texts[0]), $shape($texts[1]));
    }

    public function testAnotherSiteCannotSendAForm(): void
    {
        self::assertSame(403, $this->send('POST', 'crm/reset', server: ['HTTP_SEC_FETCH_SITE' => 'cross-site'])->getStatusCode());
        self::assertSame(403, $this->send('POST', 'crm/reset', server: ['HTTP_ORIGIN' => 'https://evil.example'])->getStatusCode());
    }

    public function testAssets(): void
    {
        self::assertSame(200, $this->send('GET', 'assets/switchyard.css')->getStatusCode());
        self::assertSame(200, $this->send('GET', 'assets/testtrack.css')->getStatusCode());
        self::assertSame('image/svg+xml', $this->send('GET', 'assets/favicon.svg')->headers->get('Content-Type'));
        self::assertSame(404, $this->send('GET', 'assets/../composer.json')->getStatusCode());
        self::assertSame(404, $this->send('GET', 'assets/../src/server.css')->getStatusCode());
    }

    private function get(string $path): string
    {
        $response = $this->send('GET', $path);
        self::assertSame(200, $response->getStatusCode());

        return (string) $response->getContent();
    }

    /**
     * @param array<string, string> $form
     */
    private function post(string $path, array $form): void
    {
        self::assertSame(303, $this->send('POST', $path, $form)->getStatusCode());
    }

    /**
     * @param array<string, string> $form
     * @param array<string, string> $server
     */
    private function send(string $method, string $path, array $form = [], array $server = []): Response
    {
        return $this->testtrack->handle(Request::create('http://localhost/_testtrack/'.$path, $method, $form, server: $server))->response;
    }
}
