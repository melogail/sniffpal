---
paths:
  - 'routes/**'
---

# Routes

## Every mutating route carries a throttle; content-edits is the default home
As of the rate-limit sweep, every write route in routes/web.php and routes/settings.php carries a named limiter except `profile.destroy` (still open, flagged). Do not add a mutating route without one, and do not write "deliberately not throttled" — that comment is what the next person reuses to justify removing a limiter. The `pets.update` block used to argue ownership (PetPolicy) was ceiling enough; it is not — ownership bounds how many rows a caller touches, not how much CPU and disk one owned row can be made to burn.

Where a new route goes: single-row update/destroy/toggle on a row the caller owns -> `throttle:content-edits` (30/min, shared on purpose, no sizing decision to make). Inbox housekeeping the client fires rather than the user (read cursors, mark-all, clear-all) -> `inbox-actions` (60/min). Anything that stores an image or runs a medialibrary conversion -> `pet-listings` / `pet-listing-edits` / `profile-updates`, because with no queue worker the conversions run inside the request. Public unauthenticated write -> IP-keyed limiter (`locale-switches`), never rateLimitKey(), which silently degrades to the IP and hides the decision.

## Correction: profile.destroy is throttled now — no write route is left uncapped
The section above says every write route carries a named limiter "except `profile.destroy` (still open, flagged)". That exception is closed. `DELETE settings/profile` now carries `throttle:account-deletions` (10/min + 20/hour, keyed by `rateLimitKey()`), with the rationale block above the group in `routes/settings.php` and the sizing argument in `RateLimitServiceProvider::configureRateLimiters()`.

Read the routing rule as unconditional now: **there is no uncapped mutating route in this application.** Adding one without a limiter is a regression, not a continuation of a known gap.

Why it is its own family rather than `content-edits`: it can only succeed once, it runs nine pipeline steps in one transaction across nine tables plus media files off disk (no filesystem rollback), and its `current_password` rule is a `Hash::check` oracle. Generous ceiling because the legitimate use is one request per account lifetime — what is bounded is a client retrying a *failing* delete.

## notifications.read stays on content-edits; read-all is the reason, not "who fires it"
Settled: `notifications.read` keeps `throttle:content-edits` (30/min). It is the odd member of that family — the only route in it fired once *per row in a list* rather than once per item page, and its two siblings `notifications.read-all` / `notifications.destroy-all` sit on `inbox-actions` at 60. Clearing a 20-row bell one row at a time spends two thirds of a bucket shared with comment, review, message and pet edits.

Do not defend the placement on a "who fires it / a person clicks that row" axis — that argument does not distinguish it from `conversations.read`, which is on `inbox-actions`. The argument that actually holds: `read-all` is the pressure valve. A user facing a full bell has a one-request way through, so per-row clicking is a preference, not the only path. If `read-all` ever leaves the UI, move `notifications.read` to `inbox-actions` with its siblings.

Also: `content-edits` is bounded to rows the caller owns by a **policy for nine of its ten routes**; `notifications.read` is bounded by the owning relation instead (no policy — someone else's id is a 404 from `firstOrFail()`, not a 403). Do not write "every one is bounded by a policy".

## The notifications.read correction is folded into routes/web.php now
Closes the trailing note on "notifications.read stays on content-edits; read-all is the reason" above — the comment block over the notifications group in routes/web.php no longer carries the old "who fires it" wording. Read that section as fully applied, not as outstanding work.

The block now states: `read` stays on `content-edits` (30/min) because `read-all` on `inbox-actions` is the pressure valve that makes per-row marking a preference rather than the only path; the revisit trigger is that if `read-all` ever leaves the UI, `read` moves to `inbox-actions` with its siblings; and the "a person clicks that row" argument is named as rejected, because it does not distinguish `read` from `conversations.read`.

General point worth keeping: when a rationale is corrected, rewrite the copy in the code, do not append beside it. A stale justification sitting next to a corrected one is how the correction gets reverted — this is the second instance this phase, after the `ConversationNotPermitted` contract.

## routes/api.php mirrors routes/web.php: same limiter, same guard split, JSON-only difference
The mobile API (`/api/v1`, Sanctum bearer tokens, consumed by the Flutter app in `/home/asciisd/mobile-apps/sniffpal`) is a second route file over the same Actions, Form Requests, policies and resources — not a second application. When a vertical changes in `routes/web.php`, change it in `routes/api.php` in the same commit: the same named limiter on the mutating route, the same `auth`/`verified` split (here `auth:sanctum`), the same `whereNumber` constraints and enum bindings. Every route is named `api.v1.*` and no controller method is registered at two URIs. Two limiters exist only for the API — `verification-notifications` and `password-changes` — and live in `RateLimitServiceProvider::configureRateLimiters()` like every other one; there is still no `api` limiter and `throttleApi()` must not be enabled. The `api` middleware group (bootstrap/app.php) prepends `UseSanctumGuard` (so `$request->user()` resolves the token bearer on public reads too) and appends `EnsureAccountIsActive` and `SetLocale` (which reads the `X-Locale` header there); `HandleAppearance` and `HandleInertiaRequests` are deliberately absent. Recorded 2026-09-13.

## Nova answers on its own host (NOVA_DOMAIN, NOVA_PATH=/); tests keep the path form
`config('nova.domain')` is `nova.<app host>` with `nova.path` `/`, so `/nova/*` 404s on the app host. The 99 hard-coded `/nova…` and `/nova-api/…` URLs in tests still work because `phpunit.xml` nulls `NOVA_DOMAIN` and restores `NOVA_PATH=/nova`; do not add host-prefixed Nova URLs to tests.

Two things this depends on: `SESSION_DOMAIN` must be the parent domain (`.sniffpal.test`) or the admin session set on the Nova host never reaches `docs.<host>`; and Nova's guest redirect is the bare path `/login`, so `routes/docs.php` registers `docs.login` on the docs host to forward it to `route('nova.pages.login')` before the catch-all can swallow it. The `nova*` carve-out in the catch-all is only live when the domain is unset (the test suite).

Branding lives in `config/nova.php` `brand` (the app ramp as `r, g, b`, 950 = `--foreground`) and `public/brand/sniffpal-logo.svg`. Nova inlines that SVG into the DOM and serves `Nova::style()` sheets to signed-in admins only, so the dark-mode rule for the near-black "Sniff" wordmark is a `<style>` inside the SVG, keyed on `.dark`.

## `short-link-clicks` caps the count, not the response
The `short-link-clicks` limiter (10 a minute, 300 a day per address) answers with the same 302 forward, uncounted, through `Limit::response()` — never a 429. A person tapping a link in a post must always land on the site, and many Egyptian mobile users share one address behind their carrier. The response closure lives in `RateLimitServiceProvider`, not the route file, so `route:cache` keeps working. Do not replace it with plain `throttle:` middleware. Recorded 2026-12-08.
