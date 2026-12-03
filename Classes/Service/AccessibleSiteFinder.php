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

namespace KonradMichalik\Typo3PageMetrics\Service;

use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Type\Bitmask\Permission;

/**
 * AccessibleSiteFinder.
 *
 * The sites the current backend user may see in a dashboard widget: none when
 * the extension is switched off for them, otherwise those whose root page they
 * may show. Pages inside such a site are not filtered further.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final readonly class AccessibleSiteFinder
{
    public function __construct(
        private SiteFinder $siteFinder,
        private PageMetricsAccessChecker $accessChecker,
    ) {}

    /**
     * @return array<string, Site>
     */
    public function getAccessibleSites(): array
    {
        if (!$this->accessChecker->hasAccess()) {
            return [];
        }

        $permsClause = $this->getBackendUser()->getPagePermsClause(Permission::PAGE_SHOW);

        return array_filter(
            $this->siteFinder->getAllSites(),
            static fn (Site $site): bool => false !== BackendUtility::readPageAccess($site->getRootPageId(), $permsClause),
        );
    }

    private function getBackendUser(): BackendUserAuthentication
    {
        return $GLOBALS['BE_USER'];
    }
}
