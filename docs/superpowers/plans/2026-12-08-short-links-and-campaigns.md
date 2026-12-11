# Short Links and Campaigns Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A neat link `sniffpal.com/go/<name>` forwards to a SniffPal page with UTM tags, and Nova shows Clicks, Registered and Listings for every link and every campaign, split into regular posts and paid ads.

**Architecture:** Two tables, `campaigns` and `short_links`. One public route, `GET /go/{code?}`, calls one Action that finds the link, counts the tap and returns the tagged path; the controller answers 302. Nothing is added to `users`: Registered and Listings are Eloquent relations from a link (`users.utm_content = short_links.code`) and from a campaign (`users.utm_campaign = campaigns.tag`), read with `withCount`. Nova gets two resources under a new "Marketing" menu section.

**Tech Stack:** Laravel 13, Nova 5.10.1, Pest 5. MySQL in development, SQLite under test.

**Spec:** `docs/superpowers/specs/2026-12-08-short-links-and-campaigns-design.md`. Read it first; this plan argues from it.

## Global Constraints

- The registration code of 2026-11-28 is not changed: no edit to `ResolveRegistrationSource`, `RememberRegistrationSource`, `RegisterUser`, `CreateNewUser` or the `users` table.
- A tap never answers an error or a 429. Unknown name, counting failure, cap reached, bad stored destination: the visitor is still forwarded to a page on this site.
- A forward never leaves the site: every target is a path starting with one `/`.
- Robots get the same forward as people; they are only left out of the count.
- The click counter stores nothing about the visitor. The cap's hashed, expiring cache counter and the site's ordinary session row are the only traces; both are database rows where the cache and the sessions use the database driver.
- Link name and campaign tag: `^[a-z0-9]+(-[a-z0-9]+)*$`, 2 to 40 characters, unique in their table.
- Channels and their tags, exactly:

  | Case | Backing value | Label | `utm_source` | `utm_medium` |
  | --- | --- | --- | --- | --- |
  | `FacebookPage` | `facebook_page` | Facebook page | `facebook` | `page` |
  | `FacebookGroup` | `facebook_group` | Facebook group | `facebook` | `group` |
  | `FacebookAd` | `facebook_ad` | Facebook paid ad | `facebook` | `paid` |
  | `Instagram` | `instagram` | Instagram (bio, story) | `instagram` | `profile` |
  | `InstagramAd` | `instagram_ad` | Instagram paid ad | `instagram` | `paid` |
  | `WhatsApp` | `whatsapp` | WhatsApp | `whatsapp` | `broadcast` |

- A link is a paid ad when its medium is `paid`. Type labels: `Paid ad`, `Regular post`.
- Forward: HTTP 302, headers `Cache-Control: no-store` and `X-Robots-Tag: noindex`.
- Cap on counting: 10 a minute and 300 a day per address, limiter name `short-link-clicks`.
- No new Composer or npm dependency. No new base folder under `app/`.
- No change to the mobile app or `routes/api.php`.
- Read the `.ai/rules` file for every path you touch before editing (`.ai/rules/index.md` maps them). Read the `testing-best-practices` skill before writing tests.
- After PHP edits: `vendor/bin/pint --format agent <the paths you touched>` (explicit paths, not `--dirty`).
- Commit only this plan's files, by explicit path. End commit messages with `Co-Authored-By: Claude Fable 5.2 <noreply@anthropic.com>`. No push.

## Before Task 1 (owner's call)

`main` has uncommitted work (info pages, terms acceptance, media URL fix) and one of its files, `routes/web.php`, is edited by Task 2. Committing `routes/web.php` by path would carry those hunks into this branch. Either the owner commits that work on `main` first (recommended), or Task 2 stages only its own hunk with `git apply --cached` on a hand-made patch. Then:

```bash
git switch -c short-links
git add docs/superpowers/specs/2026-12-08-short-links-and-campaigns-design.md docs/superpowers/plans/2026-12-08-short-links-and-campaigns.md
git commit -m "docs: short links and campaigns design and plan"
```

## Review Focus

Inputs the spec implies but does not spell out; each has a test in the task named.

1. A link pasted with punctuation glued to it or cut short (`/go/launch.`, `/go/launch)`, `/go`, `/go/a/b`): home page, never a 404. — Task 2
2. Facebook's and Instagram's in-app browsers (user agent contains `FBAN/FBIOS`, `FB_IAB`, `Instagram`): these are people and must be counted; only preview robots are skipped. — Task 2
3. An array in the arriving address (`/go/launch?utm_source[]=x&a[]=1`): forwards, no 500. — Task 2
4. A stored destination that is not an on-site path (`//evil.example/x`, `https://evil.example`): forwards to the home page with the link's tags, never off-site. — Task 1
5. A name typed in Nova with capitals, spaces or Arabic letters (`Launch Dec`, `حملة`): refused at save, not silently changed. — Tasks 4, 5

---

### Task 1: Tables, models, channel list

