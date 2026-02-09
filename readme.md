![Logo](./images/site/logo.png)

# CommentsPress — Comments Administration (PHP)

> A lightweight, open-source PHP application for managing comments. Jamstack-friendly and easy to self-host.

## Quick start

1. Start a simple PHP server for local testing:

```bash
php -S 127.0.0.1:8000
# then open http://localhost:8000 in your browser
```

2. **First-time setup (recommended):** Open **http://localhost:8000/install/** in your browser. The install page will:
   - Collect database and mail settings
   - Let you **test the database connection** and **test mail (SMTP)** before saving
   - Save settings only after both tests pass, then create the DB schema and redirect you into the app

3. **Alternative (manual):** Ensure MySQL is running, create a database, then copy the config template and run the schema yourself:

```bash
# MySQL 5.7 (example)
docker run --name some-mysql -e MYSQL_ROOT_PASSWORD=my-secret-pw -p 3306:3306 -d mysql:5.7.29

cp ./config/connections-backup.php ./config/connections.php
# Create config/db.php with your DB credentials so the app does not redirect to install (see below)
mysql -u root -p your_dbname < sql/acme-db.sql
# Optional: import dummy data
mysql -u root -p your_dbname < sql/acme-data.sql
```

## First-time install (install page)

When `config/db.php` does not exist, the app redirects to **/install/**.

### Install page behaviour

- **Detects “not configured”** when `config/db.php` is missing.
- **Settings collected** (from `config/connections-backup.php` and app needs):
  - **Database:** host, port, database name, username, password
  - **Mail (SMTP):** host, port, encryption (TLS/SSL/none), username, password, from address, reply-to, optional SendGrid API key
  - **Application:** JWT/app secret, mail method (disabled / sendgrid / default / mail / phpmailer), document root
- **Test Database Connection** — tries a PDO connection with the entered credentials; does not save.
- **Test Mail Settings** — tries an SMTP connection (no email sent); does not save.
- **Save Settings** is allowed only after both tests succeed. On save, the app:
  - Creates `config/db.php` (DB credentials only)
  - Creates `config/connections.php` (uses `db.php` and reads mail/app settings from the database)
  - Runs the schema (`sql/acme-db.sql`) and inserts default config rows
  - Redirects to the home page and blocks access to the install page from then on.

### Manual setup without install page

If you prefer not to use the install page:

1. Copy `config/connections-backup.php` to `config/connections.php` and fill in DB and mail settings.
2. Create **config/db.php** so the app does not redirect to install. Example:

```php
<?php
return array(
    'server'   => 'localhost',
    'port'     => '3306',
    'dbname'   => 'your_database',
    'username' => 'your_user',
    'password' => 'your_password',
);
```

3. Run the schema (and optionally seed data) as in the manual step above.

## Configuration & deployment

- **Database and mail** are stored in the `configuration` table (key/value) after install. You can edit them in the admin: **Admin → Update Configuration** (and, for DB/mail installed by the install page, those keys are in the same list).
- **Admin panel:** After logging in with an account that has `clientLevel` >= 2, use:
  - **Update Configuration** — edit all config keys (contactFormEmails, manualPages, moderateComments, etc.).
  - **SSO Settings (Facebook / Google)** — edit OAuth2 credentials for social login (see below).
- **Mail:** If you use SendGrid, copy `library/mailFunctions-sendGrid.php` to `library/mailFunctions.php` and set the SendGrid key in configuration (or in install).
- **Deploy:** Copy the project to your host; exclude `assets`, `rest`, `mail` if not needed. Ensure `config/db.php` and `config/connections.php` are present and not committed (they are in `.gitignore`).

## SSO (Facebook & Google login)

CommentsPress supports OAuth2 login with **Facebook** and **Google**. All SSO settings are stored in the database and edited under **Admin → SSO Settings**.

### Settings stored in DB

- **Facebook:** `sso_facebook_app_id`, `sso_facebook_app_secret`, `sso_facebook_redirect_uri`, `sso_facebook_scopes`
- **Google:** `sso_google_client_id`, `sso_google_client_secret`, `sso_google_redirect_uri`, `sso_google_scopes`

Leave a provider’s credentials empty to hide that button on the login page.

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

If at least one provider has credentials configured, the login page shows **Login with Facebook** and/or **Login with Google**. The callback validates the OAuth `state` (CSRF), exchanges the code for a token, fetches user email/name, and either finds an existing user or creates one, then logs them in.

## Admin section

- **/admin/** — entry for all admin actions (requires login and `clientLevel` >= 2).
- **Admin → Update Configuration** — DB/mail/app and other keys (stored in `configuration` table).
- **Admin → SSO Settings** — Facebook and Google OAuth2 credentials.
- **Admin → Manage Pages**, **Moderate**, **View Messages**, **Test Email** — pages, comment moderation, contact forms, and mail test.

Account-related actions (login, register, logout, update profile, change password) remain under **/accounts/**.

## Testing

Install dependencies and run tests:

```bash
composer install
# Ensure config/connections.php exists (e.g. copy from config/connections-github.php or connections-backup.php)
# and that MySQL is running and schema is loaded (e.g. php tests/initialize.php)
php tests/initialize.php   # uncomment resetDb() in that file when you want tests to reset the DB
./vendor/bin/phpunit
# or on Windows: php vendor\bin\phpunit
```

To run a single test class or filter:

```bash
./vendor/bin/phpunit --filter testPageComments
```

Tests cover configuration (including `setConfigValue`), install-related persistence, SSO helpers (config and auth URL building with mocks), and account model (e.g. `findOrCreateUserByEmail`).

## Documentation

See the `rest/` folder for API endpoints (comments, registration, contact forms).

## Requirements

- PHP 7+
- MySQL (or compatible)
- Composer (for running the unit tests)
- Mail provider (SendGrid, SMTP, etc.) if you use mail features

## Features

- ✅ First-time install page with DB and mail connection tests
- ✅ Database-backed configuration (DB, mail, app, SSO)
- ✅ JWT authentication (adhocore/php-jwt)
- ✅ Configuration flags
- ✅ Comment moderation
- ✅ Contact form support
- ✅ **SSO: Facebook and Google login** (OAuth2, settings in DB)
- User management: Register, Login, Change password, Update display name, View own comments
- Admin: Update Configuration, SSO Settings, Manage Pages, Moderate, Contact Forms, Test Email

## Notes & warnings

- Do not commit `config/connections.php` or `config/db.php`; they are in `.gitignore`.
- Running SQL files against an existing database can overwrite data.
- Use strong secrets and HTTPS in production; restrict redirect URIs for OAuth.
