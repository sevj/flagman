<?php

declare(strict_types=1);

namespace Flagman\Notification;

interface PreferenceStoreInterface
{
    /**
     * The saved preference of a user, or the default one (everything, nothing muted).
     */
    public function preferenceOf(string $email): Preference;

    public function savePreference(Preference $preference): void;
}