**Files:**
- Create: `app/Enums/ShortLinkChannel.php`
- Create: `database/migrations/<timestamp>_create_campaigns_table.php`, `database/migrations/<timestamp>_create_short_links_table.php` (`php artisan make:migration … --no-interaction`, campaigns first)
- Create: `app/Models/Campaign.php`, `app/Models/ShortLink.php`, `database/factories/CampaignFactory.php`, `database/factories/ShortLinkFactory.php` (`php artisan make:model Campaign --factory --no-interaction`, same for `ShortLink`)
- Create: `app/Concerns/MarketingValidationRules.php`
- Modify: `app/Providers/AppServiceProvider.php` (`configureMorphMap()`: add `'campaign' => Campaign::class`, `'short_link' => ShortLink::class`; both become Nova resources, see `.ai/rules/providers.md`)
- Test: `tests/Unit/Enums/ShortLinkChannelTest.php`, `tests/Feature/Models/ShortLinkTest.php`

**Interfaces:**
- Produces:
  - `enum ShortLinkChannel: string implements \App\Contracts\HasLabel`, using `\App\Concerns\HasOptions`: `label(): string`, `source(): string`, `medium(): string`, `isPaid(): bool`, `typeLabel(): string`, `static paid(): array<int, self>`.
  - Table `campaigns`: `id`, `name` string, `tag` string(40) unique, timestamps.
  - Table `short_links`: `id`, `code` string(40) unique, `destination` string, `channel` string, `campaign_id` nullable FK to `campaigns` (`restrictOnDelete`, explicit `index`), `note` string nullable, `clicks` unsignedInteger default 0, timestamps.
  - `Campaign`: `#[Fillable(['name', 'tag'])]`; `shortLinks(): HasMany`.
  - `ShortLink`: `#[Fillable(['code', 'destination', 'channel', 'campaign_id', 'note'])]` (`clicks` stays out: the application owns it); `protected $attributes = ['clicks' => 0]`; casts `channel` to the enum and `clicks` to int; `campaign(): BelongsTo`;
    - `tags(): array<string, string>` — `utm_source`, `utm_medium`, then `utm_campaign` only when the link has a campaign, then `utm_content` = `code`, in that order.
    - `target(array $carried = []): string` — the site-relative path to forward to.
    - `shortUrl(): string` — `rtrim(config('app.url'), '/').'/go/'.$code`.
    - `taggedUrl(): string` — `rtrim(config('app.url'), '/').$this->target()`.
  - `trait MarketingValidationRules`: `tagRules(\Illuminate\Validation\Rules\Unique $unique): array` and `destinationRules(): array`.
  - Factories: `Campaign::factory()`, `ShortLink::factory()` with state `paid()` (channel `FacebookAd`). Default link: destination `/`, channel `FacebookPage`, no campaign. Generated `tag` / `code` = slug + `-` + `Str::lower(Str::random(6))`, which satisfies `tagRules()` (`.ai/rules/factories.md`).

- [ ] **Step 1: Failing tests**

`tests/Unit/Enums/ShortLinkChannelTest.php`: one dataset test over the six rows of the Global Constraints table asserting `label()`, `source()`, `medium()`; and

```php
test('a channel is a paid ad exactly when its medium is paid', function () {
    expect(ShortLinkChannel::paid())->toBe([ShortLinkChannel::FacebookAd, ShortLinkChannel::InstagramAd])
        ->and(ShortLinkChannel::FacebookAd->typeLabel())->toBe('Paid ad')
        ->and(ShortLinkChannel::WhatsApp->typeLabel())->toBe('Regular post');
});
```

`tests/Feature/Models/ShortLinkTest.php`:

