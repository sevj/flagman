<?php

declare(strict_types=1);

namespace Flagman\Notification;

use Flagman\Rule\Recipients;
use Switchyard\Kit\User\AccessLevel;
use Switchyard\Kit\User\User;
use Switchyard\Kit\User\UserManager;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The suite users of switchyard-kit. A suite admin holds every role.
 */
final class KitUserDirectory implements UserDirectoryInterface, ResetInterface
{
    /**
     * @var list<User>|null
     */
    private ?array $users = null;

    public function __construct(private readonly UserManager $manager)
    {
    }

    public function users(array $emails): array
    {
        $wanted = array_map(strtolower(...), $emails);

        return $this->people(static fn (User $user): bool => \in_array(strtolower($user->email), $wanted, true));
    }

    public function withRole(string $role): array
    {
        if (Recipients::SUITE_ADMIN === $role) {
            return $this->people(static fn (User $user): bool => $user->suiteAdmin);
        }

        [$product, $level] = explode(':', $role, 2) + [1 => ''];

        return $this->people(static fn (User $user): bool => $user->suiteAdmin || match ($level) {
            'viewer' => isset($user->access[$product]),
            'operator' => AccessLevel::Operator === ($user->access[$product] ?? null),
            default => false,
        });
    }

    public function all(): array
    {
        return $this->people(static fn (User $user): bool => true);
    }

    public function reset(): void
    {
        $this->users = null;
    }

    /**
     * @param callable(User): bool $accept
     *
     * @return list<Person>
     */
    private function people(callable $accept): array
    {
        $people = [];
        foreach ($this->load() as $user) {
            if ($user->enabled && $accept($user)) {
                $people[] = new Person($user->email, true, $user->locale, $user->displayName);
            }
        }

        return $people;
    }

    /**
     * @return list<User>
     */
    private function load(): array
    {
        if (null === $this->users) {
            $this->users = $this->manager->isSetUp() ? array_values([...$this->manager->all()]) : [];
        }

        return $this->users;
    }
}
