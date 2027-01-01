<script setup lang="ts">
import {
    type Rules,
    type Entrant,
    type Draw,
    useCompetitionDraw,
} from '@/composables/useCompetitionDraw';
import { computed } from 'vue';
const props = defineProps<{
    rules: Rules;
    entrants: Entrant[];
    draw?: Draw | null;
}>();
const { tr, groupName, label, time, matchCount, pathName } =
    useCompetitionDraw();
const team = (id: number | null) =>
    id === null
        ? tr('none')
        : (props.entrants.find((e) => e.id === id)?.name ?? tr('pending'));
type Side = { team?: number; winner?: number; loser?: number };
type BracketFixture = {
    kind: string;
    round: number;
    index: number;
    home: Side;
    away: Side;
};
const bracketMatches = computed(() =>
    ((props.draw?.fixtures ?? []) as BracketFixture[]).filter(
        (f) => f.kind === 'knockout' || f.kind === 'third_place',
    ),
);
const finalRound = computed(() =>
    Math.max(
        1,
        ...bracketMatches.value
            .filter((f) => f.kind === 'knockout')
            .map((f) => f.round),
    ),
);
const fixtureName = (f: BracketFixture) => {
    const ordinal =
        bracketMatches.value
            .filter((m) => m.kind === 'knockout' && m.round === f.round)
            .findIndex((m) => m.index === f.index) + 1;
    return f.kind === 'third_place'
        ? tr('third')
        : f.round === finalRound.value
          ? tr('final')
          : f.round === finalRound.value - 1
            ? tr('semi') + ' ' + ordinal
            : tr('round') + ' ' + f.round + ' · ' + tr('match') + ' ' + ordinal;
};
const sideLabel = (s: Side) =>
    s.team !== undefined
        ? team(s.team)
        : tr(s.winner !== undefined ? 'winner' : 'loser') +
          ' · ' +
          (bracketMatches.value.find((f) => f.index === (s.winner ?? s.loser))
              ? fixtureName(
                    bracketMatches.value.find(
                        (f) => f.index === (s.winner ?? s.loser),
                    )!,
                )
              : tr('pending'));
