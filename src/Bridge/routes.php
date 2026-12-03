<?php

declare(strict_types=1);

use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Testtrack\Bridge\TesttrackController;

/*
 * The pages in the back office, under the suite's prefix. Import it from the application, for development only:
 *
 *     # config/routes/testtrack.yaml
 *     when@dev:
 *         testtrack:
 *             resource: '@TesttrackBundle/routes.php'
 */
return static function (RoutingConfigurator $routes): void {
    $routes->import('.', 'switchyard_ui')->prefix('/switchyard/testtrack');
    $routes->import(TesttrackController::class, 'attribute')->prefix('/switchyard/testtrack', false);
};
