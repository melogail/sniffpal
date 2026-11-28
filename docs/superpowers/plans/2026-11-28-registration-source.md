# Registration Source (UTM) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Every new user row records where the person came from, and one Nova report shows, per channel / campaign / ad, how many registered and how many of those posted a listing.

**Architecture:** A `web` middleware turns a tagged visit into an encrypted 30-day cookie. One Action, `ResolveRegistrationSource`, owns the clean-up and reads either the API's `utm_*` input or that cookie; `CreateNewUser` passes its answer to `RegisterUser`, which force-fills six non-fillable columns. Nova reads them through a panel, a filter and a grouped lens. The listing share menu tags its own links.

**Tech Stack:** Laravel 13, Fortify, Sanctum, Nova 5.10.1, Pest 5, Inertia v3 + Vue 3. MySQL in development, SQLite under test.

**Spec:** `docs/superpowers/specs/2026-11-28-registration-source-design.md` (approved by the owner 2026-11-28).

## Global Constraints

- Columns, all `string(255)` nullable, on `users`: `utm_source`, `utm_medium`, `utm_campaign`, `utm_content`, `utm_term`, `referrer_host`. No index.
- Cookie: name `registration_source`, lifetime 30 days (43200 minutes), encrypted (do not add it to `encryptCookies(except:)`), value = JSON object of the non-empty columns.
- Clean-up, the same everywhere: keep only the six known keys, drop anything that is not a string or is not valid UTF-8, trim, lower-case, cut to 255 characters, drop empty results.
- A bad value is dropped, never rejected: no validation rule may answer 422 for a `utm_*` field, and a damaged cookie registers the user with no source.
- The six columns stay out of `#[Fillable]` and are read-only in Nova: a stored source never changes after registration.
- No new Composer or npm dependency. No new base folder under `app/`.
- No change to the mobile app in this plan, on Android or on iPhone: the spec defers the Android install-source reader until the Play Store release, and the owner asked that nothing be done to one platform without the other.
- Work on branch `registration-source`, cut from `push-notifications`. Commit only this plan's files, by explicit path; the uncommitted avatar fix in the working tree is not part of it. No push.
- After PHP edits: `vendor/bin/pint --format agent <paths>`. After the last task: `graphify update .`.

## Review Focus

Inputs the spec implies but does not spell out; each has a test in the task named.

1. `?utm_source[]=x` (an array, not a string): the page loads and no cookie is written. — Task 2
2. A hand-made or damaged `registration_source` cookie: registration succeeds with all six columns null. — Task 3
3. A tag longer than 255 characters, on the website and on the API: cut to 255, registration succeeds, API answers 201. — Tasks 2, 3
4. A `Referer` from SniffPal's own host or a subdomain of it, or one that is not a URL: nothing is recorded. — Task 2
5. A tagged link opened by someone already signed in, and a tagged POST: no cookie. — Task 2

---

### Task 1: Columns and the model

**Files:**
- Create: `database/migrations/<timestamp>_add_registration_source_to_users_table.php` (`php artisan make:migration add_registration_source_to_users_table --table=users --no-interaction`)
- Modify: `app/Models/User.php` (the `@property` block only)
- Modify: `app/Actions/Users/RegisterUser.php`
- Test: `tests/Feature/Actions/Users/RegisterUserTest.php` (add to it if it exists, otherwise `php artisan make:test --pest Actions/Users/RegisterUserTest`)

**Interfaces:**
- Produces: `RegisterUser::handle(array $attributes, array $source = []): User` — `$source` is `array<string, string>` keyed by any of the six column names and is force-filled.

- [ ] **Step 1: Failing test**

```php
it('stores the registration source on the new user', function () {
    $user = app(RegisterUser::class)->handle(
        ['name' => 'Mona', 'email' => 'mona@example.com', 'password' => 'password'],
        ['utm_source' => 'facebook', 'utm_content' => 'ad-3'],
    );

    expect($user->fresh())
        ->utm_source->toBe('facebook')
        ->utm_content->toBe('ad-3')
        ->utm_medium->toBeNull();
});

it('refuses a registration source through mass assignment', function () {
    expect(fn () => User::factory()->create()->update(['utm_source' => 'x']))
        ->toThrow(MassAssignmentException::class);
});
```

