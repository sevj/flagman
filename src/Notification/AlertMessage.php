<?php

declare(strict_types=1);

namespace Flagman\Notification;

/**
 * A notification ready to send, in one language.
 */
final readonly class AlertMessage
{
    /**
     * @param array<string, string> $facts label => value, in display order
     * @param array<string, mixed>  $data  the machine-readable form, for webhooks
     */
    public function __construct(
        public string $subject,
        public string $headline,
        public string $title,
        public string $summary,
        public array $facts,
        public ?string $url,
        public ?string $acknowledgeUrl,
        public string $tone,
        public string $footer,
        public array $data,
    ) {
    }

    public function text(): string
    {
        $lines = [$this->headline.' · '.$this->title, $this->summary];
        foreach ($this->facts as $label => $value) {
            $lines[] = $label.': '.$value;
        }
        if (null !== $this->url) {
            $lines[] = $this->url;
        }

        return implode("\n", $lines);
    }
}
