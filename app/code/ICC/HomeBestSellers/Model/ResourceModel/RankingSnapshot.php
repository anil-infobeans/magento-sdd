<?php
/**
 * Copyright © ICC. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace ICC\HomeBestSellers\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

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
}
