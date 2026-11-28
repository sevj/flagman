<?php

declare(strict_types=1);

namespace Flagman\Health;

final readonly class HealthCheck
{
    public const string OK = 'ok';
    public const string INFO = 'info';
    public const string WARNING = 'warning';
    public const string CRITICAL = 'critical';

    /**
     * @param string                    $id         stable: "tick", "channels", "links", "mailer", "sources", "silences"
     * @param string                    $status     one of the constants
     * @param string                    $detail     a translation key
     * @param array<string, string|int> $parameters for the detail
     */
    public function __construct(
        public string $id,
        public string $status,
        public string $detail,
        public array $parameters = [],
    ) {
    }
}
