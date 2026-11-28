# LTAid Wiki

A private, Indonesian-language case directory for documenting long-term abuse patterns affecting Indonesian Wikipedia. Every visitor must sign in with a Wikimedia account, and only usernames added by an administrator can access the application. Newly seen accounts have read-only access; administrators approve editors.

The database starts empty. Add only reviewed, relevant, publicly verifiable evidence. Do not record private personal information or unsupported allegations. A Wikimedia login identifies an account; it does not by itself establish that the account is trustworthy.

## Requirements

- PHP 8.2 or newer with `curl`, `PDO`, and `pdo_mysql` enabled
- Composer 2
- MySQL 8.0 or a compatible MariaDB release
- A Wikimedia OAuth 1.0a consumer key and secret

## Local setup

1. Install the PHP requirements above, then install project dependencies:

   ```sh
   composer install
   ```

2. Create the database, then create its tables:

   ```sh
   mysql -u root -p -e "CREATE DATABASE ltaidwiki CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
   mysql -u root -p ltaidwiki < database/schema.sql
   ```

3. Copy `.env.example` to `.env`. Set the database credentials, OAuth consumer key and secret, and the callback URL. The callback URL must exactly match the one registered with Wikimedia.

4. Start the local PHP server:

   ```sh
   php -S 127.0.0.1:8000 -t public
   ```

5. Open `http://127.0.0.1:8000` and sign in with Wikimedia. An administrator can promote accounts to editor or administrator from **Kelola pengguna**.

## Troubleshooting

- If Composer reports that `pdo_mysql` is missing but `pdo_mysql.so` is installed, enable it for PHP in `php.ini` with `extension=pdo_mysql`, then restart PHP and run `composer install` again. For a one-time local server test on systems where the module file is already installed, run `php -d extension=pdo_mysql.so -S 127.0.0.1:8000 -t public` from the project root.
- If the server returns 404 for `/`, make sure its document root is `public/`. The command above sets it explicitly.
- If **Masuk dengan Wikimedia** reports that OAuth credentials are not configured, create `.env` from `.env.example` and fill in the consumer key and secret before trying again.

## Wikimedia OAuth 1.0a

Register an OAuth 1.0a consumer through Wikimedia's consumer registration page on Meta-Wiki. Use the exact callback URL `http://localhost:8000/?oauth=callback` for local development and enable the identity (`identify`) grant. Put the issued consumer key and secret in `.env`; never commit `.env` or expose these values to the browser. For deployment, register the HTTPS production callback separately and use that URL in both the consumer configuration and `WIKIMEDIA_CALLBACK_URL`.

The application requests temporary credentials, redirects the user to Wikimedia for authorization, exchanges the verifier for token credentials, and calls the OAuth identify endpoint. It stores the stable Wikimedia user ID and username, not OAuth access tokens. Cookies are HTTP-only and use `SameSite=Lax`; state-changing forms require a CSRF token.

## Access model

- An administrator must add a Wikimedia username to `authorized_users` before it can sign in. Unknown OAuth identities are rejected without creating a `users` row.
- Administrators manage the approved username list at `/panel-admin/`, assigning `user` or `admin` access and revoking access when needed.
- Removing a name revokes app access on the next request, but retains the corresponding `users` row so existing case records and audit references remain valid.
- Administrators cannot remove or demote themselves, and the final administrator cannot be removed or demoted.

For a fresh database, add the first admin before OAuth sign-in:

```sql
INSERT INTO authorized_users (username, role) VALUES ('ExactWikimediaUsername', 'admin');
```

The app is intended for deployment behind HTTPS. Restrict database credentials to this application's database, back up the database, and review access and retention practices before using real moderation data.

## Toolforge deployment

Toolforge's PHP 8.4 web service serves PHP files from `$HOME/public_html` at `https://<tool-name>.toolforge.org/`. Publish the contents of this repository's `public_html/` directory as the document root, and keep `app/`, `views/`, `.env`, and `vendor/` outside the web root. Install Composer dependencies in the Toolforge PHP 8.4 environment (`composer install --no-dev --optimize-autoloader`) before starting or restarting the web service.

Create a writable ToolsDB database for the tool account (its name must be `<credential-user>__<database-name>`). In `.env`, set `DB_HOST=tools.db.svc.wikimedia.cloud` and `DB_NAME` to that full database name. The app reads the database username and password from `$HOME/replica.my.cnf` when `DB_USER` and `DB_PASSWORD` are blank. Use ToolsDB, not the read-only Wiki Replica databases, for this app's tables and case records. Apply `database/schema.sql` to the selected database using the Toolforge MariaDB client; the schema only creates tables in the currently selected database.

Register the OAuth consumer with the exact production callback `https://<tool-name>.toolforge.org/oauth.php?callback=1`, then set the same value as `WIKIMEDIA_CALLBACK_URL`. Keep the consumer secret outside the repository and configure it in the Toolforge runtime environment or a private `.env` file. Start the PHP service with `toolforge webservice php8.4 start`; inspect Toolforge webservice logs and `$HOME/error.log` if requests fail. OAuth grants identify the Wikimedia account for this application's login; the app does not query or expose private IP, ISP, or geolocation data.

For an existing database with the old `pending/user/admin` enum, run `database/migrations/20261128_authorized_user_allowlist.sql` once. It creates `authorized_users`, copies existing `user` and `admin` accounts into it, leaves old pending accounts unapproved, and removes `pending` from the enum. Fresh installs should use the current `database/schema.sql` and should not run the migration.
