<?php

declare(strict_types=1);

namespace Flagman\Digest;

use Flagman\Notification\Person;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Twig\Environment;

final readonly class DigestCourier implements DigestCourierInterface
{
    public function __construct(
        private ?MailerInterface $mailer,
        private Environment $twig,
        private ?string $sender = null,
    ) {
    }

    public function send(Person $person, DigestMessage $message): void
    {
        if (null === $this->mailer) {
            throw new \LogicException('Flagman sends digests through Symfony Mailer, which is not configured.');
        }

        $email = (new Email())
            ->to(new Address($person->email, $person->name ?? ''))
            ->subject($message->subject)
            ->text($message->text())
            ->html($this->html($message));
        if (null !== $this->sender) {
            $email->from(Address::create($this->sender));
        }

        $this->mailer->send($email);
    }

    public function html(DigestMessage $message): string
    {
        return $this->twig->render('@Flagman/email/digest.html.twig', ['message' => $message]);
    }
}
