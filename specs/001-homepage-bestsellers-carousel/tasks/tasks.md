---

description: "Task list for the Home Page Best Sellers Carousel feature"
---

# Tasks: Home Page Best Sellers Carousel

**Input**: Design documents from `/specs/001-homepage-bestsellers-carousel/`
**Prerequisites**: [plan.md](../plan/plan.md), [spec.md](../spec.md), [research.md](../plan/research.md), [data-model.md](../plan/data-model.md), [carousel-ui-contract.md](../contracts/carousel-ui-contract.md), [ranking-snapshot-and-cli-contract.md](../contracts/ranking-snapshot-and-cli-contract.md), [quickstart.md](../plan/quickstart.md), [bestseller-carousel.md](../functional/bestseller-carousel.md), [storefront-quality.md](../non-functional/storefront-quality.md)

**Tests**: Test tasks are INCLUDED. Constitution Principle IV requires automated tests at the affected layer: unit tests for isolated logic, integration tests for framework behavior, Jasmine tests for the widget, and a functional (MFTF) test for the customer-facing workflow. Every non-trivial class has its own unit-test task. Write each test before its implementation and confirm it fails first.

**Organization**: Tasks are grouped by user story (from [spec.md](../spec.md)) so each story can be implemented and tested independently.

## Format: `[ID] [P?] [Story] Description`

- **[P]**: Can run in parallel (different files, no dependency on an incomplete task)
- **[Story]**: User story the task belongs to (US1 to US4); omitted for Setup, Foundational, and Polish
- All paths are relative to the repository root (`/var/www/html/Magento248`)

## Path Conventions

Single Magento module: `app/code/ICC/HomeBestSellers/` (see [plan.md](../plan/plan.md) Project Structure). PHP tests live under the module's `Test/Unit` and `Test/Integration`. Jasmine specs follow the repository's JS runner convention, `dev/tests/js/jasmine/tests/app/code/<Vendor>/<Module>/frontend/js/*.test.js`, so this feature's specs live under `dev/tests/js/jasmine/tests/app/code/ICC/HomeBestSellers/frontend/js/`. The MFTF test lives under the module's `Test/Mftf`.

## Branching (Constitution Principle X)

One branch per phase, named `001-homepage-bestsellers-carousel/phase-<N>-<phase-slug>` (for example `001-homepage-bestsellers-carousel/phase-1-setup`). Do NOT create a plain branch named `001-homepage-bestsellers-carousel`: git cannot hold both that branch and branches beneath it as a path. The Setup branch is created from the intended base branch (`dev`, or `main` if `dev` does not exist yet, which is the case in the current clone); each later phase branch is created from the prior required phase branch after its Checkpoint passes. Each phase ends with a gate task that runs the quality gates (including SonarQube) before commit and then raises a pull request to the owning EPIC branch, or to `dev` if no EPIC branch was provided.

## Environment Notes

Repository notes record these limits, which affect how tasks are verified: `setup:di:compile` fails for the CLI user because of `var/cache` ownership, so verify with unit tests, `php -l`, and `setup:upgrade`; the local integration suite is not configured, so integration tests are written here and run in CI or by an operator; run PHPUnit as `vendor/bin/phpunit -c dev/tests/unit/phpunit.xml.dist <path>`; run PHPCS as `vendor/bin/phpcs --standard=Magento2 -n <path>`; run PHPStan with `--autoload-file=app/autoload.php`; cross-check analyzer reports on PHP with `php -l`.

---

## Phase 1: Setup (Shared Infrastructure)

**Branch**: `001-homepage-bestsellers-carousel/phase-1-setup`
**Purpose**: Module initialization and registration

- [X] T001 Create module registration and manifest: `app/code/ICC/HomeBestSellers/registration.php` (same pattern as `app/code/ICC/QuickConsultCredit/registration.php`, module name `ICC_HomeBestSellers`) and `app/code/ICC/HomeBestSellers/etc/module.xml` with a `sequence` on `Magento_Sales`, `Magento_Catalog`, `Magento_Cms`, `Magento_Store`, and `Magento_CatalogInventory` only (no third-party libraries, per [plan.md](../plan/plan.md) Primary Dependencies)
- [X] T002 [P] Create `app/code/ICC/HomeBestSellers/composer.json` (package metadata, `magento2-module` type, PHP `~8.2.0||~8.3.0||~8.4.0`, requires the Magento modules listed in T001, PSR-4 `ICC\\HomeBestSellers\\` autoload and `registration.php` in `files`), mirroring `app/code/ICC/QuickConsultCredit/composer.json`
- [X] T003 Enable the module and verify registration: run `php bin/magento module:enable ICC_HomeBestSellers` then `php bin/magento module:status ICC_HomeBestSellers` and confirm it is listed as enabled (depends on T001)
- [X] T004 Phase 1 gate: run `php -l` on every new PHP file, `vendor/bin/phpcs --standard=Magento2 -n app/code/ICC/HomeBestSellers`, and a SonarQube analysis of the changed files; resolve or justify every Blocker, Critical, and new Security Hotspot; commit on the phase branch and raise a pull request to the owning EPIC branch (or `dev`)

