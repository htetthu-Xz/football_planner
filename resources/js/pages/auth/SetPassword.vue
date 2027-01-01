<script setup lang="ts">
import { Head, useForm, router } from '@inertiajs/vue3';
import AuthShell from '@/components/football/AuthShell.vue';
import PasswordField from '@/components/football/PasswordField.vue';
import { Button } from '@/components/ui/button';
import { useFootball } from '@/composables/useFootball';
const { t } = useFootball();
const form = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});
function submit() {
    form.put('/password/initial', {
        onError: () =>
            form.reset('current_password', 'password', 'password_confirmation'),
    });
}
</script>
<template>
    <Head :title="t('set_password')" /><AuthShell>
        <div class="fp-auth-heading compact">
            <h2>{{ t('set_password') }}</h2>
        </div>
        <p class="fp-alert warn">{{ t('password_required') }}</p>
        <form class="fp-form compact" @submit.prevent="submit">
            <PasswordField
                id="current_password"
                :label="t('temporary_password')"
                v-model="form.current_password"
                :error="form.errors.current_password"
                autocomplete="current-password"
            />
            <PasswordField
                id="new_password"
                :label="t('new_password')"
                v-model="form.password"
                :error="form.errors.password"
            />
            <PasswordField
                id="confirm_password"
                :label="t('confirm_password')"
                v-model="form.password_confirmation"
                :error="form.errors.password_confirmation"
            />
            <p class="fp-help">{{ t('password_policy') }}</p>
            <Button
                class="fp-primary fp-full"
                type="submit"
                :disabled="form.processing"
                >{{
                    form.processing ? t('processing') : t('change_password')
                }}</Button
            >
            <button
                type="button"
                class="fp-outline fp-full"
                @click="router.post('/logout')"
            >
                {{ t('sign_out') }}
            </button>
        </form>
    </AuthShell>
</template>
