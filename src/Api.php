<?php

declare(strict_types=1);

namespace Testtrack;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Testtrack\Auth\Authentication;
use Testtrack\Fault\Fault;
use Testtrack\Storage\Database;
use Testtrack\Verify\Calls;

/**
 * What a definition fills in.
 */
final class Api
{
    private const int PAGE = 100;

    public private(set) ?Authentication $authentication = null;

    /** @var array<string, Collection> */
    public private(set) array $resources = [];

    /** @var array<string, Route> */
    private array $routes = [];

    /** @var array<string, \Closure(Database): void> */
    private array $seeds = [];

    /** @var array<string, \Closure(Calls): void> */
    private array $scenarios = [];

    /** @var list<Fact> */
    public private(set) array $facts = [];

    private ?ApiFormat $format = null;

    public function __construct(public readonly string $name, public readonly ApiDefinition $definition)
    {
        $definition->define($this);
    }

    public function auth(Authentication $authentication): void
    {
        $this->authentication = $authentication;
    }

    public function format(ApiFormat $format): void
    {
        $this->format = $format;
    }

    public function formatter(): ApiFormat
    {
        return $this->format ?? throw new \LogicException(\sprintf('%s must call $api->format().', $this->definition::class));
    }

    public function resource(string $name, string $path): Collection
    {
        return $this->resources[$name] = new Collection($name, $path);
    }

    /**
     * Any call a resource does not answer by itself. The last declaration of a route wins.
     *
     * @param \Closure(Request, Database, array<string, string>): Response $handler
     */
    public function route(string $method, string $path, \Closure $handler): void
    {
        $route = new Route($method, $path, $handler);
        $this->routes[$route->name()] = $route;
    }

    /**
     * A named data set.
     *
     * @param \Closure(Database): void $seed
     */
    public function seed(string $name, \Closure $seed): void
    {
        $this->seeds[$name] = $seed;
    }

    /**
     * @return list<string>
     */
    public function seeds(): array
    {
        return array_keys($this->seeds);
    }

    /**
     * Adds a data set's records to those already there, all of them or none.
     */
    public function load(string $seed, Database $db): void
    {
        $load = $this->seeds[$seed] ?? throw new \InvalidArgumentException(\sprintf('%s has no seed "%s". Known: %s.', $this->name, $seed, implode(', ', $this->seeds()) ?: 'none'));
        $db->useRules($this->resources);
        $db->transaction(static fn () => $load($db), origin: 'seed '.$seed);
    }

    /**
     * Calls to make on the simulated API and on the real one, to compare their answers (testtrack verify).
     *
     * @param \Closure(Calls): void $calls
     */
    public function addScenario(string $name, \Closure $calls): void
    {
        $this->scenarios[$name] = $calls;
    }

    /**
     * @return list<string>
     */
    public function scenarios(): array
    {
        return array_keys($this->scenarios);
    }

    /**
     * @return \Closure(Calls): void
     */
    public function scenario(string $name): \Closure
    {
        return $this->scenarios[$name] ?? throw new \InvalidArgumentException(\sprintf('%s has no scenario "%s". Known: %s.', $this->name, $name, implode(', ', $this->scenarios()) ?: 'none'));
    }

    /**
     * Says how a rule of the definition is known. The assumed ones are the questions to ask (testtrack facts).
     *
     * @param string|null $where a link, a file, a date, who said it
     */
    public function fact(Source $source, string $rule, ?string $where = null): void
    {
        $this->facts[] = new Fact($source, $rule, $where);
    }

    /**
     * @param string|null $on only this route, as "POST /contacts"; null for every call but those that give a token
     */
    public function addFault(Database $db, Fault $fault, int $times = 1, ?string $on = null): void
    {
        $routes = array_map(static fn (Route $route): string => $route->name(), $this->routes());
        if (null !== $on && !\in_array($on, $routes, true)) {
            throw new \InvalidArgumentException(\sprintf('No route "%s". Known: %s.', $on, implode(', ', $routes)));
        }
        $db->addFault($fault->kind, $on, max(1, $times), $fault->seconds);
    }

    /**
     * @return list<Route> declared routes first, so that they replace a resource's
     */
    public function routes(): array
    {
        $routes = array_values($this->routes);
        foreach ($this->resources as $resource) {
            foreach ($resource->operations as $operation => $method) {
                $path = \in_array($operation, ['list', 'create'], true) ? $resource->path : $resource->path.'/{id}';
                $routes[] = new Route($method, $path, $this->operation($operation, $resource->name));
            }
        }

        return [...$this->authentication?->routes() ?? [], ...$routes];
    }

    /**
     * @return \Closure(Request, Database, array<string, string>): Response
     */
    private function operation(string $operation, string $resource): \Closure
    {
        return function (Request $request, Database $db, array $parameters) use ($operation, $resource): Response {
            $records = $db->records($resource);
            $format = $this->formatter();
            /** @var array<string, string> $parameters */
            $id = $parameters['id'] ?? '';

            switch ($operation) {
                case 'list':
                    // Paging and filters differ with each API: a list that takes any is a route of its definition.
                    if ($request->query->count() > 0) {
                        throw new NotSimulated('listing '.$resource.' with the parameters '.implode(', ', $request->query->keys()));
                    }

                    return new JsonResponse($format->page($records->page(self::PAGE)));
                case 'create':
                    $record = $records->insert($format->read($request));

                    return new JsonResponse($format instanceof CreatedFormat ? $format->created($record) : $format->record($record), 201);
                case 'update':
                    return new JsonResponse($format->record($records->update($id, $format->read($request))));
                case 'delete':
                    $records->delete($id);

                    return new Response(status: 204);
                default:
                    return new JsonResponse($format->record($records->get($id)));
            }
        };
    }
}