```php
test('a campaign link forwards with all four tags', function () {
    $link = ShortLink::factory()->for(Campaign::factory()->create(['tag' => 'launch-dec']))
        ->create(['code' => 'launch', 'destination' => '/']);

    expect($link->target())->toBe('/?utm_source=facebook&utm_medium=page&utm_campaign=launch-dec&utm_content=launch');
});

test('a link with no campaign sends no campaign tag', function () {
    $link = ShortLink::factory()->create(['code' => 'tips-12', 'destination' => '/pets']);

    expect($link->target())->toBe('/pets?utm_source=facebook&utm_medium=page&utm_content=tips-12');
});

test('the destination keeps its own query and fragment, and the link tags replace its utm tags', function () {
    $link = ShortLink::factory()->create(['code' => 'tips-12', 'destination' => '/pets?type=adoption&utm_source=old#list']);

    expect($link->target())->toBe('/pets?type=adoption&utm_source=facebook&utm_medium=page&utm_content=tips-12#list');
});

test('what the visitor arrived with is carried, except utm tags, and the destination wins a clash', function () {
    $link = ShortLink::factory()->create(['code' => 'tips-12', 'destination' => '/pets?type=adoption']);

    expect($link->target(['fbclid' => 'abc', 'type' => 'sale', 'utm_source' => 'evil', 'utm_term' => 'x', 'utm_campaign' => 'y']))
        ->toBe('/pets?fbclid=abc&type=adoption&utm_source=facebook&utm_medium=page&utm_content=tips-12');
});

test('a stored destination that is not an on-site path forwards to the home page', function (string $destination) {
    $link = ShortLink::factory()->create(['code' => 'tips-12', 'destination' => $destination]);

    expect($link->target())->toBe('/?utm_source=facebook&utm_medium=page&utm_content=tips-12');
})->with(['//evil.example/x', 'https://evil.example', '/\\evil.example', 'pets', '/go/other']);

test('addresses shown to the owner are built on the main site, whatever host asked', function () {
    config(['app.url' => 'https://sniffpal.example/']);
    $link = ShortLink::factory()->create(['code' => 'launch', 'destination' => '/']);

    expect($link->shortUrl())->toBe('https://sniffpal.example/go/launch')
        ->and($link->taggedUrl())->toBe('https://sniffpal.example/?utm_source=facebook&utm_medium=page&utm_content=launch');
});

test('the form rules accept what the factories make and refuse the rest', function (string $field, string $value, bool $passes) {
    // Build a validator from tagRules(Rule::unique('short_links', 'code')) or destinationRules() and assert passes() === $passes.
})->with([
    ['tag', 'launch-dec', true], ['tag', 'a1', true],
    ['tag', 'a', false], ['tag', 'Launch', false], ['tag', 'launch dec', false], ['tag', 'حملة', false],
    ['tag', '-launch', false], ['tag', 'launch--dec', false], ['tag', str_repeat('a', 41), false],
    ['destination', '/', true], ['destination', '/pets?type=adoption', true], ['destination', '/pets/123', true],
    ['destination', 'pets', false], ['destination', '//evil.example', false], ['destination', 'https://evil.example', false],
    ['destination', '/\\evil.example', false], ['destination', '/go/other', false], ['destination', '/go', false],
    ['destination', '/'.str_repeat('a', 255), false],
]);
```

Also assert a duplicate `code` and a duplicate `tag` fail `tagRules()` with the matching `Rule::unique`.

- [ ] **Step 2: Run, expect failure**

Run: `php artisan test --compact tests/Unit/Enums/ShortLinkChannelTest.php tests/Feature/Models/ShortLinkTest.php`
Expected: FAIL, class `App\Enums\ShortLinkChannel` not found.

- [ ] **Step 3: Enum, migrations, models, factories, morph map**

Follow `.ai/rules/enums.md`, `.ai/rules/models.md`, `.ai/rules/migrations.md`, `.ai/rules/factories.md`; `app/Enums/TicketCategory.php` and `app/Models/Category.php` are the siblings to copy the shape from.

- [ ] **Step 4: `MarketingValidationRules`**

`tagRules($unique)` = `['required', 'string', 'min:2', 'max:40', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', $unique]`.
`destinationRules()` = `['required', 'string', 'max:255', 'regex:#^/(?![/\\\\])\S*$#', 'not_regex:#^/go(/|\?|$)#i']`.

- [ ] **Step 5: `ShortLink::target()`**

The one algorithm here that the tests do not fully determine:

1. If `destination` fails `destinationRules()`' two patterns, use `/`.
2. Split it with `parse_url` into path, query, fragment.
3. Query = `array_merge(carried without utm, destination's query without utm, $this->tags())`, where "utm" is `ResolveRegistrationSource::TAGS` (all five). `array_merge` gives the destination's value the win and keeps the first-seen position.
4. Return `path . '?' . http_build_query(query) . ('#'.fragment when there is one)`.

`target()` reads `$this->campaign`; callers eager-load it.

- [ ] **Step 6: Run, expect pass; then Pint**

Run: `php artisan test --compact tests/Unit/Enums/ShortLinkChannelTest.php tests/Feature/Models/ShortLinkTest.php`
Expected: PASS.

- [ ] **Step 7: Commit**

`git commit -m "feat(marketing): campaigns and short links tables, models and channel list"` with the files above by path.

---

### Task 2: The forward

**Files:**
- Create: `app/Actions/ShortLinks/FollowShortLink.php` (`php artisan make:class Actions/ShortLinks/FollowShortLink --no-interaction`)
- Create: `app/Http/Controllers/Web/ShortLinkController.php`
- Modify: `app/Providers/RateLimitServiceProvider.php` (`configureRateLimiters()` and its docblock, which carries one sizing paragraph per limiter)
- Modify: `routes/web.php` ("Public" section)
- Test: `tests/Feature/Http/Controllers/Web/ShortLinkControllerTest.php`

