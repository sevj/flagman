<?php

declare(strict_types=1);

namespace Flagman\Tests\Functional;

use Flagman\Alert\AlertStoreInterface;
use Flagman\Alert\OpenCounts;
use Flagman\Alert\Silence;
use Flagman\Alert\Silences;
use Flagman\Alert\SilenceScope;
use Flagman\Alert\SilenceStoreInterface;
use Flagman\Dashboard\Suite\FlagmanHealth;
use Flagman\Dashboard\Suite\FlagmanHealthDetails;
use Flagman\Evaluation\Evaluator;
use Flagman\Evaluation\TickLogInterface;
use Flagman\Mcp\GetAlertTool;
use Flagman\Mcp\ListAlertsTool;
use Flagman\Mcp\ListSilencesTool;
use Flagman\Notification\AcknowledgeLinks;
use Flagman\Rule\Recipients;
use Flagman\Rule\Rule;
use Flagman\Rule\RuleStoreInterface;
use Flagman\Storage\DbalStorage;
use Flagman\Tests\Fixtures\TestKernel;
use Switchyard\Contracts\Reference\ObjectReference;
use Switchyard\Contracts\Signal\Severity;
use Switchyard\Contracts\Signal\SignalEvent;
use Switchyard\Kit\Mcp\AgentToolArguments;
use Switchyard\Kit\Mcp\AgentToolContext;
use Switchyard\Kit\Mcp\AgentToolFailure;
use Switchyard\Kit\Mcp\AgentToolInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final class DashboardTest extends WebTestCase
{
    private KernelBrowser $browser;

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    protected function setUp(): void
    {
        @unlink(TestKernel::database());
        $this->browser = self::createClient();
        $storage = self::getContainer()->get(DbalStorage::class);
        \assert($storage instanceof DbalStorage);
        $storage->setup();
    }

    public function testEveryScreenRendersWithItsData(): void
    {
        $rule = $this->rules()->saveRule(new Rule(null, 'Workflow failures', 'fake.run.failed', Severity::Critical, new Recipients(emails: ['ops@demo.test'], channels: ['ops_teams']), ['workflow' => ['orders_sync']]));
        $this->evaluator()->onEvent(new SignalEvent('fake.run.failed', new ObjectReference('fake', 'workflow', 'orders_sync'), 'step push_erp failed: ERP timeout', ['workflow' => 'orders_sync']));
        $alert = $this->alerts()->openAlerts()[0] ?? self::fail('no alert opened');

        $alerts = $this->page('/switchyard/flagman/alerts');
        self::assertStringContainsString('Workflow failures', $alerts);
        self::assertStringContainsString('step push_erp failed: ERP timeout', $alerts);
        self::assertStringContainsString('CRITICAL', $alerts);
        self::assertMatchesRegularExpression('#<link rel="icon" type="image/svg\+xml" href="[^"]*/flagman/favicon\.svg#', $alerts);

        $page = $this->page('/switchyard/flagman/alerts/'.$alert->id);
        self::assertStringContainsString('fake:workflow:orders_sync', $page);
        self::assertStringContainsString('ops@demo.test', $page, 'the notifications sent');
        self::assertStringContainsString('Acknowledge', $page);

        $rules = $this->page('/switchyard/flagman/rules');
        self::assertStringContainsString('Workflow failures', $rules);
        self::assertStringContainsString('Suggestions', $rules);
        self::assertStringContainsString('fake.worker.none', $rules, 'a type no rule watches is suggested');

        $editor = $this->page('/switchyard/flagman/rules/'.$rule->id);
        self::assertStringContainsString('In words', $editor);
        self::assertStringContainsString('orders_sync', $editor);
        self::assertStringContainsString('role="tab"', $editor, 'an open rule has tabs');
        self::assertStringContainsString('/rules/'.$rule->id.'/alerts', $editor);

        $ruleAlerts = $this->page('/switchyard/flagman/rules/'.$rule->id.'/alerts');
        self::assertStringContainsString('/switchyard/flagman/alerts/'.$alert->id, $ruleAlerts, 'the alerts tab lists what the rule opened');
        self::assertStringContainsString('data-refresh-region="rows"', $ruleAlerts);
        self::assertStringContainsString('data-refresh', $this->page('/switchyard/flagman/alerts'), 'the alerts list is live');

        $home = $this->page('/switchyard/flagman/');
        self::assertSame(3, substr_count($home, 'data-refresh-region="home-'), 'the home page is live, its live indicator out of what it refreshes');
        self::assertStringContainsString('<a class="sy-feed-row" href="/switchyard/flagman/alerts/'.$alert->id.'"><span class="sy-dot bad" aria-hidden="true"></span><span><b>Workflow failures</b><span class="what" title="step push_erp failed: ERP timeout">step push_erp failed: ERP timeout</span>', $home, 'an open alert links to it, in the tone of its severity');
        self::assertStringContainsString('<b>Evaluation</b>', $home, 'an evaluation that never ran is a problem too');
        self::assertStringContainsString('<h1 class="bad">Two alerts.</h1>', $home);
        self::assertStringContainsString('One alert opened today.', $home);
        self::assertStringContainsString('aria-label="One alert opened since midnight, 1 critical."', $home, 'the day hour by hour, the critical ones in red');
        self::assertStringContainsString('<a class="sy-feed-more" href="/switchyard/flagman/alerts">See the 2 open alerts →</a>', $home);
        self::assertStringContainsString('<span class="what" title="Alert opened · step push_erp failed: ERP timeout">', $home, 'right now, the latest event of each alert');
        self::assertStringNotContainsString('sy-kpi', $home, 'no figures grid on the home page');
        self::assertStringNotContainsString('/acknowledge', $home, 'no action from the home page');
        self::assertStringNotContainsString('/resolve', $home);

        $types = $this->page('/switchyard/flagman/rules/new');
        self::assertStringContainsString('rules/new?type=fake.run.failed', $types);
        self::assertStringNotContainsString('class="sub"', $types, 'no descriptive line under the title');
        self::assertStringContainsString('name="threshold"', $this->page('/switchyard/flagman/rules/new?type=fake.endpoint.error_rate'));
        self::assertStringContainsString('New silence', $this->page('/switchyard/flagman/silences?alert='.$alert->id));
        self::assertStringContainsString('ops_teams', $this->page('/switchyard/flagman/channels'));
        $this->browser->request('GET', '/switchyard/flagman/health');
        self::assertResponseRedirects('/switchyard#flagman', 301, 'the health page moved to the suite\'s general page');
        self::assertDoesNotMatchRegularExpression('#class="sy-nav[^"]*" href="/switchyard/flagman/health"#', $home, 'no Health item in the menu');

        $health = self::getContainer()->get(FlagmanHealth::class);
        \assert($health instanceof FlagmanHealth);
        $checks = [];
        foreach ($health->checks() as $check) {
            $checks[$check->id] = $check;
        }
        self::assertSame('evaluation', $checks['tick']->label);
        self::assertSame('Notifications link to https://ops.example.test.', $checks['links']->detail, 'framework.router.default_uri is what links are built on');
        self::assertSame('/switchyard/flagman/channels', $checks['channels']->url, 'a check about channels leads to them');

        $ticks = self::getContainer()->get(TickLogInterface::class);
        $translator = self::getContainer()->get('translator');
        \assert($ticks instanceof TickLogInterface && $translator instanceof TranslatorInterface);
        $details = new FlagmanHealthDetails(new OpenCounts($this->alerts()), $ticks, new MockClock(), $translator);
        self::assertSame(['1 open alert', 'never evaluated'], $details->headline());
        self::assertSame(['evaluation', 'who watches the watcher'], array_map(static fn ($fact): string => $fact->label, $details->facts()));
    }

    public function testTheCalmHomePageTellsTheLatestEvents(): void
    {
        $this->evaluating();
        self::assertStringContainsString('<h1>Nothing watched.</h1>', $this->page('/switchyard/flagman/'), 'no rule yet');

        $this->rules()->saveRule(new Rule(null, 'Workflow failures', 'fake.run.failed', Severity::Critical, new Recipients(emails: ['ops@demo.test'])));
        $this->evaluator()->onEvent(new SignalEvent('fake.run.failed', new ObjectReference('fake', 'workflow', 'orders_sync'), 'step push_erp failed: ERP timeout', ['workflow' => 'orders_sync']));
        $alert = $this->alerts()->openAlerts()[0] ?? self::fail('no alert opened');

        $this->evaluator()->acknowledge($alert, 'ops@demo.test', null);
        $home = $this->page('/switchyard/flagman/');
        self::assertStringContainsString('<h1>Nothing to report.</h1>', $home, 'an alert someone took is not to handle');
        self::assertStringContainsString('Nothing to handle. The open alert is taken by someone or silenced.', $home);
        self::assertStringContainsString('<span class="sy-dot waiting" aria-hidden="true"></span><span><b>Workflow failures</b><span class="what" title="Acknowledged · ops@demo.test · step push_erp failed: ERP timeout">', $home);

        $this->evaluator()->resolveByHand($this->alerts()->alert((int) $alert->id) ?? self::fail('alert gone'), 'ops@demo.test');
        $home = $this->page('/switchyard/flagman/');
        self::assertStringContainsString('No open alert with nobody on it. One alert opened today.', $home);
        self::assertStringContainsString('<a class="sy-feed-row" href="/switchyard/flagman/alerts/'.$alert->id.'"><span class="sy-dot ok" aria-hidden="true"></span><span><b>Workflow failures</b><span class="what" title="Resolved · ops@demo.test · step push_erp failed: ERP timeout">', $home, 'the alert resolved last');
    }

    private function evaluating(): void
    {
        $storage = self::getContainer()->get(DbalStorage::class);
        \assert($storage instanceof DbalStorage);
        $storage->beat(new \DateTimeImmutable());
    }

    public function testARuleIsCreatedFromASuggestion(): void
    {
        $crawler = $this->browser->request('GET', '/switchyard/flagman/rules/new?type=fake.endpoint.error_rate');
        $form = $crawler->selectButton('Save the rule')->form();
        $form['threshold'] = '10';
        $form['duration'] = '2';
        $this->browser->submit($form);

        self::assertResponseRedirects();
        $rules = $this->rules()->allRules();
        self::assertCount(1, $rules);
        self::assertSame(10.0, $rules[0]->threshold);
        self::assertSame(120, $rules[0]->duration);
        self::assertSame(['suite_admin'], $rules[0]->recipients->roles, 'a suggestion goes to the suite admins');
    }

    public function testAProductLinkPrefillsTheRuleWithItsObject(): void
    {
        $editor = $this->page('/switchyard/flagman/rules/new?type=fake.run.failed&filters[workflow]=orders_sync&filters[unknown]=x&filters[endpoint]=y');

        self::assertMatchesRegularExpression('#value="orders_sync" checked#', $editor, 'the object is the filter');
        self::assertDoesNotMatchRegularExpression('#value="stock" checked#', $editor);
        self::assertStringContainsString('value="fake.run_failed · orders_sync"', $editor, 'and is in the name');
        self::assertStringNotContainsString('name="filters[unknown]', $editor, 'an attribute the type does not declare is ignored');

        $other = $this->page('/switchyard/flagman/rules/new?type=fake.run.failed&filters[workflow]=nowhere');
        self::assertStringContainsString('value="fake.run_failed"', $other, 'a value the type does not list is ignored');
    }

    public function testTheLinkForProductsKnowsTheTypes(): void
    {
        if (!interface_exists(\Switchyard\Contracts\Signal\AlertRuleLinkInterface::class)) {
            self::markTestSkipped('switchyard-contracts without AlertRuleLinkInterface');
        }

        $links = self::getContainer()->get(\Switchyard\Contracts\Signal\AlertRuleLinkInterface::class);
        \assert($links instanceof \Switchyard\Contracts\Signal\AlertRuleLinkInterface);
        self::assertSame('/switchyard/flagman/rules/new?type=fake.run.failed&filters%5Bworkflow%5D%5B0%5D=orders_sync', $links->newRuleUrl('fake.run.failed', ['workflow' => 'orders_sync']));
        self::assertNull($links->newRuleUrl('nobody.knows'), 'nothing for a type Flagman does not know');
    }

    public function testARuleWithoutRecipientIsRefused(): void
    {
        $crawler = $this->browser->request('GET', '/switchyard/flagman/rules/new?type=fake.run.failed');
        $form = $crawler->selectButton('Save the rule')->form();
        $roles = $form['roles'];
        \assert(\is_array($roles));
        foreach ($roles as $role) {
            \assert($role instanceof ChoiceFormField);
            $role->untick();
        }
        $this->browser->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Choose at least one recipient', (string) $this->browser->getResponse()->getContent());
        self::assertSame([], $this->rules()->allRules());
    }

    public function testAnAlertIsAcknowledgedThenResolvedFromItsPage(): void
    {
        $this->rules()->saveRule(new Rule(null, 'Workflow failures', 'fake.run.failed', Severity::Warning, new Recipients(emails: ['ops@demo.test'])));
        $this->evaluator()->onEvent(new SignalEvent('fake.run.failed', new ObjectReference('fake', 'workflow', 'stock'), 'failed', ['workflow' => 'stock']));
        $alert = $this->alerts()->openAlerts()[0] ?? self::fail('no alert opened');

        $crawler = $this->browser->request('GET', '/switchyard/flagman/alerts/'.$alert->id);
        $this->browser->submit($crawler->selectButton('Acknowledge')->form(['note' => 'on it']));
        $crawler = $this->browser->followRedirect();
        self::assertStringContainsString('on it', $crawler->html());
        self::assertSame('acknowledged', $this->alerts()->openAlerts()[0]->state->value);

        $this->browser->submit($crawler->selectButton('Resolve')->form());
        self::assertSame([], $this->alerts()->openAlerts());
    }

    public function testAFormWithoutAValidTokenIsRefused(): void
    {
        $rule = $this->rules()->saveRule(new Rule(null, 'Workflow failures', 'fake.run.failed', Severity::Warning, new Recipients(emails: ['ops@demo.test'])));

        $this->browser->request('POST', '/switchyard/flagman/rules/'.$rule->id.'/delete', ['_token' => 'forged']);

        self::assertResponseStatusCodeSame(403);
        self::assertCount(1, $this->rules()->allRules());
    }

    public function testTheSignedLinkOfAnEmailAcknowledgesAfterAClick(): void
    {
        $this->rules()->saveRule(new Rule(null, 'Workflow failures', 'fake.run.failed', Severity::Critical, new Recipients(emails: ['ops@demo.test'])));
        $this->evaluator()->onEvent(new SignalEvent('fake.run.failed', new ObjectReference('fake', 'workflow', 'stock'), 'failed', ['workflow' => 'stock']));
        $alert = $this->alerts()->openAlerts()[0] ?? self::fail('no alert opened');
        \assert(null !== $alert->id);
        $links = self::getContainer()->get(AcknowledgeLinks::class);
        \assert($links instanceof AcknowledgeLinks);
        $link = $links->for($alert->id, 'ops@demo.test', new \DateTimeImmutable()) ?? self::fail('no link');

        $crawler = $this->browser->request('GET', $link);
        self::assertResponseIsSuccessful();
        self::assertSame('open', $this->alerts()->openAlerts()[0]->state->value, 'opening the link acknowledges nothing');

        $this->browser->submit($crawler->selectButton('Acknowledge as ops@demo.test')->form());
        self::assertResponseIsSuccessful();
        self::assertSame('ops@demo.test', $this->alerts()->openAlerts()[0]->acknowledgedBy);

        $this->browser->request('GET', str_replace('by=ops', 'by=evil', $link));
        self::assertResponseStatusCodeSame(403);
    }

    public function testASilenceIsCreatedAndEnded(): void
    {
        $rule = $this->rules()->saveRule(new Rule(null, 'Workflow failures', 'fake.run.failed', Severity::Warning, new Recipients(emails: ['ops@demo.test'])));
        $crawler = $this->browser->request('GET', '/switchyard/flagman/silences?rule='.$rule->id);
        $this->browser->submit($crawler->selectButton('Silence')->form(['scope' => 'rule', 'rule' => (string) $rule->id, 'until' => '1h', 'reason' => 'ERP maintenance']));
        $crawler = $this->browser->followRedirect();
        self::assertStringContainsString('ERP maintenance', $crawler->html());

        $this->browser->submit($crawler->selectButton('End now')->form());
        $crawler = $this->browser->followRedirect();
        self::assertStringContainsString('Nothing is silenced.', $crawler->html());
    }

    public function testAnAgentGoesFromTheAlertsToWhatTheyAreAbout(): void
    {
        if (!interface_exists(AgentToolInterface::class)) {
            self::markTestSkipped('The agent tools need switchyard-kit 1.10.');
        }
        $rule = $this->rules()->saveRule(new Rule(null, 'Workflow failures', 'fake.run.failed', Severity::Critical, new Recipients(emails: ['ops@demo.test'])));
        $this->evaluator()->onEvent(new SignalEvent('fake.run.failed', new ObjectReference('fluxx', 'run', '0e2662e5'), 'Mailcrest refused page 3', ['workflow' => 'newsletter_export']));
        $alert = $this->alerts()->openAlerts()[0] ?? self::fail('no alert opened');
        $store = self::getContainer()->get(SilenceStoreInterface::class);
        $router = self::getContainer()->get('router');
        \assert($store instanceof SilenceStoreInterface && $router instanceof UrlGeneratorInterface);
        $store->saveSilence(new Silence(null, SilenceScope::Rule, (string) $rule->id, new \DateTimeImmutable('-1 minute'), new \DateTimeImmutable('+1 hour'), 'ERP maintenance', 'admin@demo.test'));
        $clock = new MockClock();
        $context = AgentToolContext::for(baseUrl: 'https://app.example.com');

        $list = new ListAlertsTool($this->alerts(), $this->rules(), new Silences($store), $router, $clock);
        $listed = $list->call(AgentToolArguments::of([], $list->definition()->input), $context);
        self::assertStringContainsString('1 alerts open.', $listed->text);
        self::assertStringContainsString('| critical | open, silenced | fake | `fluxx:run:0e2662e5` | Mailcrest refused page 3 |', $listed->text);

        $get = new GetAlertTool($this->alerts(), $this->rules(), new Silences($store), $router, $clock);
        $read = $get->call(AgentToolArguments::of(['alert' => 'flagman:alert:'.$alert->id], $get->definition()->input), $context);
        self::assertStringContainsString('To look at what it is about: fluxx_get_run with run "fluxx:run:0e2662e5".', $read->text);
        self::assertStringContainsString('Raised by the rule "Workflow failures": one fake.run.failed signal within 1 h.', $read->text);
        self::assertStringContainsString('Silenced until', $read->text);
        self::assertStringContainsString('https://app.example.com/switchyard/flagman/alerts/'.$alert->id, $read->text);

        $silences = new ListSilencesTool($store, $this->alerts(), $this->rules(), $router, $clock);
        self::assertStringContainsString('| the rule "Workflow failures" |', $silences->call(AgentToolArguments::of([]), $context)->text);

        $this->expectException(AgentToolFailure::class);
        $get->call(AgentToolArguments::of(['alert' => '999999'], $get->definition()->input), $context);
    }

    private function page(string $url): string
    {
        $this->browser->request('GET', $url);
        self::assertResponseIsSuccessful($url);

        return (string) $this->browser->getResponse()->getContent();
    }

    private function rules(): RuleStoreInterface
    {
        $rules = self::getContainer()->get(RuleStoreInterface::class);
        \assert($rules instanceof RuleStoreInterface);

        return $rules;
    }

    private function alerts(): AlertStoreInterface
    {
        $alerts = self::getContainer()->get(AlertStoreInterface::class);
        \assert($alerts instanceof AlertStoreInterface);

        return $alerts;
    }

    private function evaluator(): Evaluator
    {
        $evaluator = self::getContainer()->get(Evaluator::class);
        \assert($evaluator instanceof Evaluator);

        return $evaluator;
    }
}
