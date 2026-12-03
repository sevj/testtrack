<?php

declare(strict_types=1);

namespace Testtrack\Tests\Functional;

use PHPUnit\Framework\TestCase;
use Switchyard\Kit\SwitchyardKitBundle;
use Switchyard\Ui\SwitchyardUiBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Testtrack\Bridge\TesttrackBundle;
use Testtrack\Tests\Api\CrmApi;
use Testtrack\Testtrack;

/**
 * The pages in the suite's back office, asked to a Testtrack in the same process.
 */
final class BridgeTest extends TestCase
{
    private string $directory;
    private Testtrack $testtrack;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/testtrack-bridge-'.bin2hex(random_bytes(4));
        $this->testtrack = new Testtrack($this->directory.'/data');
        $this->testtrack->api('crm', new CrmApi());
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->directory);
        restore_exception_handler();
    }

    public function testThePagesAreDrawnInTheShellWithLinksThatStayInIt(): void
    {
        $home = $this->send('GET', '');
        self::assertSame('/switchyard/testtrack/crm/data', $home->headers->get('Location'));

        $saved = $this->send('POST', '/crm/save', ['resource' => 'people', 'json' => '{"Email":"a@example.com"}']);
        self::assertSame('/switchyard/testtrack/crm/data?resource=people&record=1001', $saved->headers->get('Location'));

        $page = $this->send('GET', '/crm/data?resource=people&record=1001');
        $html = (string) $page->getContent();
        self::assertSame(200, $page->getStatusCode());
        self::assertStringContainsString('a@example.com', $html);
        self::assertSame(1, substr_count($html, '<html'));
        self::assertStringContainsString('devmode', $html);
        self::assertStringContainsString('/switchyard/testtrack/assets/testtrack/favicon.svg', $html);
        self::assertStringContainsString('href="/switchyard/testtrack/crm/compare"', $html);
        self::assertStringContainsString('action="/switchyard/testtrack/crm/delete"', $html);
        self::assertStringNotContainsString('/_testtrack', $html);
    }

    public function testAnotherSiteCannotSendAForm(): void
    {
        self::assertSame(403, $this->send('POST', '/crm/reset', server: ['HTTP_SEC_FETCH_SITE' => 'cross-site'])->getStatusCode());
    }

    public function testItSaysWhenTesttrackIsNotStarted(): void
    {
        $response = $this->send('GET', '/crm/data', down: true);

        self::assertSame(503, $response->getStatusCode());
        self::assertStringContainsString('Testtrack does not answer', (string) $response->getContent());
    }

    public function testTheProdEnvironmentIsRefused(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('refuses the "prod" environment');

        $this->kernel('prod')->boot();
    }

    /**
     * @param array<string, string> $form
     * @param array<string, string> $server
     */
    private function send(string $method, string $path, array $form = [], array $server = [], bool $down = false): Response
    {
        $kernel = $this->kernel('test');
        $kernel->boot();
        $kernel->getContainer()->set('test.testtrack', function (string $method, string $url, array $options) use ($down): MockResponse {
            if ($down) {
                return new MockResponse('', ['error' => 'Connection refused']);
            }
            $body = \is_string($options['body'] ?? null) ? $options['body'] : '';
            parse_str($body, $form);
            $request = Request::create($url, $method, $form);
            $request->headers->set('Testtrack-Embed', '/switchyard/testtrack');
            $response = $this->testtrack->handle($request)->response;
            /** @var array<string, list<string>> $headers */
            $headers = $response->headers->all();

            return new MockResponse((string) $response->getContent(), ['http_code' => $response->getStatusCode(), 'response_headers' => $headers]);
        });

        return $kernel->handle(Request::create('http://localhost/switchyard/testtrack'.$path, $method, $form, server: $server));
    }

    private function kernel(string $environment): Kernel
    {
        return new class($environment, false, $this->directory) extends Kernel {
            use MicroKernelTrait;

            public function __construct(string $environment, bool $debug, private readonly string $directory)
            {
                parent::__construct($environment, $debug);
            }

            public function registerBundles(): iterable
            {
                return [new FrameworkBundle(), new TwigBundle(), new SwitchyardUiBundle(), new SwitchyardKitBundle(), new TesttrackBundle()];
            }

            public function getProjectDir(): string
            {
                return $this->directory;
            }

            protected function configureContainer(ContainerConfigurator $container): void
            {
                $container->extension('framework', ['secret' => 'test', 'http_method_override' => false, 'handle_all_throwables' => true, 'php_errors' => ['log' => false], 'http_client' => ['mock_response_factory' => 'test.testtrack'], 'router' => ['utf8' => true]]);
                $container->services()->set('test.testtrack', \Closure::class)->synthetic()->public();
            }

            protected function configureRoutes(RoutingConfigurator $routes): void
            {
                $routes->import('.', 'switchyard');
                $routes->import('@TesttrackBundle/routes.php');
            }
        };
    }
}
