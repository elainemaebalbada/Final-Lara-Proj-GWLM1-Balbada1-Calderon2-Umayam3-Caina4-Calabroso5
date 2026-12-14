# AQUORA

## Community Water Billing and Management System

IT 110 — Final Project  
Section: GWLM1  
Academic Year: 2026–2027

## Project Overview

Aquora is a web-based Community Water Billing and Management System designed to manage concessionaire records, water consumption, monthly billing, water rates, payments, and financial reports.

## Group Members

| Member | Surname | Branch |
|---|---|---|
| Member 1 — Leader | Balbada | dev-member1-Balbada |
| Member 2 | Calderon | dev-member2-Calderon |
| Member 3 | Umayam | dev-member3-Umayam |
| Member 4 | Caina | dev-member4-Caina |
| Member 5 | Calabroso | dev-member5-Calabroso |

## Technology Stack

- Laravel 12
- PHP 8.2 or higher
- PostgreSQL
- Laravel Breeze
- Blade Templates
- Tailwind CSS
- Alpine.js
- Vite
- Eloquent ORM
- Git and GitHub

## Prerequisites

Install the following before setting up the project:

- PHP 8.2 or higher
- Composer
- Node.js and npm
- PostgreSQL
- pgAdmin 4 (recommended)
- Git

Ensure that the PHP `pdo_pgsql` extension is enabled.

## Installation

### 1. Clone the repository

```bash
git clone https://github.com/elainemaebalbada/Final-Lara-Proj-GWLM1-Balbada1-Calderon2-Umayam3-Caina4-Calabroso5.git Aquora
cd Aquora
```

### 2. Install PHP dependencies

```bash
composer install
```

### 3. Create the environment file

For Windows PowerShell:

```powershell
Copy-Item .env.example .env
```

### 4. Generate the application key

```bash
php artisan key:generate
```

### 5. Configure PostgreSQL

Create a database named `aquora` using pgAdmin 4.

Update the database configuration in `.env`:

```dotenv
APP_NAME=Aquora
APP_URL=http://localhost:8008

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=aquora
DB_USERNAME=postgres
DB_PASSWORD=your_local_password
```

Use your own PostgreSQL credentials.

### 6. Run database migrations

```bash
php artisan config:clear
php artisan migrate
```

### 7. Install frontend dependencies

```bash
npm ci
```

### 8. Start the application

Terminal 1:

```bash
php artisan serve --port=8008
```

Terminal 2:

```bash
npm run dev
```

Open http://localhost:8008 in your browser.

### 9. Run automated tests

```bash
php artisan test
```

### 10. Build frontend assets

```bash
npm run build
```

## Git Workflow

- The main branch contains the shared and integrated application.
- Each member must work on their assigned development branch.
- Changes must be submitted through pull requests.
- Pull requests must be reviewed by the group leader before merging.
- Each member must maintain at least 10 meaningful commits.
- Do not commit environment files, credentials, vendor dependencies, or node_modules.

## Current Development Status

The initial Laravel foundation includes:

- Laravel framework installation
- Laravel Breeze authentication scaffolding
- PostgreSQL database configuration
- Default database migrations
- Login and registration scaffolding
- Shared Blade layouts
- Frontend asset compilation
- Automated authentication and profile tests

Initial verification: 25 automated tests passed with 61 assertions.

Aquora-specific modules, role-based permissions, database relationships, seeders, dashboard customization, and reporting features will be implemented during subsequent development phases.

## Academic Project

Developed as a group final project for IT 110.
