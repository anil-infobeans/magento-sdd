<?php
/**
 * Copyright © ICC. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace ICC\HomeBestSellers\Cron;

use ICC\HomeBestSellers\Model\RankingBuilder;

/**
 * Hourly cron job that flushes the cached carousel so product availability is never older than one hour,
 * whatever the full page cache TTL is (BSC-NFR-004). It does not recompute the ranking.
 */
class RefreshCache
{
    /**
     * @var RankingBuilder
     */
    private $rankingBuilder;

    /**
     * @param RankingBuilder $rankingBuilder
     */
    public function __construct(RankingBuilder $rankingBuilder)
    {
        $this->rankingBuilder = $rankingBuilder;
    }

    /**
     * Clean the carousel's cache tag in the block cache and the full page cache.
     *
     * @return void
     */
    public function execute(): void
    {
        $this->rankingBuilder->cleanCaches();
    }
}
