<?php

declare(strict_types=1);

namespace Flagman\Tests\Fixtures;

use Flagman\Notification\Person;
use Flagman\Notification\UserDirectoryInterface;

final readonly class FakeUsers implements UserDirectoryInterface
{
    /**
     * @param list<Person>                $people
     * @param array<string, list<string>> $roles  role => emails
     */
    public function __construct(
        private array $people = [],
        private array $roles = [],
    ) {
    }

    public function users(array $emails): array
    {
        $wanted = array_map('strtolower', $emails);

        return array_values(array_filter($this->people, static fn (Person $person): bool => \in_array(strtolower($person->email), $wanted, true)));
    }

    public function withRole(string $role): array
    {
        return $this->users($this->roles[$role] ?? []);
    }

    public function all(): array
    {
        return $this->people;
    }
}
