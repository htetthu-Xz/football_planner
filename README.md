# UCSH Football Planner

A Laravel and Vue application for a thesis demonstration of school football competition and team management.

## Project documents

The planning documents are kept in the sibling `../docs/` folder in the thesis workspace, outside this application repository. Start with the [documentation index](../docs/README.md) when working in that workspace.

The application is currently at the starter-kit stage. The football workflows and sample accounts described in the planning documents are planned work, not completed features. Follow the external documentation's implementation plan when feature work begins.

## Local setup

Requirements: PHP 8.3 or newer, Composer, and a Node.js version supported by `package.json` (Node 24.11+ works). The default local database is SQLite.

1. Run `composer install` and `npm install`.
2. Copy `.env.example` to `.env`, then run `php artisan key:generate`.
3. Create `database/database.sqlite` if it does not exist, then run `php artisan migrate`.
4. Run `npm run dev` and `php artisan serve` in separate terminals.

For a production asset build, run `npm run build`. The starter kit uses system fonts so that building does not require an external font download.
