<?php
/**
 * Copyright © ICC. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace ICC\HomeBestSellers\Test\Unit\Model;

use ICC\HomeBestSellers\Api\BestSellerProviderInterface;
use ICC\HomeBestSellers\Model\BestSellerProvider;
use ICC\HomeBestSellers\Model\ResourceModel\RankingSnapshot;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\CatalogInventory\Helper\Stock;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Covers read-time eligibility, replacement by the next-ranked product, the six-product limit and the
 * alphabetical tie-break of the best-seller provider (BSC-003, BSC-004, BSC-004a, BSC-019).
 */
class BestSellerProviderTest extends TestCase
{
    /**
     * @var RankingSnapshot&MockObject
     */
    private $snapshot;

    /**
     * @var CollectionFactory&MockObject
     */
    private $collectionFactory;

    /**
     * @var Visibility&MockObject
     */
    private $visibility;

    /**
     * @var Stock&MockObject
     */
    private $stockHelper;

    /**
     * @var BestSellerProvider
     */
    private $provider;

    protected function setUp(): void
    {
        $this->snapshot = $this->createMock(RankingSnapshot::class);
        $this->collectionFactory = $this->createMock(CollectionFactory::class);
        $this->visibility = $this->createMock(Visibility::class);
        $this->visibility->method('getVisibleInCatalogIds')->willReturn([2, 4]);
        $this->stockHelper = $this->createMock(Stock::class);

        $this->provider = new BestSellerProvider(
            $this->snapshot,
            $this->collectionFactory,
            $this->visibility,
            $this->stockHelper
        );
    }

    public function testNoCandidatesReturnsAnEmptyListWithoutLoadingProducts(): void
    {
        $this->snapshot->method('getCandidates')->willReturn([]);
        $this->collectionFactory->expects($this->never())->method('create');

        $this->assertSame([], $this->provider->getProductIds(1));
    }

    public function testOnlyEligibleProductsAreReturnedInRankOrder(): void
    {
        $this->snapshot->method('getCandidates')->willReturn([
            $this->candidate(10, 9),
            $this->candidate(11, 8),
            $this->candidate(12, 7),
        ]);
        // Product 10 is disabled/hidden/out of stock, so the collection no longer returns it.
        $this->givenCollectionReturns([12 => 'Twelve', 11 => 'Eleven']);

        $this->assertSame([11, 12], $this->provider->getProductIds(1));
    }

    public function testEligibilityFiltersAreAppliedForTheStoreView(): void
    {
        $this->snapshot->method('getCandidates')->with(5)->willReturn([
            $this->candidate(10, 9),
            $this->candidate(11, 8),
        ]);
        $collection = $this->createMock(Collection::class);
        $collection->expects($this->once())->method('setStoreId')->with(5)->willReturnSelf();
        $collection->expects($this->once())->method('addIdFilter')->with([10, 11])->willReturnSelf();
        $collection->expects($this->once())->method('addAttributeToSelect')->with('name')->willReturnSelf();
        $attributeFilters = [];
        $collection->expects($this->exactly(2))->method('addAttributeToFilter')->willReturnCallback(
            function ($attribute, $condition) use (&$attributeFilters, $collection) {
                $attributeFilters[$attribute] = $condition;
                return $collection;
            }
        );
        $collection->expects($this->once())->method('addStoreFilter')->with(5)->willReturnSelf();
        $collection->method('getItems')->willReturn([]);
        $this->stockHelper->expects($this->once())->method('addInStockFilterToCollection')->with($collection);
        $this->collectionFactory->method('create')->willReturn($collection);

        $this->provider->getProductIds(5);

        $this->assertSame(
            ['status' => ['eq' => Status::STATUS_ENABLED], 'visibility' => ['in' => [2, 4]]],
            $attributeFilters
        );
    }

