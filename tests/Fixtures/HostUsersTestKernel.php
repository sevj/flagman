<?php

declare(strict_types=1);

namespace Flagman\Tests\Fixtures;

use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;

/**
 * A host that signs its own users in: the suite's users, and the routes that go with them, are off.
 */
final class HostUsersTestKernel extends TestKernel
{
    public function registerBundles(): iterable
    {
        yield from parent::registerBundles();
        yield new SecurityBundle();
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        parent::configureContainer($container);

        $container->extension('security', [
            'password_hashers' => [PasswordAuthenticatedUserInterface::class => 'plaintext'],
            'providers' => ['host' => ['memory' => ['users' => ['host@demo.test' => ['password' => 'secret', 'roles' => ['ROLE_USER']]]]]],
            'firewalls' => ['main' => ['lazy' => true, 'provider' => 'host', 'http_basic' => null]],
            'access_control' => [['path' => '^/switchyard', 'roles' => 'IS_AUTHENTICATED_FULLY']],
        ]);
    }
}