**Interfaces:**
- Consumes: `ShortLink::target(array $carried): string`, `ShortLink` model and factory (Task 1).
- Produces:
  - `FollowShortLink::handle(string $code, array $carried, ?string $userAgent, bool $counts): string` — the site-relative path to forward to. Unknown code: `/` plus the carried parameters without `utm_*`.
  - `ShortLinkController::show(Request $request, FollowShortLink $follow): RedirectResponse` (counted) and `uncounted(Request $request): RedirectResponse` (same forward, `$counts = false`; resolves the Action with `app()`), both through one private method. Not a second route.
  - Route `short-links.show`: `Route::get('go/{code?}', [ShortLinkController::class, 'show'])->where('code', '.*')->middleware('throttle:short-link-clicks')`.
  - Limiter `short-link-clicks`: `[Limit::perMinute(10)->by('minute:'.$key), Limit::perDay(300)->by('day:'.$key)]`, `$key = $this->unauthenticatedCallerKey($request)`, each with `->response(fn (Request $request) => app(ShortLinkController::class)->uncounted($request))`.

- [ ] **Step 1: Failing tests**

```php
const PHONE_CHROME = 'Mozilla/5.0 (Linux; Android 14; SM-A546B) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36';
const TAGGED_HOME  = '/?utm_source=facebook&utm_medium=page&utm_campaign=launch-dec&utm_content=launch';

beforeEach(function () {
    $this->link = ShortLink::factory()->for(Campaign::factory()->create(['tag' => 'launch-dec']))
        ->create(['code' => 'launch', 'destination' => '/']);
    $this->withHeader('User-Agent', PHONE_CHROME);
});

test('a tap forwards to the tagged page and is counted', function () {
    $this->get('/go/launch')
        ->assertStatus(302)
        ->assertRedirect(TAGGED_HOME)
        ->assertHeader('X-Robots-Tag', 'noindex');

    expect($this->link->fresh()->clicks)->toBe(1);
});
```

Further cases, one test each, same style:

| Test | Request | Asserts |
| --- | --- | --- |
| the forward is not cached | `GET /go/launch` | `Cache-Control` header contains `no-store` |
| the name is not case sensitive | `GET /go/LAUNCH` | redirect `TAGGED_HOME`, clicks 1 |
| what the visitor arrived with is carried | `GET /go/launch?fbclid=abc&utm_source=evil` | redirect `/?fbclid=abc&utm_source=facebook&utm_medium=page&utm_campaign=launch-dec&utm_content=launch` |
| an array in the address does not break the forward | `GET /go/launch?utm_source[]=x&a[]=1` | status 302, clicks 1 |
| an unknown or mangled name goes home (dataset: `/go/nope`, `/go/launch.`, `/go/launch)`, `/go`, `/go/a/b`) | `GET` each | redirect `/`, `ShortLink::sum('clicks')` is 0 |
| an unknown name still carries the click id | `GET /go/nope?fbclid=abc&utm_source=x` | redirect `/?fbclid=abc` |
| preview robots are forwarded and not counted (dataset: `facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)`, `meta-externalagent/1.1`, `WhatsApp/2.23.20.0 A`, `TelegramBot (like TwitterBot)`, `Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)`, `curl/8.5.0`, empty string) | `GET /go/launch` with that agent | redirect `TAGGED_HOME`, clicks 0 |
| in-app browsers are people (dataset: an iPhone agent containing `[FBAN/FBIOS;FBAV/489.0;…]`, an Android agent containing `FB_IAB/FB4A`, an agent containing `Instagram 359.0`) | `GET /go/launch` | clicks 1 |
| a HEAD request is forwarded and not counted | `HEAD /go/launch` | status 302, clicks 0 |
| a browser prefetch is forwarded and not counted (dataset: header `Sec-Purpose: prefetch;prerender`, header `Purpose: prefetch`, header `X-Purpose: preview` with a Facebook in-app agent, header `X-Moz: prefetch`) | `GET /go/launch` | redirect `TAGGED_HOME`, clicks 0 |
| past the cap a tap is forwarded and not counted | `GET /go/launch` eleven times | every response redirects to `TAGGED_HOME`; clicks 10 |
| a failing count never blocks the forward | `ShortLink::updating(fn () => throw new RuntimeException('database is down'))`, then `GET /go/launch` | redirect `TAGGED_HOME` |
| a tap does not age the link | set `updated_at` to a year ago, `GET /go/launch` | `updated_at` unchanged, clicks 1 |
| a signed-in member is counted too | `actingAs(User::factory()->create())`, `GET /go/launch` | clicks 1 |
| a tap followed by a registration saves the link on the new member | `GET /go/launch`, follow the redirect, register with the `registration_source` cookie that came back (the request shape and cookie handling are in `tests/Feature/Auth/RegistrationTest.php`) | new user has `utm_source` `facebook`, `utm_medium` `page`, `utm_campaign` `launch-dec`, `utm_content` `launch` |

- [ ] **Step 2: Run, expect failure**

Run: `php artisan test --compact tests/Feature/Http/Controllers/Web/ShortLinkControllerTest.php`
Expected: FAIL, 404 on `/go/launch`.

