<?php
/**
 * Copyright © ICC. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace ICC\HomeBestSellers\Test\Unit\Cron;

use ICC\HomeBestSellers\Cron\RebuildRanking;
use ICC\HomeBestSellers\Model\RankingBuilder;
use PHPUnit\Framework\TestCase;

class RebuildRankingTest extends TestCase
{
    public function testExecuteRebuildsEveryStoreView(): void
    {
        $builder = $this->createMock(RankingBuilder::class);
        $builder->expects($this->once())->method('rebuild')->with(null)->willReturn([]);

        (new RebuildRanking($builder))->execute();
    }

    public function testCrontabRunsDailyInTheDefaultGroup(): void
    {
        $xml = simplexml_load_file(__DIR__ . '/../../../etc/crontab.xml');
        $job = $xml->group[0]->job[0];

        $this->assertSame('default', (string)$xml->group[0]['id']);
        $this->assertSame(RebuildRanking::class, (string)$job['instance']);
        $this->assertSame('execute', (string)$job['method']);
        $this->assertSame('30 2 * * *', (string)$job->schedule);
    }
}
