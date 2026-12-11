# Launch checklist

Everything still needed to put Syntexis on a real domain. Nothing here is code —
each item is an external account, DNS entry, or human review.

## 1. Domain, DNS and TLS

- [ ] Register the production domain.
- [ ] Point the apex/`www` at the app and add an `app.` subdomain record for the
      application host.
- [ ] Issue TLS for **both** hosts — the session cookie spans them.
- [ ] Set in the production environment:
      `APP_URL`, `APP_DOMAIN=app.<domain>`, `MARKETING_DOMAIN=<domain>`,
      `SESSION_DOMAIN=.<domain>` (leading dot — without it, signing in does not
      survive the domain split).
- [ ] **Do not set `MARKETING_DOMAIN` without `APP_DOMAIN`.** Auth routes live on
      the app host only, so a marketing-only configuration leaves nowhere to log in.

## 2. Stripe

Published pricing is **Pro $19 / Pro Plus $29 / Apex $50** per month, defined in
`config/plans.php`. Stripe prices are immutable, so the old products cannot simply
be repriced:

- [ ] Create three products (or new prices on the existing products) at 19, 29 and
      50 USD/month.
- [ ] Set `STRIPE_PRICE_PRO`, `STRIPE_PRICE_PRO_PLUS`, `STRIPE_PRICE_APEX` to the
      new price IDs.
- [ ] Retire the old `$29`/`$99` prices so nothing can subscribe to them.
- [ ] Confirm `billingConfigured()` reports true (Settings → Billing should stop
      saying "Available once Stripe is configured").
- [ ] Verify **no organisation still has `plan = 'scale'`** — that key no longer
      exists, so such a row silently resolves to Free while still being billed:
      `select id, name, plan from organizations where plan = 'scale';`
- [ ] Point the Stripe webhook at `https://app.<domain>/stripe/webhook` and copy
      the signing secret into `STRIPE_WEBHOOK_SECRET`.

## 3. Mail

- [ ] Set `MAIL_*` for a real provider and configure SPF/DKIM so notifications are
      not filed as spam.
- [ ] Set `MAIL_TEAM_ADDRESS` to the inbox that should receive contact-form
      enquiries. Leads are stored in the `leads` table regardless, so an
      unconfigured inbox loses the notification, never the enquiry.
- [ ] Run `php artisan queue:work` (or a supervisor) — digest, lead and pipeline
      mail is queued.

## 4. Legal review

- [ ] **Have the Terms of Service reviewed by someone qualified.** The shipped copy
      is a template, marked "Draft — pending review" in the UI.
- [ ] **Have the Privacy Policy reviewed**, paying particular attention to the
      processor/controller split and the AI-processing section: the product sends
      excerpts of customer data to the configured AI provider.
- [ ] Remove the draft banner (`resources/js/Components/Landing/LegalPage.vue`) once
      both are approved.

## 5. Product surface

- [ ] Decide the Free-tier caps and make the in-app limit copy match. The landing
      page promises "free forever, no card" and does not state limits; the limits
      live in `config/plans.php` and are enforced per workspace.
- [ ] Seed or create the first workspace so the app domain is not empty on launch.

## 6. Verification before announcing

- [ ] `npm run build` succeeds.
- [ ] `php artisan test` is green.
- [ ] Visit the apex domain: landing page renders, the connector marquee scrolls,
      the hero animation settles, and the pinned features section pins.
- [ ] Sign up on the app host, then visit the apex domain — you should be bounced
      straight back to the app.
- [ ] Submit the contact form; confirm the row exists and the notification arrives.
- [ ] Open `/terms` and `/privacy` and read them.
