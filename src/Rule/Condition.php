<?php

declare(strict_types=1);

namespace Flagman\Rule;

use Switchyard\Contracts\Signal\Measure;
use Switchyard\Contracts\Signal\SignalState;

final class Condition
{
    /**
     * Whether a state counts as bad for a rule: a plain state is bad as soon as it is reported; a measured state
     * is bad past the rule's threshold (or the measure's default when the rule has none).
     */
    public static function stateIsBad(Rule $rule, SignalState $state, ?Measure $measure): bool
    {
        if (null === $measure) {
            return true;
        }
        if (null === $state->value) {
            return false;
        }

        $threshold = $rule->threshold ?? $measure->defaultThreshold;

        return $measure->higherIsWorse ? $state->value > $threshold : $state->value < $threshold;
    }
}
