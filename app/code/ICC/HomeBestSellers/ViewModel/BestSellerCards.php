<?php
/**
 * Copyright © ICC. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace ICC\HomeBestSellers\ViewModel;

use ICC\HomeBestSellers\Api\BestSellerProviderInterface;
use Magento\Catalog\Block\Product\ImageBuilder;
use Magento\Catalog\Model\Config;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Catalog\Pricing\Price\FinalPrice;
use Magento\Framework\Pricing\Render;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Prepares the product cards (image, name, price, link) of the home page Best Sellers carousel.
 */
class BestSellerCards implements ArgumentInterface
{
    private const IMAGE_ID = 'category_page_grid';
    private const PRICE_RENDER_BLOCK = 'product.price.render.default';

    /**
     * @var BestSellerProviderInterface
     */
    private $provider;

    /**
     * @var CollectionFactory
     */
    private $collectionFactory;

    /**
     * @var StoreManagerInterface
     */
    private $storeManager;

    /**
     * @var Config
     */
    private $catalogConfig;

    /**
     * @var ImageBuilder
     */
    private $imageBuilder;

    /**
     * @var LayoutInterface
     */
    private $layout;

    /**
     * @var array<int, array<string, mixed>>|null
     */
    private $cards;

    /**
     * @var string[]
     */
    private $identities = [];

    /**
     * @param BestSellerProviderInterface $provider
     * @param CollectionFactory $collectionFactory
     * @param StoreManagerInterface $storeManager
     * @param Config $catalogConfig
     * @param ImageBuilder $imageBuilder
     * @param LayoutInterface $layout
     */
    public function __construct(
        BestSellerProviderInterface $provider,
        CollectionFactory $collectionFactory,
        StoreManagerInterface $storeManager,
        Config $catalogConfig,
        ImageBuilder $imageBuilder,
        LayoutInterface $layout
    ) {
        $this->provider = $provider;
        $this->collectionFactory = $collectionFactory;
        $this->storeManager = $storeManager;
        $this->catalogConfig = $catalogConfig;
        $this->imageBuilder = $imageBuilder;
        $this->layout = $layout;
    }

    /**
     * Get the cards in best-selling order.
     *
     * Each card has the keys `id`, `name`, `url`, `image_html` and `price_html`; `name` and `url` are raw
     * values that the template must escape.
     *
     * @return array<int, array{id: int, name: string, url: string, image_html: string, price_html: string}>
     */
    public function getCards(): array
    {
        if ($this->cards === null) {
            $this->cards = $this->buildCards();
        }

        return $this->cards;
    }

    /**
     * Whether there is at least one product to show.
     *
     * @return bool
     */
    public function hasCards(): bool
    {
        return $this->getCards() !== [];
    }

    /**
     * Get cache identities of the displayed products.
     *
     * @return string[]
     */
    public function getIdentities(): array
    {
        $this->getCards();

        return $this->identities;
    }

    /**
     * Load the products and render their images and prices.
     *
     * @return array<int, array{id: int, name: string, url: string, image_html: string, price_html: string}>
     */
    private function buildCards(): array
    {
        $storeId = (int)$this->storeManager->getStore()->getId();
        $productIds = $this->provider->getProductIds($storeId);
        if ($productIds === []) {
            return [];
        }

        $collection = $this->collectionFactory->create();
        $collection->setStoreId($storeId)
            ->addIdFilter($productIds)
            ->addAttributeToSelect($this->catalogConfig->getProductAttributes())
            ->addMinimalPrice()
            ->addFinalPrice()
            ->addTaxPercents()
            ->addUrlRewrite();
        /** @var array<int, Product> $products */
        $products = $collection->getItems();

        $cards = [];
        $identities = [];
        foreach ($productIds as $productId) {
            $product = $products[$productId] ?? null;
            if ($product === null) {
                continue;
            }
            $cards[] = [
                'id' => (int)$product->getId(),
                'name' => (string)$product->getName(),
                'url' => (string)$product->getProductUrl(),
                'image_html' => $this->renderImage($product),
                'price_html' => $this->renderPrice($product),
            ];
            $identities[] = $product->getIdentities();
        }
        $this->identities = array_values(array_unique(array_merge([], ...$identities)));

        return $cards;
    }

    /**
     * Render the product image using the theme's product-list image definition.
     *
     * The theme's image template already lazy-loads images, so no extra loading attribute is passed (BSC-NFR-003).
     *
     * @param Product $product
     * @return string
     */
    private function renderImage(Product $product): string
    {
        return $this->imageBuilder->create($product, self::IMAGE_ID, [])->toHtml();
    }

    /**
     * Render the final price with Magento's price renderer (tax, currency and special prices included).
     *
     * @param Product $product
     * @return string
     */
    private function renderPrice(Product $product): string
    {
        $priceRender = $this->layout->getBlock(self::PRICE_RENDER_BLOCK);
        if (!$priceRender) {
            $priceRender = $this->layout->createBlock(
                Render::class,
                self::PRICE_RENDER_BLOCK,
                ['data' => ['price_render_handle' => 'catalog_product_prices']]
            );
        }
        /** @var Render $priceRender */

        return (string)$priceRender->render(
            FinalPrice::PRICE_CODE,
            $product,
            [
                'include_container' => true,
                'display_minimal_price' => true,
                'zone' => Render::ZONE_ITEM_LIST,
                'list_category_page' => true,
                'price_id' => 'icc-bestseller-price-' . $product->getId(),
            ]
        );
    }
}
