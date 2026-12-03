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

namespace KonradMichalik\Typo3PageMetrics\Tests\Functional\Widgets;

use DateTimeImmutable;
use KonradMichalik\Typo3PageMetrics\Domain\Enum\UnresolvedReason;
use KonradMichalik\Typo3PageMetrics\Domain\ValueObject\Annotation;
use KonradMichalik\Typo3PageMetrics\Persistence\{AnnotationRepository, UnresolvedUrlRepository};
use KonradMichalik\Typo3PageMetrics\Widgets\AbstractSiteMetricsWidget;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\{NormalizedParams, ServerRequest};
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * WidgetAccessTest.
 *
 * Two sites, one backend user who may only show the root page of the first.
 * The widgets built on AbstractSiteMetricsWidget share one collection path,
 * so the not-found pages widget and the annotations widget stand for it.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class WidgetAccessTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['dashboard'];
    protected array $testExtensionsToLoad = ['konradmichalik/typo3-page-metrics'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__.'/../Service/Fixtures/access-pages.csv');
        $this->importCSVDataSet(__DIR__.'/../Service/Fixtures/access-be-groups.csv');
        $this->importCSVDataSet(__DIR__.'/../Service/Fixtures/access-be-users.csv');
        $this->writeSite('site-a', 1, 'https://a.example/');
        $this->writeSite('site-b', 10, 'https://b.example/');

        $today = new DateTimeImmutable('today');
        $unresolved = $this->get(UnresolvedUrlRepository::class);
        $unresolved->record('matomo', $today, 'https://a.example/gone-a', 'matomo.pageviews', UnresolvedReason::NonPage, 3, 100);
        $unresolved->record('matomo', $today, 'https://b.example/gone-b', 'matomo.pageviews', UnresolvedReason::NonPage, 3, 100);

        $annotations = $this->get(AnnotationRepository::class);
        $annotations->upsert('site-a', 'matomo', new Annotation('a1', $today, 'Release of site A'));
        $annotations->upsert('site-b', 'matomo', new Annotation('b1', $today, 'Release of site B'));
    }

    public function testAnEditorSeesOnlyTheSitesTheyMayShow(): void
    {
        $this->actAs(2);

        $notFound = $this->renderWidget('dashboard.widget.pageMetricsNotFoundPages');
        $annotations = $this->renderWidget('dashboard.widget.pageMetricsAnnotations');

        self::assertStringContainsString('gone-a', $notFound);
        self::assertStringNotContainsString('gone-b', $notFound);
        self::assertStringContainsString('Release of site A', $annotations);
        self::assertStringNotContainsString('Release of site B', $annotations);
    }

    public function testNoSiteIsShownWhenTheTsConfigDisablesTheExtension(): void
    {
        $this->actAs(3);

        $notFound = $this->renderWidget('dashboard.widget.pageMetricsNotFoundPages');
        $annotations = $this->renderWidget('dashboard.widget.pageMetricsAnnotations');

        self::assertStringNotContainsString('gone-', $notFound);
        self::assertStringNotContainsString('Release of site', $annotations);
        self::assertStringContainsString('callout-info', $notFound);
        self::assertStringContainsString('callout-info', $annotations);
    }

    private function actAs(int $backendUserUid): void
    {
        $backendUser = $this->setUpBackendUser($backendUserUid);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
    }

    private function renderWidget(string $serviceId): string
    {
        $request = (new ServerRequest('https://a.example/typo3/module/dashboard'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));

        $widget = $this->get($serviceId);
        self::assertInstanceOf(AbstractSiteMetricsWidget::class, $widget);
        $widget->setRequest($request);

        return $widget->renderWidgetContent();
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
            'pageMetrics' => ['providers' => ['matomo' => ['endpoint' => 'https://matomo.example.com/', 'siteId' => 1, 'tokenAuth' => 'x']]],
        ]);
    }
}
