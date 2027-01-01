<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import PreferenceControls from '@/components/football/PreferenceControls.vue';
import { useFootball } from '@/composables/useFootball';
const { t, page, user } = useFootball();
const st = (key: string) =>
    (page.props.stageCopy as Record<string, string>)?.[key] ?? t(key);
defineProps<{
    rows: {
        data: { id: number; team_name: string; competition_name: string }[];
        prev_page_url: string | null;
        next_page_url: string | null;
        current_page: number;
        total: number;
        from: number | null;
        to: number | null;
    };
}>();
</script>
<template>
    <Head :title="st('public_rosters')" />
    <main class="fp-public-foundation">
        <header>
            <Link href="/" class="fp-wordmark">UCSH FOOTBALL</Link>
            <div class="fp-top-actions">
                <PreferenceControls /><Link
                    :href="user ? '/dashboard' : '/login'"
                    class="fp-primary"
                    >{{ user ? t('dashboard') : t('sign_in') }}</Link
                >
            </div>
        </header>
        <div class="fp-content">
            <Link href="/" class="fp-outline">← {{ t('home') }}</Link>
            <div class="fp-page-head" style="margin-top: 20px">
                <h1>{{ st('public_rosters') }}</h1>
            </div>
            <div v-if="rows.data.length" class="fp-grid-two">
                <Link
                    v-for="r in rows.data"
                    :key="r.id"
                    :href="'/teams/rosters/' + r.id"
                    class="fp-card fp-action-card"
                    ><h2>{{ r.team_name }}</h2>
                    <p>{{ r.competition_name }}</p>
                    <span class="fp-outline">{{ st('view') }}</span></Link
                >
            </div>
            <div v-else class="fp-card fp-empty">
                <h2>{{ st('no_data') }}</h2>
            </div>
            <div class="fp-pagination">
                <span
                    >{{ st('showing') }} {{ rows.from ?? 0 }}–{{ rows.to ?? 0 }}
                    {{ st('of') }} {{ rows.total }}</span
                >
                <div>
                    <Link
                        v-if="rows.prev_page_url"
                        :href="rows.prev_page_url"
                        class="fp-outline"
                        >{{ st('previous') }}</Link
                    ><span class="fp-page-number">{{ rows.current_page }}</span
                    ><Link
                        v-if="rows.next_page_url"
                        :href="rows.next_page_url"
                        class="fp-outline"
                        >{{ st('next') }}</Link
                    >
                </div>
            </div>
        </div>
    </main>
</template>
