<?php

declare(strict_types=1);

namespace Flagman\Notification;

use Flagman\Alert\AlertStoreInterface;
use Flagman\Rule\RuleStoreInterface;
use Psr\Clock\ClockInterface;

/**
 * Tries the failed sends again once their delay is up, on every evaluation tick.
 */
final readonly class Retries
{
    public function __construct(
        private DeliveryLogInterface $log,
        private AlertStoreInterface $alerts,
        private RuleStoreInterface $rules,
        private UserDirectoryInterface $users,
        private Notifications $notifications,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return int how many sends were tried again
     */
    public function run(): int
    {
        $now = $this->clock->now();
        $due = $this->log->dueRetries($now);
        foreach ($due as $delivery) {
            $alert = null === $delivery->alertId ? null : $this->alerts->alert($delivery->alertId);
            $rule = null === $alert ? null : $this->rules->rule($alert->ruleId);
            if (null === $alert || null === $rule) {
                $this->notifications->stopRetrying($delivery, 'The alert or its rule was deleted before the message could be sent.');
                continue;
            }

            $person = Channels::EMAIL === $delivery->channel
                ? ($this->users->users([$delivery->recipient])[0] ?? new Person($delivery->recipient, false))
                : null;
            $this->notifications->retry($delivery, $alert, $rule, $person, $now);
        }

        return \count($due);
    }
}
