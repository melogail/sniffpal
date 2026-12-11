# Guest welcome dialog: design

Date: 2026-12-11. Size: a small change. Approved by Mohamed on 2026-12-11.

## Intent

A visitor who is not signed in gets one playful welcome the first time they
open SniffPal. It says the site launched recently and that the community is
being built together with its users, tells them what they can do here, and
invites them to register.

## Goals, non-goals, anti-goals

- Goals: shown once per browser to guests; catchy, animated and funny; English
  and Arabic; one clear action (register) and one easy way out.
- Non-goals: the founding-badge count (the home feed's `LaunchNotice` already
  carries it and only the home page has the number), any server-side record of
  who saw it, analytics events.
- Anti-goals: a pop-up that returns on every visit; one that hides the listing
  a visitor tapped from a Facebook post before they have seen it; invented
  numbers or claims; motion forced on people who asked for reduced motion.

## Approaches

1. **A client-side component in `PublicLayout`, remembered in local storage
   (picked).** One Vue component built on the existing `ui/dialog`, CSS
   keyframes for the motion, one local-storage key. It covers every public
   page, needs no backend and no new dependency.
2. A server-set cookie and a shared Inertia prop. Rejected: backend code and a
   test surface for something the browser can remember itself, and a dialog
   rendered on the server would flash before hydration.
3. A confetti or Lottie library for the animation. Rejected: a new dependency
   for a few lines of CSS.

## Design

- **Where:** a new `resources/js/components/shell/WelcomeDialog.vue`, mounted
  once in `resources/js/layouts/PublicLayout.vue`. Login and register use
  `AuthLayout` and never show it.
- **Who and when:** only when `page.props.auth.user` is null and the
  local-storage key `sniffpal.welcome_seen` is absent. It opens about 1.5
  seconds after mount, so the page is seen first. The key is written when the
  dialog opens, so it never shows twice even if the visitor navigates away
  without closing it. All `window`/`localStorage` reads happen in `onMounted`
  (the app is server-rendered; see `.ai/rules/js.md`).
- **Content:**
  - The SniffPal mark (`AppLogoIcon`) bounces in and wiggles on hover; paw
    prints float up behind it.
  - Title "Welcome to SniffPal!".
  - Body: we launched a few weeks ago and are building this community together
    with you; it is early, so every listing, like and message counts.
  - Three points: adopt, buy or find a mate for your pet; free to browse and
    free to post; tell us what is missing, we read everything.
  - One joke line, picked at random from a short list each time it opens.
  - Primary button "Join the pack" links to `register()`. Secondary button
    "Just sniffing around" closes the dialog. The dialog's own close button and
    Escape also close it.
- **Style:** existing tokens only ("Aubergine & Lavender"): `bg-gradient-wash`
  header area, `font-serif` title, one solid violet button, the second
  `variant="secondary"`.
- **Motion:** keyframes live in `resources/css/app.css`; every animation is
  off under `prefers-reduced-motion: reduce`.
- **Copy:** dotted keys `welcome.*` in `lang/en.json` and `lang/ar.json`.

## Checks

- `tests/Feature/TranslationCatalogueParityTest.php` passes with the new keys.
- `npm run types:check` and `npm run build` pass.
- Seen in a browser: opens once for a guest, does not reopen after reload,
  never opens for a signed-in member, reads correctly in Arabic (RTL).

## Left to the builder

The exact joke lines, the keyframe timings and the paw-print layout.
