<?php

declare(strict_types=1);

namespace Flagman\Dashboard\Suite;

use Flagman\Dashboard\AccountController;
use Switchyard\Kit\Account\AccountSection;
use Switchyard\Kit\Account\AccountSectionProviderInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * "My notifications" in the user menu and on the account page. Registered only with switchyard-kit 0.4.
 *
 * @internal
 */
final readonly class FlagmanAccountSection implements AccountSectionProviderInterface
{
    public function __construct(
        private TranslatorInterface $translator,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function product(): string
    {
        return 'flagman';
    }

    public function sections(): iterable
    {
        yield new AccountSection(
            'notifications',
            $this->translator->trans('account.title', [], 'flagman'),
            $this->urls->generate(AccountController::ROUTE),
            $this->translator->trans('account.description', [], 'flagman'),
        );
    }
}
