<?php

declare(strict_types=1);

namespace Flagman\Tests\Functional;

use Flagman\Alert\Alert;
use Flagman\Alert\AlertFilter;
use Flagman\Alert\AlertState;
use Flagman\Notification\Delivery;
use Flagman\Notification\DeliveryStatus;
use Flagman\Notification\Reason;
use Flagman\Rule\Recipients;
use Flagman\Rule\Rule;
use Flagman\Storage\DbalStorage;
use Flagman\Tests\Fixtures\TestKernel;
use Switchyard\Contracts\Signal\Severity;
use Switchyard\Contracts\Signal\SignalKind;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;

final class CommandsTest extends KernelTestCase
{
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    protected function setUp(): void
    {
        @unlink(TestKernel::database());
        self::bootKernel();
        $this->command('flagman:setup')->execute([]);
    }

    public function testSetupSaysWhenTheTablesAreUpToDate(): void
    {
        $setup = $this->command('flagman:setup');

        self::assertSame(Command::SUCCESS, $setup->execute([]));
        self::assertStringContainsString('The Flagman tables are up to date.', $setup->getDisplay());
        self::assertSame(Command::SUCCESS, $setup->execute(['--dump-sql' => true]));
        self::assertStringContainsString('up to date', $setup->getDisplay());
    }

    public function testPruneDeletesTheAlertsResolvedBeforeTheRetentionAndSaysHowMany(): void
    {
        $storage = $this->storage();
        $rule = (int) $storage->saveRule(new Rule(null, 'Workflow failures', 'fake.run.failed', Severity::Warning, new Recipients(emails: ['ops@ember.test'])))->id;
        $now = new \DateTimeImmutable();
        foreach (['-40 days' => 'old', '-2 days' => 'recent'] as $when => $workflow) {
            $alert = $storage->insertAlert(new Alert(null, $rule, $rule.'|'.$workflow, 'fake.run.failed', SignalKind::Event, 'fake', 'fake:workflow:'.$workflow, Severity::Warning, AlertState::Open, 1, 'failed', $now->modify($when), $now->modify($when), $now->modify($when)));
            self::assertNotNull($alert);
            $storage->updateAlert($alert->resolve($now->modify($when), null));
        }

        $prune = $this->command('flagman:prune');

        self::assertSame(Command::SUCCESS, $prune->execute(['--days' => '30']));
        self::assertStringContainsString('1 resolved alert and 0 test deliveries deleted.', $prune->getDisplay());
        self::assertCount(1, $storage->searchAlerts(new AlertFilter(open: false, resolvedSince: $now->modify('-1 year'))));
    }

    public function testTestingAChannelThatIsNotConfiguredOrAnEmailTheMailerRefusesFailsWithTheReason(): void
    {
        $test = $this->command('flagman:channel:test');

        self::assertSame(Command::FAILURE, $test->execute(['channel' => 'ops_slack']));
        self::assertStringContainsString('Configured: ops_teams.', $test->getDisplay());

        self::assertSame(Command::FAILURE, $test->execute(['channel' => 'email:ops@ember.test']));
        self::assertStringContainsString('"From"', $test->getDisplay(), 'no sender configured: the mailer says why');
    }

    public function testARuleWithAWrongSeverityIsRefusedAndOneWithoutRecipientGoesToTheSuiteAdmins(): void
    {
        $create = $this->command('flagman:rule:create');

        self::assertSame(Command::FAILURE, $create->execute(['type' => 'fake.run.failed', 'name' => 'Broken', '--severity' => 'urgent']));
        self::assertSame(Command::SUCCESS, $create->execute(['type' => 'fake.run.failed', 'name' => 'Everyone']));

        $rules = $this->storage()->allRules();
        self::assertCount(1, $rules);
        self::assertSame([Recipients::SUITE_ADMIN], $rules[0]->recipients->roles);
    }

    public function testEvaluateTriesTheDueSendsAgainAndSaysSoWhenVerbose(): void
    {
        $this->storage()->recordDelivery(new Delivery(null, new \DateTimeImmutable('-5 minutes'), Reason::Opened, 'ops_teams', 'ops_teams', DeliveryStatus::Retrying, 1, 'timeout', new \DateTimeImmutable('-1 minute')));

        $evaluate = $this->command('flagman:evaluate');

        self::assertSame(Command::SUCCESS, $evaluate->execute([], ['verbosity' => OutputInterface::VERBOSITY_VERBOSE]));
        self::assertStringContainsString('Evaluated, 1 send(s) tried again.', $evaluate->getDisplay());
        self::assertSame(Command::SUCCESS, $evaluate->execute([], ['verbosity' => OutputInterface::VERBOSITY_VERBOSE]));
        self::assertStringContainsString('Evaluated.', $evaluate->getDisplay());
    }

    private function command(string $name): CommandTester
    {
        $kernel = self::$kernel;
        \assert(null !== $kernel);

        return new CommandTester((new Application($kernel))->find($name));
    }

    private function storage(): DbalStorage
    {
        $storage = self::getContainer()->get(DbalStorage::class);
        \assert($storage instanceof DbalStorage);

        return $storage;
    }
}