    public function testNeverReturnsMoreThanSixProducts(): void
    {
        $candidates = [];
        $names = [];
        for ($id = 1; $id <= 10; $id++) {
            $candidates[] = $this->candidate($id, 100 - $id);
            $names[$id] = 'Product ' . $id;
        }
        $this->snapshot->method('getCandidates')->willReturn($candidates);
        $this->givenCollectionReturns($names);

        $this->assertSame(
            [1, 2, 3, 4, 5, 6],
            $this->provider->getProductIds(1)
        );
        $this->assertSame(BestSellerProviderInterface::MAX_PRODUCTS, count($this->provider->getProductIds(1)));
    }

    public function testNextRankedEligibleProductReplacesAnIneligibleOne(): void
    {
        $candidates = [];
        $names = [];
        for ($id = 1; $id <= 8; $id++) {
            $candidates[] = $this->candidate($id, 100 - $id);
            if ($id !== 2) { // product 2 became unavailable
                $names[$id] = 'Product ' . $id;
            }
        }
        $this->snapshot->method('getCandidates')->willReturn($candidates);
        $this->givenCollectionReturns($names);

        $this->assertSame([1, 3, 4, 5, 6, 7], $this->provider->getProductIds(1));
    }

    public function testEqualRankingProductsAreOrderedAlphabeticallyByName(): void
    {
        $this->snapshot->method('getCandidates')->willReturn([
            $this->candidate(20, 5, 'RECENT', '2026-12-01 10:00:00'),
            $this->candidate(21, 5, 'RECENT', '2026-12-01 10:00:00'),
            $this->candidate(22, 5, 'RECENT', '2026-12-01 10:00:00'),
            $this->candidate(23, 4, 'RECENT', '2026-12-01 10:00:00'),
        ]);
        $this->givenCollectionReturns([20 => 'zeta lamp', 21 => 'Alpha lamp', 22 => 'beta lamp', 23 => 'Aardvark']);

        // 20, 21, 22 tie on units and last sale date, so they sort by name; 23 has fewer units and stays last.
        $this->assertSame([21, 22, 20, 23], $this->provider->getProductIds(1));
    }

    public function testRecentAndAllTimeEntriesWithTheSameUnitsAreNotMergedIntoOneTieGroup(): void
    {
        $this->snapshot->method('getCandidates')->willReturn([
            $this->candidate(30, 5, 'RECENT', '2026-12-01 10:00:00'),
            $this->candidate(31, 5, 'ALL_TIME', '2026-12-01 10:00:00'),
        ]);
        $this->givenCollectionReturns([30 => 'Zebra', 31 => 'Apple']);

        $this->assertSame([30, 31], $this->provider->getProductIds(1));
    }

    /**
     * @param array<int, string> $namesById eligible products keyed by ID
     * @return void
     */
    private function givenCollectionReturns(array $namesById): void
    {
        $items = [];
        foreach ($namesById as $id => $name) {
            $product = $this->createMock(Product::class);
            $product->method('getId')->willReturn($id);
            $product->method('getName')->willReturn($name);
            $items[$id] = $product;
        }
        $collection = $this->createMock(Collection::class);
        foreach (['setStoreId', 'addIdFilter', 'addAttributeToSelect', 'addAttributeToFilter', 'addStoreFilter'] as $method) {
            $collection->method($method)->willReturnSelf();
        }
        $collection->method('getItems')->willReturn($items);
        $this->collectionFactory->method('create')->willReturn($collection);
    }

    /**
     * @param int $productId
     * @param int $units
     * @param string $source
     * @param string $lastSoldAt
     * @return array<string, mixed>
     */
    private function candidate(
        int $productId,
        int $units,
        string $source = 'RECENT',
        string $lastSoldAt = '2026-12-01 10:00:00'
    ): array {
        return [
            'product_id' => (string)$productId,
            'rank_position' => $productId,
            'units' => (string)$units,
            'source' => $source,
            'last_sold_at' => $lastSoldAt,
        ];
    }
}
