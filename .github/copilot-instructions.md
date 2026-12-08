# Repository Instructions

## Project and runtime

This is a server-rendered PHP ticket/project management system built for XAMPP on Windows. It uses MySQL through `mysqli`, Bootstrap 5, jQuery, DataTables, Select2, and vendored Remix Icon assets. PHP pages and AJAX endpoints are the application architecture; there is no framework or frontend build step.

- Put database, migration, and upload work in the application root served by Apache.
- The main database connection is `includes/connections.php`. It expects a local MySQL database named `project`, with `root` and an empty password.
- Database dumps are in `project.sql` and `ticketingSQLDB.sql`; use those as schema references. `migrate_roles.sql` and `migrate_project_visibility.sql` are incremental migrations.
- Run locally from XAMPP, for example `http://localhost/ticketingsystem/index.php`.
- Install or update the only declared PHP dependency with `composer install` or `composer update`. PHPMailer is the current dependency.

## Build, lint, and test commands

There is no application build script and no repository PHPUnit or test suite configured in the root `composer.json`.

Run the PHP syntax checker against the whole application:

```powershell
Get-ChildItem -Recurse -Filter *.php | ForEach-Object { php -l $_.FullName }
```

Check one PHP file:

```powershell
php -l path\to\file.php
```

Composer validation:

```powershell
composer validate
```

There is no project-level lint command or configured single-test command.

## Architecture

- `index.php` is the login and account-recovery entry point.
- `login/` contains login AJAX, signup, verification, and recovery endpoints.
- `admin/` and `user/` are parallel role-aware application areas. Each has dashboard, project, ticket, user, settings, and shared header/sidebar resources.
- `includes/` contains cross-area database, authorization, mail, breadcrumb, upload, dashboard, and sharing helpers.
- `admin/` and `user/` maintain separate pages and AJAX endpoints for many of the same domains. Changes to shared behavior often require updating both implementations.
- `files/` is the persistent upload storage area, with `ticket/`, `project/`, and `task/` subdirectories. Database rows generally store comma-separated file IDs rather than paths.
- SQL entities include `users`, `users_info`, `projects`, `projects_task`, `tickets`, `ticket_comments`, `ticket_category`, `ticket_type`, `files`, and project/task sharing tables.

## Authentication and roles

Always normalize roles through `normalizeUserRole()` in `includes/role_permissions.php`. Canonical roles are `admin`, `director`, `head`, and `clerk`; legacy values `super_admin`, `client`, and `technician` are normalized to the canonical set.

Use `isManagementRole()`, `canManageAccounts()`, `isReadOnlyRole()`, `canAccessTicket()`, and `canAccessProject()` for authorization decisions. Do not add ad hoc role comparisons when an existing helper expresses the same policy.

Session flags are `$_SESSION['logged_in']`, `$_SESSION['user_id']`, and `$_SESSION['role']`. Check them at page and endpoint boundaries before database work. `head` is read-only; directors have project ownership restrictions; admins have broad access.

## Conventions in PHP and AJAX

- Include `includes/connections.php` for database access and call `session_start()` before reading or writing session state.
- Preserve the existing mixed mysqli style: `mysqli_query()` is common in pages, while newer or security-sensitive endpoints use `mysqli_prepare()`/`bind_param()`. Prefer prepared statements for any new or modified SQL that incorporates request or database-derived values.
- AJAX endpoints generally live beside their page in `ajax.php`, `actions.php`, or `download.php`, and return JSON or plain HTTP responses. Keep authentication and CSRF checks before mutation logic.
- CSRF mutations use `$_SESSION['csrf_token']` and hidden `csrf_token` form fields. Generate the token with `random_bytes(32)` and compare submitted values with `hash_equals()`.
- Escape output with `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')` for HTML context. Server JSON responses should use UTF-8 and set an appropriate HTTP status.
- Dates shown in the application are commonly stored as `m/d/Y h:i a` strings; timezone-sensitive code uses `Asia/Manila`.
- Upload code must validate extension, MIME type, size, and upload storage writability. Ticket uploads allow at most 20 files and 25 MB per file; stored ticket names are randomized.
- PHPMailer setup is centralized in `includes/smtp_config.php`. SMTP credentials prefer `TICKETING_SMTP_*` environment variables, with `includes/smtp_credentials.local.php` as the local fallback. Do not add or expose credentials in source changes.
