![Logo](./images/site/logo.png)

# CommentsPress — Comments Administration (PHP)

> A lightweight, open-source PHP application for managing comments. Jamstack-friendly and easy to self-host.

The [website](https://commentspress.github.io/) has the documentation. Try the [demo](http://commentspress.atwebpages.com/), which is reset every night.

![Comments under an article: a guest form, a sign-in button and nested replies](./assets/screenshots/comments.png)

![The admin's list of comments to review, with approve, reject and delete](./assets/screenshots/review.png)

## Table of Contents

- [Quick start](#quick-start)
- [First-time install (install page)](#first-time-install-install-page)
  - [Install page behaviour](#install-page-behaviour)
  - [Manual setup without install page](#manual-setup-without-install-page)
- [Configuration & deployment](#configuration--deployment)
- [Database migrations & versioning](#database-migrations--versioning)
- [Multi-client (multi-tenant)](#multi-client-multi-tenant)
- [Roles & moderation](#roles--moderation)
- [SSO (Facebook & Google login)](#sso-facebook--google-login)
  - [Settings stored in DB](#settings-stored-in-db)
  - [How to get Facebook OAuth credentials](#how-to-get-facebook-oauth-credentials)
  - [How to get Google OAuth credentials](#how-to-get-google-oauth-credentials)
  - [Login page](#login-page)
- [Admin section](#admin-section)
- [REST API v1](#rest-api-v1)
- [Embedding comments](#embedding-comments)
- [API documentation](#api-documentation)
- [Testing](#testing)
- [Documentation](#documentation)
- [Requirements](#requirements)
- [Features](#features)
- [Notes & warnings](#notes--warnings)
- [License](#license)

## Quick start

1. Start a simple PHP server for local testing:

```bash
php -S 127.0.0.1:8000
# then open http://localhost:8000 in your browser
```

2. **First-time setup (recommended):** Open **http://localhost:8000/install/** in your browser. The install page will:
   - Ask for the database and for the email and password of the admin account
   - Create the tables and the admin, and generate the secret used to sign tokens
   - Send you to the sign-in page. Email is optional and can be left off

   Prefer the command line or automating a shared-hosting install? See **[INSTALL.md](INSTALL.md)** for the silent CLI installer (`php install/cli.php …`) and upgrade instructions.

3. **Alternative (command line):** with a database server running:

```bash
# MySQL 8.4 (example)
docker run --name some-mysql -e MYSQL_ROOT_PASSWORD=my-secret-pw -p 3306:3306 -d mysql:8.4

php install/cli.php --driver=mysql --host=127.0.0.1 --dbname=comments --user=root --pass=my-secret-pw \
    --admin-email=you@example.com --admin-pass='Choose&One1'
```

## First-time install (install page)

When `config/db.php` does not exist, the app redirects to **/install/**.

### Install page behaviour

- **Detects “not configured”** when `config/db.php` is missing.
- **Database:** MySQL or MariaDB, PostgreSQL, or a SQLite file. For the server databases it asks for host, port, database name, username and password. If the database does not exist it tries to create it, which needs the `CREATE` privilege.
- **Admin account:** an email and a password. This is the account you sign in with. The password needs 8 characters with an upper-case letter, a lower-case letter, a number and a symbol.
- **Email (optional):** off by default. It can go through the server's own mail, an SMTP server or SendGrid.
- **Add sample data** (MySQL only, unchecked by default) runs `sql/acme-data.sql`. It adds test accounts whose password is public, so keep it to trial installs.
- **Install** connects, creates the tables with the migrations, creates the admin, stores the settings and a random secret in the `configuration` table, and writes `config/db.php` and `config/connections.php` last. If any step fails, nothing is written and the form comes back with the reason.

### Setup without the install page

`php install/cli.php` does the same from the command line, see [INSTALL.md](INSTALL.md).

To keep the credentials in environment variables or `config/env.php`, copy `config/connections.sample.php` to `config/connections.php` after the install. It needs `SECRET`, a random string of at least 32 characters.

## Configuration & deployment

- **Database and mail** are stored in the `configuration` table (key/value) after install. You can edit them under **Admin → Settings**; keys without their own field are in the **All stored settings** list.
- **Admin panel:** an account with `clientLevel` >= 2, or a moderator or admin role on a site, lands on it after signing in. **Settings**, **Sites** and **Roles** need `clientLevel` 3. Sign-in provider credentials are under **Settings → Set up providers** (see below).
- **Mail:** the `app_mail_method` key decides how mail is sent: `disabled`, `mail` (PHP's mail function), `smtp` or `sendgrid`. The `mail_*` keys hold the server, account, From address and SendGrid key. **Save and send a test** under **Admin → Settings** sends a message to the contact form addresses. A site that needs something else can add its own `library/mailFunctions.php` defining `sendEmail($subject, $to, $msg)`; it is git-ignored and used when present.
- **Password resets:** the sign-in page offers a reset link once mail is on and **Address of this site** (`site_url`) is set under **Admin → Settings**. New installs store the address themselves; after an upgrade, save it once.
- **Deploy:** Copy the project to your host; exclude `assets`, `rest`, `mail` if not needed. Ensure `config/db.php` and `config/connections.php` are present and not committed (they are in `.gitignore`).

## Database migrations & versioning

The schema is managed by ordered migration files in `migrations/` (e.g.
`0001_init.php`). Applied migrations are tracked in the `schema_version` table,
and the current app version lives in the `VERSION` file at the project root.

- **Fresh install:** the install page creates the schema and records the version
  automatically — nothing extra to do.
- **Upgrading an existing install:** after deploying new files, either run the
  CLI or press **Finish the upgrade** on the admin dashboard:

```bash
php bin/migrate.php status   # show current / applied / pending migrations
php bin/migrate.php          # apply all pending migrations
```

Running migrations is idempotent (safe to re-run). Installs that predate the
migrator have their existing schema adopted as the baseline (`0001`)
automatically, so upgrading never tries to recreate existing tables.

## Multi-client (multi-tenant)

One install can serve several independent sites ("clients" — e.g. blog1, blog2).
Each client has its own pages/comments, API key, allowed origins, and settings.

- **Manage clients:** **Admin → Sites** (superadmin only) to
  create clients and view their API keys.
- **How a request picks a client:** the API resolves the client from the
  `X-Client-Key` request header, then from an exact `Origin` match, otherwise the
  built-in **default** client (which owns all pre-existing content after upgrade).
- **Per-client settings:** `anonymousComments`, `registeredEmailsSignIn`, `moderateComments`,
  `unlimitedReplies` (and `theme`/`locale`) override the global configuration.
  With `anonymousComments` on, visitors may post by supplying a name + email
  (no account); otherwise commenting requires sign-in. A guest comment shows the
  typed name and is never linked to an account, even when the address belongs to
  one. With `registeredEmailsSignIn` on, a guest who types an account's address
  is asked to sign in instead, which also tells them that the account exists.
  Addresses of authors and above always need sign-in.
- **CORS** for API responses echoes the resolved client's `allowedOrigins`, and
  the embed widgets send a matching `frame-ancestors` CSP so only permitted
  sites can frame them. **Admin → Settings → Allowed websites** limits all
  clients at once: `*` leaves it to each client, a list applies to every one,
  also to a client that allows any website.

Upgrading an existing install is automatic: migration `0003` creates the default
client and assigns all current pages/comments to it, so single-site behavior is
unchanged until you add more clients.

```bash
# embed request scoped to a client
curl https://your-host/api/v1/pages/hello/comments -H "X-Client-Key: <client api key>"
```

## Roles & moderation

**Roles** rank low → high: `user < author < moderator < admin`, plus a global
`superadmin` (account `clientLevel = 3`) who has full access to every client.
Roles other than superadmin are **per client**, so a person can moderate blog1
while being a plain user on blog2. Superadmins assign roles under
**Admin → Roles**. The admin pages show people only the sites they have a role on:
a moderator gets **Comments**, **Flagged** and **Chats**, an admin also **Messages** and
**Pages**. Authorization checks use the hierarchy (e.g. a moderator or
above may reach the moderation endpoints for their client).

**Moderation tools:**

- **Spam auto-hold** — new comments are scored with local heuristics (excess
  links, per-client banned words, shouting). Comments at/over the client's
  `spamThreshold` are held (`approved = 0`). An external checker can be plugged
  in via `spam_register_checker()` (Akismet-compatible), which takes precedence
  over the local score.
- **Flagged queue** — signed-in readers report comments (`spam`/`offensive`) with the link
  under each one; moderators review them under **Admin → Flagged Comments** or `GET /api/v1/moderation/flagged`.
  Approving or rejecting a comment settles its reports.
- **Bulk moderation** — `POST /api/v1/moderation/bulk` with `{ "ids": [...],
  "action": "approve"|"reject" }`.
- **Blocking** — a superadmin can block an account under **Admin → Roles**. It is
  signed out everywhere and cannot sign in until it is unblocked.
- **Notifications** — moderators can be emailed about pending/flagged comments;
  toggle per client with the `notifyModerators` setting (flagged on, pending off
  by default). Delivery is best-effort and never blocks the request.

Per-client moderation settings (`moderateComments`, `unlimitedReplies`,
`anonymousComments`, `registeredEmailsSignIn`, `bannedWords`, `spamThreshold`, `notifyModerators`) live in
the client's `settings` JSON and fall back to the global `configuration` table.

## SSO (Facebook & Google login)

CommentsPress supports OAuth2 / OIDC login through a **provider registry**
(`library/sso_providers.php`) driven by one generic driver. Built-in providers:
**Google, Facebook, GitHub, Microsoft**, and a **generic OIDC** provider (supply
your own authorize/token/userinfo URLs). Adding a provider is configuration, not
code. All settings are stored in the database and edited under **Admin → SSO
Settings**; each provider shows its own credential fields there. Credentials can
be **per client** (a tenant's `settings`) with a fallback to the global config,
and an embedded popup flow (`&mode=popup`) posts the token back to the opener via
`postMessage`.

### Settings stored in DB

- **Facebook:** `sso_facebook_app_id`, `sso_facebook_app_secret`, `sso_facebook_redirect_uri`, `sso_facebook_scopes`
- **Google:** `sso_google_client_id`, `sso_google_client_secret`, `sso_google_redirect_uri`, `sso_google_scopes`

Leave a provider’s credentials empty to hide that button on the login page.

The server has to be able to connect to the provider. Some hosts, mostly free
plans, block outgoing connections, and then nobody can sign in with one. **Check
the connection** on the providers page tells you.

An ID and secret are entered once. After that the page shows only that they are
saved and how the ID ends. To use others, remove them first. The ID itself is no
secret: it is in the address of the provider's sign-in page.

### How to get Facebook OAuth credentials

1. Go to [Facebook for Developers](https://developers.facebook.com/) and create or select an app.
2. Add the **Facebook Login** product and configure **Settings → Basic**: note **App ID** and **App Secret**.
3. In **Facebook Login → Settings**, set **Valid OAuth Redirect URIs** to your callback URL, e.g.  
   `https://yourdomain.com/accounts/?action=oauth_callback`  
   (or `http://localhost:8000/accounts/?action=oauth_callback` for local).
4. In **Admin → SSO Settings**, set:
   - **App ID** / **App Secret**
   - **Redirect URI** to the same URL as above
   - **Scopes** (e.g. `email,public_profile`).

### How to get Google OAuth credentials

1. Go to [Google Cloud Console](https://console.cloud.google.com/) and create or select a project.
2. **APIs & Services → Credentials → Create credentials → OAuth client ID**. Choose **Web application**.
3. Set **Authorized redirect URIs** to your callback URL, e.g.  
   `https://yourdomain.com/accounts/?action=oauth_callback`  
   (or `http://localhost:8000/accounts/?action=oauth_callback` for local).
4. Note the **Client ID** and **Client Secret**.
5. In **Admin → SSO Settings**, set:
   - **Client ID** / **Client Secret**
   - **Redirect URI** to the same URL as above
   - **Scopes** (e.g. `openid email profile`).

### Login page

The login page shows a **Login with …** button for every configured provider. The callback validates the OAuth `state` (CSRF), exchanges the code for a token, fetches user email/name, and either finds an existing user or creates one, then logs them in.

## Admin section

- **/cp-manage/** — the dashboard, for accounts with `clientLevel` >= 2 or a moderator or admin role on a site.
- **Comments**, **Flagged**, **Messages**, **Chats**, **Pages** — comments waiting for review, reported comments, contact messages, chat threads, and the pages comments belong to.
- **Sites**, **Roles**, **Settings** (`clientLevel` 3) — the sites served and their embed code, who moderates what, and mail, sign-in providers and every other key in the `configuration` table.

Account-related actions (login, register, logout, update profile, change or reset password) remain under **/accounts/**.

## Testing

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

## REST API v1

A path-based, versioned JSON API is available under **`/api/v1`** (Apache
rewrite via `api/.htaccess`). Authentication uses JWT **Bearer** tokens. Names
are snake_case in requests and answers, and a comment's text is `body` in both.

| Method & path | Auth | Purpose |
|---|---|---|
| `POST /api/v1/auth/login` | – | Returns `access_token` + `refresh_token` |
| `POST /api/v1/auth/register` | – | Create a user |
| `POST /api/v1/auth/refresh` | – | Exchange a refresh token for new tokens |
| `GET /api/v1/me` | Bearer | Current user |
| `GET /api/v1/pages/{slug}/comments` | optional | Nested comments; `?page=&per_page=&sort=oldest\|newest&max_depth=` |
| `POST /api/v1/pages/{slug}/comments` | Bearer | Create a comment/reply (`body`, optional `parent_id`) |
| `GET`, `POST /api/v1/pages/comments?slug=` | as above | The same two, for page names with a slash in them |
| `PATCH /api/v1/comments/{id}` | Bearer | Edit your comment |
| `DELETE /api/v1/comments/{id}` | Bearer | Soft-delete (author or moderator) |
| `POST /api/v1/comments/{id}/vote` | Bearer | Vote `-1\|0\|1`, returns score |
| `POST /api/v1/comments/{id}/flag` | Bearer | Flag `spam`/`offensive` |
| `GET /api/v1/moderation/queue` | Moderator | Pending comments |
| `POST /api/v1/comments/{id}/approve` \| `/reject` | Moderator | Moderate |

- **List envelope:** `{ "data": [...], "meta": { total, page, per_page, total_pages }, "page_info": {...} }`.
- **Errors:** `{ "error": { "code": "...", "message": "..." } }`.
- **Rate limiting:** a visitor can read 300 times and send 60 requests a minute. Guest comments, new accounts, contact and chat messages have lower limits. An admin can change them under **Settings**, **Limits**. Answers carry `X-RateLimit-Limit`, `X-RateLimit-Remaining` and `X-RateLimit-Reset`. Over the limit the answer is `429` with `Retry-After`.
- **Caching:** the list of comments has an `ETag` for visitors who are not signed in. Send it back in `If-None-Match` to get `304` when nothing changed. Browsers do that themselves.
- Running behind `php -S` (no Apache) requires a small router script to map `/api/*` to `api/index.php`; production uses the bundled `.htaccess`.

## API documentation

Interactive API docs are available at **/docs/** (e.g. `http://localhost:8000/docs/`).

- **OpenAPI spec:** `docs/openapi.php` (OpenAPI 3.x).
- **How to access:** Sign in, then open `/docs/` in your browser. The page loads Swagger UI from a CDN and displays the spec. All endpoints of `/api/v1` are documented there, including paths, methods, request bodies, and JWT Bearer authentication.
- You can also use `/?action=docs` to redirect to `/docs/`.
- **Turning it off:** Admin, Settings, API documentation. `/docs/` then answers 404 for everyone. The API itself keeps working.

## Embedding comments

Drop comments onto any page with a one-line loader (Disqus-style):

```html
<div id="commentspress"></div>
<script src="https://YOURHOST/public/embed.js"
        data-host="https://YOURHOST"
        data-client="blog1"
        data-slug="my-article"></script>
```

- `data-client` — the client (tenant) **slug**; `data-slug` — the page id
  (defaults to the path and query of the page, without tracking parameters such
  as `utm_source`); `data-host` — where CommentsPress is
  installed, folder included (defaults to where the script was loaded from).
- On a static site, put both tags in the layout for posts and leave `data-slug`
  out. Each post then has its own thread, named after its address, so a post
  that moves starts a new one.
- The loader injects an **auto-resizing iframe** served by
  `/embed/comments.php`, which renders the nested thread from `/api/v1`, lets
  readers sign in or create an account in a **popup**, with a password or a
  provider, and posts comments/replies/votes.

**Theming** is per client. `/embed/theme.css.php?client=<slug>` serves CSS
custom properties built from the client's theme settings (accent/background/text
colors, light/dark/auto mode, avatar shape) plus a sanitized **custom CSS**
field. Configure these under **Admin → Sites**; each site has
its embed code and a **Preview** link. CSS for all sites together is under
**Admin → Settings**, **Look of the comments**. What one site chose wins over it.

The comments are in a frame, so the CSS of your page does not reach them. Add
`data-css="/comments.css"` to the script to load a stylesheet of your website
inside the frame. It has to be on the same website as the page.

**Chat widget:** add `data-widget="chat"` to the loader script to embed a chat
box (served by `/embed/chat.php`) instead of comments. Configure the bot per
client (keys in the `settings` JSON of its row in `clients`): `chatbotMode` = `keyword` (rules like
`hours|open=We're open 9–5`, with an optional `chatbotFallback`/`chatbotGreeting`)
or `webhook` (`chatbotWebhook` → your endpoint / LLM proxy, which returns
`{ "reply": "…" }`). Visitor messages with no bot answer email the client's
contact address; moderators read and join threads under **Admin → Chats**.
Their answers show up in the open chat box within a few seconds.

**Contact form:** `POST /api/v1/contact` with `{ email, subject, message }`
(include an empty `website` honeypot field). Submissions are stored per client
and emailed to that client's `contactFormEmails`.

**Build your own UI instead:** the API is CORS-enabled and accepts a public
`X-Client-Slug` header (or `?client=`), so a SPA can call `/api/v1` directly.
See `examples/react/` and `examples/vue/` (headless, CDN, no build step) and
`examples/iframe.html` (the loader).

## Requirements

- PHP 7.4+
- A database: **MySQL/MariaDB, PostgreSQL, or SQLite** (choose the driver on the install page)
- Composer (for running the unit tests)
- Mail provider (SendGrid, SMTP, etc.) if you use mail features

## Features

- ✅ First-time install page with DB and mail connection tests
- ✅ **Multi-database support: MySQL/MariaDB, PostgreSQL, and SQLite** (selectable at install)
- ✅ **Versioned schema migrations** (`php bin/migrate.php`, or **Admin → Upgrade Database**)
- ✅ **REST API v1** under `/api/v1`: nested comments with pagination, voting, flagging, moderation, JWT access+refresh tokens, and per-IP rate limiting
- ✅ **Embeddable widget**: one-line `embed.js` loader + auto-resizing iframe, per-client theming (colors, dark mode, custom CSS), popup SSO, and headless React/Vue examples
- ✅ **Chat widget & chatbot**: embeddable chat (`data-widget="chat"`) on the conversations store, with a pluggable responder (keyword rules or a webhook/LLM proxy), moderator inbox, and human handoff
- ✅ **Contact forms**: honeypot-protected, per-client recipients, JSON API
- ✅ **Admin dashboard** with per-client stat cards, a client switcher, and a responsive light/dark design system
- ✅ **CI matrix** across SQLite, MySQL, MariaDB, and PostgreSQL (GitHub Actions) with JUnit reporting and Psalm
- ✅ **Easy install & upgrade**: web installer, **silent CLI installer** (`install/cli.php`), idempotent upgrade hook, a release packager (`bin/package.php`), and a Softaculous package — dependencies vendored, no Composer/shell needed at runtime
- ✅ **Multi-client / multi-tenant**: serve many sites from one install, each with its own API key, allowed origins, and settings
- ✅ **Per-client roles** (user / author / moderator / admin, plus global superadmin) with a role-hierarchy authorization check
- ✅ **Moderation tools**: spam heuristics with auto-hold (banned words, link flooding; pluggable Akismet-style hook), flagged-comment queue, bulk approve/reject, and moderator email notifications
- ✅ Database-backed configuration (DB, mail, app, SSO)
- ✅ JWT authentication (adhocore/php-jwt)
- ✅ Configuration flags
- ✅ Comment moderation
- ✅ Contact form support
- ✅ **SSO framework** (OAuth2/OIDC): Google, Facebook, GitHub, Microsoft, and generic OIDC via a data-driven provider registry — per-client credentials, popup flow for embeds, settings in DB
- User management: Register, Login, Change password, Reset password by email, Update display name, View own comments
- Admin: comment review, flagged comments, contact messages, chats, pages, sites, roles, settings

## Notes & warnings

- Do not commit `config/connections.php` or `config/db.php`; they are in `.gitignore`.
- Running SQL files against an existing database can overwrite data.
- Use strong secrets and HTTPS in production; restrict redirect URIs for OAuth.

## License

MIT, see [LICENSE](LICENSE). Code taken from other projects is listed in [THIRD-PARTY-NOTICES.md](THIRD-PARTY-NOTICES.md).
