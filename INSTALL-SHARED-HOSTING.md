# Shared Hosting Installation Checklist

Use this checklist for any PHP/MySQL shared host or small VPS running Apache.

## 1. Domain and Files

- [ ] Upload the project directory, for example `/home/USER/analytics-lite`.
- [ ] Point the site's document root to `/home/USER/analytics-lite/public`.
- [ ] Confirm the domain uses PHP 8.2 or newer.
- [ ] Keep `app/`, `bin/`, `config/`, `database/`, and `storage/` outside the public root.

## 2. Database

- [ ] Create a MySQL database, for example `analytics_lite`.
- [ ] Create a database user with access to that database.
- [ ] Note the database host provided by the hosting panel.

## 3. Configuration

- [ ] Copy `config/config.example.php` to `config/config.php`.
- [ ] Fill `db.host`, `db.name`, `db.user`, and `db.pass`.
- [ ] Generate a private `hash_secret`:

  ```sh
  php -r "echo bin2hex(random_bytes(32));"
  ```

- [ ] Set `app.base_url`, for example `https://analytics.example.com`.
- [ ] Keep `app.cookie_secure = true` for HTTPS production installs.
- [ ] Set `app.timezone` to the desired reporting timezone.

## 4. Permissions

- [ ] Make `storage/` writable by the PHP user:

  ```sh
  chmod -R u+rwX storage
  ```

- [ ] Restrict the private config file:

  ```sh
  chmod 600 config/config.php
  ```

## 5. Migrations and Admin

- [ ] Run `php bin/migrate.php`.
- [ ] Create an admin with `php bin/create-user.php admin@example.com "Admin"`.
- [ ] Confirm login works at `/login`.

## 6. Sites and Tracker

- [ ] Register sites in `/sites`, or import `database/sample-sites.csv`.
- [ ] Confirm every site has the correct authorized hostnames.
- [ ] Add the tracker snippet to each tracked site:

  ```html
  <script defer src="https://analytics.example.com/tracker.js" data-site="marketing-site"></script>
  ```

## 7. Cron

- [ ] Confirm the absolute path to PHP with `which php` or your host panel.
- [ ] Add hourly aggregation:

  ```cron
  5 * * * * /usr/bin/php /home/USER/analytics-lite/bin/aggregate.php >> /home/USER/analytics-lite/storage/logs/cron-aggregate.log 2>&1
  ```

- [ ] Add daily cleanup:

  ```cron
  30 3 * * * /usr/bin/php /home/USER/analytics-lite/bin/cleanup.php >> /home/USER/analytics-lite/storage/logs/cron-cleanup.log 2>&1
  ```

## 8. Final Checks

- [ ] `/config/config.php` returns 403 or 404 from the browser.
- [ ] `/storage/logs/app.log` returns 403 or 404 from the browser.
- [ ] `/app/` returns 403 or 404 from the browser.
- [ ] `/tracker.js` loads normally.
- [ ] Dashboard requires login and logout works.
- [ ] `SECURITY.md` has been reviewed.
