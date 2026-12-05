# CUTZONE: core ERD (13 tables)

Approved base design. Spatie Permission and Passport tables are created by their packages and are not listed. Times are UTC. Money columns are BIGINT in one unit (OPEN: Rial or Toman).

```mermaid
erDiagram
  cities ||--o{ salons : has
  salons ||--o{ salon_members : has
  users ||--o{ salon_members : joins
  salon_members ||--o{ member_shift_templates : assigned
  shift_templates ||--o{ member_shift_templates : used_by
  salon_members ||--o{ availability_slots : publishes
  shift_templates ||--o{ availability_slots : based_on
  availability_slots ||--o{ bookings : slot
  salons ||--o{ bookings : receives
  salon_members ||--o{ bookings : serves
  users |o--o{ bookings : books
  users ||--|| wallets : owns
  wallets ||--o{ wallet_transactions : ledger
  wallets ||--o{ wallet_holds : holds
  bookings ||--o{ wallet_holds : secures
  bookings |o--o{ wallet_transactions : causes
  users ||--o{ payments : pays
  payments |o--o{ wallet_transactions : tops_up
```

## Tables

users: id, phone (unique), name, status, phone_verified_at, timestamps, soft deletes
cities: id, name, slug (unique)
salons: id, public_id (unique), name, slug (unique), city_id FK, timezone, status, timestamps, soft deletes
salon_members: id, salon_id FK, user_id FK, is_owner, is_barber, free_cancel_hours, status, left_at, timestamps; unique (salon_id, user_id)
shift_templates: id, name, start_time, end_time, is_active
member_shift_templates: salon_member_id FK, shift_template_id FK; composite primary key
availability_slots: id, salon_member_id FK, shift_template_id FK, starts_at, ends_at, status (open or blocked); unique (salon_member_id, starts_at)
bookings: id, public_id (unique), salon_id FK, salon_member_id FK, availability_slot_id FK, customer_user_id FK (nullable), guest_name, guest_phone, starts_at, ends_at, status, source (online or manual), commission_amount, penalty_amount, free_cancel_until, timestamps
wallets: id, user_id FK (unique), currency, status; one extra system wallet belongs to the platform
wallet_transactions: id, wallet_id FK, group_id, type, bucket (topup or earnings), amount (signed), booking_id FK (nullable), payment_id FK (nullable), idempotency_key (unique), created_at; immutable, never updated or deleted
wallet_holds: id, wallet_id FK, booking_id FK, amount, status, expires_at
payments: id, user_id FK, gateway, amount, status, gateway_ref, paid_at; never store card numbers
platform_settings: key (primary), value, type

## Rules

- A wallet movement always writes two wallet_transactions rows with the same group_id that sum to zero (for example a penalty: minus on the customer, plus on the barber; commission: plus on the system wallet).
- Usable balance = sum of transactions minus active holds.
- One active booking per slot: a generated column on bookings (1 for active statuses, NULL for cancelled) plus a unique index on (salon_member_id, starts_at, that column). Check the exact support in the installed MariaDB version.
- Booking status values and salon status values are to be fixed when writing the migrations.

## Left out of the core on purpose (added later with foreign keys)

services and booking_items, reviews, articles, media and likes, plans and subscriptions (polymorphic to salon or member), withdrawals, sms_logs, activity log.
