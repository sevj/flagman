<?php

declare(strict_types=1);

namespace Flagman\Tests\Fixtures;

use Flagman\Digest\DigestCourierInterface;
use Flagman\Digest\DigestMessage;
use Flagman\Notification\Person;

final class FakeDigestCourier implements DigestCourierInterface
{
    /**
     * @var list<array{to: string, message: DigestMessage}>
     */
    public array $sent = [];

    /**
     * @var list<string> addresses that refuse every message
     */
    public array $broken = [];

    public function send(Person $person, DigestMessage $message): void
    {
        if (\in_array($person->email, $this->broken, true)) {
            throw new \RuntimeException('mailbox_full');
        }

        $this->sent[] = ['to' => $person->email, 'message' => $message];
    }

    public function html(DigestMessage $message): string
    {
        return '<p>'.$message->title.'</p>';
    }

    /**
     * @return list<string>
     */
    public function recipients(): array
    {
        return array_column($this->sent, 'to');
    }
}
