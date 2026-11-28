<?php

declare(strict_types=1);

namespace Flagman\Evaluation;

interface TickLogInterface
{
    public function beat(\DateTimeImmutable $at): void;

    public function lastBeat(): ?\DateTimeImmutable;
}
