<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, watch, ref, onMounted, onUnmounted } from 'vue';
import { ArrowLeft, CalendarDays, MapPin, Clock } from '@lucide/vue';
import WorkspaceLayout from '@/components/football/WorkspaceLayout.vue';
import LineupPanel from '@/components/football/LineupPanel.vue';
import { useCompetitionWorkspace } from '@/composables/useCompetitionWorkspace';
import {
    useMatches,
    type Fixture,
    type Lineup,
} from '@/composables/useMatches';
const p = defineProps<{
    fixture: Fixture;
    competition: { id: number; name: string };
    lineups: Lineup[];
    history: {
        revision: number;
        kickoff: string;
        venue: string;
        reason: string | null;
    }[];
    my: boolean;
    editing: boolean;
    scheduleBounds: {min:string;max:string;available:boolean}|null;
    publicLineups?: {published:boolean;kickoff_reached:boolean;kickoff_iso:string|null;server_now:string;can_manage:boolean;can_publish:boolean;teams:{name:string;available:boolean;starting:number;substitutes:number}[]}|null;
}>();
const { tr, date, state } = useMatches();
const { tr:ct, fixtureUrl, resultUrl, listUrl } = useCompetitionWorkspace();
const form = useForm({
    kickoff: p.fixture.kickoff ?? '',
    venue: p.fixture.venue ?? '',
    revision: p.fixture.revision,
    reason: '',
});
watch(
    () => p.fixture.revision,
    () => {
        form.defaults({
            kickoff: p.fixture.kickoff ?? '',
            venue: p.fixture.venue ?? '',
            revision: p.fixture.revision,
            reason: '',
        });
        form.reset();
    },
);
const back = computed(() => (p.my ? '/my/matches' : listUrl('fixtures')));
const invalidBounds=computed(()=>!!p.scheduleBounds && (!p.scheduleBounds.available || !form.kickoff || form.kickoff<p.scheduleBounds.min || form.kickoff>p.scheduleBounds.max));
const end = computed(() => {
    if (!form.kickoff) return '';
    const d = new Date(form.kickoff + '+06:30');
    if (isNaN(d.getTime())) return '';
    return new Date(d.getTime() + (p.fixture.duration + 390) * 60000)
        .toISOString()
        .slice(0, 16)
        .replace('T', ' · ');
});
function goLineup() {
    document
        .getElementById('match-lineup')
        ?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}
