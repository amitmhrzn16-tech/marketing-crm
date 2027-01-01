# Marketing / Sales / Logistics CRM

Full-stack CRM for B2B lead pipelines, client onboarding, and content scheduling.
Laravel 11 (PHP 8.2) on the server, React + Vite + Tailwind on the client.
Slate & Indigo palette.

## Repository layout

```
marketing/
├── _runtime/      ← active Laravel backend (the one the frontend talks to)
├── backend/       ← slim early scaffold (kept for reference; not the live API)
├── frontend/      ← Vite + React SPA
└── _design/       ← UI mockups / design notes
```

The frontend was built against `_runtime/`. Routes like `/api/clients`,
`/api/expenses`, `/api/admin/reports/users`, and `/api/admin/email-templates/*`
only exist on `_runtime`.

## Features

| Area | What's in it |
|---|---|
| Leads | Pipeline kanban, paginated list (20/page) with platform/date/status filters, drag-to-change-status, per-lead profile + activities + WhatsApp thread |
| Clients | KYC, revenue/projection (NPR), priority + assigned-user, comments, attachments, activity log, CSV/XLSX import, bulk + ad-hoc messaging, birthday capture |
| Scraper | Apify-backed scraping for TikTok, Instagram, Facebook, Google Maps; live status (queued → running → done/failed) with elapsed time + records-fetched / leads-created counts |
| Automations | Event → Condition → Action → Delay. Events for both leads (`lead.*`) and clients (`client.*`); actions: WhatsApp / email / SMS / assign / tag / webhook |
| Content | Calendar, schedule approval workflow, daily todos, metric sync |
| Ideas and scripts | The studio computer finds ideas, writes scripts and captions, and studies a video from a link or an uploaded file |
| Videos | Ask for a video, the studio computer makes it and sends it back, an admin approves it, then it goes on the content calendar |
| Birthdays | Dashboard panel + notification bell for client birthdays today / next N days, one-click or bulk promotional SMS via aakashsms, optional daily auto-send |
| Admin | Retention vs. revenue report, user reports, email templates, Slack notification routing |
| Auth | Sanctum tokens; RBAC: admin / sales_marketing / content_creator |

## Stack

- **Backend** — Laravel 11, Sanctum, SQLite (dev), database queues, observers fire automation events
- **Frontend** — React 18, Vite 5, React Router 6, Tailwind 3
- **Integrations** — Apify (scraping), Brevo (email/SMS), aakashsms (Nepal SMS), WhatsApp Cloud API, Slack webhooks

## Quick start (local dev)

### Prerequisites
- PHP 8.2+ with `pdo_sqlite`
- Composer 2
- Node 18+ and npm

### Backend

```bash
cd _runtime
cp .env.example .env
php artisan key:generate
php artisan migrate --seed       # creates demo users + leads + clients
php artisan serve --host=127.0.0.1 --port=8000
# In a second terminal — the queue worker for scraper + automation jobs:
php artisan queue:work --queue=default,scrapers --tries=2 --verbose
```

Demo logins (password = `password`):

| email | role |
|---|---|
| `admin@crm.test` | admin |
| `sales@crm.test` | sales_marketing |
| `creator@crm.test` | content_creator |

### Frontend

```bash
cd frontend
npm install
npm run dev -- --port 5174
```

Open http://localhost:5174/build/ — Vite dev-server proxies `/api/*` to
`http://127.0.0.1:8000` (overridable via `VITE_API_TARGET`).

## Environment variables

The backend reads these from `_runtime/.env`. See `_runtime/.env.example`
for the full list. Highlights:

```bash
APP_KEY=                     # php artisan key:generate
DB_CONNECTION=sqlite         # or mysql/pgsql for prod
QUEUE_CONNECTION=database    # background jobs

# Apify scraper
APIFY_TOKEN=
APIFY_RESULTS_LIMIT=20
APIFY_RUN_TIMEOUT=240
APIFY_ACTOR_TIKTOK=clockworks/tiktok-scraper
APIFY_ACTOR_INSTAGRAM=apify/instagram-scraper
APIFY_ACTOR_FACEBOOK=apify/facebook-pages-scraper
APIFY_ACTOR_MAPS=compass/crawler-google-places

# Outbound channels (optional in dev)
WHATSAPP_PHONE_NUMBER_ID=
WHATSAPP_ACCESS_TOKEN=
BREVO_API_KEY=
BREVO_FROM_EMAIL=
SLACK_WEBHOOK_URL=

# aakashsms (Nepal SMS gateway) — SMS sends incl. the birthday promo
AAKASHSMS_AUTH_TOKEN=

# Birthday reminders
BIRTHDAY_WINDOW_DAYS=7          # how far ahead the dashboard panel looks
BIRTHDAY_SMS_OFFER="10% off"    # {{offer}} in the template
BIRTHDAY_SMS_OFFER_CODE=BDAY10  # {{offer_code}} in the template
BIRTHDAY_AUTO_SEND=false        # true → scheduler sends today's greetings at 09:00
```

## Architecture notes

**Lead search.** Leads > Lead search looks for shops through Apify, now or
on a schedule (`crm:search-leads`, every minute, at 10 AM Nepal time for a
planned one). It is off until an admin enters Apify's key there, sets the most
to spend in a month and adds a search. Each run tells Apify the most it may
charge, and one that doesn't fit under the month's limit doesn't start. Finds
wait in Leads, each shop once, vendors left out: nobody is messaged. The key
is kept encrypted in `lead_search_settings` and never shown again.

**Automations.** `LeadObserver` and `ClientObserver` fire `TriggerEvent`
events through `AutomationEngine::fire()`. The engine matches active
triggers by event + condition DSL (`{from_status: ..., to_status: ...}`),
queues `ExecuteAutomationJob` with a configurable 0–60 minute delay,
then runs the action against the polymorphic subject (Lead or Client).
Each run is logged to `automation_trigger_logs` with `subject_type` /
`subject_id` / status / response / error.

**Logistics dual-mode.** Leads carry a `parcel_sync_mode` enum that
toggles between Manual (inline editable table) and API
(`POST /leads/{id}/parcels/sync` → `LogisticsService::sync()`, which
writes `parcel_last_sync_error` on failure).

## What's intentionally *not* in this repo

- `.env` files (set up your own from the examples)
- `vendor/` and `node_modules/` (run `composer install` and `npm install`)
- `database/database.sqlite` (run `php artisan migrate --seed`)
- `frontend/dist/` and `_runtime/public/build/` (run `npm run build`)
- `backend.scaffold-backup/` (kept locally as a safety net while the
  scaffold solidified)
