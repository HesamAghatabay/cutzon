# CUTZONE: business decisions

Source of truth for rules. Items marked OPEN are not decided yet.

## Actors

- Platform admin (the founder): only person who can add or remove salons and barbers; defines shift templates, plans and platform settings.
- Salon owner: usually also one of the barbers; solo salons (owner = barber) are common and must be first-class.
- Barber: sets only his own available times.
- Customer: books slots; has a wallet.
- Salon owner or barber can also book a slot manually for a walk-in/phone customer (guest name and phone) or for himself, paying the commission like anyone else. Simply unticking a slot is free.

## Money

- Registration fee: separate for salons and for barbers, charged once, collected manually by the founder (not in the panel).
- Subscriptions: separate for salons and barbers, billed 1/3/6/12 months, priced by included features. Details (expiry behaviour, grace period, upgrades, discounts, base-plan blocks) are OPEN and decided last.
- Commission: fixed amount per booking, set in the admin panel (platform_settings).
- Customer wallet: charged through a payment gateway (gateway OPEN). Each booking deducts the commission.
- No-show: a fixed minimum balance is required to book; on a no-show a fixed penalty is deducted and paid to the barber.
- The service itself is paid in person; barbers set their own prices. Online payment of the service may come later.
- Currency unit: Toman (IRT) everywhere; converted to Rial only in the payment gateway adapter.

## Scheduling

- Shift templates (morning, evening, night, with times) are defined by the founder and assigned per barber.
- The barber chooses how many clients per hour (1 to 4); the system shows the resulting slots; the barber ticks the slots he will be in the salon.
- The schedule is filled week by week. There is a per-day "tick all default slots" button and a "copy last week" button.
- Booked slots are locked. Edits are blocked a few hours before each slot (exact value OPEN, more than 2 hours).
- Customers can book only published slots. If the next week is not published, the barber is unavailable.
- Free-cancellation deadline is chosen by each barber (for example 2, 4, 6 hours or the day before) and snapshotted on each booking.
- OPEN: meaning of capacity above 1 per slot, and whether a long service needs two consecutive slots.

## Salon page (showcase)

- Public page per salon (salons only for now, not barbers): header, barbers, services and prices, gallery, reviews, later articles and courses.
- Owner posts articles and photos himself.
- Reviews must be approved by the salon owner before publishing (concern raised: conflict of interest, a possible alternative is auto-publish after a few days unless reported to the admin). Likes and dislikes on reviews are instant.
- Which blocks belong to the base plan: OPEN.

## Notifications

- SMS through the founder's SMS panel: welcome SMS, SMS on every booking. Reminders before the appointment and cancellation SMS are planned. Keep the SMS provider behind an interface.

## Phases

1. Foundation, authentication, admin panels, schedule, booking, wallet, SMS, simple salon page.
2. Subscriptions and plans, articles, SSR and SEO, barber withdrawals, reports.
3. Courses and workshops, barber pages, analytics.
