<?php

declare(strict_types=1);

namespace Flagman\Tests\Functional;

use Flagman\Digest\DigestStoreInterface;
use Flagman\Digest\FlagmanDigestSections;
use Flagman\Storage\DbalStorage;
use Flagman\Tests\Fixtures\TestKernel;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;

final class DigestScreensTest extends WebTestCase
{
    private KernelBrowser $browser;

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    protected function setUp(): void
    {
        @unlink(TestKernel::database());
        $this->browser = self::createClient();
        $storage = self::getContainer()->get(DbalStorage::class);
        \assert($storage instanceof DbalStorage);
        $storage->setup();
    }

    public function testADigestIsCreatedPreviewedAndListed(): void
    {
        self::assertStringContainsString('No digest yet.', $this->page('/switchyard/flagman/digests'));

        $crawler = $this->browser->request('GET', '/switchyard/flagman/digests/new');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Morning report', $crawler->html());
        $form = $crawler->selectButton('Save the digest')->form();
        $form['time'] = '06:30';
        $form['timezone'] = 'Europe/Paris';
        $form['emails'] = 'team@demo.test';
        $this->browser->submit($form);
        self::assertResponseRedirects();

        $digests = $this->store()->allDigests();
        self::assertCount(1, $digests);
        $digest = $digests[0];
        self::assertSame([FlagmanDigestSections::ALERTS], $digest->sections);
        self::assertSame(['team@demo.test'], $digest->recipients->emails);
        self::assertNotNull($digest->lastDueAt, 'a new digest waits for its next due time');

        $editor = $this->page('/switchyard/flagman/digests/'.$digest->id.'?saved=1');
        self::assertStringContainsString('Digest saved.', $editor);
        self::assertStringContainsString('/switchyard/flagman/digests/'.$digest->id.'/preview', $editor);
        self::assertStringContainsString('every day at 06:30', $editor);

        $preview = $this->page('/switchyard/flagman/digests/'.$digest->id.'/preview');
        self::assertStringContainsString('<title>Morning report · ', $preview);
        self::assertStringContainsString('Nothing to report for this period.', $preview);

        $list = $this->page('/switchyard/flagman/digests');
        self::assertStringContainsString('Morning report', $list);
        self::assertStringContainsString('Never sent.', $list);
        self::assertStringContainsString('team@demo.test', $list);
    }

    public function testADigestWithoutRecipientIsRefused(): void
    {
        $crawler = $this->browser->request('GET', '/switchyard/flagman/digests/new');
        $form = $crawler->selectButton('Save the digest')->form();
        $roles = $form['roles'];
        \assert(\is_array($roles));
        foreach ($roles as $role) {
            \assert($role instanceof ChoiceFormField);
            $role->untick();
        }
        $this->browser->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Choose at least one recipient', (string) $this->browser->getResponse()->getContent());
        self::assertSame([], $this->store()->allDigests());
    }

    private function page(string $url): string
    {
        $this->browser->request('GET', $url);
        self::assertResponseIsSuccessful($url);

        return (string) $this->browser->getResponse()->getContent();
    }

    private function store(): DigestStoreInterface
    {
        $store = self::getContainer()->get(DbalStorage::class);
        \assert($store instanceof DigestStoreInterface);

        return $store;
    }
}