function save() {
    if(invalidBounds.value)return;
    form.put(fixtureUrl(p.fixture.id), { preserveScroll: true });
}
const publicationForm=useForm({publish:false});
const publicationError=computed(()=>(publicationForm.errors as Record<string,string|undefined>).general);
const publicationClock=ref(Date.now());
let publicationTimer:ReturnType<typeof setInterval>|undefined;
const publicationOffset=computed(()=>p.publicLineups?.server_now?Date.parse(p.publicLineups.server_now)-Date.now():0);
const reached=computed(()=>p.publicLineups?.kickoff_reached||Boolean(p.publicLineups?.kickoff_iso&&Date.parse(p.publicLineups.kickoff_iso)<=publicationClock.value));
const mayPublish=computed(()=>p.publicLineups?.can_manage&&reached.value&&p.publicLineups.teams.some(t=>t.available));
onMounted(()=>{if(p.publicLineups){const offset=publicationOffset.value;publicationClock.value=Date.now()+offset;publicationTimer=setInterval(()=>{publicationClock.value=Date.now()+offset},1000)}});
onUnmounted(()=>{if(publicationTimer)clearInterval(publicationTimer)});
function changePublicLineups(){
    if(!p.publicLineups?.can_manage||(!p.publicLineups.published&&!mayPublish.value)||publicationForm.processing)return;
    publicationForm.publish=!p.publicLineups.published;
    publicationForm.post(fixtureUrl(p.fixture.id).split('?')[0]+'/public-lineups'+(location.search||''),{preserveScroll:true});
}
</script>
<template>
    <Head :title="tr(editing ? 'schedule' : 'view')" /><WorkspaceLayout
        :section="my ? 'my_matches' : 'fixtures'"
        ><div class="s4" :class="{ 'cw-scoped': !my }">
            <Link v-if="my" :href="back" class="fp-outline s4-back"
                ><ArrowLeft :size="16" />{{ tr(my ? 'back_my' : 'back') }}</Link
            >
            <div class="fp-page-head">
                <div>
                    <p class="fp-kicker">
                        <span v-if="my">{{ competition.name }} · </span>{{ tr('match') }}
                        {{ fixture.number }}
                    </p>
                    <h1>
                        {{
                            tr(
                                editing
                                    ? fixture.published
                                        ? 'reschedule'
                                        : 'schedule'
                                    : 'view',
                            )
                        }}
                    </h1>
                    <p>{{ fixture.phase }}</p>
                </div>
                <span
                    class="fp-badge"
                    :class="fixture.published ? 'positive' : ''"
                    >{{ tr(state(fixture)) }}</span
                >
            </div>
            <section class="fp-card s4-banner">
                <div class="s4-versus">
                    <div><strong>{{ fixture.home }}</strong></div>
                    <span v-if="fixture.official">{{fixture.official.join(' – ')}}</span><span v-else-if="fixture.live_home!=null">{{fixture.live_home}} – {{fixture.live_away}}</span><span v-else>VS</span>
                    <div><strong>{{ fixture.away }}</strong></div>
                </div>
                <div class="s4-banner-meta">
                    <span
                        ><CalendarDays :size="18" />{{
                            date(fixture.kickoff)
                        }}</span
                    ><span v-if="fixture.venue"
                        ><MapPin :size="18" />{{ fixture.venue }}</span
                    ><span
                        ><Clock :size="18" />{{ fixture.duration }}
                        {{ tr('minutes') }}</span
                    >
                </div>
            </section>
            <div v-if="my && history.length > 1" class="s4-notice">
                <strong>{{ tr('schedule_changed') }}</strong>
                <p>{{ history[0]?.reason }}</p>
                <details>
                    <summary>{{ tr('schedule_history') }}</summary>
                    <div
                        v-for="v in history"
                        :key="v.revision"
                        class="s4-history-mini"
                    >
                        {{ date(v.kickoff) }} · {{ v.venue }}
                        <p v-if="v.reason">{{ v.reason }}</p>
                    </div>
                </details>
            </div>
            <div
                v-if="my && fixture.published && !fixture.pending"
                class="s4-actions"
            >
                <button class="fp-primary" @click="goLineup">
                    {{
                        tr(
                            lineups.some(
                                (l) => l.editable && l.status !== 'submitted',
                            )
                                ? 'prepare_lineup'
                                : 'open_lineup',
                        )
                    }}
                </button>
            </div>
            <div v-if="fixture.pending" class="s4-notice">
                {{ tr('pending_hint') }}
            </div>
            <template v-if="editing && fixture.editable">
                <form class="fp-card s4-schedule" @submit.prevent="save">
                    <h2>
                        {{ tr(fixture.published ? 'reschedule' : 'schedule') }}
                    </h2>
                    <p>
                        {{
                            tr(
                                fixture.published
                                    ? 'reschedule_hint'
                                    : 'schedule_hint',
                            )
                        }}
                    </p>
                    <div
                        v-if="Object.keys(form.errors).length"
                        class="s4-alert"
                        role="alert"
                    >
                        <p v-for="(message, key) in form.errors" :key="key">
                            {{ message }}
                        </p>
                    </div>
                    <div class="s4-form-grid">
                        <label class="fp-field"
                            ><span>{{ tr('kickoff') }}</span
                            ><input
                                v-model="form.kickoff"
                                class="fp-input"
                                type="datetime-local"
                                :min="scheduleBounds?.min" :max="scheduleBounds?.max"
                                required
                            /><small v-if="scheduleBounds?.available">{{ct('workflow_window',{min:date(scheduleBounds.min),max:date(scheduleBounds.max)})}}</small><small v-else-if="scheduleBounds">{{ct('workflow_no_window')}}</small><small v-if="form.kickoff">{{
                                date(form.kickoff)
                            }}</small></label
                        ><label class="fp-field"
                            ><span>{{ tr('venue') }}</span
                            ><input
                                v-model="form.venue"
                                class="fp-input"
                                maxlength="160"
                                required
                        /></label>
                        <div class="fp-field">
                            <span>{{ tr('duration') }}</span>
                            <div class="s4-readonly">
                                {{ fixture.duration }} {{ tr('minutes') }}
                            </div>
                        </div>
                        <div class="fp-field">
                            <span>{{ tr('estimated_end') }}</span>
                            <div class="s4-readonly">{{ end || '—' }}</div>
                        </div>
                    </div>
                    <label v-if="fixture.published" class="fp-field"
                        ><span>{{ tr('reason') }}</span
                        ><textarea
                            v-model="form.reason"
                            class="fp-input s4-textarea"
                            maxlength="1000"
                            required
                        />
                    </label>
                    <div class="s4-actions s4-lineup-footer">
                        <Link
                            :href="back"
                            class="fp-outline"
                            >{{ tr('cancel') }}</Link
                        ><button class="fp-primary" :disabled="form.processing||invalidBounds">
                            {{
                                tr(
                                    fixture.published
                                        ? 'save_change'
                                        : 'save_draft',
                                )
                            }}
                        </button>
                    </div>
                </form>
            </template>
            <template v-else>
                <section v-if="!my && fixture.published && !fixture.pending && !fixture.superseded" class="fp-card s4-title-row">
                    <div><h2>{{ct('workflow_next_action')}}</h2><p>{{ct('submitted_sides',{n:lineups.filter(l=>l.status==='submitted').length})}} · {{ct('workflow_result_link_hint')}}</p></div>
                    <Link :href="resultUrl(fixture.id)" class="fp-primary">{{ct('workflow_open_results')}}</Link>
                </section>
                <section v-if="!my" class="fp-card s4-title-row">
                    <div>
                        <h2>{{ tr('current_schedule') }}</h2>
                        <p>
                            {{ date(fixture.kickoff)
                            }}<span v-if="fixture.venue">
                                · {{ fixture.venue }}</span
                            >
                        </p>
                    </div>
                    <Link
                        v-if="!my && fixture.editable"
                        :href="fixtureUrl(fixture.id, true)"
                        class="fp-outline"
                        >{{
                            tr(fixture.published ? 'reschedule' : 'schedule')
                        }}</Link
                    ><span v-else-if="!fixture.editable" class="s4-sub">{{
                        tr('locked')
                    }}</span>
                </section>
                <details
                    v-if="!my && history.length > 1"
                    class="fp-card s4-history fp-records"
                >
                    <summary>{{ tr('schedule_history') }}</summary>
                    <div v-for="(v, i) in history" :key="v.revision">
                        <span class="fp-badge" v-if="i === 0">{{
                            tr('current_schedule')
                        }}</span
                        ><strong>{{ date(v.kickoff) }} · {{ v.venue }}</strong>
                        <p v-if="v.reason">{{ v.reason }}</p>
                    </div>
                </details>
                <div
                    v-if="fixture.published && !fixture.pending"
                    class="s4-lineup-heading"
                    id="match-lineup"
                >
                    <h2>{{ tr('lineups') }}</h2>
                    <p>
                        {{
                            tr(
                                my && lineups.some((l) => l.editable)
                                    ? 'lineup_hint'
                                    : 'lineup_view_hint',
                            )
                        }}
                    </p>
                </div>
                <section v-if="!my && publicLineups && fixture.published && !fixture.pending" class="fp-card public-lineup-control">
                    <div class="publication-heading">
                        <div><h2>{{tr('public_lineups')}}</h2><p class="s4-sub">{{tr('public_lineup_hint')}}</p></div>
                        <span class="fp-badge" :class="{positive:publicLineups.published}">{{tr(publicLineups.published?'public_lineups_published':'public_lineups_hidden')}}</span>
                    </div>
                    <div class="publication-teams"><div v-for="team in publicLineups.teams" :key="team.name" class="publication-team">
                        <strong>{{team.name}}</strong><span class="fp-badge" :class="{positive:team.available}">{{team.available?tr('public_submitted')+' · '+team.starting+' + '+team.substitutes:tr('public_not_available')}}</span>
                    </div></div>
                    <p class="publication-notice">{{tr(!publicLineups.can_manage?'locked':reached?'public_kickoff_reached':'public_wait_kickoff')}}</p>
                    <div v-if="publicLineups.can_manage && publicLineups.teams.some(t=>!t.available)" class="publication-footer"><p class="s4-sub">{{tr('public_roster_required_hint')}}</p><Link :href="'/committee/competitions/'+competition.id+'/entries'" class="fp-outline">{{tr('public_roster_go_teams')}}</Link></div>
                    <p v-if="publicationError" class="s4-alert" role="alert">{{publicationError}}</p>
                    <div class="publication-footer"><p class="s4-sub">{{tr('public_lineup_visibility_only')}}</p><button v-if="publicLineups.can_manage" type="button" class="fp-primary" :disabled="publicationForm.processing||(!publicLineups.published&&!mayPublish)" @click="changePublicLineups">{{tr(publicLineups.published?'hide_public_lineups':'publish_public_lineups')}}</button></div>
                </section>
                <LineupPanel
                    v-if="fixture.published && !fixture.pending"
                    v-for="l in lineups"
                    :key="l.squad"
                    :fixture="fixture.id"
                    :lineup="l"
                />
            </template></div
    ></WorkspaceLayout>
</template>

<style scoped>
.public-lineup-control{padding:20px;margin:16px 0;display:grid;gap:16px;min-width:0}.publication-heading,.publication-footer{display:flex;justify-content:space-between;align-items:center;gap:16px}.publication-heading h2{font-size:1.2rem;font-weight:750;margin:0 0 4px}.publication-heading p,.publication-footer p{margin:0}.publication-teams{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}.publication-team{border:1px solid var(--fp-border,#ced9d0);padding:12px;border-radius:8px;display:flex;align-items:center;justify-content:space-between;gap:10px;min-width:0;flex-wrap:wrap}.publication-notice{border:1px solid var(--fp-border,#ced9d0);padding:12px;border-radius:8px;margin:0}.publication-footer .fp-primary{flex:none}.publication-footer button:disabled{opacity:.55;cursor:not-allowed}.dark .publication-team,.dark .publication-notice{border-color:#436253}@media(max-width:760px){.publication-teams{grid-template-columns:1fr}.publication-heading,.publication-footer{align-items:flex-start;flex-direction:column}.publication-footer .fp-primary{width:100%}}
</style>