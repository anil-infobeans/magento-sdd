<?php
/**
 * Copyright © ICC. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace ICC\HomeBestSellers\Model\ResourceModel;

use Magento\Framework\DB\Sql\Expression;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;
use Magento\Sales\Model\Order;

/**
 * Storage and sales aggregation for the best-seller ranking snapshot.
 */
class RankingSnapshot extends AbstractDb
{
    /**
     * Candidate buffer kept per store view (see data-model.md).
     */
    public const MAX_CANDIDATES = 30;

    /**
     * @inheritdoc
     */
    protected function _construct()
    {
        $this->_init('icc_home_bestseller', 'entity_id');
    }

    /**
     * Replace the whole ranking of one store view atomically.
     *
     * Readers never observe a partial ranking: delete and insert run in one transaction
     * that is rolled back in full on any failure.
     *
     * @param int $storeId
     * @param array<int, array<string, mixed>> $rows Snapshot rows without `store_id`
     * @return void
     * @throws \Throwable
     */
    public function replaceForStore(int $storeId, array $rows): void
    {
        $connection = $this->getConnection();
        $table = $this->getMainTable();

        $rows = array_map(
            static function (array $row) use ($storeId): array {
                $row['store_id'] = $storeId;
                return $row;
            },
            array_values($rows)
        );

        $connection->beginTransaction();
        try {
            $connection->delete($table, ['store_id = ?' => $storeId]);
            if ($rows !== []) {
                $connection->insertMultiple($table, $rows);
            }
            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
    }

    /**
     * Get the ranked candidates of a store view in rank order.
     *
     * @param int $storeId
     * @param int $limit
     * @return array<int, array<string, mixed>>
     */
    public function getCandidates(int $storeId, int $limit = self::MAX_CANDIDATES): array
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), ['product_id', 'rank_position', 'units', 'source', 'last_sold_at'])
            ->where('store_id = ?', $storeId)
            ->order('rank_position ASC')
            ->limit($limit);

        return $connection->fetchAll($select);
    }

    /**
     * Get net units sold per product for a store view.
     *
     * Net units = invoiced quantity minus credit-memo quantity, counted on top-level order items only
     * (so a configurable product's variants roll up to the parent product, BSC-004b) and excluding
     * orders in the canceled state (BSC-001). When `$since` is given, only invoices and credit memos
     * created at or after that UTC datetime are counted. Products whose net units are 0 or less are omitted.
     *
     * @param int $storeId
     * @param string|null $since UTC datetime (Y-m-d H:i:s) lower bound, or null for all time
     * @return array<int, array{product_id: int, units: int, last_sold_at: string}>
     */
    public function getNetUnits(int $storeId, ?string $since = null): array
    {
        $invoiced = $this->fetchUnits('sales_invoice_item', 'sales_invoice', $storeId, $since);
        $credited = $this->fetchUnits('sales_creditmemo_item', 'sales_creditmemo', $storeId, $since);

        $rows = [];
        foreach ($invoiced as $productId => $row) {
            $units = $this->toUnits($row['units']) - $this->toUnits($credited[$productId]['units'] ?? 0);
            if ($units > 0) {
                $rows[] = [
                    'product_id' => (int)$productId,
                    'units' => $units,
                    'last_sold_at' => (string)$row['last_sold_at'],
                ];
            }
        }

        return $rows;
    }

    /**
     * Sum the item quantity of one document type (invoice or credit memo) per product.
     *
     * @param string $itemTable
     * @param string $headerTable
     * @param int $storeId
     * @param string|null $since
     * @return array<int|string, array<string, mixed>> keyed by product id
     */
    private function fetchUnits(string $itemTable, string $headerTable, int $storeId, ?string $since): array
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from(['item' => $this->getTable($itemTable)], [])
            ->join(['doc' => $this->getTable($headerTable)], 'doc.entity_id = item.parent_id', [])
            ->join(['order_item' => $this->getTable('sales_order_item')], 'order_item.item_id = item.order_item_id', [])
            ->join(['sales_order' => $this->getTable('sales_order')], 'sales_order.entity_id = order_item.order_id', [])
            ->columns([
                'product_id' => 'order_item.product_id',
                'units' => new Expression('SUM(item.qty)'),
                'last_sold_at' => new Expression('MAX(doc.created_at)'),
            ])
            ->where('sales_order.store_id = ?', $storeId)
            ->where('sales_order.state <> ?', Order::STATE_CANCELED)
            ->where('order_item.parent_item_id IS NULL')
            ->where('order_item.product_id IS NOT NULL')
            ->group('order_item.product_id');

        if ($since !== null) {
            $select->where('doc.created_at >= ?', $since);
        }

        return $connection->fetchAssoc($select);
    }

    /**
     * Convert an aggregated decimal quantity to whole units.
     *
     * @param mixed $quantity
     * @return int
     */
    private function toUnits($quantity): int
    {
        return (int)round((float)$quantity);
    }
}
