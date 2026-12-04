<?php

declare(strict_types=1);

namespace Flagman\Tests\Functional;

use Flagman\Storage\DbalStorage;
use Flagman\Tests\Fixtures\HostUsersTestKernel;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HostUsersTest extends WebTestCase
{
    protected static function getKernelClass(): string
    {
        return HostUsersTestKernel::class;
    }

    public function testAUserOfTheHostReachesTheirNotificationsWithoutTheSuitesAccountPage(): void
    {
        @unlink(HostUsersTestKernel::database());
        $browser = self::createClient();
        $storage = self::getContainer()->get(DbalStorage::class);
        \assert($storage instanceof DbalStorage);
        $storage->setup();

        $browser->request('GET', '/switchyard/me/notifications', server: ['PHP_AUTH_USER' => 'host@demo.test', 'PHP_AUTH_PW' => 'secret']);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.sy-head .sub', 'host@demo.test');
    }
}
