<?php

declare(strict_types=1);

namespace Flagman\Notification;

use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Signed links that let the recipient of an email acknowledge an alert. The link opens a page with a single
 * button: mail scanners that follow links never acknowledge anything.
 */
final readonly class AcknowledgeLinks
{
    public const string ROUTE = 'flagman_acknowledge_link';

    public function __construct(
        private UrlGeneratorInterface $urls,
        private UriSigner $signer,
        private int $lifetime = 7 * 86400,
    ) {
    }

    public function for(int $alertId, string $email, \DateTimeImmutable $now): ?string
    {
        try {
            $url = $this->urls->generate(self::ROUTE, ['id' => $alertId, 'by' => $email], UrlGeneratorInterface::ABSOLUTE_URL);
        } catch (\Throwable) {
            return null;
        }

        return $this->signer->sign($url, $now->modify(\sprintf('+%d seconds', $this->lifetime)));
    }

    public function check(string $uri): bool
    {
        return $this->signer->check($uri);
    }
}
