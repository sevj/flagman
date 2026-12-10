<?php

declare(strict_types=1);

namespace Flagman\Tests\Functional;

use Flagman\Notification\AlertMessage;
use Flagman\Tests\Fixtures\TestKernel;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

final class AlertEmailTest extends KernelTestCase
{
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    public function testAnAlertEmailIsDrawnWithTheSuiteEmailLayout(): void
    {
        $html = $this->render($this->message(acknowledgeUrl: 'https://ops.test/ack/1', tone: 'bad'));

        self::assertStringContainsString('<title>[CRITICAL] fluxx · Workflow failures</title>', $html);
        self::assertStringContainsString('border-left:3px solid #FF8A7A', $html);
        self::assertStringContainsString('color:#FF8A7A">CRITICAL · ALERT OPENED</p>', $html);
        self::assertStringContainsString('>Workflow failures</h1>', $html);
        self::assertStringContainsString('>orders_sync failed: timeout &amp; retry</p>', $html);
        self::assertStringContainsString('white-space:nowrap">Occurrences</td>', $html);
        self::assertMatchesRegularExpression('#<a href="https://ops.test/ack/1" style="[^"]*background:\#F0B429;[^"]*">Acknowledge</a>#', $html);
        self::assertMatchesRegularExpression('#<a href="https://ops.test/alerts/1" style="[^"]*background:\#1A1D21;[^"]*">Open the alert</a>#', $html);
        self::assertStringContainsString('>Sent by Flagman.</td>', $html);
    }

    public function testWithoutAnAcknowledgeLinkOpeningTheAlertIsThePrimaryButton(): void
    {
        $html = $this->render($this->message(acknowledgeUrl: null, tone: 'ok'));

        self::assertStringContainsString('border-left:3px solid #8FD69C', $html);
        self::assertStringNotContainsString('Acknowledge', $html);
        self::assertMatchesRegularExpression('#<a href="https://ops.test/alerts/1" style="[^"]*background:\#F0B429;[^"]*">Open the alert</a>#', $html);
    }

    private function render(AlertMessage $message): string
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        return $twig->render('@Flagman/email/alert.html.twig', ['message' => $message]);
    }

    private function message(?string $acknowledgeUrl, string $tone): AlertMessage
    {
        return new AlertMessage(
            subject: '[CRITICAL] fluxx · Workflow failures',
            headline: 'CRITICAL · ALERT OPENED',
            title: 'Workflow failures',
            summary: 'orders_sync failed: timeout & retry',
            facts: ['Product' => 'fluxx', 'Occurrences' => '3'],
            url: 'https://ops.test/alerts/1',
            acknowledgeUrl: $acknowledgeUrl,
            tone: $tone,
            footer: 'Sent by Flagman.',
            data: [],
        );
    }
}
