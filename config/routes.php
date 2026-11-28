<?php

declare(strict_types=1);

use Flagman\Dashboard\AccountController;
use Flagman\Dashboard\DashboardController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The back office, under the suite's prefix, and "My notifications" in the user area. Import it from the
 * application:
 *
 *     # config/routes/flagman.yaml
 *     flagman:
 *         resource: '@FlagmanBundle/config/routes.php'
 */
return static function (RoutingConfigurator $routes): void {
    $routes->import(DashboardController::class, 'attribute')->prefix('/switchyard/flagman');
    $routes->import(AccountController::class, 'attribute')->prefix('/switchyard/me');

    $routes->import('.', 'switchyard_ui')->prefix('/switchyard/flagman');
};
