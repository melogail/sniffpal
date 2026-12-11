<?php

/*
|--------------------------------------------------------------------------
| Long-form public pages: About us, Privacy policy, Terms of use
|--------------------------------------------------------------------------
|
| Sent as the `content` prop of `pages/InfoPage.vue` by the three routes in
| routes/web.php, and only on those pages. It lives in a group file and not in
| lang/en.json because the JSON catalogue rides every first visit to the site
| (.ai/rules/lang.md): this much prose there is paid for by every visitor.
|
| A section renders its title, then `paragraphs`, then `items` as a bullet
| list. lang/ar/pages.php must keep the same sections with the same counts;
| tests/Feature/InfoPagesTest.php fails when they drift.
|
| Not reviewed by a lawyer as of 2026-12-05. The privacy page describes what
| the application does today; change it in the same change that changes what
| is collected, shared or deleted.
|
*/

return [

    'about'   => [
        'title'    => 'About us',
        'intro'    => 'SniffPal is a free website for Egypt where people post pets for adoption, sale or mating, and other people find them.',
        'sections' => [
            [
                'title'      => 'Why we built it',
                'paragraphs' => [
                    'Most people in Egypt find or rehome a pet through social media comments and phone numbers passed from hand to hand, with no history of the animal and no way to judge the person on the other side.',
                    'We built SniffPal to give every pet a proper page and every person a profile.',
                ],
            ],
            [
                'title' => 'What you can do here',
                'items' => [
                    'Browse and search pets without an account, by animal type, breed, age and distance from you.',
                    'Post a pet for adoption, sale or mating, with photos and a place for its health and vaccination records.',
                    'Message the owner privately inside the site.',
                    'Read and write reviews on members\' profiles.',
                    'Report anything that looks wrong. A person reviews every report.',
                ],
            ],
            [
                'title'      => 'Where we are today',
                'paragraphs' => [
                    'We opened on 23 November 2026 and we are just getting started.',
                    'SniffPal is built and run in Cairo, Egypt. It is free to use: there are no fees and no paid plans.',
                ],
            ],
            [
                'title'      => 'What we are not',
                'paragraphs' => [
                    'SniffPal connects people. We do not own, sell, check or deliver any animal, and we do not handle payments.',
                    'Every arrangement is between the two people involved, so please read the safety tips on each listing and our Community guidelines.',
                ],
            ],
        ],
    ],

    'privacy' => [
        'title'    => 'Privacy policy',
        'intro'    => 'This page explains what information SniffPal collects, why, and what you can do about it.',
        'updated'  => '5 December 2026',
        'sections' => [
            [
                'title'      => 'Who we are',
                'paragraphs' => [
                    'SniffPal (sniffpal.com) is a website for posting and finding pets in Egypt. For anything about your information, contact us through the Support page.',
                ],
            ],
            [
                'title'      => 'What we collect',
                'paragraphs' => [
                    'We collect only what the site needs to work:',
                ],
                'items'      => [
                    'Account: your name, email address and password. The password is stored in a scrambled form that we cannot read.',
                    'Profile, if you add it: phone number, photo, short bio and where you are.',
                    'Listings: everything you put in a listing, including photos, the pet\'s location, health details and the vet\'s contact.',
                    'Activity: the messages, comments, reviews, likes and reports you send.',
                    'Support: what you write to us in a ticket or the contact form, with your name and email address.',
                    'Technical: your IP address, your browser type and the pages you visit, kept in server and analytics records.',
                ],
            ],
            [
                'title'      => 'Your location',
                'paragraphs' => [
                    '"Show near me" asks your browser for your position. We use it to find pets close to you. It is kept in your browser for a few minutes and is not saved to your account.',
                    'The location you put on a listing is shown to everyone who opens that listing, so choose how exact you want it to be.',
                ],
            ],
            [
                'title'      => 'How we use it',
                'paragraphs' => [
                    'We do not sell your information. We use it:',
                ],
                'items'      => [
                    'To run your account, show your listings and deliver your messages.',
                    'To send you emails and notifications about your account and activity, such as email confirmation, new messages, comments, reviews and replies from support.',
                    'To keep the site safe: reviewing reports, removing content and closing accounts that break the rules.',
                    'To understand how the site is used and improve it.',
                    'To measure how our advertising performs.',
                ],
            ],
            [
                'title'      => 'What other people can see',
                'paragraphs' => [
                    'Your name, profile, listings, comments and reviews are public. Anyone can see them, including people without an account and search engines.',
                    'Your email address is never shown. Your phone number is hidden unless you choose to show it. The WhatsApp button appears on your listings only if you switch it on, and only to signed-in members.',
                    'Private messages are visible to you and the person you are talking to.',
                ],
            ],
            [
                'title'      => 'Cookies and analytics',
                'paragraphs' => [
                    'We use a small number of cookies. You can block or delete cookies in your browser settings, but the site needs the first group below to work.',
                ],
                'items'      => [
                    'Essential cookies that keep you signed in, protect forms and remember your language and light or dark mode.',
                    'A cookie that remembers how you first reached us, for example from a Facebook post, so we know which channels work.',
                    'Google Analytics, to count visits and see which pages are used.',
                    'The Meta (Facebook) pixel, to measure the results of our ads on Facebook and Instagram.',
                ],
            ],
            [
                'title'      => 'Who we share it with',
                'paragraphs' => [
                    'We share information only with the services that help us run SniffPal, and only what each one needs. Some of them store data outside Egypt.',
                ],
                'items'      => [
                    'Hosting and file storage providers that keep the site and your photos online.',
                    'Email delivery services that send our emails.',
                    'Google, for analytics, and Meta, for ad measurement.',
                    'Authorities, when the law requires it.',
                ],
            ],
            [
                'title'      => 'How long we keep it',
                'paragraphs' => [
                    'We keep your information for as long as your account is open.',
                    'When you delete your account, we permanently delete your profile, your listings and their photos, the messages you sent, your comments, likes and reviews, and your support tickets.',
                    'Copies may remain in backups for a limited time, and we keep what the law requires us to keep.',
                ],
            ],
            [
                'title' => 'Your choices',
                'items' => [
                    'Edit your profile and your listings at any time.',
                    'Choose whether your phone number is shown and whether people can reach you on WhatsApp, in your privacy settings.',
                    'Delete your account from your settings. This is permanent.',
                    'Ask us for a copy of your information, or to correct or delete it, through the Support page.',
                ],
            ],
            [
                'title'      => 'Children',
                'paragraphs' => [
                    'SniffPal is for adults. You must be 18 or older to create an account.',
                ],
            ],
            [
                'title'      => 'Changes to this policy',
                'paragraphs' => [
                    'When we change this policy we update the date at the top of this page. For important changes we also post a notice on the site.',
                ],
            ],
        ],
    ],

    'terms'   => [
        'title'    => 'Terms of use',
        'intro'    => 'These terms are the agreement between you and SniffPal. By creating an account or using the site you accept them. If you do not agree, please do not use SniffPal.',
        'updated'  => '5 December 2026',
        'sections' => [
            [
                'title'      => 'What SniffPal is',
                'paragraphs' => [
                    'SniffPal is a place where people post pets for adoption, sale or mating and contact each other.',
                    'We are not a party to any arrangement between members. We do not own, sell, inspect, transport or guarantee any animal, and we do not handle payments.',
                ],
            ],
            [
                'title' => 'Your account',
                'items' => [
                    'You must be 18 or older.',
                    'Give accurate information and keep your password to yourself. You are responsible for what happens under your account.',
                    'One account per person. Do not pretend to be another person, a shelter or a business.',
                    'You need to confirm your email address before you can post.',
                ],
            ],
            [
                'title'      => 'Your listings and content',
                'paragraphs' => [
                    'You are responsible for everything you post. By posting, you confirm that:',
                ],
                'items'      => [
                    'You own the animal or have the right to offer it.',
                    'The breed, age, health details, price and photos are true and show the actual animal.',
                    'Offering the animal is legal where you are, and it is not a prohibited or protected animal.',
                    'There is one listing per animal, and you will mark it unavailable as soon as the animal is gone.',
                ],
            ],
            [
                'title'      => 'Rules of conduct',
                'paragraphs' => [
                    'Our Community guidelines are part of these terms. In short: no scams or fake listings, no animal cruelty, no harassment or hate speech, no spam and no fake reviews.',
                    'You also may not copy the site\'s content in bulk, or try to break or overload the site.',
                ],
            ],
            [
                'title'      => 'Dealing with other members',
                'paragraphs' => [
                    'You deal with other members at your own risk. We do not verify who members are or what they write, and we cannot promise that a listing is accurate or that an animal is healthy.',
                    'Meet in a public place, never send money in advance, check the health records and ask for ownership documents.',
                ],
            ],
            [
                'title'      => 'What you allow us to do with your content',
                'paragraphs' => [
                    'You keep ownership of your photos and text. You give SniffPal permission to store and display them as part of running the service, for example showing your listing on the site and in search results. This permission ends when you delete the content or your account.',
                    'We ask you first before featuring your listing on our social media pages.',
                ],
            ],
            [
                'title'      => 'Moderation',
                'paragraphs' => [
                    'We may remove content, and warn, suspend or close accounts that break these terms or the Community guidelines. A person reviews every report.',
                    'If you think a decision was wrong, you can appeal through the Support page.',
                ],
            ],
            [
                'title'      => 'Cost',
                'paragraphs' => [
                    'SniffPal is free to use today. If we introduce paid features in the future, we will say so clearly before you are charged for anything.',
                ],
            ],
            [
                'title'      => 'No guarantees',
                'paragraphs' => [
                    'The site is provided as it is. We work to keep it running and safe, but we do not promise that it will always be available or free of errors.',
                    'As far as the law allows, SniffPal is not responsible for losses that come from dealings between members, from content posted by members, or from the site being unavailable.',
                ],
            ],
            [
                'title'      => 'Closing your account',
                'paragraphs' => [
                    'You can delete your account at any time from your settings. We may close an account that breaks these terms.',
                ],
            ],
            [
                'title'      => 'Governing law',
                'paragraphs' => [
                    'These terms are governed by the laws of the Arab Republic of Egypt.',
                ],
            ],
            [
                'title'      => 'Changes to these terms',
                'paragraphs' => [
                    'We may update these terms. When we do, we change the date at the top of this page. Continuing to use SniffPal after a change means you accept the new terms.',
                ],
            ],
        ],
    ],

];
