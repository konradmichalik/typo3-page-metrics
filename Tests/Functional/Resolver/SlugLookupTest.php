<?php

declare(strict_types=1);

/*
 * This file is part of the "typo3_page_metrics" TYPO3 CMS extension.
 *
 * (c) 2026 Konrad Michalik <hej@konradmichalik.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KonradMichalik\Typo3PageMetrics\Tests\Functional\Resolver;

use KonradMichalik\Typo3PageMetrics\Resolver\SlugLookup;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * SlugLookupTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class SlugLookupTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['konradmichalik/typo3-page-metrics'];

    private SlugLookup $subject;

    private Site $main;

    private Site $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__.'/Fixtures/slug-lookup-pages.csv');
        $this->writeSite('main', 1, 'https://example.com/');
        $this->writeSite('other', 10, 'https://other.example/');
        $siteFinder = $this->get(SiteFinder::class);
        $this->main = $siteFinder->getSiteByIdentifier('main');
        $this->other = $siteFinder->getSiteByIdentifier('other');
        $this->subject = $this->get(SlugLookup::class);
    }

    public function testFindsDefaultLanguagePageBySlug(): void
    {
        self::assertSame(2, $this->subject->find('/about', 0, $this->main));
    }

    public function testFindsRootPageBySlashSlug(): void
    {
        self::assertSame(1, $this->subject->find('/', 0, $this->main));
    }

    public function testResolvesTranslatedPageToDefaultLanguageParentUid(): void
    {
        self::assertSame(2, $this->subject->find('/en/about', 1, $this->main));
    }

    public function testReturnsNullWhenNoSlugMatches(): void
    {
        self::assertNull($this->subject->find('/does-not-exist', 0, $this->main));
    }

    public function testReturnsNullWhenSlugExistsOnlyInAnotherLanguage(): void
    {
        self::assertNull($this->subject->find('/en/about', 0, $this->main));
    }

    public function testTwoSitesSharingASlugEachGetTheirOwnPage(): void
    {
        self::assertSame(2, $this->subject->find('/about', 0, $this->main));
        self::assertSame(11, $this->subject->find('/about', 0, $this->other));
    }

    public function testReturnsNullWhenTheSlugOnlyExistsOnAnotherSite(): void
    {
        self::assertNull($this->subject->find('/team', 0, $this->other));
    }

    public function testIgnoresAWorkspaceVersionOfAPageWithTheSameSlug(): void
    {
        self::assertSame(5, $this->subject->find('/team', 0, $this->main));
    }

    public function testIgnoresAPageThatExistsOnlyInAWorkspace(): void
    {
        self::assertNull($this->subject->find('/draft-only', 0, $this->main));
    }

    public function testIgnoresAPageThatBelongsToNoSite(): void
    {
        self::assertNull($this->subject->find('/orphan', 0, $this->main));
    }

    private function writeSite(string $identifier, int $rootPageId, string $base): void
    {
        $this->get(SiteWriter::class)->write($identifier, [
            'rootPageId' => $rootPageId,
            'base' => $base,
            'languages' => [
                0 => [
                    'title' => 'English',
                    'enabled' => true,
                    'languageId' => 0,
                    'base' => '/',
                    'locale' => 'en_US.UTF-8',
                    'navigationTitle' => 'English',
                    'flag' => 'us',
                ],
            ],
            'errorHandling' => [],
            'routes' => [],
        ]);
    }
}
