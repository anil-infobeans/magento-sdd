# Quickstart Results: Phase 3 (User Story 1)

**Feature**: [spec.md](../spec.md) | **Quickstart**: [quickstart.md](quickstart.md) | **Run on**: local Adobe Commerce 2.4.8, store view `default`, theme Magento/luma

## Environment limits

The local web server cannot render the storefront for this user: the Apache virtual host for `local.magento.com` does not serve Magento on 127.0.0.1, and the web user cannot write `generated/code`. Scenarios that need a browser were therefore checked by rendering the block through the Magento object manager on the command line (the same layout block, view model, template and theme), and the Phase 3 scenarios that need real browser pixels (1 visual order and three visible, 2 link click-through) are marked as partly verified. Re-run them in a browser once the web server is available.

## Results

| # | Scenario | Result | Evidence |
|---|---|---|---|
| 1 | Section appears and is ordered | Partly verified | `bin/magento icc:bestsellers:rebuild` printed `default: 2 products ranked (0 from the last 30 days, 2 from all-time sales)`. The rendered block has `section.icc-bestsellers`, heading "Best Sellers" and slides in rank order (product 51 with 200 units, then product 49 with 2 units), each with image, name and price. Three-visible layout is in the compiled LESS (checked with less.php); not seen in a browser. |
| 2 | Card links | Verified in markup | Image link and name link both point to the product URL (`http://local.magento.com/bundle.html`, `.../quick-consult-credit.html`). |
| 10 | Few products | Verified (CLI render) | Two eligible products render two slides and no `<button>` element. Auto scroll and button hiding are Phase 4 and 5 work. |
| 11 | No products | Verified (CLI render) | With the snapshot emptied inside a rolled-back transaction, the block outputs an empty string: no section, no heading. Snapshot restored (2 rows). |
| 12 | Unavailable product | Covered by tests | `BestSellerProviderTest` verifies a disabled, invisible, not-in-website or out-of-stock candidate is replaced by the next-ranked eligible one. The 1-hour block lifetime is covered by `BestSellersTest`. Not run end to end in a browser. |
| 13 | Ranking rules | Verified (database) | `RankingSnapshotTest` (integration) logic was run against the live database inside rolled-back transactions: 6 of 6 cases passed (invoiced counts, canceled excluded, full and partial refund, configurable roll-up, 30-day window versus all-time, idempotent rebuild). The test file itself runs in CI only. |
| 16 | Localization | Partly verified | All visible strings pass through `__()`; `i18n/en_US.csv` has the entries. Prices render in the store view currency through Magento's price renderer. Not switched to a second store view locally (only one store view exists). |

## Automated checks

- Unit tests: 41 tests, 114 assertions, all passing.
- PHPCS (Magento2, `-n`, php and phtml): no errors.
- PHPStan level 5 on Block, Console, Cron, Model, ViewModel: no errors.
- Layout, crontab, di and module XML validated against their schemas.
- Luma LESS with the module LESS compiled without errors.

## Test data cleanup

No data was left behind. Integration-style checks ran in rolled-back transactions. The snapshot table holds the two rows built from live data by the rebuild command.
