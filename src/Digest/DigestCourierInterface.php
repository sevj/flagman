<?php

declare(strict_types=1);

namespace Flagman\Digest;

use Flagman\Notification\Person;

interface DigestCourierInterface
{
    /**
     * @throws \Throwable when the message could not be sent
     */
    public function send(Person $person, DigestMessage $message): void;

    public function html(DigestMessage $message): string;
}
