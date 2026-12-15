# Merged Auth Panel — Login + Register with mode switch

Date: 2026-12-16
Status: approved (approach + design approved in conversation; mode-reactive panel chosen)

## Intent

Login and register are two nearly identical screens; separate pages duplicate markup and let the designs drift (which already happened). One shared auth experience with a client-side mode switch replaces them.

## Goals

- One component renders both modes; `/login` and `/register` keep existing Breeze routes, controllers, and props.
- Toggling mode animates client-side: no server round-trip.
- Login inherits the new register design; the quarantined uiverse glass layout is dropped for these two pages.

## Non-goals

- Migrating ForgotPassword / ResetPassword / ConfirmPassword / VerifyEmail (still on GuestLayout; separate follow-up).
- Changing any backend auth behavior.

## Approaches considered

1. **Shared component, local mode state** (chosen): toggle swaps forms client-side; `history.replaceState` keeps `/login` ↔ `/register` in the address bar; each form posts to its own endpoint. Fastest UX, zero backend changes, tests untouched.
2. Two routes sharing a component, toggling via Inertia visit: URL always accurate, but each switch is a server round-trip — janky for what should feel instant. Rejected.
3. Single submit form that detects intent: magical, error-prone. Rejected.

## Design

- `resources/js/Components/Auth/AuthPanel.vue`: white form column (flex-1) + dark brand panel (w-2/3, hidden below `lg`), per the approved register design.
- Segmented toggle (Sign in / Create account) with sliding pill indicator sits above the active form.
- Forms cross-slide horizontally (~180ms, fade + translateX), `mode="out-in"`; disabled under `prefers-reduced-motion`.
- **Mode-reactive panel**: headline/lede swap per mode with a crossfade (login: welcome-back copy; register: "Fuse every system…"); logo + stats stay constant.
- Mode derived from route name on mount; toggle calls `history.replaceState` and updates the document title via `<Head>`.
- `Login.vue` / `Register.vue` become thin wrappers passing `initialMode` plus their existing props (`canResetPassword`, `status`).
- Form logic unchanged: two `useForm` instances posting to `route('login')` / `route('register')`.

## Left to the builder

- Exact animation timings; panel copy for the login mode; test coverage for the mode switch (vitest, jsdom).
