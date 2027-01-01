<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import WorkspaceLayout from '@/components/football/WorkspaceLayout.vue';
import PreferenceControls from '@/components/football/PreferenceControls.vue';
import { useFootball } from '@/composables/useFootball';
const { t } = useFootball();
</script>
<template>
    <Head :title="t('system_settings')" /><WorkspaceLayout
        section="system_settings"
    >
        <div class="fp-page-head">
            <div>
                <h1>{{ t('system_settings') }}</h1>
                </div>
        </div>
        <section class="fp-card">
            <h2>{{ t('system_info') }}</h2>
            <dl class="fp-settings-list">
                <div>
                    <dt>{{ t('db_engine') }}</dt>
                    <dd>MySQL</dd>
                </div>
                <div>
                    <dt>{{ t('access') }}</dt>
                    <dd>{{ t('managed_accounts') }}</dd>
                </div>
                <div>
                    <dt>{{ t('roles') }}</dt>
                    <dd>{{ t('committee_members') }}</dd>
                </div>
            </dl>
            <hr />
            <h3>{{ t('preferences') }}</h3>
            <PreferenceControls />
        </section>
    </WorkspaceLayout>
</template>
