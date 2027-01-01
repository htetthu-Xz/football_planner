<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { useCompetitionWorkspace } from '@/composables/useCompetitionWorkspace';
import WorkspaceLayout from '@/components/football/WorkspaceLayout.vue';
import DrawSnapshot from '@/components/football/DrawSnapshot.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    useCompetitionDraw,
    type Rules,
    type Entrant,
    type Version,
    type Draw,
    type Competition,
    type Path,
} from '@/composables/useCompetitionDraw';
import {
    ArrowLeft,
    ArrowRight,
    Check,
    Trophy,
    GitBranch,
    ListOrdered,
    Plus,
    ExternalLink,
} from '@lucide/vue';
const { tr: ct, context: cw, tabUrl } = useCompetitionWorkspace();
const props = defineProps<{
    competition: Competition;
    entrants: Entrant[];
    entryCount: number;
    editable: boolean;
    versions: Version[];
    draws: Draw[];
}>();
const { tr, groupName, time, label, matchCount, pathName } =
    useCompetitionDraw();
const base = computed(() => '/committee/competitions/' + props.competition.id);
const latest = computed(() =>
    props.versions.find(
        (v) => v.id === Number(props.competition.current_rule_version_id),
    ),
);
const official = computed(() =>
    props.draws.find(
        (d) => d.id === Number(props.competition.current_draw_version_id),
    ),
);
const officialRules = computed(() =>
    props.versions.find((v) => v.id === official.value?.rule_id),
);
const waiting = computed(
    () => latest.value && props.competition.status === 'rules_published',
);
const revision = ref(false),
    step = ref(0),
    custom = ref(false),
    groupCount = ref(2),
    reason = ref(''),
    reviewed = ref(false),
    accepted = ref(false),
    busy = ref(false);
