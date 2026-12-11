<script setup lang="ts">
import { Form, Head, setLayoutProps } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useTranslations } from '@/composables/useTranslations';
import { trackEvent } from '@/lib/analytics';
import { login, privacy, terms } from '@/routes';
import { store } from '@/routes/register';

/**
 * Layout heading and sub-heading, snapshotted once in `setup`. See
 * `Login.vue` for why `setLayoutProps` rather than `defineOptions`, and for
 * why a locale switch would not re-run this (it is a `preserveState` visit)
 * on the day the auth shell gains a language control.
 *
 * The agreement is a real checkbox the server insists on (`terms` =>
 * `accepted` in `CreateNewUser`, which stamps `users.terms_accepted_at`), not
 * a sentence under the button. Its two links are plain anchors that open a
 * new tab, so reading the terms does not throw away a half-filled form.
 * It carries no `required`: the native bubble would land on reka's visually
 * hidden input and speak the browser's language, where the server's error
 * shows under the box in the reader's.
 */
const { t } = useTranslations();

setLayoutProps({
    title: t('auth.create_account_title'),
    description: t('auth.create_account_description'),
});

defineProps<{
    passwordRules: string;
}>();
</script>

<template>
    <Head :title="t('auth.sign_up')" />

    <Form
        v-bind="store.form()"
        :reset-on-success="['password', 'password_confirmation']"
        @success="trackEvent('sign_up', { method: 'email' })"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-6"
    >
        <div class="grid gap-6">
            <div class="grid gap-2">
                <Label for="name">{{ t('auth.name') }}</Label>
                <Input
                    id="name"
                    type="text"
                    required
                    autofocus
                    :tabindex="1"
                    autocomplete="name"
                    name="name"
                    :placeholder="t('auth.full_name_placeholder')"
                />
                <InputError :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="email">{{ t('auth.email_address') }}</Label>
                <Input
                    id="email"
                    type="email"
                    required
                    :tabindex="2"
                    autocomplete="email"
                    name="email"
                    :placeholder="t('auth.email_placeholder')"
                />
                <InputError :message="errors.email" />
            </div>

            <div class="grid gap-2">
                <Label for="password">{{ t('auth.password') }}</Label>
                <PasswordInput
                    id="password"
                    required
                    :tabindex="3"
                    autocomplete="new-password"
                    name="password"
                    :placeholder="t('auth.password_placeholder')"
                    :passwordrules="passwordRules"
                />
                <InputError :message="errors.password" />
            </div>

            <div class="grid gap-2">
                <Label for="password_confirmation">
                    {{ t('auth.confirm_password') }}
                </Label>
                <PasswordInput
                    id="password_confirmation"
                    required
                    :tabindex="4"
                    autocomplete="new-password"
                    name="password_confirmation"
                    :placeholder="t('auth.confirm_password_placeholder')"
                    :passwordrules="passwordRules"
                />
                <InputError :message="errors.password_confirmation" />
            </div>

            <div class="grid gap-2">
                <div class="flex items-start gap-3">
                    <Checkbox
                        id="terms"
                        name="terms"
                        :tabindex="5"
                        class="mt-0.5"
                    />
                    <Label for="terms" class="block leading-5 font-normal">
                        {{ t('auth.agree_before') }}
                        <a
                            :href="terms().url"
                            target="_blank"
                            rel="noopener"
                            class="text-foreground decoration-primary-200 dark:decoration-primary-800 underline underline-offset-4 transition-colors duration-200 ease-out hover:decoration-current!"
                            >{{ t('auth.terms_of_use') }}</a
                        >
                        {{ t('auth.agree_between') }}
                        <a
                            :href="privacy().url"
                            target="_blank"
                            rel="noopener"
                            class="text-foreground decoration-primary-200 dark:decoration-primary-800 underline underline-offset-4 transition-colors duration-200 ease-out hover:decoration-current!"
                            >{{ t('auth.privacy_policy') }}</a
                        >
                    </Label>
                </div>
                <InputError :message="errors.terms" />
            </div>

            <Button
                type="submit"
                class="mt-2 w-full"
                tabindex="6"
                :disabled="processing"
                data-test="register-user-button"
            >
                <Spinner v-if="processing" />
                {{ t('auth.create_account') }}
            </Button>
        </div>

        <div class="text-muted-foreground text-center text-sm">
            {{ t('auth.already_have_account') }}
            <TextLink
                :href="login()"
                class="underline underline-offset-4"
                :tabindex="7"
            >
                {{ t('auth.log_in') }}
            </TextLink>
        </div>
    </Form>
</template>
