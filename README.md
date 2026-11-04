# AttendX
### Smart Attendance & Academic Management System

AttendX is a web application for managing the academic administration of a college and, in later phases, recording lecture attendance.
This repository holds **Phase 1**: sign-in, roles, college setup, departments, and account management for Heads of Department (HODs) and teachers.
The attendance engine itself is **planned and not built yet**. See [Current Development Status](#current-development-status).

---

## Project Overview

- A **Super Admin** (the college's system owner) sets up the college, creates departments, and creates HOD accounts.
- An **Admin / HOD** manages the teachers of their own department.
- Teachers and students exist as account types in the database. They do not have a web panel yet.
- Every important action is written to an activity log.

## Key Features

**Implemented in this repository**

- **Sign-in and sessions**
  - Email and password login, with the session regenerated on login.
  - Login attempts are rate-limited (5 per minute).
  - Only accounts with the status `active` can sign in. Blacklisted and alumni accounts are refused.
  - Teacher and student accounts are refused with a message, because their panels do not exist yet.
- **Role-based access.** Routes are protected by an `EnsureRole` middleware. Two roles have web panels: `super_admin` and `admin` (HOD).
- **First-time college setup.** The Super Admin must save the college name and address before the dashboard opens.
- **Departments (Super Admin).** Add and edit departments, including the length of the course in years.
- **HOD accounts (Super Admin).**
  - Add one at a time, or upload a CSV / Excel file in bulk.
  - Reset a password (a new temporary password is emailed), or delete an account.
  - Departments named in an upload are created automatically if they do not exist.
- **Teacher accounts (HOD, own department only).**
  - Add one at a time, or upload a CSV / Excel file in bulk.
  - Optionally assign the teacher as Class Teacher for the current academic session.
  - Reset a password, or delete an account.
- **Email templates (Super Admin).** Create and edit the emails that carry login details, with a rich-text editor and placeholders. Two templates, `admin-credentials` and `teacher-credentials`, are required and cannot be deleted.
- **Activity log.** Records who did what, with the IP address. Super Admins see everything. HODs see only their own department and never Super Admin entries.
- **Interface.** Light and dark theme, a collapsible sidebar, and toast notifications.

**Not implemented yet** (the database has tables for some of these, but no code uses them)

- Student accounts and student import.
- Teacher and student panels.
- Subjects, class groups and batches management screens.
- Lecture scheduling and attendance marking (PIN, QR, NFC or manual).
- Blacklist workflow, academic history, and reports.

## Technology Stack

| Area | Technology |
|---|---|
| Backend framework | Laravel 12 |
| Language / runtime | PHP 8.3 |
| Database | MariaDB (MySQL-compatible) |
| Templates | Blade |
| Front end | Hand-written CSS and JavaScript in `public/assets/` |
| Rich-text editor | Quill 1.3.6, loaded from a CDN, on the email template pages only |
| Spreadsheet import | `rap2hpoutre/fast-excel` |
| Tests | PHPUnit 11 |
| Sessions / cache / queue | Database-backed (the queue is configured but not used by any feature yet) |

Vite and Tailwind CSS are set up in the repository but the current pages do not use them.

## Project Structure

```
AttendX/
├── app/
│   ├── Http/
│   │   ├── Controllers/     Auth, Setup, Department and Admin controllers
│   │   └── Middleware/      EnsureRole (role-based access)
│   ├── Models/              User
│   └── Providers/
├── bootstrap/
├── config/
├── database/
│   ├── factories/
│   ├── migrations/          18 migration files
│   └── seeders/
├── public/
│   └── assets/              css/ and js/ used by the current pages
├── resources/
│   ├── css/, js/            Vite scaffold (not used by the current pages)
│   └── views/               admin/, auth/, dashboard/, layouts/, setup/
├── routes/web.php
├── tests/                   Feature/, Unit/, Concerns/
├── temp.txt                 Original database design notes
├── composer.json / composer.lock
├── package.json / package-lock.json
└── phpunit.xml
```

## Installation and Configuration

### Requirements
- **PHP 8.3** with these extensions: `pdo_mysql`, `mbstring`, `openssl`, `zip`, `fileinfo`, `xml`, `tokenizer`, `ctype`, `intl`, `curl`.
- Composer 2.
- MariaDB or MySQL.
- Node.js is optional. The current pages do not need a front-end build.

### Use PHP 8.3, not XAMPP's PHP 8.0
This project needs **PHP 8.3**. The version of PHP that ships with some XAMPP installations is **8.0**, and it **must not be used** for `composer`, `php artisan`, or tests. Composer's platform check will refuse to run on it. Apache using XAMPP's bundled PHP module cannot serve the project either.

Before you start, check:
```bash
php -v        # must report PHP 8.3.x
```
If it reports 8.0, put PHP 8.3 first in your `PATH`, or call it by its full path. For local work, `php artisan serve` with PHP 8.3 is the simplest way to run the site.

### Setup
```bash
git clone https://github.com/NirajDusane/AttendX.git
cd AttendX
composer install
cp .env.example .env          # on Windows: copy .env.example .env
php artisan key:generate
```

Then edit `.env`:
- `.env.example` defaults to SQLite. Change it to MariaDB / MySQL (`DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`).
- Set the `MAIL_*` values if you want credential emails to send.
- **Never commit `.env`.** It is ignored by Git. Do not paste real values into issues, chats or documentation.

### First run
1. Create the two email templates under **Email Templates** after signing in, named **Admin Credentials** and **Teacher Credentials**. Their generated slugs (`admin-credentials`, `teacher-credentials`) are what the application looks for. Without them, creating HODs and teachers is refused.
2. Available placeholders: `{{first_name}}`, `{{last_name}}`, `{{email}}`, `{{password}}`, `{{college_name}}`.

## Database Setup

> **Warning: never run migrations, seeders or tests against a database that holds real data.**
> Always check `DB_DATABASE` in your `.env` first, and use a **new, empty database** for local setup.

```bash
# 1. Create an empty database in MariaDB / MySQL, for example "attendx_dev"
# 2. Set DB_DATABASE (and the other DB_* values) in .env to that database
php artisan migrate
php artisan db:seed       # optional, see the warning below
```

- The 18 migrations create the application tables and Laravel's framework tables (users, sessions, cache, jobs and others).
- **Tables used by the current features:** `users`, `college_settings`, `academic_sessions`, `departments`, `class_teachers`, `email_templates`, `activity_logs`.
- **Tables created for later phases but not used yet:** `subjects`, `batches`, `batch_student`, `lectures`, `attendances`, `blacklists`, `student_details`, `student_academic_history`.
- `temp.txt` contains the original design notes for all of these tables.
- **The seeder creates a placeholder Super Admin with a well-known password.** Change that password immediately after seeding. Never run the seeder on a server that others can reach. A safer replacement (Artisan commands to create and rotate the Super Admin) is planned.

## Testing

The automated tests are PHPUnit feature tests covering sign-in, role access, college setup, departments, HOD and teacher management, bulk upload, and email templates.

```bash
php vendor/phpunit/phpunit/phpunit --do-not-cache-result
```

- The tests use a **dedicated database named `smart_attendance_test`**. It must already exist. `phpunit.xml` sets its connection details for local development, so adjust them for your own environment.
- **The test run rebuilds that database.** It drops every table in `smart_attendance_test` and recreates the schema from the migrations. Do not keep anything there that you need.
- `tests/TestCase.php` has a guard that refuses to run if the configured database is not `smart_attendance_test`. This protects your development database from being wiped by mistake.
- Do not run two test processes against the same test database at the same time.
- **Current test status:** a full, verified test run is not yet recorded in this repository.

## Security Notes

- **Secrets stay out of Git.** `.env`, SQLite database files, logs, `vendor/`, `node_modules/`, generated caches and key or certificate files are all excluded.
- **Implemented:** passwords are hashed, forms use CSRF tokens, login attempts are rate-limited, and routes are protected by role. HODs can only act on teachers in their own department.
- **For any shared or production use:**
  - Set `APP_ENV=production` and `APP_DEBUG=false`.
  - Serve over HTTPS.
  - Use a dedicated database account with limited privileges, not an administrator account.
  - Change every default or seeded credential.
- **Planned hardening, not yet implemented:**
  - Security updates for the pinned dependencies, before any deployment on a reachable network.
  - Ending a user's sessions when their password is reset or their account is blacklisted or deactivated.
  - Replacing emailed temporary passwords with single-use, expiring set-password links.
  - Protecting historical assignment and attendance records from being removed when a user is deleted.
  - Storing times in UTC and showing them in the college's local time (IST).

## Current Development Status

**Phase 1 (this repository): built.**
Sign-in, roles, college setup, departments, HOD and teacher account management with bulk upload, email templates, and the activity log.

**Planned next**
- Security hardening and cleanup, as listed under Security Notes.
- Academic structure: class groups, subjects, batches. One active Class Teacher per class group, with history kept.
- Student accounts and import.
- Teacher and student panels.
- The attendance engine. The way students mark attendance (PIN, QR, NFC or manual) has not been decided.
- Blacklist workflow, academic history, and reports.

**Known state of this repository**
- The user interface text still shows earlier product names. Renaming it to AttendX is planned.
- The automated test suite exists, but a full verified run is not yet recorded.
- No license has been specified yet.
