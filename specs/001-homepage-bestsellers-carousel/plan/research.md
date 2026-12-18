# Phase 0 Research: Home Page Best Sellers Carousel

**Feature**: [spec.md](../spec.md) | **Plan**: [plan.md](./plan.md)

All Technical Context unknowns are resolved below. No `NEEDS CLARIFICATION` items remain.

## R1. Data source for the ranking

- **Decision**: Build a dedicated ranking snapshot table, rebuilt by a daily cron job and an on-demand console command, computed from invoice items net of credit memo items for the last 30 days, topped up from all-time totals.
- **Rationale**: The clarified definition (invoiced orders only, canceled and fully refunded excluded, 30-day window with all-time top-up, per store view) is not what Magento's native Bestsellers report stores. The native aggregation (`Magento\Sales\Model\ResourceModel\Report\Bestsellers`, cron `aggregate_sales_report_bestsellers_data`) sums `qty_ordered` for orders whose state is not canceled, so unpaid orders are counted, and it is bucketed by day/month/year rather than a rolling window. Reusing it would contradict BSC-001. A snapshot table also keeps the home page request free of aggregate queries (BSC-NFR-002).
- **Alternatives considered**:
  - Native `sales_bestsellers_aggregated_*` tables: rejected (counts ordered, not invoiced, quantity; calendar buckets).
  - Live query on `sales_invoice_item` per page view: rejected (violates BSC-NFR-002 and Principle VI).
  - Magento Reports "Ordered Products" collection: rejected (same ordered-quantity semantics, live query).
  - Admin-curated product list: out of scope per the spec.

## R2. What the snapshot stores and what is evaluated at read time

