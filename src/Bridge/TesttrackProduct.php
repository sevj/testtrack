<?php

declare(strict_types=1);

namespace Testtrack\Bridge;

use Composer\InstalledVersions;
use Switchyard\Kit\Product\DevelopmentProductInterface;

/**
 * @internal
 */
final readonly class TesttrackProduct implements DevelopmentProductInterface
{
    public function id(): string
    {
        return 'testtrack';
    }

    public function name(): string
    {
        return 'Testtrack';
    }

    public function version(): string
    {
        return InstalledVersions::isInstalled('sevj/testtrack') ? (InstalledVersions::getPrettyVersion('sevj/testtrack') ?? 'dev') : 'dev';
    }

    public function homeRoute(): string
    {
        return 'testtrack_home';
    }

    public function mark(): string
    {
        return '<svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 17h20" style="fill: none; stroke: var(--sy-text); stroke-width: 2.2"></path><path d="M5 17c0-13 14-13 14 0" style="fill: none; stroke: var(--sy-accent); stroke-width: 2.2"></path></svg>';
    }

    public function tagline(): ?string
    {
        return null;
    }
}
