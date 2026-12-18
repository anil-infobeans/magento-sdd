<?php
/**
 * Copyright © ICC. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace ICC\HomeBestSellers\Model;

use ICC\HomeBestSellers\Api\BestSellerProviderInterface;
use ICC\HomeBestSellers\Model\ResourceModel\RankingSnapshot;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\CatalogInventory\Helper\Stock;

/**
 * Picks the products shown in the carousel from the ranking snapshot.
 *
 * Eligibility is evaluated on every call (so a disabled or out-of-stock product disappears without waiting for
 * the next rebuild) with a single product collection query over the stored candidate buffer.
 */
class BestSellerProvider implements BestSellerProviderInterface
{
    /**
     * @var RankingSnapshot
     */
    private $snapshot;

    /**
     * @var CollectionFactory
     */
    private $collectionFactory;

    /**
     * @var Visibility
     */
    private $visibility;

    /**
     * @var Stock
     */
    private $stockHelper;

    /**
     * @param RankingSnapshot $snapshot
     * @param CollectionFactory $collectionFactory
     * @param Visibility $visibility
     * @param Stock $stockHelper
     */
    public function __construct(
        RankingSnapshot $snapshot,
        CollectionFactory $collectionFactory,
        Visibility $visibility,
        Stock $stockHelper
    ) {
        $this->snapshot = $snapshot;
        $this->collectionFactory = $collectionFactory;
        $this->visibility = $visibility;
        $this->stockHelper = $stockHelper;
    }

    /**
     * @inheritdoc
     */
    public function getProductIds(int $storeId): array
    {
        $candidates = $this->snapshot->getCandidates($storeId);
        if ($candidates === []) {
            return [];
        }

        $names = $this->loadEligibleNames($storeId, array_map('intval', array_column($candidates, 'product_id')));

        // Candidates sharing units, last sale date and source tie; group them in rank order.
        $groups = [];
        foreach ($candidates as $candidate) {
            $productId = (int)$candidate['product_id'];
            if (isset($names[$productId])) {
                $key = $candidate['source'] . '|' . $candidate['units'] . '|' . $candidate['last_sold_at'];
                $groups[$key][] = $productId;
            }
        }

        $ordered = [];
        foreach ($groups as $productIds) {
            usort(
                $productIds,
                static fn (int $a, int $b): int => strnatcasecmp($names[$a], $names[$b]) ?: $a <=> $b
            );
            array_push($ordered, ...$productIds);
        }

        return array_slice($ordered, 0, self::MAX_PRODUCTS);
    }

    /**
     * Load the store-view names of the candidates that are enabled, catalog-visible, assigned to the
     * store view's website and in stock.
     *
     * @param int $storeId
     * @param int[] $productIds
     * @return array<int, string> names keyed by product ID
     */
    private function loadEligibleNames(int $storeId, array $productIds): array
    {
        $collection = $this->collectionFactory->create();
        $collection->setStoreId($storeId)
            ->addIdFilter($productIds)
            ->addAttributeToSelect('name')
            ->addAttributeToFilter('status', ['eq' => Status::STATUS_ENABLED])
            ->addAttributeToFilter('visibility', ['in' => $this->visibility->getVisibleInCatalogIds()])
            ->addStoreFilter($storeId);
        // The helper's docblock names a narrower collection type, but it accepts any product collection.
        // @phpstan-ignore-next-line
        $this->stockHelper->addInStockFilterToCollection($collection);

        $names = [];
        /** @var \Magento\Catalog\Model\Product $product */
        foreach ($collection->getItems() as $product) {
            $names[(int)$product->getId()] = (string)$product->getName();
        }

        return $names;
    }
}
