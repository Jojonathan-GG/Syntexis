# Multi-gateway billing — Midtrans (ID, recurring) + NOWPayments (crypto) — design

Date: 2026-12-16
Status: approved (approach + crypto renewal-by-invoice confirmed in conversation)

## Intent

Accept Indonesian payment methods (QRIS, virtual accounts, GoPay/OVO/DANA, cards) and crypto in test/sandbox mode, as **recurring** billing, alongside the existing Stripe Cashier setup.

## Goals

- Same three plans (Pro / Pro Plus / Apex) purchasable through three providers: Stripe (cards, USD), Midtrans (ID methods, IDR, true auto-debit recurring), NOWPayments (crypto, renewal-by-invoice).
- Entitlement resolution stays centralized in `PlanService::current()`.
- All sandbox/test mode; no real money anywhere.

## Non-goals

- Real-money production setup, KYC, Indonesian entity requirements.
- Replacing or refactoring Cashier/Stripe.
- Per-provider pricing pages (same plans, provider-converted prices).

## Approaches considered

1. **Gateway-agnostic local subscription records next to Cashier** (chosen): new `gateway_subscriptions` table; `PlanService::current()` checks Stripe first, then gateway rows. Cashier untouched.
2. Replace Cashier with Midtrans: discards working Stripe code; rejected.
3. One-time purchases: user explicitly wants recurring; rejected.

## Design

### Data

`gateway_subscriptions`: `organization_id`, `provider` (`midtrans`|`nowpayments`), `plan_key`, `status` (`pending`|`active`|`canceling`|`canceled`|`past_due`|`expired`), `provider_subscription_id` (Midtrans), `provider_order_id` (latest Midtrans order / NOWPayments invoice), `period_ends_at`. One row per organization per provider attempt; latest row wins in `current()`.

### Entitlement

`PlanService::current()` (after the Stripe check): gateway row is entitled while `status` ∈ {`active`, `canceling`} and `period_ends_at > now`. Crypto renewals update `period_ends_at` (+30 days from `max(now, period_ends_at)`); a lapsed crypto row that gets renewed simply re-activates its row.

### Midtrans (recurring, sandbox)

- Config via env: `MIDTRANS_SERVER_KEY`, `MIDTRANS_CLIENT_KEY`, `MIDTRANS_IS_SANDBOX=true`. Called directly over the Laravel HTTP client (no third-party plugin — their PHP package lags framework majors; direct REST is stable and dependency-free).
- IDR prices: new `idr_monthly` per plan in `config/plans.php` (pro 199000, pro_plus 299000, apex 599000).
- Checkout: create pending row + **Snap transaction** with `credit_card.save_token=true` → redirect to Snap.
- Webhook `POST /webhooks/midtrans` (outside CSRF): verify SHA-512 signature (`order_id+status_code+gross_amount+server_key`); on `capture`/`settlement` with a saved token and no Midtrans subscription yet: create the **Midtrans Subscription** (monthly, `start_date` = next period, `credit_card_token`) → status `active`, `period_ends_at` = +30 days. `deny`/`cancel`/`expire` → `canceled`/`expired`; failed recurring charge → `past_due`.
- Midtrans Subscription status webhooks keep `status`/`period_ends_at` current.

### NOWPayments (crypto, renewal-by-invoice)

- Config via env: `NOWPAYMENTS_API_KEY`, `NOWPAYMENTS_IPN_SECRET`, `NOWPAYMENTS_IS_SANDBOX=true`; sandbox base `https://api-sandbox.nowpayments.io/v1`.
- Checkout: create/reuse a pending row + create an **invoice** (USD price, order id, success/cancel/IPN callbacks) → redirect.
- IPN `POST /webhooks/nowpayments`: verify HMAC-SHA512 of sorted JSON with the IPN secret; `finished` → status `active`, `period_ends_at` extended +30 days. Crypto renewals are **manual by design**: reminder email near expiry, fresh invoice link in the billing tab.

### Checkout UX

- `POST /billing/checkout` gains `provider` (`stripe` default | `midtrans` | `crypto`). Pricing tiers and the Profile billing tab get a provider segmented control; the billing tab also shows gateway subscription state (status, period end, cancel button, renewal invoice link for crypto).
- Cancel: sets `canceling` (Midtrans subscription deactivated via API; crypto just stops reminding) — entitlement runs until `period_ends_at`.

### Testing

- Webhook signature verification (valid/invalid), Midtrans settlement → active + subscription creation (Http::fake), IPN `finished` → period extension, entitlement resolution per status, checkout provider routing, cancel semantics. Stripe Cashier tests untouched.

## Left to the builder

- Exact order-id formats, log/audit phrasing, reminder-mail timing (weekly digest reuse acceptable), minor Snap payload details within the documented schema.
