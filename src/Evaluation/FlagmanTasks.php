<?php

declare(strict_types=1);

namespace Flagman\Evaluation;

use Switchyard\Contracts\Schedule\RecurringTask;
use Switchyard\Contracts\Schedule\RecurringTaskProviderInterface;

/**
 * The tasks Headway runs for Flagman when it is installed. Without Headway, run flagman:evaluate every minute.
 */
final readonly class FlagmanTasks implements RecurringTaskProviderInterface
{
    public function recurringTasks(): array
    {
        return [
            new RecurringTask('flagman.evaluate', 'Flagman · evaluate alerts', 'flagman:evaluate', '* * * * *', true, 'States, windows and automatic resolution of alerts'),
            new RecurringTask('flagman.prune', 'Flagman · prune resolved alerts', 'flagman:prune', '30 3 * * *', true, 'Deletes the alerts resolved long ago'),
        ];
    }
}
