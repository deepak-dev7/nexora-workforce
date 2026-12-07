<div align="center">
  <img src="public/assets/mark.svg" alt="" width="56" height="56">
  <h1>NEXORA Workforce</h1>
  <p><strong>Manage People. Simplify Business.</strong></p>
  <p>Self-hosted workforce management, attendance, payroll and billing for independent businesses and multi-organization deployments.</p>
  <p>
    <a href="https://github.com/deepak-dev7/nexora-workforce/actions/workflows/ci.yml"><img src="https://github.com/deepak-dev7/nexora-workforce/actions/workflows/ci.yml/badge.svg?branch=main" alt="GitHub Actions validation"></a>
    <img src="https://img.shields.io/badge/PHP-8.3%2B-777BB4?logo=php&amp;logoColor=white" alt="PHP 8.3 or newer">
    <img src="https://img.shields.io/badge/MySQL-8.4-005C83?logo=mysql&amp;logoColor=white" alt="MySQL 8.4">
    <img src="https://img.shields.io/badge/Tailwind_CSS-4-0F766E?logo=tailwindcss&amp;logoColor=white" alt="Tailwind CSS 4">
  </p>
  <p>
    <a href="#quick-start">Quick start</a> ·
    <a href="#product-tour">Product tour</a> ·
    <a href="docs/deployment.md">Deployment guide</a> ·
    <a href="https://github.com/deepak-dev7/nexora-workforce/archive/refs/heads/main.zip">Download ZIP</a>
  </p>
</div>

<p align="center">
  <a href="docs/screenshots/dashboard.png"><img src="docs/screenshots/dashboard.png" alt="NEXORA Workforce overview showing team attendance, department distribution, and financial activity for the fictional demo organization" width="1120"></a>
  <br><sub>Workforce overview with fictional demonstration data</sub>
</p>

## What it manages

| Workflow | What you can do |
| --- | --- |
| **Employees and shifts** | Maintain employee records and private documents, import CSV files, and assign shifts with effective dates. |
| **Attendance and leave** | Mark a monthly register, review clock-ins and overnight shifts, correct entries with an audit trail, and approve leave against annual allocations. |
| **Payroll and payslips** | Calculate monthly salaries, daily wages or hourly pay from approved attendance. Review adjustments, approve each run and release PDF payslips. |
| **Customers and billing** | Convert an accepted quotation to an invoice, generate branded PDFs, record and reverse payments, and track outstanding balances and expenses. |
| **Reporting and administration** | Filter and export PDF, CSV and XLSX reports. Manage five built-in roles, organization memberships, audit events and verified organization backups. |

## Product tour

<table>
  <tr>
    <th align="left" width="50%">Monthly attendance register</th>
    <th align="left" width="50%">Invoice and payment tracking</th>
  </tr>
  <tr>
    <td><a href="docs/screenshots/attendance.png"><img src="docs/screenshots/attendance.png" alt="Monthly attendance register with employee rows, shift statuses, filters and bulk marking"></a></td>
    <td><a href="docs/screenshots/invoice.png"><img src="docs/screenshots/invoice.png" alt="Finalized invoice showing line items, payment status, PDF export and payment actions"></a></td>
  </tr>
</table>

The optional demo seeds 50 fictional employees, eight departments, three shifts, three completed months of attendance, three historical payroll runs, 20 customers and 50 invoices. It includes accounts for all five roles.

## Quick start

**Requirements** · PHP 8.3+, Composer 2 and MySQL 8.4 with InnoDB. Enable BCMath, cURL, DOM/XML, Fileinfo, GD, Mbstring, PDO MySQL and ZIP. Compiled frontend assets are included.

1. Clone the repository and install PHP dependencies.

   ```sh
   git clone https://github.com/deepak-dev7/nexora-workforce.git
   cd nexora-workforce
   composer install --no-interaction
   cp .env.example .env
   ```

   In PowerShell, run `Copy-Item .env.example .env` for the last command.

2. Create a MySQL database and set its connection details in `.env`. For local development set `APP_ENV=local` and `APP_URL=http://127.0.0.1:8787`. Apply the migrations.

   ```sh
   php scripts/migrate.php
   ```

3. For the fictional demo, run `php database/seeds/demo.php` and open the credentials generated in `storage/demo-login.txt`. To start with your own organization, set a random `APP_SETUP_TOKEN` and leave `APP_ALLOW_REGISTRATION=false`.

4. Start the development server, then open [sign-in](http://127.0.0.1:8787/login) for the demo or [first-time setup](http://127.0.0.1:8787/setup) for a clean installation.

   ```sh
   php -S 127.0.0.1:8787 -t public public/router.php
   ```

## Architecture

```mermaid
flowchart LR
    UI["Browser · Tailwind CSS, JavaScript, Chart.js"] --> HTTP["PHP routes and controllers"]
    HTTP --> ACCESS["Organization membership and role checks"]
    ACCESS --> SERVICES["Workforce, payroll and billing services"]
    SERVICES --> DATA["PDO repositories · MySQL / InnoDB"]
    SERVICES --> EXPORT["Dompdf and PhpSpreadsheet"]
```

Application queries and exports are scoped to the active organization. Payroll runs capture approved calculations for historical payslips. Billing stores amounts in integer minor units, and finalized invoices preserve their document details. See the [calculation and reporting rules](docs/calculations.md).

## Verification

```sh
npm ci
npm run build
php tests/run.php
```

The test runner covers input validation and exact money calculations. GitHub Actions provisions MySQL for the HTTP suite, including first-time setup, tenant isolation, attendance, leave, payroll, private downloads, invoice payments, and backup verification. To run the HTTP suite locally, set `NEXORA_TEST_URL` and point the app at a disposable MySQL database ending in `_test` with `APP_ENV=test`. [GitHub Actions workflow](.github/workflows/ci.yml)

The deployment guide covers XAMPP, Apache, Nginx, shared hosting, SMTP recovery, and database restore. [Deployment guide](docs/deployment.md)

Developed by **Deepak S**.
