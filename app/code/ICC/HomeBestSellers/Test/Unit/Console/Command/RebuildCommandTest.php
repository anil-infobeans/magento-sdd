<?php
/**
 * Copyright © ICC. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace ICC\HomeBestSellers\Test\Unit\Console\Command;

use ICC\HomeBestSellers\Console\Command\RebuildCommand;
use ICC\HomeBestSellers\Model\RankingBuilder;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

class RebuildCommandTest extends TestCase
{
    /**
     * @var RankingBuilder&MockObject
     */
    private $builder;

    /**
     * @var StoreManagerInterface&MockObject
     */
    private $storeManager;

    /**
     * @var CommandTester
     */
    private $tester;

    protected function setUp(): void
    {
        $this->builder = $this->createMock(RankingBuilder::class);
        $this->storeManager = $this->createMock(StoreManagerInterface::class);
        $this->tester = new CommandTester(new RebuildCommand($this->builder, $this->storeManager));
    }

    public function testRebuildsAllStoreViewsAndPrintsOneLineEach(): void
    {
        $this->builder->expects($this->once())->method('rebuild')->with(null)->willReturn([
            1 => ['code' => 'default', 'recent' => 4, 'all_time' => 2, 'error' => null],
            2 => ['code' => 'fr', 'recent' => 0, 'all_time' => 0, 'error' => null],
        ]);

        $exit = $this->tester->execute([]);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString(
            'default: 6 products ranked (4 from the last 30 days, 2 from all-time sales)',
            $this->tester->getDisplay()
        );
        $this->assertStringContainsString('fr: 0 products ranked', $this->tester->getDisplay());
    }

    public function testStoreOptionLimitsTheRebuildToOneStoreView(): void
    {
        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn('2');
        $this->storeManager->method('getStore')->with('fr')->willReturn($store);
        $this->builder->expects($this->once())->method('rebuild')->with(2)->willReturn([
            2 => ['code' => 'fr', 'recent' => 1, 'all_time' => 0, 'error' => null],
        ]);

        $this->assertSame(0, $this->tester->execute(['--store' => 'fr']));
    }

    public function testUnknownStoreViewFailsWithoutRebuilding(): void
    {
        $this->storeManager->method('getStore')->willThrowException(new NoSuchEntityException());
        $this->builder->expects($this->never())->method('rebuild');

        $this->assertSame(1, $this->tester->execute(['--store' => 'nope']));
        $this->assertStringContainsString('Unknown store view: nope', $this->tester->getDisplay());
    }

    public function testFailureInAnyStoreViewGivesNonZeroExitAndKeepsReportingTheOthers(): void
    {
        $this->builder->method('rebuild')->willReturn([
            1 => ['code' => 'default', 'recent' => 0, 'all_time' => 0, 'error' => 'Rebuild failed; see the exception log for details.'],
            2 => ['code' => 'fr', 'recent' => 3, 'all_time' => 0, 'error' => null],
        ]);

        $this->assertSame(1, $this->tester->execute([]));
        $display = $this->tester->getDisplay();
        $this->assertStringContainsString('default: Rebuild failed', $display);
        $this->assertStringContainsString('fr: 3 products ranked', $display);
    }
}
