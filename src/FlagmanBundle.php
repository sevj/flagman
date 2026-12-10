<?php

declare(strict_types=1);

namespace Flagman;

use Flagman\Alert\AlertsAboutInterface;
use Flagman\Alert\AlertStoreInterface;
use Flagman\Alert\OpenCounts;
use Flagman\Alert\Silences;
use Flagman\Alert\SilenceStoreInterface;
use Flagman\Command\CreateRuleCommand;
use Flagman\Command\EvaluateCommand;
use Flagman\Command\PruneCommand;
use Flagman\Command\SetupCommand;
use Flagman\Command\TestChannelCommand;
use Flagman\Dashboard\Access;
use Flagman\Dashboard\AccessVoter;
use Flagman\Dashboard\AccountController;
use Flagman\Dashboard\Board;
use Flagman\Dashboard\DashboardController;
use Flagman\Dashboard\DigestController;
use Flagman\Dashboard\Home\HomeStatus;
use Flagman\Dashboard\Suite\FlagmanAccountSection;
use Flagman\Dashboard\Suite\FlagmanActivity;
use Flagman\Dashboard\Suite\FlagmanAttention;
use Flagman\Dashboard\Suite\FlagmanCausedAlerts;
use Flagman\Dashboard\Suite\FlagmanHealth;
use Flagman\Dashboard\Suite\FlagmanHealthDetails;
use Flagman\Dashboard\Suite\FlagmanLinks;
use Flagman\Dashboard\Suite\FlagmanNavigation;
use Flagman\Dashboard\Suite\FlagmanProduct;
use Flagman\Dashboard\Suite\FlagmanRuleLinks;
use Flagman\Dashboard\Suite\FlagmanSummary;
use Flagman\Digest\DigestCourier;
use Flagman\Digest\DigestCourierInterface;
use Flagman\Digest\Digests;
use Flagman\Digest\DigestSections;
use Flagman\Digest\DigestStoreInterface;
use Flagman\Digest\FlagmanDigestSections;
use Flagman\Evaluation\EvaluateSignal;
use Flagman\Evaluation\EvaluateSignalHandler;
use Flagman\Evaluation\Evaluator;
use Flagman\Evaluation\FlagmanTasks;
use Flagman\Evaluation\PendingStateStoreInterface;
use Flagman\Evaluation\SignalListener;
use Flagman\Evaluation\TickLogInterface;
use Flagman\Health\HealthChecks;
use Flagman\Mcp\GetAlertTool;
use Flagman\Mcp\ListAlertsTool;
use Flagman\Mcp\ListSilencesTool;
use Flagman\Notification\AcknowledgeLinks;
use Flagman\Notification\Channels;
use Flagman\Notification\Courier;
use Flagman\Notification\CourierInterface;
use Flagman\Notification\DeliveryLogInterface;
use Flagman\Notification\KitUserDirectory;
use Flagman\Notification\MessageFactory;
use Flagman\Notification\Notifications;
use Flagman\Notification\NoUsers;
use Flagman\Notification\PreferenceStoreInterface;
use Flagman\Notification\RecipientResolver;
use Flagman\Notification\Retries;
use Flagman\Notification\TestMessage;
use Flagman\Notification\UserDirectoryInterface;
use Flagman\Rule\RuleStoreInterface;
use Flagman\Signal\AlertTypeCatalog;
use Flagman\Signal\EventLogInterface;
use Flagman\Signal\StateCollector;
use Flagman\Signal\SuiteHealthSignals;
use Flagman\Storage\DbalStorage;
use Flagman\Storage\FlagmanSchema;
use Switchyard\Contracts\Correlation\CausedObjectsProviderInterface;
use Switchyard\Contracts\Digest\DigestSectionProviderInterface;
use Switchyard\Contracts\Link\LinkProviderInterface;
use Switchyard\Contracts\Signal\AlertRuleLinkInterface;
use Switchyard\Contracts\Signal\AlertTypeProviderInterface;
use Switchyard\Contracts\Signal\SignalEvent;
use Switchyard\Contracts\Signal\SignalStateProviderInterface;
use Switchyard\Kit\Account\AccountSectionProviderInterface;
use Switchyard\Kit\Attention\AttentionProviderInterface;
use Switchyard\Kit\Health\HealthCheckProviderInterface;
use Switchyard\Kit\Health\ProductHealthDetailsProviderInterface;
use Switchyard\Kit\Mcp\AgentToolInterface;
use Switchyard\Kit\Product\ProductInterface;
use Switchyard\Ui\Form\FormGuard;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

