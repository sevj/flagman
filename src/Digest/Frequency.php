<?php

declare(strict_types=1);

namespace Flagman\Digest;

enum Frequency: string
{
    case Daily = 'daily';
    case Weekly = 'weekly';

    public function interval(): string
    {
        return match ($this) {
            self::Daily => '1 day',
            self::Weekly => '7 days',
        };
    }
}
