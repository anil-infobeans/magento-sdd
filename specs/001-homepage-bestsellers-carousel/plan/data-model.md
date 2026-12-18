# Phase 1 Data Model: Home Page Best Sellers Carousel

**Feature**: [spec.md](../spec.md) | **Plan**: [plan.md](./plan.md) | **Research**: [research.md](./research.md)

## Entities

### Ranking Snapshot Entry (persisted)

One row per store view and candidate product. Declared through declarative schema (Principle IX). It is derived data and can always be rebuilt from sales history.

| Field | Type | Rules |
|---|---|---|
| `entity_id` | auto-increment integer, primary key | Surrogate key |
| `store_id` | smallint unsigned, foreign key to `store.store_id`, cascade on delete | The store view the ranking belongs to |
| `product_id` | integer unsigned, no foreign key (see note below) | Parent product for configurable products |
| `rank_position` | smallint unsigned | 1-based position within the store view after ranking; unique with `store_id` |
| `units` | integer unsigned | Net units used for ranking (see formula below); greater than 0 |
| `source` | varchar (`RECENT` or `ALL_TIME`) | `RECENT` if ranked from the 30-day window, `ALL_TIME` if added by the top-up |
| `last_sold_at` | timestamp | Most recent invoice date for the product in the relevant window; used for tie-breaking |
| `built_at` | timestamp | When the snapshot row was written |

**Constraints**

- Unique on (`store_id`, `product_id`): a product appears at most once per store view (BSC-002 "without duplicating any product").
- Unique on (`store_id`, `rank_position`); this unique index also serves the read path (ordered by position within a store view), so no separate index is added.
- At most 30 rows per store view (candidate buffer, see [research.md](./research.md) R2).

**Why `product_id` has no foreign key**: this installation is Adobe Commerce, where `catalog_product_entity` is keyed by `row_id` (staging) and `entity_id` is only an index, so a foreign key on `entity_id` is not possible. The same schema must also work on Magento Open Source, so no product foreign key is declared. Rows for deleted products are harmless: they are filtered out by the read-time eligibility check and removed at the next rebuild.

**Net units formula** (R3):

```text
units(product, store, window) =
    SUM(invoice_item.qty) - SUM(creditmemo_item.qty)
    over order items with no parent item,
    whose invoice was created in the window,
    for orders of that store view not in state 'canceled'
```

- Recent window: invoices created in the last 30 days.
- All-time top-up: same formula with no date bound, for products not already ranked. All-time entries rank after every recent entry and fill the rest of the 30-row candidate buffer. Because eligibility is applied at read time, they reach the carousel only when fewer than six eligible recent candidates exist.
- Products whose net units are 0 or less are excluded.

**Ordering**: `RECENT` entries first (units descending, `last_sold_at` descending), then `ALL_TIME` entries (same ordering). The product name tie-break is applied at read time (R4).

**Lifecycle**: Replaced as a whole per store view during a rebuild, inside a single transaction so readers never see a partial ranking. No state machine; no soft deletes.

### Best Seller Card (transient, not persisted)

Read-time projection of an eligible snapshot entry used to render one slide.

| Field | Source |
|---|---|
| Product ID, position | Snapshot entry |
| Name | Store-view-localized product name |
| Image | Product small image or the store's placeholder |
| Price HTML | Magento price renderer for the current customer context |
| Product URL | Product's storefront URL for the current store view |

**Eligibility filter** (BSC-004): product is enabled, visibility includes catalog, assigned to the store view's website, and in stock. The first six eligible entries in snapshot order are shown (BSC-003).

### Carousel State (browser only, not persisted)

| Field | Meaning |
|---|---|
| `slideCount` | Number of cards rendered (0 to 6) |
| `visibleCount` | 3, 2, or 1 depending on screen width (BSC-009, BSC-017) |
| `index` | Position of the first visible slide |
| `paused` | True while hovered or focused |
| `autoScrollEnabled` | False when reduced motion is requested or `slideCount <= visibleCount` |

**Transitions**

- Next: `index = (index + 1) mod slideCount`. Previous: `index = (index - 1) mod slideCount` (BSC-011, BSC-012).
- Timer tick: same as Next, only when not paused and auto scroll is enabled (BSC-013, BSC-014).
- Button activation: Next/Previous plus timer restart (BSC-015).
- Viewport change: recompute `visibleCount`, keep `index`, re-evaluate `autoScrollEnabled` (BSC-018).

## Relationships

```text
store (1) ---- (0..30) Ranking Snapshot Entry (N) ---- (1) catalog_product_entity
Ranking Snapshot Entry (0..6 eligible, read time) ---> Best Seller Card ---> Carousel State (client)
```

## Validation Rules Mapped to Requirements

| Rule | Requirement |
|---|---|
| Recent 30-day ranking with all-time top-up | BSC-001, BSC-002 |
| At most six cards rendered | BSC-003 |
| Eligibility filter at read time, next candidate replaces an ineligible one | BSC-004 |
| Tie-break by last sold, then name | BSC-004a |
| Parent-row aggregation for configurable products | BSC-004b |
| No rows means section not rendered | BSC-019 |
| Block cache tags use product identities and a custom ranking tag | BSC-NFR-002, BSC-NFR-004 |
