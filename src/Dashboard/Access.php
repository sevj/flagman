<?php

declare(strict_types=1);

namespace Flagman\Dashboard;

use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * @internal
 */
final readonly class Access
{
    public const string VIEW = 'FLAGMAN_VIEW';
    public const string OPERATE = 'FLAGMAN_OPERATE';
    public const string ADMIN = 'FLAGMAN_ADMIN';

    public function __construct(
        private ?AuthorizationCheckerInterface $checker = null,
        private ?TokenStorageInterface $tokens = null,
    ) {
    }

    public function can(string $permission): bool
    {
        return null === $this->checker || $this->checker->isGranted($permission);
    }

    public function require(string $permission): void
    {
        if (!$this->can($permission)) {
            throw new AccessDeniedHttpException(\sprintf('Missing the %s permission.', $permission));
        }
    }

    public function operator(): string
    {
        return $this->tokens?->getToken()?->getUserIdentifier() ?: 'web';
    }

    public function signedIn(): bool
    {
        return null !== $this->tokens?->getToken()?->getUserIdentifier();
    }
}
