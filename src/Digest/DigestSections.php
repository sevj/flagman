<?php

declare(strict_types=1);

namespace Flagman\Digest;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Switchyard\Contracts\Digest\DigestPeriod;
use Switchyard\Contracts\Digest\DigestSection;
use Switchyard\Contracts\Digest\DigestSectionProviderInterface;
use Switchyard\Contracts\Digest\DigestSectionType;

/**
 * The sections the installed products offer to the digests, and the way to ask one for a period.
 */
final class DigestSections
{
    /** @var array<string, array{DigestSectionType, DigestSectionProviderInterface}>|null */
    private ?array $types = null;

    /**
     * @param iterable<DigestSectionProviderInterface> $providers
     */
    public function __construct(
        private readonly iterable $providers,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    public function get(string $id): ?DigestSectionType
    {
        return ($this->types()[$id] ?? null)[0] ?? null;
    }

    /**
     * @return array<string, list<DigestSectionType>> product => its section types
     */
    public function byProduct(): array
    {
        $products = [];
        foreach ($this->types() as [$type]) {
            $products[$type->product()][] = $type;
        }

        return $products;
    }

    /**
     * The section, or null when its product has nothing to say, is not installed any more, or failed: one product's
     * failure never stops a digest.
     */
    public function section(string $id, DigestPeriod $period, string $locale): ?DigestSection
    {
        $provider = ($this->types()[$id] ?? null)[1] ?? null;
        if (null === $provider) {
            return null;
        }

        try {
            return $provider->digestSection($id, $period, $locale);
        } catch (\Throwable $exception) {
            $this->logger->error('The digest section {section} failed: {error}', ['section' => $id, 'error' => $exception->getMessage(), 'exception' => $exception]);

            return null;
        }
    }

    public function reset(): void
    {
        $this->types = null;
    }

    /**
     * @return array<string, array{DigestSectionType, DigestSectionProviderInterface}>
     */
    private function types(): array
    {
        if (null === $this->types) {
            $this->types = [];
            foreach ($this->providers as $provider) {
                foreach ($provider->digestSectionTypes() as $type) {
                    $this->types[$type->id] ??= [$type, $provider];
                }
            }
        }

        return $this->types;
    }
}
