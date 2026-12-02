# BookLoop API (Laravel)

REST API that powers the existing BookLoop Next.js frontend. The frontend is unchanged in design and flow; it now reads and writes real data through this API.

- Laravel 13, PHP 8.3
- MySQL 8+/MariaDB 11
- Laravel Sanctum token authentication
- Versioned prefix: `/api/v1`
- Money is stored and returned in **integer kobo** (`price_kobo`, `total_kobo`, ...)

## Quick start

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate

# MySQL
mysql -u root -p -e "CREATE DATABASE bookloop CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
# then set DB_DATABASE/DB_USERNAME/DB_PASSWORD in .env

php artisan migrate --seed
php artisan storage:link
php artisan serve --port=8000
```

Health check: `GET http://127.0.0.1:8000/api/health`

Seeded accounts (password `password`):

| Email | Role |
|---|---|
| `admin@bookloop.test` | Administrator |
| `chukwudi@bookloop.test` | Buyer / parent |
| `adeola@bookloop.test`, `tunde@bookloop.test`, `zainab@bookloop.test` | Sellers |

The seeder also loads the same 8 textbooks, 6 schools, 10 class levels, 8 subjects, 2 academic sessions and the Greenwood Primary 5 booklist that the frontend mock data used, copying the bundled book covers into `storage/app/public`.

## Configuration

| Variable | Purpose |
|---|---|
| `APP_URL` | API base URL |
| `FRONTEND_URL` | Frontend origin used for CORS and links |
| `DB_*` | MySQL connection |
| `SANCTUM_STATEFUL_DOMAINS` | Cookie-auth domains when used same-site |
| `PAYSTACK_SECRET_KEY` | Paystack secret key (server only, never exposed) |
| `PAYSTACK_PUBLIC_KEY` | Paystack public key (frontend, optional) |
| `PAYSTACK_WEBHOOK_SECRET` | Secret used to verify `x-paystack-signature` (defaults to the secret key) |
| `PAYSTACK_CALLBACK_URL` | Frontend return URL, e.g. `https://app.example.com/checkout/callback` |
| `BOOKLOOP_CURRENCY` | `NGN` |
| `BOOKLOOP_SETTLEMENT_HOLD_HOURS` | Hours after delivery before seller funds become available |
| `BOOKLOOP_RESERVATION_HOURS` | Reservation window for a listing |

In `APP_ENV=local`, CORS additionally allows any `localhost`/`127.0.0.1` port so dev and preview servers work. Production uses `FRONTEND_URL` only.

## Payments (Paystack)

1. `POST /api/v1/orders` creates a **pending** order, recalculating every amount from the database (never from the client).
2. `POST /api/v1/payments/initialize` creates a pending payment, generates the reference and calls Paystack `POST /transaction/initialize`. The client receives `authorization_url` and is redirected there.
3. The customer is returned to `PAYSTACK_CALLBACK_URL?reference=...`. The frontend calls `POST /api/v1/payments/verify`, which calls Paystack `GET /transaction/verify/:reference` **from the server** and compares status, amount and currency before marking the order paid.
4. Paystack also calls `POST /api/v1/payments/webhook`. The handler:
   - verifies `x-paystack-signature` with HMAC-SHA512 over the raw body,
   - persists each event with a unique `event_key` (idempotent, duplicates ignored),
   - re-verifies the transaction through the Paystack API rather than trusting the payload,
   - only then marks the order paid.

Orders are never marked paid from a frontend redirect alone. Payments failing any check stay `pending`.

### Refunds and settlements

- Users request refunds with `POST /api/v1/payments/:payment/refund`; nothing is refunded automatically.
- Administrators review them at `POST /api/v1/admin/refunds/:refund/approve`, which calls Paystack `POST /refund` and records the gateway response.
- Each order item creates a `settlements` row for its seller with `available_at = now + BOOKLOOP_SETTLEMENT_HOLD_HOURS`. Funds become `available` when the order is delivered/confirmed or when the scheduled `bookloop:release-settlements` job runs past the hold period.
- Payouts are administrator-only (`POST /api/v1/admin/payouts`, `POST /api/v1/admin/payouts/:payout/complete`) and are written to the audit log.

### Webhook setup in Paystack

Dashboard → Settings → API Keys & Webhooks → set the webhook URL to:

```
https://your-api-domain.com/api/v1/payments/webhook
```

Use your **test secret key** while testing with `https://checkout.paystack.com` test cards.

## Response contract

```json
{
  "success": true,
  "message": "Listings retrieved",
  "data": [],
  "meta": { "current_page": 1, "last_page": 1, "per_page": 20, "total": 0 }
}
```

