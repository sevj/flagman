<?php

declare(strict_types=1);

namespace Flagman\Tests\Fixtures;

use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;

/**
 * The test host with the suite users of switchyard-kit and HTTP basic sign-in.
 */
final class SecuredTestKernel extends TestKernel
{
    public function registerBundles(): iterable
    {
        yield from parent::registerBundles();
        yield new SecurityBundle();
    }

    public static function database(): string
    {
        return sys_get_temp_dir().'/flagman-tests/flagman-secured.sqlite';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        parent::configureContainer($container);

        $container->services()->get('flagman_test.connection')->args([['driver' => 'pdo_sqlite', 'path' => self::database()]]);
        $container->extension('switchyard', ['security' => ['enabled' => true, 'connection' => 'flagman_test.connection']]);
        $container->extension('security', [
            'password_hashers' => [PasswordAuthenticatedUserInterface::class => 'plaintext'],
            'providers' => ['suite' => ['id' => 'switchyard_kit.user_provider']],
            'firewalls' => ['main' => ['lazy' => true, 'provider' => 'suite', 'http_basic' => null]],
            'access_control' => [
                ['path' => '^/switchyard/flagman/acknowledge/', 'roles' => 'PUBLIC_ACCESS'],
                ['path' => '^/switchyard', 'roles' => 'IS_AUTHENTICATED_FULLY'],
            ],
        ]);
    }
}
