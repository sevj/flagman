<?php

declare(strict_types=1);

namespace Flagman\Dashboard;

use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Where Flagman's health is: its block of the Switchyard suite's general page.
 *
 * @internal
 */
final class SuiteHealth
{
    public const string FRAGMENT = 'flagman';

    /**
     * "/switchyard#flagman", from the suite's route when it is loaded.
     */
    public static function url(UrlGeneratorInterface $urls): string
    {
        try {
            return $urls->generate('switchyard_home', ['_fragment' => self::FRAGMENT]);
        } catch (\Throwable) {
            return '/switchyard#'.self::FRAGMENT;
        }
    }
}
