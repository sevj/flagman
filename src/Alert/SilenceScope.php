<?php

declare(strict_types=1);

namespace Flagman\Alert;

enum SilenceScope: string
{
    case Everything = 'everything';
    case Rule = 'rule';
    case Alert = 'alert';
}
