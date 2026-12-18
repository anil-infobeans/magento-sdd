<?php
/**
 * Copyright © ICC. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace ICC\HomeBestSellers\Test\Unit\Model;

use ICC\HomeBestSellers\Model\RankingBuilder;
use ICC\HomeBestSellers\Model\RankingCacheIdentity;
use ICC\HomeBestSellers\Model\ResourceModel\RankingSnapshot;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Covers ranking order, the all-time top-up, the 30-row candidate buffer, per-store isolation and
 * cache cleaning of the snapshot builder (BSC-001, BSC-002, BSC-003, BSC-004a, BSC-NFR-002).
 */
class RankingBuilderTest extends TestCase
{
    private const NOW = 1797500000;

    /**
     * @var RankingSnapshot&MockObject
     */
    private $snapshot;

    /**
     * @var StoreManagerInterface&MockObject
     */
    private $storeManager;

    /**
     * @var CacheInterface&MockObject
     */
    private $cache;

    /**
     * @var ManagerInterface&MockObject
     */
    private $eventManager;

    /**
     * @var LoggerInterface&MockObject
     */
    private $logger;

    /**
     * @var RankingBuilder
     */
    private $builder;

    protected function setUp(): void
    {
        $this->snapshot = $this->createMock(RankingSnapshot::class);
        $this->storeManager = $this->createMock(StoreManagerInterface::class);
        $this->cache = $this->createMock(CacheInterface::class);
        $this->eventManager = $this->createMock(ManagerInterface::class);
        $this->logger = $this->createMock(LoggerInterface::class);

        $dateTime = $this->createMock(DateTime::class);
        $dateTime->method('gmtTimestamp')->willReturn(self::NOW);
        $dateTime->method('gmtDate')->willReturnCallback(
            static fn (?string $format = null, $input = null) => gmdate($format ?? 'Y-m-d H:i:s', (int)$input)
        );

        $this->builder = new RankingBuilder(
            $this->snapshot,
            $this->storeManager,
            $this->cache,
            $this->eventManager,
            $dateTime,
            $this->logger
        );
    }

    public function testRecentWindowRanksByUnitsThenLastSoldThenProductId(): void
    {
        $this->snapshot->method('getNetUnits')->willReturnCallback(
            fn (int $storeId, ?string $since) => $since === null ? [] : [
                $this->row(10, 5, '2026-12-01 10:00:00'),
                $this->row(11, 9, '2026-12-02 10:00:00'),
                $this->row(12, 5, '2026-12-05 10:00:00'),
                $this->row(9, 5, '2026-12-05 10:00:00'),
            ]
        );
        $this->expectReplacement(1, function (array $rows): void {
            $this->assertSame([11, 9, 12, 10], array_column($rows, 'product_id'));
            $this->assertSame([1, 2, 3, 4], array_column($rows, 'rank_position'));
            $this->assertSame(['RECENT', 'RECENT', 'RECENT', 'RECENT'], array_column($rows, 'source'));
        });

        $this->assertSame(['recent' => 4, 'all_time' => 0], $this->builder->rebuildStore(1));
    }

    public function testRecentWindowStartsThirtyDaysBeforeNow(): void
    {
        $sinceValues = [];
        $this->snapshot->method('getNetUnits')->willReturnCallback(
            function (int $storeId, ?string $since) use (&$sinceValues) {
                $sinceValues[] = $since;
                return [];
            }
        );

        $this->builder->rebuildStore(1);

        $this->assertSame([gmdate('Y-m-d H:i:s', self::NOW - 30 * 86400), null], $sinceValues);
    }

    public function testAllTimeRankingTopsUpAfterRecentEntriesWithoutDuplicatingProducts(): void
    {
        $this->snapshot->method('getNetUnits')->willReturnCallback(
            fn (int $storeId, ?string $since) => $since !== null
                ? [$this->row(10, 2, '2026-12-01 10:00:00')]
                : [
                    $this->row(10, 50, '2026-01-01 10:00:00'),
                    $this->row(13, 40, '2026-01-02 10:00:00'),
                    $this->row(14, 30, '2026-01-03 10:00:00'),
                ]
        );
        $this->expectReplacement(1, function (array $rows): void {
            $this->assertSame([10, 13, 14], array_column($rows, 'product_id'));
            $this->assertSame(['RECENT', 'ALL_TIME', 'ALL_TIME'], array_column($rows, 'source'));
            $this->assertSame([2, 40, 30], array_column($rows, 'units'));
        });

        $this->assertSame(['recent' => 1, 'all_time' => 2], $this->builder->rebuildStore(1));
    }

