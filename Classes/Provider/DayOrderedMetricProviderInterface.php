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

namespace KonradMichalik\Typo3PageMetrics\Provider;

/**
 * DayOrderedMetricProviderInterface.
 *
 * For a provider whose fetch() yields every fact of a day before any fact of a
 * later one and never returns to a day it has left. The import then writes a
 * day as soon as the provider has moved on instead of after the whole range.
 *
 * A separate interface like SiteAwareMetricProviderInterface, because
 * MetricProviderInterface is `@api`. Breaking the promise stops the import,
 * after the days before the offending one were written.
 *
 * @api
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
interface DayOrderedMetricProviderInterface extends MetricProviderInterface {}
