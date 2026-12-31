# Installing CommentsPress

CommentsPress ships with its dependencies vendored (`vendor/`), so it runs on
plain shared hosting with **no Composer or shell required**. Pick whichever
install method fits your environment.

## Requirements

- **PHP ≥ 7.4** (tested through 8.5)
- A database: **MySQL/MariaDB**, **PostgreSQL**, or **SQLite**
- The matching PDO extension (`pdo_mysql`, `pdo_pgsql`, or `pdo_sqlite`)
- About 2 MB of disk space, plus the database
- Optional: an SMTP/SendGrid account for mail features

## Option A — Web installer (recommended)

1. Upload/extract the release to your web root.
2. Visit **`/install/`**.
3. Choose your database type and enter its connection details.
4. Enter the email and password for the admin account.
5. Email is optional. Leave it off, or pick the server's own mail, SMTP or SendGrid.
6. Press **Install**, then sign in with the admin account.

The installer applies the schema via the migrator, creates the admin, generates
the secret that signs tokens, and writes `config/db.php` and
`config/connections.php`. The `config` folder has to be writable by the web
server. Once configured, `/install/` refuses to run again.

## Option B — Silent / CLI installer

For automation and shared hosting with a command line:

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
# or visit /install/upgrade.php (returns JSON), or press Finish the upgrade on the admin dashboard
```

Upgrades are idempotent and only advance the schema — they never drop data.
They also delete pages of earlier releases that are gone in this one, such as the
`admin/` folder, which is now `cp-manage/`.
Installs that predate the migrator have their existing schema adopted as the
baseline automatically.

## Redis, Memcached and proxies

Neither server is needed. Without one, the counts for the limits and the comments
that visitors read are kept in APCu when PHP has it, otherwise in files in PHP's
temporary folder.

If your host offers Redis or Memcached, choose it under **Settings**, **Cache**,
and enter its address or socket. PHP needs the `redis` or `memcached` extension.
The settings are only saved when the server answers. If it stops answering later,
the site goes on without it and tries again every 30 seconds.

Behind a proxy such as Cloudflare, enter the proxy's addresses under **Settings**,
**Limits**. Otherwise all visitors have the proxy's address and share one limit.
The visitor's address is then read from `X-Forwarded-For`.

## Softaculous

Releases have a Softaculous package next to the normal zip. A host adds it by
unpacking `commentspress-softaculous-v*.zip` into `/var/softaculous/` and
registering `commentspress` under Softaculous's **Add Custom Scripts**. The logos
to copy into its theme are in the package's `images/` folder. It installs on MySQL
and MariaDB.

Besides install, upgrade, backup and removal the package has:

- **Login as admin** opens the admin page without a password. The link works once,
  for two minutes. With more than one admin, choose the account under Edit Details.
- **Edit Details** changes an admin's name or password.
- **Clone**, **Staging** and **Push to Live** copy the site to another address or
  back. A clone gets its own signing secret, so everyone signs in again there.
- **Import** takes over an install made by hand in the same hosting account.

## Public demo

`php install/cli.php --demo ...` installs a site where settings and accounts
cannot be changed, except the allowed websites. `install/demo-reset.php` puts its data back. Run it from cron,
or on a host without cron install with `--demo=<token>` and post the token to it.
The **Reset the demo** workflow on GitHub does that every night, with the token in
the secret `DEMO_RESET_TOKEN`. The script is not in the release archive, and it
does nothing on a normal install. The demo holds 1000 records at most and has
lower limits than a new install. To use Redis or Memcached for it, return
`cache_driver` (`redis` or `memcached`) and `cache_server` from
`config/demo-settings.php`, which each reset reads.

The **Deploy the demo** workflow on GitHub uploads a build over FTP when a
release is published, or by hand. It needs the secrets `DEMO_FTP_SERVER`,
`DEMO_FTP_USER` and `DEMO_FTP_PASSWORD`, and the variable `DEMO_URL`. To let
visitors sign in with GitHub, add the secrets `DEMO_GITHUB_CLIENT_ID` and
`DEMO_GITHUB_CLIENT_SECRET` and the variable `DEMO_SIGN_IN_REDIRECT`. The upload
puts them in `config/demo-settings.php`, and each reset reads that file.

## Building a release archive

Maintainers can build a distributable archive from a git checkout. It needs
`git` and `composer` on the PATH: only tracked files go in, and `vendor/` is
installed fresh without the development packages, so nothing local or
test-only ends up on a web server.

```bash
php bin/package.php               # writes release/commentspress-vX.Y.Z.zip + .sha256
# tar.gz fallback if php-zip is unavailable:
php -d phar.readonly=0 bin/package.php --format=tar
```

```powershell
php bin\package.php
php -d phar.readonly=0 bin\package.php --format=tar
```

## Notes

- Never commit real `config/db.php` / `config/connections.php` (they are
  git-ignored). The release archive excludes them.
- For production, use HTTPS and a strong `SECRET`, and restrict OAuth redirect
  URIs and the websites that may use it (**Settings**, **Allowed websites**).
- The bundled `.htaccess` stops Apache and LiteSpeed from serving the code,
  configuration and data folders (`config/`, `library/`, `sql/`, `vendor/` and
  the rest), any SQLite file, `VERSION` and the `.md` files. Other web servers
  ignore it: on nginx, deny those in the server block, and keep a SQLite
  database outside the web root.
- The version is shown only to signed-in people with a role on some site.
