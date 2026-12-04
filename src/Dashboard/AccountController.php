<?php

declare(strict_types=1);

namespace Flagman\Dashboard;

use Flagman\Notification\Preference;
use Flagman\Notification\PreferenceStoreInterface;
use Flagman\Notification\UserDirectoryInterface;
use Flagman\Rule\Rule;
use Flagman\Rule\RuleStoreInterface;
use Flagman\Signal\AlertTypeCatalog;
use Switchyard\Contracts\Signal\Severity;
use Switchyard\Ui\Form\FormGuard;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

/**
 * "My notifications", in the user area of the suite: what the signed-in user receives when a rule targets them.
 *
 * @internal
 */
final readonly class AccountController
{
    public const string ROUTE = 'flagman_account_notifications';

    public function __construct(
        private Access $access,
        private PreferenceStoreInterface $preferences,
        private RuleStoreInterface $rules,
        private UserDirectoryInterface $users,
        private AlertTypeCatalog $catalog,
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private FormGuard $guard,
    ) {
    }

    #[Route('/notifications', name: self::ROUTE, methods: ['GET'])]
    public function show(Request $request): Response
    {
        $email = $this->email();

        return new Response($this->twig->render('@Flagman/account.html.twig', [
            'email' => $email,
            'account_url' => $this->accountUrl(),
            'preference' => $this->preferences->preferenceOf($email),
            'products' => array_values(array_filter(array_keys($this->catalog->byProduct()), static fn (string $product): bool => 'switchyard' !== $product)),
            'rules' => $this->rulesFor($email),
            'saved' => $request->query->getBoolean('saved'),
        ]));
    }

    #[Route('/notifications', name: 'flagman_account_notifications_save', methods: ['POST'])]
    public function save(Request $request): RedirectResponse
    {
        $email = $this->email();
        $this->guard->check($request, 'flagman_account_notifications_save');
        $muted = $request->request->all()['muted'] ?? [];

        $this->preferences->savePreference(new Preference(
            $email,
            Severity::tryFrom($request->request->getString('minimum')) ?? Severity::Info,
            \is_array($muted) ? array_values(array_filter($muted, \is_string(...))) : [],
        ));

        return new RedirectResponse($this->urls->generate(self::ROUTE, ['saved' => 1]));
    }

    /**
     * @return list<array{rule: Rule, as: string}>
     */
    private function rulesFor(string $email): array
    {
        $rules = [];
        foreach ($this->rules->allRules() as $rule) {
            if (!$rule->enabled) {
                continue;
            }
            if (\in_array(strtolower($email), array_map(strtolower(...), $rule->recipients->users), true)) {
                $rules[] = ['rule' => $rule, 'as' => 'user'];
                continue;
            }
            foreach ($rule->recipients->roles as $role) {
                foreach ($this->users->withRole($role) as $person) {
                    if (0 === strcasecmp($person->email, $email)) {
                        $rules[] = ['rule' => $rule, 'as' => $role];
                        continue 3;
                    }
                }
            }
        }

        return $rules;
    }

    /**
     * The suite's account page, which only exists when the suite's users are on: a host with its own users has none.
     */
    private function accountUrl(): ?string
    {
        try {
            return $this->urls->generate('switchyard_account');
        } catch (RouteNotFoundException) {
            return null;
        }
    }

    private function email(): string
    {
        if (!$this->access->signedIn()) {
            throw new AccessDeniedHttpException('Sign in to choose your notifications.');
        }

        return $this->access->operator();
    }
}
