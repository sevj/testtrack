<?php

declare(strict_types=1);

namespace Testtrack\Bridge;

use Switchyard\Kit\Navigation\NavigationProviderInterface;
use Switchyard\Kit\Navigation\NavItem;
use Switchyard\Kit\Navigation\NavSection;
use Switchyard\Kit\Navigation\Tone;

/**
 * The menu of the API being looked at. Its counters come with the page: the menu asks Testtrack nothing.
 *
 * @internal
 */
final class TesttrackNavigation implements NavigationProviderInterface
{
    private const array PAGES = [
        'data' => ['table', null],
        'compare' => ['swap', null],
        'calls' => ['list', Tone::Warning],
        'faults' => ['alert', Tone::Bad],
    ];

    private ?string $api = null;

    /** @var array<string, int|null> */
    private array $counts = [];

    /**
     * @param array<string, int|null> $counts
     */
    public function show(string $api, array $counts): void
    {
        $this->api = $api;
        $this->counts = $counts;
    }

    public function reset(): void
    {
        $this->api = null;
        $this->counts = [];
    }

    public function product(): string
    {
        return 'testtrack';
    }

    public function sections(): array
    {
        if (null === $this->api) {
            return [];
        }

        $items = [];
        foreach (self::PAGES as $page => [$icon, $tone]) {
            $items[] = new NavItem(
                'nav.'.$page,
                'testtrack_page',
                ['api' => $this->api, 'page' => $page],
                $icon,
                domain: 'testtrack',
                active: static fn (string $route, array $parameters): bool => $page === ($parameters['page'] ?? null),
                counter: $this->counts[$page] ?? null,
                counterTone: $tone,
            );
        }

        return [new NavSection($items)];
    }
}
