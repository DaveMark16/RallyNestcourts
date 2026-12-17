# RallyNest Courts

Booking and front-desk app for a pickleball venue, built with Laravel.

- **Customers** (no login): pick a court and hour, hold it for 15 minutes, pay, find a booking, ask to reschedule.
- **Onsite manager**: today's courts, walk-ins, POS, open play sessions, inventory.
- **Manager**: plus bookings, reports, reschedule requests, rain moves, audit log.
- **Owner**: plus settings, staff accounts and courts.

## Run it locally

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
composer run dev   # or: php artisan serve and npm run dev
```

The scheduler cancels expired holds every minute: run `php artisan schedule:work` locally, or a cron entry for `schedule:run` in production.

## Payments

No PayMongo account is connected yet. With `PAYMENTS_SIMULATED=true` the pay page marks a booking paid without taking money. It defaults to off when `APP_ENV=production`; leave it off there until a real gateway and webhook replace the simulator.

## Tests

```bash
php artisan test
```