- [ ] **Step 3: `FollowShortLink`**

Looks the link up by `mb_strtolower($code)` with `campaign` eager-loaded. Counts when `$counts` is true and the agent is not a robot: `rescue(fn () => ShortLink::withoutTimestamps(fn () => $link->increment('clicks')))` (atomic, does not touch `updated_at`, and a throw is reported, not raised; `app/Actions/Pets/RecordPetView.php` documents why). An agent is a robot when it is null, empty, or matches, case-insensitively:

```
bot|crawl|spider|preview|facebookexternalhit|facebookcatalog|meta-external|whatsapp|slack|discord|skype|curl|wget|python-requests|headless
```

- [ ] **Step 4: Controller, limiter, route**

`$counts` in `show()` is: the method is GET, and neither the `Sec-Purpose` nor the `Purpose` header contains `prefetch`, the `X-Purpose` header does not contain `preview`, and `X-Moz` is not `prefetch`. The code comes from `$request->route('code')`. Answer with `redirect()->to($path, 302, ['Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex'])`.

The controller docblock records three decisions so they are not undone: no `$this->authorize()` (a short link belongs to no member; the Nova policy governs it on the admin guard), the GET writes on purpose (spec, "The forward"), and the cap answers with the forward, never 429.

The limiter's docblock paragraph states the sizing: a person taps a link once or twice; one address behind an Egyptian mobile carrier is shared by many people, so the ceiling limits what is counted and never what is served.

- [ ] **Step 5: Run, expect pass; then Pint**

Run: `php artisan test --compact tests/Feature/Http/Controllers/Web/ShortLinkControllerTest.php`
Expected: PASS. Also run `php artisan test --compact tests/Feature/Providers tests/Feature/SecurityBaselineTest.php tests/Feature/Http/Middleware`: these suites inspect every route's middleware and limiter and must stay green.

- [ ] **Step 6: Counterfactual (`.ai/rules/general.md`, "A test that passes against known-broken code")**

Remove `->response(...)` from the per-minute limit and re-run the cap test: it must fail with a 429. Restore it.

- [ ] **Step 7: Commit**

`git commit -m "feat(marketing): /go short links forward with campaign tags and count taps"`

---

### Task 3: Registered and Listings

**Files:**
- Modify: `app/Models/ShortLink.php`, `app/Models/Campaign.php`
- Test: `tests/Feature/Models/MarketingResultsTest.php`

**Interfaces:**
- Consumes: models and factories (Task 1).
- Produces:
  - `ShortLink::members(): HasMany` — `hasMany(User::class, 'utm_content', 'code')`.
  - `ShortLink::listings(): HasManyThrough` — `hasManyThrough(Pet::class, User::class, 'utm_content', 'user_id', 'code', 'id')`.
  - `ShortLink` scope `withResults()` — adds `registered_count` and `listings_count`.
  - `Campaign::members()` / `listings()` — the same two relations on `utm_campaign` / `tag`.
  - `Campaign` scope `withResults()` — adds `links_count`, `clicks_total`, `paid_clicks`, `registered_count`, `paid_registered_count`, `listings_count`, `paid_listings_count`. The two sums are null for a campaign with no links; readers cast to int.

- [ ] **Step 1: Failing test**

One fixture, built with factories:

| Who | `utm_content` | `utm_medium` | `utm_campaign` | Listings |
| --- | --- | --- | --- | --- |
| A | `launch` | `page` | `launch-dec` | 2, one of them deleted by its owner |
| B | `launch` | `page` | `launch-dec` | 0 |
| C | `ad-dog-1` | `paid` | `launch-dec` | 1 |
| D (tagged in Ads Manager, no short link) | `ads-manager-ad` | `paid` | `launch-dec` | 1 |
| E (account deleted) | `launch` | `page` | `launch-dec` | 1 |
| F | `tips-12` | `page` | none | 0 |
| G | none | none | none | 1 |

Links: `launch` (FacebookPage, campaign `launch-dec`, clicks 212), `ad-dog-1` (FacebookAd, campaign `launch-dec`, clicks 540), `tips-12` (FacebookPage, no campaign, clicks 48). Set `clicks` with `forceFill` or the factory.

```php
test('a link counts the members it brought and their listings', function () {
    seedMarketingResults();

    $rows = ShortLink::query()->withResults()->get()->keyBy('code');

    expect([$rows['launch']->registered_count, $rows['launch']->listings_count])->toBe([2, 2])
        ->and([$rows['ad-dog-1']->registered_count, $rows['ad-dog-1']->listings_count])->toBe([1, 1])
        ->and([$rows['tips-12']->registered_count, $rows['tips-12']->listings_count])->toBe([1, 0]);
});

test('a campaign totals its links and every member tagged with it, split by paid', function () {
    seedMarketingResults();

    $campaign = Campaign::query()->withResults()->sole();

    expect($campaign)
        ->links_count->toBe(2)
        ->registered_count->toBe(4)
        ->paid_registered_count->toBe(2)
        ->listings_count->toBe(4)
        ->paid_listings_count->toBe(2)
        ->and((int) $campaign->clicks_total)->toBe(752)
        ->and((int) $campaign->paid_clicks)->toBe(540);
});

test('a campaign with no links reads zero, not null', function () {
    $campaign = Campaign::factory()->create();

    expect((int) Campaign::query()->withResults()->find($campaign->id)->clicks_total)->toBe(0);
});
```