const errors = ref<Record<string, string>>({});
const dialog = ref<'draw' | 'redraw' | 'publish' | null>(null);
const n = computed(() => props.entrants.length);
const placementTemplate = ref('final_third');
const defaults = (): Rules => ({
    format: '',
    rounds: 1,
    groups: [],
    matches: [],
    points: { win: null, draw: null, loss: null },
    tiebreak: ['gd', 'gs'],
    final_resolution: null,
    knockout_tie: null,
    third_place: false,
    duration: null,
    players_per_side: props.competition.players_per_side ?? 0,
    substitutes_limit: props.competition.substitutes_limit ?? 0,
    registration_deadline: props.competition.registration_deadline,
    min_roster: props.competition.min_roster,
    max_roster: props.competition.max_roster,
});
const form = ref<Rules>(defaults());
const steps = ['format', 'structure', 'rules', 'review'];
const formats = [
    { key: 'league', icon: ListOrdered },
    { key: 'knockout', icon: GitBranch },
    { key: 'group', icon: Trophy },
];
function next() {
    errors.value = {};
    step.value++;
    custom.value = false;
    window.scrollTo({ top: 0 });
}
function back() {
    errors.value = {};
    step.value--;
    custom.value = false;
    window.scrollTo({ top: 0 });
}
function autoPaths() {
    const m: Path[] = [];
    const add = (name: string, home: string, away: string) => {
        const index = m.length;
        m.push({ name, home, away });
        return 'w:' + index;
    };
    if (form.value.groups.length === 2) {
        if (placementTemplate.value === 'semis') {
            add('Semifinal 1', 'g:0:1', 'g:1:2');
            add('Semifinal 2', 'g:1:1', 'g:0:2');
            add('Final', 'w:0', 'w:1');
            add('Third-place match', 'l:0', 'l:1');
        } else {
            add('Final', 'g:0:1', 'g:1:1');
            add('Third-place match', 'g:0:2', 'g:1:2');
        }
    } else {
        let sources = form.value.groups.map((_, i) => 'g:' + i + ':1');
        let round = 1;
        const semi: number[] = [];
        while (sources.length > 1) {
            const next: string[] = [];
            for (let i = 0; i < sources.length; i += 2) {
                if (i + 1 === sources.length) {
                    next.push(sources[i]);
                    continue;
                }
                const ix = m.length;
                next.push(
                    add(
                        sources.length === 2
                            ? 'Final'
                            : sources.length === 4
                              ? 'Semifinal' + ' ' + (i / 2 + 1)
                              : 'Round ' + round + ' · ' + (i / 2 + 1),
                        sources[i],
                        sources[i + 1],
                    ),
                );
                if (sources.length === 4) semi.push(ix);
            }
            sources = next;
            round++;
        }
        if (semi.length === 2)
            add('Third-place match', 'l:' + semi[0], 'l:' + semi[1]);
    }
    form.value.matches = m;
}
function balance() {
    const count = Math.min(
        Math.floor(n.value / 2),
        Math.max(2, Math.floor(Number(groupCount.value) || 2)),
    );
    groupCount.value = count;
    placementTemplate.value = count === 2 ? 'final_third' : 'semis';
    form.value.groups = Array.from(
        { length: count },
        (_, i) => Math.floor(n.value / count) + (i < n.value % count ? 1 : 0),
    );
    autoPaths();
}
function choose(key: string) {
    if (key === 'group' && n.value < 4) return;
    form.value.format = key;
    if (key === 'group' && !form.value.groups.length) balance();
}
const capacityValid = computed(
    () =>
        form.value.groups.length >= 2 &&
        form.value.groups.every((c) => Number.isInteger(c) && c >= 2) &&
        form.value.groups.reduce((a, b) => a + b, 0) === n.value,
);
function options(i: number) {
    return [
        ...form.value.groups.flatMap((c, g) =>
            Array.from(
                { length: Math.max(0, Math.min(Number(c) || 0, n.value)) },
                (_, j) => 'g:' + g + ':' + (j + 1),
            ),
        ),
        ...form.value.matches
            .slice(0, i)
            .flatMap((_, j) => ['w:' + j, 'l:' + j]),
    ];
}
const pathsValid = computed(() => {
    const used = new Set<string>();
    const names = new Set<string>();
    if (!form.value.matches.length) return false;
    for (const [i, m] of form.value.matches.entries()) {
        const name = m.name.trim().toLowerCase();
        if (!name || names.has(name)) return false;
        names.add(name);
        for (const s of [m.home, m.away]) {
            if (!options(i).includes(s) || used.has(s)) return false;
            used.add(s);
        }
    }
    const champion: boolean[] = [];
    for (const [i, m] of form.value.matches.entries()) {
        champion[i] = [m.home, m.away].some(
            (s) =>
                /^g:\d+:1$/.test(s) ||
                (/^w:\d+$/.test(s) && champion[Number(s.split(':')[1])]),
        );
    }
    if (champion.filter((v, i) => v && !used.has('w:' + i)).length !== 1)
        return false;
    return form.value.groups.every((c, g) => {
        if (!used.has('g:' + g + ':1')) return false;
        let gap = false;
        for (let j = 1; j <= c; j++) {
            if (!used.has('g:' + g + ':' + j)) gap = true;
            else if (gap) return false;
        }
        return true;
    });
});
const structureValid = computed(
    () =>
        form.value.format !== 'group' ||
        (capacityValid.value && pathsValid.value),
);
const rulesValid = computed(
    () =>
        Number.isInteger(form.value.duration) &&
        Number(form.value.duration) >= 1 &&
        Number(form.value.duration) <= 180 &&
        (form.value.format === 'knockout' ||
            (Object.values(form.value.points).every(
                (v) =>
                    v !== null &&
                    Number.isInteger(v) &&
                    Number(v) >= 0 &&
                    Number(v) <= 100,
            ) &&
                Number(form.value.points.win) >
                    Number(form.value.points.draw) &&
                Number(form.value.points.draw) >=
                    Number(form.value.points.loss) &&
                !!form.value.final_resolution)) &&
        (form.value.format === 'league' || !!form.value.knockout_tie),
);
const capacity = computed(
    () => 2 ** Math.ceil(Math.log2(Math.max(2, n.value))),
);
const knockoutRounds = computed(() =>
    Array.from({ length: Math.log2(capacity.value) }, (_, i) => ({
        round: i + 1,
        count:
            i === 0
                ? n.value - capacity.value / 2
                : capacity.value / 2 ** (i + 1),
    })),
);
const editing = computed(() => !latest.value || revision.value);
const validCount = computed(() =>
    form.value.format && structureValid.value
        ? matchCount(form.value, n.value)
        : '—',
);
function reset() {
    step.value = 0;
    revision.value = false;
    custom.value = false;
    dialog.value = null;
    errors.value = {};
    reason.value = '';
    accepted.value = false;
    reviewed.value = false;
    form.value = defaults();
}
watch(
    () => props.competition.current_rule_version_id,
    () => reset(),
);
watch(
    () => props.competition.current_draw_version_id,
    () => reset(),
);
function revise() {
    if (!reason.value.trim() || !reviewed.value || !latest.value) return;
    form.value = JSON.parse(JSON.stringify(latest.value.rules));
    groupCount.value = form.value.groups.length || 2;
    placementTemplate.value = 'custom';
    revision.value = true;
    step.value = 0;
    dialog.value = null;
    accepted.value = false;
}
function publish() {
    if (
        busy.value ||
        !accepted.value ||
        !structureValid.value ||
        !rulesValid.value
    )
        return;
    busy.value = true;
    errors.value = {};
    const payload = {
        ...form.value,
        groups: form.value.format === 'group' ? form.value.groups : [],
        matches: form.value.format === 'group' ? form.value.matches : [],
        points: form.value.format === 'knockout' ? {} : form.value.points,
        tiebreak: form.value.format === 'knockout' ? [] : form.value.tiebreak,
        entrant_ids: props.entrants.map((e) => e.id),
        expected_rule_id: latest.value?.id ?? null,
        reason: revision.value ? reason.value : null,
    };
    router.post(base.value + '/builder/publish', payload, {
        preserveState: true,
        onError: (e) => {
            errors.value = e;
            dialog.value = null;
        },
        onSuccess: () => reset(),
        onFinish: () => {
            busy.value = false;
        },
    });
}
function run() {
    if (!latest.value || busy.value) return;
    busy.value = true;
    errors.value = {};
    router.post(
        base.value + '/builder/draw',
        { rule_id: latest.value.id },
        {
            preserveState: true,
            onError: (e) => {
                errors.value = e;
                dialog.value = null;
            },
            onSuccess: () => reset(),
            onFinish: () => (busy.value = false),
        },
    );
}
function removePath(i: number) {
    form.value.matches.splice(i, 1);
    for (const m of form.value.matches) {
        for (const key of ['home', 'away'] as const) {
            const [kind, arg] = m[key].split(':');
            if (kind === 'w' || kind === 'l') {
                if (Number(arg) === i) m[key] = '';
                else if (Number(arg) > i)
                    m[key] = kind + ':' + (Number(arg) - 1);
            }
        }
    }
}
const displayed = computed(() =>
    editing.value
        ? form.value
        : (officialRules.value?.rules ?? latest.value?.rules ?? form.value),
);
</script>

