<?php
/**
 * Copyright © ICC. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace ICC\HomeBestSellers\Block;

use ICC\HomeBestSellers\Model\RankingBuilder;
use ICC\HomeBestSellers\ViewModel\BestSellerCards;
use Magento\Customer\Model\Context as CustomerContext;
use Magento\Framework\App\Http\Context as HttpContext;
use Magento\Framework\DataObject\IdentityInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;

/**
 * Home page Best Sellers carousel block.
 *
 * The block is cached in the block cache and the full page cache for one hour, so product availability and
 * prices follow the catalog within that window (BSC-NFR-004). A ranking rebuild or a change to a displayed
 * product invalidates it earlier through its cache identities.
 */
class BestSellers extends Template implements IdentityInterface
{
    private const CACHE_LIFETIME = 3600;

    /**
     * @var HttpContext
     */
    private $httpContext;

    /**
     * @param Context $context
     * @param HttpContext $httpContext
     * @param array $data
     */
    public function __construct(
        Context $context,
        HttpContext $httpContext,
        array $data = []
    ) {
        $this->httpContext = $httpContext;
        parent::__construct($context, $data);
    }

    /**
     * @inheritdoc
     */
    public function getCacheLifetime()
    {
        return self::CACHE_LIFETIME;
    }

    /**
     * Vary the cached block by store view, display currency and customer group (prices differ by group).
     *
     * @return array
     */
    public function getCacheKeyInfo()
    {
        $store = $this->_storeManager->getStore();
        /** @var \Magento\Store\Model\Store $store */
        return array_merge(
            parent::getCacheKeyInfo(),
            [
                'icc_bestsellers_store' => (int)$store->getId(),
                'icc_bestsellers_currency' => (string)$store->getCurrentCurrencyCode(),
                'icc_bestsellers_customer_group' => $this->httpContext->getValue(CustomerContext::CONTEXT_GROUP),
            ]
        );
    }

    /**
     * @inheritdoc
     */
    public function getIdentities()
    {
        return array_merge([RankingBuilder::CACHE_TAG], $this->getViewModel()->getIdentities());
    }

    /**
     * Get the cards to render.
     *
     * @return array<int, array{id: int, name: string, url: string, image_html: string, price_html: string}>
     */
    public function getCards(): array
    {
        return $this->getViewModel()->getCards();
    }

    /**
     * Render nothing, not even the heading, when there is no product to show (BSC-019).
     *
     * @return string
     */
    protected function _toHtml()
    {
        if (!$this->getViewModel()->hasCards()) {
            return '';
        }

        return parent::_toHtml();
    }

    /**
     * Get the view model passed through the layout.
     *
     * @return BestSellerCards
     */
    private function getViewModel(): BestSellerCards
    {
        return $this->getData('view_model');
    }
}
