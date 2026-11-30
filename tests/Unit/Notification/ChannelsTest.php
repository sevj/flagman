<?php

declare(strict_types=1);

namespace Flagman\Tests\Unit\Notification;

use Flagman\Notification\AcknowledgeLinks;
use Flagman\Notification\Channels;
use Flagman\Tests\Fixtures\NoRoutes;
use Flagman\Tests\Fixtures\QueryRoutes;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\UriSigner;

final class ChannelsTest extends TestCase
{
    public function testAWebhookIsAnHttpUrlAndAChatChannelIsNamedByItsScheme(): void
    {
        $channels = new Channels(['erp' => 'HTTPS://erp.example/hooks/flagman', 'ops_teams' => 'microsoftteams://default', 'dev' => 'slack://token@default?channel=dev']);

        self::assertSame('webhook', $channels->transport('erp'));
        self::assertSame('microsoftteams', $channels->transport('ops_teams'));
        self::assertSame('slack', $channels->transport('dev'));
        self::assertFalse($channels->has('email'));
    }

    public function testAnUnknownChannelIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new Channels([]))->dsn('ops_teams');
    }

    public function testAnAcknowledgeLinkIsSignedForSevenDaysAndCannotBeTamperedWith(): void
    {
        $urls = new QueryRoutes();
        $links = new AcknowledgeLinks($urls, new UriSigner('secret'));
        $now = new \DateTimeImmutable();

        $link = $links->for(12, 'ana@ember.test', $now);

        self::assertNotNull($link);
        self::assertTrue($links->check($link));
        self::assertFalse($links->check(str_replace('id=12', 'id=13', $link)));
        self::assertFalse($links->check((string) $links->for(12, 'ana@ember.test', $now->modify('-8 days'))), 'a week old link has expired');
        self::assertNull((new AcknowledgeLinks(new NoRoutes(), new UriSigner('secret')))->for(12, 'ana@ember.test', $now), 'no route, no link');
    }
}
