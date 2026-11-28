<?php

declare(strict_types=1);

namespace Flagman\Notification;

use Flagman\Alert\Alert;
use Switchyard\Contracts\Signal\Severity;

/**
 * What a user wants to receive when a rule targets them. A critical alert always gets through.
 */
final readonly class Preference
{
    /**
     * @param list<string> $mutedProducts
     */
    public function __construct(
        public string $email,
        public Severity $minimum = Severity::Info,
        public array $mutedProducts = [],
    ) {
    }

    public function allows(Alert $alert): bool
    {
        if (Severity::Critical === $alert->severity) {
            return true;
        }
        if (\in_array($alert->product, $this->mutedProducts, true)) {
            return false;
        }

        return self::rank($alert->severity) >= self::rank($this->minimum);
    }

    public static function rank(Severity $severity): int
    {
        return match ($severity) {
            Severity::Info => 0,
            Severity::Warning => 1,
            Severity::Critical => 2,
        };
    }
}
