<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Users, Settings, ArrowRight } from '@lucide/vue';
import WorkspaceLayout from '@/components/football/WorkspaceLayout.vue';
import { useNoticeCenter } from '@/composables/useNoticeCenter';
import NoticeRows from '@/components/football/NoticeRows.vue';
const { recent } = useNoticeCenter();
import { useFootball } from '@/composables/useFootball';
import { useMatches, type Fixture } from '@/composables/useMatches';
defineProps<{
    upcoming: Fixture | null;
    upcomingAction: string;
    recentMatches: Fixture[];
    matchNotices: {
        id: number;
        source?:string;
        title: string;
        target: string;
        read: boolean;
        context: string;
        kickoff: string | null;
        when: string;
    }[];
}>();
const { tr, date } = useMatches();
const { t, user, page } = useFootball();
const st = (key: string) =>
    (page.props.matchCopy as Record<string, string>)?.[key] ??
    (page.props.stageCopy as Record<string, string>)?.[key] ??
    t(key);
</script>
<template>
    <Head :title="t('dashboard')" /><WorkspaceLayout section="dashboard">
        <div class="fp-page-head">
            <div>
                <p class="fp-kicker">{{ t('workspace') }}</p>
                <h1>{{ t('dashboard') }}</h1>
                <p>
                    {{ t('welcome') }}, {{ user?.name }}.
                </p>
            </div>
        </div>
        <div
            v-if="user?.role === 'coach' || user?.role === 'player'"
            class="s4-dashboard"
        >
            <div class="s4-dashboard-matches">
                <section class="fp-card s4-upcoming">
                    <div class="s4-title-row">
                        <h2>{{ tr('upcoming') }}</h2>
                        <span v-if="upcoming" class="fp-badge positive">{{
                            tr('published')
                        }}</span>
                    </div>
                    <template v-if="upcoming">
                        <div class="s4-banner s4-dashboard-banner">
                            <small
                                >{{ upcoming.competition_name }} ·
                                {{ upcoming.phase }}</small
                            >
                            <div class="s4-versus">
                                <strong>{{ upcoming.home }}</strong
                                ><span>VS</span
                                ><strong>{{ upcoming.away }}</strong>
                            </div>
                            <div class="s4-banner-meta">
                                <span>{{ date(upcoming.kickoff) }}</span
                                ><span>{{ upcoming.venue }}</span
                                ><span
                                    >{{ upcoming.duration }}
                                    {{ tr('minutes') }}</span
                                >
                            </div>
                        </div>
                        <div class="s4-title-row s4-dashboard-action">
                            <div>
                                <strong>{{
                                    tr(
                                        upcomingAction === 'open_lineup'
                                            ? 'lineup_submitted'
                                            : upcomingAction ===
                                                'prepare_lineup'
                                              ? 'lineups'
                                              : 'current_schedule',
                                    )
                                }}</strong>
                                <p>
                                    {{
                                        tr(
                                            upcoming.pending
                                                ? 'pending_hint'
                                                : 'lineup_view_hint',
                                        )
                                    }}
                                </p>
                            </div>
                            <Link
                                :href="'/my/matches/' + upcoming.id"
                                class="fp-primary"
                                >{{ tr(upcomingAction) }}</Link
                            >
                        </div>
                    </template>
                    <p v-else>{{ tr('no_upcoming') }}</p>
                </section>
                <section class="fp-card s4-upcoming">
                    <div class="s4-title-row">
                        <h2>{{ tr('my_matches') }}</h2>
                        <Link href="/my/matches" class="fp-outline"
                            >{{ tr('view_all_matches') }}
                            <ArrowRight :size="16"
                        /></Link>
                    </div>
                    <div v-if="recentMatches.length" class="s4-dashboard-list">
                        <div
                            v-for="f in recentMatches"
                            :key="f.id"
                            class="s4-title-row s4-dashboard-match"
                        >
                            <div>
                                <strong>{{ f.home }} vs {{ f.away }}</strong>
                                <p>
                                    {{ f.competition_name }} ·
                                    {{ date(f.kickoff) }} · {{ f.venue }}
                                </p>
                            </div>
                            <Link
                                :href="'/my/matches/' + f.id"
                                class="fp-outline"
                                >{{ tr('view') }}</Link
                            >
                        </div>
                    </div>
                    <p v-else>{{ tr('no_upcoming') }}</p>
                </section>
            </div>
            <section class="fp-card s4-notices">
                <div class="s8-ann-head"><h2>{{ tr('recent') }}</h2><Link href="/notifications" class="fp-outline">{{ (page.props.noticeCopy as Record<string,string>)?.view_all }}</Link></div>
                <div class="s8-inbox-panel"><NoticeRows :rows="recent.slice(0,3)"/></div>
            </section>
        </div>

        <div v-if="user?.role === 'admin'" class="fp-grid-two">
            <Link href="/admin/committee-members" class="fp-card fp-action-card"
                ><Users :size="28" />
                <h2>{{ t('committee_members') }}</h2>
                <ArrowRight :size="20"
            /></Link>
            <Link href="/admin/settings" class="fp-card fp-action-card"
                ><Settings :size="28" />
                <h2>{{ t('system_settings') }}</h2>
                <ArrowRight :size="20"
            /></Link>
        </div>
        <div v-else-if="user?.role === 'committee'" class="fp-grid-two">
            <Link
                v-for="item in [
                    { href: '/committee/seasons', key: 'seasons' },
                    { href: '/committee/teams', key: 'teams' },
                    { href: '/committee/competitions', key: 'competitions' },
                    { href: '/committee/coaches', key: 'coach_accounts' },
                ]"
                :key="item.key"
                :href="item.href"
                class="fp-card fp-action-card"
                ><Users :size="26" />
                <h2>{{ st(item.key) }}</h2>
                <ArrowRight :size="20"
            /></Link>
        </div>
        <div
            v-else-if="user?.role === 'player' || user?.role === 'coach'"
            class="fp-grid-two"
        >
            <Link href="/my/teams" class="fp-card fp-action-card"
                ><Users :size="28" />
                <h2>{{ st('my_teams') }}</h2>
                <ArrowRight :size="20" /></Link
            ><Link
                v-if="page.props.captain"
                href="/my/rosters"
                class="fp-card fp-action-card"
                ><Users :size="28" />
                <h2>{{ st('my_rosters') }}</h2>
                <ArrowRight :size="20"
            /></Link>
        </div>
        <div v-else class="fp-card fp-empty">
            <h2>{{ t(user?.role ?? 'player') }}</h2>
            <p>{{ t('coming_soon') }}</p>
        </div>
    </WorkspaceLayout>
</template>
