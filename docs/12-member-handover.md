# AQUORA Member Development Handover

Document ID: AQUORA-MDH-012
Version: 1.1

## 1. Project Information

Project: AQUORA
System: Community Water Billing and Management System
Subject: IT 110
Section: GWLM1
Academic Year: 2026-2027

Technology:

- Laravel 12
- PHP
- PostgreSQL
- Laravel Breeze
- Blade
- Tailwind CSS
- Alpine.js
- Chart.js
- Eloquent ORM
- PHPUnit
- Git and GitHub

## 2. Shared Foundation

The group leader has implemented:

- Employee authentication.
- Employee database schema.
- Role and designation middleware.
- Active account enforcement.
- Mandatory first-login password changes.
- Employee profile management.
- Password recovery safeguards.
- Responsive application layout.
- Shared navigation.
- Reusable Blade components.
- Role-specific dashboard foundation.
- Employee distribution chart.
- Branded error pages.
- Ten demonstration employee accounts.
- Automated foundation tests.

Administrative employee management, employee profile corrections, activity log management and system settings have subsequently been implemented through Member 1's independent development.

Live operational dashboard statistics and cross-module integrations remain dependent on the other operational modules.

The latest verified foundation regression contains
108 passing tests and 507 assertions.

These original foundation results remain historical evidence. Subsequent Member 1 verification results are recorded in 13-member1-independent-implementation.md.

Complete business module acceptance and integrated testing remain pending.

## 3. Required Development Documents

Read the following documents before implementation:

01-system-requirements.md
02-business-rules.md
03-database-design.md
04-role-permissions.md
05-development-guide.md
06-implementation-testing.md
07-demonstration-accounts.md
08-foundation-acceptance.md
09-physical-database-contract.md
10-migration-coordination.md
11-module-integration-contract.md
12-member-handover.md

Use document 09 for physical database field definitions.

Use document 10 for migration names and dependency order.

Use document 11 for shared application conventions.

Report contradictions to the group leader.
Do not silently change approved requirements.

## 4. Member 1 - Balbada

Branch:

dev-member1-Balbada

Assigned modules:

- M01 Authentication and User Management
- M02 Dashboard
- M12 Corrections and Audit

Owned tables:

1. users
2. activity_logs
3. correction_requests
4. system_settings

Completed independent implementation:

- Administrative employee creation, viewing and updating.
- Employee search, filtering, validated sorting and pagination.
- Account activation and deactivation.
- Administrator-assisted password reset and password change enforcement.
- Last active administrator protection.
- Employee account record preservation.
- Audited administrator employee information updates.
- Staff profile correction submission and tracking.
- Correction approval, rejection and employee correction execution.
- Activity log recording, searching, filtering and read-only viewing.
- System settings management.
- Philippine mobile number validation.
- Role-specific dashboard foundation and employee distribution chart.
- Responsive shared layout, compact filters, status badges and record cards.
- Master database seeder for employees and system settings.
- UTC connection configuration and Manila business date boundaries.
- Focused automated and browser verification.

Required JavaScript feature:

Dashboard charts, responsive sidebar behavior, keyboard focus management and shared interface interactions are implemented within the current independent scope.

Remaining independent verification:

- Final complete automated regression run.
- Integration readiness and interface review.
- Documentation and handover completion.

Reserved for cross-module integration:

- Live operational dashboard statistics.
- Activity log coverage for all operational modules.
- Correction execution involving other members' records.
- Final shared navigation and route registration.
- Registration of additional module seeders in dependency order.
- Complete PostgreSQL integration and concurrency verification.
- Final repository integration and integrated system acceptance.

Current implementation checkpoint:

1163f1c

See 13-member1-independent-implementation.md for implementation details, recorded verification evidence and historical timestamp considerations.

## 5. Member 2 - Calderon

Branch:

dev-member2-Calderon

Assigned modules:

- M03 Concessionaire Management
- M04 Meter and Connection Lifecycle
- M07 Meter Reading

