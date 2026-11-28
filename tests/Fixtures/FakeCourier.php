<?php

declare(strict_types=1);

namespace Flagman\Tests\Fixtures;

use Flagman\Notification\AlertMessage;
use Flagman\Notification\CourierInterface;
use Flagman\Notification\Person;

final class FakeCourier implements CourierInterface
{
    /**
     * @var list<array{to: string, subject: string, message: AlertMessage}>
     */
    public array $sent = [];

    /**
     * @var list<string> channels that refuse every message
     */
    public array $broken = [];

    public function email(Person $person, AlertMessage $message): void
    {
        $this->sent[] = ['to' => $person->email, 'subject' => $message->subject, 'message' => $message];
    }

    public function channel(string $name, AlertMessage $message): void
    {
        if (\in_array($name, $this->broken, true)) {
            throw new \RuntimeException('channel_not_found');
        }

        $this->sent[] = ['to' => '#'.$name, 'subject' => $message->subject, 'message' => $message];
    }

    public function first(): AlertMessage
    {
        return $this->sent[0]['message'] ?? throw new \LogicException('Nothing was sent.');
    }

    /**
     * @return list<string>
     */
    public function recipients(): array
    {
        return array_column($this->sent, 'to');
    }
}