    public function testCandidateBufferIsCappedAtThirtyAndSkipsAllTimeQueryWhenFull(): void
    {
        $recent = [];
        for ($i = 1; $i <= 35; $i++) {
            $recent[] = $this->row($i, 100 - $i, '2026-12-01 10:00:00');
        }
        $calls = 0;
        $this->snapshot->method('getNetUnits')->willReturnCallback(
            function (int $storeId, ?string $since) use ($recent, &$calls) {
                $calls++;
                return $recent;
            }
        );
        $this->expectReplacement(1, function (array $rows): void {
            $this->assertCount(30, $rows);
            $this->assertSame(range(1, 30), array_column($rows, 'product_id'));
        });

        $this->assertSame(['recent' => 30, 'all_time' => 0], $this->builder->rebuildStore(1));
        $this->assertSame(1, $calls, 'The all-time query is not needed when the buffer is already full.');
    }

    public function testNoSalesReplacesTheStoreRankingWithAnEmptyList(): void
    {
        $this->snapshot->method('getNetUnits')->willReturn([]);
        $this->snapshot->expects($this->once())->method('replaceForStore')->with(2, []);

        $this->assertSame(['recent' => 0, 'all_time' => 0], $this->builder->rebuildStore(2));
    }

    public function testRowsCarryTheBuildTimeAndLastSoldDate(): void
    {
        $this->snapshot->method('getNetUnits')->willReturnCallback(
            fn (int $storeId, ?string $since) => $since === null ? [] : [$this->row(10, 3, '2026-12-01 10:00:00')]
        );
        $this->expectReplacement(1, function (array $rows): void {
            $this->assertSame(gmdate('Y-m-d H:i:s', self::NOW), $rows[0]['built_at']);
            $this->assertSame('2026-12-01 10:00:00', $rows[0]['last_sold_at']);
        });

        $this->builder->rebuildStore(1);
    }

    public function testRebuildAllIsolatesFailuresPerStoreViewAndCleansCachesOnce(): void
    {
        $this->storeManager->method('getStores')->willReturn([
            1 => $this->createStore(1, 'default'),
            2 => $this->createStore(2, 'fr'),
        ]);
        $this->snapshot->method('getNetUnits')->willReturn([]);
        $this->snapshot->method('replaceForStore')->willReturnCallback(
            static function (int $storeId): void {
                if ($storeId === 1) {
                    throw new \RuntimeException('boom');
                }
            }
        );
        $this->logger->expects($this->once())->method('error');
        $this->cache->expects($this->once())->method('clean')->with([RankingBuilder::CACHE_TAG]);
        $this->eventManager->expects($this->once())->method('dispatch')
            ->with('clean_cache_by_tags', $this->callback(
                fn (array $data) => $data['object'] instanceof RankingCacheIdentity
                    && $data['object']->getIdentities() === [RankingBuilder::CACHE_TAG]
            ));

        $result = $this->builder->rebuild();

        $this->assertSame('default', $result[1]['code']);
        $this->assertNotNull($result[1]['error']);
        $this->assertStringNotContainsString('boom', (string)$result[1]['error']);
        $this->assertNull($result[2]['error']);
        $this->assertSame('fr', $result[2]['code']);
    }

    public function testRebuildWithAStoreIdOnlyRebuildsThatStoreView(): void
    {
        $this->storeManager->expects($this->once())->method('getStore')->with(3)
            ->willReturn($this->createStore(3, 'de'));
        $this->storeManager->expects($this->never())->method('getStores');
        $this->snapshot->method('getNetUnits')->willReturn([]);
        $this->snapshot->expects($this->once())->method('replaceForStore')->with(3, []);

        $this->assertSame([3], array_keys($this->builder->rebuild(3)));
    }

    public function testNoCacheIsCleanedWhenEveryStoreViewFails(): void
    {
        $this->storeManager->method('getStores')->willReturn([1 => $this->createStore(1, 'default')]);
        $this->snapshot->method('getNetUnits')->willThrowException(new \RuntimeException('db down'));
        $this->cache->expects($this->never())->method('clean');
        $this->eventManager->expects($this->never())->method('dispatch');

        $result = $this->builder->rebuild();

        $this->assertNotNull($result[1]['error']);
    }

    /**
     * @param int $storeId
     * @param callable $assertRows
     * @return void
     */
    private function expectReplacement(int $storeId, callable $assertRows): void
    {
        $this->snapshot->expects($this->once())->method('replaceForStore')
            ->with($storeId, $this->callback(function (array $rows) use ($assertRows): bool {
                $assertRows($rows);
                return true;
            }));
    }

    /**
     * @param int $productId
     * @param int $units
     * @param string $lastSoldAt
     * @return array<string, mixed>
     */
    private function row(int $productId, int $units, string $lastSoldAt): array
    {
        return ['product_id' => $productId, 'units' => $units, 'last_sold_at' => $lastSoldAt];
    }

    /**
     * @param int $id
     * @param string $code
     * @return StoreInterface&MockObject
     */
    private function createStore(int $id, string $code): StoreInterface
    {
        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn($id);
        $store->method('getCode')->willReturn($code);

        return $store;
    }
}
