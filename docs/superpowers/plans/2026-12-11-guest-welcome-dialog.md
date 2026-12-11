# Guest Welcome Dialog Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A guest sees one playful, animated welcome dialog the first time they open a public page, in English or Arabic, with a link to register.

**Architecture:** One client-only Vue component built on the existing `ui/dialog`, mounted once in `PublicLayout`. A local-storage key remembers that it was shown. Motion is CSS keyframes registered in the Tailwind theme. No backend change.

**Tech Stack:** Vue 3 `<script setup lang="ts">`, Inertia v3, reka-ui dialog wrappers in `resources/js/components/ui/dialog`, Tailwind v4, `@lucide/vue`, Pest (catalogue parity test only).

**Spec:** `docs/superpowers/specs/2026-12-11-guest-welcome-dialog-design.md`

## Global Constraints

- Branch: stay on `short-links`. It already changes `lang/en.json` and `resources/js/layouts/PublicLayout.vue`, the two files this work also edits, so a branch from `main` would conflict.
- No new dependency (npm or composer). No backend code.
- Local-storage key is exactly `sniffpal.welcome_seen`, value `'1'`.
- Open delay is exactly 1500 ms after mount.
- Every `window`, `document` or `localStorage` read sits inside `onMounted` or a callback it starts; nothing at module level (`.ai/rules/js.md`, the SSR section).
- Style tokens only: `bg-gradient-wash`, `bg-primary`, `text-primary`, `text-muted-foreground`, `font-serif`. No literal `violet-*` or `fuchsia-*` classes. One `variant="default"` button; the other is `variant="secondary"`.
- Every animation class is prefixed `motion-safe:` so `prefers-reduced-motion: reduce` gets none.
- Copy lives under `welcome.*` in both `lang/en.json` and `lang/ar.json`, with the exact strings in Task 1.
- Read `.ai/rules/js.md` and `.ai/rules/lang.md` before editing; activate the `inertia-vue-development` and `tailwindcss-development` skills for Task 2.

## Review Focus

1. Local storage blocked or throwing (private mode, strict settings): the dialog does not open and no error reaches the console. Without storage it cannot be remembered, and a pop-up on every page load is the anti-goal.
2. Visitor leaves the public layout (taps Log in) within the 1.5 seconds: the timer is cleared, the dialog never opens over the next page, and the key is not written.
3. Signed-in member with no key in storage: never sees the dialog.
4. Arabic (RTL) at 320 px wide: the whole dialog fits or scrolls inside the viewport, and both buttons are reachable.
5. Reduced motion on: the dialog opens with no bounce, wiggle or floating paws.

Each of these is pinned by a check in Task 2, Step 5.

---

### Task 1: Welcome copy in both catalogues

**Files:**
- Modify: `lang/en.json` (append after `"info.contact_link"`)
- Modify: `lang/ar.json` (append after `"info.contact_link"`)
- Test: `tests/Feature/TranslationCatalogueParityTest.php` (existing, unchanged)

**Interfaces:**
- Produces: the translation keys below, read in Task 2 through `useTranslations().t`.

- [ ] **Step 1: Add the keys to `lang/en.json`**

```json
    "welcome.title": "Welcome to SniffPal!",
    "welcome.body": "We have just launched and we are building this community together with you. It is early days, so every listing, like and message counts.",
    "welcome.point_pets": "Adopt, buy or find a mate for your pet",
    "welcome.point_free": "Free to browse and free to post",
    "welcome.point_feedback": "Tell us what is missing, we read every message",
    "welcome.joke_1": "Warning: may cause a sudden urge to adopt.",
    "welcome.joke_2": "No cats were consulted about this pop-up. They would have said no.",
    "welcome.joke_3": "A dog reviewed this page. Verdict: needs more treats.",
    "welcome.join": "Join the pack",
    "welcome.dismiss": "Just sniffing around"
```