- [ ] **Step 2:** Run `php artisan test --compact tests/Feature/Actions/Users/RegisterUserTest.php`; expect both to fail (unknown column).
- [ ] **Step 3:** Write the migration: the six columns after `locale`, `down()` drops them, docblock says why there is no index. Run `php artisan migrate --no-interaction`.
- [ ] **Step 4:** In `RegisterUser::handle()` replace `User::create($attributes)` with a new `User($attributes)` that is `forceFill($source)`-ed and saved, inside the existing retry loop. Add the six `@property string|null` lines to `User`.
- [ ] **Step 5:** Re-run the test file; expect PASS. Run `php artisan test --compact tests/Feature/Auth/RegistrationTest.php`; expect PASS.
- [ ] **Step 6:** Commit `feat(users): registration source columns on users`.

### Task 2: Remember a tagged visit in a cookie

**Files:**
- Create: `app/Actions/Users/ResolveRegistrationSource.php`
- Create: `app/Http/Middleware/RememberRegistrationSource.php`
- Modify: `bootstrap/app.php` (append to the `web` group, after `SetLocale`)
- Test: `tests/Feature/Http/Middleware/RememberRegistrationSourceTest.php`

**Interfaces:**
- Produces, on `ResolveRegistrationSource`:
  - `public const COOKIE = 'registration_source';`
  - `public const TAGS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'];`
  - `public function clean(array $values): array` — the Global Constraints clean-up; returns `array<string, string>`.
  - `public function fromVisit(Request $request): ?array` — the cookie payload this GET should write, or null. Rules, first match wins:
    1. any non-empty `utm_*` after `clean()` → those tags, plus `referrer_host` when the referrer is external;
    2. a non-empty string `fbclid` → `utm_source=facebook`, `utm_medium=untagged`; `gclid` → `google`, `untagged`; plus `referrer_host` when external;
    3. the request has no `registration_source` cookie and the referrer is external → `referrer_host` only;
    4. null.
  - Referrer host: `parse_url()` host of the `Referer` header, lower-cased, with one leading `www.`, `m.`, `l.` or `lm.` label removed. External means: not the request's host, not the `app.url` host, and not a subdomain of either (compared before the label is removed).
- `RememberRegistrationSource::handle()`: on a GET from a visitor with no `$request->user()`, queue the cookie (`Cookie::queue(COOKIE, json, 43200)`) when `fromVisit()` is not null. It never alters the response otherwise.

- [ ] **Step 1: Failing tests** (one `it()` each; `sourceCookie($response)` is a file-local helper returning the decoded cookie array or null):

| Visit | Expected cookie |
| --- | --- |
| `/?utm_source=Facebook&utm_medium= Paid &utm_campaign=Launch-Dec&utm_content=Ad-3` | `facebook`, `paid`, `launch-dec`, `ad-3` |
| same visit while already holding a cookie for `whatsapp` | replaced by `facebook` |
| `/?fbclid=abc` | `utm_source=facebook`, `utm_medium=untagged` |
| `/?gclid=abc` | `utm_source=google`, `utm_medium=untagged` |
| `/` with `Referer: https://l.facebook.com/l.php?u=x`, no cookie | `referrer_host=facebook.com` only |
| `/` with that `Referer` while holding a tagged cookie | no cookie written |
| `/` with `Referer` = the app's own URL, a subdomain of it, or `not a url` | no cookie written |
| `/` with nothing | no cookie written |
| `/?utm_source[]=x` | 200, no cookie written |
| `/?utm_campaign=` + 300 × `a` | campaign is 255 × `a` |
| tagged visit as a signed-in user | no cookie written |
| tagged `POST` to `route('login.store')` | no cookie written |

