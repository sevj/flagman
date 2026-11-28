<?php

declare(strict_types=1);

namespace Flagman\Evaluation;

use Switchyard\Contracts\Signal\SignalEvent;

/**
 * Evaluates an event away from the request or the worker that emitted it. Route it to a transport of yours
 * ("flagman" in the docs); without routing it runs at once.
 */
final readonly class EvaluateSignal
{
    public function __construct(public SignalEvent $event)
    {
    }
}
