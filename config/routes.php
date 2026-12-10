<?php

declare(strict_types=1);

use Flagman\Dashboard\AccountController;
use Flagman\Dashboard\DashboardController;
use Flagman\Dashboard\DigestController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The back office, under the suite's prefix, and "My notifications" in the user area. Import it from the
 * application:
 *
 *     # config/routes/flagman.yaml
 *     flagman:
 *         resource: '@FlagmanBundle/config/routes.php'
 */
// Every route carries the suite's zone and the product's name (switchyard docs/design/suite.md).
return static function (RoutingConfigurator $routes): void {
    $routes->import(DashboardController::class, 'attribute')->prefix('/switchyard/flagman')->defaults(['_zone' => 'Switchyard', '_subzone' => 'Flagman']);
    $routes->import(AccountController::class, 'attribute')->prefix('/switchyard/me')->defaults(['_zone' => 'Switchyard', '_subzone' => 'Flagman']);
    $routes->import(DigestController::class, 'attribute')->prefix('/switchyard/flagman')->defaults(['_zone' => 'Switchyard', '_subzone' => 'Flagman']);

    $routes->import('.', 'switchyard_ui')->prefix('/switchyard/flagman')->defaults(['_zone' => 'Switchyard', '_subzone' => 'Flagman']);
};