- **Decision**: The snapshot stores a ranked candidate list per store view (top 30 candidates: recent-window units first, then all-time top-up). Eligibility (enabled, visible in catalog, assigned to the store's website, in stock) is applied at read time through a product collection, and the first six eligible candidates are shown.
- **Rationale**: Eligibility changes (disabled, out of stock) must show within 1 hour (BSC-NFR-004), which a daily snapshot cannot do on its own. Storing a buffer of candidates lets an ineligible product be replaced by the next-ranked one (BSC-004) without recomputing the ranking.
- **Alternatives considered**: Storing only six products (rejected: no replacement when one becomes unavailable); filtering eligibility inside the aggregation SQL (rejected: goes stale between daily runs).

## R3. Units-sold formula, configurable products, tie-breaking

- **Decision**: Units = `SUM(sales_invoice_item.qty) - SUM(sales_creditmemo_item.qty)` over order-item rows that have no parent (`sales_order_item.parent_item_id IS NULL`), grouped by the order's `store_id` and the order item's `product_id`. The invoice date bounds the 30-day window. Rows with net units of 0 or less are dropped. Ties are broken by most recent invoice date, then product name.
- **Rationale**: In Magento the parent order-item row of a configurable product carries the configurable product's ID, so using parent rows only satisfies BSC-004b (variants roll up to the parent) without extra mapping. Netting credit memo quantities makes a fully refunded order contribute 0 (BSC-001) and a partially refunded order contribute only what was kept. Canceled orders cannot have invoiced-and-unrefunded quantity left, but the query still excludes `state = 'canceled'` as a safeguard.
- **Alternatives considered**: Using `qty_invoiced - qty_refunded` on `sales_order_item` (rejected: cannot be bounded by a date window); including child item rows (rejected: would list simple variants instead of the parent).

## R4. Name tie-break placement

- **Decision**: The snapshot stores `units` and `last_sold_at`; the final alphabetical tie-break is applied by the read-time provider after loading product names, so the name is always the store-view-localized current name.
- **Rationale**: Names are store-view specific and can change; storing them would go stale.
- **Alternatives considered**: Storing the name in the snapshot (rejected: stale and not store-view aware).

## R5. Placement in the page

- **Decision**: Add a layout update on the `cms_index_index` handle (home page only) that inserts the block into the `content` container directly after the `cms_page` block (the block that renders the CMS home page's hero/banner content).
- **Rationale**: `cms_index_index` applies only to the home page (BSC-005); `cms_page_view` defines the `cms_page` block inside `content`, so `after="cms_page"` puts the section directly below the existing hero/banner content as the first section in the body. The active theme is `Magento/luma` (theme_id 3), which uses the standard `content` container.
- **Alternatives considered**: A CMS widget placed in the home page content (rejected: depends on editing page content per store view, easy to remove by accident, and the spec calls for a fixed placement); a Page Builder content type (rejected: heavier and unnecessary).

## R6. Carousel front-end implementation

- **Decision**: A small dependency-free RequireJS widget (`mage/utils`-style jQuery UI widget, using the jQuery already present in Luma) driven by `data-mage-init`. Slides sit in a track moved with CSS transforms; the visible count comes from `matchMedia` against Luma's breakpoints; wrap-around is done with cloned boundary slides that are `aria-hidden` and not focusable.
- **Rationale**: No new third-party library is added (Principle VIII, XII). Page Builder bundles a carousel library, but depending on it would couple the home page to a module that can be disabled. The requirements are small (one-product step, wrap, pause, reduced motion), so a custom widget is simpler than configuring a library.
- **Alternatives considered**: Slick/Owl Carousel (rejected: extra dependency and bundle weight, accessibility behavior would still need custom work); CSS scroll-snap only (rejected: no wrap-around, no auto scroll).

## R7. Responsive breakpoints

- **Decision**: 3 visible at 1024 px and wider, 2 visible from 640 px to 1023 px, 1 visible below 640 px. These match Luma's `@screen__l` (1024) and `@screen__s` (640) variables.
- **Rationale**: Satisfies BSC-017 using the storefront's existing screen-width conventions (spec Assumptions).
- **Alternatives considered**: Introducing custom breakpoints (rejected: inconsistent with the theme).

## R8. Auto scroll and pause behavior

- **Decision**: A single re-armed timer advances one slide every 5000 ms. Pointer enter and focus-in pause it, pointer leave and focus-out resume it, button activation restarts the full interval, and `prefers-reduced-motion: reduce` disables it entirely. A product count at or below the visible count disables both buttons and the timer.
- **Rationale**: Directly implements BSC-013 to BSC-016 and BSC-018, and the "pause moving content" accessibility expectation (BSC-NFR-009).
- **Alternatives considered**: `setInterval` (rejected: harder to restart cleanly after a manual action); pausing on page-hidden (deferred: not required by the spec).

## R9. Touch swipe

- **Decision**: No swipe gesture in this release; touch users use the on-screen buttons.
- **Rationale**: Not in the spec (User Story 4 scenario 3 covers buttons on touch). Closes the low-impact item left Outstanding in the clarification session.
- **Alternatives considered**: Adding swipe (rejected for scope; can be a follow-up).

## R10. Caching and freshness

- **Decision**: The block is cacheable with a key that includes store view, currency, and customer group (price display can vary); cache lifetime 3600 seconds; cache tags are the identities of the displayed products plus a custom tag cleaned by each ranking rebuild. The cron rebuild runs daily.
- **Rationale**: Ranking and price/name changes meet the 24-hour target through the daily rebuild plus product-identity tags; disabling or stock changes meet the 1-hour target through the 3600-second block lifetime and the product cache tags Magento already cleans on product save and stock reindex. This also satisfies BSC-NFR-001 and BSC-NFR-002 (no per-request aggregation).
- **Risk**: Full Page Cache can serve the home page for its configured TTL if neither a product tag nor the custom tag is cleaned. Mitigation: the custom tag is added to the page identities, and the quickstart includes a check that the page reflects an out-of-stock change within the 1-hour target on this environment. If FPC TTL exceeds 1 hour and the check fails, the fix (a shorter dedicated TTL or an explicit clean after availability reindex) is handled during implementation.
- **Outcome (Phase 7, T052)**: On this environment the page cache is the built-in one with the default TTL of 86400 seconds, longer than the 1-hour target, and the block's 3600-second lifetime does not shorten a cached full page. Product-tag cleaning already covers product save and stock reindex. To bound the remaining cases (for example a stock change that fires no product tag), a second cron job `icc_home_bestsellers_refresh_cache` (`15 * * * *`, class `Cron/RefreshCache`) cleans the module cache tag every hour through `RankingBuilder::cleanCaches()`, so the home page is regenerated at least hourly.
- **Alternatives considered**: Disabling block cache (rejected: violates BSC-NFR-001); hole-punching with ESI (rejected: Varnish/ESI configuration is environment-specific and not needed).

## R11. Product card rendering

- **Decision**: A view model supplies card data; the template renders the image via Magento's image builder using the theme's existing `category_page_grid` image definition, the name, and the price through Magento's price renderer. Images beyond the initially visible window use native lazy loading, and every image has a fixed aspect ratio box so loading does not shift the layout.
- **Rationale**: Reuses the storefront's existing image and price rendering (Principle XII, BSC-007, BSC-NFR-003, BSC-NFR-012). Long names are clamped with CSS to keep card height uniform (spec edge case).
- **Alternatives considered**: Building price HTML by hand (rejected: would bypass tax/currency/special-price logic).

## R12. Accessibility pattern

- **Decision**: The section is a labeled region with `aria-roledescription="carousel"`; each slide is a group; the previous/next controls are real buttons with translatable accessible names; clones are hidden from assistive technology; the live region is `off` while auto-scrolling and `polite` while paused.
- **Rationale**: Follows the widely used carousel accessibility pattern and satisfies BSC-NFR-006 to BSC-NFR-009.
- **Alternatives considered**: Link-only navigation without a region role (rejected: no assistive-technology context).

## R13. Module and tooling constraints in this environment

- **Decision**: Implement as a new module `ICC_HomeBestSellers` under `app/code/ICC/`, alongside the existing `ICC_QuickConsultCredit`. No theme override is created because `app/design/frontend` contains no custom theme and the layout and template are module-owned.
- **Rationale**: Follows the established project layout and Principle I (extension-safe, no core edits).
- **Known constraints** (from repository notes): `setup:di:compile` fails for the CLI user because of `var/cache` ownership, so verification uses targeted PHPUnit unit tests, `php -l`, and XML/`setup:upgrade` checks; integration and API-functional suites are not configured locally, so integration tests are written but verified in CI or by an operator; PHPUnit runs via `vendor/bin/phpunit -c dev/tests/unit/phpunit.xml.dist <path>`; PHPCS uses the Magento2 standard with `-n`; PHPStan needs `--autoload-file=app/autoload.php`; the analyzer tooling can misreport valid PHP, so cross-check with `php -l`.
- **Alternatives considered**: Placing code in an existing module (rejected: unrelated responsibility, Principle II).
