<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { useFootball } from '@/composables/useFootball';
const props = defineProps<{ status: number }>();
const { t, user } = useFootball();
const labels: Record<number, string> = {
    403: 'access_denied',
    404: 'not_found',
    419: 'expired_page',
    429: 'slow_down',
    500: 'server_error',
    503: 'server_error',
};
</script>
<template>
    <Head :title="String(props.status)" />
    <main class="fp-error-page">
        <span class="fp-wordmark">UCSH FOOTBALL</span>
        <h1>{{ props.status }}</h1>
        <p>{{ t(labels[props.status] ?? 'error') }}</p>
        <Link :href="user ? '/dashboard' : '/'" class="fp-primary">{{
            user ? t('back_dashboard') : t('return_home')
        }}</Link>
    </main>
</template>
