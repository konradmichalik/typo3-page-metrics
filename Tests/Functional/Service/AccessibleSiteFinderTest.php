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

namespace KonradMichalik\Typo3PageMetrics\Tests\Functional\Service;

use KonradMichalik\Typo3PageMetrics\Service\AccessibleSiteFinder;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * AccessibleSiteFinderTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class AccessibleSiteFinderTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['konradmichalik/typo3-page-metrics'];

    private AccessibleSiteFinder $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__.'/Fixtures/access-pages.csv');
        $this->importCSVDataSet(__DIR__.'/Fixtures/access-be-groups.csv');
        $this->importCSVDataSet(__DIR__.'/Fixtures/access-be-users.csv');
        $this->writeSite('site-a', 1, 'https://a.example/');
        $this->writeSite('site-b', 10, 'https://b.example/');
        $this->writeSite('site-c', 20, 'https://c.example/');
        $this->subject = $this->get(AccessibleSiteFinder::class);
    }

    public function testAnAdminSeesEverySite(): void
    {
        $this->setUpBackendUser(1);

        self::assertSame(['site-a', 'site-b', 'site-c'], array_keys($this->subject->getAccessibleSites()));
    }

    public function testAnEditorSeesNeitherASiteWithoutShowPermissionNorOneOutsideTheirMounts(): void
    {
        // Site B grants nobody but its owner the show permission, site C
        // shows its root page to everybody but lies outside the group's mount.
        $this->setUpBackendUser(2);

        self::assertSame(['site-a'], array_keys($this->subject->getAccessibleSites()));
    }

    public function testAnEditorWhoseTsConfigDisablesTheExtensionSeesNoSite(): void
    {
        $this->setUpBackendUser(3);

        self::assertSame([], $this->subject->getAccessibleSites());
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
