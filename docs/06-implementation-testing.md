# AQUORA-ITP-006 — Implementation and Testing Plan
Version 1.2

## Verified baseline
Laravel 12.77.0, Breeze 2.4.3, PHP 8.5.9, Composer 2.10.2, Node 24.21.0, npm 11.19.0, PostgreSQL 18.1, intl/pdo_pgsql/pgsql enabled. Main commit e8b0346 clean and synchronized at verification. Nine initial tables, three migrations ran. 25 default tests/61 assertions passed using SQLite memory; Vite 7.3.8 build passed; four browser checks user-confirmed. No Aquora business modules verified yet.

## Implementation sequence
3.2 save specifications; 3.3 shared enums/conventions and resolve physical contract gates; 3.4 extend users via new migration; 3.5 authorization; 3.6 Breeze restrictions; 3.7 shared layout; 3.8 demo accounts; 3.9 tests; 3.10 reviewed merge; 3.11 distribute member guides. Then individual development, integration, acceptance and documentation. Use own branch and PR. No destructive reset of existing database. PostgreSQL integration tests must use a dedicated test database, not aquora development database.

## Priority baseline (D148)
P1 essential: auth/roles/server authorization, employee and meter CRUD, classification/tariff, readings, billing/duplicate prevention, partial/full payments/receipts, outstanding, basic verification/remittance, dashboards, search/pagination/filter/print, eligible deletion, basic audit, seeds/tests. P2 lifecycle, historical tariffs, issues/abnormal review, corrections/adjustments/reversals/refunds, discrepancies, aging/efficiency, CSV and first-login workflow (security remains mandatory; no unsafe temporary-password release). P3 historical cutoff, advanced discrepancy/event reporting, audit comparisons, extra analytics. No scope removal without approval.

## Acceptance cases for the integrated system
| Area | Expected results |
|---|---|
| Auth | Four operational user types; public registration/self-delete blocked; inactive/unauthorized denied; last admin protected; first-login change |
| DB | Fresh migrations and seeds on isolated PostgreSQL; duplicate meter rejected; leading zeros preserved; FK protection; one current meter; rollback |
| Tariff | Four classes; dynamic valid tiers; reject overlap/gaps; historical tariff preserved; residential 0=0, 10=150, 11=170, 20=350, 30=600, 34=720; commercial 34=1150; institutional 34=890; industrial 34=1610; residential 18.525=320.50 |
| Readings | Correct consumption, reject negative/duplicate/future, flag abnormal, missing not zero, replacement/transfer/status history |
| Billing | 25 m³ residential=475; replacement 10+8=310; transfer 12+8=190+160; two-period 40=700; reject overlapping coverage; historical print; cancellation/adjustments |
| Payments | 200 then 275 on 475 bill gives balances 275 then 0; FIFO multi-bill; receipt; concurrent overpay blocked; rollback; reversal/refund traceability |
| Reconciliation | Same-day cash 475 expected/verified, variance 0; duplicate inclusion/self-review blocked; channel discrepancy and linked correction preserved |
| Reports | Totals match financial records; filters/date bases, aging/efficiency, printable full results, safe CSV |
| Integration | All roles complete end-to-end flow; responsive views; protected history; audit actor; setup on another device; reviewed PRs and contribution evidence |

Primary demo: Admin creates employees, tariffs and meter; Reader submits actual reading; Treasurer generates bill; Collector records partial/full payment, prints receipt and submits remittance; Treasurer verifies and prints report; Admin reviews audit and permissions. Test unit calculations, feature authorization/validation, PostgreSQL constraints/concurrency, browser/print/responsive and regression. Record expected/observed/status/evidence, never mark unexecuted cases PASS.

Submission window previously identified as Dec 18–20, 2026; confirm assigned deadline. Compressed schedule is a target, not guaranteed. Exact traceability to all original 226 decision texts is incomplete; physical design gates in DBS must be resolved before migrations. Instructor acceptance of controlled CRUD and seeder interpretation pending. The original baseline results remain historical evidence. Subsequent Member 1 verification is recorded below and in the independent implementation document.

## Member 1 independent verification checkpoint

Verification date: December 27, 2026, Manila time.

Branch: dev-member1-Balbada

Implementation checkpoint: 1163f1c

- Employee sorting tests: 11 passed, 56 assertions.
- Employee controller regression: 26 passed, 98 assertions.
- Workspace JavaScript tests: 3 passed.
- Production frontend build: passed.
- Employee sorting browser verification: user-confirmed.
- PostgreSQL connection timezone: UTC.
- Laravel and PostgreSQL timestamp comparison: 0.00 hours.
- Existing demonstration records preserved during reseeding and timestamp inspection.

The employee correction submission, approval, execution, duplicate-request prevention and audit recording workflows were verified. Rejection behavior is covered by automated tests. Manual browser rejection verification remains unconfirmed.

The focused test results do not replace the final complete regression run.

Operational dashboards, cross-module correction execution, system-wide audit coverage and complete integrated acceptance remain subject to integration verification.

See 13-member1-independent-implementation.md for the current implementation scope and known limitations.
