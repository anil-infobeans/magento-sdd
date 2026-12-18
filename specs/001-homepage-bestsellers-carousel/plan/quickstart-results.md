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

---

# Quickstart Results: Phase 4 (User Story 2)

## Environment limits

No browser can reach the storefront from this machine (see Phase 3 notes), so scenarios 3 and 4 were checked with the Jasmine spec run in a jsdom harness (Jasmine 5, jQuery 3, the repository's jQuery UI widget factory) instead of the repository's browser JS runner, which needs a full `npm install` of the Magento grunt toolchain. The spec file is written in the repository's AMD format and is picked up by its runner (`tests/app/code/**/frontend/**/*.test.js`). Run it there and in a real browser in CI or by an operator.

| # | Scenario | Result | Evidence |
|---|---|---|---|
| 3 | Manual navigation | Verified in jsdom | 16 specs, 0 failures. Right moves one slide, left moves back one; all six products are reached within three presses of right (window of three); wrap-around works in both directions with three slides always in view; 25 rapid presses each way move exactly one slide per press with no blank state. |
| 4 | Keyboard operation | Partly verified | Prev and next are real `<button type="button">` elements with translatable accessible names, so Enter and Space activate them natively; clones and out-of-view slides are `aria-hidden` with their links removed from the tab order. Focus ring styling is in the compiled LESS. Not exercised with a physical keyboard. |
| 10 | Few products | Verified in jsdom | One to three products: buttons stay hidden, no clones, widget not activated. Four products: buttons appear. |

## Automated checks

- Jasmine (jsdom harness): 16 specs, 0 failures.
- PHP unit tests: 41 tests, 114 assertions, all passing.
- PHPCS (Magento2, `-n`, php, phtml, js): no errors.
- Luma LESS with the module LESS compiles; button, active-track and reduced-motion rules are emitted.

---

# Quickstart Results: Phase 5 (User Story 3)

Checked in the same jsdom harness as Phase 4 (Jasmine mock clock, stubbed `matchMedia`); no browser or 60-second wall-clock run was possible locally. Re-run scenarios 5 to 8 in a browser in CI or by an operator.

| # | Scenario | Result | Evidence |
|---|---|---|---|
| 5 | Auto scroll | Verified in jsdom | One slide per 5000 ms, looping past the last slide; custom `interval` honoured; with three or fewer products the timer never starts. |
| 6 | Pause and resume | Verified in jsdom | Pointer over the section or focus inside it pauses; leaving resumes with a full interval; focus moving between elements inside the section stays paused; hover plus focus stay paused until both are gone. |
| 7 | Timer restart | Verified in jsdom | Pressing next or previous restarts the full 5000 ms interval. |
| 8 | Reduced motion | Verified in jsdom | With `prefers-reduced-motion: reduce` there is no automatic movement and the buttons still work; a change of the preference starts or stops auto scroll; the CSS transition is also disabled under that media query. Not checked with OS-level emulation. |

`aria-live` on the track is `off` while auto scroll runs and `polite` while paused or auto scroll is not allowed (BSC-NFR-008).

## Automated checks

- Jasmine (jsdom harness): 29 specs (16 navigation, 13 auto scroll), 0 failures.
- PHP unit tests: 41 tests, 114 assertions, all passing.
- PHPCS (Magento2, `-n`, php, phtml, js): no errors.

---

# Quickstart Results: Phase 6 (User Story 4)

Checked in the jsdom harness with a stubbed `matchMedia` that simulates the viewport width; no device emulation or touch device was available locally. Re-run scenarios 9 and 10 with browser device emulation and a real touch device in CI or by an operator.

| # | Scenario | Result | Evidence |
|---|---|---|---|
| 9 | Responsive | Verified in jsdom | Visible count is 3 at 1024 px and wider, 2 from 640 to 1023 px, and 1 below 640 px. A viewport change recomputes the count through media query listeners (no resize polling), keeps the current product, and keeps one wrap-around set of clones. Buttons keep working after a change. The server fallback layout uses the same breakpoints (`@screen__s`, `@screen__l`) and the widget sets `--icc-bestsellers-visible` so slide width always matches the logic. Both buttons are 44 x 44 px. |
| 10 | Few products | Verified in jsdom | With three products the buttons, clones and auto scroll are absent at 1200 px and appear at 800 px (two visible); they disappear again when the width grows. Two products show buttons at phone width and none at tablet width. |

## Automated checks

- Jasmine (jsdom harness): 44 specs (16 navigation, 13 auto scroll, 15 responsive), 0 failures.
- Luma LESS with the module LESS compiles; the active-slide rule compiles to `calc((100% - (var(--icc-bestsellers-visible, 3) - 1) * 20px) / var(--icc-bestsellers-visible, 3))`.
- PHP unit tests: 41 tests, 114 assertions, all passing.

---

# Quickstart Results: Phase 7 (Polish) and Final Pass

## T052 Freshness (BSC-NFR-004)

Finding: the full page cache TTL is 86400 s (built-in cache), above the 1-hour target. Product save and stock reindex already clean the product cache tags that the block publishes. Fix: hourly cron `icc_home_bestsellers_refresh_cache` (`15 * * * *`) cleans the module tag so the page is rebuilt at least hourly; covered by `Test/Unit/Cron/RefreshCacheTest.php`. A live disable-and-wait check needs the cron runner and a browser, so it is left to an operator.

## T053 Performance (SC-005, BSC-NFR-001, BSC-NFR-002)

Page load time before and after cannot be measured here because the storefront is not reachable from this environment. Structural evidence, measured with a database profiler around a warm block render (`/tmp/smoke5.php`):

- 24 queries in total, 0 of them touching `sales_order`, `sales_invoice` or `sales_creditmemo`. The ranking aggregation runs only in the cron and CLI rebuild.
- The block render took about 17 ms on a warm kernel (rebuilt only on a cache miss; the block is then cached for 3600 s and the page by the full page cache).
- Layout shift: the section is server-rendered in the initial HTML, and each image is wrapped in Magento's `product-image-container`, which reserves the image box from the image definition, so late-loading images do not move content. Not confirmed with a browser performance trace.

## T054 Accessibility review (BSC-NFR-006 to BSC-NFR-010, SC-004)

| Check | Result |
|---|---|
| Region | `section` with `aria-roledescription="carousel"` and `aria-labelledby` pointing at the heading |
| Slides | Each slide is a labeled group ("n of N"); the image link duplicates the name link, so it is `aria-hidden` with `tabindex="-1"`; clones and off-screen slides are `aria-hidden` and their links leave the tab order |
| Buttons | Real `<button type="button">` elements with translated names "Previous products" and "Next products"; Enter and Space work natively |
| Focus | Visible outline in Luma blue (about 5.3:1 against white); buttons 44 x 44 px |
| Contrast | Arrow glyph and text use the Luma text color (above 12:1 against white) |
| Live region | `off` during auto scroll, `polite` when paused or when auto scroll is not allowed |
| Reduced motion | No automatic movement; the transition is disabled |
| Off-screen slides | Slides outside the visible window are `aria-hidden` and not focusable |

No finding required a change. A screen-reader run (NVDA, VoiceOver) was not possible here and remains an operator step.

## T055 Security review (BSC-NFR-016)

- Template: every output is escaped; the only unescaped values are the Magento-rendered `image_html` and `price_html` fragments.
- SQL: built through the Magento adapter with bound parameters. The only `Expression` uses are the literals `SUM(item.qty)` and `MAX(doc.created_at)`; no request data reaches a query.
- Logging: only the store id and the exception, with a generic message.
- Data access: sales tables are read only; the module writes only `icc_home_bestseller`.
- Widget: no `html()`, `eval` or string-built markup.

## T056 / T057 Static gates

- PHPCS (Magento2, `-n`, php, phtml, js, xml): no errors.
- PHPStan (level 5, module `phpstan.neon.dist`): no errors.
- PHP unit tests: 43 tests, 118 assertions, all passing.
- Jasmine (jsdom harness): 44 specs, 0 failures.
- SonarQube for IDE: reports parse errors on valid docblocks, which `php -l`, PHPCS and PHPStan do not confirm; no Blocker, Critical or Security Hotspot finding is backed by a second tool.

## T058 Full quickstart pass

| # | Scenario | Status | Where verified |
|---|---|---|---|
| 1 | Section appears and is ordered | Partly verified | CLI render, ranking order, placement in layout (Phase 3); visual check in a browser pending |
| 2 | Card links | Verified | Rendered markup |
| 3 | Manual navigation | Verified | jsdom, 16 specs |
| 4 | Keyboard operation | Partly verified | Native buttons and jsdom; real focus ring pending |
| 5 | Auto scroll | Verified | jsdom fake timers |
| 6 | Pause and resume | Verified | jsdom |
| 7 | Timer restart | Verified | jsdom |
| 8 | Reduced motion | Verified | jsdom; OS-level emulation pending |
| 9 | Responsive | Verified | jsdom with a matchMedia stub and compiled LESS; device emulation pending |
| 10 | Few products | Verified | CLI render and jsdom |
| 11 | No products | Verified | CLI render with an empty snapshot |
| 12 | Unavailable product | Covered by tests | Unit tests plus the hourly refresh; live check pending |
| 13 | Ranking rules | Verified | Integration test logic run against the database in rolled-back transactions (6 of 6) |
| 14 | No JavaScript | Verified in markup | Slides and links are server-rendered; buttons are `hidden` until the widget starts |
| 15 | Performance | Structural evidence only | See T053 |
| 16 | Localization | Partly verified | All strings use `__()`; `i18n/en_US.csv` complete; multi-store view not exercised |

No scenario failed. Items marked pending need a browser, MFTF or the CI integration suite (MFTF tests are in `Test/Mftf/`). Test data used by the rolled-back checks was never committed; the snapshot table holds 2 rows built from real data by the CLI rebuild.

SonarQube for IDE on `bestsellers-carousel.js` (T057): three minor maintainability notes only, all justified. `var self = this` (three places) is the Magento jQuery UI widget convention for timer callbacks; `mod()` is a small pure helper kept inside the AMD factory. No Blocker, Critical or Security Hotspot findings. On the PHP files the tool reports parse errors on valid docblocks (`array{...}` shapes), which `php -l`, PHPCS and PHPStan do not reproduce.
