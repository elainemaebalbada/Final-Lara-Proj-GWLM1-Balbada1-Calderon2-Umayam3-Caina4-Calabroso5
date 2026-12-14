# AQUORA Demonstration Employee Accounts

## Purpose

These fictional employee accounts are provided for local development,
academic demonstration, and automated testing.

They must never be used as production employee accounts.

## Database Setup

Database: PostgreSQL
Database name: aquora

Run the following commands after configuring the local environment:

    php artisan migrate
    php artisan db:seed

The employee seeder creates ten demonstration accounts.

## Demonstration Accounts

| Employee Number | Name | Email | Designation | Initial Password |
|---|---|---|---|---|
| AQ-EMP-0001 | Maria Santos | admin@aquora.test | Administrator | AquoraDemo@0001 |
| AQ-EMP-0002 | Daniel Reyes | admin2@aquora.test | Administrator | AquoraDemo@0002 |
| AQ-EMP-0003 | Angela Cruz | collector@aquora.test | Collector | AquoraDemo@0003 |
| AQ-EMP-0004 | Mark Garcia | collector2@aquora.test | Collector | AquoraDemo@0004 |
| AQ-EMP-0005 | Sofia Mendoza | collector3@aquora.test | Collector | AquoraDemo@0005 |
| AQ-EMP-0006 | James Flores | treasurer@aquora.test | Treasurer | AquoraDemo@0006 |
| AQ-EMP-0007 | Patricia Ramos | treasurer2@aquora.test | Treasurer | AquoraDemo@0007 |
| AQ-EMP-0008 | John Villanueva | reader@aquora.test | Meter Reader | AquoraDemo@0008 |
| AQ-EMP-0009 | Carlo Bautista | reader2@aquora.test | Meter Reader | AquoraDemo@0009 |
| AQ-EMP-0010 | Andrea Torres | reader3@aquora.test | Meter Reader | AquoraDemo@0010 |

## Initial Password Policy

Each demonstration employee receives a distinct temporary password.

These predictable credentials are exclusively for local academic
demonstration and automated testing.

Each employee must replace the temporary password on first login.

Previously changed passwords are not reset by reseeding.

The listed passwords apply to newly seeded accounts. Existing accounts
that have completed their mandatory password change must use their
current passwords.

## Seeder Safeguards

- Passwords are stored as hashes.
- Initial demonstration passwords are distinct.
- Employee numbers and email addresses are unique.
- Existing employee accounts are preserved.
- Existing account statuses are preserved.
- Conflicting identities are rejected.
- Database transactions prevent partial employee seeding.
- Demonstration seeding is restricted to local and testing environments.
- Repeated seeding does not create duplicate employee accounts.

## Authentication Security

- Public employee registration is disabled.
- Authentication is restricted to active employee accounts.
- Mandatory first-login password changes are enforced.
- Role and designation middleware are available.
- Login attempts are rate limited.
- Password recovery submissions are rate limited.
- Successful password changes invalidate outstanding reset tokens.
- Password changes rotate remember tokens.
- Password changes invalidate other database sessions.
- Database session payload encryption is enabled.
- HTTP-only session cookies are enabled.
- SameSite session cookie policy is set to lax.

## Verification Results

- Employee seeder automated tests: 12 passed, 186 assertions.
- Authentication hardening tests: 5 passed, 36 assertions.
- PostgreSQL demonstration employees: 10 records.
- Administrators: 2.
- Collectors: 3.
- Treasurers: 2.
- Meter Readers: 3.
- Desktop dashboard verification: 4 of 4 employee types passed.
- Mandatory password-change persistence: 4 tested accounts passed.
- Authenticated mobile verification: 7 of 7 checks passed.
- PostgreSQL reseeding: completed as confirmed by the tester.
- Legacy temporary credentials corrected: 6 accounts.
- Previously changed employee passwords excluded from correction: 4.
- Accounts retaining the original shared temporary password: 0.
- Session encryption runtime configuration: verified.

## Known Limitations

A temporary HTTP 419 session error occurred during Treasurer
authentication. Access was subsequently restored, but the exact
cause has not been established.

The application URL has been standardized to 127.0.0.1:8008.

Operational dashboard statistics remain unavailable until the
corresponding business modules are integrated.

The demonstration email addresses are fictional and are not intended
for actual email delivery.

Automated feature tests use an isolated SQLite in-memory database.
PostgreSQL acceptance checks are performed separately.

Predictable demonstration passwords are not suitable for production.

## Running the Application

    npm ci
    npm run build
    php artisan serve --host=127.0.0.1 --port=8008

Login URL:

    http://127.0.0.1:8008/login