- [ ] **Step 2:** Run the file; expect every row to fail.
- [ ] **Step 3:** Write the Action and the middleware, register the middleware.
- [ ] **Step 4:** Run the file; expect PASS. Run `php artisan test --compact tests/Feature/Http/Middleware`; expect PASS.
- [ ] **Step 5:** Commit `feat(users): remember where a visitor came from for 30 days`.

### Task 3: Save the source at registration (website and API)

**Files:**
- Modify: `app/Actions/Users/ResolveRegistrationSource.php`
- Modify: `app/Actions/Fortify/CreateNewUser.php`
- Modify: `app/Http/Requests/Auth/RegisterRequest.php` (`accountInput()` also returns the five `TAGS`; `rules()` unchanged)
- Test: `tests/Feature/Auth/RegistrationTest.php`, `tests/Feature/Http/Controllers/Api/V1/AuthTest.php`

**Interfaces:**
- Consumes: Task 1 `RegisterUser::handle($attributes, $source)`, Task 2 `clean()`, `COOKIE`, `TAGS`.
- Produces: `ResolveRegistrationSource::handle(array $input, Request $request): array` — `clean()` of the `TAGS` found in `$input` when at least one survives; otherwise `clean()` of the JSON-decoded cookie (an undecodable or non-array cookie is `[]`). When the cookie was present it queues `Cookie::forget(COOKIE)`.
- `CreateNewUser` gets `ResolveRegistrationSource` by constructor injection and calls it with `$input` and `request()`.

- [ ] **Step 1: Failing tests**

Website (`RegistrationTest.php`):
  - visiting `/?utm_source=facebook&utm_campaign=launch&utm_content=ad-3`, then registering with the cookie that response set → the user row holds the three values, and the register response expires `registration_source` (`assertCookieExpired`).
  - registering with no cookie → all six columns null.
  - registering with `withCookie('registration_source', 'not json')` → user created, all six null.

API (`AuthTest.php`, inside `describe('register')`):
  - posting `utm_source=Google-Play`, `utm_medium=Organic` → 201 and the row holds `google-play`, `organic`.
  - posting `utm_source` as an array and `utm_campaign` of 300 characters → 201, `utm_source` null, `utm_campaign` 255 characters.
  - posting `referrer_host=evil.example` → 201, `referrer_host` null.

- [ ] **Step 2:** Run both files; expect the new tests to fail.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run both files; expect PASS.
- [ ] **Step 5:** Commit `feat(users): save the registration source with the new account`.

### Task 4: Nova — panel, filter and the report

**Files:**
- Create: `app/Nova/Lenses/RegistrationSources.php` (`php artisan nova:lens RegistrationSources --no-interaction`)
- Create: `app/Nova/Filters/RegistrationSourceFilter.php`, `app/Nova/Filters/RegisteredDateFilter.php`
- Modify: `app/Nova/User.php` (`fields()` gains a `Registration source` panel; `filters()`, `lenses()`)
- Test: `tests/Feature/Nova/RegistrationSourcesTest.php`

Read `.ai/rules/nova.md` and `.ai/rules/nova-policies.md` first.

**Decisions:**
- Panel: six `Text` fields, `exceptOnForms()`, `hideFromIndex()`.
- `RegistrationSourceFilter` (`select-filter`): options are the distinct `COALESCE(utm_source, referrer_host)` values of users plus `Direct or unknown`; the latter matches users where both are null.
- `RegisteredDateFilter` extends Nova's `DateFilter`, constructed with `'from'` or `'until'`; `name()` is `Registered from` / `Registered until`, `key()` is unique per bound, and it compares `users.created_at` by date, inclusive.
- Lens, uri key `registration-sources`, name `Registration sources`. One row per `COALESCE(utm_source, referrer_host)`, `utm_medium`, `utm_campaign`, `utm_content`. Columns: Source (null shows as `Direct or unknown`), Medium, Campaign, Ad, Registered (`COUNT(*)`), Posted (users for whom a `pets` row with their `user_id` exists, soft-deleted listings included), Posted % (whole number, `Posted / Registered`). Default order: Registered, highest first. Filters: the two `RegisteredDateFilter`s. `MIN(users.id) AS id` gives each row a key.
- A lens row is a group, not a user: the lens response must report `authorizedToView`, `authorizedToUpdate` and `authorizedToDelete` as false for every row. How is the builder's choice after reading the policies; if Nova 5.10.1 cannot do that for a lens, stop and report instead of shipping rows that open an arbitrary user.
- The lens help text says a listing purged by a moderator no longer counts as posted.
- The raw SQL must run on both MySQL and SQLite.

