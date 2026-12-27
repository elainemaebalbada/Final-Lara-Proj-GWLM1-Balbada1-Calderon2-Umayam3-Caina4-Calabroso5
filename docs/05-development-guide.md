# AQUORA-DVG-005 — Individual Development Guide
Version 1.2 | D155–D176, R09/R11

| Member | Branch | Modules / tables |
|---|---|---|
| Balbada | dev-member1-Balbada | M01/M02/M12; 4 tables; shared auth, layout, dashboard, audit, corrections, settings, integration |
| Calderon | dev-member2-Calderon | M03/M04/M07; 7 tables; concessionaires, connection lifecycle, readings/issues |
| Umayam | dev-member3-Umayam | M08/M09; 11 tables; billing, coverage, payments, allocations, receipts, adjustments/reversals/refunds |
| Caina | dev-member4-Caina | M10/M11; 3 tables; remittance, reconciliation, discrepancies, reports |
| Calabroso | dev-member5-Calabroso | M05/M06; 4 tables; classifications/history, tariffs/tiers |

Each member owns migrations, Eloquent models, controllers, Blade views, server validation, authorization, errors/flash, meaningful JS, seeders, tests, screenshots and at least ten meaningful commits. JS examples: charts/sidebar, consumption preview, payment/change preview, report filters/variance, dynamic tariff tiers respectively. At least ten meaningful module demonstration records; four default classifications retained, use tariff versions/tiers for dataset. Instructor acceptance of module-level count and protected financial CRUD interpretation remains unconfirmed.

Shared contracts: Balbada auth/audit; Calderon consumption/lifecycle; Calabroso tariff resolver/calculator; Umayam billing/payment/balance; Caina reconciliation/reporting. Do not duplicate calculations. Dependency order foundation → tariffs → meters → finance → reconciliation → final dashboards. Parallel development after shared interfaces. Migration order in DBS; leader reviews cross-module FK changes. Seed order users, classifications, tariffs, connections, concessionaires, readings, bills, payments, remittances, corrections/audit. Fictional data only.

Git workflow: fetch, switch own branch, merge origin/main, develop/test, meaningful commits, push own branch, reviewed PR to main, resync. No force push or secrets. Initial direct foundation push already occurred; instructor exception unconfirmed. Shared layout uses Blade/Tailwind/Alpine, proposed teal palette #134E4A #0D9488 #14B8A6 #F0FDFA; exact theme not finalized. Leader owns shared layout, master seeder, README and integration. README includes group/section/system, modules/branches, ERD, setup, seeded demo accounts, screenshots. Final documentation ≥20 pages long bond, TOC, repository link; each member documents own work. Defense plan 5-minute demo plus 5-minute cross-examination; verify instructor requirements before submission.

## Implemented shared development conventions

The shared application uses Laravel Blade, Tailwind CSS, Alpine.js, Chart.js and Inter typography.

Reuse the existing application layout, form controls, buttons, page headings, status badges, flash messages, compact filters and responsive record cards. The authenticated application layout already renders the global flash-message component. Preserve inline field errors and avoid duplicate validation summaries.

The shared sidebar includes responsive navigation, keyboard focus management and mobile scroll locking. Route visibility must always be supported by server-side authorization.

Laravel and its PostgreSQL connection use UTC. Business dates, billing periods, report boundaries and displayed operational timestamps use Asia/Manila. Reuse App\Support\ManilaDay when translating Manila calendar dates into UTC timestamp query boundaries.

The master DatabaseSeeder currently runs EmployeeSeeder and SystemSettingSeeder. Additional module seeders will be registered in the approved dependency order during integration.

Use composer install and npm ci when installing dependencies. Configure the local environment, run php artisan migrate and npm run build as appropriate. Preserve existing development data and never commit environment credentials.

See 13-member1-independent-implementation.md for the implemented Member 1 interfaces, verification results, limitations and handover requirements.
