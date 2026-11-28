<?php

declare(strict_types=1);

namespace Flagman\Rule;

/**
 * Who a rule notifies. Users are kit users named by email; roles are "suite_admin", "<product>:viewer" (anyone
 * who can open the product) and "<product>:operator"; emails are free addresses; channels are the names declared
 * in the configuration.
 */
final readonly class Recipients
{
    public const string SUITE_ADMIN = 'suite_admin';

    /**
     * @param list<string> $users
     * @param list<string> $roles
     * @param list<string> $emails
     * @param list<string> $channels
     */
    public function __construct(
        public array $users = [],
        public array $roles = [],
        public array $emails = [],
        public array $channels = [],
    ) {
        foreach ($roles as $role) {
            if (self::SUITE_ADMIN !== $role && 1 !== preg_match('/^[a-z][a-z0-9_]*:(viewer|operator)$/', $role)) {
                throw new \InvalidArgumentException(\sprintf('"%s" is not a recipient role: use "suite_admin", "<product>:viewer" or "<product>:operator".', $role));
            }
        }
    }

    public function isEmpty(): bool
    {
        return [] === $this->users && [] === $this->roles && [] === $this->emails && [] === $this->channels;
    }

    /**
     * @return array{users: list<string>, roles: list<string>, emails: list<string>, channels: list<string>}
     */
    public function toArray(): array
    {
        return ['users' => $this->users, 'roles' => $this->roles, 'emails' => $this->emails, 'channels' => $this->channels];
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $list = static fn (string $key): array => array_values(array_map('strval', array_filter(
            \is_array($data[$key] ?? null) ? $data[$key] : [],
            static fn (mixed $value): bool => \is_string($value) && '' !== $value,
        )));

        return new self($list('users'), $list('roles'), $list('emails'), $list('channels'));
    }
}