- [ ] **Step 2: Run, expect failure**

Run: `php artisan test --compact tests/Feature/Models/MarketingResultsTest.php`
Expected: FAIL, call to undefined method `withResults`.

- [ ] **Step 3: Relations and scopes**

`withCount` / `withSum` with aliases, no raw SQL. Listings count `withTrashed()` pets (a listing the owner deleted still counts, as in `App\Nova\Lenses\RegistrationSources`); the relations already leave out deleted accounts through `User`'s soft-delete scope. "Paid" is `users.utm_medium = 'paid'` for members and listings, and `channel` in `ShortLinkChannel::paid()` for clicks. Scopes use the `#[Scope]` attribute (`.ai/rules/models.md`).

- [ ] **Step 4: Run, expect pass; then Pint**

Run: `php artisan test --compact tests/Feature/Models/MarketingResultsTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

`git commit -m "feat(marketing): registered members and listings per link and per campaign"`

---

### Task 4: Nova — Campaigns

**Files:**
- Create: `app/Nova/Campaign.php`, `app/Nova/Policies/CampaignPolicy.php`, `app/Nova/Actions/DeleteCampaign.php`
- Modify: `tests/Pest.php` and `tests/Feature/Nova/RegistrationSourcesTest.php` (move the helpers `novaFilter()` and `novaRows()` to `tests/Pest.php` unchanged, so other Nova tests can use them)
- Test: `tests/Feature/Nova/CampaignTest.php`

**Interfaces:**
- Consumes: `Campaign` scope `withResults()` (Task 3), `MarketingValidationRules::tagRules()` (Task 1).
- Produces: Nova resource `App\Nova\Campaign` (URI key `campaigns`, `$group = 'Marketing'`, `$title = 'name'`), action `DeleteCampaign` with `$name = 'Delete Campaign'` (URI key `delete-campaign`).

Resource shape (siblings: `app/Nova/Category.php`, `CategoryPolicy`, `DeleteCategory`):

- `indexQuery()` and `detailQuery()` apply `withResults()`.
- Fields: `ID`; `Text Name` (`required|string|max:255`); `Text Tag` (`tagRules(Rule::unique('campaigns', 'tag'))`, `hideWhenUpdating()`, help: `Lower-case letters, digits and hyphens. Travels in every link of this campaign and cannot be changed later.`); read-only `Number` fields `Links`, `Clicks`, `Registered`, `Listings` (the totals); on the detail page a panel `Results by type` with three read-only `Text` fields `Regular posts`, `Paid ads`, `Total`, each formatted `%d clicks · %d registered · %d listings` (regular = total minus paid).
- Help on `Clicks`: `Taps, not people. Preview robots are left out.` Help on `Registered`: `Website registrations within 30 days of the tap. The last tagged link a person tapped gets the credit. App registrations are not counted.` Help on `Listings`: `Listings posted by those members, including ones they later deleted.`
- Policy: `viewAny`, `view`, `create`, `update`, `runDestructiveAction` true; `delete`, `restore`, `forceDelete` false.
- `DeleteCampaign`: refuses, naming the campaign, when it still has links (`Nothing was deleted. %s still has %d short link(s). Delete or keep those links first.`); otherwise deletes. One transaction for the selection, `catch (Throwable)` → `report()` + `ActionResponse::danger('Nothing was deleted. …rolled back. The failure has been logged.')` (`.ai/rules/nova-actions.md`).

- [ ] **Step 1: Failing tests**

Request shapes for Nova create, update and action calls are in `tests/Feature/Nova/UserTest.php` and `tests/Feature/Nova/Actions/`. Act as `Admin::factory()->create()` on the `admin` guard.

| Test | Asserts |
| --- | --- |
| the campaign list shows the totals | with Task 3's fixture: the row reads Links `2`, Clicks `752`, Registered `4`, Listings `4` |
| the campaign page splits regular posts and paid ads | detail fields: Regular posts `212 clicks · 2 registered · 2 listings`, Paid ads `540 clicks · 2 registered · 2 listings`, Total `752 clicks · 4 registered · 4 listings` |
| a tag must be lower-case letters, digits and hyphens (dataset `Launch Dec`, `حملة`, `a`, `launch--dec`) | create answers 422 with an error on `tag`; no row |
| a tag cannot be used twice | second create with the same tag: 422 on `tag` |
| a tag cannot be changed after creation | update sending `tag=other` and `name=New name`: name changes, tag does not |
| the built-in delete is off | `DELETE /nova-api/campaigns?resources[]=…` leaves the row |
| a campaign with links is not deleted | action answers a `danger` message containing the campaign's name; row and links remain |
| an empty campaign is deleted | action succeeds; row gone |
| a guest cannot reach it | index answers 401 or redirects to login, as the sibling Nova tests assert |

- [ ] **Step 2: Run, expect failure**

Run: `php artisan test --compact tests/Feature/Nova/CampaignTest.php tests/Feature/Nova/RegistrationSourcesTest.php`
Expected: CampaignTest FAIL (404 on `/nova-api/campaigns`); RegistrationSourcesTest PASS after the helper move.

- [ ] **Step 3: Resource, policy, action**

`use MarketingValidationRules` on the resource (`.ai/rules/nova.md`: rules come from the Concern, the unique rule's ignore id from `$request->resourceId`). `@extends \App\Nova\Resource<\App\Models\Campaign>` with the leading backslash. The action resolves nothing in its constructor.

- [ ] **Step 4: Run, expect pass; then Pint**

Run: `php artisan test --compact tests/Feature/Nova/CampaignTest.php tests/Feature/Nova/RegistrationSourcesTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