Owned tables:

1. service_connections
2. concessionaires
3. meter_readings
4. meter_replacements
5. ownership_histories
6. connection_status_histories
7. meter_issues

Priority implementation:

1. Service connection migration and model.
2. Concessionaire migration and model.
3. Concessionaire CRUD.
4. Search and pagination.
5. Classification selection.
6. Meter reading migration and model.
7. Meter reading creation and validation.
8. Consumption calculation.
9. Reading status management.
10. Module seeders and tests.

Additional implementation:

- Meter replacement.
- Ownership transfer.
- Disconnection and reconnection.
- Meter issue reporting.
- Abnormal consumption detection.
- Reading correction coordination.
- Historical lifecycle records.

Required JavaScript feature:

Live water consumption preview.

Required verification:

- Unique meter numbers.
- Leading zero preservation.
- Correct classification relationship.
- Correct consumption calculation.
- Duplicate monthly reading prevention.
- Negative and decreasing reading rejection.
- Unauthorized reading modification prevention.
- Protected baseline readings.
- Historical meter record preservation.

Dependency:

Calabroso must provide classification tables before
concessionaire migrations can be executed.

Lifecycle debt verification also depends on
Umayam's bill balance service.

## 6. Member 3 - Umayam

Branch:

dev-member3-Umayam

Assigned modules:

- M08 Billing
- M09 Payments and Receipts

Owned tables:

1. bills
2. bill_rate_details
3. bill_meter_readings
4. bill_periods
5. payments
6. payment_allocations
7. receipts
8. billing_adjustments
9. payment_reversals
10. refunds
11. refund_allocations

Priority implementation:

1. Billing migrations and models.
2. Eligible reading selection.
3. Bill generation preview.
4. Progressive tariff integration.
5. Bill generation and duplicate prevention.
6. Bill search and pagination.
7. Outstanding balance calculation.
8. Full and partial payment recording.
9. Payment allocation.
10. Printable receipts.
11. Module seeders and tests.

Additional implementation:

- Billing adjustments.
- Payment reversals.
- Refund eligibility and processing.
- Historical bill snapshots.
- Ownership-segment billing.
- Catch-up billing.
- Authorized bill cancellation.

Required JavaScript feature:

Payment amount and cash change preview.

Required verification:

- Correct progressive tariff calculation.
- Duplicate bill prevention.
- Partial payment balance updates.
- Full payment settlement.
- Overpayment prevention.
- Receipt generation and printing.
- Concurrent payment protection.
- Unauthorized financial modification prevention.
- Historical financial record protection.

Dependencies:

Calderon provides valid meter readings and
consumption information.

Calabroso provides applicable tariffs and
progressive tariff calculation.

Balbada provides settings, audit and
correction authorization services.

Never implement a conflicting tariff calculator.

## 7. Member 4 - Caina

Branch:

dev-member4-Caina

Assigned modules:

- M10 Collection Reconciliation
- M11 Reports and Analytics

Owned tables:

1. remittances
2. remittance_payments
3. reconciliation_discrepancies

Priority implementation:

1. Remittance migrations and models.
2. Eligible payment selection.
3. Daily collector remittance.
4. Cash and noncash channel totals.
5. Treasurer verification.
6. Reconciliation status management.
7. Financial summary reports.
8. Collection reports.
9. Outstanding balance reports.
10. Date and status filters.
11. Printable report views.
12. Module seeders and tests.

Additional implementation:

- Reconciliation discrepancies.
- Collector explanations.
- Supplementary remittances.
- Aging reports.
- Collection efficiency.
- CSV exports.
- Historical cutoff reporting.
- Adjustment, reversal and refund reports.

Required JavaScript feature:

Report filtering, variance preview or
financial chart visualization.

Required verification:

- Correct expected collection totals.
- Independent payment channel verification.
- Duplicate remittance inclusion prevention.
- Self-reconciliation prevention.
- Correct report totals.
- Date and status filtering.
- Printable complete filtered results.
- Collector-specific report restrictions.
- Discrepancy history preservation.

