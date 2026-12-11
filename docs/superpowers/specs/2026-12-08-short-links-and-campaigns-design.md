# Short links and campaigns — design

Date: 2026-12-08. Status: waiting for the owner's approval.

## Why

Since 2026-11-28 the site records where each new member came from, but only when
the link they tapped carried UTM tags. A tagged link is long and ugly in a post:

`sniffpal.com/?utm_source=facebook&utm_medium=page&utm_campaign=launch-dec`

The owner wants to write a neat link instead, `sniffpal.com/go/launch`, and to
see for every link and every campaign three numbers in Nova:

1. how many times it was tapped,
2. how many people registered because of it,
3. how many listings those people posted.

This holds for regular posts and for paid ads alike.

## **Goals**

- A short link on the site's own domain that forwards to a SniffPal page with
  the right UTM tags attached.
- Links are made and read in Nova, with no developer involved.
- A link can stand alone (a regular daily post) or sit under a campaign.
- Each link is labelled with where it is posted; the label says whether it is a
  regular post or a paid ad.
- Clicks, Registered and Listings are shown per link and totalled per campaign,
  with the campaign total also split into regular posts and paid ads.
- The registration code that shipped on 2026-11-28 is not changed.

## Not in scope

- A row per click, unique visitors, or where in the world a tap came from. One
  counter per link is kept, nothing about the visitor.
- Links to other websites.
- Expiry dates, QR codes, campaign budgets or dates.
- Typing UTM tags by hand on a link. The channel list fills them.
- A date range on these numbers. They are all-time; the existing
  "Registration sources" report already filters by date.
- Registrations made in the mobile app. The app sends no source yet (see the
  2026-11-28 design, "Mobile app"), so a person who taps a link and then
  registers in the app adds a click and nothing else.
- Any change to the mobile app or the API.

## Must never happen

- A visitor who taps a short link gets an error page or a "too many requests"
  page. Whatever goes wrong (unknown name, counting fails, too many taps from
  one address), the visitor still lands on the site.
- A short link sends anybody to another website.
- Meta's or anybody's robot is sent somewhere different from a person. Robots
  are left out of the count only; they get the same forward. Showing a reviewer
  something different is what Meta calls cloaking.
- Two links share a short name, or a short name is used again for a different
  post after people have tapped it. The numbers of the two would mix.
- Anything about the visitor is stored by the forward: no IP address, no browser
  name, no cookie of its own.

## Approaches considered

How does the site know which link a new member came from?

| Approach | Trade-off | Verdict |
| --- | --- | --- |
| 1. The link's short name travels as the `utm_content` tag. Counting is matching that tag on `users` | Nothing in registration changes. A short name must not be reused | **Chosen.** Claude's pick; the owner handed the how to Claude and agreed the resulting screens on 2026-12-08 |
| 2. Save the link's id on the member (new column, cookie carries the id) | Exact even when a name is reused, but reopens the registration code that shipped last week, for a problem a "no reuse" rule already prevents | Rejected |
| 3. An outside shortener (Bitly and the like) | Clicks would live there and registrations in Nova: never one screen. Link is not on the site's domain | Rejected |

Build inside the site, not a package: it is one table of links, one of
campaigns, and one forwarding route.

## Decisions

Made by the owner (2026-12-08):

- Both kinds exist: links for regular posts and links under a campaign.
- A campaign is a named group. It can hold regular posts and paid ads together;
  the label on each link tells them apart in Nova.
- Each link and each campaign shows Clicks, Registered and Listings.
- Paid ads are included.
- Check first whether Meta accepts a forwarding link in a paid ad. Done; see
  "Paid ads and Meta".

Made by Claude (each can be overruled):

- **The short address is `/go/<name>`.** Nothing else on the site uses `/go`.
- **The name is typed by the owner**: lower-case English letters, digits and
  hyphens, 2 to 40 characters, unique. `/go/Launch` and `/go/launch` are the
  same link. Lower case because the site lower-cases every tag before saving it
  (`ResolveRegistrationSource::clean()`), and the name has to equal its saved
  form to be matched.