`git commit -m "feat(nova): campaigns with clicks, registered and listings by type"`

---

### Task 5: Nova — Short links and the Marketing menu

**Files:**
- Create: `app/Nova/ShortLink.php`, `app/Nova/Policies/ShortLinkPolicy.php`, `app/Nova/Actions/DeleteShortLink.php`, `app/Nova/Filters/ShortLinkChannelFilter.php`, `app/Nova/Filters/ShortLinkTypeFilter.php`
- Modify: `app/Nova/Campaign.php` (add `HasMany::make('Short links', 'shortLinks', ShortLink::class)`)
- Modify: `app/Providers/NovaServiceProvider.php` (`menu()` and its docblock: a section `Marketing`, icon `megaphone`, collapsable, items Campaigns then Short links, placed after Support and before Accounts)
- Test: `tests/Feature/Nova/ShortLinkTest.php`; add one case to `tests/Feature/Providers/NovaServiceProviderTest.php`

**Interfaces:**
- Consumes: `ShortLink` scope `withResults()`, `members()` (Task 3); `shortUrl()`, `taggedUrl()`, `MarketingValidationRules`, `ShortLinkChannel` (Task 1); `App\Nova\Campaign` (Task 4); `App\Nova\Filters\EnumFilter`.
- Produces: Nova resource `App\Nova\ShortLink` (URI key `short-links`, `$group = 'Marketing'`, `$title = 'code'`, `$with = ['campaign']`, `$search = ['code', 'note']`), action `DeleteShortLink` with `$name = 'Delete Short Link'` (URI key `delete-short-link`).

Resource shape:

- `indexQuery()` and `detailQuery()` apply `withResults()`.
- Fields, in this order:

  | Field | Attribute | Notes |
  | --- | --- | --- |
  | `ID` | | |
  | `Text Name` | `code` | `tagRules(Rule::unique('short_links', 'code'))`; `hideWhenUpdating()`; help `Lower-case letters, digits and hyphens. This is what people see after /go/. It cannot be changed or used again later.` |
  | `Text Short address` | `shortUrl()` | read-only, `copyable()` |
  | `Text Goes to` | `destination` | `destinationRules()`; help `A page on SniffPal, starting with /. Example: /pets?type=adoption` |
  | `Select Channel` | `channel` | options from `ShortLinkChannel::options()`, `displayUsingLabels()`, rules `required` + `Rule::enum(ShortLinkChannel::class)`; `hideWhenUpdating()`. `app/Nova/Ticket.php` shows the house way to bind a Select to an enum cast |
  | `Text Type` | `channel->typeLabel()` | read-only |
  | `BelongsTo Campaign` | `campaign` | `nullable()`, `filterable()`, `hideWhenUpdating()` |
  | `Number Clicks` | `clicks` | read-only, sortable; same help as Task 4 |
  | `Number Registered` | `registered_count` | read-only; same help as Task 4 |
  | `Number Listings` | `listings_count` | read-only; same help as Task 4 |
  | `Text Full tagged address` | `taggedUrl()` | detail only, read-only, `copyable()`; help `Use this in a paid ad if Meta refuses the short address. Registered and Listings still count; Clicks for that ad then come from Ads Manager.` |
  | `Text Note` | `note` | `nullable|string|max:255`, hidden from the index |

- Filters: `ShortLinkChannelFilter` (extends `EnumFilter`, column `channel`), `ShortLinkTypeFilter` (select; options `Regular post` => `regular`, `Paid ad` => `paid`; `whereIn` / `whereNotIn` `channel` over `ShortLinkChannel::paid()`).
- Policy: same as `CampaignPolicy`.
- `DeleteShortLink`: refuses, naming the link, when `clicks > 0` or it has any member counted `withTrashed()` (`Nothing was deleted. %s has been tapped or has brought members, so its name must stay taken.`); otherwise deletes. Same transaction and `catch` shape as `DeleteCampaign`.