- [ ] **Step 2: Add the same keys to `lang/ar.json`**

```json
    "welcome.title": "أهلاً بك في SniffPal!",
    "welcome.body": "انطلقنا للتو ونبني هذا المجتمع معك. ما زلنا في البداية، لذلك كل إعلان وكل إعجاب وكل رسالة تصنع فرقاً.",
    "welcome.point_pets": "تبنَّ أو اشترِ أو ابحث عن شريك تزاوج لحيوانك الأليف",
    "welcome.point_free": "التصفح مجاني والنشر مجاني",
    "welcome.point_feedback": "أخبرنا بما ينقصنا، فنحن نقرأ كل رسالة",
    "welcome.joke_1": "تحذير: قد يسبب رغبة مفاجئة في التبني.",
    "welcome.joke_2": "لم نستشر أي قطة بخصوص هذه النافذة. كانت سترفض.",
    "welcome.joke_3": "كلب راجع هذه الصفحة. الحكم: تحتاج إلى مكافآت أكثر.",
    "welcome.join": "انضم إلى العائلة",
    "welcome.dismiss": "أتجول فقط"
```

- [ ] **Step 3: Run the parity test**

Run: `php artisan test --compact tests/Feature/TranslationCatalogueParityTest.php`
Expected: all pass (both files parse, same key set, no duplicates).

- [ ] **Step 4: Commit**

```bash
git add lang/en.json lang/ar.json docs/superpowers/specs/2026-12-11-guest-welcome-dialog-design.md docs/superpowers/plans/2026-12-11-guest-welcome-dialog.md
git commit -m "feat(welcome): add the guest welcome copy in English and Arabic"
```

---

### Task 2: The dialog, its motion, and the mount

**Files:**
- Create: `resources/js/components/shell/WelcomeDialog.vue`
- Modify: `resources/css/app.css` (inside the existing `@theme inline` block)
- Modify: `resources/js/layouts/PublicLayout.vue` (import and render `<WelcomeDialog />` after `<PublicFooter />`)

**Interfaces:**
- Consumes: the `welcome.*` keys from Task 1; `Dialog`, `DialogContent`, `DialogHeader`, `DialogTitle`, `DialogDescription`, `DialogFooter`, `DialogClose` from `@/components/ui/dialog`; `Button` from `@/components/ui/button`; `AppLogoIcon` from `@/components/AppLogoIcon.vue`; `register` from `@/routes`; `PawPrint` from `@lucide/vue`.
- Produces: `WelcomeDialog.vue`, no props, no emits.

- [ ] **Step 1: Register three animations in `resources/css/app.css`**

Inside `@theme inline`, add `--animate-welcome-pop`, `--animate-welcome-wiggle` and `--animate-welcome-float`, each with its `@keyframes` nested in the same block (Tailwind v4 then generates `animate-welcome-pop` and so on):

- `welcome-pop`: 0.6 s, runs once, scale 0 → 1.15 → 1 with a small rotation, for the mark's entrance.
- `welcome-wiggle`: 0.5 s, runs once, rotate −8° ↔ 8°, used on hover.
- `welcome-float`: 3 s, infinite, translateY 0 → −14 px and opacity 0.25 → 0.6 and back, for the paw prints.

- [ ] **Step 2: Write `WelcomeDialog.vue`**

Behaviour (the script):

- `const open = ref(false)` and `const jokeKey = ref('welcome.joke_1')`.
- `onMounted`: return if `usePage().props.auth.user` is not null. Read `localStorage.getItem('sniffpal.welcome_seen')` inside `try`; on a throw or a non-null value, return. Otherwise start `setTimeout(..., 1500)`.
- When the timer fires: write `localStorage.setItem('sniffpal.welcome_seen', '1')` inside `try` (on a throw, return without opening), set `jokeKey` to one of `welcome.joke_1..3` at random, set `open` to true.
- `onBeforeUnmount`: `clearTimeout` the timer.
- A docblock at the top of the script, in the style of `LaunchNotice.vue`, saying what it is, why the key is written on open, and why storage failure means "do not show".

