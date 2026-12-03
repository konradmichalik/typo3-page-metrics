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

use KonradMichalik\Typo3PageMetrics\Domain\ValueObject\ResolvedUrl;
use KonradMichalik\Typo3PageMetrics\Resolver\Resolver;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * ResolverMultiSiteTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class ResolverMultiSiteTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['konradmichalik/typo3-page-metrics'];

    private Resolver $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__.'/Fixtures/multi-site-pages.csv');
        $this->writeSite('site-a', 1, 'https://a.example/');
        $this->writeSite('site-b', 10, 'https://b.example/');
        $this->subject = $this->get(Resolver::class);
    }

    public function testASlugSharedByTwoSitesResolvesToThePageOfTheMatchedSite(): void
    {
        $siteA = $this->subject->resolve('https://a.example/contact');
        $siteB = $this->subject->resolve('https://b.example/contact');

        self::assertInstanceOf(ResolvedUrl::class, $siteA);
        self::assertInstanceOf(ResolvedUrl::class, $siteB);
        self::assertSame(2, $siteA->pageUid);
        self::assertSame(11, $siteB->pageUid);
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
