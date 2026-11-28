<?php

declare(strict_types=1);

namespace Flagman\Evaluation;

final readonly class EvaluateSignalHandler
{
    public function __construct(private Evaluator $evaluator)
    {
    }

    public function __invoke(EvaluateSignal $message): void
    {
        $this->evaluator->onEvent($message->event);
    }
}