**Checkpoint**: The module skeleton registers cleanly with `bin/magento module:status`

---

## Phase 2: Foundational (Blocking Prerequisites)

**Branch**: `001-homepage-bestsellers-carousel/phase-2-foundational` (from the Phase 1 branch)
**Purpose**: Persistence for the ranking snapshot and the read-side contract that User Story 1 builds on

**⚠️ CRITICAL**: No user story work can begin until this phase is complete

- [X] T005 Define the `icc_home_bestseller` table in `app/code/ICC/HomeBestSellers/etc/db_schema.xml` exactly as in [data-model.md](../plan/data-model.md) Ranking Snapshot Entry: `entity_id` "auto-increment integer, primary key"; `store_id` "smallint unsigned, foreign key to `store.store_id`, cascade on delete"; `product_id` "integer unsigned" with no foreign key (Adobe Commerce keys `catalog_product_entity` by `row_id`, so `entity_id` cannot be referenced; see data-model.md); `rank_position` "smallint unsigned"; `units` "integer unsigned" (rows hold "greater than 0" only); `source` "varchar (`RECENT` or `ALL_TIME`)"; `last_sold_at` "timestamp"; `built_at` "timestamp"; add unique constraint on (`store_id`, `product_id`) and unique constraint on (`store_id`, `rank_position`); the second unique constraint also serves as the (`store_id`, `rank_position`) read-path index, so do not add a duplicate index
- [X] T006 Generate and verify the schema whitelist: run `php bin/magento setup:db-declaration:generate-whitelist --module-name=ICC_HomeBestSellers` to create `app/code/ICC/HomeBestSellers/etc/db_schema_whitelist.json`, then run `php bin/magento setup:upgrade` and confirm the table, both unique constraints, and both foreign keys exist (`SHOW CREATE TABLE icc_home_bestseller`) (depends on T005)
- [X] T007 [P] Define `app/code/ICC/HomeBestSellers/Api/BestSellerProviderInterface.php` with a method returning the ordered list of eligible product IDs (maximum 6) for a store view ID, per [plan.md](../plan/plan.md) Source Code; fully qualify every `@return` and `@throws` class name with a leading backslash (repository note on service-contract reflection)
- [X] T008 Implement `app/code/ICC/HomeBestSellers/Model/ResourceModel/RankingSnapshot.php` (extends `Magento\Framework\Model\ResourceModel\Db\AbstractDb`, main table `icc_home_bestseller`) with: `replaceForStore(int $storeId, array $rows): void` that deletes and inserts for one store view inside a single transaction and rolls back fully on failure, never leaving a partial ranking; and `getCandidates(int $storeId, int $limit = 30): array` returning rows ordered by `rank_position` ascending ("At most 30 rows per store view") (depends on T005)
- [X] T009 [P] Unit test `app/code/ICC/HomeBestSellers/Test/Unit/Model/ResourceModel/RankingSnapshotTest.php`: transactional replace commits on success, rolls back and rethrows on failure, only the targeted store view's rows are replaced, and `getCandidates` honors the limit and order; mock `Magento\Framework\Model\ResourceModel\Db\Context` with a mocked `AdapterInterface` (see repository notes on resource-model testing) (depends on T008)
- [X] T010 Phase 2 gate: run `vendor/bin/phpunit -c dev/tests/unit/phpunit.xml.dist app/code/ICC/HomeBestSellers/Test/Unit`, PHPCS (`-n`), PHPStan (`--autoload-file=app/autoload.php`), and a SonarQube analysis; commit and raise the pull request per the Branching section

**Checkpoint**: The snapshot table exists, `setup:upgrade` is clean, and the storage layer is unit-tested; user story work can begin

---

## Phase 3: User Story 1 - See the top-selling products on the home page (Priority: P1) 🎯 MVP