/**
 * @phpstan-type FlagmanConfig array{
 *     connection: string,
 *     table_prefix: string,
 *     channels: array<string, string>,
 *     sender: ?string,
 *     retention: int,
 * }
 */
final class FlagmanBundle extends AbstractBundle
{
    public const string ALERT_TYPES = 'switchyard.alert_type_provider';
    public const string STATES = 'switchyard.signal_state_provider';
    public const string DIGEST_SECTIONS = 'switchyard.digest_section_provider';
    private const string DASHBOARD = 'flagman.dashboard_available';
    private const string SECURITY = 'flagman.security_available';

    protected string $extensionAlias = 'flagman';

    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new class implements CompilerPassInterface {
            public function process(ContainerBuilder $container): void
            {
                if ($container->has('switchyard_kit.user_manager')) {
                    $container->register(KitUserDirectory::class, KitUserDirectory::class)
                        ->setArguments([new Reference('switchyard_kit.user_manager')])
                        ->addTag('kernel.reset', ['method' => 'reset']);
                    $container->setAlias(UserDirectoryInterface::class, KitUserDirectory::class);
                }

                if ($container->hasDefinition(HealthChecks::class) && $container->hasParameter('router.request_context.base_url')) {
                    $container->getDefinition(HealthChecks::class)->replaceArgument(6, '%router.request_context.base_url%');
                }
            }
        });
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $dashboard = $builder->hasExtension('twig') && $builder->hasExtension('switchyard_ui') && interface_exists(ProductInterface::class);
        $builder->setParameter(self::DASHBOARD, $dashboard);
        $builder->setParameter(self::SECURITY, class_exists(Voter::class) && $builder->hasExtension('security'));

        $builder->prependExtensionConfig('twig', ['paths' => [__DIR__.'/Resources/views' => 'Flagman']]);
        $builder->prependExtensionConfig('framework', ['translator' => ['paths' => [__DIR__.'/Resources/translations']]]);
        if ($dashboard) {
            $builder->prependExtensionConfig('switchyard_ui', [
                'route_prefixes' => ['flagman_'],
                'asset_packages' => ['flagman' => __DIR__.'/Resources/public'],
            ]);
        }
    }

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('connection')
                    ->info('Doctrine DBAL connection name ("default"…) or service id that holds the Flagman tables.')
                    ->defaultValue('default')
                    ->cannotBeEmpty()
                ->end()
                ->scalarNode('table_prefix')->defaultValue('flagman_')->end()
                ->arrayNode('channels')
                    ->info('Chat and webhook channels rules can send to, by name: a Notifier DSN ("slack://…", "microsoftteams://…") or a webhook URL ("https://…"). Keep them in environment variables.')
                    ->useAttributeAsKey('name')
                    ->validate()
                        ->ifTrue(static fn (array $channels): bool => [] !== array_filter(array_keys($channels), static fn (int|string $name): bool => Channels::EMAIL === $name || 1 !== preg_match('/^[a-z][a-z0-9_]{0,63}$/', (string) $name)))
                        ->thenInvalid('A channel name is a lower-case word of at most 64 characters, other than "email".')
                    ->end()
                    ->scalarPrototype()->cannotBeEmpty()->end()
                ->end()
                ->scalarNode('sender')
                    ->info('The From address of alert emails; null keeps the Mailer default (an envelope sender or a From header set by the host).')
                    ->defaultNull()
                ->end()
                ->integerNode('retention')->info('Days a resolved alert is kept.')->defaultValue(90)->min(1)->end()
            ->end();
    }

    /**
     * @param FlagmanConfig $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->registerForAutoconfiguration(AlertTypeProviderInterface::class)->addTag(self::ALERT_TYPES);
        $builder->registerForAutoconfiguration(SignalStateProviderInterface::class)->addTag(self::STATES);
        $builder->registerForAutoconfiguration(DigestSectionProviderInterface::class)->addTag(self::DIGEST_SECTIONS);

        $services = $container->services();
        $connection = $config['connection'];

        $connection = str_contains($connection, '.') ? $connection : 'doctrine.dbal.'.$connection.'_connection';
        $services->set(DbalStorage::class)->args([
            service($connection),
            service('clock'),
            $config['table_prefix'],
        ])->tag('kernel.reset', ['method' => 'reset']);
        $services->set(FlagmanSchema::class)->args([service($connection), $config['table_prefix']])->tag('switchyard.schema');
        foreach ([RuleStoreInterface::class, AlertStoreInterface::class, AlertsAboutInterface::class, SilenceStoreInterface::class, EventLogInterface::class, PendingStateStoreInterface::class, TickLogInterface::class, DeliveryLogInterface::class, PreferenceStoreInterface::class, DigestStoreInterface::class] as $interface) {
            $services->alias($interface, DbalStorage::class);
        }
        // The alerts another product's object raised, for that object's page.
        if (interface_exists(CausedObjectsProviderInterface::class)) {
            $services->set(FlagmanCausedAlerts::class)->args([service(AlertsAboutInterface::class)])->tag('switchyard.caused_objects_provider');
        }

        $services->set(AlertTypeCatalog::class)->args([tagged_iterator(self::ALERT_TYPES), service(SuiteHealthSignals::class)->nullOnInvalid()])->tag('kernel.reset', ['method' => 'reset']);
        $services->set(StateCollector::class)->args([tagged_iterator(self::STATES), service('logger')]);
        if (interface_exists(HealthCheckProviderInterface::class)) {
            $services->set(SuiteHealthSignals::class)
                ->args([tagged_iterator('switchyard.health')])
                ->tag(self::ALERT_TYPES)
                ->tag(self::STATES);
        }

        $services->set(Channels::class)->args([$config['channels']]);
        $services->set(NoUsers::class);
        $services->alias(UserDirectoryInterface::class, NoUsers::class);
        $services->set(RecipientResolver::class)->args([service(UserDirectoryInterface::class)]);
        $services->set(Silences::class)->args([service(SilenceStoreInterface::class)]);
        $services->set(AcknowledgeLinks::class)->args([service('router'), service('uri_signer')]);
        $services->set(MessageFactory::class)->args([service('translator'), service('router'), service(AcknowledgeLinks::class), param('kernel.default_locale')]);
        $services->set(Courier::class)->args([
            service(Channels::class),
            service(MailerInterface::class)->nullOnInvalid(),
            service('twig'),
            service(HttpClientInterface::class)->nullOnInvalid(),
            $config['sender'],
        ]);
        $services->alias(CourierInterface::class, Courier::class);
        $services->set(Notifications::class)->args([
            service(RecipientResolver::class),
            service(PreferenceStoreInterface::class),
            service(Silences::class),
            service(MessageFactory::class),
            service(CourierInterface::class),
            service(DeliveryLogInterface::class),
            service(Channels::class),
            service('logger'),
        ]);
        $services->set(Retries::class)->args([
            service(DeliveryLogInterface::class),
            service(AlertStoreInterface::class),
            service(RuleStoreInterface::class),
            service(UserDirectoryInterface::class),
            service(Notifications::class),
            service('clock'),
        ]);
        $services->set(FlagmanDigestSections::class)->args([service(AlertStoreInterface::class), service('translator'), service('router')])->tag(self::DIGEST_SECTIONS);
        $services->set(DigestSections::class)->args([tagged_iterator(self::DIGEST_SECTIONS), service('logger')])->tag('kernel.reset', ['method' => 'reset']);
        $services->set(DigestCourier::class)->args([service(MailerInterface::class)->nullOnInvalid(), service('twig'), $config['sender']]);
        $services->alias(DigestCourierInterface::class, DigestCourier::class);
        $services->set(Digests::class)->public()->args([
            service(DigestStoreInterface::class),
            service(DigestSections::class),
            service(RecipientResolver::class),
            service(PreferenceStoreInterface::class),
            service(UserDirectoryInterface::class),
            service(DigestCourierInterface::class),
            service(DeliveryLogInterface::class),
            service('translator'),
            service('clock'),
            service('logger'),
            param('kernel.default_locale'),
        ]);
        $services->set(TestMessage::class)->args([service(Notifications::class), service('translator'), service('clock'), param('kernel.default_locale')]);

        $services->set(Evaluator::class)->public()->args([
            service(RuleStoreInterface::class),
            service(AlertStoreInterface::class),
            service(EventLogInterface::class),
            service(PendingStateStoreInterface::class),
            service(AlertTypeCatalog::class),
            service(StateCollector::class),
            service(Notifications::class),
            service(TickLogInterface::class),
            service('clock'),
        ]);
        $services->set(SignalListener::class)
            ->args([service(Evaluator::class), service('clock'), service(MessageBusInterface::class)->nullOnInvalid(), service('logger')])
            ->tag('kernel.event_listener', ['event' => SignalEvent::class]);
        $services->set(EvaluateSignalHandler::class)
            ->args([service(Evaluator::class)])
            ->tag('messenger.message_handler', ['handles' => EvaluateSignal::class]);
        $services->set(FlagmanTasks::class)->tag('switchyard.recurring_task_provider');

        $services->set(HealthChecks::class)
            ->args([
                service(TickLogInterface::class),
                service(Channels::class),
                service(DeliveryLogInterface::class),
                service(SilenceStoreInterface::class),
                service(StateCollector::class),
                service('clock'),
                '',
                service(MailerInterface::class)->nullOnInvalid(),
                300,
                null !== $config['sender'] || self::hostSender($builder),
            ])
            ->tag('kernel.reset', ['method' => 'reset']);

        // Agents read the alerts through the suite's MCP server (switchyard-kit 1.10): the tools link to the screens.
        if (true === $builder->getParameter(self::DASHBOARD) && interface_exists(AgentToolInterface::class)) {
            $tool = [service(AlertStoreInterface::class), service(RuleStoreInterface::class), service(Silences::class), service('router'), service('clock')];
            $services->set(ListAlertsTool::class)->args($tool)->tag('switchyard.agent_tool');
            $services->set(GetAlertTool::class)->args($tool)->tag('switchyard.agent_tool');
            $services->set(ListSilencesTool::class)
                ->args([service(SilenceStoreInterface::class), service(AlertStoreInterface::class), service(RuleStoreInterface::class), service('router'), service('clock')])
                ->tag('switchyard.agent_tool');
        }

        if (true === $builder->getParameter(self::DASHBOARD)) {
            $this->loadDashboard($container, $builder);
        }

        $services->set(SetupCommand::class)->args([service(DbalStorage::class)])->tag('console.command');
        $services->set(EvaluateCommand::class)->args([service(Evaluator::class), service(Retries::class), service(Digests::class)])->tag('console.command');
        $services->set(PruneCommand::class)->args([service(DbalStorage::class), service('clock'), $config['retention']])->tag('console.command');
        $services->set(CreateRuleCommand::class)->args([service(RuleStoreInterface::class), service(AlertTypeCatalog::class)])->tag('console.command');
        $services->set(TestChannelCommand::class)->args([service(TestMessage::class), service(Channels::class)])->tag('console.command');
    }

    /**
     * Whether the host gives every email a sender (framework.mailer.headers.From or envelope.sender): then
     * alert emails go out without flagman.sender.
     */
    private static function hostSender(ContainerBuilder $builder): bool
    {
        foreach ($builder->getExtensionConfig('framework') as $framework) {
            $mailer = \is_array($framework) && \is_array($framework['mailer'] ?? null) ? $framework['mailer'] : [];
            $headers = \is_array($mailer['headers'] ?? null) ? array_change_key_case($mailer['headers']) : [];
            $envelope = \is_array($mailer['envelope'] ?? null) ? $mailer['envelope'] : [];
            if (isset($headers['from']) || isset($envelope['sender'])) {
                return true;
            }
        }

        return false;
    }

    private function loadDashboard(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $services = $container->services();
        $services->set(Access::class)->args([service('security.authorization_checker')->nullOnInvalid(), service('security.token_storage')->nullOnInvalid()]);
        $services->set(Board::class)->args([
            service(AlertStoreInterface::class),
            service(RuleStoreInterface::class),
            service(SilenceStoreInterface::class),
            service(Silences::class),
            service(DeliveryLogInterface::class),
            service(AlertTypeCatalog::class),
            service(Channels::class),
            service('clock'),
        ]);
        $services->set(HomeStatus::class)->args([service(Board::class), service(HealthChecks::class), service('translator'), service('router')]);
        $services->set(DashboardController::class)
            ->public()
            ->args([
                service(Board::class),
                service(Access::class),
                service('twig'),
                service('router'),
                service(FormGuard::class),
                service(Evaluator::class),
                service(RuleStoreInterface::class),
                service(SilenceStoreInterface::class),
                service(AlertTypeCatalog::class),
                service(UserDirectoryInterface::class),
                service(Channels::class),
                service(TestMessage::class),
                service(AcknowledgeLinks::class),
                service('translator'),
                service(HomeStatus::class),
            ])
            ->tag('controller.service_arguments');
        $services->set(DigestController::class)
            ->public()
            ->args([
                service(Access::class),
                service(DigestStoreInterface::class),
                service(DigestSections::class),
                service(Digests::class),
                service(UserDirectoryInterface::class),
                service(AlertTypeCatalog::class),
                service('twig'),
                service('router'),
                service(FormGuard::class),
                service('clock'),
                service('translator'),
            ])
            ->tag('controller.service_arguments');
        $services->set(AccountController::class)
            ->public()
            ->args([
                service(Access::class),
                service(PreferenceStoreInterface::class),
                service(RuleStoreInterface::class),
                service(UserDirectoryInterface::class),
                service(AlertTypeCatalog::class),
                service('twig'),
                service('router'),
                service(FormGuard::class),
            ])
            ->tag('controller.service_arguments');

        $services->set(OpenCounts::class)->args([service(AlertStoreInterface::class)])->tag('kernel.reset', ['method' => 'reset']);
        $services->set(FlagmanProduct::class)->args([service(OpenCounts::class), service('translator')])->tag('switchyard.product');
        $services->set(FlagmanNavigation::class)->args([service(OpenCounts::class)])->tag('switchyard.navigation');
        $services->set(FlagmanHealth::class)->args([service(HealthChecks::class), service('translator'), service('router')])->tag('switchyard.health');
        // Flagman's block of the suite's general page, where its health page went.
        if (interface_exists(ProductHealthDetailsProviderInterface::class)) {
            $services->set(FlagmanHealthDetails::class)->args([service(OpenCounts::class), service(TickLogInterface::class), service('clock'), service('translator')])->tag('switchyard.health_details');
        }
        $services->set(FlagmanSummary::class)->args([service(AlertStoreInterface::class), service(OpenCounts::class), service('translator'), service('router')])->tag('switchyard.summary');
        $services->set(FlagmanActivity::class)->args([service(AlertStoreInterface::class), service(Access::class), service('translator'), service('router')])->tag('switchyard.activity');
        if (interface_exists(AttentionProviderInterface::class)) {
            $services->set(FlagmanAttention::class)->args([service(AlertStoreInterface::class), service('translator'), service('router')])->tag('switchyard.attention');
        }
        if (interface_exists(AccountSectionProviderInterface::class)) {
            $services->set(FlagmanAccountSection::class)->args([service('translator'), service('router')])->tag('switchyard.account_section');
        }
        if (interface_exists(LinkProviderInterface::class)) {
            $services->set(FlagmanLinks::class)
                ->args([service(RuleStoreInterface::class), service('router'), service('logger')->nullOnInvalid(), service(AlertStoreInterface::class)])
                ->tag('switchyard.link_provider')
                ->tag('switchyard.reference_resolver')
                ->tag('kernel.reset', ['method' => 'reset']);
        }
        if (interface_exists(AlertRuleLinkInterface::class)) {
            $services->set(FlagmanRuleLinks::class)->args([service(AlertTypeCatalog::class), service(Access::class), service('router')]);
            $services->alias(AlertRuleLinkInterface::class, FlagmanRuleLinks::class)->public();
        }

        if (true === $builder->getParameter(self::SECURITY)) {
            $services->set(AccessVoter::class)->args([service('security.access.decision_manager')])->tag('security.voter');
        }
    }
}
