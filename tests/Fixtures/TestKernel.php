<?php

declare(strict_types=1);

namespace Flagman\Tests\Fixtures;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Flagman\FlagmanBundle;
use Psr\Log\NullLogger;
use Switchyard\Kit\SwitchyardKitBundle;
use Switchyard\Ui\SwitchyardUiBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

class TestKernel extends Kernel
{
    use MicroKernelTrait;

    private mixed $exceptionHandlerBeforeBoot = null;

    private bool $restoresExceptionHandler = false;

    public function boot(): void
    {
        if (!$this->booted) {
            $this->exceptionHandlerBeforeBoot = self::currentExceptionHandler();
            $this->restoresExceptionHandler = true;
        }

        parent::boot();
    }

    public function shutdown(): void
    {
        parent::shutdown();

        if (!$this->restoresExceptionHandler) {
            return;
        }

        $this->restoresExceptionHandler = false;
        for ($i = 0; $i < 5 && self::currentExceptionHandler() !== $this->exceptionHandlerBeforeBoot; ++$i) {
            restore_exception_handler();
        }
    }

    private static function currentExceptionHandler(): mixed
    {
        $handler = set_exception_handler(null);
        restore_exception_handler();

        return $handler;
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new TwigBundle();
        yield new SwitchyardUiBundle();
        yield new SwitchyardKitBundle();
        yield new FlagmanBundle();
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/flagman-tests/cache/'.$this->environment.'/'.static::class;
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/flagman-tests/log';
    }

    public static function database(): string
    {
        return sys_get_temp_dir().'/flagman-tests/flagman.sqlite';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'test' => true,
            'secret' => 'test',
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'router' => ['utf8' => true, 'default_uri' => 'https://ops.example.test'],
            'default_locale' => 'en',
        ]);
        $container->extension('twig', ['strict_variables' => true]);
        $container->extension('flagman', [
            'connection' => 'flagman_test.connection',
            'channels' => ['ops_teams' => 'null://null'],
        ]);

        $container->services()
            ->set('flagman_test.connection', Connection::class)
            ->factory([DriverManager::class, 'getConnection'])
            ->args([['driver' => 'pdo_sqlite', 'path' => self::database()]])
            ->public();
        $container->services()->set('logger', NullLogger::class);
        $container->services()->set(FakeProduct::class)->autoconfigure()->public();
        $container->services()->set(CausedProviders::class)->args([tagged_iterator('switchyard.caused_objects_provider')])->public();
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import(\dirname(__DIR__, 2).'/config/routes.php');
        $routes->import('.', 'switchyard');
    }
}