```json
{
  "success": false,
  "message": "Validation failed",
  "errors": { "email": ["The email field is required."] }
}
```

Status codes: `200`, `201`, `401` unauthenticated, `403` forbidden, `404`, `422` validation, `429` throttled, `502` upstream Paystack failure.

## Endpoint groups

| Group | Prefix |
|---|---|
| Auth (register, login, me, logout, verify email, password reset) | `/api/v1/auth/*` |
| Profile, avatar, public users | `/api/v1/profile`, `/api/v1/users/{id}` |
| Schools, class levels, subjects, sessions, textbooks, ISBN lookup | `/api/v1/schools`, `/api/v1/catalogue/*` |
| Listings (browse, search, CRUD, images, pause/activate/reserve, mine) | `/api/v1/listings`, `/api/v1/my/listings` |
| Cart & checkout | `/api/v1/cart`, `/api/v1/checkout/summary` |
| Orders | `/api/v1/orders` |
| Payments & webhook | `/api/v1/payments`, `/api/v1/payments/webhook` |
| My Books | `/api/v1/my-books` |
| Exchanges | `/api/v1/exchanges` |
| Donations | `/api/v1/donations` |
| Booklists (availability, marketplace matching) | `/api/v1/booklists` |
| Messaging | `/api/v1/conversations` |
| Notifications & preferences | `/api/v1/notifications`, `/api/v1/notification-preferences` |
| Reviews, textbook suggestions | `/api/v1/reviews`, `/api/v1/textbook-suggestions` |
| Administration | `/api/v1/admin/*` |

Full request/response documentation: [`docs/openapi.yaml`](docs/openapi.yaml). Inspect the live route table with `php artisan route:list --path=api`.

## Security

- Sanctum bearer tokens; `auth:sanctum` on every private route.
- Ownership checks in controllers/policies (orders, listings, children, my books, conversations, payments).
- `admin` middleware for `/api/v1/admin/*`.
- Form Request / inline validation on every write.
- Throttling: 30 requests/minute on auth, 6/minute on verification emails, 120/minute on the webhook.
- Uploads restricted by MIME type and size (5 MB images) and stored on the `public` disk.
- All money handled as integers; every total is recalculated server-side.
- Stock is validated with `lockForUpdate()` inside a database transaction.
- Secrets never leave the server; `PaystackService` is the only place the secret key is read.

## Tests

```bash
php artisan test --compact
```

Tests run against MySQL database `bookloop_test` (see `phpunit.xml`). Paystack HTTP calls are faked with `Http::fake()`. Coverage includes auth, listing CRUD and ownership, search, cart, checkout totals, order creation, stock reduction, payment initialisation, verification success/failure/amount mismatch, invalid webhook signatures, duplicate webhook idempotency, exchanges, donations, My Books and booklist matching.

## Scheduled work

`routes/console.php` registers:

- `bookloop:release-settlements` hourly
- a queue drain every minute

Run `php artisan schedule:work` (or the system cron `php artisan schedule:run`) and `php artisan queue:work` in production.

## Production deployment

```bash
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache && php artisan route:cache
php artisan storage:link
```

- Point the web server document root at `backend/public`.
- Set `APP_ENV=production`, `APP_DEBUG=false`, a real `APP_KEY`, MySQL credentials and Paystack live keys.
- Set `FRONTEND_URL` to the deployed frontend and `PAYSTACK_CALLBACK_URL` to `https://<frontend>/checkout/callback`.
- Serve over HTTPS (required for Paystack webhooks and secure cookies).
- Run the scheduler and a queue worker under supervisor or the platform's cron.

## Docker / Render

`Dockerfile` builds a single image with nginx, php-fpm and the scheduler. Vite assets and Composer dependencies are built in earlier stages.

```bash
docker compose up --build   # app on http://localhost:8000, MySQL on 3307
```

To deploy on Render, create a **Web Service** from this repository with the **Docker** runtime, then:

- Attach a persistent disk at `/var/www/html/storage/app/public` for uploaded images (or switch `FILESYSTEM_DISK` to `s3`), otherwise uploads are lost on deploy.
- Set `APP_KEY` (Render's *Generate* button), `APP_URL`, the MySQL `DB_*` values, Paystack keys, `FRONTEND_URL` and `PAYSTACK_CALLBACK_URL`.
- Leave `RUN_MIGRATIONS=true` (the default) so migrations run on start, or set it to `false` and run `php artisan migrate --force` as a pre-deploy command.

The container listens on `$PORT` (defaults to `10000`), and supervisor keeps nginx, php-fpm and `php artisan schedule:work` running, logging to stdout/stderr.
# bookloopApi
