<?php

declare(strict_types=1);

namespace Flagman\Tests\Functional;

use Flagman\Alert\AlertStoreInterface;
use Flagman\Evaluation\FlagmanTasks;
use Flagman\Rule\Recipients;
use Flagman\Rule\Rule;
use Flagman\Rule\RuleStoreInterface;
use Flagman\Signal\AlertTypeCatalog;
use Flagman\Storage\DbalStorage;
use Flagman\Tests\Fixtures\CausedProviders;
use Flagman\Tests\Fixtures\TestKernel;
use Switchyard\Contracts\Correlation\CausedObjectsProviderInterface;
use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Contracts\Signal\Severity;
use Switchyard\Contracts\Signal\SignalEvent;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

final class SignalFlowTest extends KernelTestCase
{
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    protected function setUp(): void
    {
        @unlink(TestKernel::database());
        self::bootKernel();
        $tester = $this->command('flagman:setup');
        $tester->execute([]);
        $tester->assertCommandIsSuccessful();
    }

    private function command(string $name): CommandTester
    {
        $kernel = self::$kernel;
        \assert(null !== $kernel);

        return new CommandTester((new Application($kernel))->find($name));
    }

    public function testAnEventDispatchedByAProductOpensAnAlert(): void
    {
        $container = self::getContainer();
        $rules = $container->get(RuleStoreInterface::class);
        \assert($rules instanceof RuleStoreInterface);
        $rules->saveRule(new Rule(null, 'Workflow failures', 'fake.run.failed', Severity::Critical, new Recipients(channels: ['ops_teams'])));

        $dispatcher = $container->get(EventDispatcherInterface::class);
        \assert($dispatcher instanceof EventDispatcherInterface);
        $dispatcher->dispatch(new SignalEvent('fake.run.failed', new ObjectReference('fake', 'workflow', 'orders_sync'), 'step push_erp failed', ['workflow' => 'orders_sync']));

        $alerts = $container->get(AlertStoreInterface::class);
        \assert($alerts instanceof AlertStoreInterface);
        $open = $alerts->openAlerts();
        self::assertCount(1, $open);
        self::assertSame('fake', $open[0]->product);
        self::assertSame('fake:workflow:orders_sync', $open[0]->subject);
    }

    public function testTheAlertAnObjectRaisedIsListedForItsPage(): void
    {
        $container = self::getContainer();
        $rules = $container->get(RuleStoreInterface::class);
        \assert($rules instanceof RuleStoreInterface);
        $rules->saveRule(new Rule(null, 'Workflow failures', 'fake.run.failed', Severity::Critical, new Recipients(channels: ['ops_teams'])));
        $dispatcher = $container->get(EventDispatcherInterface::class);
        \assert($dispatcher instanceof EventDispatcherInterface);
        $step = new ObjectReference('fake', 'step', '42/push_erp');
        $dispatcher->dispatch(new SignalEvent('fake.run.failed', $step, 'step push_erp failed', ['workflow' => 'orders_sync']));

        $providers = $container->get(CausedProviders::class);
        \assert($providers instanceof CausedProviders);
        $caused = [];
        foreach ($providers->providers as $provider) {
            self::assertInstanceOf(CausedObjectsProviderInterface::class, $provider);
            $caused = [...$caused, ...$provider->causedBy($step)];
        }

        $alerts = $container->get(AlertStoreInterface::class);
        \assert($alerts instanceof AlertStoreInterface);
        self::assertSame(['flagman:alert:'.$alerts->openAlerts()[0]->id], array_map('strval', $caused));
    }

    public function testTheCatalogListsTheTypesOfTheProducts(): void
    {
        $catalog = self::getContainer()->get(AlertTypeCatalog::class);
        \assert($catalog instanceof AlertTypeCatalog);

        self::assertNotNull($catalog->get('fake.endpoint.error_rate'));
    }

    public function testTheEvaluateCommandBeatsAndHeadwayGetsItsTasks(): void
    {
        $tester = $this->command('flagman:evaluate');
        $tester->execute([]);
        $tester->assertCommandIsSuccessful();

        $storage = self::getContainer()->get(DbalStorage::class);
        \assert($storage instanceof DbalStorage);
        self::assertNotNull($storage->lastBeat());
        self::assertSame(['flagman.evaluate', 'flagman.prune'], array_map(static fn ($task) => $task->id, (new FlagmanTasks())->recurringTasks()));
    }

    public function testARuleIsCreatedFromTheConsoleOnce(): void
    {
        $tester = $this->command('flagman:rule:create');
        $tester->execute(['type' => 'fake.run.failed', 'name' => 'Orders failing', '--filter' => ['workflow=orders_sync'], '--count' => '2', '--channel' => ['ops_teams'], '--if-missing' => true]);
        $tester->assertCommandIsSuccessful();
        $tester->execute(['type' => 'fake.run.failed', 'name' => 'Orders failing', '--if-missing' => true]);
        $tester->assertCommandIsSuccessful();

        $rules = self::getContainer()->get(RuleStoreInterface::class);
        \assert($rules instanceof RuleStoreInterface);
        $all = $rules->allRules();
        self::assertCount(1, $all);
        self::assertSame(['workflow' => ['orders_sync']], $all[0]->filters);
        self::assertSame(2, $all[0]->count);
        self::assertSame(Severity::Warning, $all[0]->severity, 'the severity the product suggests');
        self::assertSame(['ops_teams'], $all[0]->recipients->channels);

        $tester->execute(['type' => 'nobody.reports.this', 'name' => 'x']);
        self::assertSame(1, $tester->getStatusCode());
    }

    public function testATestMessageGoesThroughTheNotifierTransport(): void
    {
        $tester = $this->command('flagman:channel:test');
        $tester->execute(['channel' => 'ops_teams']);

        $tester->assertCommandIsSuccessful();
    }
}
