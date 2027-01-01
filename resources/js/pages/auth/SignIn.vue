<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import AuthShell from '@/components/football/AuthShell.vue';
import PasswordField from '@/components/football/PasswordField.vue';
import { Input } from '@/components/ui/input';
import { Button } from '@/components/ui/button';
import { useFootball } from '@/composables/useFootball';
const { t, page } = useFootball();
const form = useForm({ username: '', password: '' });
function submit() {
    form.post('/login', { onError: () => form.reset('password') });
}
</script>
<template>
    <Head :title="t('sign_in')" />
    <AuthShell>
        <div class="fp-auth-heading">
            <h2>{{ t('sign_in') }}</h2>
            <p>{{ t('login_intro') }}</p>
        </div>
        <p v-if="page.props.status" class="fp-alert" role="status">
            {{ page.props.status }}
        </p>
        <form class="fp-form" @submit.prevent="submit">
            <div class="fp-field">
                <label for="username">{{ t('username') }}</label
                ><Input
                    id="username"
                    v-model="form.username"
                    @update:model-value="form.clearErrors('username')"
                    type="text"
                    autocomplete="username"
                    :placeholder="t('username_placeholder')"
                    required
                    class="fp-input"
                    :aria-invalid="!!form.errors.username"
                    :aria-describedby="
                        form.errors.username ? 'username-error' : undefined
                    "
                />
                <p
                    v-if="form.errors.username"
                    class="fp-error"
                    id="username-error"
                    role="alert"
                >
                    {{ form.errors.username }}
                </p>
            </div>
            <PasswordField
                id="password"
                :label="t('password')"
                v-model="form.password"
                :error="form.errors.password"
                autocomplete="current-password"
                :disabled="form.processing"
            />
            <Button
                class="fp-primary fp-full"
                type="submit"
                :disabled="form.processing"
                >{{ form.processing ? t('processing') : t('sign_in') }}</Button
            >
        </form>
        <p class="fp-help">{{ t('account_help') }}</p>
    </AuthShell>
</template>
