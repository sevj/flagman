<?php

declare(strict_types=1);

namespace Flagman\Notification;

use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Notifier\Message\ChatMessage;
use Symfony\Component\Notifier\Transport;
use Symfony\Component\Notifier\Transport\TransportInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Twig\Environment;

/**
 * Sends one message on one channel. Throws when the channel refuses it.
 */
final class Courier implements CourierInterface
{
    /**
     * @var array<string, TransportInterface>
     */
    private array $transports = [];

    public function __construct(
        private readonly Channels $channels,
        private readonly ?MailerInterface $mailer,
        private readonly Environment $twig,
        private readonly ?HttpClientInterface $http = null,
        private readonly ?string $sender = null,
    ) {
    }

    public function email(Person $person, AlertMessage $message): void
    {
        if (null === $this->mailer) {
            throw new \LogicException('Flagman sends emails through Symfony Mailer, which is not configured.');
        }

        $email = (new Email())
            ->to(new Address($person->email, $person->name ?? ''))
            ->subject($message->subject)
            ->text($message->text())
            ->html($this->twig->render('@Flagman/email/alert.html.twig', ['message' => $message]));
        if (null !== $this->sender) {
            $email->from(Address::create($this->sender));
        }

        $this->mailer->send($email);
    }

    public function channel(string $name, AlertMessage $message): void
    {
        if ($this->channels->isWebhook($name)) {
            if (null === $this->http) {
                throw new \LogicException('Flagman needs symfony/http-client for webhook channels.');
            }
            $this->http->request('POST', $this->channels->dsn($name), ['json' => $message->data, 'timeout' => 10])->getStatusCode() >= 300
                && throw new \RuntimeException('The webhook answered with an error status.');

            return;
        }

        $this->transport($name)->send(new ChatMessage($message->text()));
    }

    private function transport(string $name): TransportInterface
    {
        return $this->transports[$name] ??= Transport::fromDsn($this->channels->dsn($name), null, $this->http);
    }
}