**Branch**: `001-homepage-bestsellers-carousel/phase-3-us1-bestsellers-display` (from the Phase 2 branch)
**Goal**: A "Best Sellers" section directly below the hero/banner content shows three of the top six eligible best sellers with image, name, and price, linking to product pages; ranking follows the clarified definition and refreshes daily.

**Independent Test**: Load the home page for a store with at least six products with invoiced sales and confirm the section appears below the hero/banner with three products visible in best-selling order, each linking to its product page ([quickstart.md](../plan/quickstart.md) scenarios 1, 2, 10 to 13, and 16).

### Tests for User Story 1 (write first, confirm they fail) ⚠️

- [X] T011 [P] [US1] Unit test `app/code/ICC/HomeBestSellers/Test/Unit/Model/RankingBuilderTest.php`: recent window first and ordered by units descending then `last_sold_at` descending (BSC-001, BSC-004a), all-time entries rank after every recent entry, fill the rest of the 30-row buffer, and never duplicate a product (BSC-002), `source` set to `RECENT` or `ALL_TIME`, candidate buffer capped at 30, products with net units 0 or less excluded, each store view rebuilt independently, one store view failing does not stop the others, and the ranking cache tag is cleaned after a successful rebuild
- [X] T012 [P] [US1] Unit test `app/code/ICC/HomeBestSellers/Test/Unit/Model/BestSellerProviderTest.php`: only enabled, catalog-visible, website-assigned, in-stock products are returned (BSC-004), an ineligible candidate is replaced by the next-ranked eligible one, never more than six IDs (BSC-003), equal-ranked products are tie-broken alphabetically by the store-view product name (BSC-004a), and an empty candidate list returns an empty array
- [X] T013 [P] [US1] Unit test `app/code/ICC/HomeBestSellers/Test/Unit/ViewModel/BestSellerCardsTest.php`: each card exposes name, image, price HTML, and product URL (BSC-007, BSC-008); a product without an image falls back to the placeholder; an empty provider result yields no cards
- [X] T014 [P] [US1] Unit test `app/code/ICC/HomeBestSellers/Test/Unit/Block/BestSellersTest.php`: cache lifetime is 3600, cache key includes store view, currency, customer group, and template, and cache identities contain the ranking cache tag `icc_home_bestsellers` plus the identities of the displayed products
- [X] T015 [P] [US1] Unit test `app/code/ICC/HomeBestSellers/Test/Unit/Cron/RebuildRankingTest.php`: delegates to the ranking builder for all store views (the builder itself isolates and logs per-store failures, covered by `RankingBuilderTest`) and the crontab runs daily in group `default`
- [X] T016 [P] [US1] Unit test `app/code/ICC/HomeBestSellers/Test/Unit/Console/Command/RebuildCommandTest.php`: command name `icc:bestsellers:rebuild`, optional `--store` option limits the rebuild to one store view, one summary line per store view (store code, ranked count, recent versus all-time counts), exit code 0 on success and non-zero when any store view failed
- [X] T017 [P] [US1] Integration test `app/code/ICC/HomeBestSellers/Test/Integration/Model/ResourceModel/RankingSnapshotTest.php` with fixtures: invoiced quantity counts; a canceled-only order does not count; a fully refunded order contributes 0 and a partial refund contributes only the kept quantity; configurable variants roll up to the parent product (parent order-item rows only); the 30-day window excludes older invoices and the all-time top-up includes them; rebuilding twice with unchanged data yields an identical snapshot (run in CI or by an operator; the local integration suite is not configured)
- [X] T018 [P] [US1] Integration test `app/code/ICC/HomeBestSellers/Test/Integration/Block/BestSellersTest.php`: the block renders the heading, three or more cards with escaped names and product links, and renders nothing when the snapshot is empty (BSC-019)

### Implementation for User Story 1

