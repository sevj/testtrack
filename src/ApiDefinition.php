<?php

declare(strict_types=1);

namespace Testtrack;

/**
 * What is peculiar to one API: its authentication, its format, its resources and their rules.
 */
interface ApiDefinition
{
    public function define(Api $api): void;
}
