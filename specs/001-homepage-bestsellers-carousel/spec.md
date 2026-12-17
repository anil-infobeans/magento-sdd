# Feature Specification: Home Page Best Sellers Carousel

**Feature Branch**: `001-homepage-bestsellers-carousel`

**Created**: 2026-12-17

**Status**: Draft

**Input**: User description: "I want to list out 6 best seller products on the home page in the body. We want to show it in a carousel where three can be seen, with left/right buttons and auto scroll, for a maximum of 6 products."

## Overview

The store home page gains a "Best Sellers" section in the main body area. The section presents up to six of the store's top-selling products in a carousel. Three products are visible at a time. Shoppers can move the carousel manually with left and right buttons, and the carousel also advances automatically so that all six products are eventually shown without any interaction.

This master specification defines user scenarios, success criteria, and assumptions. Detailed, testable requirements live in the sub-specifications listed in [Specification Index](#specification-index), organized per Constitution Principle XIII (Specification Organization).

## Clarifications

### Session 2026-12-17

- Q: How should "best seller" be ranked: by units sold over a recent window, or by all-time units sold? → A: Units sold over the last 30 days, topped up from all-time units sold when fewer than 6 products qualify.
- Q: Which orders should count toward a product's units sold? → A: Only invoiced orders (payment captured), excluding canceled and fully refunded orders.
- Q: Where on the home page body should the "Best Sellers" section appear? → A: Directly below the existing hero/banner content, as the first section in the body.
- Q: How soon after a sale, price change, or stock change must the Best Sellers section show the update? → A: Ranking changes within 24 hours; product availability (disabled or out of stock) within 1 hour.

## Specification Index

| Specification | Requirement ID prefix | Type |
|---|---|---|
| [bestseller-carousel.md](./functional/bestseller-carousel.md) | BSC | Normative (functional) |
| [storefront-quality.md](./non-functional/storefront-quality.md) | BSC-NFR | Normative (non-functional) |
| [requirements.md](./checklists/requirements.md) | n/a | Specification quality checklist |

## User Scenarios & Testing *(mandatory)*

### User Story 1 - See the top-selling products on the home page (Priority: P1)

A shopper opens the home page and, in the body area, sees a "Best Sellers" section showing three of the store's top-selling products side by side, each with its image, name, and price. Selecting a product takes the shopper to that product's page.

**Why this priority**: This is the core value of the feature: surfacing popular products to help shoppers discover what to buy. Even without navigation or auto scroll, a static display of the best sellers delivers value.

**Independent Test**: Load the home page for a store with at least six products that have sales history. Confirm that a "Best Sellers" section appears in the body, shows three products, and that selecting any product opens its product page.

**Acceptance Scenarios**:

1. **Given** the store has at least six products with sales history, **When** a shopper opens the home page, **Then** a "Best Sellers" section appears in the page body with exactly three products visible, in best-selling order.
2. **Given** the "Best Sellers" section is displayed, **When** the shopper selects a product's image or name, **Then** the shopper is taken to that product's page.
3. **Given** a product is shown in the section, **When** the shopper views it, **Then** the product's image, name, and current price are visible.

---

### User Story 2 - Browse the carousel with left and right buttons (Priority: P2)

A shopper who wants to see more than the first three products uses the right button to reveal the next product and the left button to go back. The shopper can reach all six products this way.

**Why this priority**: Manual navigation lets shoppers see the full set of six products and keeps them in control. It builds directly on the display in User Story 1.

**Independent Test**: With six best sellers available, repeatedly press the right button and confirm that products 4, 5, and 6 become visible; press the left button and confirm the earlier products return.

**Acceptance Scenarios**:

1. **Given** the carousel shows products 1-3, **When** the shopper presses the right button, **Then** the carousel moves forward by one product and shows products 2-4.
2. **Given** the carousel shows products 2-4, **When** the shopper presses the left button, **Then** the carousel moves back by one product and shows products 1-3.
3. **Given** the carousel shows the last three products (4-6), **When** the shopper presses the right button, **Then** the carousel wraps around to the start and continues to show three products.
4. **Given** the carousel shows the first three products (1-3), **When** the shopper presses the left button, **Then** the carousel wraps around to the end and continues to show three products.
5. **Given** a shopper uses only a keyboard, **When** they tab to the left or right button and activate it, **Then** the carousel moves exactly as if the button were clicked.

---

### User Story 3 - Carousel advances automatically (Priority: P3)

While the shopper is on the home page and not interacting with the carousel, the carousel advances automatically at a steady pace so that all six products are eventually shown. Auto scroll pauses whenever the shopper shows interest in the carousel (hovering over it, focusing into it, or using the buttons) and resumes afterward.

**Why this priority**: Auto scroll increases exposure for all six products without requiring action, but it is an enhancement on top of the visible display and manual navigation.

**Independent Test**: Open the home page, do not interact, and confirm that the visible products change on their own at a regular interval until all six have been shown. Hover over the carousel and confirm it stops advancing; move away and confirm it resumes.

**Acceptance Scenarios**:

1. **Given** the carousel is displayed and the shopper is not interacting with it, **When** the auto-scroll interval elapses, **Then** the carousel advances by one product.
2. **Given** the carousel is auto-scrolling, **When** the shopper hovers over the carousel or moves keyboard focus into it, **Then** auto scroll pauses.
3. **Given** auto scroll is paused because of hover or focus, **When** the shopper moves the pointer away or moves focus out, **Then** auto scroll resumes.
4. **Given** the shopper has pressed the left or right button, **When** the interaction completes, **Then** the auto-scroll timer restarts so the carousel does not advance immediately after the shopper's action.
5. **Given** the shopper's device is set to reduce motion, **When** the home page loads, **Then** the carousel does not auto scroll and remains fully usable through the buttons.

---

### User Story 4 - Use the carousel on smaller screens (Priority: P3)

A shopper on a tablet or phone sees the same section, with fewer products visible at once so that each product remains legible, and can still use the buttons and auto scroll.

**Why this priority**: Many shoppers browse on mobile devices; the feature should not be desktop-only. It is lower priority than the core desktop behavior.

**Independent Test**: View the home page at tablet and phone screen widths and confirm that two products and one product respectively are visible, with buttons still working.

**Acceptance Scenarios**:

1. **Given** the shopper is on a tablet-width screen, **When** the home page loads, **Then** two products are visible at a time.
2. **Given** the shopper is on a phone-width screen, **When** the home page loads, **Then** one product is visible at a time.
3. **Given** the shopper is on a touch device, **When** they use the left and right buttons, **Then** the carousel moves as on desktop.

---

### Edge Cases

- **Fewer than six best sellers exist**: The carousel shows however many are available (no placeholders or blank cards).
- **Three or fewer best sellers exist**: All are shown at once, and the left/right buttons and auto scroll are not offered because there is nothing to scroll.
- **No best sellers exist** (for example, a new store with no sales): The "Best Sellers" section is not displayed at all, and no empty heading or buttons appear.
- **A best-selling product becomes unavailable** (disabled, hidden from the catalog, out of stock, or not assigned to the current store): It is excluded and the next best-selling eligible product takes its place so that up to six are still shown.
- **A product's price or name changes**: The carousel shows the current values on the next page view, with no stale pricing after the home page cache refreshes.
- **Rapid repeated button presses**: The carousel stays consistent and never skips to a blank state; each press moves one product.
- **Very long product names**: Names are shortened visually so that card heights stay uniform and the layout does not break.
- **A product has no image**: The store's standard placeholder image is shown.
- **Multiple store views or languages**: The section heading, product names, and prices appear in the current store view's language and currency.
- **Scripting is unavailable or fails to load**: The shopper still sees the best-selling products (at least the first three) and can reach every product page; only the scrolling behavior is lost.

## Requirements *(mandatory)*

Detailed, testable requirements are in the linked sub-specifications. The summary below lists their scope; the sub-specifications are authoritative.

### Functional Requirements

See [bestseller-carousel.md](./functional/bestseller-carousel.md). In summary:

- **BSC-001 to BSC-004**: Best-seller selection (definition of "best seller", maximum of six, eligibility, tie-breaking, per-store scope).
- **BSC-005 to BSC-008**: Home page placement and product card content (body area, heading, image, name, price, link to product page).
- **BSC-009 to BSC-012**: Carousel layout and manual navigation (three visible, left/right buttons, one-product step, wrap-around).
- **BSC-013 to BSC-016**: Auto scroll (interval, pause on hover/focus/interaction, reduced-motion behavior).
- **BSC-017 to BSC-019**: Responsive behavior and fallbacks for fewer-than-expected product counts.

### Non-Functional Requirements

See [storefront-quality.md](./non-functional/storefront-quality.md). In summary: page performance impact, caching and freshness, accessibility, localization, and compatibility with the existing storefront look and feel.

### Key Entities *(include if feature involves data)*

- **Best Seller Product**: A catalog product ranked among the top sellers for the current store, characterized by its units sold, product name, image, price, and product page destination.
- **Best Sellers Section**: The home page body block containing the heading, the carousel viewport, and the previous/next controls.
- **Carousel State**: The currently visible window of products, whether auto scroll is active or paused, and the position within the list of up to six products.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: On a store with at least six eligible best sellers, 100% of home page views show the "Best Sellers" section with exactly three products visible on a desktop-width screen.
- **SC-002**: A shopper can reach and view all six products using only the left/right buttons in at most five button presses.
- **SC-003**: With no interaction, every one of the six products is shown at least once within 60 seconds of the page loading.
- **SC-004**: The carousel is fully operable using only a keyboard, with 100% of controls reachable and activatable.
- **SC-005**: The home page remains visually stable: no visible layout jump occurs when the section loads, and the section does not noticeably delay the page appearing complete to shoppers (page load time increases by no more than 5% compared with the home page before the feature).
- **SC-006**: Products shown in the carousel always match the current best-selling eligible products: after a sales ranking change, the carousel reflects it within 24 hours, and after a product is disabled or goes out of stock, it disappears from the carousel within 1 hour (see [storefront-quality.md](./non-functional/storefront-quality.md)).
- **SC-007**: At least 90% of test shoppers can find and open a best-selling product's page from the home page on their first attempt without guidance.

## Assumptions

- **"Best seller" definition** (confirmed in Clarifications, Session 2026-12-17): A product's ranking is determined by total units sold in invoiced (payment captured) orders, excluding canceled and fully refunded orders, over a rolling period of the most recent 30 days; products are ranked highest to lowest. When fewer than six products have sales in that period, the remaining slots are filled from the all-time best-selling ranking.
- **Tie-breaking**: Products with equal units sold are ordered by most recently sold, then alphabetically by name, so the order is stable.
- **Eligibility**: Only products that are enabled, visible in the catalog, assigned to the current store, and in stock are shown. Variants of configurable products are represented by their parent product.
- **Scope of ranking**: The ranking is computed per store view; each store view shows its own best sellers.
- **Auto scroll timing**: The carousel advances by one product every 5 seconds by default, with a smooth transition lasting under one second, and loops indefinitely.
- **Step size**: Both manual and automatic movement advance by one product at a time.
- **Responsive breakpoints**: Three products are visible on desktop, two on tablet, and one on phone, using the storefront's existing screen-width conventions.
- **Placement** (confirmed in Clarifications, Session 2026-12-17): The section is placed in the main content area of the home page, directly below the existing hero/banner content, as the first section in the body.
- **Heading text**: The section heading is "Best Sellers" and is translatable.
- **Product card content**: Each card shows the product image, name, and price; adding to cart directly from the carousel is out of scope.
- **Out of scope**: Admin-side manual curation of products, a configuration screen for interval or product count, ranking by criteria other than units sold, "add to cart"/wishlist/compare buttons on the cards, and placement on pages other than the home page.
- **Dependencies**: Requires existing sales order history and the store's product catalog, pricing, and images; relies on the existing home page content area and storefront theme.
