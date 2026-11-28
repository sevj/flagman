<?php

declare(strict_types=1);

namespace Flagman\Notification;

interface CourierInterface
{
    /**
     * @throws \Throwable when the message could not be sent
     */
    public function email(Person $person, AlertMessage $message): void;

    /**
     * @throws \Throwable when the channel refused the message
     */
    public function channel(string $name, AlertMessage $message): void;
}
