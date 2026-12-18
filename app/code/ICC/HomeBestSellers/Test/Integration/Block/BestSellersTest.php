<?php
/**
 * Copyright © ICC. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace ICC\HomeBestSellers\Test\Integration\Block;

use ICC\HomeBestSellers\Block\BestSellers;
use ICC\HomeBestSellers\Model\ResourceModel\RankingSnapshot;
use ICC\HomeBestSellers\ViewModel\BestSellerCards;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Renders the Best Sellers block against a real snapshot and catalog (BSC-006, BSC-007, BSC-019).
 *
 * @magentoAppArea frontend
 * @magentoDbIsolation enabled
 */
class BestSellersTest extends TestCase
{
    private const STORE_ID = 1;

    /**
     * @magentoDataFixture Magento/Catalog/_files/product_simple.php
     */
    public function testRendersHeadingCardsNameAndProductLink(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $product = $objectManager->get(ProductRepositoryInterface::class)->get('simple');
        $this->storeSnapshot([(int)$product->getId()]);

        $html = $this->renderBlock();

        $this->assertStringContainsString('icc-bestsellers__title', $html);
        $this->assertStringContainsString('Best Sellers', $html);
        $this->assertStringContainsString('icc-bestsellers__slide', $html);
        $this->assertStringContainsString($product->getProductUrl(), $html);
        $this->assertStringContainsString('1 of 1', $html);
    }

    public function testRendersNothingWhenTheSnapshotIsEmpty(): void
    {
        $this->storeSnapshot([]);

        $this->assertSame('', trim($this->renderBlock()));
    }

    /**
     * Replace the snapshot of the default store view.
     *
     * @param int[] $productIds
     * @return void
     */
    private function storeSnapshot(array $productIds): void
    {
        $rows = [];
        foreach ($productIds as $position => $productId) {
            $rows[] = [
                'product_id' => $productId,
                'rank_position' => $position + 1,
                'units' => 10 - $position,
                'source' => 'RECENT',
                'last_sold_at' => '2026-01-10 10:00:00',
                'built_at' => '2026-01-11 02:30:00',
            ];
        }
        Bootstrap::getObjectManager()->get(RankingSnapshot::class)->replaceForStore(self::STORE_ID, $rows);
    }

    /**
     * Render the block the way the home page layout declares it.
     *
     * @return string
     */
    private function renderBlock(): string
    {
        $objectManager = Bootstrap::getObjectManager();
        $block = $objectManager->get(LayoutInterface::class)->createBlock(
            BestSellers::class,
            'icc.home.bestsellers',
            [
                'data' => [
                    'template' => 'ICC_HomeBestSellers::bestsellers.phtml',
                    'view_model' => $objectManager->create(BestSellerCards::class),
                ],
            ]
        );

        return $block->toHtml();
    }
}
