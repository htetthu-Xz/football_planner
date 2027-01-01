<script lang="ts">
const deliveredFeedback = new Set<string>();
</script>
<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';
import { Toaster, toast } from 'vue-sonner';
import 'vue-sonner/style.css';
import PreferenceControls from './PreferenceControls.vue';
import NotificationBell from './NotificationBell.vue';
import CompetitionWorkspaceHeader from './CompetitionWorkspaceHeader.vue';
import { useCompetitionWorkspace } from '@/composables/useCompetitionWorkspace';
import { useFootball } from '@/composables/useFootball';
import {
    LayoutDashboard,
    Users,
    Settings,
    UserRound,
    LogOut,
    Menu,
    X,
    CircleCheck, CircleX, Info, TriangleAlert,
    CalendarDays,
    Trophy,
    ClipboardList,
    Megaphone,
} from '@lucide/vue';
const props = defineProps<{ section: string }>();
const { t, user, theme, page } = useFootball();
const menu = ref(false);
const { context: competitionContext } = useCompetitionWorkspace();
const url = computed(() => usePage().url);
const st = (key: string) =>
    (key === 'training' ? (page.props.trainingCopy as Record<string, string> | undefined)?.[key] : undefined) ??
    (page.props.noticeCopy as Record<string, string> | undefined)?.[key] ??
    (page.props.resultCopy as Record<string, string> | undefined)?.[key] ??
    (page.props.matchCopy as Record<string, string> | undefined)?.[key] ??
    (page.props.stageCopy as Record<string, string> | undefined)?.[key] ??
    t(key);
