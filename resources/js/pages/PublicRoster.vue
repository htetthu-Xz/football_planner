<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import PreferenceControls from '@/components/football/PreferenceControls.vue';
import { useFootball } from '@/composables/useFootball';
const { t, page, user } = useFootball();
const st = (key: string) =>
    (page.props.stageCopy as Record<string, string>)?.[key] ?? t(key);
defineProps<{
    teamName: string;
    competitionName: string;
    players: { name: string; jersey_number: number; position: string }[];
}>();
</script>
<template>
    <Head :title="teamName" />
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
            <Link href="/teams/rosters" class="fp-outline"
                >← {{ st('public_rosters') }}</Link
            >
            <div class="fp-page-head" style="margin-top: 20px">
                <div>
                    <h1>{{ teamName }}</h1>
                    <p>{{ competitionName }} · {{ st('published') }}</p>
                </div>
            </div>
            <div class="fp-card">
                <h2>{{ st('approved_roster') }}</h2>
                <div
                    v-for="p in players"
                    :key="p.jersey_number"
                    style="
                        display: grid;
                        grid-template-columns: 60px minmax(0, 1fr) minmax(
                                90px,
                                auto
                            );
                        gap: 12px;
                        align-items: center;
                        padding: 15px 0;
                        border-bottom: 1px solid var(--fp-border);
                    "
                >
                    <strong class="fp-badge positive">{{
                        p.jersey_number
                    }}</strong
                    ><strong style="overflow-wrap: anywhere">{{
                        p.name
                    }}</strong
                    ><span>{{ st(p.position) }}</span>
                </div>
                <div v-if="!players.length" class="fp-empty">
                    {{ st('no_data') }}
                </div>
            </div>
        </div>
    </main>
</template>
