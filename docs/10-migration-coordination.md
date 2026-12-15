# AQUORA Migration Coordination

Version 1.0

## Database Standards

- PostgreSQL database: aquora.
- Planned business tables: 29.
- Laravel infrastructure tables: 8.
- Expected total tables: 37.
- Existing applied migrations must not be rewritten.
- New schema changes require new migrations.
- Use snake_case database identifiers.
- Use BIGINT primary keys unless otherwise specified.
- Concessionaires use meter_number VARCHAR(50) as primary key.
- Preserve leading zeros in meter numbers.
- Use restrictive foreign keys by default.
- Coordinate cross-module foreign keys with the leader.

## Reserved Migration Sequence

The following timestamp prefixes are reserved for future
business table migrations.

| Prefix | Table | Owner |
|---|---|---|
| 2026_12_15_000001 | activity_logs | Balbada |
| 2026_12_15_000002 | correction_requests | Balbada |
| 2026_12_15_000003 | system_settings | Balbada |
| 2026_12_15_000004 | concessionaire_classifications | Calabroso |
| 2026_12_15_000005 | water_rates | Calabroso |
| 2026_12_15_000006 | water_rate_tiers | Calabroso |
| 2026_12_15_000007 | service_connections | Calderon |
| 2026_12_15_000008 | concessionaires | Calderon |
| 2026_12_15_000009 | meter_readings | Calderon |
| 2026_12_15_000010 | meter_replacements | Calderon |
| 2026_12_15_000011 | ownership_histories | Calderon |
| 2026_12_15_000012 | connection_status_histories | Calderon |
| 2026_12_15_000013 | meter_issues | Calderon |
| 2026_12_15_000014 | classification_histories | Calabroso |
| 2026_12_15_000015 | bills | Umayam |
| 2026_12_15_000016 | bill_rate_details | Umayam |
| 2026_12_15_000017 | bill_meter_readings | Umayam |
| 2026_12_15_000018 | bill_periods | Umayam |
| 2026_12_15_000019 | payments | Umayam |
| 2026_12_15_000020 | payment_allocations | Umayam |
| 2026_12_15_000021 | receipts | Umayam |
| 2026_12_15_000022 | billing_adjustments | Umayam |
| 2026_12_15_000023 | payment_reversals | Umayam |
| 2026_12_15_000024 | refunds | Umayam |
| 2026_12_15_000025 | refund_allocations | Umayam |
| 2026_12_15_000026 | remittances | Caina |
| 2026_12_15_000027 | remittance_payments | Caina |
| 2026_12_15_000028 | reconciliation_discrepancies | Caina |

The users table already exists and has been extended
by the shared foundation migrations.

## Migration Naming

Example:

2026_12_15_000004_create_concessionaire_classifications_table.php

Members must use their reserved prefixes.

Additional migrations require coordination with the leader.

## Integration Order

1. Balbada shared foundation tables.
2. Calabroso classifications, tariffs and rate tiers.
3. Calderon connections, concessionaires and readings.
4. Calabroso classification histories.
5. Umayam billing and payment tables.
6. Caina reconciliation tables.
7. Balbada final dashboard integration.

Members may develop independent code in parallel.

Classification histories must not be migrated before
the concessionaires table exists.

Cross-module migrations must not run until their
referenced tables are available.

## Seeder Coordination

1. Employees.
2. System settings.
3. Classifications.
4. Water rates and rate tiers.
5. Service connections and concessionaires.
6. Meter readings and lifecycle records.
7. Bills and bill details.
8. Payments and receipts.
9. Remittances and reconciliation records.
10. Related correction and audit records.

Seed dependencies must follow actual foreign keys.
Correction requests required by financial seed records
must be created before those dependent records.

Each member owns their module seeders.
The leader coordinates the master DatabaseSeeder.

Use fictional and reproducible demonstration data.

## Migration Safety

- Never run migrate:fresh on an important database.
- Never disable foreign keys to conceal schema errors.
- Never modify another member's migration without coordination.
- Test migrations on a dedicated PostgreSQL test database.
- Verify both forward migrations and safe rollback behavior.
- Use database transactions for dependent financial operations.
- Preserve historical and financial records.
- Review uniqueness and concurrency constraints.

## Approval Gate

This document reserves migration names and dependency order.

It does not authorize members to invent column definitions
or begin incompatible migrations.

The physical database contract must be finalized and
approved before business migrations are implemented.