- [ ] **Step 1: Failing tests** (as an `Admin` on the `admin` guard, like `tests/Feature/Nova/UserTest.php`)
  - Fixture: 3 users `facebook / paid / launch / ad-3` (one with a live listing, one with only a soft-deleted listing, one with none), 1 user with only `referrer_host=google.com`, 2 users with no source (one with a listing), 1 soft-deleted user `facebook / paid / launch / ad-3`.
  - `GET /nova-api/users/lens/registration-sources` → three rows, in this order: `facebook, paid, launch, ad-3, 3, 2, 67%`; `Direct or unknown, 2, 1, 50%`; `google.com, 1, 0, 0%`. Every row has the three authorisation flags false.
  - with the `Registered from` filter set after two of the facebook users' `created_at` → the facebook row reads `1`.
  - `GET /nova-api/users/{id}` shows the six values; `PUT /nova-api/users/{id}` with `utm_source=changed` leaves the column unchanged.
  - the users index filtered by source `facebook` returns only those users; filtered by `Direct or unknown` returns only the two with no source.
- [ ] **Step 2:** Run the file; expect failures.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run the file; expect PASS. Run `php artisan test --compact tests/Feature/Nova`; expect PASS.
- [ ] **Step 5:** Run the lens query once against the development MySQL database (`php artisan tinker`, read-only) and confirm it executes; note the result in the commit body.
- [ ] **Step 6:** Commit `feat(nova): registration sources report, filter and user panel`.

### Task 5: Tag the share menu's links

**Files:**
- Modify: `resources/js/components/pets/card/PetCardShareMenu.vue`

Read `.ai/rules/js.md` first and activate the `inertia-vue-development` skill.

**Decisions:**
- Every destination shares the listing URL with `utm_source=<key>&utm_medium=share` appended, where the key is `facebook`, `x` or `whatsapp`; the copy-link action copies it with `utm_source=link`.
- Appended as a query string to `petUrl` (which is a bare path when there is no `document`), encoded after tagging.

- [ ] **Step 1:** Implement.
- [ ] **Step 2:** Run the project's type check and lint for the file (see `package.json` scripts); expect no new errors.
- [ ] **Step 3:** Verify the rendered `href`s in a browser by the recipe in `.ai/rules/js.md`; if the recipe cannot be run here, say so in the hand-over instead of claiming it.
- [ ] **Step 4:** Commit `feat(pets): share links say which network they were shared on`.

### Task 6: Whole-change verification

- [ ] `vendor/bin/pint --format agent` on every PHP file this plan touched.
- [ ] `vendor/bin/phpstan analyse` on the touched `app/` files; expect no new errors.
- [ ] `php artisan test --compact tests/Feature/Auth tests/Feature/Http tests/Feature/Nova tests/Feature/Actions/Users`; expect PASS.
- [ ] End to end on the development site: open `https://sniffpal.test/?utm_source=facebook&utm_medium=paid&utm_campaign=plan-check&utm_content=ad-1` in a fresh browser session with `curl -c/-b`, register a throwaway account only with the owner's leave (the project forbids creating models from tinker without approval; a real registration through the form is the same thing), otherwise stop at confirming the `registration_source` cookie is set.
- [ ] `graphify update .`
- [ ] One fresh reviewer reads the whole branch diff against the spec.
