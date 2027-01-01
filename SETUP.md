# UCSH Football Planner — Windows / Laragon setup

This is for a **new local installation on a second Windows PC**, not for upgrading an existing production database. Repository: https://github.com/htetthu-Xz/football_planner (main).

## 1. Requirements

- Laragon or equivalent: PHP 8.3+ (verified 8.3.16), MySQL 8 (verified 8.4.3, InnoDB), trusted local HTTPS. Enable PHP extensions required by Composer, including PDO MySQL, OpenSSL, mbstring and fileinfo.
- Composer 2, Git, Node.js 24 LTS and npm. Verified baseline: Node 24.21.0 and npm 11.19.0.
- 7-Zip (for the temporary encrypted database transfer only).
- Internet access for clone and dependencies. Open Laragon's terminal with the selected PHP/MySQL on PATH.

Check versions: `php -v`, `composer -V`, `node -v`, `npm -v`, `git --version`, `mysql --version`.

## 2. Clone and install

From the second PC, use its actual Laragon web root (example PowerShell):

```powershell
cd D:\laragon\www
git clone https://github.com/htetthu-Xz/football_planner.git
cd football_planner
composer install
Copy-Item .env.example .env
npm ci
```

Do not overwrite an existing .env or existing site. In Laragon, start Apache/Nginx and MySQL; reload virtual hosts if needed. The site document root must be the project's **public** directory. Enable Laragon trusted SSL, then use https://football_planner.test.

## 3. Create a fresh database

Use HeidiSQL or the MySQL terminal as a privileged local database administrator. On a NEW machine and only if these accounts/database do not already exist:

```sql
CREATE DATABASE football_planner CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'football_app'@'127.0.0.1' IDENTIFIED BY 'REPLACE_WITH_YOUR_NEW_LOCAL_DB_PASSWORD';
GRANT ALL PRIVILEGES ON football_planner.* TO 'football_app'@'127.0.0.1';
```

Replace the placeholder with a strong separate password. No global database privileges are needed by the application. If the user/database already exists, inspect before changing anything; do not drop existing data.

## 4. Restore the temporary transfer (optional)

The temporary file **database/transfer/football-planner-transfer.7z** is encrypted with AES-256, including file headers. Its password is provided privately to the owner, NOT in this repository. It includes the existing football records and hashed accounts; active sessions/cache/queue/reset-token data are omitted, while their tables are recreated.

1. Extract the archive using 7-Zip into a folder outside the repository. Enter the private password when prompted, not in a tracked file.
2. On HeidiSQL, connect to the second PC's MySQL, select the empty **football_planner** database, then use File > Run SQL file and select the extracted `football_planner.sql`. Use UTF-8. Alternatively, in a MySQL client connected to that database, execute `source D:/path/to/football_planner.sql` with the actual path.
3. Import **only** into the newly created, empty database. Do not run migrations before importing this snapshot, and never import into another existing database. Confirm import succeeded.
4. The snapshot includes 93 users, five season teams, six fixtures, four awards and the archived competition. The original Admin/Committee login credentials remain valid if known; archived season accounts remain disabled. A new admin can be created if needed with `php artisan admin:create` using a unique username, not a duplicate.
5. After successful setup, remove extracted plaintext SQL and the temporary archive from both checkouts as appropriate. Ask the repository owner to remove the encrypted archive from the active branch. A deletion commit does not erase older Git history. Never publish or share the decryption password.

If you do not need the transferred data, skip this import and follow the fresh database path in step 6.

## 5. Configure .env

Edit the copied .env locally, keeping all existing unrelated example values. Use the DB password and URL for this PC:

```dotenv
APP_ENV=local
APP_DEBUG=false
APP_URL=https://football_planner.test
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=football_planner
DB_USERNAME=football_app
DB_PASSWORD="YOUR_NEW_LOCAL_DB_PASSWORD"
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
BROADCAST_CONNECTION=reverb
REVERB_APP_ID=YOUR_RANDOM_APP_ID
REVERB_APP_KEY=YOUR_RANDOM_KEY
REVERB_APP_SECRET=YOUR_RANDOM_SECRET
REVERB_HOST=127.0.0.1
REVERB_PORT=8080
REVERB_SCHEME=http
REVERB_SERVER_HOST=127.0.0.1
REVERB_SERVER_PORT=8080
REVERB_PUBLIC_HOST=football_planner.test
REVERB_PUBLIC_PORT=8080
REVERB_PUBLIC_SCHEME=http
REVERB_ALLOWED_ORIGINS=football_planner.test,127.0.0.1,localhost
REVERB_APP_ACCEPT_CLIENT_EVENTS_FROM=none
```

Replace all placeholder values. Generate three distinct random values by running `php -r "echo bin2hex(random_bytes(16)), PHP_EOL;"` three times. The project-local HTTPS helper enables TLS for Reverb; the two scheme settings intentionally remain http in .env for this helper. Do not copy the existing PC's .env, Laragon certificates or private keys.

## 6. Application key, migrations, build

For a NEW installation only (never regenerate the existing PC's app key):

```powershell
php artisan key:generate
php artisan migrate
php artisan migrate:status
npm run build
php artisan optimize:clear
```

The migration after importing the snapshot safely adds team roster minimum/maximum columns that were not present in the original database snapshot. Fresh migrations create the current schema directly. **Never run migrate:fresh on an application database.**

Fresh database without snapshot: run `php artisan admin:create` to create your first administrator. Enter a private username/password of at least eight characters with letters and numbers; change it at first sign-in. No default administrator is seeded.

## 7. Realtime notifications and background processes

From this project's root (after Laragon has trusted local SSL configured):

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/reverb-local.ps1 start
powershell -NoProfile -ExecutionPolicy Bypass -File scripts/reverb-local.ps1 status
```

The helper uses this PC's existing Laragon certificate, keeps Reverb on loopback port 8080 and leaves global settings unchanged. Run start again after PC restart. If the helper reports missing or untrusted certificates, fix local Laragon SSL/PHP CA configuration; do not disable certificate verification. For a different host or production use deployment-specific TLS and origins instead.

If queued jobs are needed, run `php artisan queue:work` in a separate terminal. Check `php artisan schedule:list` to identify scheduler tasks; if required run `php artisan schedule:work` in another terminal. Stop when no longer required. These are local development commands, not production supervision.

## 8. Smoke test

- Visit https://football_planner.test. Verify language/theme, public history, sign-in and Admin/Committee views.
- Imported archive: history shows five teams, six matches, four published awards; season records are read-only and archived Captains/Players must not sign in.
- Verify active Admin/Committee can sign in and new academic year/team creation shows roster limits.
- Verify realtime notification with a safe test account and separate browser session; if Reverb is offline, app uses HTTP reconciliation. Test only demo data.
- Check `git status --short --branch`; .env, local Reverb profile, DB dump, QA screenshots and dependencies must not be staged or uploaded.

For automated tests use the dedicated test database and account specified in README, never the application database. This guide describes local setup; physical phone camera, remote-device reachability and production readiness are separate verification tasks.

## 9. Later updates

From the clone: `git pull --ff-only origin main`, then install changed dependencies, run additive `php artisan migrate`, `npm run build`, and restart Reverb if needed. Back up existing data first; never reset it.
