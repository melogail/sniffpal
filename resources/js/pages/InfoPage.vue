<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { MessageSquare } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { useTranslations } from '@/composables/useTranslations';
import { support } from '@/routes';

/**
 * About us, Privacy policy and Terms of use: one page of long text each, all
 * three rendered here. Public, in `PublicLayout`, linked from `PublicFooter`.
 *
 * The text arrives as the `content` prop, already in the reader's language,
 * from lang/{en,ar}/pages.php (see the routes/web.php block for why it is a
 * prop and not catalogue keys). A copy change is a change to those two files;
 * this component only knows the shape: a section is a title, then paragraphs,
 * then a bullet list, either of which may be absent.
 *
 * Every page ends with the same way to reach a person, because none of the
 * three prints an address: the Support page holds the only contact channels.
 */
defineProps<{
    content: {
        title: string;
        intro: string;
        /** Shown as "Last updated" on the two legal pages; About has none. */
        updated?: string;
        sections: {
            title: string;
            paragraphs?: string[];
            items?: string[];
        }[];
    };
}>();

const { t } = useTranslations();
</script>

<template>
    <div class="mx-auto w-full max-w-3xl space-y-10 p-4 sm:p-6 lg:p-8">
        <Head :title="content.title" />

        <!-- `Heading` renders an h2, so the page still owes the document an h1. -->
        <h1 class="sr-only">{{ content.title }}</h1>

        <div>
            <Heading :title="content.title" :description="content.intro" />
            <p
                v-if="content.updated"
                class="text-muted-foreground -mt-6 mb-8 text-xs"
            >
                {{ t('info.last_updated', { date: content.updated }) }}
            </p>
        </div>

        <section
            v-for="section in content.sections"
            :key="section.title"
            class="space-y-3"
        >
            <h2
                class="font-serif text-[26px] leading-[1.15] font-medium tracking-[-0.01em]"
            >
                {{ section.title }}
            </h2>
            <p
                v-for="paragraph in section.paragraphs"
                :key="paragraph"
                class="text-foreground text-sm"
            >
                {{ paragraph }}
            </p>
            <ul
                v-if="section.items"
                class="text-foreground list-disc space-y-1.5 ps-5 text-sm"
            >
                <li v-for="item in section.items" :key="item">{{ item }}</li>
            </ul>
        </section>

        <section class="border-border space-y-3 border-t pt-8">
            <h2
                class="font-serif text-[26px] leading-[1.15] font-medium tracking-[-0.01em]"
            >
                {{ t('info.questions') }}
            </h2>
            <p class="text-muted-foreground text-sm">
                {{ t('info.questions_body') }}
            </p>

            <Button as-child variant="secondary">
                <Link :href="support()">
                    <MessageSquare class="size-4" />
                    {{ t('info.contact_link') }}
                </Link>
            </Button>
        </section>
    </div>
</template>
