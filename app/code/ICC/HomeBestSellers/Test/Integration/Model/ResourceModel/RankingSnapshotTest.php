<?php
/**
 * Copyright © ICC. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace ICC\HomeBestSellers\Test\Integration\Model\ResourceModel;

use ICC\HomeBestSellers\Model\RankingBuilder;
use ICC\HomeBestSellers\Model\ResourceModel\RankingSnapshot;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Sales\Model\Order;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Verifies the net-units aggregation against real sales tables (BSC-001, BSC-002, BSC-004b).
 *
 * Rows are inserted directly into the sales tables; DB isolation rolls them back after each test.
 * The product IDs used are synthetic because the snapshot table keeps no product foreign key.
 *
 * @magentoDbIsolation enabled
 */
class RankingSnapshotTest extends TestCase
{
    private const STORE_ID = 1;
    private const PRODUCT_INVOICED = 900001;
    private const PRODUCT_CANCELED = 900002;
    private const PRODUCT_REFUNDED = 900003;
    private const PRODUCT_PARTIAL = 900004;
    private const PRODUCT_CONFIGURABLE_PARENT = 900005;
    private const PRODUCT_CONFIGURABLE_CHILD = 900006;
    private const PRODUCT_OLD = 900007;

    /**
     * @var AdapterInterface
     */
    private $connection;

    /**
     * @var ResourceConnection
     */
    private $resource;

    /**
     * @var RankingSnapshot
     */
    private $snapshot;

    protected function setUp(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $this->resource = $objectManager->get(ResourceConnection::class);
        $this->connection = $this->resource->getConnection();
        $this->snapshot = $objectManager->get(RankingSnapshot::class);
    }

    public function testInvoicedQuantityCounts(): void
    {
        $this->invoice(self::PRODUCT_INVOICED, 3, '2026-01-10 10:00:00');
        $this->invoice(self::PRODUCT_INVOICED, 2, '2026-01-11 10:00:00');

        $units = $this->unitsByProduct();

        $this->assertSame(5, $units[self::PRODUCT_INVOICED]['units']);
        $this->assertSame('2026-01-11 10:00:00', $units[self::PRODUCT_INVOICED]['last_sold_at']);
    }

    public function testCanceledOrdersDoNotCount(): void
    {
        $this->invoice(self::PRODUCT_CANCELED, 4, '2026-01-10 10:00:00', Order::STATE_CANCELED);

        $this->assertArrayNotHasKey(self::PRODUCT_CANCELED, $this->unitsByProduct());
    }

    public function testFullyRefundedOrderContributesNothingAndPartialRefundKeepsTheRemainder(): void
    {
        $this->invoice(self::PRODUCT_REFUNDED, 2, '2026-01-10 10:00:00', Order::STATE_CLOSED, 2);
        $this->invoice(self::PRODUCT_PARTIAL, 5, '2026-01-10 10:00:00', Order::STATE_PROCESSING, 2);

        $units = $this->unitsByProduct();

        $this->assertArrayNotHasKey(self::PRODUCT_REFUNDED, $units);
        $this->assertSame(3, $units[self::PRODUCT_PARTIAL]['units']);
    }

    public function testConfigurableVariantsRollUpToTheParentProduct(): void
    {
        $orderId = $this->insertOrder(Order::STATE_PROCESSING);
        $parentItemId = $this->insertOrderItem($orderId, self::PRODUCT_CONFIGURABLE_PARENT, null);
        $childItemId = $this->insertOrderItem($orderId, self::PRODUCT_CONFIGURABLE_CHILD, $parentItemId);
        $this->insertDocument('sales_invoice', 'sales_invoice_item', $orderId, '2026-01-10 10:00:00', [
            [$parentItemId, 2],
            [$childItemId, 2],
        ]);

        $units = $this->unitsByProduct();

        $this->assertSame(2, $units[self::PRODUCT_CONFIGURABLE_PARENT]['units']);
        $this->assertArrayNotHasKey(self::PRODUCT_CONFIGURABLE_CHILD, $units);
    }

    public function testRecentWindowExcludesOlderInvoicesWhileAllTimeIncludesThem(): void
    {
        $this->invoice(self::PRODUCT_OLD, 7, '2020-01-01 00:00:00');

        $this->assertArrayNotHasKey(self::PRODUCT_OLD, $this->unitsByProduct('2025-01-01 00:00:00'));
        $this->assertSame(7, $this->unitsByProduct()[self::PRODUCT_OLD]['units']);
    }

