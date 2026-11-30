<?php

declare(strict_types=1);

namespace Flagman\Tests\Unit\Notification;

use Flagman\Notification\Person;
use Flagman\Notification\RecipientResolver;
use Flagman\Rule\Recipients;
use Flagman\Tests\Fixtures\FakeUsers;
use PHPUnit\Framework\TestCase;

final class RecipientResolverTest extends TestCase
{
    public function testEachAddressComesOnceAndAUserWinsOverTheSameFreeAddress(): void
    {
        $resolver = new RecipientResolver(new FakeUsers(
            [new Person('Ana@Ember.test', true, 'fr', 'Ana'), new Person('tom@ember.test', true)],
            ['fluxx:operator' => ['ana@ember.test', 'tom@ember.test']],
        ));

        $people = $resolver->people(new Recipients(['ana@ember.test'], ['fluxx:operator'], ['ANA@ember.test', 'ops@partner.example']));

        self::assertSame(['Ana@Ember.test', 'tom@ember.test', 'ops@partner.example'], array_map(static fn (Person $person): string => $person->email, $people));
        self::assertSame([true, true, false], array_map(static fn (Person $person): bool => $person->user, $people));
        self::assertSame('fr', $people[0]->locale, 'the user, with their locale, not the free address');
    }

    public function testARoleNobodyHoldsAndAnUnknownUserNotifyNobody(): void
    {
        $resolver = new RecipientResolver(new FakeUsers());

        self::assertSame([], $resolver->people(new Recipients(['gone@ember.test'], ['suite_admin'])));
    }
}
