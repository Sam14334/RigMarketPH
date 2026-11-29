# RigMarket PH

The marketplace pages, form handlers, and JSON API run in one PHP application. Use PHP 8.2 or later with cURL enabled.

## Run locally

1. Copy `.env.example` to `.env`.
2. Fill in `SUPABASE_URL`, `SUPABASE_KEY` (publishable), and `SUPABASE_SECRET_KEY` (server-only, for accounts) from your Supabase project. For a new database, apply `supabase_schema.sql` in Supabase.
3. Run `php -S 127.0.0.1:8000 -t public` and open the address in your browser.

The web server's document root is `public/`. The local `.env` and the PHP application modules live outside it. Hosting environment variables take precedence over the local file. Quote local values that contain leading or trailing spaces. Set both optional image URLs to restore the homepage hero image and the default image for listings.

All website routes use the REST API. The optional PDO helper requires `pdo_pgsql` and all five `SUPABASE_DB_*` settings.

For signup, set `RESEND_API_KEY` and `RESEND_FROM_EMAIL` to a sending key and a mailbox on your verified Resend domain. New users enter the code in the same browser where they signed up. The server uses the Supabase project's `pending_registrations` and `registration_rate_events` tables and its `issue_registration_code` and `verify_registration_code` functions. A new database needs those existing tables and functions restored before signup can work. Keep access to the registration tables and functions limited to the server role.

## Run in Docker

```sh
docker build -t rigmarket-ph .
docker run --rm --env-file .env -p 10000:10000 rigmarket-ph
```

The container serves `public/` and reads settings at runtime.

## Check configuration

```sh
php tests/configuration.php
```
