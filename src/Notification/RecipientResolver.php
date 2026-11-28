<?php

declare(strict_types=1);

namespace Flagman\Notification;

use Flagman\Rule\Recipients;

final readonly class RecipientResolver
{
    public function __construct(private UserDirectoryInterface $users)
    {
    }

    /**
     * @return list<Person> each address once; a user wins over the same free address, so their preferences apply
     */
    public function people(Recipients $recipients): array
    {
        $people = [];
        foreach ($this->users->users($recipients->users) as $person) {
            $people[strtolower($person->email)] = $person;
        }
        foreach ($recipients->roles as $role) {
            foreach ($this->users->withRole($role) as $person) {
                $people[strtolower($person->email)] = $person;
            }
        }
        foreach ($recipients->emails as $email) {
            $people[strtolower($email)] ??= new Person($email, false);
        }

        return array_values($people);
    }
}