// Flash IDs distinguish repeated identical saves and prevent stale partial
// reloads or remounts from emitting the same message twice.
const flash = computed(() => page.props.flash as { message?: string; feedback_id?: string | null } | undefined);
function showFlash() {
    const id = flash.value?.feedback_id;
    const message = flash.value?.message;
    if (!id || !message || deliveredFeedback.has(id)) return;
    deliveredFeedback.add(id);
    if (deliveredFeedback.size > 64) {
        const oldest = deliveredFeedback.values().next().value;
        if (oldest) deliveredFeedback.delete(oldest);
    }
    toast.success(message, { id });
}
onMounted(showFlash);
watch(() => flash.value?.feedback_id, showFlash, { flush: 'post' });
const nav = [

    { href: '/dashboard', key: 'dashboard', icon: LayoutDashboard },
    {
        href: '/admin/committee-members',
        key: 'committee_members',
        icon: Users,
        admin: true,
    },
    {
        href: '/admin/settings',
        key: 'system_settings',
        icon: Settings,
        admin: true,
    },
    {
        href: '/committee/seasons',
        key: 'seasons',
        icon: CalendarDays,
        roles: ['committee'],
    },
    {
        href: '/committee/teams',
        key: 'teams',
        icon: Users,
        roles: ['committee'],
    },
    {
        href: '/committee/competitions',
        key: 'competitions',
        icon: Trophy,
        roles: ['committee'],
    },
    {
        href: '/my/matches',
        key: 'my_matches',
        icon: CalendarDays,
        roles: ['player', 'coach'],
    },
    {
        href: '/committee/coaches',
        key: 'coach_accounts',
        icon: Users,
        roles: ['committee'],
    },
    {
        href: '/my/teams',
        key: 'my_teams',
        icon: Users,
        roles: ['player', 'coach'],
    },
    {
        href: '/my/rosters',
        key: 'my_rosters',
        icon: ClipboardList,
        roles: ['player'],
        captain: true,
    },
    { href: '/my/training', key: 'training', icon: CalendarDays, roles: ['player', 'coach'] },
    { href: '/announcements', key: 'announcements', icon: Megaphone, roles: ['committee', 'coach', 'player'] },
];
</script>
<template>
    <div class="fp-workspace" :class="{ 's8-notification-workspace': props.section==='notifications' }">
        <button
            v-if="menu"
            class="fp-mobile-overlay"
            @click="menu = false"
            :aria-label="t('close')"
        ></button>
        <aside class="fp-sidebar" :class="{ open: menu }">
            <div class="fp-side-brand">
                <Link href="/" class="fp-wordmark">UCSH<br />FOOTBALL</Link>
                <div class="brand-rule"></div>
                <small
                    >{{ user ? t(user.role) : ''
                    }}{{
                        page.props.captain ? ' · ' + st('captain') : ''
                    }}</small
                ><button
                    type="button"
                    class="fp-sidebar-close"
                    @click="menu = false"
                    :aria-label="t('close')"
                >
                    <X :size="21" />
                </button>
            </div>
            <nav class="fp-nav" :aria-label="t('workspace')">
                <template v-for="n in nav" :key="n.key"
                    ><Link
                        v-if="
                            (!n.admin || user?.role === 'admin') &&
                            (!n.roles || n.roles.includes(user?.role ?? '')) &&
                            (!n.captain || page.props.captain)
                        "
                        :href="n.href"
                        class="fp-nav-link"
                        :class="{
                            active: competitionContext
                                ? n.key === 'competitions'
                                : (url.startsWith(n.href) || (n.key==='teams' && (url.startsWith('/committee/rosters') || url.startsWith('/committee/players')))),
                        }"
                        :aria-current="
                            (
                                competitionContext
                                    ? n.key === 'competitions'
                                    : (url.startsWith(n.href) || (n.key==='teams' && (url.startsWith('/committee/rosters') || url.startsWith('/committee/players'))))
                            )
                                ? 'page'
                                : undefined
                        "
                        @click="menu = false"
                        ><component
                            :is="n.icon"
                            :size="20"
                            aria-hidden="true"
                        /><span>{{ st(n.key) }}</span></Link
                    ></template
                >
            </nav>
            <div class="fp-nav-bottom">
                <Link
                    href="/profile"
                    class="fp-nav-link"
                    :class="{ active: url.startsWith('/profile') }"
                    @click="menu = false"
                    ><UserRound :size="20" /><span>{{
                        t('my_profile')
                    }}</span></Link
                ><button
                    class="fp-nav-link"
                    type="button"
                    @click="router.post('/logout')"
                >
                    <LogOut :size="20" /><span>{{ t('sign_out') }}</span>
                </button>
            </div>
        </aside>
        <div class="fp-workspace-main">
            <header class="fp-topbar">
                <button
                    type="button"
                    class="fp-menu-toggle fp-outline icon-button"
                    @click="menu = true"
                    :aria-label="t('workspace')"
                >
                    <Menu :size="20" />
                </button>
                <div class="fp-breadcrumb">
                    <span>{{
                        user?.role === 'admin' ? t('admin') : t('workspace')
                    }}</span
                    ><span>/</span
                    ><strong>{{
                        st(competitionContext ? 'competitions' : props.section)
                    }}</strong>
                </div>
                <div class="fp-top-actions">
                    <NotificationBell v-if="user" /><PreferenceControls /><Link
                        href="/profile"
                        class="fp-avatar-button"
                        ><span class="fp-avatar">{{
                            user?.name?.slice(0, 1).toUpperCase() || 'U'
                        }}</span
                        ><span class="fp-account-name">{{
                            user?.name
                        }}</span></Link
                    >
                </div>
            </header>
            <main class="fp-content">
                <CompetitionWorkspaceHeader v-if="competitionContext" /><slot />
            </main>
        </div>
        <Toaster :theme="theme" class="fp-feedback-toaster" position="top-right" :rich-colors="false" close-button close-button-position="top-right" :offset="{top:80,right:20}" :mobile-offset="{top:72,right:12,left:12}" :toast-options="{closeButtonAriaLabel:t('close')}">
            <template #success-icon><CircleCheck :size="19" aria-hidden="true"/></template>
            <template #info-icon><Info :size="19" aria-hidden="true"/></template>
            <template #warning-icon><TriangleAlert :size="19" aria-hidden="true"/></template>
            <template #error-icon><CircleX :size="19" aria-hidden="true"/></template>
            <template #close-icon><X :size="16" aria-hidden="true"/></template>
        </Toaster>
    </div>
</template>
