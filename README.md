# Cold-Chain Alert Engine

Backend of a multi-tenant cold-chain monitoring platform. Companies register temperature
sensors, sensors send readings, and when a reading breaks a tenant's rule the system sends
a signed webhook to the tenant's own URL.

**Stack:** PHP 8.5 (8.4 minimum), Laravel 13, MySQL 8.4, Redis (Laravel Queues), Sanctum.
Node.js 22+ is used only by the two development scripts.

## Contents

1. [Setup](#setup)
2. [Try it](#try-it)
3. [Architecture](#architecture)
4. [Multi-tenancy](#multi-tenancy)
5. [Alert states](#alert-states)
6. [Webhooks and retries](#webhooks-and-retries)
7. [Security](#security)
8. [Performance](#performance)
9. [Design decisions and trade-offs](#design-decisions-and-trade-offs)
10. [API reference](#api-reference)
11. [Tests](#tests)

## Setup

### Local

Requirements: PHP 8.4+ (`pdo_mysql`, `mbstring`, `openssl`, `curl`), Composer, MySQL 8, Redis 5+.

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Create the databases and adjust `DB_*` in `.env` if needed:

```sql
CREATE DATABASE cold_chain;
CREATE DATABASE cold_chain_testing;  -- used by the tests
```

For local development set `APP_DEBUG=true` and, to allow the mock receiver on
`127.0.0.1`, `WEBHOOK_ALLOW_PRIVATE_TARGETS=true`. Then:

```bash
php artisan migrate --seed
```

Run each of these in its own terminal:

```bash
php artisan serve
php artisan queue:work redis --queue=readings
php artisan queue:work redis --queue=webhooks,default
php artisan queue:work redis --queue=webhooks-slow
php artisan schedule:work
```

All three queues and the scheduler are required. On Windows, queue job timeouts are not
enforced (no `pcntl`); the 5 second HTTP timeout still applies.

### Setup with Docker

```bash
cp .env.example .env
docker compose build
docker compose run --rm --no-deps app php artisan key:generate --show
```

Put the printed key into `APP_KEY` in `.env`, set `WEBHOOK_ALLOW_PRIVATE_TARGETS=true`, then:

```bash
docker compose up -d
docker compose exec app php artisan db:seed
docker compose logs -f receiver
```

If port 8000 is taken, start with `APP_PORT=8001 docker compose up -d`.

## Try it

### Demo data

`php artisan migrate --seed` creates two companies (local use only):

| Company  | Owner               | Staff               | Password       | Sensor API key                                  |
|----------|---------------------|---------------------|----------------|-------------------------------------------------|
| `acme`   | `owner@acme.test`   | `staff@acme.test`   | `Password123!` | `cck_demo_acme_sensor_key_for_local_use_only`   |
| `globex` | `owner@globex.test` | `staff@globex.test` | `Password123!` | `cck_demo_globex_sensor_key_for_local_use_only` |

Each has the sensors `fridge-01` (value > 8 for 10 minutes) and `freezer-01`
(value > -15, immediate), and a webhook endpoint pointing to the mock receiver.

### Full flow: reading, alert, webhook, retry

```bash
# Terminal A: verifies signatures and fails the first two attempts of every event
npm run receiver -- --fail-first 2

# Terminal B: replays a temperature excursion, with a duplicate and out-of-order readings
npm run simulate
```

Expected result: one alert, one `alert.triggered` and one `alert.resolved` event, each
delivered on the third attempt (about 30 s and then 60 s later). Set
`WEBHOOK_RETRY_BASE_SECONDS=2` and restart the workers to make the retries quick. If the
scheduler is running, sensors that stay silent for 15 minutes also produce `sensor.offline`.

A [Postman collection](docs/postman_collection.json) is included. Run **Login** first; it
stores the token and tenant id for the other requests.

### curl examples

```bash
curl -X POST http://localhost:8000/api/auth/login \
  -H "Content-Type: application/json" \
  -d '{"company":"acme","email":"owner@acme.test","password":"Password123!"}'

curl "http://localhost:8000/api/alerts?state=resolved&sensor_id=fridge-01" \
  -H "Authorization: Bearer $TOKEN" -H "X-Tenant-ID: 1"

curl -X POST http://localhost:8000/api/readings \
  -H "Content-Type: application/json" \
  -H "X-Api-Key: cck_demo_acme_sensor_key_for_local_use_only" \
  -d '{"sensor_id":"fridge-01","value":9.2,"timestamp":"2026-11-26T19:05:00Z"}'
```

## Architecture

```
Sensor --POST /api/readings--> validate --> [queue: readings] --> 202
                                                  |
                         one DB transaction       v
          lock sensor -> insert reading -> evaluate rules -> alert + event + deliveries
                                                  |  (after commit)
                                                  v
                         [queue: webhooks / webhooks-slow] --> signed POST --> tenant URL
                                                  ^                 |
                                                  +--- backoff retry on failure

Scheduler (every minute): offline detection, recovery of lost or abandoned deliveries
```

| Path                      | Responsibility                                                  |
|---------------------------|-----------------------------------------------------------------|
| `app/Tenancy`             | Tenant context, global scope, model trait                       |
| `app/Http`                | Thin controllers, Form Requests, API Resources, middleware      |
| `app/Policies`            | All authorization rules                                         |
| `app/Services/Readings`   | Idempotent storage of a reading                                 |
| `app/Services/Alerts`     | Rule evaluation and alert lifecycle                             |
| `app/Services/Webhooks`   | Outbox, delivery, retries, signing, SSRF protection             |
| `app/Jobs`                | Tenant-aware queue jobs                                         |
| `app/Console/Commands`    | Scheduled tasks                                                 |

## Multi-tenancy

Single database, shared schema, a `tenant_id` on every tenant-owned row. Isolation is
enforced in layers, so that one mistake is not enough to leak data.

| Layer | Mechanism |
|---|---|
| Resolution (dashboard) | `X-Tenant-ID` must equal the signed-in user's tenant, otherwise 404. |
| Resolution (sensors) | The tenant is derived from the hashed `X-Api-Key`. The request cannot choose it. |
| Queries | `BelongsToTenant` adds a global scope. **It fails closed:** a query without a tenant context throws. |
| Writes | `tenant_id` is not mass assignable, is filled from the context, and cannot be changed. |
| Route binding | The tenant is resolved before bindings, so a foreign id is a 404. |
| Authorization | Policies re-check ownership and answer "not found" for foreign records. |
| Database | Composite foreign keys `(tenant_id, parent_id)` reject cross-tenant relations. |
| Validation | Uniqueness and existence rules are scoped to the tenant. |
| Queue jobs | Every job extends `TenantJob`: the tenant id is serialised and restored by job middleware. |
| Scheduled tasks | They read only ids across tenants, then work inside one tenant context per job or row. |
| Leak by inference | Email and `sensor_id` are unique per tenant; company slugs have a random suffix; a foreign `sensor_id` gets the same error as an unknown one. |

The context is a scoped container binding, flushed between requests and between jobs.

`User` is the one model without the global scope, because authentication has to find a user
before the tenant is known. Its route binding and `forCurrentTenant()` scope are explicit.

### Roles

| Action                                                   | Owner | Staff |
|----------------------------------------------------------|:-----:|:-----:|
| Manage sensors, alert rules, webhook endpoints and users | yes   | no    |
| View sensors, readings, alerts and delivery logs         | yes   | yes   |
| Re-send a webhook delivery                               | yes   | no    |
| Rotate the sensor API key                                | yes   | no    |

Permissions are declared in `app/Policies` and attached to routes with `can`. Controllers
contain no authorization logic. Alert rules and webhook endpoints are not in the staff
"view" row of the requirements, so staff cannot read them either.

## Alert states

A rule is `ok`, `alerting` or `resolved` (`resolved` behaves like `ok` for the next
trigger). Each excursion creates one `alerts` row with start time, trigger time and value,
end time, and a snapshot of the condition.

- A **run** is a series of consecutive breaching readings, ordered by reading timestamp.
- The rule triggers when a reading in the run is at least `duration_minutes` after the first
  one. With `0`, the first breaching reading triggers.
- The first reading that no longer breaks the rule resolves the alert.
- Webhooks are created only on a state change. Further bad readings change nothing.

### Duplicates

`readings (sensor_id, recorded_at)` is unique. A duplicate is dropped before evaluation, so
retried requests and retried jobs are harmless. Timestamps are stored in UTC with one-second
precision.

### Out-of-order readings

Evaluation always uses the reading timestamp:

| Situation | Result |
|---|---|
| Readings of a breach arrive in any order | The alert triggers once the stored run spans the duration. |
| A late normal reading splits a pending run | The duration restarts after it. No false alert. |
| A late reading completes a run that already ended | Both `alert.triggered` and `alert.resolved` are sent: the excursion did happen. |
| A late recovery arrives while newer readings are stored | The alert resolves at that time and the newer readings are replayed. |
| A late reading contradicts an alert already sent | The alert stands. Notifications are never retracted. |
| A reading is older than the last resolution | Stored for history, ignored by the rule. |

### Concurrency

Processing locks the sensor row, so readings of one sensor are evaluated one at a time while
different sensors run in parallel. A unique index on `alerts.open_rule_id` guarantees one
open alert per rule, and `webhook_events (tenant_id, dedupe_key)` one event per transition.

### Sensor offline

The scheduler looks for sensors with `offline_due_at` in the past and `offline_since` empty,
and queues one job per affected tenant. The job locks the sensor, re-checks, sets
`offline_since` and publishes `sensor.offline`: exactly one event per outage. A reading
recent enough to move the deadline into the future ends the outage. A sensor that never
reported is measured from its registration.

## Webhooks and retries

### No lost alerts

The alert, the event and one delivery per subscribed active endpoint are written **in the
same transaction** (transactional outbox). The queue job is dispatched after commit. If it is
lost (crash, Redis data loss) or a worker dies while sending, `webhooks:dispatch-due` finds
the delivery in the database and queues it again.

### No duplicate alerts

One event per state change, one delivery per event and endpoint (unique indexes), and an
atomic claim before sending, so two workers never send the same attempt. Delivery is **at
least once**: if a worker dies after the receiver accepted the request, it is sent again with
the same `X-Event-Id`, which the receiver uses to drop it.

### Request format

```
POST <endpoint url>
Content-Type: application/json
X-Signature:  hex( HMAC-SHA256(raw body, endpoint secret) )
X-Event-Id:   evt_01HZX...
X-Timestamp:  Unix time of this attempt

{"id":"evt_...","type":"alert.triggered","created_at":"...","tenant_id":12,
 "data":{"sensor_id":"fridge-01","rule_id":4,"alert_id":9,"value":9.4,"threshold":8,"reading_at":"..."}}
```

The body is stored once and reused byte for byte on every attempt. Receivers must verify the
signature over the raw body with a constant-time comparison
(see [`scripts/webhook-receiver.mjs`](scripts/webhook-receiver.mjs)).

### Retry policy

- 5 second timeout; any non-2xx status, redirect, timeout or connection error is a failure.
- 7 attempts: the first, then retries after 30, 60, 120, 240, 480 and 960 seconds.
- Retries are scheduled in the database (`next_attempt_at`), not by the queue, so they
  survive a Redis restart and are visible through the API.
- Every attempt is logged: event id, endpoint, status, response code, attempt number,
  duration and next retry time.
- After the last attempt the delivery is `failed`. An owner can re-send it, which starts a
  new cycle with the same event id.
- A delivery to a deactivated or deleted endpoint is `cancelled`.

### A slow endpoint does not delay others

1. At most 2 requests run against one endpoint at a time. Extra deliveries are postponed
   without using an attempt.
2. After 3 consecutive failures, an endpoint's deliveries move to `webhooks-slow`, which has
   its own worker. The next success moves it back.
3. Each attempt is cut off after 5 seconds, and webhook workers are separate from reading
   workers.

## Security

- Sensor API keys are shown once and stored as SHA-256 hashes (they are long random strings,
  so a slow password hash adds nothing and would prevent an indexed lookup). Keys can be rotated.
- Webhook secrets are encrypted at rest, returned only by the creation response, hidden from
  serialisation, never placed in job payloads and never logged.
- **SSRF:** only `http`/`https`, no credentials in the URL, every resolved IPv4 and IPv6
  address must be public. The check runs when saving and again before each attempt, the
  connection is pinned to the checked addresses (no DNS rebinding), redirects are not
  followed, proxies are disabled and response bodies are never stored.
  `WEBHOOK_ALLOW_PRIVATE_TARGETS` works only when `APP_ENV` is `local` or `testing`.
- Form Requests validate every input; only validated data reaches models; `tenant_id` is
  never mass assignable.
- Rate limits: readings per API key and per IP, login and registration per account and IP,
  dashboard per user.
- One error format without internal details. Dashboard tokens expire after 24 hours and are
  revoked when a user's password or role changes.

## Performance

- Ingestion does one indexed key lookup, one indexed sensor lookup and one queue push.
- Rule evaluation never loads reading history: each step is a `LIMIT 1` query on the
  `(sensor_id, recorded_at)` index. Value conditions are filtered while scanning that range,
  so the cost depends on the length of the current run, not on the total history.
- The latest reading and the offline deadline are stored on the sensor, so the status report
  and offline detection need no aggregate over readings.
- Lazy loading throws outside production (`AppServiceProvider`), lists use eager loading, and
  a test asserts that query counts do not grow with the number of rows.
- All lists are paginated. Readings and delivery logs, which grow without limit, use cursor
  pagination to avoid `COUNT(*)` and deep offsets.
- Main indexes: `readings (sensor_id, recorded_at)`, `alerts (tenant_id, state, started_at)`,
  `alerts (tenant_id, sensor_id, started_at)`,
  `webhook_delivery_attempts (tenant_id, webhook_endpoint_id, status, id)`,
  `webhook_deliveries (status, next_attempt_at)`, `sensors (offline_since, offline_due_at)`.

For production, run the API with PHP-FPM or Octane instead of `artisan serve`, supervise the
workers, and scale the `readings` and `webhooks` workers independently.

## Design decisions and trade-offs

| Decision | Why | Cost |
|---|---|---|
| Shared database with `tenant_id` | Simple to run and migrate; layered isolation | A very large tenant shares resources; partitioning or sharding would come later |
| One company per user | Matches the requirements, simpler checks | A person in two companies needs two accounts; login needs the company slug |
| One sensor API key per tenant | As specified | One leaked key affects all sensors; per-device keys would limit that |
| Readings are only queued in the request | Fastest ingestion | Until processed they exist only in Redis, so Redis needs append-only persistence and `noeviction` |
| Duration is confirmed by readings, not by a timer | Deterministic and correct with late data | With sparse readings the alert waits for the next one; a long silent gap does not break a run (offline detection covers silence) |
| Late data never retracts a notification | People may already have acted | History can differ from what a perfectly ordered replay would show |
| Editing a rule keeps an open alert open | No artificial recovery message | It resolves on the next reading that satisfies the new condition |
| Deleting a rule or sensor closes its alert silently | The value did not recover, so `alert.resolved` would be false | Receivers get no closing event |
| Events are not ordered across deliveries | A failing delivery must not block later ones | `alert.resolved` can arrive first; use `data.reading_at` and `alert_id` |
| Signature covers the body only | As specified | `X-Timestamp` is not signed; receivers should deduplicate by event id to resist replays |
| Offline state follows reading timestamps | Consistent with the rest of the system | A long queue backlog could report a false outage |
| New or reactivated endpoints get no past events | An event is fanned out when it happens | Past events cannot be replayed to them |
| Soft deletes for sensors, rules and endpoints | History and delivery logs remain readable | A deleted `sensor_id` stays reserved |
| No data retention job | Outside the scope | Readings and attempt logs need pruning or partitioning in production |

A reading job that still fails after 10 attempts is kept in `failed_jobs`
(`php artisan queue:retry all`). Monitor that table and the queue depth in production.

## API reference

All paths start with `/api`. Dashboard requests need `Authorization: Bearer <token>` and
`X-Tenant-ID`.

| Method | Path | Notes |
|---|---|---|
| POST | `auth/register` | `company_name, name, email, password, password_confirmation`; returns token and sensor API key |
| POST | `auth/login` | `company, email, password` |
| GET / POST | `auth/me`, `auth/logout` | token only |
| POST | `readings` | `X-Api-Key`; `sensor_id, value, timestamp`; returns 202 |
| POST | `tenant/api-key` | rotate the sensor key |
| CRUD | `users`, `users/{id}` | `name, email, password, role` |
| CRUD | `sensors`, `sensors/{id}` | `sensor_id, name, location, unit, offline_after_minutes` |
| GET | `sensors/status` | `?status=online\|offline` |
| GET | `sensors/{id}/readings` | `?from&to` |
| GET / POST | `sensors/{id}/rules` | `operator (> or <), threshold, duration_minutes` |
| GET / PATCH / DELETE | `rules/{id}` | |
| GET | `alerts`, `alerts/{id}` | `?from&to&sensor_id&state=alerting\|resolved` (range on start time) |
| CRUD | `webhook-endpoints`, `webhook-endpoints/{id}` | `url, secret?, events[], is_active` |
| GET | `deliveries`, `deliveries/{id}` | `?endpoint_id&status=pending\|sending\|delivered\|failed\|cancelled` |
| POST | `deliveries/{id}/resend` | |
| GET | `delivery-logs` | one row per attempt; `?endpoint_id&status=succeeded\|failed` |

Lists accept `per_page` (1 to 100, default 25).

```json
{ "data": [], "links": {}, "meta": {} }
{ "error": { "code": "validation_failed", "message": "The given data was invalid.", "details": {} } }
```

Status codes: 200, 201, 202, 204, 400, 401, 403, 404, 409, 422, 429, 500.

## Tests

```bash
php artisan test
```

The tests use the `cold_chain_testing` MySQL database; HTTP and DNS are faked. They cover
tenant isolation (HTTP, ingestion, jobs, database constraints), roles, alert state changes,
duplicates and out-of-order readings, webhook signing, backoff, resend, recovery, SSRF,
offline detection, reports and N+1 protection.
