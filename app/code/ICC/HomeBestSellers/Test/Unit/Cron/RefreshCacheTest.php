<?php
/**
 * Copyright © ICC. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace ICC\HomeBestSellers\Test\Unit\Cron;

use ICC\HomeBestSellers\Cron\RefreshCache;
use ICC\HomeBestSellers\Cron\RebuildRanking;
use ICC\HomeBestSellers\Model\RankingBuilder;
use PHPUnit\Framework\TestCase;

class RefreshCacheTest extends TestCase
{
    public function testExecuteCleansTheCarouselCacheWithoutRebuildingTheRanking(): void
    {
        $builder = $this->createMock(RankingBuilder::class);
        $builder->expects($this->once())->method('cleanCaches');
        $builder->expects($this->never())->method('rebuild');

        (new RefreshCache($builder))->execute();
    }

    public function testCrontabRefreshesTheCacheHourlyInTheDefaultGroup(): void
    {
        $xml = simplexml_load_file(__DIR__ . '/../../../etc/crontab.xml');
        $schedules = [];
        foreach ($xml->group[0]->job as $job) {
            $schedules[(string)$job['instance']] = (string)$job->schedule;
        }

        $this->assertSame('default', (string)$xml->group[0]['id']);
        $this->assertSame('15 * * * *', $schedules[RefreshCache::class]);
        $this->assertSame('30 2 * * *', $schedules[RebuildRanking::class]);
    }
}
