# Deploy NEXORA Workforce

The application requires PHP 8.3 or newer, Composer 2 and MySQL 8.4 with InnoDB. The host must let PHP write to `storage/` and temporary storage. Keep the project files and `.env` outside the document root. Configure the web server to serve only `public/`. Install the PHP extensions listed in the [README](../README.md).

## MySQL and configuration

Create a dedicated database, a migration account and a runtime account. Run these statements as a MySQL deployment administrator after replacing the sample account names, host and password values.

```sql
CREATE DATABASE nexora_workforce CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
CREATE USER 'nexora_migrate'@'localhost' IDENTIFIED BY 'REPLACE_WITH_MIGRATION_PASSWORD';
CREATE USER 'nexora_app'@'localhost' IDENTIFIED BY 'REPLACE_WITH_RUNTIME_PASSWORD';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES
  ON nexora_workforce.* TO 'nexora_migrate'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE
  ON nexora_workforce.* TO 'nexora_app'@'localhost';
```

Set the runtime connection values in `.env`. Inject credentials for the migration account into the CLI environment when running migrations. Process environment variables take precedence over `.env`. Use an absolute HTTPS `APP_URL` in production so the application issues secure session cookies. Keep the database port private and set the application log and upload directory permissions for the PHP runtime user.

Generate a setup token with `php -r "echo bin2hex(random_bytes(24)), PHP_EOL;"`. Set `APP_SETUP_TOKEN` to that value and `APP_ALLOW_REGISTRATION=false`. After the first setup completes, remove the token from the environment. Enable `APP_ALLOW_REGISTRATION=true` only for an installation intended to allow new organizations to register from the web. A trusted operator can connect an existing user to an organization by running `php scripts/membership.php ORGANIZATION_ID ACCOUNT_EMAIL ROLE [EMPLOYEE_ID]`.

## XAMPP on Windows

Check `php -v` from PowerShell and inspect the Apache PHP version separately. Some XAMPP bundles include an older PHP release or MariaDB. For this build, use a PHP 8.3+ CLI or Apache/FastCGI runtime and a separate MySQL 8.4 service if the bundle lacks the required versions. The application's `DB_PORT` can point to a separate loopback MySQL service. Configure the Apache virtual host below or follow the README commands for the PHP development server.

On this demonstration machine the PHP executable is `C:\php83\php.exe` and the local MySQL port is `3317`. The GD extension can be enabled for a CLI invocation with `-d extension=gd` when the DLL is present. The demo data persists in the dedicated local MySQL data directory under `%LOCALAPPDATA%\NexoraWorkforce\mysql`.

After a Windows restart, start that local MySQL instance if port 3317 is idle, then start PHP from the project directory.

```powershell
$nexoraMysqlHome = Join-Path $env:LOCALAPPDATA 'NexoraWorkforce\mysql\mysql-8.4.13-winx64'
$nexoraMysqlData = Join-Path (Split-Path $nexoraMysqlHome) 'data'
Start-Process -FilePath "$nexoraMysqlHome\bin\mysqld.exe" -ArgumentList @(
    '--no-defaults', "--basedir=`"$nexoraMysqlHome`"", "--datadir=`"$nexoraMysqlData`"",
    '--bind-address=127.0.0.1', '--port=3317', '--mysqlx=OFF', '--skip-log-bin'
) -WindowStyle Hidden
& C:\php83\php.exe -d extension=gd -S 127.0.0.1:8787 -t public public/router.php
```

## Apache deployment

Install dependencies with `composer install --no-dev --optimize-autoloader --no-interaction`, run the migrations, and use a virtual host with a PHP 8.3+ handler. The sample assumes `mod_rewrite` and a TLS certificate have already been configured.

```apache
<VirtualHost *:443>
    ServerName workforce.example.com
    DocumentRoot /srv/nexora-workforce/public

    SSLEngine on
    SSLCertificateFile /etc/letsencrypt/live/workforce.example.com/fullchain.pem
    SSLCertificateKeyFile /etc/letsencrypt/live/workforce.example.com/privkey.pem

    <Directory /srv/nexora-workforce/public>
        Options -Indexes
        AllowOverride FileInfo Options
        Require all granted
    </Directory>

    <Files "router.php">
        Require all denied
    </Files>
</VirtualHost>
```

Use a separate HTTP virtual host to redirect traffic to HTTPS. The bundled `public/.htaccess` routes application requests to the front controller.

## Nginx or VPS deployment

Use a PHP-FPM 8.3+ pool whose service account can read the project and write the private application storage. Adapt the PHP-FPM socket and certificate paths to the server.

```nginx
server {
    listen 80;
    server_name workforce.example.com;
    return 301 https://$host$request_uri;
}

server {
    listen 443 ssl;
    server_name workforce.example.com;
    root /srv/nexora-workforce/public;
    ssl_certificate /etc/letsencrypt/live/workforce.example.com/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/workforce.example.com/privkey.pem;

    index index.php;
    client_max_body_size 10m;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }
    location = /index.php {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $realpath_root/index.php;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }
    location ~ \.php$ { return 404; }
    location ~ /\. { deny all; }
}
```

Set PHP upload and post limits to allow the intended attachments. The application accepts individual images and PDF attachments up to 8 MB, and employee CSV imports up to 2 MB. Use a single deployment with shared private sessions and uploads if several app workers serve the same domain.

## Shared hosting

Point a dedicated domain or subdomain to the project's `public/` directory. Upload the private project outside the web root and deploy `vendor/` from a Composer build if the host has no Composer shell access. Configure the database in the hosting panel and run `scripts/migrate.php` over a trusted hosting terminal. The included Apache rewrite file must be enabled. For shared SaaS hosting, verify tenant isolation against the release on the target infrastructure before onboarding organizations.

## Email recovery

Configure `SMTP_HOST`, `SMTP_PORT`, `SMTP_TLS`, `SMTP_FROM` and any SMTP credentials. Use a trusted HTTPS `APP_RESET_BASE_URL` if it differs from `APP_URL`. Links expire after 30 minutes and use single-use tokens. Test mail delivery on the installation before relying on email recovery.

## Updates and restore

Preserve `.env`, the MySQL database and the whole private `storage/` directory across releases. Before upgrading, make a coordinated database and storage backup while writes are paused. Install the new locked PHP dependencies, apply the new migrations once and verify sign-in, payroll and exports before resuming writes.

An organization administrator can export a checksum-verified JSON backup scoped to their organization, including employee attachments. The JSON is a portable data and audit export. Installation restoration uses a database dump linked to a copy of private files. Only a deployment operator should have access to an installation-wide dump.

Use a privileged backup account and the MySQL command-line tools. Keep the output and the storage copy encrypted and access-controlled. The options file below is an operator-owned file containing the credentials, with restrictive filesystem permissions.

```sh
mysqldump --defaults-extra-file=/secure/nexora-backup.cnf --single-transaction --no-tablespaces --set-gtid-purged=OFF --result-file=/secure/nexora.sql nexora_workforce
mysql --defaults-extra-file=/secure/nexora-restore.cnf nexora_restore < /secure/nexora.sql
```

Restore into an empty database using the storage copy from the same backup. Point a staging instance at the restored database and storage, verify user access and compare records and downloads, then use the hosting deployment procedure to replace the failed instance. Keep the restore credentials and files separate from organization administrator downloads.

[MySQL 8.4 installation manual](https://dev.mysql.com/doc/refman/8.4/en/installing.html) · [MySQL dump documentation](https://dev.mysql.com/doc/refman/8.4/en/mysqldump.html)
