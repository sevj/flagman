<?php

declare(strict_types=1);

namespace Flagman\Notification;

/**
 * The directory when the host does not use the suite users: rules can only name addresses and channels.
 */
final readonly class NoUsers implements UserDirectoryInterface
{
    public function users(array $emails): array
    {
        return [];
    }

    public function withRole(string $role): array
    {
        return [];
    }

    public function all(): array
    {
        return [];
    }
}
