<?php

declare(strict_types=1);

namespace Testtrack\Bridge;

use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Testtrack\Screens\SameOrigin;
use Testtrack\Screens\Screens;
use Twig\Environment;

/**
 * Asks Testtrack for a page's content and draws it in the suite's shell. Viewers read; operators change the data.
 *
 * @internal
 */
final readonly class TesttrackController
{
    public function __construct(
        private HttpClientInterface $http,
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private TesttrackNavigation $navigation,
        private string $url,
        private ?AuthorizationCheckerInterface $security = null,
    ) {
    }

    #[Route('', name: 'testtrack_home', methods: ['GET'])]
    public function home(Request $request): Response
    {
        return $this->ask($request, '');
    }

    #[Route('/{api}/{page}', name: 'testtrack_page', requirements: ['api' => '(?!assets/)[a-z0-9-]+', 'page' => '[a-z-]+'], methods: ['GET', 'POST'])]
    public function page(Request $request, string $api, string $page): Response
    {
        if ($request->isMethod('POST') && (!SameOrigin::check($request) || !$this->canOperate())) {
            return $this->message('error.operator', 403);
        }

        return $this->ask($request, '/'.$api.'/'.$page);
    }

    private function ask(Request $request, string $path): Response
    {
        $options = [
            'headers' => [Screens::EMBED => $this->urls->generate('testtrack_home'), 'Accept-Language' => $request->getLocale()],
            'query' => $request->query->all(),
            'max_redirects' => 0,
            'timeout' => 5,
        ];
        if ($request->isMethod('POST')) {
            $options['body'] = $request->request->all();
        }

        try {
            $response = $this->http->request($request->getMethod(), rtrim($this->url, '/').Screens::PREFIX.$path, $options);
            $status = $response->getStatusCode();
            $headers = $response->getHeaders(false);
            $content = $response->getContent(false);
        } catch (TransportExceptionInterface) {
            return $this->message('error.down', 503, ['%url%' => $this->url]);
        }

        if (isset($headers['location'][0])) {
            return new RedirectResponse($headers['location'][0], $status);
        }
        if (!str_starts_with($headers['content-type'][0] ?? '', 'application/json')) {
            return $this->message(str_starts_with($headers['content-type'][0] ?? '', 'text/plain') ? $content : 'error.failed', $status >= 400 ? $status : 502);
        }

        /** @var array{page: string, api: string, apis: list<string>, counts: array<string, int|null>, html: string} $page */
        $page = json_decode($content, true, flags: \JSON_THROW_ON_ERROR);
        $this->navigation->show($page['api'], $page['counts']);

        return new Response($this->twig->render('@Testtrack/page.html.twig', $page + ['read_only' => !$this->canOperate()]), $status);
    }

    /**
     * @param string                $message    a translation key, or what Testtrack answered
     * @param array<string, string> $parameters
     */
    private function message(string $message, int $status, array $parameters = []): Response
    {
        return new Response($this->twig->render('@Testtrack/message.html.twig', ['message' => $message, 'parameters' => $parameters]), $status);
    }

    private function canOperate(): bool
    {
        return null === $this->security || $this->security->isGranted('ROLE_TESTTRACK_OPERATOR') || $this->security->isGranted('ROLE_SWITCHYARD_ADMIN');
    }
}