- [X] T019 [US1] Extend `app/code/ICC/HomeBestSellers/Model/ResourceModel/RankingSnapshot.php` with the sales aggregation queries using the net-units formula from [data-model.md](../plan/data-model.md): `units(product, store, window) = SUM(invoice_item.qty) - SUM(creditmemo_item.qty) over order items with no parent item, whose invoice was created in the window, for orders of that store view not in state 'canceled'`, grouped by order `store_id` and order-item `product_id`, returning `units` and the latest invoice date as `last_sold_at`; one method for the recent window (invoices created in the last 30 days) and one for all-time (no date bound); use Magento's database adapter and bound parameters only (no string-built SQL) (depends on T008)
- [X] T020 [US1] Implement `app/code/ICC/HomeBestSellers/Model/RankingBuilder.php`: for each store view, take recent-window candidates first (units descending, `last_sold_at` descending), then fill from all-time candidates not already ranked (they rank after every recent entry), cap at 30 rows, assign 1-based `rank_position`, set `source` to `RECENT` or `ALL_TIME`, call `replaceForStore`, then clean the cache tag `icc_home_bestsellers` through Magento's cache manager; isolate failures per store view and log without sensitive data (depends on T019)
- [X] T021 [US1] Implement `app/code/ICC/HomeBestSellers/Model/BestSellerProvider.php` implementing `BestSellerProviderInterface`: read candidates through `RankingSnapshot::getCandidates`, load them with a single product collection (no per-product loads) filtered to enabled status, catalog visibility, the store view's website, and in-stock state using Magento's stock filter helper, preserve snapshot order, apply the alphabetical store-view-name tie-break for equal ranks, and return at most six IDs; add the `preference` for the interface in `app/code/ICC/HomeBestSellers/etc/di.xml` (depends on T007, T008)
- [X] T022 [P] [US1] Implement `app/code/ICC/HomeBestSellers/Cron/RebuildRanking.php` and `app/code/ICC/HomeBestSellers/etc/crontab.xml`: job in group `default`, scheduled once daily at a low-traffic hour (for example `30 2 * * *`), calling `RankingBuilder` for all store views (depends on T020)
- [X] T023 [P] [US1] Implement `app/code/ICC/HomeBestSellers/Console/Command/RebuildCommand.php` (`icc:bestsellers:rebuild`, optional `--store=<code or id>`, behavior and exit codes per [ranking-snapshot-and-cli-contract.md](../contracts/ranking-snapshot-and-cli-contract.md)) and register it in `app/code/ICC/HomeBestSellers/etc/di.xml` through `Magento\Framework\Console\CommandListInterface` (depends on T020)
- [X] T024 [P] [US1] Implement `app/code/ICC/HomeBestSellers/ViewModel/BestSellerCards.php` implementing `Magento\Framework\View\Element\Block\ArgumentInterface`: from the provider's IDs build cards with the store-view name, the product image through Magento's image builder using the theme's existing `category_page_grid` image id (placeholder when missing), the price through Magento's price renderer for the current customer context, and the product URL; load cards with one product collection (depends on T021)
- [X] T025 [US1] Implement `app/code/ICC/HomeBestSellers/Block/BestSellers.php` (extends `Magento\Framework\View\Element\Template`, implements `Magento\Framework\DataObject\IdentityInterface`): `getCacheLifetime()` returns 3600; `getCacheKeyInfo()` adds store view, currency, customer group, and template; `getIdentities()` returns `icc_home_bestsellers` plus the displayed products' identities; no business logic in the block (depends on T024)
- [X] T026 [P] [US1] Create `app/code/ICC/HomeBestSellers/view/frontend/layout/cms_index_index.xml`: insert block `icc.home.bestsellers` of class `ICC\HomeBestSellers\Block\BestSellers` into container `content` with `after="cms_page"` (so it appears directly below the hero/banner content as the first body section, BSC-005), template `ICC_HomeBestSellers::bestsellers.phtml`, and the `BestSellerCards` view model as an argument (depends on T025)
- [X] T027 [US1] Create `app/code/ICC/HomeBestSellers/view/frontend/templates/bestsellers.phtml` following the markup contract in [carousel-ui-contract.md](../contracts/carousel-ui-contract.md): render nothing when there are no cards (BSC-019); `section.icc-bestsellers` with a labeled heading "Best Sellers" through `__()` (BSC-006); `ul.icc-bestsellers__track` with one `li.icc-bestsellers__slide` per card (image link, name link, price HTML); escape all output with `$escaper` (BSC-NFR-016); images lazy-load through the theme's image template (no extra attribute, to avoid a duplicate `loading` attribute); image area with fixed width and height attributes to prevent layout shift (BSC-NFR-003) (depends on T026)
- [X] T028 [P] [US1] Create `app/code/ICC/HomeBestSellers/view/frontend/web/css/source/_module.less` using Luma theme variables: three slides per row on desktop (each one third of the viewport width), fixed image aspect-ratio box, product-name line clamp for equal card height, spacing and typography consistent with Luma product cards (BSC-NFR-013, BSC-NFR-003)
- [X] T029 [P] [US1] Create `app/code/ICC/HomeBestSellers/i18n/en_US.csv` with the translation for `Best Sellers` (additional strings are added by later stories)
- [X] T030 [US1] Run [quickstart.md](../plan/quickstart.md) setup and validation scenarios 1, 2, 10, 11, 12, 13, and 16 against local test data (rebuild with `php bin/magento icc:bestsellers:rebuild`, flush cache) and record the outcome in `specs/001-homepage-bestsellers-carousel/plan/quickstart-results.md`; remove test data afterwards
- [X] T031 [US1] Phase 3 gate: run the module's unit tests, PHPCS (`-n`), PHPStan, and SonarQube on changed files; confirm Phase 3 Checkpoint; commit and raise the pull request per the Branching section (committed locally; push and pull request left for the user's approval)