Dependency:

Umayam provides authoritative payment,
allocation, refund and outstanding balance data.

Do not duplicate financial balance formulas.

## 8. Member 5 - Calabroso

Branch:

dev-member5-Calabroso

Assigned modules:

- M05 Concessionaire Classification
- M06 Water Tariff

Owned tables:

1. concessionaire_classifications
2. water_rates
3. water_rate_tiers
4. classification_histories

Priority implementation:

1. Classification migration and model.
2. Classification CRUD.
3. Classification search and pagination.
4. Water rate migration and model.
5. Water rate tier migration and model.
6. Tariff creation and validation.
7. Dynamic tier management.
8. Tariff activation.
9. Applicable tariff resolver.
10. Progressive tariff calculator.
11. Module seeders and tests.

Additional implementation:

- Historical tariff versions.
- Future tariff scheduling.
- Classification history.
- Effective period validation.
- Historical tariff protection.

Required JavaScript feature:

Dynamic tariff tier rows and calculation preview.

Required verification:

- Four initial demonstration classifications.
- Unique classification codes.
- Contiguous progressive tiers.
- Nonnegative and nondecreasing rates.
- Unlimited final tier.
- Tariff overlap prevention.
- Historical tariff preservation.
- Correct decimal rounding.
- Correct progressive calculation.

Required calculation examples:

Residential 0 m3 = PHP 0.00
Residential 10 m3 = PHP 150.00
Residential 18.525 m3 = PHP 320.50
Residential 25 m3 = PHP 475.00
Residential 34 m3 = PHP 720.00
Commercial 34 m3 = PHP 1150.00
Institutional 34 m3 = PHP 890.00
Industrial 34 m3 = PHP 1610.00

Classification history migration must wait
until Calderon's concessionaires table exists.

## 9. Local Development Setup

Install compatible versions of:

- PHP
- Composer
- Node.js
- npm
- PostgreSQL
- Git
- Visual Studio Code

The leader's verified environment uses:

PHP 8.5.9
Composer 2.10.2
Node.js 24.21.0
npm 11.19.0
PostgreSQL 18.1

Other compatible versions may work but must
satisfy the project's locked dependencies.

Enable required PHP extensions, including:

pgsql
pdo_pgsql
pdo_sqlite
sqlite3
mbstring
intl
bcmath
openssl
fileinfo
dom
xml
xmlwriter

Use composer check-platform-reqs to verify
the installed environment.

Clone the repository after the leader
confirms the foundation has been merged.

git clone https://github.com/elainemaebalbada/Final-Lara-Proj-GWLM1-Balbada1-Calderon2-Umayam3-Caina4-Calabroso5.git Aquora

cd Aquora

git fetch origin

Switch to your assigned branch.

Example for Calderon:

git switch dev-member2-Calderon

If the branch is not available locally:

git switch --track origin/dev-member2-Calderon

Merge the reviewed foundation:

git merge origin/main

Verify your branch:

git branch --show-current

Install dependencies:

composer install

npm ci

For a fresh installation only:

Copy-Item .env.example .env

php artisan key:generate

Create a local PostgreSQL database named aquora.

Configure the local .env file:

APP_NAME=Aquora
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8008

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=aquora
DB_USERNAME=postgres
DB_PASSWORD=your_local_password

SESSION_DRIVER=database
SESSION_ENCRYPT=true

Use your own PostgreSQL credentials.

Do not overwrite an existing configured .env file.

Execute:

php artisan optimize:clear

php artisan migrate

php artisan db:seed

npm run build

php artisan serve --host=127.0.0.1 --port=8008

Open:

http://127.0.0.1:8008/login

For live frontend development, open another terminal:

npm run dev

## 10. Demonstration Accounts

Fresh local installations provide:

Administrator:
admin@aquora.test
AquoraDemo@0001

Collector:
collector@aquora.test
AquoraDemo@0003

