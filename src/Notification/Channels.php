<?php

declare(strict_types=1);

namespace Flagman\Notification;

/**
 * The channels declared in the configuration, by name. Their DSN stay here and never reach the screens.
 */
final readonly class Channels
{
    public const string EMAIL = 'email';

    /**
     * @param array<string, string> $dsns name => Notifier DSN ("slack://…", "microsoftteams://…") or webhook URL ("https://…")
     */
    public function __construct(private array $dsns)
    {
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->dsns);
    }

    public function has(string $name): bool
    {
        return isset($this->dsns[$name]);
    }

    public function dsn(string $name): string
    {
        return $this->dsns[$name] ?? throw new \InvalidArgumentException(\sprintf('No Flagman channel is named "%s".', $name));
    }

    public function isWebhook(string $name): bool
    {
        return 1 === preg_match('#^https?://#i', $this->dsn($name));
    }

    /**
     * @return string "webhook", or the scheme of the Notifier DSN: "slack", "microsoftteams"…
     */
    public function transport(string $name): string
    {
        if ($this->isWebhook($name)) {
            return 'webhook';
        }

        return strtolower(explode('://', $this->dsn($name), 2)[0]);
    }
}