- [ ] **Step 1: Failing tests**

| Test | Asserts |
| --- | --- |
| the list shows each link with its three numbers | Task 3's fixture: row `launch` reads Type `Regular post`, Clicks `212`, Registered `2`, Listings `2`; row `ad-dog-1` reads Type `Paid ad`, `540`, `1`, `1` |
| the short address is built on the main site | `config(['app.url' => 'https://sniffpal.example'])`: row `launch` reads Short address `https://sniffpal.example/go/launch` |
| the detail page offers the full tagged address | field reads `https://sniffpal.example/?utm_source=facebook&utm_medium=page&utm_campaign=launch-dec&utm_content=launch` |
| a name must be lower-case letters, digits and hyphens (dataset `Launch`, `launch dec`, `حملة`, `a`) | create: 422 on `code` |
| a name cannot be used twice | 422 on `code` |
| the destination must be a page on this site (dataset `pets`, `//evil.example`, `https://evil.example`, `/go/launch`) | create: 422 on `destination` |
| the channel must be one of the list | create with `channel=tiktok`: 422 on `channel` |
| a new link starts at zero whatever the form sends | create with an extra `clicks=999`: stored `clicks` is 0 |
| only the destination and the note can change | update sending new `code`, `channel`, `campaign`, `destination`, `note`: destination and note change; code, channel, campaign_id do not |
| the type filter separates paid ads from regular posts | `novaFilter(ShortLinkTypeFilter::class, 'paid')` lists `ad-dog-1` only; `'regular'` lists `launch` and `tips-12` |
| the built-in delete is off | row remains |
| a tapped link is not deleted | link with `clicks = 1`: `danger` message naming it; row remains |
| a link that brought a member is not deleted, even a deleted member | link with `clicks = 0` and one soft-deleted user whose `utm_content` is its code: `danger`; row remains |
| an unused link is deleted | row gone |
| a campaign page lists its links | campaign detail's related `short-links` index (`viaResource=campaigns`) returns its two links |
| the menu has a Marketing section (in `NovaServiceProviderTest`) | the serialised menu contains a section `Marketing` with items `Campaigns` and `Short Links` |

- [ ] **Step 2: Run, expect failure**

Run: `php artisan test --compact tests/Feature/Nova/ShortLinkTest.php`
Expected: FAIL (404 on `/nova-api/short-links`).

- [ ] **Step 3: Resource, policy, filters, action, menu**

- [ ] **Step 4: Run, expect pass; then Pint**

Run: `php artisan test --compact tests/Feature/Nova tests/Feature/Providers/NovaServiceProviderTest.php`
Expected: PASS.

- [ ] **Step 5: Whole-feature verification**

Run, and paste the outputs into the hand-over:

```bash
php artisan test --compact tests/Unit/Enums/ShortLinkChannelTest.php tests/Feature/Models tests/Feature/Http/Controllers/Web/ShortLinkControllerTest.php tests/Feature/Nova tests/Feature/Providers tests/Feature/SecurityBaselineTest.php tests/Feature/Auth/RegistrationTest.php
vendor/bin/phpstan analyse app/Enums/ShortLinkChannel.php app/Models/Campaign.php app/Models/ShortLink.php app/Concerns/MarketingValidationRules.php app/Actions/ShortLinks app/Http/Controllers/Web/ShortLinkController.php app/Providers/RateLimitServiceProvider.php app/Nova
git diff main --stat -- app/Actions/Users app/Http/Middleware/RememberRegistrationSource.php app/Actions/Fortify database/migrations/*users*
```

Expected: tests PASS, PHPStan 0 errors, and the last command prints nothing (the registration code is untouched).

Then by hand, signed in to Nova on the development site: create a campaign and a link, open the short address in a private window, and confirm the address bar shows the tags and the link's Clicks reads 1. This is the one check of the two Nova behaviours the plan could not verify from source: counts from `withCount` on a resource index, and the copy button on a computed field. If either fails, stop and report; do not work around it.

- [ ] **Step 6: Record what the next person must know, then commit**

With the Boost `record-rule` tool, two rules: glob `app/Http/Controllers/**`, "`/go/{code}` is a GET that writes on purpose" (why it cannot be a POST, why prefetch cannot reach it, what is not counted); glob `routes/**`, "`short-link-clicks` caps the count, not the response" (the `Limit::response()` forward and why a 429 is never acceptable there). Then `graphify update .`.

`git commit -m "feat(nova): short links with clicks, registered and listings, and the Marketing menu"`

After the commit, ask the owner to run the complete suite: `php artisan test --compact`.

---

## Not in this plan

- The two checks with the first real post and the first real ad (spec, "Paid ads and Meta" and "Regular posts on Facebook"). They need the live site and a Meta account.
- `php artisan migrate` on production, and deploying.
