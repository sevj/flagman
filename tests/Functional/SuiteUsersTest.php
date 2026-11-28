<?php

declare(strict_types=1);

namespace Flagman\Tests\Functional;

use Flagman\Alert\AlertStoreInterface;
use Flagman\Evaluation\Evaluator;
use Flagman\Notification\AcknowledgeLinks;
use Flagman\Notification\RecipientResolver;
use Flagman\Notification\UserDirectoryInterface;
use Flagman\Rule\Recipients;
use Flagman\Rule\Rule;
use Flagman\Rule\RuleStoreInterface;
use Flagman\Storage\DbalStorage;
use Flagman\Tests\Fixtures\SecuredTestKernel;
use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Contracts\Signal\Severity;
use Switchyard\Contracts\Signal\SignalEvent;
use Switchyard\Kit\User\AccessLevel;
use Switchyard\Kit\User\UserManager;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class SuiteUsersTest extends WebTestCase
{
    private KernelBrowser $browser;

    protected static function getKernelClass(): string
    {
        return SecuredTestKernel::class;
    }

    protected function setUp(): void
    {
        @unlink(SecuredTestKernel::database());
        $this->browser = self::createClient();
        $storage = self::getContainer()->get(DbalStorage::class);
        \assert($storage instanceof DbalStorage);
        $storage->setup();

        $users = self::getContainer()->get(UserManager::class);
        \assert($users instanceof UserManager);
        $users->setup();
        $users->create('admin@demo.test', 'secret-admin', suiteAdmin: true);
        $users->create('ops@demo.test', 'secret-ops', access: ['fake' => AccessLevel::Operator, 'flagman' => AccessLevel::Operator]);
        $users->create('viewer@demo.test', 'secret-viewer', access: ['fake' => AccessLevel::Viewer, 'flagman' => AccessLevel::Viewer]);
        $users->create('gone@demo.test', 'secret-gone', access: ['fake' => AccessLevel::Operator], enabled: false);
    }

    public function testRolesResolveToTheEnabledSuiteUsers(): void
    {
        $resolver = self::getContainer()->get(RecipientResolver::class);
        \assert($resolver instanceof RecipientResolver);
        $emails = static fn (Recipients $recipients): array => array_map(static fn ($person) => $person->email, $resolver->people($recipients));

        self::assertSame(['admin@demo.test'], $emails(new Recipients(roles: ['suite_admin'])));
        self::assertSame(['admin@demo.test', 'ops@demo.test'], $emails(new Recipients(roles: ['fake:operator'])));
        self::assertSame(['admin@demo.test', 'ops@demo.test', 'viewer@demo.test'], $emails(new Recipients(roles: ['fake:viewer'])));
        self::assertSame(['viewer@demo.test', 'partner@example.com'], $emails(new Recipients(users: ['viewer@demo.test', 'gone@demo.test'], emails: ['partner@example.com'])));

        $directory = self::getContainer()->get(UserDirectoryInterface::class);
        \assert($directory instanceof UserDirectoryInterface);
        self::assertTrue($resolver->people(new Recipients(users: ['ops@demo.test']))[0]->user, 'a named user has preferences');
        self::assertCount(3, $directory->all());
    }

    public function testAViewerReadsButCannotEditAnOperatorCannotEditRules(): void
    {
        $rules = self::getContainer()->get(RuleStoreInterface::class);
        \assert($rules instanceof RuleStoreInterface);
        $rule = $rules->saveRule(new Rule(null, 'Workflow failures', 'fake.run.failed', Severity::Warning, new Recipients(roles: ['suite_admin'])));

        $this->browser->request('GET', '/switchyard/flagman/alerts', server: ['PHP_AUTH_USER' => 'viewer@demo.test', 'PHP_AUTH_PW' => 'secret-viewer']);
        self::assertResponseIsSuccessful();
        $this->browser->request('GET', '/switchyard/flagman/rules/new', server: ['PHP_AUTH_USER' => 'ops@demo.test', 'PHP_AUTH_PW' => 'secret-ops']);
        self::assertResponseStatusCodeSame(403);
        $this->browser->request('GET', '/switchyard/flagman/rules/'.$rule->id, server: ['PHP_AUTH_USER' => 'ops@demo.test', 'PHP_AUTH_PW' => 'secret-ops']);
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('Save the rule', (string) $this->browser->getResponse()->getContent(), 'read-only for an operator');
        $this->browser->request('GET', '/switchyard/flagman/rules/new', server: ['PHP_AUTH_USER' => 'admin@demo.test', 'PHP_AUTH_PW' => 'secret-admin']);
        self::assertResponseIsSuccessful();
    }

    public function testTheAcknowledgeLinkOfAnEmailNeedsNoSignIn(): void
    {
        $rules = self::getContainer()->get(RuleStoreInterface::class);
        \assert($rules instanceof RuleStoreInterface);
        $rules->saveRule(new Rule(null, 'Workflow failures', 'fake.run.failed', Severity::Critical, new Recipients(roles: ['suite_admin'])));
        $evaluator = self::getContainer()->get(Evaluator::class);
        \assert($evaluator instanceof Evaluator);
        $evaluator->onEvent(new SignalEvent('fake.run.failed', new ObjectReference('fake', 'workflow', 'stock'), 'failed', ['workflow' => 'stock']));
        $alerts = self::getContainer()->get(AlertStoreInterface::class);
        \assert($alerts instanceof AlertStoreInterface);
        $alert = $alerts->openAlerts()[0] ?? self::fail('no alert opened');
        \assert(null !== $alert->id);
        $links = self::getContainer()->get(AcknowledgeLinks::class);
        \assert($links instanceof AcknowledgeLinks);

        $this->browser->request('GET', '/switchyard/flagman/alerts/'.$alert->id);
        self::assertResponseStatusCodeSame(401, 'the back office still needs a sign-in');

        $crawler = $this->browser->request('GET', $links->for($alert->id, 'admin@demo.test', new \DateTimeImmutable()) ?? self::fail('no link'));
        self::assertResponseIsSuccessful();
        $this->browser->submit($crawler->selectButton('Acknowledge as admin@demo.test')->form());
        self::assertResponseIsSuccessful();
        self::assertSame('admin@demo.test', $alerts->openAlerts()[0]->acknowledgedBy);
    }

    public function testEachUserChoosesTheirNotifications(): void
    {
        $server = ['PHP_AUTH_USER' => 'ops@demo.test', 'PHP_AUTH_PW' => 'secret-ops'];
        $crawler = $this->browser->request('GET', '/switchyard/me/notifications', server: $server);
        self::assertResponseIsSuccessful();
        $form = $crawler->selectButton('Save')->form(['minimum' => 'critical']);
        $this->browser->submit($form, [], $server);
        self::assertResponseRedirects();

        $storage = self::getContainer()->get(DbalStorage::class);
        \assert($storage instanceof DbalStorage);
        self::assertSame(Severity::Critical, $storage->preferenceOf('ops@demo.test')->minimum);
        self::assertSame(Severity::Info, $storage->preferenceOf('viewer@demo.test')->minimum);
    }
}
