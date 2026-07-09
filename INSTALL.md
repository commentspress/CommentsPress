# Installing CommentsPress

CommentsPress ships with its dependencies vendored (`vendor/`), so it runs on
plain shared hosting with **no Composer or shell required**. Pick whichever
install method fits your environment.

## Requirements

- **PHP ≥ 7.4** (tested through 8.2)
- A database: **MySQL/MariaDB**, **PostgreSQL**, or **SQLite**
- The matching PDO extension (`pdo_mysql`, `pdo_pgsql`, or `pdo_sqlite`)
- ~15 MB disk (including `vendor/`)
- Optional: an SMTP/SendGrid account for mail features

## Option A — Web installer (recommended)

1. Upload/extract the release to your web root.
2. Visit **`/install/`**.
3. Choose your database type, enter connection details, and **Test Connection**.
4. Enable **Initialize schema**, optionally **Load sample data**, then **Save**.

The installer writes `config/db.php` and `config/connections.php`, applies the
schema via the migrator, and redirects into the app. Once configured, `/install/`
refuses to run again.

## Option B — Silent / CLI installer

For automation, shared hosting with CLI, or Softaculous:

```bash
# SQLite (simplest — no server needed)
php install/cli.php --driver=sqlite --sqlite=/absolute/path/commentspress.sqlite \
    --admin-email=you@example.com --admin-pass='ChangeThis!1'

# MySQL / MariaDB
php install/cli.php --driver=mysql --host=127.0.0.1 --port=3306 \
    --dbname=commentspress --user=cp --pass=secret \
    --admin-email=you@example.com --admin-pass='ChangeThis!1'

# PostgreSQL
php install/cli.php --driver=pgsql --host=127.0.0.1 --port=5432 \
    --dbname=commentspress --user=postgres --pass=secret \
    --admin-email=you@example.com --admin-pass='ChangeThis!1'
```

`--secret=` sets the JWT secret (a random one is generated if omitted). Re-run
with `--force` to overwrite an existing config. Run `php install/cli.php --help`
for all options.

## Upgrading

Deploy the new files over the old, then apply any pending migrations:

```bash
php install/upgrade.php        # CLI
# or visit /install/upgrade.php (returns JSON), or click Admin → Upgrade Database
```

Upgrades are idempotent and only advance the schema — they never drop data.
Installs that predate the migrator have their existing schema adopted as the
baseline automatically.

## Building a release archive

Maintainers can build a distributable archive (dev/local files excluded,
`vendor/` included):

```bash
php bin/package.php               # writes release/commentspress-vX.Y.Z.zip + .sha256
# tar.gz fallback if php-zip is unavailable:
php -d phar.readonly=0 bin/package.php --format=tar
```

## Notes

- Never commit real `config/db.php` / `config/connections.php` (they are
  git-ignored). The release archive excludes them.
- For production, use HTTPS and a strong `SECRET`, and restrict OAuth redirect
  URIs and each client's `allowedOrigins`.
