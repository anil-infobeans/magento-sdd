<?php
/**
 * Copyright © ICC. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace ICC\HomeBestSellers\Api;

/**
 * Supplies the ordered product IDs shown in the home page Best Sellers carousel.
 *
 * @api
 */
interface BestSellerProviderInterface
{
    /**
     * Maximum number of products shown in the carousel (BSC-003).
     */
    public const MAX_PRODUCTS = 6;

    /**
     * Get the ordered IDs of eligible best-selling products for a store view.
     *
     * Only enabled, catalog-visible, website-assigned, in-stock products are returned,
     * at most {@see self::MAX_PRODUCTS}, in best-selling order.
     *
     * @param int $storeId
     * @return int[]
     */
    public function getProductIds(int $storeId): array;
}