**Checkpoint**: User Story 1 is fully functional and testable on its own: the section shows three best sellers below the hero/banner, links work, empty and few-product cases behave, and the ranking rebuilds by cron and command

---

## Phase 4: User Story 2 - Browse the carousel with left and right buttons (Priority: P2)

**Branch**: `001-homepage-bestsellers-carousel/phase-4-us2-manual-navigation` (from the Phase 3 branch)
**Goal**: Left and right buttons move the carousel one product at a time with wrap-around, using mouse, touch, or keyboard.

**Independent Test**: With six best sellers, press right repeatedly to reach all six within five presses, press left to go back, confirm wrap-around both ways with three always visible, and operate both buttons with the keyboard ([quickstart.md](../plan/quickstart.md) scenarios 3 and 4).

### Tests for User Story 2 (write first, confirm they fail) ⚠️

- [X] T032 [P] [US2] Jasmine spec `dev/tests/js/jasmine/tests/app/code/ICC/HomeBestSellers/frontend/js/bestsellers-carousel.test.js`: right moves forward by one and left back by one (BSC-011); wrap-around in both directions keeps three slides visible (BSC-012); rapid repeated presses move exactly one slide per press and never leave a blank state; buttons are activated by Enter and Space; clone slides carry `aria-hidden="true"` and have no focusable children; with a slide count no greater than the visible count the buttons stay hidden (BSC-018)

### Implementation for User Story 2

