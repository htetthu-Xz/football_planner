# UCSH Football Planner

Laravel 13 + Vue 3 (Inertia) + TypeScript + MySQL. Internal UCSH football planning for Admin, Sports Committee, Captain, Coach, Player and public spectators. Includes academic-year and team management, roster approval and batch accounts, league/knockout/group formats, fixture schedules, lineups, live and official results, standings, training attendance, announcements, private notifications, historical records, awards and public website. External representative-team management, Team Requests and Player Availability are excluded.

## Local installation (Windows/Laragon or equivalent)

1. Install PHP 8.3+, Composer, supported Node.js and MySQL 8 (InnoDB). Run composer install and npm ci.
2. For a NEW installation, copy .env.example to .env and configure a dedicated application database and correct HTTPS URL. Generate a new app key only for a new environment. Never overwrite a working app's .env or regenerate its key.
3. Provision the database and run php artisan migrate. Never run migrate:fresh against the application database.
4. Run php artisan admin:create only to provision the initial administrator. No default password is seeded. Change the temporary password on first sign-in.
5. Run npm run build. Use the local Laragon HTTPS site (https://football_planner.test on the existing computer), or configure an equivalent trusted HTTPS host. For frontend development use npm run dev.
6. Run php artisan reverb:start with the appropriate configured host/port/origins. Configure the database queue and supervise php artisan queue:work if needed. Notification HTTP reconciliation remains available during realtime disconnection.

## Test and privacy
Use dedicated football_planner_test MySQL schema and restricted football_test user. Set APP_ENV=testing, DB_CONNECTION=mysql, DB_DATABASE=football_planner_test, DB_USERNAME=football_test and separate SESSION_COOKIE in .env.testing. Verify the actual selected database and user before synthetic writes or cleanup. Build before php artisan test; use npm run types:check. Never seed or reset the application database. Keep real school identity, credentials, session data, .env files and QA artifacts private.
Public registration and email password resets are not enabled. Admin manages Committee members, not football operations; Committee manages Coaches, Captain and Player accounts within academic years. See current-status.md, the acceptance reports and final-handover.md in the sibling docs directory. Root AGENTS.md is the compact durable project guide.

## Handover
See ../docs/final-handover.md for operator sequence, local setup and outstanding real-device/deployment verification. No deployment is implied by successful local testing.
