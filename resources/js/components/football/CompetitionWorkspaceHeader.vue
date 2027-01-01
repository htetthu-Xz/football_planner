<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import { computed } from 'vue';
import {
    useCompetitionWorkspace,
    type WorkspaceTab,
} from '@/composables/useCompetitionWorkspace';
import { useFootball } from '@/composables/useFootball';
const { context, tr, tabUrl, listUrl } = useCompetitionWorkspace();
const { page, t } = useFootball();
const resultLabel = computed(() => (page.props.resultCopy as Record<string,string>)?.title ?? 'Results & standings');
const label = (key: string) =>
    (page.props.stageCopy as Record<string, string> | undefined)?.[key] ??
    t(key);
const tabs = computed(() => [
    { key: 'overview' as WorkspaceTab, label: tr('overview'), enabled: true },
    { key: 'teams' as WorkspaceTab, label: tr('teams_rosters'), enabled: true },
    {
        key: 'rules' as WorkspaceTab,
        label: tr('rules_draw'),
        enabled:
            !!context.value?.rules_available || context.value?.tab === 'rules',
    },
    {
        key: 'fixtures' as WorkspaceTab,
        label: tr('fixtures_lineups'),
        enabled:
            !!context.value?.fixtures_available ||
            context.value?.tab === 'fixtures',
    },
    ...(context.value?.has_source ? [{key:'results' as WorkspaceTab,label:resultLabel.value,enabled:true}] : []),
]);
const parent = computed(() => {
    if(context.value?.tab==='overview')return {url:'/committee/competitions',label:'back_competitions'};
    if(page.component==='workspace/FixtureDetail')return {url:listUrl('fixtures'),label:'workflow_back_fixtures'};
    if(page.component==='workspace/ResultDetail')return {url:listUrl('results'),label:'workflow_back_results'};
    return {url:tabUrl('overview'),label:'workflow_back_overview'};
});
function select(event: Event) {
    router.get(
        tabUrl((event.target as HTMLSelectElement).value as WorkspaceTab),
    );
}
</script>
<template>
    <section v-if="context" class="cw-header">
        <Link :href="parent.url" class="fp-outline cw-back"
            ><ArrowLeft :size="16" />{{ tr(parent.label) }}</Link
        >
        <div class="cw-title">
            <div>
                <p class="fp-kicker">{{ tr('workspace') }}</p>
                <h1>{{ context.name }}</h1>
                <p>{{ context.season_name }} · {{ tr('internal') }}</p>
            </div>
            <span
                class="fp-badge"
                :class="
                    context.has_source && !context.archived ? 'positive' : ''
                "
                >{{
                    context.archived
                        ? tr('archived')
                        : context.registration_open
                          ? label('season_registration_open')
                          : (page.props.resultCopy as Record<string,string>)?.[context.status] ?? label(context.status)
                }}</span
            >
        </div>
        <nav class="cw-tabs" :aria-label="tr('section')">
            <template v-for="tab in tabs" :key="tab.key">
                <Link
                    v-if="tab.enabled"
                    :href="tabUrl(tab.key)"
                    class="cw-tab"
                    :class="{ active: context.tab === tab.key }"
                    :aria-current="context.tab === tab.key ? 'page' : undefined"
                    >{{ tab.label }}</Link
                >
                <span v-else class="cw-tab disabled" aria-disabled="true"
                    >{{ tab.label
                    }}<small>{{ tr('not_available') }}</small></span
                >
            </template>
        </nav>
        <label class="cw-mobile-tabs fp-field"
            ><span>{{ tr('section') }}</span
            ><select class="fp-input" :value="context.tab" @change="select">
                <option
                    v-for="tab in tabs"
                    :key="tab.key"
                    :value="tab.key"
                    :disabled="!tab.enabled"
                >
                    {{ tab.label
                    }}{{ tab.enabled ? '' : ' · ' + tr('not_available') }}
                </option>
            </select></label
        >
    </section>
</template>