const size = computed(
    () => 2 ** Math.ceil(Math.log2(Math.max(2, props.entrants.length))),
);
</script>
<template>
    <div class="s3-snapshot">
        <template v-if="!draw"
            ><h2>{{ tr('approved_entrants') }}</h2>
            <div class="s3-chips">
                <span v-for="e in entrants" :key="e.id" class="s3-chip">{{
                    e.name
                }}</span>
            </div>
            <div class="s3-line"></div
        ></template>
        <h2>
            {{
                draw && rules.format === 'group'
                    ? tr('allocation')
                    : tr('structure')
            }}
        </h2>
        <div v-if="rules.format === 'group'" class="s3-groups">
            <article
                v-for="(capacity, i) in rules.groups"
                :key="i"
                class="s3-group"
            >
                <header>
                    <strong>{{ groupName(i) }}</strong
                    ><span class="fp-badge"
                        >{{ capacity }} {{ tr('entries') }}</span
                    >
                </header>
                <ul v-if="draw">
                    <li v-for="id in draw.allocation.groups[i]" :key="id">
                        {{ team(id) }}
                    </li>
                </ul>
                <div v-else class="s3-empty-slots">
                    <span v-for="s in capacity" :key="s"
                        >{{ tr('slot') }} {{ s }}</span
                    >
                </div>
            </article>
        </div>
        <div v-if="rules.format === 'group'" class="s3-stack">
            <p v-if="new Set(rules.groups).size > 1" class="s3-notice warning">
                {{ tr('asymmetry') }}
            </p>
            <h3>{{ tr('paths') }}</h3>
            <div v-for="(m, i) in rules.matches" :key="i" class="s3-path">
                <strong>{{ pathName(m.name) }}</strong>
                <div>
                    <span>{{ label(m.home, rules.matches) }}</span
                    ><span class="s3-vs">vs</span
                    ><span>{{ label(m.away, rules.matches) }}</span>
                </div>
            </div>
            <p class="s3-muted">{{ tr('eliminated') }}</p>
        </div>
        <div v-if="rules.format === 'knockout'" class="s3-stack">
            <p>
                {{ tr('bracket') }}: {{ size }} · {{ tr('bye') }}:
                {{ size - entrants.length }}
            </p>
            <p class="s3-muted">{{ tr('bye_hint') }}</p>
            <div v-if="draw" class="s3-groups">
                <article
                    v-for="(slot, i) in draw.allocation.slots"
                    :key="i"
                    class="s3-group"
                >
                    <header>{{ tr('slot') }} {{ i + 1 }}</header>
                    <ul>
                        <li>{{ team(slot.home) }}</li>
                        <li>{{ team(slot.away) }}</li>
                    </ul>
                </article>
            </div>
            <div v-else class="s3-groups">
                <article v-for="i in size / 2" :key="i" class="s3-group">
                    <header>{{ tr('slot') }} {{ i }}</header>
                    <div class="s3-empty-slots">
                        <span>{{ tr('pending') }}</span
                        ><span>{{ tr('pending') }}</span>
                    </div>
                </article>
            </div>
            <div v-if="draw" class="s3-stack">
                <h3>{{ tr('paths') }}</h3>
                <div v-for="f in bracketMatches" :key="f.index" class="s3-path">
                    <strong>{{ fixtureName(f) }}</strong>
                    <div>
                        <span>{{ sideLabel(f.home) }}</span
                        ><span class="s3-vs">vs</span
                        ><span>{{ sideLabel(f.away) }}</span>
                    </div>
                </div>
            </div>
            <p v-if="!draw && rules.third_place" class="s3-muted">
                {{ tr('third_place') }}
            </p>
        </div>
        <p v-if="rules.format === 'league'" class="s3-notice">
            {{ tr('league_hint') }} {{ tr('no_draw') }}.
        </p>
        <div class="s3-line"></div>
        <div class="s3-split">
            <div>
                <h3>{{ tr('rules') }}</h3>
                <p>
                    {{ rules.players_per_side }} {{ tr('players') }} ·
                    {{ rules.substitutes_limit }} {{ tr('substitutes') }}
                </p>
                <p>{{ tr('duration') }}: {{ rules.duration }}</p>
                <p v-if="rules.knockout_tie">
                    {{ tr('knockout_tie') }}: {{ tr(rules.knockout_tie) }}
                </p>
                <p v-if="rules.registration_deadline">
                    {{ tr('deadline') }}:
                    {{ time(rules.registration_deadline) }}
                </p>
                <p v-if="rules.min_roster && rules.max_roster !== 99">
                    {{ tr('roster_limits') }}: {{ rules.min_roster }}–{{
                        rules.max_roster
                    }}
                </p>
            </div>
            <div>
                <h3>{{ tr('summary') }}</h3>
                <p>
                    {{ tr(rules.format) }} · {{ tr('matches') }}:
                    {{ matchCount(rules, entrants.length) }}
                </p>
                <template v-if="rules.format !== 'knockout'"
                    ><p>
                        {{ tr('rounds') }}:
                        {{ tr(rules.rounds === 1 ? 'single' : 'double') }}
                    </p>
                    <p>
                        {{ tr('win') }} {{ rules.points.win }} · {{ tr('tie') }}
                        {{ rules.points.draw }} · {{ tr('loss') }}
                        {{ rules.points.loss }}
                    </p>
                    <p>
                        {{ tr('points') }} →
                        {{ rules.tiebreak.map(tr).join(' → ') }} →
                        {{ tr(rules.final_resolution ?? 'pending') }}
                    </p></template
                >
            </div>
        </div>
    </div>
</template>
