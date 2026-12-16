# AttendX
### Smart Attendance & Academic Management System

AttendX is a web application for managing the academic administration of a college and, in later phases, recording lecture attendance.
This repository holds the **foundation**: sign-in, roles, college setup, departments (as courses), academic sessions, class groups with class teachers, and account management for Heads of Department (HODs) and teachers.
The attendance engine itself is **planned and not built yet**. See [Current Development Status](#current-development-status).

---

## Project Overview

- A **Super Admin** (the college's system owner) sets up the college, creates departments and academic sessions, and creates HOD accounts.
- An **Admin / HOD** manages the teachers and class groups of their own department.
- **Teachers** and **students** can sign in. For now they only see simple read-only pages about themselves (their department, Vice HOD roles and class). Students cannot be created yet, so no student account exists until a later phase.
- Every important action is written to an activity log.

## Key Features

**Implemented in this repository**

- **Sign-in and sessions**
  - Email and password login, with the session regenerated on login.
  - Login attempts are rate-limited (5 per minute).
  - Only accounts with the status `active` can sign in. Blacklisted and alumni accounts are refused.
  - Teacher and student accounts are refused with a message, because their panels are not open yet.
- **Role-based access.** Routes are protected by an `EnsureRole` middleware. Four roles can sign in: `super_admin`, `admin` (HOD), `teacher` and `student`.
- **First-time college setup.** The Super Admin must save the college name and address before the dashboard opens.
- **Departments as courses (Super Admin).** Add and edit departments. A department is also the course: it has an optional short code, the length of the course in years, a structure (semesters or years) and an active flag.
- **Academic sessions (Super Admin).** Add and edit sessions with start and end dates. Exactly one session is marked as current.
- **Class groups (Super Admin, and HOD for their own department).**
  - A class group is one class of one course in one session: department + session + semester or year + optional division.
  - The database stops duplicate class groups.
  - Class groups can be deactivated, never deleted.
- **Class teachers.** One active class teacher per class group. Changing the class teacher keeps the full history, which can be viewed on a history page.
- **Teacher and student sign-in.** A teacher lands on a home page (name, department and any Vice HOD roles, with a link to My Class Groups). A student lands on My Class. Both pages are read-only and show only the person's own information. The sidebar shows each role only what it may open. A teacher with a Vice HOD role in effect also sees Class Groups and Manage Teachers when the role's permissions allow them, for that department only. Activity Logs and Vice HODs are for the Super Admin and HOD only.
- **HOD accounts (Super Admin).**
  - Add one at a time, or upload a CSV / Excel file in bulk.
  - Reset a password (the old password stops working at once and a new set-password link is emailed), or delete an account.
  - Departments named in an upload are created automatically if they do not exist.
- **Teacher accounts (HOD, own department only).**
  - Add one at a time, or upload a CSV / Excel file in bulk.
  - Optionally assign the teacher as Class Teacher for the current academic session.
  - Reset a password (a new set-password link is emailed), or delete an account.
- **Set-password links.** A new HOD or teacher gets an emailed link, not a password. The person opens it and chooses their own password. See [Set-password links](#set-password-links).
- **Email templates (Super Admin).** Create and edit the emails that carry the set-password link, with a rich-text editor and placeholders. Two templates, `admin-credentials` and `teacher-credentials`, are required and cannot be deleted.
- **Activity log.** Records who did what, with the IP address. Super Admins see everything. HODs see only their own department and never Super Admin entries.
- **Super Admin commands.** Two Artisan commands create and rotate the Super Admin password safely. See [Create the first Super Admin](#create-the-first-super-admin).
- **Interface.** Light and dark theme, a collapsible sidebar, and toast notifications.

**Not implemented yet** (the database has tables for some of these, but no code uses them)

- Student accounts and student import.
- Student dashboards, attendance pages and the other teacher tools (sign-in works, but the pages are only the simple ones above).
- Subjects and batches management screens.
- Lecture scheduling and attendance marking.
- Blacklist workflow, academic history, and reports.

## Technology Stack

| Area | Technology |
|---|---|
| Backend framework | Laravel 12 |
| Language / runtime | PHP 8.3 |
| Database | MariaDB 10.2.1 or newer, or MySQL 8.0.16 or newer (the class group tables use generated columns and CHECK constraints) |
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
│   ├── Console/
│   │   ├── Commands/        create-super-admin and rotate-super-admin-password
│   │   └── Concerns/        Shared password rules for those commands
│   ├── Http/
│   │   ├── Controllers/     Auth, Setup, Department, AcademicSession, ClassGroup,
│   │   │                    MyClass, ViceHod and Admin controllers
│   │   └── Middleware/      EnsureRole (role-based access), EnsureActive,
│   │                        EnsureDepartmentPermission (Vice HOD permission check)
│   ├── Models/              User, Department, AcademicSession, ClassGroup,
│   │                        ClassTeacherAssignment, DepartmentRoleAssignment,
│   │                        DepartmentRolePermission
│   └── Providers/
├── bootstrap/
├── config/
├── database/
│   ├── factories/
│   ├── migrations/          25 migration files
│   └── seeders/
├── docs/
│   └── database-design-notes.txt   Original database design notes
├── public/
│   └── assets/              css/ and js/ used by the current pages
├── resources/
│   ├── css/, js/            Vite scaffold (not used by the current pages)
│   └── views/               admin/, auth/, dashboard/, layouts/, setup/, student/, teacher/
├── routes/web.php
├── tests/                   Feature/, Unit/, Concerns/
├── composer.json / composer.lock
├── package.json / package-lock.json
└── phpunit.xml
```

## Installation and Configuration

### Requirements
- **PHP 8.3** with these extensions: `pdo_mysql`, `mbstring`, `openssl`, `zip`, `fileinfo`, `xml`, `tokenizer`, `ctype`, `intl`, `curl`.
- Composer 2.
- MariaDB 10.2.1+ or MySQL 8.0.16+.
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
- `APP_NAME` is `AttendX` in `.env.example`. Keep it, so page titles and email sender names show the product name.
- Set the `MAIL_*` values if you want credential emails to send.
- **Never commit `.env`.** It is ignored by Git. Do not paste real values into issues, chats or documentation.

### Set-password links
New HOD and teacher accounts, and password resets, never send a password. They send a link.

- The link works **once** and for **72 hours**. A new link cancels the older unused ones.
- Only a hash of the link is stored in the database (`password_setup_tokens`). A copy of the database cannot open a link.
- Opening a link shows a page where the person chooses a password. The rules are the same as for the Super Admin command: at least 12 characters, at least 5 different characters, no very common words, not containing the email name, and different from the current password. A weak password is refused and the link is **not** used up.
- A link that is wrong, used, cancelled or expired, or that belongs to an account that is not active, always shows the same "This link cannot be used" page. The Super Admin never uses links.
- A reset makes the old password stop working at once and signs the person out everywhere. If the email cannot be sent, nothing is changed.
- **Set `APP_URL` correctly.** The address inside every link is built from `APP_URL` (for example `https://attendance.example.edu`), never from the address the request came in on. A wrong `APP_URL` means broken links in emails.
- Email templates: use `{{set_password_link}}` where the link should appear, and `{{link_valid_hours}}` for the number of hours. If a saved template has no `{{set_password_link}}`, a standard "set your password" block with the link is added at the end. The old `{{password}}` keyword now shows nothing.
- Accounts that already exist keep their current passwords until someone resets them.
- Bulk uploads still send their emails while the upload runs. A mail queue for this comes in a later phase.
### Create the first Super Admin
The seeder does **not** create any user. Use the Artisan command instead:

```bash
php artisan app:create-super-admin
```

- It asks for the email, name and (optionally) mobile number. You can also pass `--email`, `--first-name`, `--last-name` and `--mobile`.
- It asks for the password with **hidden input** and asks you to repeat it.
- **There is no option or argument for the password.** This is on purpose, so the password never lands in shell history, process lists or logs.
- The password must have at least 12 characters and at least 5 different characters. It must not contain common words (`password`, `qwerty`, `123456`, `admin`, `letmein`, `welcome`) or the first part of the email address.
- The command refuses to run with `--no-interaction`, because it cannot ask for a password then.
- The account is created as an active `super_admin`, and one activity log entry is written (no password in it).

To change the password of an existing Super Admin later:

```bash
php artisan app:rotate-super-admin-password --email=name@example.com
```

- It only works for accounts with the `super_admin` role. For any other email it changes nothing.
- It asks you to confirm, then asks for the new password with hidden input. The new password must be different from the current one and follow the same rules.
- Every place that account is signed in is signed out.

### First run
1. Sign in as the Super Admin and save the college name and address (first-time setup).
2. Create the two email templates under **Email Templates**, named **Admin Credentials** and **Teacher Credentials**. Their generated slugs (`admin-credentials`, `teacher-credentials`) are what the application looks for. Without them, creating HODs and teachers is refused.
3. Available placeholders: `{{first_name}}`, `{{last_name}}`, `{{email}}`, `{{password}}`, `{{college_name}}`.

## Database Setup

> **Warning: never run migrations, seeders or tests against a database that holds real data.**
> Always check `DB_DATABASE` in your `.env` first, and use a **new, empty database** for local setup.

```bash
# 1. Create an empty database in MariaDB / MySQL, for example "attendx_dev"
# 2. Set DB_DATABASE (and the other DB_* values) in .env to that database
php artisan migrate
php artisan db:seed       # optional
```

- The 25 migrations create the application tables and Laravel's framework tables (users, sessions, cache, jobs and others).
- **Tables used by the current features:** `users`, `college_settings`, `academic_sessions`, `departments`, `class_groups`, `class_teacher_assignments`, `email_templates`, `activity_logs`.
- **Older table still written by the HOD teacher form:** `class_teachers`. It overlaps with `class_teacher_assignments` and will be reconciled in a later phase.
- **Vice HOD tables:** `department_role_assignments` and `department_role_permissions`.
- **Set-password links:** `password_setup_tokens` (only a hash of each link is stored).
- **Tables created for later phases but not used yet:** `subjects`, `batches`, `batch_student`, `lectures`, `attendances`, `blacklists`, `student_details`, `student_academic_history`.
- `docs/database-design-notes.txt` contains the original design notes for the older tables.
- **The seeder creates no user.** It only creates the empty college settings row and one academic session (`2024-2025`), then prints a reminder to run `php artisan app:create-super-admin`.

## Testing

The automated tests are PHPUnit feature tests covering sign-in, role access, college setup, departments and academic sessions, class groups and class teachers, department access rules including Vice HOD permissions and the Vice HOD screen, HOD and teacher management, bulk upload, email templates, the Super Admin commands, and the product name shown in the interface.

```bash
php vendor/phpunit/phpunit/phpunit --do-not-cache-result
```

- The tests use a **dedicated database named `smart_attendance_test`**. It must already exist. `phpunit.xml` sets its connection details for local development, so adjust them for your own environment.
- **The test run rebuilds that database.** It drops every table in `smart_attendance_test` and recreates the schema from the migrations. Do not keep anything there that you need.
- `tests/TestCase.php` has a guard that refuses to run if the configured database is not `smart_attendance_test`. This protects your development database from being wiped by mistake.
- Do not run two test processes against the same test database at the same time.
- **Current test status:** the last full run passed with **664 tests and 0 failures** (run with `--do-not-cache-result`).

## Security Notes

- **Secrets stay out of Git.** `.env`, SQLite database files, logs, `vendor/`, `node_modules/`, generated caches and key or certificate files are all excluded.
- **Implemented:**
  - Passwords are hashed, forms use CSRF tokens, login attempts are rate-limited, and routes are protected by role.
  - HODs can only act on teachers and class groups in their own department. These department rules live in one class, `app/Support/DepartmentAccess.php`, and are also available as Laravel Gates named `dept.<permission>` (for example `dept.manage_teachers`). A teacher gets department rights only through a Vice HOD role (see below). Students have none.
  - History records are protected. The database refuses to delete a user, department, academic session, subject, batch or lecture that lectures, attendance, student details, batch members, blacklist entries or academic history point to. The delete screens show a message instead of failing. (The older `class_teachers` table is not covered yet.)
  - Sessions end when they should. Resetting a HOD or teacher password, or deleting an account, signs that person out everywhere. A signed-in user whose account becomes blacklisted or inactive is signed out on their next click. (This works with the database session driver this project uses.)
  - No default or seeded password exists. The Super Admin is created with a command that takes the password through hidden input only.
  - No password is ever emailed. New HOD and teacher accounts, and password resets, send a single-use set-password link that expires after 72 hours. See [Set-password links](#set-password-links).
  - Dependencies were updated to fix all known security advisories in the PHP packages. `composer audit` reports none at the time of writing. Run `composer audit` again before every release.
  - Some front-end development tools (`npm audit`, dev dependencies only) still report findings. They are not used by the running site.
- **For any shared or production use:**
  - Set `APP_ENV=production` and `APP_DEBUG=false`.
  - Serve over HTTPS.
  - Make the web server's document root the `public/` folder.
  - Use a dedicated database account with limited privileges, not an administrator account.
  - If an old copy of this project was set up with an earlier version of the seeder, its Super Admin may still have a weak default password. Change it with `php artisan app:rotate-super-admin-password`.
  - Vice HOD rights are stored as data, not as a login role. A Vice HOD stays a teacher. The Super Admin, or the HOD of that department, gives a chosen list of the nine department permissions for one department and a period of time (`app/Support/ViceHodRoles.php`). A Vice HOD cannot give or change these rights. Every grant, change and end is logged, and history rows are never deleted. The rights are checked from the database on every request, so ending a role works at once. The HOD and the Super Admin manage these rights on the **Vice HODs** screen (give, change permissions, end now or after a last day; the full history is kept). The class group screens and the teacher management screens open to a teacher who holds the matching permission (`manage_class_groups`, `assign_class_teachers`, `manage_teachers`), in that department only. A Vice HOD cannot reset the password of, or delete, a teacher who holds Vice HOD rights. A teacher with a Vice HOD role signs in like any teacher and sees these screens in the sidebar while the role is in effect. The other six permissions have no screen yet.
- **Planned hardening, not yet implemented:**
  - Storing times in UTC and showing them in the college's local time (IST).

## Current Development Status

**Built**
- Sign-in, roles, college setup, HOD and teacher account management with bulk upload, email templates, and the activity log.
- Departments as courses, and academic sessions.
- Class groups, and class teacher assignments with history.
- Safe creation and rotation of the Super Admin account, and a seeder that creates no user.
- Dependency security updates for the PHP packages.
- Delete protection for history records (restrict rules in the database).
- Sign-out of sessions on password reset, delete and inactive status.
- Emailed set-password links for new HOD and teacher accounts and for password resets (72 hours, single use, stored as a hash).
- Teacher and student sign-in, the teacher home page, and a sidebar that fits each role.
- One central place for department access rules (Gates).
- Vice HOD data and rules: tables, permission checks, and the grant, change and end rules with history.
- The Vice HODs screen for the HOD and Super Admin, and the class group and teacher screens opened to teachers who hold the matching permission.

**Planned next**
Work is done in small steps, and each step is approved before it starts.
- A "forgot password" flow.
- Student accounts, with manual add and Excel import (preview, row errors, sample file).
- Enrolment, subjects, practical batches and timetable.
- PIN-based attendance marking, corrections, and excused absences.
- Attendance percentages (75% default threshold), dashboards, reports, and email alerts for shortages.
- Hardening and deployment, including shared-hosting readiness.

**Known state of this repository**
- No license has been specified yet.
- The sidebar has a "Manage Students" link that does not go anywhere yet.