Treasurer:
treasurer@aquora.test
AquoraDemo@0006

Meter Reader:
reader@aquora.test
AquoraDemo@0008

First-login password change is mandatory.

Existing changed passwords are preserved by reseeding.

These credentials are for local academic use only.

Never use demonstration credentials in production.

See document 07 for all ten demonstration accounts.

## 11. Development Priority

P1 - Essential operational functionality.

Complete the primary CRUD and end-to-end billing,
payment, reconciliation and reporting workflow first.

P2 - Extended approved workflows.

Implement lifecycle history, corrections, reversals,
refunds, detailed discrepancies and advanced reports.

P3 - Additional approved reporting and analytics.

Priorities determine implementation sequence.
They do not remove approved requirements.

Security and financial integrity remain mandatory.

## 12. Git Development Workflow

Work only on your assigned development branch.

Before starting a new work session:

git branch --show-current

git status

git fetch origin

Merge reviewed main updates when appropriate.

Review local changes before merging.

For each meaningful completed task:

git status

git diff

Stage the relevant files.

git add path/to/changed/file

Create a descriptive commit.

git commit -m "Implement meaningful module feature"

Push your own branch.

Example:

git push origin dev-member2-Calderon

Open a pull request targeting main.

The group leader reviews changes before merging.

Do not push directly to main.

Do not force push shared branches.

Do not commit:

- Actual .env files.
- Private credentials.
- vendor directories.
- node_modules directories.
- Generated frontend build files.
- Application logs.
- Session records.

Each member must create at least ten meaningful
individual commits.

Do not create artificial or empty commits.

## 13. Required Individual Deliverables

Every member must provide:

- Assigned migrations.
- Eloquent models.
- Controllers.
- Server-side validation.
- Authorization rules.
- Blade views.
- Appropriate CRUD operations.
- Meaningful JavaScript functionality.
- Demonstration seeders.
- Automated tests.
- Browser verification.
- Screenshots.
- Individual documentation.
- At least ten meaningful commits.
- Reviewed pull requests.

Financial and historical records use controlled
workflow operations instead of unrestricted deletion.

The instructor's acceptance of protected CRUD
and module-level seeder interpretation remains
subject to confirmation.

## 14. Definition of Done

A module is complete only when:

- Its approved requirements are implemented.
- Its migrations run successfully.
- Its relationships are verified.
- Authorized operations succeed.
- Unauthorized operations are rejected.
- Validation errors are handled correctly.
- Historical records remain protected.
- Its interface follows shared design standards.
- Its demonstration records are available.
- Automated and manual tests pass.
- Cross-module integration is verified.
- Required documentation is complete.
- The leader has reviewed the pull request.

Do not mark unexecuted tests as passed.

## 15. Final Integration Workflow

1. Administrator configures employees.
2. Administrator configures classifications and tariffs.
3. Administrator registers concessionaires.
4. Meter Reader records water consumption.
5. Treasurer generates bills.
6. Collector records partial and full payments.
7. System generates printable receipts.
8. Collector submits daily remittance.
9. Treasurer verifies collection channels.
10. Treasurer generates financial reports.
11. Administrator reviews audit history.
12. Dashboards display verified operational statistics.

All modules must agree on the same underlying records.

## 16. Final Academic Requirements

Prepare the required group documentation,
repository link, ERD, screenshots and test evidence.

Each member must understand their own:

- Migrations.
- Models and relationships.
- Controllers.
- Validation.
- Authorization.
- Business logic.
- JavaScript feature.
- Git contributions.

Prepare for individual demonstration and
cross-examination.

Confirm the assigned submission deadline and
remaining instructor requirements.

## 17. Handover Approval

This document does not authorize immediate
development against missing dependencies.

The leader must first review and merge the
shared foundation and announce its availability.

Members may develop independent components
in parallel using the approved contracts.

Dependent migrations and services must wait
until their required dependencies are available.

The shared foundation is not the completed
AQUORA application.
