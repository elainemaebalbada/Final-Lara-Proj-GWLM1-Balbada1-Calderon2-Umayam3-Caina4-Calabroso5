# AQUORA Demonstration Employee Accounts

## Purpose

These fictional employee accounts are provided for local development,
academic demonstration, and automated testing.

## Database Setup

Database: PostgreSQL
Database name: aquora

Run the following commands after configuring the local environment:

    php artisan migrate
    php artisan db:seed

The employee seeder creates ten demonstration accounts.

## Demonstration Accounts

| Employee Number | Name | Email | Designation |
|---|---|---|---|
| AQ-EMP-0001 | Maria Santos | admin@aquora.test | Administrator |
| AQ-EMP-0002 | Daniel Reyes | admin2@aquora.test | Administrator |
| AQ-EMP-0003 | Angela Cruz | collector@aquora.test | Collector |
| AQ-EMP-0004 | Mark Garcia | collector2@aquora.test | Collector |
| AQ-EMP-0005 | Sofia Mendoza | collector3@aquora.test | Collector |
| AQ-EMP-0006 | James Flores | treasurer@aquora.test | Treasurer |
| AQ-EMP-0007 | Patricia Ramos | treasurer2@aquora.test | Treasurer |
| AQ-EMP-0008 | John Villanueva | reader@aquora.test | Meter Reader |
| AQ-EMP-0009 | Carlo Bautista | reader2@aquora.test | Meter Reader |
| AQ-EMP-0010 | Andrea Torres | reader3@aquora.test | Meter Reader |

## Initial Demonstration Password

AquoraDemo@2026

This shared temporary password is exclusively for local demonstration
and testing. It must never be used in production.

Each employee must replace the temporary password on first login.
Previously changed passwords are not reset by reseeding.

## Seeder Safeguards

- Passwords are stored as hashes.
- Employee numbers and email addresses are unique.
- Existing employee accounts are preserved.
- Conflicting identities are rejected.
- Database transactions prevent partial employee seeding.
- Demonstration seeding is restricted to local and testing environments.
- Repeated seeding does not create duplicate employee accounts.

## Verification Results

- Employee seeder automated tests: 11 passed, 86 assertions.
- PostgreSQL demonstration employees: 10 records.
- Administrators: 2.
- Collectors: 3.
- Treasurers: 2.
- Meter Readers: 3.
- Desktop dashboard verification: 4 of 4 employee types passed.
- Mandatory password-change persistence: 4 tested accounts passed.
- Authenticated mobile verification: 7 of 7 checks passed.
- PostgreSQL reseeding: completed as confirmed by the tester.

## Known Limitations

A temporary HTTP 419 session error occurred during Treasurer
authentication. Access was subsequently restored, but the exact
cause has not been established.

Operational dashboard statistics remain unavailable until the
corresponding business modules are integrated.

The demonstration email addresses are fictional and are not intended
for actual email delivery.

## Running the Application

    npm ci
    npm run build
    php artisan serve --host=127.0.0.1 --port=8008

Login URL:

    http://127.0.0.1:8008/login

