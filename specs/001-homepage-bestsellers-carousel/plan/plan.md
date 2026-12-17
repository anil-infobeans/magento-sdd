# Implementation Plan: Home Page Best Sellers Carousel

**Branch**: `001-homepage-bestsellers-carousel` | **Date**: 2026-12-17 | **Spec**: [spec.md](../spec.md)

**Input**: Feature specification from `/specs/001-homepage-bestsellers-carousel/spec.md`

## Summary

Show up to six best-selling products in a carousel directly below the hero/banner content on the home page: three visible at a time (two on tablet, one on phone), left and right buttons, wrap-around, and a 5-second auto scroll that pauses on hover or focus and is disabled for reduced-motion users.

Technical approach (details in [research.md](./research.md)):

- A new module `ICC_HomeBestSellers` under `app/code/ICC/` (no core or vendor changes).
- A ranking snapshot table, rebuilt daily by cron and on demand by a console command, computed from invoice items net of credit memo items over 30 days with an all-time top-up (the clarified definition differs from Magento's native Bestsellers aggregation).
- Read-time eligibility filtering (enabled, visible, website-assigned, in stock) over a 30-candidate buffer, so an unavailable product is replaced by the next-ranked one.
- A layout update on the home page handle inserts a cacheable block after the CMS page content; a view model prepares card data; a template renders the markup.
- A small dependency-free RequireJS widget implements the carousel behavior; styling uses Luma theme variables.

## Technical Context

**Language/Version**: PHP 8.3 (installed 8.3.26), Magento / Adobe Commerce 2.4.8, JavaScript (AMD/RequireJS with the jQuery shipped in Luma), LESS

**Primary Dependencies**: `Magento_Sales`, `Magento_Catalog`, `Magento_Cms`, `Magento_Store`, `Magento_CatalogInventory` or MSI stock status (whichever the installation uses), Luma theme; no new third-party packages

**Storage**: MySQL 8.4; one new table `icc_home_bestseller` via declarative schema ([data-model.md](./data-model.md)); block and full-page cache tags

**Testing**: PHPUnit unit tests (`vendor/bin/phpunit -c dev/tests/unit/phpunit.xml.dist`), Magento integration tests for the ranking query and the block, Jasmine unit tests for the widget, manual and functional validation through [quickstart.md](./quickstart.md)

**Target Platform**: Linux server running Apache/PHP-FPM; storefront in current supported desktop and mobile browsers

**Project Type**: Magento module (backend data and rendering plus storefront UI)

**Performance Goals**: Home page load time increase of 5% or less; zero aggregation queries on the page request path; no layout shift when the section loads (BSC-NFR-001 to BSC-NFR-003)

**Constraints**: Ranking within 24 hours, availability within 1 hour (BSC-NFR-004); no changes to Magento core or vendor code; accessible and translatable; works with JavaScript unavailable except for scrolling; verification limits in this environment (no `setup:di:compile` for the CLI user, local integration suite not configured) are documented in [research.md](./research.md) R13

**Scale/Scope**: One block, at most six cards per page, up to 30 snapshot rows per store view, a handful of store views, one daily job

All items resolved; no `NEEDS CLARIFICATION` remain.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-checked after Phase 1 design (below).*

| Principle | Assessment | Status |
|---|---|---|
| I. Code Quality and Architecture | New module follows standard structure; DI throughout; business logic in a provider and resource model, not in the template or block; view model for presentation data; layout XML for placement; no core edits | Pass |
| II. Code Maintainability | Small cohesive classes (ranking builder, snapshot resource, provider, view model, cron, command); no premature abstraction | Pass |
| III. PHP and PSR Compliance | PSR-12 style and PSR-4 autoload; exceptions logged through Magento's logger without sensitive data | Pass |
| IV. Testing Standards | Unit tests for ordering, top-up, tie-break, eligibility handling; integration test for the ranking query and block; Jasmine tests for widget behavior; the local integration suite is not configured here, so those tests are verified in CI or by an operator (mitigation recorded) | Pass with noted environment limit |
| V. User Experience Consistency | Reuses Luma styles, standard price and image rendering, translatable strings | Pass |
| VI. Performance | Snapshot avoids per-request aggregation; cached block with tags; lazy-loaded off-screen images; fixed image boxes | Pass |
| VII. Security and Data Handling | No user input; output escaped; read-only access to sales data; no secrets or personal data stored | Pass |
| VIII. Magento Core Compatibility | Public APIs and extension points only (layout, view model, cron, console command, declarative schema) | Pass |
| IX. Configuration and Deployment Safety | Declarative schema; empty-table safe default; rollback by dropping the module table; no environment-specific behavior | Pass |
| X. Version Control and Feature Branches | One branch per phase in `tasks/tasks.md`, each phase PR to the owning EPIC branch or `dev` | Pass (applied at task time) |
| XI. Quality Gates | PHPCS (Magento2, `-n`), PHPStan, SonarQube before every commit, tests, docs | Pass (applied at implementation) |
| XII. Least Change | New isolated module; reuses image, price, cache, and cron mechanisms; no configuration screen, no swipe, no extra libraries | Pass |
| XIII. Specification Organization | Plan artifacts under `plan/`, contracts under `contracts/`, requirements under `functional/` and `non-functional/`, checklist under `checklists/`; only `spec.md` at the feature root | Pass |

**Post-design re-check**: No violations introduced by the design. The Complexity Tracking table remains empty.

## Project Structure

### Documentation (this feature)

```text
specs/001-homepage-bestsellers-carousel/
├── spec.md                                   # Master specification (/speckit-specify, /speckit-clarify)
├── functional/
│   └── bestseller-carousel.md
├── non-functional/
│   └── storefront-quality.md
├── checklists/
│   └── requirements.md
├── plan/
│   ├── plan.md                               # This file
│   ├── research.md                           # Phase 0
│   ├── data-model.md                         # Phase 1
│   └── quickstart.md                         # Phase 1
├── contracts/
│   ├── carousel-ui-contract.md               # Phase 1
│   └── ranking-snapshot-and-cli-contract.md  # Phase 1
└── tasks/
    └── tasks.md                              # Phase 2 (/speckit-tasks; not created by this command)
```

### Source Code (repository root)

```text
app/code/ICC/HomeBestSellers/
├── registration.php
├── composer.json
├── etc/
│   ├── module.xml
│   ├── db_schema.xml                         # icc_home_bestseller
│   ├── db_schema_whitelist.json
│   ├── di.xml                                # console command registration
│   └── crontab.xml                           # daily rebuild job
├── Api/
│   └── BestSellerProviderInterface.php       # eligible product IDs for a store view
├── Model/
│   ├── BestSellerProvider.php                # read-time eligibility, limit 6, name tie-break
│   ├── RankingBuilder.php                    # computes and replaces the snapshot
│   └── ResourceModel/
│       └── RankingSnapshot.php               # ranking query, transactional replace, read
├── Cron/
│   └── RebuildRanking.php
├── Console/Command/
│   └── RebuildCommand.php                    # icc:bestsellers:rebuild
├── Block/
│   └── BestSellers.php                       # cache key, lifetime, identities
├── ViewModel/
│   └── BestSellerCards.php                   # card data for the template
├── i18n/
│   └── en_US.csv
├── view/frontend/
│   ├── layout/cms_index_index.xml            # mount after cms_page
│   ├── templates/bestsellers.phtml
│   ├── requirejs-config.js
│   └── web/
│       ├── js/bestsellers-carousel.js
│       └── css/source/_module.less
└── Test/
    ├── Unit/                                 # provider, builder, view model, cron, command, block
    ├── Integration/                          # ranking query and block rendering
    └── Mftf/                                 # storefront functional test

dev/tests/js/jasmine/tests/app/code/ICC/HomeBestSellers/frontend/js/
└── bestsellers-carousel*.test.js             # Jasmine widget tests (repository runner convention)
```

**Structure Decision**: One new self-contained Magento module, consistent with the existing `app/code/ICC/QuickConsultCredit`. No theme override is needed because the active theme is `Magento/luma` and no custom theme exists under `app/design/frontend`. JavaScript tests follow the repository's Jasmine runner convention under `dev/tests/js/jasmine/tests/app/code/`.

## Phase Outputs

| Phase | Artifact | Status |
|---|---|---|
| 0 | [research.md](./research.md) | Complete, all unknowns resolved |
| 1 | [data-model.md](./data-model.md) | Complete |
| 1 | [carousel-ui-contract.md](../contracts/carousel-ui-contract.md), [ranking-snapshot-and-cli-contract.md](../contracts/ranking-snapshot-and-cli-contract.md) | Complete |
| 1 | [quickstart.md](./quickstart.md) | Complete |
| 2 | `tasks/tasks.md` | Not created here; run `/speckit-tasks` |

## Requirement Coverage Map

| Requirement group | Planned realization |
|---|---|
| BSC-001 to BSC-004b | `RankingBuilder` and `RankingSnapshot` (formula, top-up, parent rows); `BestSellerProvider` (eligibility, limit, tie-break) |
| BSC-005 to BSC-008 | `cms_index_index.xml` mount; `bestsellers.phtml`; `BestSellerCards` view model |
| BSC-009 to BSC-012 | `bestsellers-carousel.js` visible-count and wrap logic; `_module.less` |
| BSC-013 to BSC-016 | Widget timer, pause, restart, reduced-motion handling |
| BSC-017 to BSC-020 | Breakpoint option, hidden controls when not needed, empty-snapshot handling, server-rendered fallback |
| BSC-NFR-001 to BSC-NFR-005 | Snapshot, block cache lifetime and tags, daily cron, lazy images, fixed image boxes |
| BSC-NFR-006 to BSC-NFR-012 | Accessible markup contract, translation of fixed strings, store view localized names and prices |
| BSC-NFR-013 to BSC-NFR-016 | Luma variables, isolated module, output escaping |

## Complexity Tracking

No constitution violations to justify.
