# CUTZONE

Online booking marketplace for men's barbershops. Customers pick a salon, a barber and a free time slot; salons and barbers manage their schedules in their own panels; the platform earns from registration fees, subscriptions and a fixed commission per booking.

Status: planning finished, foundation in progress.

## Stack

- Backend: Laravel, MariaDB, Laravel Passport, Spatie Permission (teams), Filament admin panels
- Frontend: Quasar (Vue.js) as a PWA, SSR planned for public salon pages
- Queues: database driver at first, Supervisor and cron on a VPS
- Hosting: VPS (planned)

## Repository layout

```
B_cutzone/   Laravel application (backend)
F_cutzone/   Quasar application (frontend)
docs/       ERD, business decisions, roadmap
CLAUDE.md   Context and rules for Claude Code
```

## Roadmap (small, reviewable steps)

0. Repository structure (B_cutzone/, F_cutzone/, docs/): done, fresh Laravel and Quasar skeletons installed
1. .gitignore, README, docs
2. CLAUDE.md
3. Record versions, configure MariaDB connection, adapt the default Laravel migrations to the ERD
4. Migrations, batch 1: users, cities, salons, salon_members
5. Remaining ERD migrations, then authentication (phone OTP)
6. Filament panels, barber schedule, booking engine, wallet, SMS, salon page
7. Pilot with a few real salons in one city

## Working rule

One small task per branch. Review every change in the editor, run the tests, then commit and push. Never put real secrets in the repository.