<template>
    <Head :title="tr('builder')" /><WorkspaceLayout section="competitions"
        ><div class="s3 cw-scoped">
            <Link v-if="!cw" :href="base+'/entries'" class="fp-outline s3-back"
                ><ArrowLeft :size="16" />{{ ct('back_entries') }}</Link
            >
            <div class="fp-page-head">
                <div>
                    <p class="fp-kicker">{{ tr('builder') }}</p>
                    <h1>
                        {{
                            editing
                                ? step === 3
                                    ? tr('review_title')
                                    : tr(
                                          step === 0
                                              ? 'competition_format'
                                              : step === 1
                                                ? 'competition_structure'
                                                : steps[step],
                                      )
                                : waiting
                                  ? tr('ready')
                                  : official
                                    ? tr('official')
                                    : tr('all_rules')
                        }}
                    </h1>
                    <p>{{ competition.name }}</p>
                </div>
                <span class="fp-badge" :class="official ? 'positive' : ''">{{
                    editing
                        ? tr('draft')
                        : waiting
                          ? tr('published')
                          : tr('committed')
                }}</span>
            </div>
            <div
                v-if="Object.keys(errors).length"
                class="s3-notice feedback-error"
                role="alert"
            >
                <strong>{{ tr('invalid') }}</strong>
                <p v-for="(message, key) in errors" :key="key">{{ message }}</p>
                <button class="fp-outline" @click="router.reload()">
                    {{ tr('reload') }}
                </button>
            </div>
            <div v-if="editing && !editable" class="fp-card s3-notice warning">
                {{ tr('locked') }}
            </div>
            <div v-else-if="editing && n < 2" class="fp-card s3-stack">
                <h2>{{ tr('need_entrants') }}</h2>
                <p>{{ tr('approved_entrants') }}: {{ n }} / {{ entryCount }}</p>
                <Link :href="base+'/entries'" class="fp-primary">{{
                    tr('manage_rosters')
                }}</Link>
            </div>
            <template v-else-if="editing">
                <div class="s3-stepper">
                    <div
                        v-for="(s, i) in steps"
                        :key="s"
                        :class="{ active: step === i, done: step > i }"
                    >
                        <span>{{ step > i ? '✓' : i + 1 }}</span
                        ><strong>{{ tr(s) }}</strong>
                    </div>
                </div>
                <div class="s3-grid">
                    <section class="s3-panel">
                        <div class="s3-pad">
                            <template v-if="step === 0">
                                <h2>{{ tr('choose_format') }}</h2>
                                <div class="s3-options">
                                    <button
                                        v-for="f in formats"
                                        :key="f.key"
                                        type="button"
                                        class="s3-option"
                                        :class="{
                                            selected: form.format === f.key,
                                        }"
                                        :aria-pressed="form.format === f.key"
                                        :disabled="
                                            (f.key === 'group' && n < 4) ||
                                            (revision && f.key === 'league')
                                        "
                                        @click="choose(f.key)"
                                    >
                                        <component
                                            :is="f.icon"
                                            :size="30"
                                        /><Check
                                            v-if="form.format === f.key"
                                            class="s3-check"
                                            :size="20"
                                        /><strong>{{ tr(f.key) }}</strong
                                        ><small>{{
                                            tr(f.key + '_desc')
                                        }}</small>
                                    </button>
                                </div>
                                <p v-if="n < 4" class="s3-muted">
                                    {{ tr('group_min') }}
                                </p>
                                <div class="s3-line"></div>
                                <h2>{{ tr('approved_entrants') }}</h2>
                                <p class="s3-muted">
                                    {{ tr('approved_desc') }}
                                </p>
                                <ul class="s3-entrant-list">
                                    <li v-for="e in entrants" :key="e.id">
                                        <Check :size="16" />{{ e.name
                                        }}<span class="fp-badge positive">{{
                                            tr('approved')
                                        }}</span>
                                    </li>
                                </ul>
                                <div
                                    v-if="entryCount > n"
                                    class="s3-notice warning s3-notice-with-action"
                                >
                                    <p>{{ tr('unapproved') }}</p>
                                    <div class="s3-notice-actions">
                                        <Link
                                            :href="base+'/entries'"
                                            class="fp-outline"
                                            >{{ tr('manage_rosters') }}</Link
                                        >
                                    </div>
                                </div>
                            </template>
                            <template v-else-if="step === 1">
                                <template v-if="form.format === 'group'">
                                    <h2>
                                        {{ tr(custom ? 'custom' : 'capacity') }}
                                    </h2>
                                    <template v-if="!custom"
                                        ><div class="s3-split">
                                            <label
                                                >{{ tr('group_count')
                                                }}<input
                                                    v-model.number="groupCount"
                                                    type="number"
                                                    min="2"
                                                    :max="Math.floor(n / 2)"
                                                    @change="balance" /></label
                                            ><label
                                                >{{ tr('rounds')
                                                }}<select
                                                    v-model.number="form.rounds"
                                                >
                                                    <option :value="1">
                                                        {{ tr('single') }}
                                                    </option>
                                                    <option :value="2">
                                                        {{ tr('double') }}
                                                    </option>
                                                </select></label
                                            >
                                        </div>
                                        <div class="s3-groups">
                                            <article
                                                v-for="(_, i) in form.groups"
                                                :key="i"
                                                class="s3-group"
                                            >
                                                <header>
                                                    <strong>{{
                                                        groupName(i)
                                                    }}</strong>
                                                </header>
                                                <div class="s3-inner">
                                                    <label
                                                        >{{ tr('entries')
                                                        }}<input
                                                            v-model.number="
                                                                form.groups[i]
                                                            "
                                                            type="number"
                                                            min="2"
                                                            :max="n"
                                                    /></label>
                                                </div>
                                            </article>
                                        </div>
                                        <p
                                            class="s3-notice"
                                            :class="
                                                capacityValid ? '' : 'warning'
                                            "
                                        >
                                            {{
                                                form.groups.reduce(
                                                    (a, b) => a + Number(b),
                                                    0,
                                                )
                                            }}
                                            / {{ n }} ·
                                            {{
                                                tr(
                                                    capacityValid
                                                        ? 'valid'
                                                        : 'capacity_error',
                                                )
                                            }}
                                        </p>
                                        <p
                                            v-if="
                                                capacityValid &&
                                                new Set(form.groups).size > 1
                                            "
                                            class="s3-notice warning"
                                        >
                                            {{ tr('asymmetry') }}
                                        </p>
                                        <div class="s3-line"></div>
                                        <label
                                            >{{ tr('template')
                                            }}<select
                                                v-model="placementTemplate"
                                                @change="
                                                    placementTemplate ===
                                                    'custom'
                                                        ? (custom = true)
                                                        : autoPaths()
                                                "
                                            >
                                                <option
                                                    v-if="
                                                        form.groups.length === 2
                                                    "
                                                    value="final_third"
                                                >
                                                    {{ tr('final_third') }}
                                                </option>
                                                <option value="semis">
                                                    {{
                                                        tr(
                                                            form.groups
                                                                .length <= 4
                                                                ? 'semis'
                                                                : 'automatic_progression',
                                                        )
                                                    }}
                                                </option>
                                                <option value="custom">
                                                    {{ tr('custom') }}
                                                </option>
                                            </select></label
                                        >
                                        <div class="s3-row">
                                            <h2>{{ tr('paths') }}</h2>
                                            <button
                                                class="fp-outline"
                                                @click="
                                                    custom = true;
                                                    placementTemplate =
                                                        'custom';
                                                "
                                            >
                                                {{ tr('customize') }}
                                            </button>
                                        </div>
                                        <div class="s3-stack">
                                            <div
                                                v-for="(m, i) in form.matches"
                                                :key="i"
                                                class="s3-path"
                                            >
                                                <strong>{{
                                                    pathName(m.name)
                                                }}</strong>
                                                <div>
                                                    <span>{{
                                                        label(
                                                            m.home,
                                                            form.matches,
                                                        )
                                                    }}</span
                                                    ><span class="s3-vs"
                                                        >vs</span
                                                    ><span>{{
                                                        label(
                                                            m.away,
                                                            form.matches,
                                                        )
                                                    }}</span>
                                                </div>
                                            </div>
                                        </div>
                                        <p class="s3-muted">
                                            {{ tr('eliminated') }}
                                        </p>
                                        <p
                                            v-if="!pathsValid"
                                            class="s3-notice warning"
                                        >
                                            {{ tr('paths_error') }}
                                        </p></template
                                    >
                                    <template v-else
                                        ><div class="s3-row">
                                            <p class="s3-muted">
                                                {{ tr('qualification') }}
                                            </p>
                                            <button
                                                class="fp-outline"
                                                @click="
                                                    placementTemplate =
                                                        form.groups.length === 2
                                                            ? 'final_third'
                                                            : 'semis';
                                                    autoPaths();
                                                "
                                            >
                                                {{ tr('reset_template') }}
                                            </button>
                                        </div>
                                        <div class="s3-stack">
                                            <article
                                                v-for="(m, i) in form.matches"
                                                :key="i"
                                                class="s3-group"
                                            >
                                                <header>
                                                    <strong
                                                        >{{ tr('match') }}
                                                        {{ i + 1 }}</strong
                                                    ><button
                                                        class="s3-danger"
                                                        @click="removePath(i)"
                                                    >
                                                        {{ tr('remove') }}
                                                    </button>
                                                </header>
                                                <div class="s3-inner">
                                                    <label
                                                        >{{ tr('match_name')
                                                        }}<input
                                                            :value="
                                                                pathName(m.name)
                                                            "
                                                            @input="
                                                                m.name = (
                                                                    $event.target as HTMLInputElement
                                                                ).value
                                                            "
                                                            maxlength="80"
                                                    /></label>
                                                    <div class="s3-split">
                                                        <label
                                                            >{{
                                                                tr(
                                                                    'home_source',
                                                                )
                                                            }}<select
                                                                v-model="m.home"
                                                            >
                                                                <option
                                                                    value=""
                                                                >
                                                                    {{
                                                                        tr(
                                                                            'select',
                                                                        )
                                                                    }}
                                                                </option>
                                                                <option
                                                                    v-for="v in options(
                                                                        i,
                                                                    )"
                                                                    :key="v"
                                                                    :value="v"
                                                                >
                                                                    {{
                                                                        label(
                                                                            v,
                                                                            form.matches,
                                                                        )
                                                                    }}
                                                                </option>
                                                            </select></label
                                                        ><label
                                                            >{{
                                                                tr(
                                                                    'away_source',
                                                                )
                                                            }}<select
                                                                v-model="m.away"
                                                            >
                                                                <option
                                                                    value=""
                                                                >
                                                                    {{
                                                                        tr(
                                                                            'select',
                                                                        )
                                                                    }}
                                                                </option>
                                                                <option
                                                                    v-for="v in options(
                                                                        i,
                                                                    )"
                                                                    :key="v"
                                                                    :value="v"
                                                                >
                                                                    {{
                                                                        label(
                                                                            v,
                                                                            form.matches,
                                                                        )
                                                                    }}
                                                                </option>
                                                            </select></label
                                                        >
                                                    </div>
                                                </div>
                                            </article>
                                        </div>
                                        <button
                                            class="fp-outline s3-add-match"
                                            @click="
                                                form.matches.push({
                                                    name: '',
                                                    home: '',
                                                    away: '',
                                                })
                                            "
                                        >
                                            <Plus :size="16" />{{
                                                tr('add_match')
                                            }}
                                        </button>
                                        <p
                                            class="s3-notice"
                                            :class="pathsValid ? '' : 'warning'"
                                        >
                                            {{
                                                tr(
                                                    pathsValid
                                                        ? 'valid'
                                                        : 'paths_error',
                                                )
                                            }}
                                        </p></template
                                    >
                                </template>
                                <template v-else-if="form.format === 'league'"
                                    ><h2>{{ tr('league') }}</h2>
                                    <p class="s3-muted">
                                        {{ tr('league_hint') }}
                                    </p>
                                    <label
                                        >{{ tr('rounds')
                                        }}<select v-model.number="form.rounds">
                                            <option :value="1">
                                                {{ tr('single') }}
                                            </option>
                                            <option :value="2">
                                                {{ tr('double') }}
                                            </option>
                                        </select></label
                                    >
                                    <div class="s3-notice">
                                        <strong>{{ tr('no_draw') }}</strong>
                                        <p>
                                            {{ n }} {{ tr('entries') }} ·
                                            {{ validCount }} {{ tr('matches') }}
                                        </p>
                                    </div></template
                                >
                                <template v-else
                                    ><h2>{{ tr('knockout') }}</h2>
                                    <p class="s3-muted">{{ tr('bye_hint') }}</p>
                                    <div class="s3-split">
                                        <div class="s3-notice">
                                            {{ tr('bracket') }}: {{ capacity }}
                                        </div>
                                        <div class="s3-notice">
                                            {{ tr('bye') }}: {{ capacity - n }}
                                        </div>
                                    </div>
                                    <label v-if="n >= 4" class="s3-checkbox"
                                        ><input
                                            v-model="form.third_place"
                                            type="checkbox"
                                        />{{ tr('third_place') }}</label
                                    >
                                    <h3>{{ tr('preview_slots') }}</h3>
                                    <div class="s3-stack">
                                        <div
                                            v-for="r in knockoutRounds"
                                            :key="r.round"
                                            class="s3-path"
                                        >
                                            <strong>{{
                                                r.round ===
                                                knockoutRounds.length
                                                    ? tr('final')
                                                    : tr('round') +
                                                      ' ' +
                                                      r.round
                                            }}</strong>
                                            <p>
                                                {{ r.count }}
                                                {{ tr('matches') }}
                                            </p>
                                        </div>
                                    </div></template
                                >
                            </template>
                            <template v-else-if="step === 2">
                                <h2>{{ tr('rules') }}</h2>
                                <div class="s3-triple">
                                    <label
                                        >{{ tr('players')
                                        }}<input
                                            :value="form.players_per_side"
                                            readonly /></label
                                    ><label
                                        >{{ tr('substitutes')
                                        }}<input
                                            :value="form.substitutes_limit"
                                            readonly /></label
                                    ><label
                                        >{{ tr('duration')
                                        }}<input
                                            v-model.number="form.duration"
                                            type="number"
                                            min="1"
                                            max="180"
                                            :placeholder="tr('select')"
                                    /></label>
                                </div>
                                <template v-if="form.format !== 'knockout'"
                                    ><div class="s3-line"></div>
                                    <h2>{{ tr('points') }}</h2>
                                    <div class="s3-triple">
                                        <label
                                            >{{ tr('win')
                                            }}<input
                                                v-model.number="form.points.win"
                                                type="number"
                                                min="0"
                                                max="100" /></label
                                        ><label
                                            >{{ tr('tie')
                                            }}<input
                                                v-model.number="
                                                    form.points.draw
                                                "
                                                type="number"
                                                min="0"
                                                max="100" /></label
                                        ><label
                                            >{{ tr('loss')
                                            }}<input
                                                v-model.number="
                                                    form.points.loss
                                                "
                                                type="number"
                                                min="0"
                                                max="100"
                                        /></label>
                                    </div>
                                    <div class="s3-line"></div>
                                    <h2>{{ tr('tie_order') }}</h2>
                                    <p class="s3-muted">{{ tr('tie_hint') }}</p>
                                    <div class="s3-rule-row">
                                        <span>1</span
                                        ><strong>{{ tr('points') }}</strong>
                                    </div>
                                    <div class="s3-rule-row">
                                        <span>2</span
                                        ><select
                                            v-model="form.tiebreak[0]"
                                            @change="
                                                form.tiebreak[1] =
                                                    form.tiebreak[0] === 'gd'
                                                        ? 'gs'
                                                        : 'gd'
                                            "
                                        >
                                            <option value="gd">
                                                {{ tr('gd') }}
                                            </option>
                                            <option value="gs">
                                                {{ tr('gs') }}
                                            </option>
                                        </select>
                                    </div>
                                    <div class="s3-rule-row">
                                        <span>3</span
                                        ><strong>{{
                                            tr(form.tiebreak[1])
                                        }}</strong>
                                    </div>
                                    <label
                                        >{{ tr('final_resolution')
                                        }}<select
                                            v-model="form.final_resolution"
                                        >
                                            <option :value="null">
                                                {{ tr('select') }}
                                            </option>
                                            <option value="playoff">
                                                {{ tr('playoff') }}
                                            </option>
                                            <option value="penalties">
                                                {{ tr('penalties') }}
                                            </option>
                                        </select></label
                                    ></template
                                >
                                <label v-if="form.format !== 'league'"
                                    >{{ tr('knockout_tie')
                                    }}<select v-model="form.knockout_tie">
                                        <option :value="null">
                                            {{ tr('select') }}
                                        </option>
                                        <option value="penalties">
                                            {{ tr('penalties') }}
                                        </option>
                                        <option value="extra_time">
                                            {{ tr('extra_time') }}
                                        </option>
                                    </select></label
                                >
                                <p class="s3-notice">{{ tr('no_hidden') }}</p>
                                <p v-if="!rulesValid" class="s3-muted">
                                    {{ tr('complete_rules') }}
                                </p>
                            </template>
                            <template v-else
                                ><div
                                    class="s3-notice"
                                    :class="revision ? 'warning' : ''"
                                >
                                    {{
                                        tr(
                                            revision
                                                ? 'reviewed_inputs'
                                                : 'review_hint',
                                        )
                                    }}
                                </div>
                                <p v-if="revision" class="s3-notice warning">
                                    {{ tr('reason') }}: {{ reason }}
                                </p>
                                <DrawSnapshot
                                    :rules="form"
                                    :entrants="entrants"
                                /><label class="s3-checkbox"
                                    ><input
                                        type="checkbox"
                                        v-model="accepted"
                                    />{{ tr('ack_exclusions') }}</label
                                ></template
                            >
                        </div>
                        <footer class="s3-foot">
                            <button
                                v-if="step > 0"
                                class="fp-outline"
                                @click="custom ? (custom = false) : back()"
                            >
                                <ArrowLeft :size="16" />{{ tr('back') }}</button
                            ><Link
                                v-else-if="!revision"
                                :href="base"
                                class="fp-outline"
                                >{{ ct('back_entries') }}</Link
                            ><button v-else class="fp-outline" @click="reset">
                                {{ tr('cancel') }}
                            </button>
                            <button
                                v-if="step === 0"
                                class="fp-primary"
                                :disabled="!form.format"
                                @click="next"
                            >
                                {{ tr('continue')
                                }}<ArrowRight :size="16" /></button
                            ><button
                                v-else-if="step === 1"
                                class="fp-primary"
                                :disabled="!structureValid"
                                @click="custom ? (custom = false) : next()"
                            >
                                {{ tr(custom ? 'save_progression' : 'continue')
                                }}<ArrowRight :size="16" /></button
                            ><button
                                v-else-if="step === 2"
                                class="fp-primary"
                                :disabled="!rulesValid"
                                @click="next"
                            >
                                {{ tr('review')
                                }}<ArrowRight :size="16" /></button
                            ><button
                                v-else
                                class="fp-primary"
                                :disabled="!accepted || busy"
                                @click="dialog = 'publish'"
                            >
                                {{ tr('publish') }}<ArrowRight :size="16" />
                            </button>
                        </footer>
                    </section>
                    <aside class="s3-panel s3-pad s3-summary">
                        <h2>{{ tr('summary') }}</h2>
                        <dl>
                            <div>
                                <dt>{{ tr('entries') }}</dt>
                                <dd>{{ n }}</dd>
                            </div>
                            <div>
                                <dt>{{ tr('format_label') }}</dt>
                                <dd>
                                    {{ form.format ? tr(form.format) : '—' }}
                                </dd>
                            </div>
                            <div v-if="form.format === 'group'">
                                <dt>{{ tr('capacity') }}</dt>
                                <dd>{{ form.groups.join(' + ') }}</dd>
                            </div>
                            <div>
                                <dt>{{ tr('matches') }}</dt>
                                <dd>{{ validCount }}</dd>
                            </div>
                        </dl>
                        <p
                            class="s3-notice"
                            :class="structureValid ? '' : 'warning'"
                        >
                            {{
                                tr(
                                    !form.format
                                        ? 'count_hint'
                                        : structureValid
                                          ? 'valid'
                                          : !capacityValid
                                            ? 'capacity_error'
                                            : 'paths_error',
                                )
                            }}
                        </p>
                    </aside>
                </div>
            </template>
            <template v-else-if="latest">
                <div class="s3-grid">
                    <div class="s3-stack">
                        <section v-if="waiting" class="s3-panel">
                            <div class="s3-pad">
                                <p class="s3-notice">
                                    {{ tr('ready_hint') }}
                                </p>
                                <p v-if="official" class="s3-notice warning">
                                    {{ tr('prior') }}
                                </p>
                                <DrawSnapshot
                                    :rules="latest.rules"
                                    :entrants="latest.entrants"
                                />
                            </div>
                            <footer class="s3-foot">
                                <Link
                                    :href="
                                        '/competitions/' +
                                        competition.id +
                                        '/draw'
                                    "
                                    class="fp-outline"
                                    >{{ tr('view_public_rules') }}</Link
                                ><button
                                    v-if="editable"
                                    class="fp-primary"
                                    @click="dialog = 'draw'"
                                >
                                    {{ tr('run') }}<ArrowRight :size="16" />
                                </button>
                            </footer>
                        </section>
                        <section
                            v-if="official && officialRules"
                            class="s3-panel"
                        >
                            <div class="s3-pad">
                                <p class="s3-notice feedback-success">
                                    <strong>{{ tr('committed') }}</strong
                                    ><br />{{ tr('drawn_at') }}: {{ time(official.drawn_at) }}
                                </p>
                                <DrawSnapshot
                                    :rules="officialRules.rules"
                                    :entrants="officialRules.entrants"
                                    :draw="official"
                                />
                            </div>
                            <footer class="s3-foot">
                                <p class="s3-muted">{{ tr('count_hint') }}</p>
                                <Link
                                    :href="
                                        '/competitions/' +
                                        competition.id +
                                        '/draw'
                                    "
                                    class="fp-primary"
                                    >{{ tr('public') }}<ExternalLink :size="16"
                                /></Link>
                            </footer>
                        </section>
                        <section v-if="!waiting && !official" class="s3-panel">
                            <div class="s3-pad">
                                <p class="s3-notice">{{ tr('rules_only') }}</p>
                                <DrawSnapshot
                                    :rules="latest.rules"
                                    :entrants="latest.entrants"
                                />
                            </div>
                            <footer class="s3-foot">
                                <Link
                                    :href="
                                        '/competitions/' +
                                        competition.id +
                                        '/draw'
                                    "
                                    class="fp-primary"
                                    >{{ tr('view_public_rules') }}</Link
                                >
                            </footer>
                        </section>
                        <section v-if="draws.length > 1 || (draws.length && editable && !waiting && official)" class="s3-panel s3-pad">
                            <div class="s3-row">
                                <h2>{{ tr('official') }}</h2>
                                <button
                                    v-if="editable && !waiting && official"
                                    class="fp-outline"
                                    @click="dialog = 'redraw'"
                                >
                                    {{ tr('manage') }}
                                </button>
                            </div>
                            <details v-if="draws.length > 1" class="fp-records">
                                <summary>{{ tr('history') }}</summary>
                                <div
                                    v-for="d in draws"
                                    :key="d.id"
                                    class="s3-history"
                                >
                                    <strong
                                        >{{ tr('draw_number') }} #{{ d.number }} ·
                                        {{
                                            tr(
                                                d.id === official?.id
                                                    ? 'current'
                                                    : 'superseded',
                                            )
                                        }}</strong
                                    >
                                    <p>{{ time(d.drawn_at) }}</p>
                                    <p v-if="versions.find(v => v.id === d.rule_id)?.reason" class="s3-muted">
                                        {{ tr('reason') }}: {{ versions.find(v => v.id === d.rule_id)?.reason }}
                                    </p>
                                </div>
                            </details>
                        </section>
                    </div>
                    <aside class="s3-panel s3-pad">
                        <h2>{{ tr('summary') }}</h2>
                        <dl>
                            <div>
                                <dt>{{ tr('format_label') }}</dt>
                                <dd>{{ tr(displayed.format) }}</dd>
                            </div>
                            <div>
                                <dt>{{ tr('published_at') }}</dt>
                                <dd>{{ time(latest.published_at) }}</dd>
                            </div>
                        </dl>
                        <p class="s3-notice">
                            {{ tr(waiting ? 'one_draw' : 'draw_locked') }}
                        </p>
                        <template v-if="cw?.has_source"><p class="s3-muted">{{ ct('fixture_status_hint', {published:cw.published,ready:cw.ready,needs:cw.needs_schedule}) }}</p><Link :href="tabUrl('fixtures')" class="fp-outline">{{ ct('view_fixtures') }}</Link></template><p v-else class="s3-muted">{{ tr('no_matches') }}</p>
                    </aside>
                </div>
            </template>
            <Dialog
                :open="dialog !== null"
                @update:open="
                    (v) => {
                        if (!v && !busy) dialog = null;
                    }
                "
                ><DialogContent class="s3-dialog"
                    ><DialogHeader
                        ><DialogTitle>{{
                            tr(
                                dialog === 'draw'
                                    ? 'confirm_draw'
                                    : dialog === 'redraw'
                                      ? 'redraw'
                                      : 'confirm_publish',
                            )
                        }}</DialogTitle
                        ><DialogDescription>{{
                            competition.name
                        }}</DialogDescription></DialogHeader
                    >
                    <div class="s3-dialog-body">
                        <template v-if="dialog === 'redraw'"
                            ><div class="s3-notice warning">
                                {{ tr('redraw_hint') }}
                            </div>
                            <label
                                >{{ tr('reason')
                                }}<textarea
                                    v-model="reason"
                                    maxlength="1000"
                                    rows="4"
                                /></label
                            ><label class="s3-checkbox"
                                ><input type="checkbox" v-model="reviewed" />{{
                                    tr('reviewed')
                                }}</label
                            ></template
                        >
                        <p v-else class="s3-notice warning">
                            {{
                                tr(
                                    dialog === 'draw'
                                        ? 'one_draw'
                                        : 'review_hint',
                                )
                            }}
                        </p>
                        <p v-if="dialog !== 'redraw'">
                            {{ tr('entries') }}: {{ n }} ·
                            {{ tr('format_label') }}:
                            {{
                                tr(
                                    dialog === 'draw'
                                        ? (latest?.rules.format ?? 'pending')
                                        : form.format,
                                )
                            }}
                        </p>
                    </div>
                    <div class="s3-foot">
                        <button
                            class="fp-outline"
                            :disabled="busy"
                            @click="dialog = null"
                        >
                            {{ tr('cancel') }}</button
                        ><button
                            v-if="dialog === 'redraw'"
                            class="fp-primary"
                            :disabled="!reason.trim() || !reviewed"
                            @click="revise"
                        >
                            {{ tr('review_revised') }}</button
                        ><button
                            v-else
                            class="fp-primary"
                            :disabled="busy"
                            @click="dialog === 'draw' ? run() : publish()"
                        >
                            {{ tr(dialog === 'draw' ? 'confirm' : 'publish') }}
                        </button>
                    </div></DialogContent
                ></Dialog
            >
        </div></WorkspaceLayout
    >
</template>