- **The channel is picked from a fixed list** and fills source and medium, so a
  typo cannot split the report:

  | Channel | `utm_source` | `utm_medium` | Type |
  | --- | --- | --- | --- |
  | Facebook page | `facebook` | `page` | regular post |
  | Facebook group | `facebook` | `group` | regular post |
  | Facebook paid ad | `facebook` | `paid` | paid ad |
  | Instagram (bio, story) | `instagram` | `profile` | regular post |
  | Instagram paid ad | `instagram` | `paid` | paid ad |
  | WhatsApp | `whatsapp` | `broadcast` | regular post |

  The first three and WhatsApp follow the scheme the owner approved on
  2026-11-28. `instagram` / `profile` is new. "Type" is not stored: a link is a
  paid ad when its medium is `paid`.
- **The other two tags**: `utm_campaign` is the campaign's tag, or absent for a
  link with no campaign; `utm_content` is the link's short name.
- **A campaign has a name and a tag.** The name is free text for people ("Launch,
  December"). The tag (`launch-dec`) follows the same rules as a link's short
  name and is what travels in `utm_campaign`.
- **Where a link goes** is a path on this site that starts with one `/`, for
  example `/`, `/pets?type=adoption` or `/pets/123`. A full address, `//`, or a
  backslash is refused when the link is saved.
- **What can change later**: a link's destination and its note. Its short name,
  channel and campaign are fixed once saved, and so is a campaign's tag. Changing
  any of them would cut the link off from the members it already brought. A
  campaign's name can change.
- **A note on each link**, optional free text, to remember which post it is on.
- **Deleting**: a link can be deleted only while it has no clicks and no
  registered members; a campaign only while it has no links. This is what keeps
  a used name from coming back. Built the house way, see "Left to the builder".
- **A destination under `/go` is refused** when the link is saved, so a link
  cannot point at itself or at another short link and loop.
- **A destination that is not a valid on-site path at tap time** (bad data that
  got past the form) forwards to the home page with the link's tags.
- **An unknown short name forwards to the home page**, with no tags and no
  count. Anything else in the arriving address (`fbclid`) is still carried over,
  so a mistyped link posted on Facebook is still recorded as coming from
  Facebook; arriving `utm_*` tags are dropped.
- **Tags the link does not set are dropped**: an arriving `utm_campaign` on a
  link with no campaign, and any `utm_term`.
- **When the destination and the arriving address both carry the same
  parameter**, the destination's value wins.
- **"No registered members" in the delete rule counts deleted accounts too.**
  Their saved tag is still in the database, so the name is not free.
- **Robots are not counted.** Facebook, WhatsApp and others open a link once to
  build the preview card.
- **Counting is capped per address; forwarding is not.** Past the cap a tap is
  forwarded and not counted. See "The forward".
- **Members who are signed in** add a click when they tap. They never add a
  registration.
- **Numbers leave out deleted accounts**, as everywhere else in Nova, and count
  listings the member later deleted, as the "Registration sources" report does.
- **New Nova menu section "Marketing"** with Campaigns and Short links.

## How it works

```
post text:  sniffpal.com/go/launch
   └─ GET /go/launch
        ├─ link found, not a robot, under the cap → clicks + 1
        └─ 302 → /?utm_source=facebook&utm_medium=page&utm_campaign=launch-dec&utm_content=launch
             └─ existing middleware remembers the tags for 30 days   (unchanged)
visitor registers → tags saved on the new user                       (unchanged)
Nova → Marketing → Short links / Campaigns: counts users and their listings by tag
```

### 1. Data

Two new tables.

- **Campaigns**: name, tag (unique).
- **Short links**: short name (unique), destination path, channel, campaign
  (optional), note (optional), clicks (whole number, starts at 0).

No column is added to `users`.

### 2. The forward

A public GET route, `/go/{name}`, on the main site.

1. Look the link up by the lower-cased name. Not found → forward to the home
   page; stop.
2. Add one to the link's clicks, unless the request comes from a known robot or
   the per-address cap is reached. The addition is a single atomic update. If it
   fails, the forward still happens.
3. Forward (HTTP 302, and marked not to be cached) to the destination path on
   this site with four tags added: source and medium from the channel, campaign
   from the campaign's tag when there is one, content = the short name.
   - Anything else in the address the visitor arrived with is carried over.
     Facebook adds `fbclid`; dropping it would break Meta's own measuring.
   - The link's tags win over any `utm_*` already in the destination or in the
     arriving address.

Why 302 and not 301: browsers remember a 301, so later taps would skip the site
(no count) and a changed destination would be ignored.

Why a cap: this is a public address that writes to the database, and
`.ai/rules/routes.md` requires every such route to carry a named, IP-keyed
limit. Here the limit guards the counter, not the response. Many Egyptian mobile
users share one address behind their carrier, so refusing the request would turn
real ad taps into error pages.

The cap needs to recognise an address for a short while. It keeps a hashed
counter in the cache that expires by itself. The click counter itself keeps
nothing about the visitor. Where the cache or the sessions use the database
driver (as on the development site), that hashed counter and the visitor's
ordinary session row (address and browser, written for every page view on the
site, not only this one) are rows in the database; both expire by themselves.

`.ai/rules/controllers.md` says a GET never writes, because Inertia prefetches
links on hover. This forward is a recorded exception, like the listing view
counter: the write is the whole purpose, it cannot move to a POST (the visitor
arrives from another site), and no link inside the app points at `/go/…`, so
nothing prefetches it. Taps announced by a browser as a prefetch, and HEAD
requests, are forwarded and not counted. A prefetch is a request whose
`Sec-Purpose` or `Purpose` header contains `prefetch`, whose `X-Purpose` header
contains `preview` (what Facebook's in-app browser is reported to send when a
post scrolls into view; third-party reports, not Meta's documentation), or
whose `X-Moz` header is `prefetch`.

The existing `RememberRegistrationSource` middleware also runs on `/go/…`. For
a known link that is harmless: whatever it remembers there is replaced a moment
later by the tagged page the visitor is forwarded to (a tagged link always
wins). For an unknown name the forward goes to the untagged home page, so UTM
tags in the arriving address stay remembered, exactly as they would after
opening `/?utm_content=…` directly; nobody gains a new ability.

### 3. Counting members and listings

Nothing new is stored. The numbers are read from `users` and `pets`:

- **A link's Registered**: members whose saved `utm_content` equals the link's
  short name.
- **A link's Listings**: listings belonging to those members.
- **A campaign's Registered and Listings**: the same, for members whose saved
  `utm_campaign` equals the campaign's tag.
- **A campaign's Clicks**: the sum of its links' clicks.
- **The split by type**: members by their saved medium (`paid` or not); clicks
  by the link's channel.

A campaign's Registered can be higher than the sum of its links. That is
intended: an ad tagged directly in Ads Manager with the campaign's tag (no short
link) still counts toward the campaign.

Limits that Nova must state. They go on the help of a panel on the detail
page, because Nova shows a field's own help only on forms and these fields are
never on a form:

- Clicks are taps, not people.
- Registered counts website registrations within 30 days of the tap, and the
  last tagged link a person tapped gets the credit.
- App registrations are not counted.

### 4. Nova

```
Marketing ▸ Short links
Name      Short address            Goes to   Channel           Type          Campaign     Clicks  Registered  Listings
tips-12   sniffpal.com/go/tips-12  /pets     Facebook page     regular post  —              48        3          1
launch    sniffpal.com/go/launch   /         Facebook page     regular post  launch-dec    212       18          7
ad-dog-1  sniffpal.com/go/ad-dog-1 /         Facebook paid ad  paid ad       launch-dec    540       15          2

Marketing ▸ Campaigns ▸ launch-dec
                 Clicks  Registered  Listings
Regular posts      273       27         12
Paid ads           540       15          2
Total              813       42         14
+ the list of its links, as above
```

- The short address is shown in full and can be copied with one click.
- Each link also shows its **full tagged address**, copyable. It is the fallback
  for paid ads below.
- Filters on Short links: by type (regular post / paid ad), by channel, by
  campaign.
- Clicks, Registered and Listings are read-only everywhere.

## Paid ads and Meta

Checked on 2026-12-08 by web search. Meta's own policy pages did not load for
the checking tool (they answered "not found"), so the wording below comes from
search results quoting Meta and from third-party summaries, not from a full
read of the policy.

- **No rule was found against a link that forwards within the same site.** What
  Meta's rules describe as banned is different: showing Meta's reviewers one
  page and people another (cloaking), a page that "automatically redirects users
  to a substantially different domain", and limiting Meta's access to the
  destination page. A `/go/…` link forwards everybody, robots included, to the
  same page on the same domain.
- **No statement was found that says it is allowed**, either. One vendor of
  tracking software reports ad disapprovals with redirect links; that concerns
  third-party tracking domains and could not be confirmed for a same-site link.
- **A setting that would bypass the link.** Ads Manager has "Optimize website
  destination" (under the ad's Advantage+ creative and destination settings),
  which lets Meta send a tap to a different page of the site than the one
  entered. With it on, those taps skip the short link: no click is counted and
  no tags arrive. It has to be off for every ad that uses a short link. The menu
  names come from third-party guides and were not seen on an official Meta page.

So: build for it, and prove it with the first real ad before relying on it.

**The owner's check with the first ad** (5 minutes): put the short link in the
ad's website address, turn "Optimize website destination" off, publish. The ad
passes review, a tap from the ad lands on the site, and the link's Clicks goes
up by one.

**If Meta refuses the short link**: paste the link's full tagged address into
the ad instead. Registered and Listings still count, for the link and for the
campaign, because they are matched on the tags. Only Clicks for that ad then
comes from Ads Manager.

## Regular posts on Facebook: one thing to confirm

The site declares each page's address without tags (`og:url` in
`resources/views/app.blade.php`). It is not confirmed whether Facebook, after
reading that, sends taps on a post to the short link or straight to the declared
address. Outside shorteners count taps from Facebook posts, which suggests the
short link is used (Claude's knowledge, not re-checked).

**The owner's check with the first post**: publish one post with a short link,
tap it from a phone, and see the link's Clicks go up and the tags in the address
bar. If the tap skips the short link, come back to this design before building
on the numbers; nothing here should be worked around in the first build.

## Left to the builder

- Names of the tables, models, enum, controller, route and limiter; the cap's
  numbers; the list of robot user agents.
- How Nova reads the three numbers (sub-selects on the index query are the
  intended shape, as `App\Nova\Lenses\RegistrationSources` does). `users` has no
  index on the tag columns; the table is small today. Follow
  `.ai/rules/migrations.md` on whether to add one.
- How the campaign page shows the split by type (fields, a panel or a metric).
- The delete rule, built the house way: policy `delete` false, a
  `DestructiveAction` with a guard that answers in a sentence
  (`.ai/rules/nova-policies.md`; `CategoryPolicy` + `DeleteCategory` is the
  model).
- Where the validation rules live, per `.ai/rules/nova.md`.
- Nova runs on its own host (`nova.<site>`, `.ai/rules/routes.md`). The short
  address and the full tagged address shown in Nova must be built on the main
  site's address, not on the host of the Nova request.
- Whether `/go/…` needs to be kept out of search engines and the sitemap.
- Factories for the two models, and tests for every decision above, per
  `.ai/rules/models.md`, `.ai/rules/factories.md` and `.ai/rules/tests.md`.
- The work goes on its own branch.

## Open, for the owner, not blocking

- The two checks above, with the first post and the first ad.
- The mobile app does not claim `sniffpal.com` links today. If it ever does,
  `/go/…` must stay with the browser, or taps would open the app and nothing
  would be counted.
