<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import WorkspaceLayout from '@/components/football/WorkspaceLayout.vue';
import PasswordField from '@/components/football/PasswordField.vue';
import PreferenceControls from '@/components/football/PreferenceControls.vue';
import { Button } from '@/components/ui/button';
import { useFootball } from '@/composables/useFootball';
const { t, user } = useFootball();
const form = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});
function submit() {
    form.put('/profile/password', {
        preserveScroll: true,
        onSuccess: () => form.reset(),
        onError: () => form.reset(),
    });
}
</script>
<template>
    <Head :title="t('my_profile')" /><WorkspaceLayout section="my_profile">
        <div class="fp-page-head">
            <div>
                <h1>{{ t('my_profile') }}</h1>
            </div>
        </div>
        <div class="fp-grid-two profile-grid">
            <section class="fp-card">
                <div class="fp-profile-name">
                    <span class="fp-avatar large">{{
                        user?.name.slice(0, 1).toUpperCase()
                    }}</span>
                    <div>
                        <h2>{{ user?.name }}</h2>
                        <p>{{ t('username') }}: {{ user?.username }}</p>
                        <span class="fp-badge neutral">{{
                            t(user?.role ?? 'player')
                        }}</span>
                    </div>
                </div>
                <hr />
                <h3>{{ t('preferences') }}</h3>
                <PreferenceControls />
            </section>
            <section class="fp-card">
                <h2>{{ t('change_password') }}</h2>
                <form class="fp-form compact" @submit.prevent="submit">
                    <PasswordField
                        id="profile_current"
                        :label="t('current_password')"
                        v-model="form.current_password"
                        :error="form.errors.current_password"
                        autocomplete="current-password"
                    />
                    <PasswordField
                        id="profile_new"
                        :label="t('new_password')"
                        v-model="form.password"
                        :error="form.errors.password"
                    />
                    <PasswordField
                        id="profile_confirm"
                        :label="t('confirm_password')"
                        v-model="form.password_confirmation"
                        :error="form.errors.password_confirmation"
                    />
                    <p class="fp-help">{{ t('password_policy') }}</p>
                    <Button
                        type="submit"
                        :disabled="form.processing"
                        class="fp-primary"
                        >{{
                            form.processing
                                ? t('processing')
                                : t('change_password')
                        }}</Button
                    >
                </form>
            </section>
        </div>
    </WorkspaceLayout>
</template>
