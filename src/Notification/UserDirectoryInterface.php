<?php

declare(strict_types=1);

namespace Flagman\Notification;

/**
 * The users rules can name, and the users holding a recipient role.
 */
interface UserDirectoryInterface
{
    /**
     * @param list<string> $emails
     *
     * @return list<Person> the enabled users among these emails
     */
    public function users(array $emails): array;

    /**
     * @param string $role "suite_admin", "<product>:viewer" or "<product>:operator"
     *
     * @return list<Person> the enabled users holding it
     */
    public function withRole(string $role): array;

    /**
     * @return list<Person> every enabled user, for the rule editor
     */
    public function all(): array;
}
