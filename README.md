<p align="center">
    <img src="public/favicon.svg" alt="Kasica Prasica logo" width="120" height="120">
</p>

<h1 align="center">Kasica Prasica</h1>

<p align="center">
    A shared household budget. Everyone in the household sees the same accounts, transactions, and monthly plan, and can enter spending as it happens.
</p>

<p align="center">
    <em>"Kasica prasica" is Serbian for "piggy bank".</em>
</p>

## Features

- **Shared workspace**: Any number of users in a household see the same live accounts, budgets, and transactions.
- **Accounts & balances**: Cash, bank, and credit accounts with live balances updated dynamically from transactions, along with account archiving and balance reconciliation.
- **Assets & net worth**: Track tangible assets (real estate, vehicles, valuables) with valuations (fixed, appreciation/depreciation, estimated market value) and monitor household net worth over time.
- **Transactions & transfers**: Income and expense tracking with amount, currency, category, date, account, member, and notes. Transfers between accounts with currency conversion and balance adjustments.
- **Recurring transactions**: Scheduled transactions automatically rolled forward into each new month.
- **Categories & monthly budgets**: Income and expense categories with custom icons and colors, paired with monthly budgets carried forward from the previous month.
- **Monthly overview**: Instant view of monthly income, spending, budget targets, savings rate, and daily balance flows.
- **Insights & trends**: 12-month income vs. spending trends, month-over-month comparisons, net worth evolution charts, and a money map that traces income into spending and what is left over.
- **Multi-currency support**: Set a workspace base currency with per-user display currency preferences and daily automated exchange rates from Frankfurter.
- **Built-in MCP server**: Model Context Protocol endpoint for AI assistants (like Claude or Cursor) to query budget status or record expenses and income directly.
- **Passkey authentication**: Fast, biometric, passwordless login with WebAuthn passkeys in addition to traditional credentials.

## Stack

- **Backend**: PHP 8.3+ / 8.4, Laravel 13, Laravel Fortify, Laravel Passport, Laravel MCP
- **Frontend**: React 19, Inertia.js v3, Vite 8 (Vite+), Tailwind CSS v4, Radix UI, Recharts, Lucide Icons
- **Database**: SQLite by default (configured with WAL mode and foreign key constraints)
- **Testing & Quality**: Pest PHP 5, PHPStan / Larastan, Laravel Pint

## Setup

```bash
composer setup
```

This installs Composer and npm dependencies, copies `.env.example` to `.env` (if not already present), generates the application key, runs migrations, and builds frontend assets.

Registration is closed by default. Seed the demo household to populate initial data and sign in:

```bash
php artisan db:seed
```

This sets up a demo workspace with four months of sample transaction history, categories, and budgets, creating two users (password: `password`):

- `test@example.com` (Admin)
- `partner@example.com`

## Development

Start the development server and frontend bundler:

```bash
composer dev
```

The app is served at the URL configured in `APP_URL` (see `.env`, default: `http://kasica-prasica.test`).

### Docker

To develop without PHP or Node on your machine, use the Docker setup, which runs on [Laravel Sail](https://laravel.com/docs/sail). Create the environment file:

```bash
cp .env.example .env
```

In `.env`, set the port and matching URL:

```ini
APP_URL=http://localhost:8088
APP_PORT=8088
```

Then install the Composer dependencies (Sail itself is one of them), start the container and set up the app:

```bash
docker run --rm -u "$(id -u):$(id -g)" -v "$PWD:/app" -w /app composer:2 \
    composer install --ignore-platform-reqs --no-scripts

./vendor/bin/sail up -d
./vendor/bin/sail composer setup
./vendor/bin/sail artisan db:seed
```

If port 5173 is taken on your machine, set `VITE_PORT` in `.env` too. The first start builds the image, which takes a few minutes. After that, start the container and the frontend bundler with:

```bash
./vendor/bin/sail up -d
./vendor/bin/sail npm run dev
```

The app is served at `http://localhost:8088`. Run the other commands in this README through Sail too, for example `./vendor/bin/sail composer test` or `./vendor/bin/sail artisan schedule:work`. Stop the container with `./vendor/bin/sail down`; the SQLite database stays in `database/`.

### Exchange Rates

Exchange rates are fetched from Frankfurter once a day. Run the scheduler locally to handle periodic updates:

```bash
php artisan schedule:work
```

Or fetch rates on demand:

```bash
php artisan exchange-rates:fetch
```

The demo household defaults to RSD as its base currency and enables EUR. Additional currencies can be added or switched under **Settings > Currencies**.

## Model Context Protocol (MCP)

Kasica Prasica includes a built-in MCP server exposed at `/mcp` (authenticated via Laravel Passport OAuth). This allows AI assistants and agents to safely interact with your budget:

- `get_overview`: Returns a text summary of a month: income, spending, category budget performance, savings rate, current balance, and balance change.
- `list_accounts_and_categories`: Lists active accounts, categories and people with their IDs, plus the enabled currencies, so an assistant can match the names you use.
- `list_transactions`: Lists a month of transactions with their IDs, filtered by type, category, account, person or note text.
- `create_expense`: Records an expense with an account and expense category. The date, note, currency, person and monthly repeat are optional, and the date defaults to today.
- `create_income`: Records income with an account and income category, with the same optional fields.
- `update_transaction`: Changes the given fields of an income or expense.
- `delete_transaction`: Permanently deletes a transaction.

## Deployment

Every push to `main` runs the checks in GitHub Actions and, when they pass, deploys to production with `deploy.sh`. The script backs up the production database, syncs the files, runs migrations and checks that the login page loads. To deploy again without a new commit, use **Run workflow** on the **tests** workflow in the Actions tab.

The job needs two secrets in the `production` environment: `DEPLOY_ENV`, a copy of the local `.env.deploy` file described at the top of `deploy.sh`, and `DEPLOY_SSH_KEY`, a private SSH key used only for deploys.

If GitHub Actions is unavailable, deploy a pushed `main` by hand. Do not do this while a workflow run is deploying:

```bash
./deploy.sh --dry-run
./deploy.sh
```

## Code Quality & Testing

Run the full test and lint suite:

```bash
composer test
```

Individual checks and tools:

```bash
# PHP linting and formatting (Laravel Pint)
composer lint
composer lint:check

# PHP static analysis (PHPStan / Larastan)
composer types:check

# Frontend linting and type checking (Vite+ / TypeScript)
npm run check
npm run check:fix
npm run types:check

# Comprehensive CI check (runs npm check, type checks, and Pest tests)
composer ci:check
```
