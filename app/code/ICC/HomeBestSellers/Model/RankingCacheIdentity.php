<?php
/**
 * Copyright © ICC. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace ICC\HomeBestSellers\Model;

use Magento\Framework\DataObject\IdentityInterface;

/**
 * Carries the ranking cache tag so Magento's tag-based cache invalidation
 * (event `clean_cache_by_tags`) can flush full-page and block caches after a rebuild.
 */
class RankingCacheIdentity implements IdentityInterface
{
    /**
     * @inheritdoc
     */
    public function getIdentities()
    {
        return [RankingBuilder::CACHE_TAG];
    }
}
