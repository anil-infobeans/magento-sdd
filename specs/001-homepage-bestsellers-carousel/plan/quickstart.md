# Quickstart: Validate the Home Page Best Sellers Carousel

**Feature**: [spec.md](../spec.md) | **Plan**: [plan.md](./plan.md)

Run these scenarios after the feature is implemented to prove it works end to end. This guide describes what to run and what to expect; implementation details are in the tasks. Contracts: [carousel-ui-contract.md](../contracts/carousel-ui-contract.md) and [ranking-snapshot-and-cli-contract.md](../contracts/ranking-snapshot-and-cli-contract.md). Data details: [data-model.md](./data-model.md).

## Prerequisites

- Run from `/var/www/html/Magento248` with the `Magento/luma` theme active (theme_id 3).
- Test data: at least eight catalog products that are enabled, visible, assigned to the store's website, and in stock, with invoiced orders in the last 30 days for at least six of them (distinct unit totals), plus one product with only older invoiced sales and one with only a canceled order.
- Browser with developer tools available for width and reduced-motion emulation.

## Setup

```bash
php bin/magento module:enable ICC_HomeBestSellers
php bin/magento setup:upgrade
php bin/magento icc:bestsellers:rebuild
php bin/magento cache:flush
```

Expected: the module is listed as enabled, the snapshot table exists, and the rebuild prints one summary line per store view with a ranked product count.

## Automated Checks

```bash
vendor/bin/phpunit -c dev/tests/unit/phpunit.xml.dist app/code/ICC/HomeBestSellers/Test/Unit
vendor/bin/phpcs --standard=Magento2 -n app/code/ICC/HomeBestSellers
vendor/bin/phpstan analyse --autoload-file=app/autoload.php app/code/ICC/HomeBestSellers
```

Expected: unit tests pass; no coding-standard errors; no unresolved critical static-analysis errors. The integration test suite and the JavaScript unit tests are run in the CI-equivalent environment (the local integration configuration is not present). Run the SonarQube analysis over the changed files before any commit.

## Validation Scenarios

| # | Scenario | Steps | Expected | Spec reference |
|---|---|---|---|---|
| 1 | Section appears and is ordered | Open the home page at desktop width | "Best Sellers" section directly below the hero/banner; exactly three cards visible; order matches the ranking; image, name, price shown | US1, SC-001 |
| 2 | Card links | Select a card's image, then its name | Product page opens for that product | US1 |
| 3 | Manual navigation | Press right repeatedly, then left | Moves one product per press; reaches all six within five presses; wraps in both directions; always three visible | US2, SC-002 |
| 4 | Keyboard operation | Tab to a button; press Enter and Space | Same movement as clicking; visible focus indicator | US2, SC-004 |
| 5 | Auto scroll | Leave the page untouched for 60 seconds | Advances one product about every 5 seconds; all six products shown at least once | US3, SC-003 |
| 6 | Pause and resume | Hover, then move away; repeat with keyboard focus | Stops while hovered or focused; resumes after | US3 |
| 7 | Timer restart | Press a button just before an automatic advance | No automatic advance for a full interval afterwards | US3 |
| 8 | Reduced motion | Enable reduced motion in the browser, reload | No automatic movement; buttons still work | US3 |
| 9 | Responsive | Resize to tablet and phone widths | Two products, then one product visible; buttons work | US4 |
| 10 | Few products | Make only two products eligible, rebuild, flush cache | Two cards shown; no buttons; no auto scroll | Edge cases, BSC-018 |
| 11 | No products | Empty the snapshot, flush cache | No Best Sellers section, no heading or buttons | BSC-019 |
| 12 | Unavailable product | Disable a top-six product | It disappears within 1 hour (or on cache flush) and the seventh-ranked eligible product takes its place | BSC-004, SC-006 |
| 13 | Ranking rules | Check that the product with only a canceled order and the product with only an old sale are handled per spec | Canceled-only product absent; old-sale product appears only as an all-time top-up | BSC-001, BSC-002 |
| 14 | No JavaScript | Disable JavaScript, reload | Products still shown and links usable | BSC-020 |
| 15 | Performance | Compare home page load time before and after | Increase is no more than 5%; no layout jump as the section loads | SC-005 |
| 16 | Localization | Switch store view language or currency | Heading, names, and prices follow the store view | BSC-NFR-011, BSC-NFR-012 |

## Cleanup

Remove any test products, orders, and invoices created for validation, and flush the cache.
