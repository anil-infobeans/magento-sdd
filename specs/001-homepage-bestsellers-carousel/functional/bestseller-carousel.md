# Functional Specification: Best Sellers Carousel

**Feature**: [Home Page Best Sellers Carousel](../spec.md)
**Requirement ID prefix**: BSC
**Type**: Normative (functional)

## Best-Seller Selection

- **BSC-001**: The system MUST rank products by total units sold in invoiced (payment captured) orders, excluding canceled and fully refunded orders, during the most recent 30 days, from highest to lowest, for the current store view.
- **BSC-002**: IF fewer than six eligible products have sales in the 30-day window, THEN the system MUST fill the remaining slots using all-time units sold, in descending order, without duplicating any product.
- **BSC-003**: The system MUST display no more than six products in the carousel.
- **BSC-004**: The system MUST include only products that are enabled, visible in the catalog, assigned to the current store view, and in stock; an ineligible product MUST be skipped and replaced by the next-ranked eligible product.
- **BSC-004a**: WHEN products have equal units sold, the system MUST order them by most recent sale, then alphabetically by name, so that the order is stable between page views.
- **BSC-004b**: A configurable product MUST appear once, using the parent product's name, image, and price, regardless of how many of its variants were sold; units sold for its variants MUST be summed toward the parent.

## Home Page Placement and Product Cards

- **BSC-005**: The system MUST display the "Best Sellers" section only on the home page, within the main body content area, directly below the existing hero/banner content as the first section in the body.
- **BSC-006**: The section MUST have a visible heading "Best Sellers" that is translatable.
- **BSC-007**: Each product card MUST show the product image (or the store's standard placeholder when none exists), the product name, and the current price as shown elsewhere on the storefront.
- **BSC-008**: Selecting a product's image or name MUST open that product's page.

## Layout and Manual Navigation

- **BSC-009**: On desktop-width screens, the carousel MUST show exactly three products at a time when more than three products are available.
- **BSC-010**: The carousel MUST provide a left (previous) button and a right (next) button, both visible and operable with mouse, touch, and keyboard.
- **BSC-011**: Pressing the right button MUST advance the carousel by one product; pressing the left button MUST move it back by one product.
- **BSC-012**: The carousel MUST wrap around: advancing past the last product shows the first, and moving back before the first product shows the last, always keeping three products visible on desktop-width screens.

## Auto Scroll

- **BSC-013**: While the shopper is not interacting with the carousel, it MUST advance automatically by one product every 5 seconds and loop indefinitely.
- **BSC-014**: Auto scroll MUST pause while the pointer is over the carousel or keyboard focus is within it, and MUST resume when the pointer leaves and focus moves out.
- **BSC-015**: WHEN the shopper activates the left or right button, the auto-scroll timer MUST restart so that the next automatic advance occurs a full interval after the shopper's action.
- **BSC-016**: IF the shopper's device or browser indicates a preference for reduced motion, THEN auto scroll MUST be disabled and the carousel MUST remain operable through the buttons.

## Responsive Behavior and Fallbacks

- **BSC-017**: The carousel MUST show two products at a time on tablet-width screens and one product at a time on phone-width screens, with buttons and auto scroll behaving as on desktop.
- **BSC-018**: IF the number of available best sellers is no greater than the number of products visible at the current screen width, THEN the carousel MUST show all of them without left/right buttons and without auto scroll.
- **BSC-019**: IF no eligible best-selling products exist, THEN the system MUST NOT render the section, including its heading and buttons.
- **BSC-020**: IF the scrolling behavior cannot load or run, THEN the products MUST still be displayed and each product link MUST remain usable.

## Acceptance Summary

| Requirement | Verified by (see spec.md scenario) |
|---|---|
| BSC-001 to BSC-004b | User Story 1 scenarios 1; edge cases on unavailable products and fewer than six products |
| BSC-005 to BSC-008 | User Story 1 scenarios 1-3 |
| BSC-009 to BSC-012 | User Story 2 scenarios 1-5 |
| BSC-013 to BSC-016 | User Story 3 scenarios 1-5 |
| BSC-017 to BSC-020 | User Story 4 scenarios 1-3; edge cases on fallbacks |
