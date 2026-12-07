# NEXORA Workforce

**Manage People. Simplify Business.**

Workforce, attendance, payroll and invoicing by **Deepak S**.

NEXORA Workforce is an installable PHP and MySQL application for organizations that manage employees, payroll and customer billing. It supports a single organization per deployment or several organizations with membership-scoped access.

## Start locally

Use PHP 8.3 or newer, Composer 2 and MySQL 8.4. Enable BCMath, cURL, DOM/XML, Fileinfo, GD, Mbstring, PDO MySQL and ZIP in PHP. The release includes the compiled frontend assets.

```sh
composer install --no-interaction
cp .env.example .env
```

Set the database connection in `.env`. For the PHP development server, use `APP_ENV=local` and `APP_URL=http://127.0.0.1:8787`. In PowerShell, use `Copy-Item .env.example .env` for the copy command.

```sh
php scripts/migrate.php
php -S 127.0.0.1:8787 -t public public/router.php
```

For a clean installation, set a random `APP_SETUP_TOKEN`, open [organization setup](http://127.0.0.1:8787/setup) and enter the token in the wizard. Setup closes after the first organization is created when `APP_ALLOW_REGISTRATION=false`.

For an optional local demonstration, run `php database/seeds/demo.php` and read the generated `storage/demo-login.txt`. The fixture includes 50 fictional employees, eight departments, three shifts, three completed months of attendance, three historical payroll runs, 20 customers and 50 invoices. It also creates accounts for each built-in role. [Open the sign-in page](http://127.0.0.1:8787/login).

## Business workflows

| Area | Workflows |
| --- | --- |
| Workforce | Employee directory, CSV import, documents, departments, designations, effective-dated shift assignments and holidays |
| Attendance | Monthly register, bulk marking, personal clock-in and clock-out, approval, overnight shifts, overtime and correction history |
| Leave | Paid and unpaid categories, annual allocations, overlap detection, approval, rejection and cancellation review |
| Payroll | Monthly, daily and hourly rates, fixed components, calculated previews, reviewed adjustments, approval, payment status and payslips |
| Billing | Customers, quotations, invoice drafts, five document styles, finalization, payment recording, receipts and reversals |
| Reporting | Attendance, payroll and finance filters, analytics, print views, PDF, CSV and styled XLSX workbooks |
| Administration | Five role profiles, organization switching, notifications, audit trail and checksum-verified organization exports |

## Development and verification

```sh
npm ci
npm run build
php tests/run.php
```

The test runner executes domain checks by default. Set `NEXORA_TEST_URL` for the HTTP suite against a disposable MySQL schema ending in `_test` with `APP_ENV=test`. The CI configuration starts a fresh schema and exercises onboarding, tenant-scoped access and the main transactional workflows. [CI workflow](.github/workflows/ci.yml)

The reporting workbook contains **Attendance Register**, **Employee Summary**, **Payroll Summary**, **Overtime Summary** and **Deductions**.

[Deployment instructions](docs/deployment.md) · [Calculation and reporting rules](docs/calculations.md)
