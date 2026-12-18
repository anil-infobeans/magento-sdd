# ICC_HomeBestSellers

Home page "Best Sellers" carousel: up to six best-selling products shown in a carousel directly below the home page hero/banner content, three visible at a time, with left and right buttons and automatic scrolling.

Specification: [specs/001-homepage-bestsellers-carousel/spec.md](../../../../specs/001-homepage-bestsellers-carousel/spec.md)

## What it does

- Renders a "Best Sellers" section on the storefront home page (layout handle `cms_index_index`, after the `cms_page` block).
- Shows three products on desktop (1024 px and wider), two on tablet (640 to 1023 px) and one on phones; the section renders nothing at all when no eligible product exists.
- Left and right buttons move one product at a time and wrap around. The carousel advances by itself every 5 seconds, pauses while the pointer or keyboard focus is inside it, restarts its interval after a button press, and does not move automatically for users who prefer reduced motion.
- Without JavaScript the products are still shown as a scrollable row with working links.

## Ranking

- Net units per store view = invoiced quantity minus credit-memo quantity, counted on top-level order items only (a configurable product's variants roll up to the parent) and excluding canceled orders.
- Products sold in the last 30 days rank first (units descending, then latest invoice date descending). Products with only older sales fill the rest of a 30-row candidate buffer, so they appear only when fewer than six eligible recent products exist.
- Equal ranks are ordered alphabetically by the store view product name.
- Only enabled, catalog-visible, website-assigned, in-stock products are shown; eligibility is checked when the page is built, so a product that stops being eligible is replaced by the next-ranked one.
- The ranking lives in the table `icc_home_bestseller` (a snapshot, so page requests never aggregate sales data).

## Refreshing

| Mechanism | Schedule | Effect |
|---|---|---|
| Cron job `icc_home_bestsellers_rebuild_ranking` | daily at 02:30 (group `default`) | Recomputes the ranking of every store view and cleans the cache tag |
| Cron job `icc_home_bestsellers_refresh_cache` | hourly at minute 15 (group `default`) | Cleans the cache tag so availability changes show within one hour, whatever the full page cache TTL is |
| `bin/magento icc:bestsellers:rebuild [--store=<code or id>]` | on demand | Same as the daily job, for all store views or one; prints one line per store view; exits non-zero if any store view failed |

A failure in one store view is logged without sensitive data and does not stop the others; that store view keeps its previous snapshot.

## Caching

- Cache tag: `icc_home_bestsellers`, plus the cache identities of the displayed products (product saves and stock reindexes already clean those).
- Block cache lifetime: 3600 seconds. Cache key: store view, currency, customer group and template.

## Configuration

None. The interval (5000 ms) and the breakpoints (1024: 3, 640: 2, 0: 1) are widget options in `view/frontend/web/js/bestsellers-carousel.js`.

## Tests

```bash
vendor/bin/phpunit -c dev/tests/unit/phpunit.xml.dist app/code/ICC/HomeBestSellers/Test/Unit
vendor/bin/phpcs --standard=Magento2 -n app/code/ICC/HomeBestSellers
vendor/bin/phpstan analyse -c app/code/ICC/HomeBestSellers/phpstan.neon.dist --autoload-file=app/autoload.php
```

- JavaScript (Jasmine): `dev/tests/js/jasmine/tests/app/code/ICC/HomeBestSellers/frontend/js/`
- Integration (CI): `Test/Integration/`
- Functional (MFTF, group `icc_home_bestsellers`): `Test/Mftf/`. The empty-section test also has the group `icc_home_bestsellers_empty` and needs an environment with no invoiced orders.

## Install and rollback

```bash
bin/magento module:enable ICC_HomeBestSellers
bin/magento setup:upgrade
bin/magento icc:bestsellers:rebuild
bin/magento cache:flush
```

Rollback: `bin/magento module:disable ICC_HomeBestSellers`, then drop the table `icc_home_bestseller` and flush the cache. The module reads sales data only; no other Magento table is modified.
