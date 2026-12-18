<?php
/**
 * Copyright © ICC. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace ICC\HomeBestSellers\Cron;

use ICC\HomeBestSellers\Model\RankingBuilder;

/**
 * Daily cron job that rebuilds the best-seller ranking snapshot of every store view (BSC-NFR-004).
 */
class RebuildRanking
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
     * Rebuild the ranking of all store views.
     *
     * @return void
     */
    public function execute(): void
    {
        $this->rankingBuilder->rebuild();
    }
}
