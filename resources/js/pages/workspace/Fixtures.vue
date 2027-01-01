<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import WorkspaceLayout from '@/components/football/WorkspaceLayout.vue';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
    DialogDescription,
} from '@/components/ui/dialog';
import { CalendarDays, ArrowRight } from '@lucide/vue';
import { useMatches, type Fixture } from '@/composables/useMatches';
import { useCompetitionWorkspace } from '@/composables/useCompetitionWorkspace';
const p = defineProps<{
    my: boolean;
    competitions: { id: number; name: string; season: string }[];
    competition: { id: number; name: string; season: string } | null;
    counts: Record<string, number>;
    rows: {
        data: Fixture[];
        total: number;
        from: number | null;
        to: number | null;
        prev_page_url: string | null;
        next_page_url: string | null;
        current_page: number;
        last_page: number;
    };
    ready: Fixture[];
    phases: { key: string; label: string }[];
    filters: Record<string, string>;
    canPrepare: boolean;
}>();
const { tr, date, state } = useMatches();
const { context: cw, tr: ct, tabUrl, fixtureUrl, resultUrl, withListContext } = useCompetitionWorkspace();
const search = ref(p.filters.search ?? ''),
    phase = ref(p.filters.phase ?? ''),
    status = ref(p.filters.status ?? '');
const dialog = ref(false),
    busy = ref(false);
const page = usePage();
const errors = computed(() => page.props.errors as Record<string, string>);
watch(
    () => p.filters,
    (f) => {
        search.value = f.search ?? '';
        phase.value = f.phase ?? '';
        status.value = f.status ?? '';
    },
);
function filter() {
    router.get(
        tabUrl('fixtures'),
        { search: search.value, phase: phase.value, status: status.value },
        { preserveScroll: true, preserveState: true, replace: true },
    );
}
function action(kind: 'publish' | 'prepare') {
    if (!p.competition) return;
    busy.value = true;
    router.post(
        withListContext('/committee/competitions/' + p.competition.id + '/fixtures/' + kind),
        kind === 'publish'
            ? {
                  expected: p.ready.map((f) => ({
                      id: f.id,
                      revision: f.revision,
                  })),
              }
            : {},
        {
            onSuccess: () => (dialog.value = false),
            onFinish: () => (busy.value = false),
        },
    );
}
const path = (f: Fixture) =>
    p.my
        ? '/my/matches/' + f.id
        : fixtureUrl(f.id, !f.published && !f.ready && f.editable);
