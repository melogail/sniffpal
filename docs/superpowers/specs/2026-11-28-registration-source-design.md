# Where registered users came from (UTM) — design

Date: 2026-11-28. Status: waiting for the owner's approval.

## Why

The Facebook page is live and the ads test starts on 22 December 2026. The owner
needs two answers, per channel and per ad:

1. How many people registered because of it?
2. How many of those went on to post a listing?

Google Analytics and Meta Ads Manager show clicks and sign-up events, but neither
can tie a campaign to what one specific user did afterwards. So the source of
each registration is stored on the user.

## Goals

- Every new user row records where the person came from: a tagged link (UTM), an
  untagged link from another site, or directly.
- The source survives for 30 days between the first visit and the registration.
- One Nova page answers both questions above without a database query.
- As few registrations as possible end up as "Direct or unknown" when they in
  fact came from social media.

## Not in scope

- Logging every tagged visit, or click-to-registration rates. Ads Manager and
  Google Analytics already show clicks.
- Reading the Play Store install source in the Android app. Deferred until the
  app is published; see "Mobile app".
- A source for iPhone app registrations. Apple offers no equivalent of the Play
  Store's install source.
- Telling app registrations apart from website ones. Worth revisiting once the
  app is public.
- Back-filling users who registered before this ships. They show as
  "Direct or unknown".

## Must never happen

- Registration fails or slows down because of a missing, damaged or oversized
  source value. A bad value is dropped; the user is still created.
- A user's stored source changes after they registered.
- Anything other than the five UTM tags and the referring site's host name is
  kept from the visitor's URL or headers.

## Approaches considered

| Approach | Trade-off | Verdict |
| --- | --- | --- |
| 1. Columns on `users`, shown on each user in Nova, with a filter by source | Smallest. "How many of them posted" needs counting by hand or a query | Part of the build, not enough alone |
| 2. The same, plus one report page in Nova | A little more work; answers both questions on one screen | **Chosen by the owner, 2026-11-28** |
| A separate table logging every tagged visit | Gives click-to-registration rates, which Ads Manager and Google Analytics already give | Rejected |
| Google Analytics only | Cannot tie a campaign to one user's listings; blocked by ad blockers | Rejected |

## Decisions

Made by the owner:

- Store the source on the `users` table.
- Keep it in a **cookie**, not the session, until the visitor registers.
- Option 2: a report page in Nova.
- The goal is fixed (the two questions under "Why"); the remaining choices were
  handed to Claude on 2026-11-28, with an invitation to improve on the request.

Made by Claude (each can be overruled):

- **Cookie lifetime: 30 days.** The session lasts 2 hours; someone who clicks an
  ad today and registers tomorrow would otherwise be recorded with no source.
- **Last tagged link wins.** A new visit with UTM tags replaces the cookie. This
  is how Google Analytics counts, so the two will agree.
- **An untagged link never replaces a tagged one.** The referring site is only
  recorded when no cookie exists yet.
- **Values are trimmed, lower-cased and cut to 255 characters**, so `Facebook`
  and `facebook` land in the same row of the report.
- **Facebook and Google click ids count as a source.** Facebook adds `fbclid`
  and Google Ads adds `gclid` to links people click. A visit with one of these
  and no UTM tags is recorded as source `facebook` or `google`, medium
  `untagged`. Without this, an untagged SniffPal link pasted into the Facebook
  group would often look like a direct visit, because Facebook's in-app browser
  does not reliably say where the visitor came from. The click id itself is not
  stored.
- **The site's own share buttons tag their links.** The share menu on a listing
  (Facebook, X, WhatsApp, copy link) adds `utm_source=<network>` and
  `utm_medium=share`. WhatsApp passes on no information at all about where a
  visitor came from, so this is the only way a WhatsApp share can ever show up
  in the report.
- **The report can be limited to a date range** of registration dates, so one
  campaign period or one week can be read on its own.
- **"Posted" means the user created at least one listing**, including listings
  the user later deleted or closed. A listing a moderator purged is erased from
  the database and no longer counts, so a user whose only listing was purged
  shows as not posted. The report says so in its help text.
- **Deleted accounts are left out of the report**, as they are everywhere else
  in Nova.
- **The Android part waits for the Play Store release.** See "Mobile app".
- **Social sign-in must save the source when it returns.** See "Saving at
  registration".

## How it works

```
visitor opens sniffpal …?utm_source=facebook&utm_campaign=launch&utm_content=ad-3
   └─ web middleware → cookie (30 days, encrypted)
visitor registers, now or within 30 days
   └─ registration reads the cookie → saved on the new user row → cookie removed
app registers through the API
   └─ optional utm_* fields on POST /auth/register → saved on the new user row
Nova → Users → "Registration sources" report
```

### 1. Database

Six nullable text columns on `users`: `utm_source`, `utm_medium`,
`utm_campaign`, `utm_content` (the specific ad), `utm_term`, and
`referrer_host` (for example `facebook.com`, when the link had no UTM tags).
All six empty means the person came directly, or registered before this shipped.