Markup (single root `<Dialog v-model:open="open">`):

- `<DialogContent class="max-h-[calc(100dvh-2rem)] overflow-y-auto sm:max-w-md">`.
- A header band: `bg-gradient-wash`, rounded, centred, `relative overflow-hidden`, holding four `<PawPrint aria-hidden="true">` icons absolutely placed at different corners with `text-primary/40 motion-safe:animate-welcome-float` and staggered `[animation-delay:...]`, and the mark `<AppLogoIcon class="size-20 motion-safe:animate-welcome-pop motion-safe:hover:animate-welcome-wiggle" aria-hidden="true" />`.
- `<DialogHeader>` with `<DialogTitle class="font-serif text-2xl">` = `welcome.title` and `<DialogDescription>` = `welcome.body`.
- A `<ul>` of the three points, each with a small `PawPrint` in `text-primary` as the bullet (`aria-hidden`).
- The joke: `<p class="text-muted-foreground text-center text-sm italic">{{ t(jokeKey) }}</p>`.
- `<DialogFooter>`: `<Button as-child><Link :href="register()">` = `welcome.join`, and `<DialogClose as-child><Button variant="secondary">` = `welcome.dismiss`.
- Use logical utilities (`ps-`, `pe-`, `text-start`) so the layout mirrors under `dir="rtl"`.

- [ ] **Step 3: Mount it in `PublicLayout.vue`**

Import `WelcomeDialog` from `@/components/shell/WelcomeDialog.vue` and render `<WelcomeDialog />` after `<PublicFooter />`. Add one sentence to the layout's docblock saying the welcome dialog lives here so every public page carries it and the auth pages do not.

- [ ] **Step 4: Static checks**

Run: `npm run types:check`
Expected: exits 0.

Run: `npm run build:ssr`
Expected: exits 0 (the component compiles for the server bundle too).

- [ ] **Step 5: Browser checks against `https://sniffpal.test`**

Use the built assets from Step 4 (if `public/hot` exists a dev server is serving instead; that is fine). In a browser:

| # | Setup | Expected |
| - | ----- | -------- |
| 1 | Guest, `localStorage.removeItem('sniffpal.welcome_seen')`, load `/` | No dialog at first; it opens after about 1.5 s with the mark bouncing in and paws floating; `localStorage.getItem('sniffpal.welcome_seen') === '1'` |
| 2 | Reload `/` | No dialog after 3 s |
| 3 | Clear the key, load a pet page | Dialog opens there too |
| 4 | Clear the key, load `/`, click "Log in" within 1 s | Login page shows, no dialog after 3 s, key still absent |
| 5 | Signed in, key cleared, load `/` | No dialog after 3 s |
| 6 | Guest, key cleared, switch language to Arabic, load `/` | Arabic copy, layout mirrored, no raw `welcome.` key on screen |
| 7 | Guest, key cleared, viewport 320 px wide | Whole dialog reachable by scrolling inside it; both buttons visible |
| 8 | Guest, key cleared, reduced motion emulated | Dialog opens; computed `animation-name` of the mark and paws is `none` |
| 9 | Guest, key cleared, `Storage.prototype.getItem` made to throw before load | No dialog, no console error |
| 10 | Click "Join the pack" | Lands on the register page |
| 11 | Console during all of the above | No errors or Vue warnings from `WelcomeDialog` |

Record which rows were run and which were not.

- [ ] **Step 6: Commit**

```bash
git add resources/js/components/shell/WelcomeDialog.vue resources/css/app.css resources/js/layouts/PublicLayout.vue
git commit -m "feat(welcome): greet first-time guests with an animated welcome dialog"
```

- [ ] **Step 7: Refresh the knowledge graph**

Run: `graphify update .`
