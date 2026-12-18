<?php
/**
 * Copyright © ICC. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace ICC\HomeBestSellers\Test\Unit\ViewModel;

use ICC\HomeBestSellers\Api\BestSellerProviderInterface;
use ICC\HomeBestSellers\ViewModel\BestSellerCards;
use Magento\Catalog\Block\Product\Image;
use Magento\Catalog\Block\Product\ImageBuilder;
use Magento\Catalog\Model\Config;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\Pricing\Render;
use Magento\Framework\View\LayoutInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Covers card content, rank order, image and price rendering and identities of the card view model
 * (BSC-007, BSC-008).
 */
class BestSellerCardsTest extends TestCase
{
    /**
     * @var BestSellerProviderInterface&MockObject
     */
    private $provider;

    /**
     * @var CollectionFactory&MockObject
     */
    private $collectionFactory;

    /**
     * @var ImageBuilder&MockObject
     */
    private $imageBuilder;

    /**
     * @var LayoutInterface&MockObject
     */
    private $layout;

    /**
     * @var BestSellerCards
     */
    private $viewModel;

    protected function setUp(): void
    {
        $this->provider = $this->createMock(BestSellerProviderInterface::class);
        $this->collectionFactory = $this->createMock(CollectionFactory::class);
        $this->imageBuilder = $this->createMock(ImageBuilder::class);
        $this->layout = $this->createMock(LayoutInterface::class);

        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn(2);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $catalogConfig = $this->createMock(Config::class);
        $catalogConfig->method('getProductAttributes')->willReturn(['name', 'small_image']);

        $this->viewModel = new BestSellerCards(
            $this->provider,
            $this->collectionFactory,
            $storeManager,
            $catalogConfig,
            $this->imageBuilder,
            $this->layout
        );
    }

    public function testNoEligibleProductsYieldNoCardsAndNoQueries(): void
    {
        $this->provider->method('getProductIds')->with(2)->willReturn([]);
        $this->collectionFactory->expects($this->never())->method('create');

        $this->assertSame([], $this->viewModel->getCards());
        $this->assertFalse($this->viewModel->hasCards());
        $this->assertSame([], $this->viewModel->getIdentities());
    }

    public function testCardsExposeNameLinkImageAndPriceInProviderOrder(): void
    {
        $this->provider->method('getProductIds')->willReturn([12, 11]);
        $this->givenProducts([
            11 => ['name' => 'Eleven', 'url' => 'https://shop.test/eleven.html'],
            12 => ['name' => 'Twelve', 'url' => 'https://shop.test/twelve.html'],
        ]);
        $this->givenImagesAndPrices();

        $cards = $this->viewModel->getCards();

        $this->assertSame([12, 11], array_column($cards, 'id'));
        $this->assertSame('Twelve', $cards[0]['name']);
        $this->assertSame('https://shop.test/twelve.html', $cards[0]['url']);
        $this->assertSame('<img data-product="12"/>', $cards[0]['image_html']);
        $this->assertSame('<span class="price">12</span>', $cards[0]['price_html']);
        $this->assertTrue($this->viewModel->hasCards());
    }

    public function testCardsAreBuiltOnceAndIdentitiesComeFromTheDisplayedProducts(): void
    {
        $this->provider->expects($this->once())->method('getProductIds')->willReturn([11, 12]);
        $this->givenProducts([
            11 => ['name' => 'Eleven', 'url' => 'u11', 'identities' => ['cat_p_11']],
            12 => ['name' => 'Twelve', 'url' => 'u12', 'identities' => ['cat_p_12']],
        ]);
        $this->givenImagesAndPrices();

        $this->viewModel->getCards();
        $this->viewModel->getCards();

        $this->assertSame(['cat_p_11', 'cat_p_12'], $this->viewModel->getIdentities());
    }

    public function testImagesUseTheThemeProductListImageWithoutDuplicatingTheLazyLoadingAttribute(): void
    {
        $this->provider->method('getProductIds')->willReturn([1, 2, 3, 4, 5]);
        $products = [];
        for ($id = 1; $id <= 5; $id++) {
            $products[$id] = ['name' => 'P' . $id, 'url' => 'u' . $id];
        }
        $this->givenProducts($products);

        $attributes = [];
        $this->imageBuilder->method('create')->willReturnCallback(
            function (Product $product, string $imageId, array $attrs) use (&$attributes) {
                $attributes[(int)$product->getId()] = [$imageId, $attrs];
                $image = $this->createMock(Image::class);
                $image->method('toHtml')->willReturn('<img/>');
                return $image;
            }
        );
        $this->givenPriceRenderer();

        $this->viewModel->getCards();

        $this->assertCount(5, $attributes);
        foreach ($attributes as $imageArguments) {
            $this->assertSame(['category_page_grid', []], $imageArguments);
        }
    }

    public function testCollectionIsLoadedForTheStoreViewWithPriceDataAndUrls(): void
    {
        $this->provider->method('getProductIds')->with(2)->willReturn([11]);
        $collection = $this->createMock(Collection::class);
        $collection->expects($this->once())->method('setStoreId')->with(2)->willReturnSelf();
        $collection->expects($this->once())->method('addIdFilter')->with([11])->willReturnSelf();
        $collection->expects($this->once())->method('addAttributeToSelect')->with(['name', 'small_image'])
            ->willReturnSelf();
        $collection->expects($this->once())->method('addMinimalPrice')->willReturnSelf();
        $collection->expects($this->once())->method('addFinalPrice')->willReturnSelf();
        $collection->expects($this->once())->method('addTaxPercents')->willReturnSelf();
        $collection->expects($this->once())->method('addUrlRewrite')->willReturnSelf();
        $collection->method('getItems')->willReturn([]);
        $this->collectionFactory->method('create')->willReturn($collection);

        $this->assertSame([], $this->viewModel->getCards());
    }

    /**
     * @param array<int, array{name: string, url: string, identities?: string[]}> $definitions
     * @return void
     */
    private function givenProducts(array $definitions): void
    {
        $items = [];
        foreach ($definitions as $id => $definition) {
            $product = $this->createMock(Product::class);
            $product->method('getId')->willReturn($id);
            $product->method('getName')->willReturn($definition['name']);
            $product->method('getProductUrl')->willReturn($definition['url']);
            $product->method('getIdentities')->willReturn($definition['identities'] ?? []);
            $items[$id] = $product;
        }

        $collection = $this->createMock(Collection::class);
        foreach ([
            'setStoreId', 'addIdFilter', 'addAttributeToSelect', 'addMinimalPrice',
            'addFinalPrice', 'addTaxPercents', 'addUrlRewrite',
        ] as $method) {
            $collection->method($method)->willReturnSelf();
        }
        $collection->method('getItems')->willReturn($items);
        $this->collectionFactory->method('create')->willReturn($collection);
    }

    private function givenImagesAndPrices(): void
    {
        $this->imageBuilder->method('create')->willReturnCallback(
            function (Product $product) {
                $image = $this->createMock(Image::class);
                $image->method('toHtml')->willReturn('<img data-product="' . $product->getId() . '"/>');
                return $image;
            }
        );
        $this->givenPriceRenderer();
    }

    private function givenPriceRenderer(): void
    {
        $renderer = $this->createMock(Render::class);
        $renderer->method('render')->willReturnCallback(
            static fn (string $code, Product $product) => '<span class="price">' . $product->getId() . '</span>'
        );
        $this->layout->method('getBlock')->with('product.price.render.default')->willReturn($renderer);
    }
}
