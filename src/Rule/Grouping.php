<?php

declare(strict_types=1);

namespace Flagman\Rule;

enum Grouping: string
{
    case Subject = 'subject';
    case Rule = 'rule';
}