</script>
<template>
    <Head :title="tr(my ? 'my_matches' : 'fixture_schedule')" />
    <WorkspaceLayout :section="my ? 'my_matches' : 'fixtures'">
        <div class="s4" :class="{ 'cw-scoped': !my }">
            <div v-if="my" class="fp-page-head">
                <div>
                    <p class="fp-kicker">{{ tr('fixtures_lineup') }}</p>
                    <h1>{{ tr(my ? 'my_matches' : 'fixture_schedule') }}</h1>
                    <p v-if="competition">
                        {{ competition.name }} · {{ competition.season }}
                    </p>
                </div>
                <button
                    v-if="!my && counts.ready"
                    class="fp-primary"
                    @click="dialog = true"
                >
                    {{ tr('publish') }} ({{ counts.ready }})
                </button>
            </div>
            <div
                v-if="Object.keys(errors ?? {}).length"
                class="s4-alert"
                role="alert"
            >
                <p v-for="(message, key) in errors" :key="key">{{ message }}</p>
            </div>
            <div v-if="!my && competition" class="s4-metrics">
                <div
                    v-for="k in ['total', 'ready', 'unscheduled', 'pending']"
                    :key="k"
                    class="fp-card s4-metric"
                >
                    <span>{{ tr(k) }}</span><strong>{{ counts[k] }}</strong>
                </div>
            </div>
            <section class="fp-card s4-list">
                <template v-if="!my">
                    <div class="s4-list-title s4-title-row">
                        <div>
                            <h2>{{ ct('fixtures_lineups') }}</h2>
                            <p>{{ tr('fixture_source_hint') }}</p>
                        </div>
                        <button
                            v-if="counts.ready"
                            class="fp-primary"
                            @click="dialog = true"
                        >
                            {{ tr('publish') }} ({{ counts.ready }})
                        </button>
                    </div>
                    <form class="s4-filters" @submit.prevent="filter()">
                        <label class="fp-field"
                            ><span>{{ tr('search') }}</span
                            ><input
                                v-model="search"
                                class="fp-input"
                                :placeholder="tr('search')"
                        /></label>
                        <label class="fp-field"
                            ><span>{{ tr('phase') }}</span
                            ><select
                                v-model="phase"
                                class="fp-input"
                                @change="filter()"
                            >
                                <option value="">{{ tr('all_phases') }}</option>
                                <option
                                    v-for="v in phases"
                                    :key="v.key"
                                    :value="v.key"
                                >
                                    {{ v.label }}
                                </option>
                            </select></label
                        >
                        <label class="fp-field"
                            ><span>{{ tr('status') }}</span
                            ><select
                                v-model="status"
                                class="fp-input"
                                @change="filter()"
                            >
                                <option value="">
                                    {{ tr('all_statuses') }}
                                </option>
                                <option
                                    v-for="v in [
                                        'ready',
                                        'unscheduled',
                                        'published',
                                        'pending',
                                    ]"
                                    :key="v"
                                    :value="v"
                                >
                                    {{ tr(v) }}
                                </option>
                            </select></label
                        >
                        <button class="fp-outline">{{ tr('filter') }}</button>
                    </form>
                </template>
                <template v-if="rows.data.length">
                    <div class="s4-table-header">
                        <span>{{ tr('match') }} / {{ tr('phase') }}</span
                        ><span>{{ tr('teams_qualification') }}</span
                        ><span
                            >{{ tr('kickoff')
                            }}<template v-if="!my">
                                / {{ tr('venue') }}</template
                            ></span
                        ><span v-if="my">{{ tr('venue') }}</span
                        ><span>{{ tr('status') }}</span
                        ><span v-if="!my">{{ ct('lineup_status') }}</span
                        ><span>{{ tr('actions') }}</span>
                    </div>
                    <article
                        v-for="f in rows.data"
                        :key="f.id"
                        class="s4-match-row"
                    >
                        <div>
                            <strong
                                >M{{
                                    String(f.number).padStart(2, '0')
                                }}</strong
                            ><small>{{ f.phase }}</small
                            ><small v-if="my">{{ f.competition_name }}</small>
                        </div>
                        <div>
                            <strong
                                >{{ f.home }} <span class="s4-vs">{{f.official?.join(' – ')??(f.live_home!=null?f.live_home+' – '+f.live_away:'vs')}}</span>
                                {{ f.away }}</strong
                            ><span
                                v-if="f.pending"
                                class="fp-badge s4-warning-badge"
                                >{{ tr('pending') }}</span
                            >
                        </div>
                        <div>
                            <strong v-if="f.kickoff">{{
                                date(f.kickoff)
                            }}</strong
                            ><span v-else class="s4-sub">{{
                                tr('no_schedule')
                            }}</span>
                            <small v-if="!my && f.venue">{{ f.venue }}</small>
                        </div>
                        <div v-if="my"><small>{{ f.venue || '—' }}</small></div>
                        <div>
                            <span
                                class="fp-badge"
                                :class="
                                    f.published
                                        ? 'positive'
                                        : f.ready
                                          ? 's4-neutral-badge'
                                          : 's4-warning-badge'
                                "
                                >{{ tr(state(f)) }}</span
                            >
                        </div>
                        <div v-if="!my" class="s4-lineup-status">
                            {{
                                f.pending
                                    ? ct('pending_teams')
                                    : !f.published
                                      ? ct('publish_first')
                                      : ct('submitted_sides', {
                                            n: f.lineup_count ?? 0,
                                        })
                            }}
                        </div>
                        <div>
                            <Link v-if="!my && f.published && !f.pending" :href="resultUrl(f.id)" :class="f.lineup_count===2?'fp-primary':'fp-outline'" style="margin-bottom:6px">{{ct('workflow_open_results')}}</Link>
                            <Link :href="path(f)" class="fp-outline"
                                >{{
                                    tr(
                                        !my &&
                                            !f.published &&
                                            !f.ready &&
                                            f.editable
                                            ? 'schedule_action'
                                            : 'view',
                                    )
                                }}
                                <ArrowRight :size="15"
                            /></Link>
                        </div>
                    </article>
                </template>
                <div v-else class="s4-empty">
                    <CalendarDays :size="35" />
                    <h2>
                        {{
                            tr(
                                my
                                    ? 'no_matches'
                                    : counts.total
                                      ? 'no_results'
                                      : 'no_fixtures',
                            )
                        }}
                    </h2>
                    <p v-if="!my && !counts.total">
                        {{ tr(canPrepare ? 'prepare_hint' : 'waiting_draw') }}
                    </p>
                    <button
                        v-if="canPrepare"
                        class="fp-primary"
                        :disabled="busy"
                        @click="action('prepare')"
                    >
                        {{ tr('prepare') }}
                    </button>
                    <Link
                        v-else-if="!my && !counts.total"
                        :href="
                            cw?.rules_available
                                ? tabUrl('rules')
                                : tabUrl('teams')
                        "
                        class="fp-outline"
                        >{{
                            cw?.rules_available
                                ? tr('view_draw_rules')
                                : ct('view_teams')
                        }}</Link
                    >
                </div>
                <div v-if="rows.total" class="s4-pagination">
                    <span
                        >{{ tr('showing') }} {{ rows.from }}–{{ rows.to }}
                        {{ tr('of') }} {{ rows.total }}</span
                    >
                    <div class="s4-actions">
                        <Link
                            v-if="rows.prev_page_url"
                            :href="rows.prev_page_url"
                            class="fp-outline"
                            >{{ tr('previous') }}</Link
                        ><button v-else disabled class="fp-outline">
                            {{ tr('previous') }}</button
                        ><span
                            >{{ rows.current_page }} /
                            {{ rows.last_page }}</span
                        ><Link
                            v-if="rows.next_page_url"
                            :href="rows.next_page_url"
                            class="fp-outline"
                            >{{ tr('next') }}</Link
                        ><button v-else disabled class="fp-outline">
                            {{ tr('next') }}
                        </button>
                    </div>
                </div>
            </section>
            <div v-if="!my && counts.pending" class="s4-notice">
                {{ tr('pending_hint') }}
            </div>
            <Dialog :open="dialog" @update:open="dialog = $event"
                ><DialogContent class="s3-dialog s4-publish-dialog"
                    ><DialogHeader
                        ><DialogTitle
                            >{{ tr('publish') }} ({{
                                ready.length
                            }})</DialogTitle
                        ><DialogDescription>{{
                            tr('publish_intro')
                        }}</DialogDescription></DialogHeader
                    >
                    <div class="s3-dialog-body s4-ready-list">
                        <div
                            v-if="Object.keys(errors ?? {}).length"
                            class="s4-alert"
                            role="alert"
                        >
                            <p v-for="(message, key) in errors" :key="key">
                                {{ message }}
                            </p>
                        </div>
                        <div v-for="f in ready" :key="f.id">
                            <strong>{{ f.home }} vs {{ f.away }}</strong
                            ><small
                                >{{ date(f.kickoff) }} · {{ f.venue }}</small
                            >
                        </div>
                    </div>
                    <div class="s4-actions s4-dialog-footer">
                        <button
                            class="fp-outline"
                            :disabled="busy"
                            @click="dialog = false"
                        >
                            {{ tr('cancel') }}</button
                        ><button
                            class="fp-primary"
                            :disabled="busy"
                            @click="action('publish')"
                        >
                            {{ tr('confirm') }}
                        </button>
                    </div></DialogContent
                ></Dialog
            >
        </div>
    </WorkspaceLayout>
</template>
