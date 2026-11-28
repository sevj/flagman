<?php

declare(strict_types=1);

namespace Flagman\Notification;

final readonly class Person
{
    /**
     * @param bool $user a user of the back office, whose preferences apply; false for a free email address
     */
    public function __construct(
        public string $email,
        public bool $user,
        public ?string $locale = null,
        public ?string $name = null,
    ) {
    }
}
