# Contributing

Bug reports and pull requests are welcome. For a bigger change, open an [issue](https://github.com/commentspress/CommentsPress/issues) first. Pull requests go into `dev`.

## Run it from the source code

You need PHP 7.4 or later and Composer.

```bash
composer install
php -S 127.0.0.1:8000
```

Open <http://localhost:8000/install/>. SQLite needs no database server. To try MySQL instead:

```bash
docker run --name some-mysql -e MYSQL_ROOT_PASSWORD=my-secret-pw -p 3306:3306 -d mysql:8.4
php install/cli.php --driver=mysql --host=127.0.0.1 --dbname=comments --user=root --pass=my-secret-pw \
    --admin-email=you@example.com --admin-pass='Choose&One1'
```

## Tests

**Prerequisites:** `composer install`, and (for DB-dependent tests) `config/connections.php` in place with a running database and schema (e.g. run `php tests/initialize.php` once).

**Run the full test suite (default local setup, no Docker):**

```bash
composer install
php tests/initialize.php   # optional: load schema; uncomment resetDb() in that file to reset DB
php vendor/bin/phpunit
# or on Windows: php vendor\bin\phpunit
```

To run a single test class or filter:

```bash
php vendor/bin/phpunit --filter testPageComments
```

When a test checks several things in a row, put them in one `$this->assertMultiple(...)` from `tests/AssertMultipleTrait.php`. Then one run reports everything that is wrong, not only the first.

Tests cover configuration (including `setConfigValue`), install helpers (connection test, schema/sample data, DB creation), SSO helpers (config and auth URL building with mocks), account model (e.g. `findOrCreateUserByEmail`), and the `/docs` route.

### Running against a specific database with Docker

The app is driver-agnostic (`library/db.php`, `library/migrator.php`), and
`config/connections-ci.php` + `tests/initialize.php` read the driver and
credentials from environment variables, so the same test suite can run against
any supported database without editing code — this is exactly what the
`sqlite` / `mysql` / `mariadb` / `postgres` jobs in `.gitlab-ci.yml` and the
`db` matrix in `.github/workflows/ci.yml` do.

1. Point `config/connections.php` at the env-driven CI config:

   ```bash
   cp ./config/connections-ci.php ./config/connections.php
   ```

2. Start the database you want to test against, then export the matching env
   vars, initialize the schema, and run the suite:

**MySQL**

```bash
docker run -d --name cp-mysql -p 3306:3306 \
  -e MYSQL_ROOT_PASSWORD=mysecretpw -e MYSQL_DATABASE=testcomments mysql:5.7

export APP_ENV=testing DB_DRIVER=mysql DB_SERVER=127.0.0.1 DB_PORT=3306 \
       DB_NAME=testcomments DB_USERNAME=root DB_PASSWORD=mysecretpw
php tests/initialize.php
php vendor/bin/phpunit
```

**MariaDB**

```bash
docker run -d --name cp-mariadb -p 3306:3306 \
  -e MARIADB_ROOT_PASSWORD=mysecretpw -e MARIADB_DATABASE=testcomments mariadb:11

export APP_ENV=testing DB_DRIVER=mariadb DB_SERVER=127.0.0.1 DB_PORT=3306 \
       DB_NAME=testcomments DB_USERNAME=root DB_PASSWORD=mysecretpw
php tests/initialize.php
php vendor/bin/phpunit
```

**PostgreSQL**

```bash
docker run -d --name cp-postgres -p 5432:5432 \
  -e POSTGRES_PASSWORD=mysecretpw -e POSTGRES_DB=testcomments postgres:16

export APP_ENV=testing DB_DRIVER=pgsql DB_SERVER=127.0.0.1 DB_PORT=5432 \
       DB_NAME=testcomments DB_USERNAME=postgres DB_PASSWORD=mysecretpw
php tests/initialize.php
php vendor/bin/phpunit
```

**SQLite** (no Docker needed — included for symmetry with the CI matrix)

```bash
export APP_ENV=testing DB_DRIVER=sqlite DB_SQLITE_PATH="$(pwd)/ci.sqlite"
php tests/initialize.php
php vendor/bin/phpunit
rm -f ci.sqlite
```

Tear down a database container with `docker rm -f cp-mysql` (swap the name for
`cp-mariadb` / `cp-postgres`). Ports collide if you run more than one MySQL-family
container at once — map to a different host port (e.g. `-p 3307:3306`) and set
`DB_PORT` to match if you need two running side by side.

**Note on PostgreSQL identifier case-folding:** unlike MySQL/MariaDB/SQLite,
PostgreSQL folds unquoted identifiers to lowercase, including in result-set
column names. Raw SQL in this codebase that projects a mixed-case column
(e.g. `displayName`, `commentText`, `userId`) aliases it with a double-quoted
alias (`AS "displayName"`) so `PDO::FETCH_ASSOC` returns the expected camelCase
key across all four drivers — keep that pattern when adding new queries that
select mixed-case columns.
