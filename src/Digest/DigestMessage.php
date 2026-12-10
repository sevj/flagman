<?php

declare(strict_types=1);

namespace Flagman\Digest;

use Switchyard\Contracts\Digest\DigestSection;

/**
 * A digest as one recipient gets it: already translated in their locale.
 */
final readonly class DigestMessage
{
    /**
     * @param list<DigestSection> $sections
     */
    public function __construct(
        public string $subject,
        public string $title,
        public string $period,
        public array $sections,
        public string $tone,
        public string $empty,
        public string $footer,
        public string $locale,
    ) {
    }

    public function text(): string
    {
        $lines = [$this->title, $this->period, ''];
        if ([] === $this->sections) {
            $lines[] = $this->empty;
        }
        foreach ($this->sections as $section) {
            $lines[] = '## '.$section->title.(null === $section->count ? '' : ' ('.$section->count.')');
            foreach ($section->facts as $fact) {
                $lines[] = '- '.$fact->label.': '.$fact->value;
            }
            foreach ($section->cards as $card) {
                $facts = implode(', ', array_map(static fn ($fact): string => $fact->label.' '.$fact->value, $card->facts));
                $lines[] = '- '.$card->title.(null !== $card->subtitle && '' !== $card->subtitle ? ' · '.$card->subtitle : '').('' !== $facts ? ' ('.$facts.')' : '');
            }
            foreach ($section->table->rows ?? [] as $row) {
                $lines[] = '  '.implode(' · ', array_map(static fn ($cell): string => $cell->text, $row->cells));
            }
            if (null !== $section->url) {
                $lines[] = ($section->urlLabel ?? $section->title).': '.$section->url;
            }
            $lines[] = '';
        }
        $lines[] = '-- ';
        $lines[] = $this->footer;

        return implode("\n", $lines)."\n";
    }
}
