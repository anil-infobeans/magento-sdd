# Contract: Ranking Snapshot, Rebuild Command, and Cron

**Feature**: [spec.md](../spec.md) | **Plan**: [plan.md](../plan/plan.md) | **Data model**: [data-model.md](../plan/data-model.md)

The feature exposes no REST or GraphQL endpoints. Its operational interfaces are the rebuild command, the scheduled job, the cache tag, and the persisted snapshot table.

## Console Command

| Item | Value |
|---|---|
| Command | `bin/magento icc:bestsellers:rebuild` |
| Options | `--store=<code or id>` optional; rebuilds only that store view. Without it, all store views are rebuilt. |
| Behavior | Recomputes the ranking snapshot using the formula in [data-model.md](../plan/data-model.md), replaces the snapshot rows per store view transactionally, then cleans the ranking cache tag. |
| Output | One line per store view: store code, number of ranked products, and how many came from the recent window versus the all-time top-up. |
| Exit codes | 0 on success; non-zero if any store view failed (other store views are still attempted). |
| Idempotency | Running twice with unchanged sales data produces an identical snapshot. |
| Data safety | Reads sales data only; writes only to the snapshot table. |

## Scheduled Job

| Item | Value |
|---|---|
| Job group | `default` |
| Frequency | Once daily, at a low-traffic hour |
| Behavior | Same as the command with no options |
| Failure handling | An exception for one store view is logged without sensitive data and does not stop other store views; the previous snapshot for the failed store view stays in place |

## Cache Contract

| Item | Value |
|---|---|
| Ranking cache tag | `icc_home_bestsellers` |
| Cleaned by | Every successful rebuild |
| Block cache tags | Ranking cache tag plus the identities of the displayed products |
| Block cache lifetime | 3600 seconds |
| Block cache key | Store view, currency, customer group, and template |

## Persisted Table

Table `icc_home_bestseller` as defined in [data-model.md](../plan/data-model.md). Safe defaults: when the table is empty, the home page renders no Best Sellers section and no error (BSC-019). Rollback: dropping the module's table removes all feature data; no other Magento table is modified.

## Backward Compatibility

The table, command name, option, and cache tag are the contract. Changing any of them is a breaking change for operations and requires a documented migration.
