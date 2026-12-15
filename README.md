# AQUORA

## Community Water Billing and Management System

IT 110 - Final Project
Section: GWLM1
Academic Year: 2026-2027

## Project Overview

AQUORA is a web-based Community Water Billing and Management
System designed to manage concessionaire records, water
connections, meter readings, progressive water tariffs,
monthly billing, payments, collection reconciliation,
and financial reports.

The system is intended for internal employee use.
Concessionaires do not have individual login accounts.

## Group Members and Responsibilities

| Member | Surname | Development Branch | Assigned Modules |
|---|---|---|---|
| Member 1 - Leader | Balbada | dev-member1-Balbada | Authentication, employee management, dashboard, corrections, audit logs, system settings and integration |
| Member 2 | Calderon | dev-member2-Calderon | Concessionaires, meter lifecycle, meter readings and meter issues |
| Member 3 | Umayam | dev-member3-Umayam | Billing, payments, receipts, adjustments, reversals and refunds |
| Member 4 | Caina | dev-member4-Caina | Collection remittances, reconciliation, discrepancies and reports |
| Member 5 | Calabroso | dev-member5-Calabroso | Classifications, water tariffs, progressive rate tiers and tariff calculation |

## Employee Roles

| Role | Designation | Primary Responsibility |
|---|---|---|
| Administrator | Not applicable | System administration and operational supervision |
| Staff | Collector | Payment collection and receipts |
| Staff | Treasurer | Billing, reconciliation and financial reporting |
| Staff | Meter Reader | Meter readings and meter issue reporting |

Public employee registration is disabled.

Only authorized administrators may perform eligible
record deletion, subject to historical and financial
record protection rules.

## Technology Stack

- Laravel 12
- PHP 8.2 or higher, subject to Composer dependency requirements
- PostgreSQL
- Laravel Breeze
- Blade Templates
- Tailwind CSS
- Alpine.js
- Chart.js
- Vite
- Eloquent ORM
- PHPUnit
- Git and GitHub

## Prerequisites

Install the following:

- PHP with required Laravel extensions
- Composer
- Node.js 22.12 or higher in a supported release line
- npm
- PostgreSQL
- pgAdmin 4 (recommended)
- Git

Enable the PostgreSQL PHP extensions:

    extension=pgsql
    extension=pdo_pgsql

Verify the installed tools:

    php -v
    composer --version
    node -v
    npm -v
    git --version

## Installation

These instructions are intended for a fresh local installation.

### 1. Clone the repository

    git clone https://github.com/elainemaebalbada/Final-Lara-Proj-GWLM1-Balbada1-Calderon2-Umayam3-Caina4-Calabroso5.git Aquora
    cd Aquora

Group members must follow the branch synchronization
instructions provided by the group leader.

### 2. Install PHP dependencies

    composer install

### 3. Create the environment file

Windows PowerShell:

    Copy-Item .env.example .env

Do not overwrite an existing configured environment file.

### 4. Generate the application key

    php artisan key:generate

Generate the application key only for a fresh installation.
Do not regenerate an existing application's key unnecessarily.

### 5. Configure PostgreSQL

Create a local PostgreSQL database named aquora.

Update the following values in .env:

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

Replace the database credentials with your own local values.

Never commit the actual .env file.

### 6. Apply database migrations

    php artisan optimize:clear
    php artisan migrate

### 7. Seed demonstration accounts

    php artisan db:seed

The employee seeder creates ten fictional demonstration
accounts and preserves existing employee records.

Demonstration seeding is restricted to local and
testing environments.

### 8. Install frontend dependencies

    npm ci

### 9. Build frontend assets

    npm run build

### 10. Start the application

    php artisan serve --host=127.0.0.1 --port=8008

Open:

    http://127.0.0.1:8008/login

For frontend development with live asset updates,
open a second terminal and execute:

    npm run dev

Use the same application hostname consistently.

## Demonstration Accounts

The following accounts are available after fresh seeding:

| Employee Type | Email | Initial Password |
|---|---|---|
| Administrator | admin@aquora.test | AquoraDemo@0001 |
| Collector | collector@aquora.test | AquoraDemo@0003 |
| Treasurer | treasurer@aquora.test | AquoraDemo@0006 |
| Meter Reader | reader@aquora.test | AquoraDemo@0008 |

