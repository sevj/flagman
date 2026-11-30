<?php

declare(strict_types=1);

namespace Flagman\Dashboard;

use Flagman\Alert\AlertFilter;
use Flagman\Alert\Silence;
use Flagman\Alert\SilenceScope;
use Flagman\Alert\SilenceStoreInterface;
use Flagman\Dashboard\Home\HomeStatus;
use Flagman\Evaluation\Evaluator;
use Flagman\Health\HealthChecks;
use Flagman\Notification\AcknowledgeLinks;
use Flagman\Notification\Channels;
use Flagman\Notification\Person;
use Flagman\Notification\TestMessage;
use Flagman\Notification\UserDirectoryInterface;
use Flagman\Rule\Recipients;
use Flagman\Rule\Rule;
use Flagman\Rule\RuleStoreInterface;
use Flagman\Signal\AlertTypeCatalog;
use Switchyard\Contracts\Signal\Severity;
use Switchyard\Ui\Form\FormGuard;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * @internal
 */
final readonly class DashboardController
{
    public function __construct(
        private Board $board,
        private Access $access,
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private FormGuard $guard,
        private Evaluator $evaluator,
        private RuleStoreInterface $rules,
        private SilenceStoreInterface $silences,
        private AlertTypeCatalog $catalog,
        private UserDirectoryInterface $users,
        private Channels $channels,
        private TestMessage $test,
        private HealthChecks $health,
        private AcknowledgeLinks $links,
        private TranslatorInterface $translator,
        private HomeStatus $home,
    ) {
    }

    #[Route('', name: 'flagman_home', methods: ['GET'])]
    public function home(): Response
    {
        $this->access->require(Access::VIEW);

        return $this->render('home.html.twig', ['status' => $this->home->current()]);
    }

    #[Route('/alerts', name: 'flagman_alerts', methods: ['GET'])]
    public function alerts(Request $request): Response
    {
        $this->access->require(Access::VIEW);
        $state = \in_array($request->query->getString('state'), ['open', 'resolved', 'all'], true) ? $request->query->getString('state') : 'open';
        $severity = Severity::tryFrom($request->query->getString('severity'));
        $product = $request->query->getString('product') ?: null;
        $since = $this->board->now()->modify('open' === $state ? '-24 hours' : '-30 days');

        return $this->render('alerts.html.twig', [
            'rows' => $this->board->alerts(new AlertFilter('resolved' !== $state, $since, $severity, $product, null, $request->query->getString('q'))),
            'figures' => $this->board->figures(),
            'state' => $state,
            'severity' => $severity,
            'product' => $product,
            'products' => array_keys($this->catalog->byProduct()),
            'can_operate' => $this->access->can(Access::OPERATE),
        ]);
    }

    #[Route('/alerts/{id}', name: 'flagman_alert', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function alert(int $id): Response
    {
        $this->access->require(Access::VIEW);
        $alert = $this->board->alert($id) ?? throw new NotFoundHttpException(\sprintf('No alert %d.', $id));

        return $this->render('alert.html.twig', $alert + ['can_operate' => $this->access->can(Access::OPERATE), 'can_admin' => $this->access->can(Access::ADMIN)]);
    }

    #[Route('/alerts/{id}/acknowledge', name: 'flagman_alert_acknowledge', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function acknowledge(Request $request, int $id): RedirectResponse
    {
        $alert = $this->operableAlert($request, 'flagman_alert_acknowledge', $id);
        $this->evaluator->acknowledge($alert, $this->access->operator(), $request->request->getString('note'));

        return new RedirectResponse($this->urls->generate('flagman_alert', ['id' => $id]));
    }

    #[Route('/alerts/{id}/resolve', name: 'flagman_alert_resolve', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function resolve(Request $request, int $id): RedirectResponse
    {
        $alert = $this->operableAlert($request, 'flagman_alert_resolve', $id);
        $this->evaluator->resolveByHand($alert, $this->access->operator());

        return new RedirectResponse($this->urls->generate('flagman_alert', ['id' => $id]));
    }

    #[Route('/rules', name: 'flagman_rules', methods: ['GET'])]
    public function rules(): Response
    {
        $this->access->require(Access::VIEW);

        return $this->render('rules.html.twig', ['rows' => $this->board->rules(), 'suggestions' => $this->board->suggestions(), 'can_admin' => $this->access->can(Access::ADMIN)]);
    }

    #[Route('/rules/new', name: 'flagman_rule_new', methods: ['GET'])]
    public function newRule(Request $request): Response
    {
        $this->access->require(Access::ADMIN);
        $type = $this->catalog->get($request->query->getString('type'));
        if (null === $type) {
            return $this->render('rule_type.html.twig', ['types' => $this->catalog->byProduct()]);
        }

        $filters = RuleForm::requestedFilters($request->query->all()['filters'] ?? null, $type);
        $name = $this->translator->trans($type->label, [], $type->translationDomain);
        if ([] !== $filters) {
            $name .= ' · '.implode(', ', array_merge(...array_values($filters)));
        }
        $draft = RuleForm::suggest($type, $name, $this->access->operator(), $filters);

        return $this->editor($type->id, null, RuleForm::values($draft));
    }

    #[Route('/rules/new', name: 'flagman_rule_create', methods: ['POST'])]
    public function createRule(Request $request): Response
    {
        $this->access->require(Access::ADMIN);
        $this->guard->check($request, 'flagman_rule_create');

        return $this->saveRule($request, null);
    }

    #[Route('/rules/{id}', name: 'flagman_rule', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function rule(int $id): Response
    {
        $this->access->require(Access::VIEW);
        $rule = $this->rules->rule($id) ?? throw new NotFoundHttpException(\sprintf('No rule %d.', $id));

        return $this->editor($rule->alertType, $rule, RuleForm::values($rule));
    }

    #[Route('/rules/{id}/alerts', name: 'flagman_rule_alerts', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function ruleAlerts(int $id): Response
    {
        $this->access->require(Access::VIEW);
        $rule = $this->rules->rule($id) ?? throw new NotFoundHttpException(\sprintf('No rule %d.', $id));

        return $this->render('rule_alerts.html.twig', [
            'rule' => $rule,
            'rows' => $this->board->alerts(new AlertFilter(true, $this->board->now()->modify('-30 days'), ruleId: $id)),
            'open_count' => $this->openCount($id),
            'can_operate' => $this->access->can(Access::OPERATE),
            'can_admin' => $this->access->can(Access::ADMIN),
        ]);
    }

    #[Route('/rules/{id}', name: 'flagman_rule_update', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function updateRule(Request $request, int $id): Response
    {
        $this->access->require(Access::ADMIN);
        $this->guard->check($request, 'flagman_rule_update', (string) $id);

        return $this->saveRule($request, $this->rules->rule($id) ?? throw new NotFoundHttpException(\sprintf('No rule %d.', $id)));
    }

    #[Route('/rules/{id}/toggle', name: 'flagman_rule_toggle', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function toggleRule(Request $request, int $id): RedirectResponse
    {
        $this->access->require(Access::ADMIN);
        $this->guard->check($request, 'flagman_rule_toggle', (string) $id);
        $rule = $this->rules->rule($id) ?? throw new NotFoundHttpException(\sprintf('No rule %d.', $id));
        $this->rules->saveRule($rule->withEnabled(!$rule->enabled));

        return new RedirectResponse($this->urls->generate('flagman_rules'));
    }

    #[Route('/rules/{id}/delete', name: 'flagman_rule_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function deleteRule(Request $request, int $id): RedirectResponse
    {
        $this->access->require(Access::ADMIN);
        $this->guard->check($request, 'flagman_rule_delete', (string) $id);
        $this->rules->deleteRule($id);

        return new RedirectResponse($this->urls->generate('flagman_rules'));
    }

    #[Route('/silences', name: 'flagman_silences', methods: ['GET'])]
    public function silences(Request $request): Response
    {
        $this->access->require(Access::VIEW);

        return $this->renderSilences([
            'scope' => $request->query->has('alert') ? 'alert' : ($request->query->has('rule') ? 'rule' : ($this->access->can(Access::ADMIN) ? 'everything' : 'rule')),
            'rule' => $request->query->getString('rule'),
            'alert' => $request->query->getString('alert'),
            'until' => '4h',
            'reason' => '',
        ]);
    }

    #[Route('/silences', name: 'flagman_silence_create', methods: ['POST'])]
    public function createSilence(Request $request): Response
    {
        $this->access->require(Access::OPERATE);
        $this->guard->check($request, 'flagman_silence_create');
        $values = $request->request->all();
        $scope = SilenceScope::tryFrom(self::text($values, 'scope')) ?? SilenceScope::Rule;
        if (SilenceScope::Everything === $scope && !$this->access->can(Access::ADMIN)) {
            throw new AccessDeniedHttpException('Only a suite admin silences everything.');
        }

        $now = $this->board->now();
        $target = match ($scope) {
            SilenceScope::Everything => null,
            SilenceScope::Rule => self::text($values, 'rule'),
            SilenceScope::Alert => $this->alertKey(self::text($values, 'alert')),
        };
        try {
            $until = match (self::text($values, 'until')) {
                '1h' => $now->modify('+1 hour'),
                '4h' => $now->modify('+4 hours'),
                'tomorrow' => $now->modify('tomorrow 08:00'),
                default => new \DateTimeImmutable(self::text($values, 'until_at'), new \DateTimeZone(date_default_timezone_get())),
            };
            $this->silences->saveSilence(new Silence(null, $scope, $target, $now, $until, self::text($values, 'reason'), $this->access->operator()));
        } catch (\Throwable) {
            return $this->renderSilences($values + ['error' => 'silences.error'], 422);
        }

        return new RedirectResponse($this->urls->generate('flagman_silences'));
    }

    #[Route('/silences/{id}/end', name: 'flagman_silence_end', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function endSilence(Request $request, int $id): RedirectResponse
    {
        $this->access->require(Access::OPERATE);
        $this->guard->check($request, 'flagman_silence_end', (string) $id);
        $silence = $this->silences->silence($id) ?? throw new NotFoundHttpException(\sprintf('No silence %d.', $id));
        if (SilenceScope::Everything === $silence->scope && !$this->access->can(Access::ADMIN)) {
            throw new AccessDeniedHttpException('Only a suite admin ends a silence of everything.');
        }
        $this->silences->saveSilence($silence->end($this->board->now()));

        return new RedirectResponse($this->urls->generate('flagman_silences'));
    }

    #[Route('/channels', name: 'flagman_channels', methods: ['GET'])]
    public function channels(Request $request): Response
    {
        $this->access->require(Access::VIEW);

        return $this->render('channels.html.twig', [
            'rows' => $this->board->channels(),
            'can_operate' => $this->access->can(Access::OPERATE),
            'tested' => $request->query->getString('tested'),
            'error' => $request->query->getString('error'),
        ]);
    }

    #[Route('/channels/{name}/test', name: 'flagman_channel_test', methods: ['POST'])]
    public function testChannel(Request $request, string $name): RedirectResponse
    {
        $this->access->require(Access::OPERATE);
        $this->guard->check($request, 'flagman_channel_test', $name);
        if (Channels::EMAIL !== $name && !$this->channels->has($name)) {
            throw new NotFoundHttpException(\sprintf('No channel "%s".', $name));
        }

        $person = Channels::EMAIL === $name ? $this->me() : null;
        $error = null === $person && Channels::EMAIL === $name ? 'no address' : $this->test->send($name, $person, $this->access->operator());

        return new RedirectResponse($this->urls->generate('flagman_channels', ['tested' => $name] + (null === $error ? [] : ['error' => mb_substr($error, 0, 300)])));
    }

    #[Route('/health', name: 'flagman_health', methods: ['GET'])]
    public function health(): Response
    {
        $this->access->require(Access::VIEW);

        return $this->render('health.html.twig', ['checks' => $this->health->all()]);
    }

    #[Route('/acknowledge/{id}', name: AcknowledgeLinks::ROUTE, requirements: ['id' => '\d+'], methods: ['GET'])]
    public function acknowledgeLink(Request $request, int $id): Response
    {
        if (!$this->links->check($request->getUri())) {
            throw new AccessDeniedHttpException('This link is not valid any more.');
        }
        $alert = $this->board->alert($id) ?? throw new NotFoundHttpException(\sprintf('No alert %d.', $id));

        return $this->render('acknowledge.html.twig', $alert + ['by' => $request->query->getString('by'), 'signed' => $request->getUri(), 'done' => false]);
    }

    #[Route('/acknowledge/{id}', name: 'flagman_acknowledge_link_confirm', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function acknowledgeLinkConfirm(Request $request, int $id): Response
    {
        $signed = $request->request->getString('signed');
        if (!$this->links->check($signed) || !str_contains($signed, '/acknowledge/'.$id.'?')) {
            throw new AccessDeniedHttpException('This link is not valid any more.');
        }
        parse_str((string) parse_url($signed, \PHP_URL_QUERY), $query);
        $by = \is_string($query['by'] ?? null) ? $query['by'] : 'email';

        $alert = $this->board->alert($id) ?? throw new NotFoundHttpException(\sprintf('No alert %d.', $id));
        $this->evaluator->acknowledge($alert['alert'], $by, $request->request->getString('note'));

        $after = $this->board->alert($id);

        return $this->render('acknowledge.html.twig', (null === $after ? $alert : $after) + ['by' => $by, 'signed' => $signed, 'done' => true]);
    }

    /**
     * @param array<mixed> $values
     */
    private function editor(string $typeId, ?Rule $rule, array $values, ?string $error = null): Response
    {
        $type = $this->catalog->get($typeId);

        return $this->render('rule.html.twig', [
            'rule' => $rule,
            'type' => $type,
            'type_id' => $typeId,
            'values' => $values,
            'error' => $error,
            'users' => $this->users->all(),
            'roles' => $this->roles(),
            'channels' => $this->channels->names(),
            'open_count' => null === $rule?->id ? 0 : $this->openCount($rule->id),
            'can_operate' => $this->access->can(Access::OPERATE),
            'can_admin' => $this->access->can(Access::ADMIN),
        ], null === $error ? 200 : 422);
    }

    private function openCount(int $ruleId): int
    {
        return \count($this->board->alerts(new AlertFilter(true, null, ruleId: $ruleId)));
    }

    private function saveRule(Request $request, ?Rule $existing): Response
    {
        $values = $request->request->all();
        $typeId = $existing->alertType ?? self::text($values, 'alert_type');
        $type = $this->catalog->get($typeId) ?? throw new NotFoundHttpException(\sprintf('No alert type "%s".', $typeId));

        try {
            $rule = $this->rules->saveRule(RuleForm::rule($values, $type, $existing, $this->access->operator()));
        } catch (\InvalidArgumentException $exception) {
            return $this->editor($typeId, $existing, $values, $exception->getMessage());
        }

        return new RedirectResponse($this->urls->generate('flagman_rule', ['id' => $rule->id, 'saved' => 1]));
    }

    /**
     * @return list<string>
     */
    private function roles(): array
    {
        $roles = [Recipients::SUITE_ADMIN];
        foreach (array_keys($this->catalog->byProduct()) as $product) {
            if ('switchyard' !== $product) {
                $roles[] = $product.':operator';
                $roles[] = $product.':viewer';
            }
        }

        return $roles;
    }

    private function operableAlert(Request $request, string $action, int $id): \Flagman\Alert\Alert
    {
        $this->access->require(Access::OPERATE);
        $this->guard->check($request, $action, (string) $id);

        return ($this->board->alert($id) ?? throw new NotFoundHttpException(\sprintf('No alert %d.', $id)))['alert'];
    }

    private function alertKey(string $id): string
    {
        return ctype_digit($id) ? (($this->board->alert((int) $id) ?? throw new \InvalidArgumentException())['alert']->key) : throw new \InvalidArgumentException();
    }

    private function me(): ?Person
    {
        $email = $this->access->operator();

        return $this->users->users([$email])[0] ?? (false !== filter_var($email, \FILTER_VALIDATE_EMAIL) ? new Person($email, false) : null);
    }

    /**
     * @param array<mixed> $values
     */
    private function renderSilences(array $values, int $status = 200): Response
    {
        return $this->render('silences.html.twig', $this->board->silences() + [
            'values' => $values,
            'rules' => $this->rules->allRules(),
            'alert' => ctype_digit(self::text($values, 'alert')) ? $this->board->alert((int) self::text($values, 'alert')) : null,
            'can_operate' => $this->access->can(Access::OPERATE),
            'can_admin' => $this->access->can(Access::ADMIN),
        ], $status);
    }

    /**
     * @param array<mixed> $values
     */
    private static function text(array $values, string $name): string
    {
        $value = $values[$name] ?? '';

        return \is_string($value) ? trim($value) : '';
    }

    /**
     * @param array<string, mixed> $context
     */
    private function render(string $template, array $context, int $status = 200): Response
    {
        return new Response($this->twig->render('@Flagman/'.$template, $context), $status);
    }
}
