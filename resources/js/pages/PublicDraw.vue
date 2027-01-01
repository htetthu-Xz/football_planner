<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import PreferenceControls from '@/components/football/PreferenceControls.vue';
import DrawSnapshot from '@/components/football/DrawSnapshot.vue';
import {
    useCompetitionDraw,
    type Competition,
    type Version,
    type Draw,
} from '@/composables/useCompetitionDraw';
const props = defineProps<{
    competition: Competition;
    versions: Version[];
    draws: Draw[];
}>();
const { tr, time } = useCompetitionDraw();
const latest = computed(() =>
    props.versions.find(
        (v) => v.id === Number(props.competition.current_rule_version_id),
    ),
);
const current = computed(() =>
    props.draws.find(
        (d) => d.id === Number(props.competition.current_draw_version_id),
    ),
);
const versionFor = (id: number) => props.versions.find((v) => v.id === id);
const official = computed(() =>
    current.value ? versionFor(current.value.rule_id) : undefined,
);
</script>
<template>
    <Head :title="competition.name" />
    <main class="fp-public-foundation">
        <header>
            <Link href="/" class="fp-wordmark">UCSH FOOTBALL</Link>
            <div class="fp-top-actions">
                <Link href="/competitions" class="fp-outline">{{
                    tr('public_nav')
                }}</Link
                ><PreferenceControls />
            </div>
        </header>
        <div class="fp-content s3 s3-public">
            <Link href="/competitions" class="fp-outline">{{
                tr('back')
            }}</Link>
            <div class="s3-public-hero">
                <p>{{ competition.season_name }}</p>
                <h1>{{ competition.name }}</h1>
                <p>{{ tr('draw_rules') }}</p>
            </div>
            <div class="s3-grid" v-if="latest">
                <div class="s3-stack">
                    <section class="s3-panel s3-pad" v-if="current && official">
                        <div class="s3-row">
                            <h2>{{ tr('official') }}</h2>
                            <span class="fp-badge positive"
                                >{{ tr('current') }}</span
                            >
                        </div>
                        <p class="s3-muted">
                            {{ tr('drawn_at') }}: {{ time(current.drawn_at) }}
                        </p>
                        <DrawSnapshot
                            :rules="official.rules"
                            :entrants="official.entrants"
                            :draw="current"
                        />
                    </section>
                    <section
                        class="s3-panel s3-pad"
                        v-if="!current || current.rule_id !== latest.id"
                    >
                        <p
                            class="s3-notice"
                            :class="
                                latest.rules.format === 'league'
                                    ? ''
                                    : 'warning'
                            "
                        >
                            {{
                                tr(
                                    latest.rules.format === 'league'
                                        ? 'rules_only'
                                        : 'awaiting',
                                )
                            }}
                        </p>
                        <p v-if="current" class="s3-notice warning">
                            {{ tr('prior') }}
                        </p>
                        <h2>{{ tr('all_rules') }}</h2>
                        <DrawSnapshot
                            :rules="latest.rules"
                            :entrants="latest.entrants"
                        />
                    </section>
                    <details v-if="versions.length > 1" class="s3-panel s3-pad fp-records">
                        <summary>{{ tr('history_rules') }}</summary>
                        <details
                            v-for="v in versions.filter(
                                (v) => v.id !== latest?.id,
                            )"
                            :key="v.id"
                            class="s3-history"
                        >
                            <summary>
                                {{ tr('published_at') }}:
                                {{ time(v.published_at) }}
                            </summary>
                            <DrawSnapshot
                                :rules="v.rules"
                                :entrants="v.entrants"
                                :draw="draws.find((d) => d.rule_id === v.id)"
                            />
                        </details>
                    </details>
                </div>
                <aside class="s3-stack">
                    <section class="s3-panel s3-pad">
                        <h2>{{ tr('all_rules') }}</h2>
                        <dl>
                            <div>
                                <dt>{{ tr('format_label') }}</dt>
                                <dd>{{ tr(latest.rules.format) }}</dd>
                            </div>
                            <div>
                                <dt>{{ tr('published_at') }}</dt>
                                <dd>{{ time(latest.published_at) }}</dd>
                            </div>
                        </dl>
                        <p v-if="latest.reason" class="s3-notice warning">
                            {{ tr('reason') }}: {{ latest.reason }}
                        </p>
                    </section>
                    <details v-if="draws.length > 1" class="s3-panel s3-pad fp-records">
                        <summary>{{ tr('history') }}</summary>
                        <div v-for="d in draws" :key="d.id" class="s3-history">
                            <strong
                                >{{ tr('draw_number') }} #{{ d.number }} ·
                                {{
                                    tr(
                                        d.id === current?.id
                                            ? 'current'
                                            : 'superseded',
                                    )
                                }}</strong
                            >
                            <p>{{ time(d.drawn_at) }}</p>
                            <p
                                v-if="versionFor(d.rule_id)?.reason"
                                class="s3-muted"
                            >
                                {{ tr('reason') }}:
                                {{ versionFor(d.rule_id)?.reason }}
                            </p>
                        </div>
                    </details>
                </aside>
            </div>
        </div>
    </main>
</template>