No index for now: the report reads the whole `users` table, which is small.

### 2. Capturing on the website

A middleware in the `web` group, on GET requests from visitors who are not
signed in. The first rule that matches applies:

1. The URL has at least one non-empty `utm_*` tag → write the cookie with the
   five tags (missing ones empty) and the referring host, replacing any earlier
   cookie.
2. The URL has `fbclid` or `gclid` → write the cookie with source `facebook` or
   `google` and medium `untagged`, replacing any earlier cookie.
3. No cookie yet, and the `Referer` header names another site (not SniffPal's
   own host or one of its subdomains) → write the cookie with the referring
   host only.
4. Otherwise do nothing.

The cookie is encrypted like every other cookie except `appearance` and
`locale`, so the browser cannot edit it.

### 3. Saving at registration

Website and app registrations already end in the same place:
`Actions\Fortify\CreateNewUser` → `Actions\Users\RegisterUser`. The source is
added there, once:

- **Website:** read from the cookie. After a successful registration the cookie
  is removed.
- **API (`POST /api/v1/auth/register`):** five optional fields, `utm_source` …
  `utm_term`, each a string of at most 255 characters. The same clean-up
  (trim, lower-case) applies. `referrer_host` is not accepted from the API.

Google/Facebook sign-in was removed on 2026-11-19 and created users through its
own action. It is not expected back before the ads test. **If it returns, it
must save the source from the same cookie**, or everyone who clicks a Facebook
ad and signs up with Facebook is recorded with no source. The clean-up and
cookie reading are therefore built as one shared piece that a second
registration path can call.

### 4. Reading it in Nova

- **On a user:** the six values, read-only, on the detail page.
- **On the users list:** a filter by source.
- **Report "Registration sources"** (a lens on Users), one row per
  source / medium / campaign / ad:

  ```
  Source     Medium     Campaign      Ad      Registered   Posted   Posted %
  facebook   paid       launch-dec    ad-3        42          9       21%
  facebook   group      link-back     —           17          6       35%
  whatsapp   share      —             —           11          5       45%
  facebook   untagged   —             —            8          1       13%
  Direct or unknown                               31          4       13%
  ```

  Sorted by Registered, highest first. A date-range filter limits it to users
  registered in that period. Untagged visits with no click id are grouped by the
  referring site in the Source column. The last row gathers users with no
  recorded source.

### 5. Share buttons

`resources/js/components/pets/card/PetCardShareMenu.vue` is the one place that
builds share links. Each destination gets its own tags on the listing URL:
`utm_source` = `facebook`, `x`, `whatsapp` or `link` (copy link), and
`utm_medium=share`.

### 6. Mobile app

- **Now:** the API accepts the five fields (section 3). Nothing changes in the
  app yet.
- **When the app is published on the Play Store:** the Android app reads the
  Play Store install source on first launch and sends it with the register
  call. This needs one new package, `android_play_install_referrer`, and can
  only be tested on a build installed from the Play Store. Two things to check
  then, neither verified today: the package's current API, and whether Meta's
  app-install ads pass the campaign as an encrypted value that needs a key from
  Meta to read.
- **iPhone:** nothing is sent.

Reason for waiting: the app's status file still lists store metadata and release
signing as open, so no tagged install can happen before the ads test, and code
that cannot be run cannot be shown to work.

## Tagging links (the owner's part)

The report is only as good as the tags on the links. One fixed scheme:

| Where the link is posted | `utm_source` | `utm_medium` | `utm_campaign` | `utm_content` |
| --- | --- | --- | --- | --- |
| Paid Facebook / Instagram ad | `facebook` / `instagram` | `paid` | campaign name | ad name |
| Post on the SniffPal page | `facebook` | `page` | topic of the post | — |
| Post in the SniffPal group | `facebook` | `group` | topic of the post | — |
| WhatsApp broadcast or status | `whatsapp` | `broadcast` | topic | — |

For paid ads, Meta Ads Manager can fill the names in by itself: in the ad's
"URL parameters" field, `utm_campaign={{campaign.name}}` and
`utm_content={{ad.name}}` are replaced with the real names for every ad. This is
from Claude's knowledge of Ads Manager and was not re-checked on 2026-11-28; the
field offers these placeholders in a list when the ad is built.

## Left to the builder

- Names of the middleware, the cookie and the shared helper.
- Whether the six columns are fillable or force-filled, following
  `.ai/rules/models.md`.
- How the report is built. A Nova lens with a grouped query is the intended
  shape; confirm on Nova 5.10 that grouped rows render, sort and filter by date
  correctly before relying on it. If they do not, a small custom Nova page
  showing the same table is the fallback.
- Where the filter's list of sources comes from.
- Tests for every decision above, per `.ai/rules/tests.md`.
- The work goes on its own branch, not on `push-notifications`.

## Open, for the owner, not blocking

- The privacy policy should mention the 30-day cookie that remembers which link
  a visitor came from.
