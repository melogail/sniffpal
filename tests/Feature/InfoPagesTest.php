<?php

use Inertia\Testing\AssertableInertia;

/**
 * About us, Privacy policy, Terms of use: three public routes, one component
 * (`pages/InfoPage.vue`), text from the `pages` translation group.
 *
 * What can break without a status code noticing: a page moved behind `auth`,
 * the text of one page served under another's URL, the Arabic reader being
 * handed English, and the two language files drifting apart section by
 * section — the footer is the only link to these pages, so nobody would see
 * a half-translated one by accident.
 */
test('a guest reads the page in english', function (string $route, string $title) {
    $this->withoutVite()
        ->get(route($route))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('InfoPage')
            ->where('content.title', $title)
            ->has('content.sections.0.title'));
})->with([
    'about'   => ['about', 'About us'],
    'privacy' => ['privacy', 'Privacy policy'],
    'terms'   => ['terms', 'Terms of use'],
]);

test('an arabic reader gets the arabic text', function () {
    $this->withoutVite()
        ->withUnencryptedCookie('locale', 'ar')
        ->get(route('privacy'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('content.title', 'سياسة الخصوصية'));
});

test('the arabic page has the same sections as the english one', function (string $page) {
    $shape = fn (string $locale): array => array_map(
        fn (array $section): array => [count($section['paragraphs'] ?? []), count($section['items'] ?? [])],
        trans("pages.{$page}.sections", locale: $locale),
    );

    expect($shape('ar'))->toBe($shape('en'))
        ->and(array_keys(trans("pages.{$page}", locale: 'ar')))->toBe(array_keys(trans("pages.{$page}", locale: 'en')));
})->with(['about', 'privacy', 'terms']);