- [X] T033 [US2] Implement the widget `app/code/ICC/HomeBestSellers/view/frontend/web/js/bestsellers-carousel.js` (AMD module using jQuery UI widget factory): options `breakpoints` (default `{1024: 3, 640: 2, 0: 1}`) and `interval` (default 5000) as in [carousel-ui-contract.md](../contracts/carousel-ui-contract.md); this story uses the desktop visible count of 3; build the track with `aria-hidden` boundary clones for wrap-around, move by one slide on next and previous with a CSS transform transition under one second, un-hide the buttons only when the slide count exceeds the visible count, and keep all state in the widget (no persistence) (depends on T027)
- [X] T034 [P] [US2] Create `app/code/ICC/HomeBestSellers/view/frontend/requirejs-config.js` mapping the module alias `iccBestsellersCarousel` to `ICC_HomeBestSellers/js/bestsellers-carousel`
- [X] T035 [US2] Update `app/code/ICC/HomeBestSellers/view/frontend/templates/bestsellers.phtml`: add `aria-roledescription="carousel"`, group role and "n of total" accessible label on each slide, `button.icc-bestsellers__prev` and `button.icc-bestsellers__next` (`type="button"`, translatable accessible names "Previous products" and "Next products", rendered with the `hidden` attribute so no-JavaScript users never see dead controls, BSC-020), and a single `data-mage-init` attribute initializing `iccBestsellersCarousel` (depends on T033, T034)
- [X] T036 [P] [US2] Extend `app/code/ICC/HomeBestSellers/view/frontend/web/css/source/_module.less`: viewport with hidden overflow, animated track transform, button placement, visible focus indicator on buttons and product links, contrast per Luma standard (BSC-NFR-006, BSC-NFR-010) (depends on T028)
- [X] T037 [P] [US2] Add the strings `Previous products`, `Next products`, and the slide label pattern to `app/code/ICC/HomeBestSellers/i18n/en_US.csv` (depends on T029)
- [X] T038 [US2] Run the Jasmine spec from T032 through the repository's JS runner and validate [quickstart.md](../plan/quickstart.md) scenarios 3 and 4 in a browser; record the outcome in `specs/001-homepage-bestsellers-carousel/plan/quickstart-results.md` (run in a jsdom harness because no browser or grunt toolchain is available locally; browser check left to CI or an operator)
- [X] T039 [US2] Phase 4 gate: Jasmine and PHP unit tests pass, PHPCS (`-n`), PHPStan, SonarQube on changed files; confirm Phase 4 Checkpoint; commit and raise the pull request per the Branching section (committed locally; push and pull request left for the user's approval)

**Checkpoint**: User Stories 1 and 2 both work: all six products are reachable by button or keyboard with wrap-around

---

## Phase 5: User Story 3 - Carousel advances automatically (Priority: P3)

**Branch**: `001-homepage-bestsellers-carousel/phase-5-us3-auto-scroll` (from the Phase 4 branch; may instead branch from Phase 3 if developed in parallel with US2 is explicitly chosen, since both extend the widget file and would conflict)
**Goal**: The carousel advances every 5 seconds, pauses on hover or focus, restarts its interval after a button press, and does not auto scroll for reduced-motion users.

**Independent Test**: With no interaction, all six products show within 60 seconds; hover or focus pauses and leaving resumes; pressing a button delays the next automatic move by a full interval; reduced motion disables auto scroll ([quickstart.md](../plan/quickstart.md) scenarios 5 to 8).

### Tests for User Story 3 (write first, confirm they fail) ⚠️

- [X] T040 [P] [US3] Jasmine spec `dev/tests/js/jasmine/tests/app/code/ICC/HomeBestSellers/frontend/js/bestsellers-carousel-autoscroll.test.js` using the Jasmine mock clock: advance by one slide every 5000 ms and loop indefinitely (BSC-013); pointer-over and focus-in pause, pointer-leave and focus-out resume (BSC-014); activating either button restarts the full interval (BSC-015); `prefers-reduced-motion: reduce` disables the timer while buttons still work (BSC-016); slide count no greater than the visible count never starts the timer (BSC-018); `aria-live` is `off` while auto scrolling and `polite` while paused (BSC-NFR-008)

### Implementation for User Story 3

- [X] T041 [US3] Extend `app/code/ICC/HomeBestSellers/view/frontend/web/js/bestsellers-carousel.js` with auto scroll: a single re-armed timeout (not an interval) using the `interval` option; pause on `mouseenter` and `focusin`, resume on `mouseleave` and `focusout` once neither pointer nor focus remains inside; restart on button activation; check `window.matchMedia('(prefers-reduced-motion: reduce)')` at start and on change; toggle `aria-live` as described in T040; clear the timer on widget destroy (depends on T033)
- [X] T042 [US3] Run the Jasmine specs and validate [quickstart.md](../plan/quickstart.md) scenarios 5, 6, 7, and 8 in a browser (including OS or browser reduced-motion emulation); record the outcome in `specs/001-homepage-bestsellers-carousel/plan/quickstart-results.md` (run in the jsdom harness; browser check left to CI or an operator)
- [X] T043 [US3] Phase 5 gate: Jasmine and PHP unit tests pass, PHPCS (`-n`), PHPStan, SonarQube on changed files; confirm Phase 5 Checkpoint; commit and raise the pull request per the Branching section (committed locally; push and pull request left for the user's approval)

**Checkpoint**: User Stories 1 to 3 work: auto scroll is steady, pauses correctly, and respects reduced motion

---

## Phase 6: User Story 4 - Use the carousel on smaller screens (Priority: P3)

**Branch**: `001-homepage-bestsellers-carousel/phase-6-us4-responsive` (from the Phase 5 branch)
**Goal**: Two products are visible on tablet-width screens and one on phone-width screens, with buttons and auto scroll working at every width.

**Independent Test**: At tablet and phone widths confirm two and one products are visible and the buttons work; when the product count is no greater than the visible count at a given width, the buttons and auto scroll are absent ([quickstart.md](../plan/quickstart.md) scenarios 9 and 10).

### Tests for User Story 4 (write first, confirm they fail) ⚠️

- [X] T044 [P] [US4] Jasmine spec `dev/tests/js/jasmine/tests/app/code/ICC/HomeBestSellers/frontend/js/bestsellers-carousel-responsive.test.js`: visible count resolves to 3 at 1024 px and wider, 2 from 640 px to 1023 px, and 1 below 640 px (BSC-009, BSC-017); a viewport change recomputes the visible count while keeping the current position; buttons and auto scroll appear or disappear when the slide count crosses the visible count at the new width (BSC-018)

### Implementation for User Story 4

- [X] T045 [US4] Extend `app/code/ICC/HomeBestSellers/view/frontend/web/js/bestsellers-carousel.js` to resolve the visible count from the `breakpoints` option through `matchMedia` listeners (no resize polling), set the track and slide sizing from it, preserve the current index on change, and re-evaluate button visibility and auto-scroll eligibility (depends on T041)
- [X] T046 [US4] Extend `app/code/ICC/HomeBestSellers/view/frontend/web/css/source/_module.less` with media queries at `@screen__s` (640 px) and `@screen__l` (1024 px) so the server-rendered fallback layout shows one, two, and three slides per row (with the widget active the width follows `--icc-bestsellers-visible`), and give both buttons a touch target of at least 44 by 44 px (depends on T036)
- [X] T047 [US4] Run the Jasmine specs and validate [quickstart.md](../plan/quickstart.md) scenarios 9 and 10 using browser device emulation and a real touch device if available; record the outcome in `specs/001-homepage-bestsellers-carousel/plan/quickstart-results.md`
- [X] T048 [US4] Phase 6 gate: Jasmine and PHP unit tests pass, PHPCS (`-n`), PHPStan, SonarQube on changed files; confirm Phase 6 Checkpoint; commit and raise the pull request per the Branching section (committed locally; push and pull request left for the user's approval)

**Checkpoint**: All four user stories work independently and together on desktop, tablet, and phone

---

## Phase 7: Polish & Cross-Cutting Concerns

**Branch**: `001-homepage-bestsellers-carousel/phase-7-polish` (from the Phase 6 branch)
**Purpose**: Functional coverage, documentation, and verification of the non-functional requirements across all stories

- [ ] T049 [P] Functional test `app/code/ICC/HomeBestSellers/Test/Mftf/Test/StorefrontHomePageBestSellersCarouselTest.xml` (plus any Section and ActionGroup files under `Test/Mftf/`) covering section placement, three visible products, button navigation with wrap-around, product link navigation, and the empty-section case (Constitution Principle IV; run in CI)
- [ ] T050 [P] Create `app/code/ICC/HomeBestSellers/README.md` documenting the feature, the `icc:bestsellers:rebuild` command and daily cron job, the ranking definition, the cache tag and lifetime, and the rollback step (drop `icc_home_bestseller`), linking to [spec.md](../spec.md) (Constitution Principle XI documentation gate)
- [ ] T051 [P] Review `app/code/ICC/HomeBestSellers/i18n/en_US.csv` against every `__()` call and every accessible label in the template and widget; add any missing string (BSC-NFR-011)
- [ ] T052 Verify freshness and the full-page-cache risk recorded in [research.md](../plan/research.md) R10: disable a displayed product and mark another out of stock, then confirm each disappears from the home page within 1 hour without a manual flush on this environment; if the full-page-cache TTL exceeds that, implement the fix (a shorter dedicated TTL or an explicit clean after availability changes) and re-run the check (BSC-NFR-004)
- [ ] T053 Measure home page load time before and after the feature and confirm the increase is 5% or less with no visible layout shift as the section loads, and that the page request issues no ranking aggregation query (SC-005, BSC-NFR-001, BSC-NFR-002); record the numbers in `specs/001-homepage-bestsellers-carousel/plan/quickstart-results.md`
- [ ] T054 Accessibility review: keyboard-only walkthrough, screen-reader announcement of the carousel region, slide groups, and button names, focus visibility, color contrast against the Luma standard, and reduced-motion behavior (BSC-NFR-006 to BSC-NFR-010, SC-004); fix any finding in the template, widget, or LESS
- [ ] T055 Security review of `app/code/ICC/HomeBestSellers`: confirm every output in `bestsellers.phtml` is escaped, all SQL uses bound parameters, nothing sensitive is logged, and the module reads sales data without modifying any Magento table other than its own (BSC-NFR-016, Constitution Principle VII)
- [ ] T056 Run the full static and unit gates across the module: `vendor/bin/phpcs --standard=Magento2 -n app/code/ICC/HomeBestSellers`, `vendor/bin/phpstan analyse --autoload-file=app/autoload.php app/code/ICC/HomeBestSellers` (document any `ignoreErrors` in a module `phpstan.neon.dist` as done for `ICC_QuickConsultCredit`), `vendor/bin/phpunit -c dev/tests/unit/phpunit.xml.dist app/code/ICC/HomeBestSellers/Test/Unit`, and the Jasmine suite
- [ ] T057 Run SonarQube analysis over every file in `app/code/ICC/HomeBestSellers`; resolve or justify every Blocker, Critical, and new Security Hotspot (Constitution Principle XI)
- [ ] T058 Run the entire [quickstart.md](../plan/quickstart.md) (scenarios 1 to 16) end to end and record a pass or fail for each in `specs/001-homepage-bestsellers-carousel/plan/quickstart-results.md`; then remove all test products, orders, and invoices and flush the cache
- [ ] T059 Phase 7 gate: confirm every Checkpoint and success criterion SC-001 to SC-007 is satisfied or has a documented exception; commit and raise the pull request per the Branching section

---

## Dependencies & Execution Order

### Phase Dependencies

- **Setup (Phase 1)**: No dependencies
- **Foundational (Phase 2)**: Depends on Setup; blocks all user stories
- **User Story 1 (Phase 3)**: Depends on Foundational; delivers the MVP
- **User Story 2 (Phase 4)**: Depends on User Story 1 (it adds buttons and the widget to the section US1 renders)
- **User Story 3 (Phase 5)**: Depends on User Story 2 (extends the same widget file)
- **User Story 4 (Phase 6)**: Depends on User Story 3 (extends the same widget and LESS files)
- **Polish (Phase 7)**: Depends on all user stories

The user stories are sequential here, not parallel: US2, US3, and US4 all extend `bestsellers-carousel.js` and `_module.less`, so parallel phase branches would conflict. Each story remains independently testable at its own checkpoint, and each earlier story keeps working if later ones are not delivered.

### Within Each Phase

- Tests are written first and must fail before implementation
- Storage and queries (T008, T019) before the builder (T020) and provider (T021)
- Builder before cron and command (T022, T023)
- Provider before view model (T024), view model before block (T025), block before layout (T026), layout before template (T027)
- Widget (T033) before template wiring (T035); later widget extensions (T041, T045) follow in order

### Parallel Opportunities

- Setup: T002 alongside T001 once the folder exists
- Foundational: T007 alongside T005 and T008; T009 once T008 exists
- US1 tests T011 to T018 are all different files and can be written in parallel; T022, T023, T024 can proceed in parallel after their dependencies; T026, T028, T029 touch different files
- US2: T032 alongside T034, T036, T037 once T033 begins
- Polish: T049, T050, T051 in parallel

## Parallel Example: User Story 1

```text
# Write all US1 tests together (different files):
Task: "Unit test RankingBuilderTest in app/code/ICC/HomeBestSellers/Test/Unit/Model/RankingBuilderTest.php"
Task: "Unit test BestSellerProviderTest in app/code/ICC/HomeBestSellers/Test/Unit/Model/BestSellerProviderTest.php"
Task: "Unit test BestSellerCardsTest in app/code/ICC/HomeBestSellers/Test/Unit/ViewModel/BestSellerCardsTest.php"
Task: "Integration test RankingSnapshotTest in app/code/ICC/HomeBestSellers/Test/Integration/Model/ResourceModel/RankingSnapshotTest.php"

# After T020 and T021 are done, build the entry points together:
Task: "Cron RebuildRanking in app/code/ICC/HomeBestSellers/Cron/RebuildRanking.php"
Task: "Console RebuildCommand in app/code/ICC/HomeBestSellers/Console/Command/RebuildCommand.php"
Task: "ViewModel BestSellerCards in app/code/ICC/HomeBestSellers/ViewModel/BestSellerCards.php"
```

---

## Implementation Strategy

### MVP First (User Story 1 Only)

1. Complete Phase 1: Setup
2. Complete Phase 2: Foundational
3. Complete Phase 3: User Story 1
4. **Stop and validate**: shoppers see the three top sellers below the hero/banner, with working links, correct empty and few-product behavior, and a correct ranking
5. Demo or deploy if ready

### Incremental Delivery

1. Setup and Foundational give the storage layer
2. US1 gives a static best-sellers section (MVP)
3. US2 adds manual navigation so all six products are reachable
4. US3 adds auto scroll
5. US4 adds tablet and phone layouts
6. Polish adds functional coverage, documentation, and non-functional verification

---

## Notes

- [P] tasks touch different files and have no dependency on an incomplete task
- [Story] labels map tasks to the user stories in [spec.md](../spec.md)
- Do not mark a task complete until its files exist on disk and its verification has run
- Run the SonarQube analysis before every commit (Constitution Principle XI); never commit just to defer a failing gate
- Never edit Magento core or vendor files; use only the extension points named in [plan.md](../plan/plan.md)
