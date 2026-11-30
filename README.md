# Pixelforge Studio

**Live app:** https://gracious-silver-toad-81.hostingersite.com

| Account          | Email                      | Password                      | Can see                                                  |
| ---------------- | -------------------------- | ----------------------------- | -------------------------------------------------------- |
| Demo user        | `demo@pixelforge.test`     | `Forge-Demo-Account-2026!`    | Generate, history with example generations, credits      |
| Operator (admin) | `operator@pixelforge.test` | `Forge-Operator-Report-2026!` | The same, plus the spend report at `/admin/spend-report` |

These are demo accounts for reviewing: no real money is involved anywhere. You can also
register your own account; it starts with $0, so buy (fake) credits on the Credits page first.

An image-generation app built on the (simulated) [Pixelforge API](https://pixelforge.promptedit.dev/docs).
Users sign in, write a prompt, see what it will cost before submitting, watch it
generate live, and pay Pixelforge's actual cost plus a 25% markup. Failed
generations are free.

**Stack:** Laravel 13, Inertia 3, Vue 3 + TypeScript, Tailwind 4 (Laravel Vue starter kit).

## Running locally

Requirements: PHP 8.3+ with `pdo_sqlite`, `curl`, `mbstring`, `intl`; Composer 2; Node 22.

```bash
composer install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate
npm install
composer run dev        # web server, queue worker, scheduler, logs and Vite
```

Then fill in `PIXELFORGE_API_KEY` and `PIXELFORGE_WEBHOOK_SECRET` in `.env` with a
**local-only** Pixelforge key. Pixelforge must be able to reach your webhook URL,
so expose the app with a tunnel:

```bash
cloudflared tunnel --url http://localhost:8000
```

Set the key's webhook URL in the Pixelforge dashboard to
`https://<tunnel-host>/api/webhooks/pixelforge`.

Tests: `php artisan test` (uses in-memory SQLite and fakes every Pixelforge call).

## Deploying (Hostinger shared hosting)

The production app runs on shared hosting: PHP 8.4, MariaDB, and a git checkout of
`master` in `~/apps/pixelforge`, with the domain's `public_html` symlinked to its `public/`.

Shared hosting can't keep a long-running queue worker alive, so with
`QUEUE_WORKER_VIA_SCHEDULER=true` the scheduler starts a worker every minute that
runs for 50 seconds (see `routes/console.php`). One cron entry drives everything:

```
* * * * * /opt/alt/php84/usr/bin/php /home/<user>/apps/pixelforge/artisan schedule:run
```

Deploys build the frontend locally (there's no Node on the server), then update the
server's checkout, upload `public/build`, install dependencies, migrate and cache:

```bash
scripts/deploy-hostinger.sh   # connection details in a git-ignored .deploy.env
```

Production `.env` uses `APP_ENV=production`, `APP_DEBUG=false`, `DB_CONNECTION=mysql`,
`QUEUE_WORKER_VIA_SCHEDULER=true` and a **production-only** Pixelforge key, whose
webhook URL is `https://<domain>/api/webhooks/pixelforge`.

## How it works

```
Browser ──POST /generations──▶ GenerationController
                                 │ validate, estimate cost, insert row (status: pending)
                                 ▼
                           SubmitGeneration job ──POST /v1/generations (Idempotency-Key = our uuid)──▶ Pixelforge
                                 │ 429/503/timeout → release with backoff (≥ Retry-After), max 10 attempts
                                 │ 400/422/daily limit → failed, $0
                                 ▼
Pixelforge ──webhook──▶ /api/webhooks/pixelforge ─┐
Scheduler ──every minute── generations:reconcile ─┼──▶ GenerationSynchronizer ──▶ generations + credit_transactions
SubmitGeneration (create response) ───────────────┘
```

Every status change goes through `App\Generations\GenerationSynchronizer`, whatever its source.

| Where                                                  | What                                                              |
| ------------------------------------------------------ | ----------------------------------------------------------------- |
| `app/Billing/CostCalculator.php`                       | All money math: provider cost, markup, up-front estimate          |
| `app/Billing/Money.php`                                | Nanodollar ⇄ decimal string conversion                            |
| `app/Pixelforge/`                                      | API client, typed errors, pricing cache, webhook signatures, DTOs |
| `app/Generations/GenerationSynchronizer.php`           | Status transitions and charging                                   |
| `app/Jobs/SubmitGeneration.php`                        | Submission with idempotency and retries                           |
| `app/Http/Controllers/PixelforgeWebhookController.php` | Webhook intake and deduplication                                  |
| `app/Console/Commands/ReconcileGenerations.php`        | Polling fallback for missed webhooks and lost jobs                |
| `app/Reports/SpendReport.php`                          | Operator spend report, reconciled against `GET /v1/usage`         |

## Decisions

**Money is stored as integer nanodollars (1e-9 USD).** Pixelforge quotes amounts with
nine decimals, so integers represent every provider cost exactly, with no float drift.
Rates (USD per 1M tokens) are parsed as decimals with `brick/math`.

**The user's charge is the provider cost × 1.25, rounded up to a whole nanodollar.**
With today's rates it never needs rounding. If rates change it will, and rounding up
means we never undercharge the markup. That's a sub-nanodollar decision, not a
material one. Amounts are shown rounded to 4 decimals, and hovering shows the exact value.

**What we show and record up front.** Before submitting, users see two figures:

- **Estimate:** text tokens = `ceil(characters / 4)` (Unicode code points); reference-image
  and output tokens are exact; reasoning tokens are the midpoint of the quality's range.
- **Maximum:** text tokens +15% (rounded up) and the maximum reasoning tokens.

Both are stored on the generation. The browser only sends the prompt's character
count to the estimate endpoint, and the server computes the estimate with the same
calculator used on submit.

**Actual cost uses the generation's own `rates`**, which are fixed at creation,
never the current pricing. Current pricing (`GET /v1/pricing`) is only used for
estimates. It's cached for 10 minutes, with a last-known fallback if Pixelforge is down.

**Charges can't be recorded twice.** Three independent guards:

1. Webhooks are deduplicated by event id. A unique index is written in the same
   transaction as the state change.
2. Statuses only move forward (`pending → queued → processing → succeeded|failed`).
   Once final, a generation never changes. Late or out-of-order events are ignored.
3. The ledger has a unique `(generation_id, type)` index, so the database rejects a
   second charge.

If applying a webhook fails, the transaction rolls back, including the dedup record,
and we return 500 so Pixelforge retries.

**Webhooks can beat the create response.** We create our row _before_ calling
Pixelforge and send its uuid in `metadata`, so an early webhook still finds the row.

**Submission is a queued job, not done in the request.** The account allows only 3
generations in flight at once, so with several users `concurrency_limit_exceeded` is
normal. The job waits at least `Retry-After`, backs off exponentially (capped at 30s,
with jitter) and gives up after 10 attempts with a clear "you were not charged"
message. The uuid is also the `Idempotency-Key`, so retrying after a timeout can't
create a second generation. Rejections that won't succeed on retry (content policy,
validation, daily limit) fail immediately at $0.

**Spend report (operators only).** `/admin/spend-report` shows, per day and per user,
what users were charged, our provider cost and the profit. A day is the **UTC day the
generation completed**, because that's the day Pixelforge bills it on, so a generation
created at 23:59 and finished after midnight counts towards the next day. Each day's
provider cost is compared with `GET /v1/usage` for the same range, to the nanodollar
and by generation count. Days only Pixelforge knows about appear too, so a missing
record shows up as a mismatch rather than disappearing. The usage call is cached for
30 seconds; if Pixelforge is down, the page still shows our own figures. The database
session is pinned to UTC so `DATE()` can't shift days. Grant access with
`php artisan users:admin <email>` (`--revoke` to remove it).

**Balances.** The credit ledger (`credit_transactions`) is the source of truth: fake
purchases are positive entries, charges negative, and the balance is their sum, so
there's no cached counter to drift. A generation can't start unless the user can
afford its **maximum** possible cost. While it runs, that maximum is held back:
_available = balance − maximum cost of in-progress generations_. The reservation is
simply the in-progress generation, so it disappears when the generation finishes,
replaced by the actual charge (never more than the maximum) or by nothing if it
fails. The affordability check and the insert run in one transaction holding a lock
on the user's row, so two quick submissions can't spend the same credits. The only
way a balance can go below zero is if Pixelforge's rates rise between our estimate
and the generation's creation; the actual cost is always recorded in full.
(`app/Billing/CreditWallet.php`)

**Polling as a fallback.** Webhook delivery isn't guaranteed. Every minute the
scheduler polls generations that have gone 90s without an update (capped at 20 per
run, within the 60 requests/min limit). It also re-dispatches pending rows whose
job may have been lost; the job is unique and idempotent.

**Live UI** uses Inertia polling (`usePoll`, partial reloads every 2s) only while
something is in progress. That's simpler than websockets and enough here.

**Images** are shown from Pixelforge's signed URL. Once `image_url_expires_at`
passes (24h), the card says the link expired, as the brief allows.

## Testing failure modes by hand

Put these keywords in a prompt: `[fail]`, `[slow]`, `[duplicate]`, `[overloaded]`,
`[blocked]`, `[succeed]`. The Pixelforge dashboard shows every webhook delivery
and can resend events.
