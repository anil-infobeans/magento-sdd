<?php
/**
 * Copyright © ICC. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace ICC\HomeBestSellers\Test\Unit\Block;

use ICC\HomeBestSellers\Block\BestSellers;
use ICC\HomeBestSellers\Model\RankingBuilder;
use ICC\HomeBestSellers\ViewModel\BestSellerCards;
use Magento\Customer\Model\Context as CustomerContext;
use Magento\Framework\App\Http\Context as HttpContext;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Framework\View\Element\Template\Context;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Covers cache lifetime, cache key variation, cache identities and empty rendering of the Best Sellers block
 * (BSC-019, BSC-NFR-001, BSC-NFR-002, BSC-NFR-004).
 */
class BestSellersTest extends TestCase
{
    /**
     * @var BestSellerCards&MockObject
     */
    private $viewModel;

    /**
     * @var BestSellers
     */
    private $block;

    protected function setUp(): void
    {
        $this->viewModel = $this->createMock(BestSellerCards::class);

        $store = $this->createMock(Store::class);
        $store->method('getId')->willReturn(2);
        $store->method('getCode')->willReturn('default');
        $store->method('getCurrentCurrencyCode')->willReturn('EUR');
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $httpContext = $this->createMock(HttpContext::class);
        $httpContext->method('getValue')->with(CustomerContext::CONTEXT_GROUP)->willReturn(3);

        $context = $this->createMock(Context::class);
        $context->method('getStoreManager')->willReturn($storeManager);
        $context->method('getResolver')->willReturn(
            $this->createMock(\Magento\Framework\View\Element\Template\File\Resolver::class)
        );
        $urlBuilder = $this->createMock(\Magento\Framework\UrlInterface::class);
        $urlBuilder->method('getBaseUrl')->willReturn('https://example.test/');
        $context->method('getUrlBuilder')->willReturn($urlBuilder);

        $this->block = (new ObjectManager($this))->getObject(
            BestSellers::class,
            [
                'context' => $context,
                'httpContext' => $httpContext,
                'data' => ['view_model' => $this->viewModel, 'area' => 'frontend'],
            ]
        );
    }

    public function testCacheLifetimeIsOneHour(): void
    {
        $this->assertSame(3600, $this->block->getCacheLifetime());
    }

    public function testCacheKeyVariesByStoreViewCurrencyAndCustomerGroup(): void
    {
        $key = $this->block->getCacheKeyInfo();

        $this->assertSame(2, $key['icc_bestsellers_store']);
        $this->assertSame('EUR', $key['icc_bestsellers_currency']);
        $this->assertSame(3, $key['icc_bestsellers_customer_group']);
    }

    public function testCacheIdentitiesContainTheRankingTagAndTheDisplayedProducts(): void
    {
        $this->viewModel->method('getIdentities')->willReturn(['cat_p_11', 'cat_p_12']);

        $this->assertSame(
            [RankingBuilder::CACHE_TAG, 'cat_p_11', 'cat_p_12'],
            $this->block->getIdentities()
        );
        $this->assertSame('icc_home_bestsellers', RankingBuilder::CACHE_TAG);
    }

    public function testCardsComeFromTheViewModel(): void
    {
        $cards = [['id' => 11, 'name' => 'Eleven', 'url' => 'u', 'image_html' => '', 'price_html' => '']];
        $this->viewModel->method('getCards')->willReturn($cards);

        $this->assertSame($cards, $this->block->getCards());
    }

    public function testNothingIsRenderedWhenThereAreNoCards(): void
    {
        $this->viewModel->method('hasCards')->willReturn(false);

        $method = new \ReflectionMethod($this->block, '_toHtml');
        $method->setAccessible(true);

        $this->assertSame('', $method->invoke($this->block));
    }
}