Each employee must replace the initial password on first login.

Previously changed passwords are preserved by reseeding.

These credentials are exclusively for local academic
demonstration and must never be used in production.

The complete list of ten demonstration accounts is available
in [Demonstration Employee Accounts](docs/07-demonstration-accounts.md).

## Automated Testing

Run the complete test suite:

    php artisan test

Latest verified foundation regression:

- 108 tests passed.
- 507 assertions passed.
- Zero failed tests.
- Execution time: 18.22 seconds.

Automated feature tests use an isolated SQLite in-memory
database. PostgreSQL verification is performed separately.

Do not run destructive migration commands against
databases containing important records.

## PostgreSQL Foundation Verification

- Database: aquora
- Employee records: 10
- Applied migrations: 5
- Pending migrations: 0

## Git Workflow

- The main branch contains reviewed and integrated changes.
- Each member works on their assigned development branch.
- Changes must be submitted through pull requests.
- The group leader reviews changes before integration.
- Each member must maintain at least 10 meaningful commits.
- Shared database and interface changes must be coordinated.
- Do not commit actual environment files or private credentials.
- Do not commit vendor or node_modules directories.
- Do not commit generated frontend build assets.
- Do not commit application logs or session records.

## Development Documentation

| Document | Description |
|---|---|
| [System Requirements](docs/01-system-requirements.md) | System scope and requirements |
| [Business Rules](docs/02-business-rules.md) | Approved operational rules |
| [Database Design](docs/03-database-design.md) | Database structure and relationships |
| [Role Permissions](docs/04-role-permissions.md) | Employee authorization rules |
| [Development Guide](docs/05-development-guide.md) | Shared development standards |
| [Implementation and Testing](docs/06-implementation-testing.md) | Implementation and verification requirements |
| [Demonstration Accounts](docs/07-demonstration-accounts.md) | Local demonstration credentials |
| [Foundation Acceptance](docs/08-foundation-acceptance.md) | Foundation verification and handover |

## Current Development Status

Implemented shared foundation:

- Employee database schema.
- Employee authentication.
- Active account enforcement.
- Role and designation authorization middleware.
- Mandatory first-login password changes.
- Employee profile management.
- Password recovery safeguards.
- Shared responsive application layout.
- Role-specific dashboards.
- Database-driven employee distribution chart.
- Reusable Blade components.
- Branded error pages.
- Demonstration employee seeding.
- Session encryption configuration.
- Automated foundation tests.

Remaining implementation:

- Administrative employee CRUD.
- Concessionaire and meter lifecycle management.
- Classification and water tariff management.
- Meter readings and meter issues.
- Billing and progressive tariff calculations.
- Payments and printable receipts.
- Collection reconciliation.
- Reports and operational dashboard statistics.
- Correction requests and activity logs.
- System settings.
- Complete module integration and acceptance testing.

## ERD and System Screenshots

The final entity relationship diagram and operational
system screenshots will be added after business module
implementation and integration.

## Known Limitations

The shared foundation is not the complete AQUORA system.

Operational dashboard statistics remain unavailable until
the corresponding business modules are integrated.

Actual email delivery has not been verified.

Latest production build and encrypted-session browser
acceptance require final confirmation.

## Academic Project

Developed as a group final project for IT 110,
Section GWLM1, Academic Year 2026-2027.

## Additional Development Contracts

- [Physical Database Contract](docs/09-physical-database-contract.md)
- [Migration Coordination](docs/10-migration-coordination.md)
- [Module Integration Contract](docs/11-module-integration-contract.md)
- [Member Development Handover](docs/12-member-handover.md)

These documents define the shared implementation standards,
database structure, module dependencies and individual
development responsibilities.

## Latest Foundation Build Verification

- Composer platform requirements: passed.
- Required PostgreSQL and BCMath extensions: enabled.
- npm audit: zero reported vulnerabilities.
- Vite production build: passed.
- Production manifest: verified.
- Automated foundation regression: 108 tests, 507 assertions.

The operational business modules remain under development.
