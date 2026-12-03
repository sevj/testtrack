<?php

declare(strict_types=1);

namespace Testtrack\Auth;

use Symfony\Component\HttpFoundation\Request;
use Testtrack\ApiError;
use Testtrack\Route;
use Testtrack\Storage\Database;

interface Authentication
{
    /**
     * @throws ApiError when the credentials are refused
     */
    public function check(Request $request, Database $db): void;

    /**
     * @return list<Route> the calls that give credentials
     */
    public function routes(): array;

    /**
     * Makes the credentials given so far stop working. Static ones cannot.
     */
    public function revoke(Database $db): void;
}
