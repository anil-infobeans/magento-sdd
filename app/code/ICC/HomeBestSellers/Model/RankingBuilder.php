<?php
/**
 * Copyright © ICC. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace ICC\HomeBestSellers\Model;

use ICC\HomeBestSellers\Model\ResourceModel\RankingSnapshot;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Computes and stores the best-seller ranking snapshot for each store view.
 *
 * Recent (30-day) entries rank first; all-time entries fill the rest of the 30-row candidate buffer.
 * Because all-time entries rank after every recent entry, they only reach the carousel when fewer than six
 * eligible recent products exist (BSC-002). Product eligibility is applied at read time, not here.
 */
class RankingBuilder
{
    public const CACHE_TAG = 'icc_home_bestsellers';

    private const WINDOW_DAYS = 30;
    private const SOURCE_RECENT = 'RECENT';
    private const SOURCE_ALL_TIME = 'ALL_TIME';
    private const DATE_FORMAT = 'Y-m-d H:i:s';
    private const FAILURE_MESSAGE = 'Rebuild failed; see the exception log for details.';

    /**
     * @var RankingSnapshot
     */
    private $snapshot;

    /**
     * @var StoreManagerInterface
     */
    private $storeManager;

    /**
     * @var CacheInterface
     */
    private $cache;

    /**
     * @var ManagerInterface
     */
    private $eventManager;

    /**
     * @var DateTime
     */
    private $dateTime;

    /**
     * @var LoggerInterface
     */
    private $logger;

    /**
     * @param RankingSnapshot $snapshot
     * @param StoreManagerInterface $storeManager
     * @param CacheInterface $cache
     * @param ManagerInterface $eventManager
     * @param DateTime $dateTime
     * @param LoggerInterface $logger
     */
    public function __construct(
        RankingSnapshot $snapshot,
        StoreManagerInterface $storeManager,
        CacheInterface $cache,
        ManagerInterface $eventManager,
        DateTime $dateTime,
        LoggerInterface $logger
    ) {
        $this->snapshot = $snapshot;
        $this->storeManager = $storeManager;
        $this->cache = $cache;
        $this->eventManager = $eventManager;
        $this->dateTime = $dateTime;
        $this->logger = $logger;
    }

    /**
     * Rebuild the ranking of one store view, or of every store view when no ID is given.
     *
     * A failure in one store view is logged and does not stop the others; its previous snapshot stays in place.
     *
     * @param int|null $storeId
     * @return array<int, array{code: string, recent: int, all_time: int, error: string|null}> keyed by store ID
     */
    public function rebuild(?int $storeId = null): array
    {
        $stores = $storeId === null ? $this->storeManager->getStores() : [$this->storeManager->getStore($storeId)];

        $results = [];
        $anySucceeded = false;
        foreach ($stores as $store) {
            $id = (int)$store->getId();
            try {
                $counts = $this->rebuildStore($id);
                $results[$id] = ['code' => (string)$store->getCode(), 'error' => null] + $counts;
                $anySucceeded = true;
            } catch (\Throwable $e) {
                $this->logger->error(
                    'Best sellers ranking rebuild failed for a store view.',
                    ['store_id' => $id, 'exception' => $e]
                );
                $results[$id] = [
                    'code' => (string)$store->getCode(),
                    'recent' => 0,
                    'all_time' => 0,
                    'error' => self::FAILURE_MESSAGE,
                ];
            }
        }

        if ($anySucceeded) {
            $this->cleanCaches();
        }

        return $results;
    }

    /**
     * Rebuild and store the ranking of a single store view.
     *
     * @param int $storeId
     * @return array{recent: int, all_time: int} number of stored rows per source
     * @throws \Throwable
     */
    public function rebuildStore(int $storeId): array
    {
        $now = $this->dateTime->gmtTimestamp();
        $since = $this->dateTime->gmtDate(self::DATE_FORMAT, $now - self::WINDOW_DAYS * 86400);
        $builtAt = $this->dateTime->gmtDate(self::DATE_FORMAT, $now);
        $limit = RankingSnapshot::MAX_CANDIDATES;

        $ranked = [];
        foreach ($this->sort($this->snapshot->getNetUnits($storeId, $since)) as $row) {
            if (count($ranked) >= $limit) {
                break;
            }
            $ranked[$row['product_id']] = $row + ['source' => self::SOURCE_RECENT];
        }
        $recentCount = count($ranked);

        if ($recentCount < $limit) {
            foreach ($this->sort($this->snapshot->getNetUnits($storeId, null)) as $row) {
                if (count($ranked) >= $limit) {
                    break;
                }
                if (!isset($ranked[$row['product_id']])) {
                    $ranked[$row['product_id']] = $row + ['source' => self::SOURCE_ALL_TIME];
                }
            }
        }

        $rows = [];
        $position = 1;
        foreach ($ranked as $productId => $row) {
            $rows[] = [
                'product_id' => $productId,
                'rank_position' => $position++,
                'units' => $row['units'],
                'source' => $row['source'],
                'last_sold_at' => $row['last_sold_at'],
                'built_at' => $builtAt,
            ];
        }

        $this->snapshot->replaceForStore($storeId, $rows);

        return ['recent' => $recentCount, 'all_time' => count($ranked) - $recentCount];
    }

    /**
     * Order by units descending, then most recent sale, then product ID so the order is stable (BSC-004a).
     *
     * @param array<int, array{product_id: int, units: int, last_sold_at: string}> $rows
     * @return array<int, array{product_id: int, units: int, last_sold_at: string}>
     */
    private function sort(array $rows): array
    {
        usort(
            $rows,
            static fn (array $a, array $b): int => [$b['units'], $b['last_sold_at'], $a['product_id']]
                <=> [$a['units'], $a['last_sold_at'], $b['product_id']]
        );

        return $rows;
    }

    /**
     * Flush block and page caches that hold the carousel.
     *
     * Called after every successful rebuild and by the hourly refresh job, so the home page never serves
     * availability older than one hour even when the full page cache TTL is longer (BSC-NFR-004).
     *
     * @return void
     */
    public function cleanCaches(): void
    {
        $this->cache->clean([self::CACHE_TAG]);
        $this->eventManager->dispatch('clean_cache_by_tags', ['object' => new RankingCacheIdentity()]);
    }
}
