<?php

declare(strict_types=1);

namespace Flagman\Tests\Unit\Notification;

use Flagman\Notification\AlertMessage;
use Flagman\Notification\Channels;
use Flagman\Notification\Courier;
use Flagman\Notification\Person;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

final class CourierTest extends TestCase
{
    public function testAWebhookReceivesTheDataOfTheMessageAsJson(): void
    {
        $requests = [];
        $http = new MockHttpClient(static function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = [$method, $url, $options['body'] ?? ''];

            return new MockResponse('', ['http_code' => 204]);
        });

        (new Courier(new Channels(['erp' => 'https://erp.example/hooks/flagman']), null, $this->twig(), $http))->channel('erp', $this->message());

        self::assertCount(1, $requests);
        self::assertSame(['POST', 'https://erp.example/hooks/flagman'], [$requests[0][0], $requests[0][1]]);
        self::assertSame(['reason' => 'opened', 'count' => 3], json_decode(\is_string($requests[0][2]) ? $requests[0][2] : '', true));
    }

    public function testAWebhookThatAnswersAnErrorRefusesTheMessage(): void
    {
        $courier = new Courier(new Channels(['erp' => 'https://erp.example/hooks/flagman']), null, $this->twig(), new MockHttpClient(new MockResponse('nope', ['http_code' => 500])));

        $this->expectException(\RuntimeException::class);

        $courier->channel('erp', $this->message());
    }

    public function testAnEmailGoesFromTheSenderToThePersonWithTheMessageAsTextAndHtml(): void
    {
        $mailer = new class implements MailerInterface {
            public ?RawMessage $sent = null;

            public function send(RawMessage $message, ?Envelope $envelope = null): void
            {
                $this->sent = $message;
            }
        };

        (new Courier(new Channels([]), $mailer, $this->twig(), null, 'alerts@ember.test'))->email(new Person('ana@ember.test', true, name: 'Ana'), $this->message());

        $email = $mailer->sent;
        self::assertInstanceOf(Email::class, $email);
        self::assertSame('"Ana" <ana@ember.test>', $email->getTo()[0]->toString());
        self::assertSame('alerts@ember.test', $email->getFrom()[0]->getAddress());
        self::assertSame('[CRITICAL] fluxx · Workflow failures', $email->getSubject());
        self::assertSame('<p>[CRITICAL] fluxx · Workflow failures</p>', $email->getHtmlBody());
        self::assertStringContainsString('step push_erp failed', (string) $email->getTextBody());
    }

    public function testWithoutMailerAnEmailIsRefused(): void
    {
        $this->expectException(\LogicException::class);

        (new Courier(new Channels([]), null, $this->twig()))->email(new Person('ana@ember.test', true), $this->message());
    }

    private function twig(): Environment
    {
        return new Environment(new ArrayLoader(['@Flagman/email/alert.html.twig' => '<p>{{ message.subject }}</p>']));
    }

    private function message(): AlertMessage
    {
        return new AlertMessage(
            subject: '[CRITICAL] fluxx · Workflow failures',
            headline: 'CRITICAL · OPENED',
            title: 'Workflow failures',
            summary: 'step push_erp failed',
            facts: ['Product' => 'fluxx'],
            url: null,
            acknowledgeUrl: null,
            tone: 'bad',
            footer: 'footer',
            data: ['reason' => 'opened', 'count' => 3],
        );
    }
}
