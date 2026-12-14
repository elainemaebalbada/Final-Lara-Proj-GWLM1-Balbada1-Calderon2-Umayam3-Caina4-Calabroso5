# AQUORA-SRS-001 — System Requirements
Version 1.1 | Approved logical baseline; implementation pending

AQUORA is an internal community water billing and management system for one organization. It centralizes meter-based concessionaire registration, actual consumption, classification-specific progressive tariffs, billing, payments, reconciliation and reporting. Its objectives are accuracy, efficiency, accountability, security and historical continuity.

## Actors and modules
Administrator and Staff are the two primary roles. Staff has exactly one designation: Collector, Treasurer or Meter Reader. Concessionaires do not log in.

| Module | Owner | Required capabilities |
|---|---|---|
| M01 Authentication and User Management | Balbada | Employee accounts, activation, authentication, designation, first-login password change |
| M02 Dashboard | Balbada | Role-specific summaries and Chart.js charts |
| M03 Concessionaires | Calderon | Meter-number PK, CRUD, search, pagination |
| M04 Meter and Connection Lifecycle | Calderon | Replacement, ownership transfer, disconnect, reconnect, closure |
| M05 Classification | Calabroso | Dynamic categories, assignment history |
| M06 Water Tariffs | Calabroso | Progressive tiers, effective versions, validation |
| M07 Meter Readings | Calderon | Actual readings, consumption, exceptions, issues |
| M08 Billing | Umayam | Individual/batch billing, coverage, adjustments, statements |
| M09 Payments and Receipts | Umayam | Partial/full settlement, allocations, receipts, reversals, refunds |
| M10 Reconciliation | Caina | Daily remittance, independent verification, discrepancies, follow-up |
| M11 Reports and Analytics | Caina | Operational/financial reports, filters, print, CSV, aging, efficiency |
| M12 Corrections and Audit | Balbada | Approval, execution tracking, audit, settings |

## Quality and scope
Laravel 12, Breeze Blade, Tailwind, Alpine, Chart.js, Eloquent, PostgreSQL, Vite and GitHub. Server-side authorization, exact arithmetic, atomic writes, restrictive foreign keys, historical snapshots, responsive desktop-first views, validation, flash feedback, search/pagination, print CSS, reproducible setup, tests and privacy minimization are required. Local academic demo on port 8008; database aquora on 5432; PHP currency, m³, Asia/Manila. No public registration, customer portal, gateway, electronic fund transfers, estimated readings, IoT, GIS, physical infrastructure management, native/offline app, full accounting, payroll, taxes, penalties, minimum charges, SMS or AI forecasting. Receipts are academic acknowledgments, not tax invoices.

## Decision coverage
D01–D05 system foundation; D06–D19 identification and actors; D20–D28 permissions; D29–D60 tariffs and readings; D61–D110 financial workflows; D111–D154 rules and scope; D155–D176 responsibilities; D177–D226 logical design; R01–R11 approved revisions. This is a consolidated reference, not a verbatim decision register. See database contract for unresolved implementation details.
