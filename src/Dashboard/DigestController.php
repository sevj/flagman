<?php

declare(strict_types=1);

namespace Flagman\Dashboard;

use Flagman\Digest\Digest;
use Flagman\Digest\Digests;
use Flagman\Digest\DigestSections;
use Flagman\Digest\DigestStoreInterface;
use Flagman\Notification\Person;
use Flagman\Notification\UserDirectoryInterface;
use Flagman\Rule\Recipients;
use Flagman\Signal\AlertTypeCatalog;
use Psr\Clock\ClockInterface;
use Switchyard\Ui\Form\FormGuard;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * The digests' screens: list, editor, preview, and sending one to oneself.
 *
 * @internal
 */
final readonly class DigestController
{
    public function __construct(
        private Access $access,
        private DigestStoreInterface $store,
        private DigestSections $sections,
        private Digests $digests,
        private UserDirectoryInterface $users,
        private AlertTypeCatalog $catalog,
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private FormGuard $guard,
        private ClockInterface $clock,
        private TranslatorInterface $translator,
    ) {
    }

    #[Route('/digests', name: 'flagman_digests', methods: ['GET'])]
    public function digests(): Response
    {
        $this->access->require(Access::VIEW);
        $digests = $this->store->allDigests();
        $now = $this->clock->now();

        return $this->render('digests.html.twig', [
            'digests' => $digests,
            'sends' => $this->store->lastDigestSends(array_values(array_filter(array_map(static fn (Digest $digest): ?int => $digest->id, $digests)))),
            'next' => array_combine(array_map(static fn (Digest $digest): int => (int) $digest->id, $digests), array_map(static fn (Digest $digest): \DateTimeImmutable => $digest->nextDueAt($now), $digests)),
            'types' => $this->types(),
            'can_admin' => $this->access->can(Access::ADMIN),
        ]);
    }

    #[Route('/digests/new', name: 'flagman_digest_new', methods: ['GET'])]
    public function newDigest(): Response
    {
        $this->access->require(Access::ADMIN);

        return $this->editor(null, DigestForm::defaults(array_keys($this->types()), $this->translator->trans('digest.default_name', [], 'flagman'), date_default_timezone_get()));
    }

    #[Route('/digests/new', name: 'flagman_digest_create', methods: ['POST'])]
    public function createDigest(Request $request): Response
    {
        $this->access->require(Access::ADMIN);
        $this->guard->check($request, 'flagman_digest_create');

        return $this->save($request, null);
    }

    #[Route('/digests/{id}', name: 'flagman_digest', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function digest(int $id): Response
    {
        $this->access->require(Access::VIEW);
        $digest = $this->find($id);

        return $this->editor($digest, DigestForm::values($digest));
    }

    #[Route('/digests/{id}', name: 'flagman_digest_update', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function updateDigest(Request $request, int $id): Response
    {
        $this->access->require(Access::ADMIN);
        $this->guard->check($request, 'flagman_digest_update', (string) $id);

        return $this->save($request, $this->find($id));
    }

    #[Route('/digests/{id}/toggle', name: 'flagman_digest_toggle', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function toggleDigest(Request $request, int $id): RedirectResponse
    {
        $this->access->require(Access::ADMIN);
        $this->guard->check($request, 'flagman_digest_toggle', (string) $id);
        $digest = $this->find($id);
        // Turned back on, it waits for its next due time instead of sending what it missed.
        $this->store->saveDigest($digest->enabled ? $digest->withEnabled(false) : $digest->withEnabled(true)->withLastDueAt($digest->latestDueAt($this->clock->now())));

        return new RedirectResponse($this->urls->generate('flagman_digests'));
    }

    #[Route('/digests/{id}/delete', name: 'flagman_digest_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function deleteDigest(Request $request, int $id): RedirectResponse
    {
        $this->access->require(Access::ADMIN);
        $this->guard->check($request, 'flagman_digest_delete', (string) $id);
        $this->store->deleteDigest($id);

        return new RedirectResponse($this->urls->generate('flagman_digests'));
    }

    #[Route('/digests/{id}/send', name: 'flagman_digest_send', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function sendDigest(Request $request, int $id): RedirectResponse
    {
        $this->access->require(Access::VIEW);
        $this->guard->check($request, 'flagman_digest_send', (string) $id);
        $digest = $this->find($id);
        $me = $this->me();
        $error = null === $me ? 'digest.no_address' : $this->digests->sendTo($digest, $me);

        return new RedirectResponse($this->urls->generate('flagman_digest', ['id' => $id] + (null === $error ? ['sent' => 1] : ['send_error' => mb_substr($error, 0, 300)])));
    }

    #[Route('/digests/{id}/preview', name: 'flagman_digest_preview', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function preview(int $id): Response
    {
        $this->access->require(Access::VIEW);

        return new Response($this->digests->preview($this->find($id), $this->me()), 200, ['X-Frame-Options' => 'SAMEORIGIN']);
    }

    private function save(Request $request, ?Digest $existing): Response
    {
        $values = $request->request->all();
        try {
            $digest = $this->store->saveDigest(DigestForm::digest($values, array_keys($this->types()), $existing, $this->access->operator(), $this->clock->now()));
        } catch (\InvalidArgumentException $exception) {
            return $this->editor($existing, $values, $exception->getMessage(), 422);
        }

        return new RedirectResponse($this->urls->generate('flagman_digest', ['id' => $digest->id, 'saved' => 1]));
    }

    /**
     * @param array<mixed> $values
     */
    private function editor(?Digest $digest, array $values, ?string $error = null, int $status = 200): Response
    {
        return $this->render('digest.html.twig', [
            'digest' => $digest,
            'values' => $values,
            'error' => $error,
            'products' => $this->sections->byProduct(),
            'types' => $this->types(),
            'users' => $this->users->all(),
            'roles' => $this->roles(),
            'timezones' => \DateTimeZone::listIdentifiers(),
            'next' => $digest?->nextDueAt($this->clock->now()),
            'sends' => null === $digest?->id ? [] : ($this->store->lastDigestSends([$digest->id])[$digest->id] ?? []),
            'can_admin' => $this->access->can(Access::ADMIN),
        ], $status);
    }

    /**
     * @return array<string, \Switchyard\Contracts\Digest\DigestSectionType> id => type, in the editor's order
     */
    private function types(): array
    {
        $types = [];
        foreach ($this->sections->byProduct() as $list) {
            foreach ($list as $type) {
                $types[$type->id] = $type;
            }
        }

        return $types;
    }

    /**
     * @return list<string>
     */
    private function roles(): array
    {
        $roles = [Recipients::SUITE_ADMIN];
        foreach (array_keys($this->catalog->byProduct()) as $product) {
            if ('switchyard' !== $product) {
                $roles[] = $product.':operator';
                $roles[] = $product.':viewer';
            }
        }

        return $roles;
    }

    private function find(int $id): Digest
    {
        return $this->store->digest($id) ?? throw new NotFoundHttpException(\sprintf('No digest %d.', $id));
    }

    private function me(): ?Person
    {
        $email = $this->access->operator();

        return $this->users->users([$email])[0] ?? (false !== filter_var($email, \FILTER_VALIDATE_EMAIL) ? new Person($email, false) : null);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function render(string $template, array $context, int $status = 200): Response
    {
        return new Response($this->twig->render('@Flagman/'.$template, $context), $status);
    }
}
