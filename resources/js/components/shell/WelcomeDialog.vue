<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { PawPrint } from '@lucide/vue';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useTranslations } from '@/composables/useTranslations';
import { register } from '@/routes';

/**
 * The one-time welcome a guest gets on their first public page: SniffPal has
 * just launched, the community is being built with its users, and here is
 * what you can do. `PublicLayout` mounts it, so the auth pages never show it.
 *
 * "First visit" is a local-storage key, decided in the browser after mount:
 * the server render never contains the dialog, so nothing flashes before
 * hydration and no storage is read on the SSR process (`.ai/rules/js.md`).
 *
 * The key is written when the dialog opens, not when it is closed, so a
 * visitor who navigates away without dismissing it is not greeted twice. If
 * storage is blocked or throws, the dialog stays shut: it could not remember
 * being seen, and a pop-up on every page load is worse than none.
 *
 * It waits `OPEN_DELAY_MS` so the page a visitor tapped through to is seen
 * before anything covers it; leaving the public shell inside that window
 * clears the timer.
 */
const SEEN_KEY = 'sniffpal.welcome_seen';
const OPEN_DELAY_MS = 1500;
const JOKE_KEYS = ['welcome.joke_1', 'welcome.joke_2', 'welcome.joke_3'];
const POINT_KEYS = [
    'welcome.point_pets',
    'welcome.point_free',
    'welcome.point_feedback',
];

const page = usePage();
const { t } = useTranslations();

const open = ref(false);
const jokeKey = ref(JOKE_KEYS[0]);

let timer: ReturnType<typeof setTimeout> | undefined;

function greet(): void {
    try {
        // Another tab opened inside the delay may have greeted already.
        if (localStorage.getItem(SEEN_KEY) !== null) {
            return;
        }

        localStorage.setItem(SEEN_KEY, '1');
    } catch {
        return;
    }

    jokeKey.value = JOKE_KEYS[Math.floor(Math.random() * JOKE_KEYS.length)];
    open.value = true;
}

onMounted(() => {
    if ((page.props.auth.user ?? null) !== null) {
        return;
    }

    try {
        if (localStorage.getItem(SEEN_KEY) !== null) {
            return;
        }
    } catch {
        return;
    }

    timer = setTimeout(greet, OPEN_DELAY_MS);
});

onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            class="max-h-[calc(100dvh-2rem)] overflow-y-auto sm:max-w-md"
        >
            <div
                class="bg-secondary bg-gradient-wash relative flex justify-center overflow-hidden rounded-[14px] py-6"
            >
                <PawPrint
                    class="text-primary/40 motion-safe:animate-welcome-float absolute start-6 top-4 size-5 -rotate-12"
                    aria-hidden="true"
                />
                <!-- Delays are inline: the animate-* shorthand resets a delay utility. Negative, so each paw starts mid-cycle. -->
                <PawPrint
                    class="text-primary/40 motion-safe:animate-welcome-float absolute end-8 top-6 size-4 rotate-12"
                    style="animation-delay: -0.6s"
                    aria-hidden="true"
                />
                <PawPrint
                    class="text-primary/40 motion-safe:animate-welcome-float absolute start-12 bottom-3 size-4 rotate-6"
                    style="animation-delay: -1.2s"
                    aria-hidden="true"
                />
                <PawPrint
                    class="text-primary/40 motion-safe:animate-welcome-float absolute end-5 bottom-4 size-6 -rotate-6"
                    style="animation-delay: -1.8s"
                    aria-hidden="true"
                />

                <div class="motion-safe:animate-welcome-pop">
                    <AppLogoIcon
                        class="motion-safe:hover:animate-welcome-wiggle size-20"
                        aria-hidden="true"
                    />
                </div>
            </div>

            <DialogHeader class="sm:text-center">
                <DialogTitle class="font-serif text-2xl font-medium">
                    {{ t('welcome.title') }}
                </DialogTitle>
                <DialogDescription>
                    {{ t('welcome.body') }}
                </DialogDescription>
            </DialogHeader>

            <ul class="space-y-2 text-sm">
                <li
                    v-for="pointKey in POINT_KEYS"
                    :key="pointKey"
                    class="flex items-start gap-2 text-start"
                >
                    <PawPrint
                        class="text-primary mt-0.5 size-4 shrink-0"
                        aria-hidden="true"
                    />
                    {{ t(pointKey) }}
                </li>
            </ul>

            <p class="text-muted-foreground text-center text-sm italic">
                {{ t(jokeKey) }}
            </p>

            <DialogFooter class="sm:justify-center">
                <DialogClose as-child>
                    <Button variant="secondary">
                        {{ t('welcome.dismiss') }}
                    </Button>
                </DialogClose>
                <Button as-child>
                    <Link :href="register()">{{ t('welcome.join') }}</Link>
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
