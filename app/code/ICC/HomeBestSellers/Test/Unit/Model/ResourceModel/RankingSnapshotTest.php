<?php
/**
 * Copyright © ICC. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace ICC\HomeBestSellers\Test\Unit\Model\ResourceModel;

use ICC\HomeBestSellers\Model\ResourceModel\RankingSnapshot;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Model\ResourceModel\Db\Context;
use Magento\Framework\Model\ResourceModel\Db\ObjectRelationProcessor;
use Magento\Framework\Model\ResourceModel\Db\TransactionManagerInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Covers the transactional replace and the ordered, limited read of the ranking snapshot,
 * with the DB adapter mocked.
 */
class RankingSnapshotTest extends TestCase
{
    /**
     * @var AdapterInterface&MockObject
     */
    private $connection;

    /**
     * @var RankingSnapshot
     */
    private $resource;

    protected function setUp(): void
    {
        $this->connection = $this->createMock(AdapterInterface::class);

        $resourceConnection = $this->createMock(ResourceConnection::class);
        $resourceConnection->method('getConnection')->willReturn($this->connection);
        $resourceConnection->method('getTableName')->willReturnArgument(0);

        $context = $this->createMock(Context::class);
        $context->method('getResources')->willReturn($resourceConnection);
        $context->method('getTransactionManager')->willReturn($this->createMock(TransactionManagerInterface::class));
        $context->method('getObjectRelationProcessor')
            ->willReturn($this->createMock(ObjectRelationProcessor::class));

        $this->resource = (new ObjectManager($this))->getObject(RankingSnapshot::class, ['context' => $context]);
    }

    public function testReplaceForStoreDeletesAndInsertsInsideOneCommittedTransaction(): void
    {
        $calls = [];
        $this->connection->expects($this->once())->method('beginTransaction')
            ->willReturnCallback(function () use (&$calls) {
                $calls[] = 'begin';
                return $this->connection;
            });
        $this->connection->expects($this->once())->method('delete')
            ->with('icc_home_bestseller', ['store_id = ?' => 2])
            ->willReturnCallback(function () use (&$calls) {
                $calls[] = 'delete';
                return 1;
            });
        $this->connection->expects($this->once())->method('insertMultiple')
            ->with(
                'icc_home_bestseller',
                [
                    ['product_id' => 10, 'rank_position' => 1, 'units' => 5, 'store_id' => 2],
                    ['product_id' => 11, 'rank_position' => 2, 'units' => 3, 'store_id' => 2],
                ]
            )
            ->willReturnCallback(function () use (&$calls) {
                $calls[] = 'insert';
                return 2;
            });
        $this->connection->expects($this->once())->method('commit')
            ->willReturnCallback(function () use (&$calls) {
                $calls[] = 'commit';
                return $this->connection;
            });
        $this->connection->expects($this->never())->method('rollBack');

        $this->resource->replaceForStore(2, [
            ['product_id' => 10, 'rank_position' => 1, 'units' => 5],
            ['product_id' => 11, 'rank_position' => 2, 'units' => 3],
        ]);

        $this->assertSame(['begin', 'delete', 'insert', 'commit'], $calls);
    }

    public function testReplaceForStoreWithNoRowsOnlyClearsTheStoreView(): void
    {
        $this->connection->expects($this->once())->method('beginTransaction');
        $this->connection->expects($this->once())->method('delete')
            ->with('icc_home_bestseller', ['store_id = ?' => 1]);
        $this->connection->expects($this->never())->method('insertMultiple');
        $this->connection->expects($this->once())->method('commit');

        $this->resource->replaceForStore(1, []);
    }

    public function testReplaceForStoreRollsBackAndRethrowsOnFailure(): void
    {
        $this->connection->method('delete')->willReturn(0);
        $this->connection->method('insertMultiple')->willThrowException(new \RuntimeException('insert failed'));
        $this->connection->expects($this->once())->method('beginTransaction');
        $this->connection->expects($this->once())->method('rollBack');
        $this->connection->expects($this->never())->method('commit');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('insert failed');
        $this->resource->replaceForStore(1, [['product_id' => 10, 'rank_position' => 1, 'units' => 5]]);
    }

    public function testReplaceForStoreOnlyTouchesTheTargetedStoreView(): void
    {
        $this->connection->expects($this->once())->method('delete')
            ->with($this->anything(), ['store_id = ?' => 7]);

        $this->resource->replaceForStore(7, []);
    }

