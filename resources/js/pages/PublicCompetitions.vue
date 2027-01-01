<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import PreferenceControls from '@/components/football/PreferenceControls.vue';
import { useCompetitionDraw } from '@/composables/useCompetitionDraw';
defineProps<{
    rows: {
        data: {
            id: number;
            name: string;
            season_name: string;
            status: string;
        }[];
        prev_page_url: string | null;
        next_page_url: string | null;
        current_page: number;
    };
}>();
const { tr } = useCompetitionDraw();
</script>
<template>
    <Head :title="tr('public_title')" />
    <main class="fp-public-foundation">
        <header>
            <Link href="/" class="fp-wordmark">UCSH FOOTBALL</Link
            ><PreferenceControls />
        </header>
        <div class="fp-content s3 s3-public">
            <Link href="/" class="fp-outline">{{ tr('back') }}</Link>
            <div class="fp-page-head"><h1>{{ tr('public_title') }}</h1></div>
            <div v-if="rows.data.length" class="s3-groups">
                <article
                    v-for="c in rows.data"
                    :key="c.id"
                    class="s3-panel s3-pad"
                >
                    <h2>{{ c.name }}</h2>
                    <p class="s3-muted">{{ c.season_name }}</p>
                    <Link
                        class="fp-primary"
                        :href="'/competitions/' + c.id + '/draw'"
                        >{{ tr('view') }}</Link
                    >
                </article>
            </div>
            <p v-else class="s3-panel s3-pad">{{ tr('empty') }}</p>
            <div class="fp-pagination">
                <Link
                    v-if="rows.prev_page_url"
                    :href="rows.prev_page_url"
                    class="fp-outline"
                    >{{ tr('back') }}</Link
                ><span>{{ rows.current_page }}</span
                ><Link
                    v-if="rows.next_page_url"
                    :href="rows.next_page_url"
                    class="fp-outline"
                    >{{ tr('continue') }}</Link
                >
            </div>
        </div>
    </main>
</template>