    public function testRebuildingTwiceWithUnchangedDataGivesTheSameSnapshot(): void
    {
        $this->invoice(self::PRODUCT_INVOICED, 3, '2026-01-10 10:00:00');
        $this->invoice(self::PRODUCT_PARTIAL, 5, '2026-01-10 10:00:00');
        $builder = Bootstrap::getObjectManager()->get(RankingBuilder::class);

        $builder->rebuild(self::STORE_ID);
        $first = $this->snapshotRows();
        $builder->rebuild(self::STORE_ID);

        $this->assertNotEmpty($first);
        $this->assertSame($first, $this->snapshotRows());
    }

    /**
     * Get net units keyed by product ID, restricted to this test's synthetic products.
     *
     * @param string|null $since
     * @return array<int, array{product_id: int, units: int, last_sold_at: string}>
     */
    private function unitsByProduct(?string $since = null): array
    {
        $result = [];
        foreach ($this->snapshot->getNetUnits(self::STORE_ID, $since) as $row) {
            if ($row['product_id'] >= self::PRODUCT_INVOICED) {
                $result[$row['product_id']] = $row;
            }
        }

        return $result;
    }

    /**
     * Get stored snapshot rows without volatile columns.
     *
     * @return array<int, array<string, mixed>>
     */
    private function snapshotRows(): array
    {
        $rows = $this->connection->fetchAll(
            $this->connection->select()
                ->from($this->resource->getTableName('icc_home_bestseller'), ['product_id', 'rank_position', 'units', 'source'])
                ->where('store_id = ?', self::STORE_ID)
                ->order('rank_position')
        );

        return $rows;
    }

    /**
     * Create an order with one invoiced item and an optional credit memo for part of it.
     *
     * @param int $productId
     * @param int $qty
     * @param string $invoicedAt
     * @param string $orderState
     * @param int $refundedQty
     * @return void
     */
    private function invoice(
        int $productId,
        int $qty,
        string $invoicedAt,
        string $orderState = Order::STATE_PROCESSING,
        int $refundedQty = 0
    ): void {
        $orderId = $this->insertOrder($orderState);
        $itemId = $this->insertOrderItem($orderId, $productId, null);
        $this->insertDocument('sales_invoice', 'sales_invoice_item', $orderId, $invoicedAt, [[$itemId, $qty]]);
        if ($refundedQty > 0) {
            $this->insertDocument(
                'sales_creditmemo',
                'sales_creditmemo_item',
                $orderId,
                $invoicedAt,
                [[$itemId, $refundedQty]]
            );
        }
    }

    /**
     * @param string $state
     * @return int
     */
    private function insertOrder(string $state): int
    {
        $this->connection->insert(
            $this->resource->getTableName('sales_order'),
            ['state' => $state, 'status' => $state, 'store_id' => self::STORE_ID]
        );

        return (int)$this->connection->lastInsertId();
    }

    /**
     * @param int $orderId
     * @param int $productId
     * @param int|null $parentItemId
     * @return int
     */
    private function insertOrderItem(int $orderId, int $productId, ?int $parentItemId): int
    {
        $this->connection->insert(
            $this->resource->getTableName('sales_order_item'),
            [
                'order_id' => $orderId,
                'product_id' => $productId,
                'parent_item_id' => $parentItemId,
                'qty_ordered' => 10,
            ]
        );

        return (int)$this->connection->lastInsertId();
    }

    /**
     * Insert an invoice or credit memo with its items.
     *
     * @param string $headerTable
     * @param string $itemTable
     * @param int $orderId
     * @param string $createdAt
     * @param array<int, array{0: int, 1: int}> $items pairs of order item ID and quantity
     * @return void
     */
    private function insertDocument(
        string $headerTable,
        string $itemTable,
        int $orderId,
        string $createdAt,
        array $items
    ): void {
        $this->connection->insert(
            $this->resource->getTableName($headerTable),
            ['order_id' => $orderId, 'store_id' => self::STORE_ID, 'created_at' => $createdAt]
        );
        $documentId = (int)$this->connection->lastInsertId();
        foreach ($items as [$orderItemId, $qty]) {
            $this->connection->insert(
                $this->resource->getTableName($itemTable),
                ['parent_id' => $documentId, 'order_item_id' => $orderItemId, 'qty' => $qty]
            );
        }
    }
}