    public function testGetCandidatesFiltersByStoreOrdersByRankAndHonorsTheLimit(): void
    {
        $select = $this->createMock(Select::class);
        $select->expects($this->once())->method('from')->willReturnSelf();
        $select->expects($this->once())->method('where')->with('store_id = ?', 3)->willReturnSelf();
        $select->expects($this->once())->method('order')->with('rank_position ASC')->willReturnSelf();
        $select->expects($this->once())->method('limit')->with(12)->willReturnSelf();
        $this->connection->method('select')->willReturn($select);

        $rows = [['product_id' => 10, 'rank_position' => 1]];
        $this->connection->expects($this->once())->method('fetchAll')->with($select)->willReturn($rows);

        $this->assertSame($rows, $this->resource->getCandidates(3, 12));
    }

    public function testGetCandidatesDefaultsToThirtyRows(): void
    {
        $select = $this->createMock(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $select->method('order')->willReturnSelf();
        $select->expects($this->once())->method('limit')->with(RankingSnapshot::MAX_CANDIDATES)->willReturnSelf();
        $this->connection->method('select')->willReturn($select);
        $this->connection->method('fetchAll')->willReturn([]);

        $this->assertSame([], $this->resource->getCandidates(1));
        $this->assertSame(30, RankingSnapshot::MAX_CANDIDATES);
    }

    public function testGetNetUnitsSubtractsCreditMemosAndDropsProductsWithNoNetSales(): void
    {
        $select = $this->createSelectMock();
        $this->connection->method('select')->willReturn($select);
        $this->connection->expects($this->exactly(2))->method('fetchAssoc')->willReturnOnConsecutiveCalls(
            [
                10 => ['product_id' => '10', 'units' => '5.0000', 'last_sold_at' => '2026-12-01 10:00:00'],
                11 => ['product_id' => '11', 'units' => '3.0000', 'last_sold_at' => '2026-12-02 10:00:00'],
                12 => ['product_id' => '12', 'units' => '2.0000', 'last_sold_at' => '2026-12-03 10:00:00'],
            ],
            [
                10 => ['product_id' => '10', 'units' => '2.0000', 'last_sold_at' => '2026-12-05 10:00:00'],
                12 => ['product_id' => '12', 'units' => '2.0000', 'last_sold_at' => '2026-12-06 10:00:00'],
            ]
        );

        $this->assertSame(
            [
                ['product_id' => 10, 'units' => 3, 'last_sold_at' => '2026-12-01 10:00:00'],
                ['product_id' => 11, 'units' => 3, 'last_sold_at' => '2026-12-02 10:00:00'],
            ],
            $this->resource->getNetUnits(1)
        );
    }

    public function testGetNetUnitsRestrictsBothDocumentTypesToTheStoreViewAndTheWindow(): void
    {
        $select = $this->createSelectMock();
        $wheres = [];
        $select->method('where')->willReturnCallback(
            function ($condition, $value = null) use (&$wheres, $select) {
                $wheres[] = [$condition, $value];
                return $select;
            }
        );
        $this->connection->method('select')->willReturn($select);
        $this->connection->method('fetchAssoc')->willReturn([]);

        $this->assertSame([], $this->resource->getNetUnits(4, '2026-11-17 00:00:00'));

        // Two queries (invoice items, credit memo items) with identical filters.
        $this->assertCount(10, $wheres);
        $this->assertSame(
            array_slice($wheres, 0, 5),
            array_slice($wheres, 5, 5)
        );
        $this->assertContains(['sales_order.store_id = ?', 4], $wheres);
        $this->assertContains(['sales_order.state <> ?', 'canceled'], $wheres);
        $this->assertContains(['order_item.parent_item_id IS NULL', null], $wheres);
        $this->assertContains(['doc.created_at >= ?', '2026-11-17 00:00:00'], $wheres);
    }

    public function testGetNetUnitsWithoutALowerBoundDoesNotFilterByDate(): void
    {
        $select = $this->createSelectMock();
        $wheres = [];
        $select->method('where')->willReturnCallback(
            function ($condition, $value = null) use (&$wheres, $select) {
                $wheres[] = $condition;
                return $select;
            }
        );
        $this->connection->method('select')->willReturn($select);
        $this->connection->method('fetchAssoc')->willReturn([]);

        $this->resource->getNetUnits(1, null);

        $this->assertNotContains('doc.created_at >= ?', $wheres);
    }

    /**
     * @return Select&MockObject
     */
    private function createSelectMock(): Select
    {
        $select = $this->createMock(Select::class);
        foreach (['from', 'join', 'columns', 'where', 'group'] as $method) {
            $select->method($method)->willReturnSelf();
        }

        return $select;
    }
}
