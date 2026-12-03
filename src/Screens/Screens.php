<?php

declare(strict_types=1);

namespace Testtrack\Screens;

use Composer\InstalledVersions;
use Switchyard\Ui\Twig\Format;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Testtrack\Api;
use Testtrack\ApiError;
use Testtrack\Fault\Fault;
use Testtrack\Route;
use Testtrack\Storage\Database;
use Testtrack\Storage\FieldChange;
use Testtrack\Storage\Record;
use Testtrack\Testtrack;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * The pages under /_testtrack: Data, Compare, Calls and Faults.
 *
 * @internal
 */
final readonly class Screens
{
    public const string PREFIX = '/_testtrack';
    /** Asks for a page's content as JSON, its links starting with this header's value: see Bridge\TesttrackBundle. */
    public const string EMBED = 'Testtrack-Embed';

    private const int ROWS = 200;
    private const int COLUMNS = 3;
    private const array TYPES = ['css' => 'text/css', 'js' => 'text/javascript', 'svg' => 'image/svg+xml', 'woff2' => 'font/woff2'];

    private string $prefix;
    private bool $embedded;
    private Messages $messages;

    public function __construct(private Testtrack $testtrack, Request $request)
    {
        $base = (string) $request->headers->get(self::EMBED);
        $this->embedded = 1 === preg_match('#^(/[\w.-]+)+$#D', $base);
        $this->prefix = $this->embedded ? $base : self::PREFIX;
        $this->messages = Messages::for($request);
    }

    public function handle(Request $request): Response
    {
        $path = explode('/', substr($request->getPathInfo(), \strlen(self::PREFIX) + 1), 2);
        if ('assets' === $path[0]) {
            return self::asset($path[1] ?? '');
        }

        $names = $this->testtrack->names();
        if ([] === $names) {
            return $this->error('no_api', 404);
        }
        if (!\in_array($path[0], $names, true)) {
            return '' === $path[0] ? new RedirectResponse($this->prefix.'/'.$names[0].'/data') : $this->error('unknown_api', 404);
        }

        $api = $this->testtrack->get($path[0]);
        $db = $this->testtrack->database($api->name);
        $db->useRules($api->resources);
        $page = $path[1] ?? 'data';

        if ($request->isMethod('POST')) {
            return SameOrigin::check($request) ? $this->act($page, $request, $api, $db) : $this->error('other_site', 403);
        }

        return match ($page) {
            'data' => $this->data($request, $api, $db),
            'compare' => $this->compare($request, $api, $db),
            'calls' => $this->calls($request, $api, $db),
            'faults' => $this->page('faults', $api, $db, ['kinds' => Fault::KINDS, 'routes' => array_map(static fn (Route $route): string => $route->name(), $api->routes())]),
            default => $this->error('unknown_page', 404),
        };
    }

    /**
     * @param array<string, mixed> $with
     */
    private function data(Request $request, Api $api, Database $db, array $with = [], int $status = 200): Response
    {
        $counts = $db->counts() + array_fill_keys(array_keys($api->resources), 0);
        $resource = self::text($request, 'resource');
        $resource = isset($counts[$resource]) ? $resource : (string) array_key_first($counts);
        $records = array_reverse($db->all($resource));
        $record = $db->read($resource, self::text($request, 'record'));

        return $this->page('data', $api, $db, $with + [
            'counts' => $counts,
            'resource' => $resource,
            'records' => \array_slice($records, 0, self::ROWS),
            'columns' => self::columns($records),
            'last' => $db->lastChanges($resource),
            'record' => $record,
            'history' => null === $record ? [] : $db->history($resource, $record->id),
            'mode' => self::text($request, 'mode'),
            'json' => null === $record ? "{\n}" : self::pretty($record->fields),
            'error' => null,
        ], $status);
    }

    private function compare(Request $request, Api $api, Database $db): Response
    {
        $snapshots = $db->snapshots();
        $name = self::text($request, 'from');
        $name = isset($snapshots[$name]) ? $name : (string) array_key_first($snapshots);
        $diff = '' === $name ? null : $db->diff($name);

        return $this->page('compare', $api, $db, [
            'diff' => $diff,
            'calls' => null === $diff ? [] : array_values(array_filter($db->calls(1000), static fn (array $call): bool => $call['id'] > $diff->since)),
        ]);
    }

    private function calls(Request $request, Api $api, Database $db): Response
    {
        $id = (int) self::text($request, 'call');

        return $this->page('calls', $api, $db, [
            'calls' => $db->calls(self::ROWS),
            'call' => $db->call($id),
            'changes' => $db->changesOf($id),
        ]);
    }

    private function act(string $action, Request $request, Api $api, Database $db): Response
    {
        $name = self::text($request, 'name');
        $resource = self::text($request, 'resource');
        $id = self::text($request, 'record');
        $data = ['resource' => $resource];

        try {
            switch ($action) {
                case 'snapshot':
                    $db->snapshot($name);

                    return $this->to($api, 'compare', ['from' => $name]);
                case 'restore':
                    $db->restore($name);

                    return $this->to($api, 'compare', ['from' => $name]);
                case 'seed':
                    $api->load($name, $db);

                    return $this->to($api, 'data');
                case 'reset':
                    $db->reset();

                    return $this->to($api, 'data');
                case 'save':
                    $saved = $this->save($db, $resource, $id, self::text($request, 'json'), $request->request->has('unchecked'));

                    return $this->to($api, 'data', $data + ['record' => $saved->id]);
                case 'delete':
                    $db->transaction(static fn () => $db->records($resource)->delete($id), origin: 'by hand');

                    return $this->to($api, 'data', $data);
                case 'fail':
                    $route = self::text($request, 'on');
                    $kind = self::text($request, 'kind');
                    $api->addFault($db, new Fault('status' === $kind ? self::text($request, 'status') : $kind, max(1, (int) self::text($request, 'seconds'))), (int) self::text($request, 'times'), '' === $route ? null : $route);

                    return $this->to($api, 'faults');
                case 'clear-faults':
                    $db->clearFaults();

                    return $this->to($api, 'faults');
            }
        } catch (ApiError|\JsonException|\InvalidArgumentException $e) {
            if ('save' === $action) {
                return $this->data($request, $api, $db, ['error' => $e instanceof \JsonException ? $this->messages->get('error.json') : $e->getMessage(), 'json' => self::text($request, 'json'), 'mode' => '' === $id ? 'add' : 'edit'], 422);
            }

            return new Response($e->getMessage(), 422, ['Content-Type' => 'text/plain']);
        }

        return $this->error('unknown_action', 404);
    }

    private function save(Database $db, string $resource, string $id, string $json, bool $unchecked): Record
    {
        $fields = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
        if (!\is_array($fields) || ([] !== $fields && array_is_list($fields))) {
            throw new \InvalidArgumentException($this->messages->get('error.object'));
        }
        /** @var array<string, mixed> $fields */

        return $db->transaction(static function () use ($db, $resource, $id, $fields, $unchecked): Record {
            $records = $db->records($resource);

            return match (true) {
                $unchecked => $records->put('' === $id ? $records->nextId() : $id, $fields),
                '' === $id => $records->insert($fields),
                default => $records->replace($id, $fields),
            };
        }, origin: 'by hand');
    }

    /**
     * @param array<string, string> $query
     */
    private function to(Api $api, string $page, array $query = []): Response
    {
        return new RedirectResponse($this->prefix.'/'.$api->name.'/'.$page.([] === $query ? '' : '?'.http_build_query($query)), 303);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function page(string $page, Api $api, Database $db, array $context, int $status = 200): Response
    {
        $snapshots = $db->snapshots();
        $latest = array_key_first($snapshots);

        $twig = new Environment(new FilesystemLoader(\dirname(__DIR__, 2).'/templates'), ['strict_variables' => true]);
        $twig->addFunction(new TwigFunction('icon', fn (string $name): string => \sprintf('<svg class="sy-icon sm" aria-hidden="true"><use href="%s/assets/%sicons.svg#%s"></use></svg>', $this->prefix, $this->embedded ? 'ui/' : '', $name), ['is_safe' => ['html']]));
        $twig->addFunction(new TwigFunction('json', Format::json(...), ['is_safe' => ['html']]));
        $twig->addFunction(new TwigFunction('t', $this->messages->get(...)));
        $twig->addFilter(new TwigFilter('origin', $this->messages->origin(...)));
        $twig->addFilter(new TwigFilter('text', FieldChange::text(...)));
        $twig->addFilter(new TwigFilter('pretty', self::prettyBody(...)));
        $twig->addFilter(new TwigFilter('time', static fn (string $at): string => new \DateTimeImmutable($at)->format('H:i:s')));

        $counts = [
            'data' => array_sum($db->counts()),
            'compare' => null === $latest ? null : \count($db->diff($latest)->differences),
            'calls' => \count(array_filter($db->calls(1000), static fn (array $call): bool => 0 === $call['simulated'])) ?: null,
            'faults' => \count($db->faults()) ?: null,
        ];
        $html = $twig->render($page.'.html.twig', $context + [
            'layout' => $this->embedded ? 'embedded.html.twig' : 'layout.html.twig',
            'locale' => $this->messages->locale,
            'page' => $page,
            'api' => $api,
            'definition' => $api->definition::class,
            'apis' => $this->testtrack->names(),
            'base' => $this->prefix.'/'.$api->name,
            'prefix' => $this->prefix,
            'snapshots' => $snapshots,
            'faults' => $db->faults(),
            'records_count' => $counts['data'],
            'changed_count' => $counts['compare'],
            'missing_count' => $counts['calls'] ?? 0,
        ]);

        return $this->embedded
            ? new JsonResponse(['page' => $page, 'api' => $api->name, 'apis' => $this->testtrack->names(), 'counts' => $counts, 'html' => $html], $status)
            : new Response($html, $status);
    }

    private function error(string $key, int $status): Response
    {
        return new Response($this->messages->get('error.'.$key), $status, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    private static function asset(string $file): Response
    {
        $type = self::TYPES[pathinfo($file, \PATHINFO_EXTENSION)] ?? null;
        $directories = [\dirname(__DIR__, 2).'/public', InstalledVersions::getInstallPath('sevj/switchyard-ui').'/public'];
        foreach ($directories as $directory) {
            $root = realpath($directory);
            $path = realpath($directory.'/'.$file);
            if (null !== $type && false !== $root && false !== $path && str_starts_with($path, $root.\DIRECTORY_SEPARATOR) && is_file($path)) {
                return new BinaryFileResponse($path, headers: ['Content-Type' => $type, 'Cache-Control' => 'no-cache']);
            }
        }

        return new Response('', 404);
    }

    /**
     * @param list<Record> $records
     *
     * @return list<string> the fields shown in the table: the first ones that hold a plain value
     */
    private static function columns(array $records): array
    {
        $columns = [];
        foreach (\array_slice($records, 0, 20) as $record) {
            foreach ($record->fields as $field => $value) {
                if (\is_scalar($value)) {
                    $columns[$field] = true;
                }
            }
        }

        return \array_slice(array_map(strval(...), array_keys($columns)), 0, self::COLUMNS);
    }

    private static function prettyBody(?string $body): string
    {
        return json_validate((string) $body) ? self::pretty(json_decode((string) $body)) : (string) $body;
    }

    private static function pretty(mixed $value): string
    {
        return json_encode([] === $value ? new \stdClass() : $value, \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
    }

    private static function text(Request $request, string $name): string
    {
        $value = ($request->isMethod('POST') ? $request->request->all() : $request->query->all())[$name] ?? '';

        return \is_string($value) ? trim($value) : '';
    }
}
