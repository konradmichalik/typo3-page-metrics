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

namespace KonradMichalik\Typo3PageMetrics\Import;

use DateTimeImmutable;
use RuntimeException;

use function sprintf;

/**
 * DayTracker.
 *
 * Which day a provider's facts have reached and which is the earliest one it
 * returned anything for. Its own object rather than more state in
 * ImportCommand::collectMetrics(), which sits at the cognitive-complexity
 * ceiling.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class DayTracker
{
    private ?DateTimeImmutable $earliest = null;

    private ?DateTimeImmutable $open = null;

    /** @var array<string, true> */
    private array $seen = [];

    public function __construct(
        private readonly string $providerIdentifier,
        private readonly bool $inOrder,
    ) {}

    /**
     * The day the facts have just moved on to, or null while they stay on the
     * same one. Returning to a day already left is an error for a provider that
     * promised its order: that day may be written already, and an upsert would
     * replace its total with a part of it. A day it never emitted before may
     * still turn up late, nothing has been written for it.
     */
    public function observe(DateTimeImmutable $date): ?DateTimeImmutable
    {
        $day = $date->format('Y-m-d');

        if (null === $this->earliest || $date < $this->earliest) {
            $this->earliest = $date;
        }

        if (null === $this->open || $date > $this->open) {
            $this->seen[$day] = true;

            return $this->open = $date;
        }

        if ($this->inOrder && $date < $this->open && isset($this->seen[$day])) {
            throw new RuntimeException(sprintf('Provider "%s" promised to emit days in order but returned to %s after %s.', $this->providerIdentifier, $day, $this->open->format('Y-m-d')), 1764700001);
        }

        $this->seen[$day] = true;

        return null;
    }

    public function earliest(): ?DateTimeImmutable
    {
        return $this->earliest;
    }
}
