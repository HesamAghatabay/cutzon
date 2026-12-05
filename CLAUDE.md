# CUTZONE: context for Claude Code

CUTZONE is a booking marketplace for men's barbershops (Iran, Persian UI, RTL). Full business rules: docs/decisions.md. Database design: docs/erd.md. Read them before changing booking, wallet or schedule code.

## Stack

- Backend: Laravel + MariaDB, Laravel Passport (auth), Spatie Permission with teams (team_id = salon_id), Filament (admin panels)
- Frontend: Quasar (Vue.js) as a PWA, SSR planned for public salon pages
- Queues: database driver first; scheduler via cron; Supervisor in production
- Exact PHP/Laravel/Node/Quasar versions: read them from B_cutzone/composer.json and F_cutzone/package.json and record them here

## Layout

- B_cutzone/  Laravel app (backend)
- F_cutzone/  Quasar app (frontend)
- docs/  ERD, decisions, roadmap

## Working rules (most important)

- Work in small steps. Before coding, propose a short plan and wait for approval.
- One task per branch. Stop after each task and wait for the developer's review.
- Do not run git commit or git push. The developer reviews the diff, commits and pushes.
- Do not install packages, change config or touch the database schema beyond the task without asking.
- Run the relevant tests before saying a task is done, and report what you ran.
- Do not invent business rules. If something is missing in docs/, ask.
- Never read, print or write real secrets (.env, gateway keys, SMS credentials). Use .env.example, gateway sandbox and fake seed data.

## Domain rules (details in docs/decisions.md)

- Money: integers (BIGINT) in one fixed unit. Rial or Toman is still undecided, ask before writing money code.
- Time: store UTC, each salon has a timezone (default Asia/Tehran), Jalali dates only for display.
- No hard deletes. Use status or soft deletes. Use public_id (ULID/UUID) in URLs and APIs, never the numeric id.
- Wallet: immutable ledger (wallet_transactions), two rows per movement sharing a group_id, a system wallet for the platform, holds in wallet_holds, idempotency_key on every payment effect.
- Booking: snapshot commission_amount, penalty_amount and free_cancel_until at booking time; only one active booking per slot (generated column + unique index).
- Commission, penalty and minimum balance are fixed amounts from platform_settings, never percentages.
- The service price is paid in person at the salon. The platform only charges the commission from the customer's wallet.
- A barber's schedule is published week by week. Customers can only book published slots.
- A user can be both salon owner and barber (salon_members.is_owner and is_barber), solo salons must work.

## Conventions

- Code, comments, database names and commit messages in English. UI text in Persian through i18n files.
- Thin controllers. Business logic (booking, wallet, schedule) in Action or Service classes. Form Requests for validation, Policies for authorization.
- Migrations must match docs/erd.md. If they need to differ, say so and ask.
- Write tests for wallet and booking logic first.

## Commands

To be filled after scaffolding (serve, migrate, test, lint, frontend dev/build).
