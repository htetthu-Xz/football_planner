<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { useMatches, type Lineup } from '@/composables/useMatches';
const p = defineProps<{ lineup: Lineup; fixture: number }>();
const { tr, pos } = useMatches();
const editing = ref(p.lineup.editable && p.lineup.status !== 'submitted');
const selections = ref<Record<number, string>>({});
const form = useForm({
    revision: p.lineup.revision,
    submit_lineup: false,
    selection: [] as { member_id: number; selection: string }[],
});
function reset() {
    selections.value = Object.fromEntries(
        p.lineup.members.map((m) => [m.id, m.selection]),
    );
    form.revision = p.lineup.revision;
}
reset();
watch(
    () => p.lineup.revision,
    () => {
        reset();
        editing.value = p.lineup.editable && p.lineup.status !== 'submitted';
    },
);
const starters = computed(
    () =>
        Object.values(selections.value).filter((v) => v === 'starting').length,
);
const subs = computed(
    () =>
        Object.values(selections.value).filter((v) => v === 'substitute')
            .length,
);
const badMember = computed(() =>
    p.lineup.members.some(
        (m) => !m.available && selections.value[m.id] !== 'none',
    ),
);
const invalid = computed(
    () =>
        starters.value > p.lineup.starter_limit ||
        subs.value > p.lineup.sub_limit ||
        badMember.value,
);
function save(submit: boolean) {
    form.submit_lineup = submit;
    form.selection = Object.entries(selections.value)
        .filter(([, v]) => v !== 'none')
        .map(([id, selection]) => ({ member_id: Number(id), selection }));
    form.put('/my/matches/' + p.fixture + '/lineups/' + p.lineup.squad, {
        preserveScroll: true,
        onSuccess: () => {
            if (submit) editing.value = false;
        },
    });
}
</script>
<template>
    <section class="fp-card s4-lineup" :class="{ editing }">
        <div class="s4-title-row">
            <div>
                <h2>{{ lineup.name }}</h2>
                <p>{{ tr(lineup.status) }}</p>
            </div>
            <button
                v-if="lineup.editable && !editing"
                class="fp-outline"
                @click="editing = true"
            >
                {{ tr('update_lineup') }}
            </button>
        </div>
        <aside v-if="editing" class="s4-checklist">
            <h3>{{ tr('lineup_checklist') }}</h3>
            <div v-if="editing" class="s4-counts">
                <div :class="{ bad: starters > lineup.starter_limit }">
                    <span>{{ tr('starting') }}</span
                    ><strong
                        >{{ starters }} / {{ lineup.starter_limit }}</strong
                    >
                </div>
                <div :class="{ bad: subs > lineup.sub_limit }">
                    <span>{{ tr('substitute') }}</span
                    ><strong>{{ subs }} / {{ lineup.sub_limit }}</strong>
                </div>
            </div>
            <p v-if="editing" class="s4-sub">{{ tr('lineup_counts') }}</p>
            <div
                v-if="!invalid && starters === lineup.starter_limit"
                class="s4-check-ready"
            >
                <strong>{{ tr('ready_submit') }}</strong>
                <p>{{ tr('complete_starters') }}</p>
            </div>
            <div class="s4-sub">
                {{ tr('eligible_roster') }}:
                <strong>{{
                    lineup.members.filter((m) => m.available).length
                }}</strong>
            </div>
        </aside>
        <div v-if="invalid && editing" class="s4-alert" role="alert">
            {{ tr(badMember ? 'invalid_member' : 'invalid_count') }}
        </div>
        <div
            v-if="Object.keys(form.errors).length"
            class="s4-alert"
            role="alert"
        >
            <p v-for="(message, key) in form.errors" :key="key">
                {{ message }}
            </p>
        </div>
        <div
            v-if="
                lineup.members.filter((m) => editing || m.selection !== 'none')
                    .length
            "
            class="s4-members"
        >
            <div class="s4-member-header">
                <span>{{ tr('jersey') }}</span
                ><span>{{ tr('player') }} / {{ tr('position') }}</span
                ><span>{{ tr('selection') }}</span>
            </div>
            <div
                v-for="m in lineup.members.filter(
                    (m) => editing || m.selection !== 'none',
                )"
                :key="m.id"
                class="s4-member"
            >
                <span class="s4-jersey">{{ m.jersey }}</span>
                <div>
                    <strong
                        >{{ m.name }}
                        <span v-if="m.self" class="fp-badge">{{
                            tr('you')
                        }}</span></strong
                    ><small
                        >{{ pos(m.position)
                        }}<span v-if="!m.available">
                            · {{ tr('ineligible') }}</span
                        ></small
                    >
                </div>
                <select
                    v-if="editing"
                    v-model="selections[m.id]"
                    class="fp-input"
                    :aria-label="m.name + ' · ' + tr('selection')"
                >
                    <option value="none">{{ tr('none') }}</option>
                    <option value="starting" :disabled="!m.available">
                        {{ tr('starting') }}
                    </option>
                    <option value="substitute" :disabled="!m.available">
                        {{ tr('substitute') }}
                    </option></select
                ><span
                    v-else
                    class="fp-badge"
                    :class="m.selection === 'starting' ? 'positive' : ''"
                    >{{ tr(m.selection) }}</span
                >
            </div>
        </div>
        <p v-else-if="!editing" class="s4-empty-lineup">
            {{ tr('lineup_empty') }}
        </p>
        <div v-if="editing" class="s4-actions s4-lineup-footer">
            <button
                v-if="lineup.status === 'submitted'"
                class="fp-outline"
                @click="
                    reset();
                    editing = false;
                "
            >
                {{ tr('cancel') }}</button
            ><button
                v-else
                class="fp-outline"
                :disabled="invalid || form.processing"
                @click="save(false)"
            >
                {{ tr('save_draft') }}</button
            ><button
                class="fp-primary"
                :disabled="
                    invalid ||
                    starters !== lineup.starter_limit ||
                    form.processing
                "
                @click="save(true)"
            >
                {{
                    tr(
                        lineup.status === 'submitted'
                            ? 'update_lineup'
                            : 'submit',
                    )
                }}
            </button>
        </div>
    </section>
</template>
