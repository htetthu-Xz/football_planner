<script setup lang="ts">
import { temporaryPassword } from '@/lib/temporaryPassword';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import {
    Plus,
    Users,
    CalendarDays,
    Trophy,
    ClipboardList,
    ArrowLeft,
    ArrowRight,
    Search,
    Info,
    Check,
    Pencil,
    KeyRound,
    UserRound,
    ArrowLeftRight,
    Minus,
    Ban,
    ExternalLink,
} from '@lucide/vue';
import { toast } from 'vue-sonner';
import WorkspaceLayout from '@/components/football/WorkspaceLayout.vue';
import {
    Dialog,
    DialogContent,
    DialogTitle,
    DialogDescription,
    DialogHeader,
} from '@/components/ui/dialog';
import { useFootball } from '@/composables/useFootball';
import {useCompetitionWorkspace} from '@/composables/useCompetitionWorkspace';

interface Member {
    full_name: string;
    player_id?: number | null;
    user_id?: number | null; username?: string | null; can_edit_name?: number;
    class_label: string;
    jersey_number: string | number;
    position: string;
}
interface Row {
    id: number;
    name?: string;
    team_name?: string;
    display_name_snapshot?: string;
    season_name?: string;
    competition_name?: string;
    competition_id?: number;
    approved_member_count?: number;
    limits_locked?: boolean;
    class_label?: string;
    season_id?: number;
    season_team_id?: number;
    status?: string;
    competition_status?: string;
    starts_on?: string;
    ends_on?: string;
    teams_count?: number;
    competitions_count?: number;
    players_count?: number;
    coaches_count?: number;
    archived_at?: string | null;
    season_status?: string;
    entries_count?: number;
    can_delete?: boolean;
    can_archive?: boolean;
    draft_awards_count?: number;
    registration_deadline?: string;
    deadline_local?: string;
    min_roster?: number;
    max_roster?: number;
    players_per_side?: number;
    substitutes_limit?: number;
    current_roster_version_id?: number;
    published_roster_version_id?: number;
    latest?: Row | null;
    captain?: Row | null;
    coach?: Row | null;
    entries?: Row[];
    team_roster?: Row | null;
    locked?: boolean;
    version_no?: number;
    revision?: number;
    submitted_at?: string;
    decided_at?: string;
    updated_at?: string;
    decision_reason?: string;
    is_open?: boolean;
    class_locked?: boolean;
    member_count?: number;
    issued_count?: number; accounts_ready?:boolean;
    school_email?: string;
    username?: string;
    student_key?: string;
    user_id?: number;
    player_id?: number;
    must_change_password?: boolean;
    is_active?: boolean;
    jersey_number?: number;
    position?: string;
    is_captain?: boolean;
    own?: { jersey_number: number; position: string } | null;
    members?: Row[];
}
interface Pager {
    data: Row[];
    total: number;
    from: number | null;
    to: number | null;
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
}
interface Data {entryRows?:Pager;entryCounts?:Record<string,number>;entryFilters?:{q?:string;status?:string;accounts?:string};
    players?: Row[];
    teamLimitsReady?: boolean;
    rows?: Pager | Row[];
    selected?: Row | null;
    seasons?: Row[];
    competitions?: Row[];
    team?: Row | null;
    coaches?: Row[];
    competition?: Row;
    entries?: Row[];
    eligible?: Row[];
    squads?: Row[];
    squad?: Row | null;
    version?: Row | null;
    versions?: Row[];
    members?: Member[]; eligible_players?: Row[]; print_rows?: Row[]; checks?: {size:boolean;jersey:boolean;eligible:boolean};
    teams?: Row[];
    filters?: { q?: string; season?: number; status?: string; squad?: number };
}
interface Field {
    key: string;
    label: string;
    type?:
        | 'text'
        | 'number'
        | 'email'
        | 'date'
        | 'datetime-local'
        | 'password'
        | 'select'
        | 'textarea';
    options?: { label: string; value: string }[];
    required?: boolean;
    readonly?: boolean;
}
interface Modal {
    title: string;
    fields: Field[];
    url?: string;
    method?: 'post' | 'patch' | 'delete';
    layout?: 'season' | 'competition' | 'team';
    captainTarget?: Row;
    leaderKind?: 'captain' | 'coach';
    teamTarget?: Row;
    warning?: string;
    destructive?: boolean;
    seasonTarget?: Row;
    hint?: string;
    mode?: 'member' | 'submit' | 'credential' | 'remove_member' | 'revision' | 'leadership' | 'batch' | 'batch_credentials' | 'manage_player';
    target?: string;
    detail?: string;
    index?: number;
    action?: string;
    credential?: boolean; playerTarget?: Row;
}
const props = defineProps<{ screen: string; data: Data }>();
const { page, locale, user, t: baseT } = useFootball(); const {context:cw,tr:ct,tabUrl,rosterUrl,resultUrl}=useCompetitionWorkspace();
const t = (key: string) =>
    (page.props.stageCopy as Record<string, string> | undefined)?.[key] ??
    baseT(key);
const screen = computed(() => props.screen);
const d = computed(() => props.data);
const entryQ=ref(d.value.entryFilters?.q??'');
const entryStatus=ref(d.value.entryFilters?.status??'');
const entryAccounts=ref(d.value.entryFilters?.accounts??'');
watch(()=>d.value.entryFilters, f=>{entryQ.value=f?.q??'';entryStatus.value=f?.status??'';entryAccounts.value=f?.accounts??''});
function entryFilter(reset=false){if(reset){entryQ.value=entryStatus.value=entryAccounts.value=''}router.get(tabUrl('teams'),{q:entryQ.value,status:entryStatus.value,accounts:entryAccounts.value},{preserveScroll:true,replace:true});}
const rows = computed(() =>
    Array.isArray(d.value.rows) ? d.value.rows : (d.value.rows?.data ?? []),
);
const pager = computed(() =>
    Array.isArray(d.value.rows) ? null : (d.value.rows ?? null),
);
const section = computed(
    () =>
        (
            {
                season: 'seasons',
                team: 'teams',
                competition: 'competitions',
                review: 'rosters',
                my_roster: 'my_rosters',
                my_team: 'my_teams',
            } as Record<string, string>
        )[screen.value] ?? screen.value,
);
const baseUrl = computed(
    () =>
        (
            {
                seasons: '/committee/seasons',
                teams: '/committee/teams',
                competitions: '/committee/competitions',
                rosters: '/committee/rosters',
                accounts: cw.value&&d.value.squad?rosterUrl(d.value.squad.id,true):'/committee/players',
            } as Record<string, string>
        )[screen.value] ?? page.url.split('?')[0],
);
const filterQ = ref(d.value.filters?.q ?? '');
const filterSeason = ref(String(d.value.filters?.season ?? ''));
const filterStatus = ref(d.value.filters?.status ?? '');
const filterSquad = ref(String(d.value.squad?.id ?? ''));
watch(()=>d.value.squad?.id, id=>{filterSquad.value=String(id??'');});
watch(
    () => props.screen,
    () => {
        filterQ.value = d.value.filters?.q ?? '';
        filterSeason.value = String(d.value.filters?.season ?? '');
        filterStatus.value = d.value.filters?.status ?? '';
        filterSquad.value = String(d.value.squad?.id ?? '');
    },
);
function filter(reset = false) {
    if (reset) {
        filterQ.value = '';
        filterSeason.value = '';
        filterStatus.value = '';
    }
    router.get(
        baseUrl.value,
        {
            q: filterQ.value,
            season: filterSeason.value,
            status: filterStatus.value,
            ...(screen.value === 'accounts'
                ? { squad: filterSquad.value }
                : {}),
        },
        { preserveScroll: true, replace: true },
    );
}
const eligibleSeasons = computed(() => (d.value.seasons ?? []).filter(s => s.status === 'registration'));
const modal = ref<Modal | null>(null);
const leaderPerson = computed(() => modal.value?.leaderKind ? d.value.team?.[modal.value.leaderKind] : null);
const otherCoaches = computed(() => (d.value.coaches ?? []).filter(c => c.id !== d.value.team?.coach?.id));

function manageLeadership(kind: 'captain' | 'coach') {
    const team = d.value.team;
    if (!team?.is_open || !team[kind]) return;
    open({ title: kind === 'captain' ? 'manage_captain' : 'manage_coach', fields: [], mode: 'leadership', layout: 'team', leaderKind: kind });
}

function removeLeadership(team: Row, kind: 'captain' | 'coach') {
    const title = kind === 'captain' ? 'remove_captain_assignment' : 'remove_coach_assignment';
    confirmAction(title, 'revoke_hint', '/committee/teams/' + team.id + '/revoke', { kind }, [], title);
    if (modal.value) modal.value.destructive = true;
}
const form = ref<Record<string, string>>({});
const errors = ref<Record<string, string>>({});
const rosterErrors = ref<Record<string, string>>({});
const busy = ref(false);
const visiblePassword = ref(false);
const credential = ref('');
const credentialUsername = ref('');
const playerSearch = ref('');
const filteredPlayers = computed(() => (d.value.players ?? []).filter(p => (p.name + ' ' + p.username).toLocaleLowerCase().includes(playerSearch.value.trim().toLocaleLowerCase())));
const initialForm = ref('');
const discardPrompt = ref(false);
const staleModal = ref(false);
const memberDirty = computed(
    () =>
        modal.value?.mode === 'member' &&
        JSON.stringify(form.value) !== initialForm.value,
);
let rosterRequest = false;
let removeBeforeListener: (() => void) | undefined;
function beforeUnload(event: BeforeUnloadEvent) {
    if (screen.value === 'my_roster' && (memberDirty.value || busy.value)) {
        event.preventDefault();
        event.returnValue = '';
    }
}
onMounted(() => {
    window.addEventListener('beforeunload', beforeUnload);
    window.addEventListener('pagehide', clearOneTime);
    removeBeforeListener = router.on('before', () => {
        if (screen.value !== 'my_roster' || rosterRequest) return;
        if (busy.value) return false;
        if (memberDirty.value) {
            discardPrompt.value = true;
            return false;
        }
    });
});
onUnmounted(() => {
    window.removeEventListener('beforeunload', beforeUnload);
    window.removeEventListener('pagehide', clearOneTime);
    removeBeforeListener?.();
});
function open(
    m: Modal,
    values: Record<string, string | number | null | undefined> = {},
) {
    modal.value = m;
    form.value = {};
    errors.value = {};
    visiblePassword.value = false;
    for (const f of m.fields) form.value[f.key] = String(values[f.key] ?? '');
    initialForm.value = JSON.stringify(form.value);
    discardPrompt.value = false;
    staleModal.value = false;
}
function close(force = false) {
    if (!busy.value) {
        if (memberDirty.value && !force) {
            discardPrompt.value = true;
            return;
        }
        discardPrompt.value = false;
        modal.value = null;
        form.value = {};
        errors.value = {};
        credential.value = '';
        batchCredentials.value=[]; revealed.value=[]; closePrint();
        credentialUsername.value = '';
        visiblePassword.value = false;
    }
}
function field(
    key: string,
    type: Field['type'] = 'text',
    required = true,
    options?: Field['options'],
    readonly = false,
): Field {
    return { key, label: key, type, required, options, readonly };
}
function options(
    items: Row[] | undefined,
    label: 'name' | 'display_name_snapshot' = 'name',
) {
    return (items ?? []).map((x) => ({
        value: String(x.id),
        label: x[label] ?? String(x.id),
    }));
}
function generate() {
    form.value.password = temporaryPassword();
}
async function copyUsername() {
    try { await navigator.clipboard.writeText(credentialUsername.value); toast.success(baseT('copied')); }
    catch { toast.error(baseT('error')); }
}
async function copy() {
    try {
        await navigator.clipboard.writeText(credential.value);
        toast.success(baseT('copied'));
    } catch {
        toast.error(baseT('error'));
    }
}
function confirmAction(
    title: string,
    hint: string,
    url: string,
    values: Record<string, string | number | null | undefined>,
    fields: Field[] = [],
    action?: string,
) {
    open({ title, hint, url, method: 'post', fields, action }, values);
    for (const [k, v] of Object.entries(values))
        form.value[k] = String(v ?? '');
}
function remoteSubmit() {
    const m = modal.value;
    if (!m || busy.value || staleModal.value) return;
    if (m.mode === 'batch') { void createBatch(); return; }
    if (m.mode === 'member') {
        saveMember();
        return;
    }
    if (m.mode === 'submit') {
        persist(true);
        return;
    }
    if (m.mode === 'remove_member' && m.index !== undefined) {
        persist(
            false,
            draft.value.filter((_, index) => index !== m.index),
        );
        return;
    }
    if (m.mode === 'revision') {
        persist(false, [], true);
        return;
    }
    if (!m.url) return;
    if (m.captainTarget && form.value.mode === 'existing' && !form.value.player_id) { errors.value = {player_id:t('captain_unavailable')}; return; }
    busy.value = true;
    errors.value = {};
    if (m.captainTarget && form.value.mode === 'new') generate();
    const password = form.value.password ?? '';
    router.visit(m.url, {
        method: m.method ?? 'post',
        data: { ...form.value },
        preserveState: true,
        preserveScroll: true,
        onSuccess: (result) => {
            const issued = (
                result.props.flash as
                    | { credential_issued?: boolean }
                    | undefined
            )?.credential_issued;
            form.value = {};
            errors.value = {};
            if (m.credential && password && issued) {
                visiblePassword.value = false;
                credential.value = password;
                credentialUsername.value = (result.props.flash as {credential_username?:string}|undefined)?.credential_username ?? '';
                modal.value = {
                    title: 'credential_ready',
                    fields: [],
                    mode: 'credential',
                };
            } else {
                modal.value = null;
            }
        },
        onError: (e) => {
            errors.value = e;
            form.value.password = '';
            if (m.layout === 'team') void nextTick(() => window.setTimeout(() => {
                if (modal.value?.url !== m.url) return;
                const body = document.querySelector<HTMLElement>('[role="dialog"] .s2-modal-body');
                const error = body?.querySelector<HTMLElement>('.fp-error');
                if (body && error) {
                    const bounds = body.getBoundingClientRect();
                    const target = error.getBoundingClientRect();
                    if (target.bottom > bounds.bottom) body.scrollTop += target.bottom - bounds.bottom + 16;
                    else if (target.top < bounds.top) body.scrollTop += target.top - bounds.top - 16;
                }
            }, 180));
            toast.error(t('error'));
        },
        onFinish: () => {
            busy.value = false;
        },
    });
}
function seasonForm(row?: Row) {
    open(
        {
            title: row ? 'edit_season' : 'create_season',
            layout: 'season',
            hint: row ? 'edit_season_hint' : 'create_season_hint',
            action: row ? 'save_changes' : 'create_season',
            warning: row ? 'season_edit_note' : undefined,
            url: '/committee/seasons' + (row ? '/' + row.id : ''),
            method: row ? 'patch' : 'post',
            fields: [
                { ...field('name'), label: 'season_name' },
                field('starts_on', 'date'),
                field('ends_on', 'date'),
            ],
        },
        { name: row?.name, starts_on: row?.starts_on, ends_on: row?.ends_on },
    );
}
function seasonLifecycle(row: Row, remove: boolean) {
    open({
        title: remove ? 'delete_season_title' : 'archive_season_title',
        hint: remove ? 'delete_season_hint' : 'archive_season_hint',
        seasonTarget: row,
        warning: remove ? 'delete_season_warning' : 'archive_season_warning',
        url: '/committee/seasons/' + row.id + (remove ? '' : '/archive'),
        method: remove ? 'delete' : 'post',
        action: remove ? 'delete_season' : 'archive_season',
        layout: 'season',
        destructive: true,
        fields: [],
    });
}
function teamForm(row?: Row) {
    if (!row && !eligibleSeasons.value.length) return;
    open(
        {
            title: row ? 'edit_team' : 'create_team',
            layout: 'team',
            hint: row ? 'team_edit_hint' : 'team_create_hint',
            action: row ? 'save_changes' : 'create_team',
            url: '/committee/teams' + (row ? '/' + row.id : ''),
            method: row ? 'patch' : 'post',
            fields: [
                {
                    ...field(
                        'season_id',
                        'select',
                        true,
                        options(
                            row ? [{ id: row.season_id ?? 0, name: row.season_name }] : eligibleSeasons.value,
                        ),
                        !!row,
                    ),
                    label: 'season',
                },
                { ...field('name'), label: 'team_name' },
                field('class_label', 'text', true, undefined, !!row?.class_locked),
                ...(d.value.teamLimitsReady ? [field('min_roster', 'number', true, undefined, !!row?.limits_locked), field('max_roster', 'number', true, undefined, !!row?.limits_locked)] : []),
            ],
        },
        {
            season_id: row?.season_id ?? (eligibleSeasons.value.some(s => String(s.id) === filterSeason.value) ? filterSeason.value : eligibleSeasons.value.length === 1 ? eligibleSeasons.value[0].id : ''),
            name: row?.display_name_snapshot,
            class_label: row?.class_label,
            min_roster: row?.min_roster,
            max_roster: row?.max_roster,
        },
    );
}
function competitionForm(row?: Row) {
    const fromDetail = screen.value === 'season' && !!d.value.selected;
    const choices = fromDetail ? [d.value.selected!] : eligibleSeasons.value;
    if (!choices.length && !row) return;
    const preferred = row?.season_id ?? d.value.selected?.id ?? (choices.some(s => String(s.id) === filterSeason.value) ? filterSeason.value : '');
    open(
        {
            title: row ? 'edit_competition' : 'create_competition',
            layout: 'competition',
            hint: 'competition_form_hint',
            action: row ? 'save_changes' : 'create_competition',
            url: '/committee/competitions' + (row ? '/' + row.id : ''),
            method: row ? 'patch' : 'post',
            fields: [
                {
                    ...field(
                        'season_id',
                        'select',
                        true,
                        options(choices),
                        !!row || fromDetail,
                    ),
                    label: 'season',
                },
                { ...field('name'), label: 'competition_name' },
                {
                    ...field('registration_deadline', 'datetime-local'),
                    label: 'deadline',
                },
                ...(!d.value.teamLimitsReady ? [field('min_roster', 'number'), field('max_roster', 'number')] : []),
                field('players_per_side', 'number'),
                field('substitutes_limit', 'number'),
            ],
        },
        {
            season_id: preferred,
            name: row?.name,
            registration_deadline: row?.deadline_local,
            min_roster: row?.min_roster,
            max_roster: row?.max_roster,
            players_per_side: row?.players_per_side,
            substitutes_limit: row?.substitutes_limit,
        },
    );
}
function captainForm(team: Row, mode: 'new' | 'existing' = 'new') {
    open({
        title: team.captain ? 'replace_captain' : 'assign_captain',
        hint: 'captain_season_hint',
        layout: 'team',
        captainTarget: team,
        teamTarget: team,
        action: mode === 'new' ? 'create_assign_captain' : 'assign_captain',
        url: '/committee/teams/' + team.id + '/captain',
        credential: true,
        fields: mode === 'new' ? [field('full_name')] : [{
            ...field('player_id', 'select', true, (d.value.players ?? []).map(p => ({ value: String(p.id), label: p.name + ' (@' + p.username + ')' }))),
            label: 'eligible_player',
        }],
    });
    form.value.mode = mode;
    playerSearch.value = '';
}
function coachForm(team: Row) {
    open(
        {
            title: team.coach ? 'replace_coach' : 'assign_coach',
            hint: 'coach_season_hint',
            layout: 'team',
            teamTarget: team,
            action: 'assign_coach',
            url: '/committee/teams/' + team.id + '/coach',
            fields: [
                {
                    ...field(
                        'coach_id',
                        'select',
                        true,
                        (team.coach ? otherCoaches.value : (d.value.coaches ?? [])).map(c => ({ value: String(c.id), label: c.name + ' (@' + c.username + ')' })),
                    ),
                    label: 'coach',
                },
            ],
        },
        { coach_id: null },
    );
}
function entryProgress(entry: Row, step: number) {
    if (step === 0) return true;
    if (step === 1) return !!d.value.team?.captain?.is_active || !!entry.latest?.submitted_at;
    if (step === 2) return ['submitted','approved','returned'].includes(entry.latest?.status ?? '');
    if (step === 3) return entry.latest?.status === 'approved';
    return entry.latest?.status === 'approved' && !!entry.member_count && entry.issued_count === entry.member_count;
}
function teamRegister(team: Row) {
    open({ title:'register_team', hint:'team_register_hint', layout:'team', teamTarget:team, action:'register_team',
        url:'/committee/teams/' + team.id + '/register', fields:[{...field('competition_id','select',true,options(d.value.competitions)),label:'competition'}] });
}
function registerForm(c: Row) {
    open({
        title: 'register_team',
        layout: 'team',
        action: 'register_team',
        hint: 'team_register_hint',
        url: '/committee/competitions/' + c.id + '/register',
        fields: [
            {
                ...field(
                    'season_team_id',
                    'select',
                    true,
                    options(d.value.eligible),
                ),
                label: 'team',
            },
        ],
    });
}
const draft = ref<Member[]>([]);
const squad = computed(() => d.value.squad);
const draftKey = computed(() =>
    [
        screen.value,
        squad.value?.id,
        squad.value?.latest?.id,
        squad.value?.latest?.revision,
        squad.value?.latest?.status,
    ].join(':'),
);
watch(
    draftKey,
    () => {
        draft.value = (d.value.members ?? []).map((x) => ({ ...x }));
        rosterErrors.value = {};
    },
    { immediate: true },
);
const rosterStatus = computed(
    () => squad.value?.latest?.status ?? 'not_submitted',
);
const editable = computed(
    () =>
        !!squad.value?.is_open &&
        ['not_submitted', 'draft'].includes(rosterStatus.value),
);
const canRevise = computed(
    () =>
        !!squad.value?.is_open &&
        ['approved', 'returned'].includes(rosterStatus.value),
);

const incompleteCaptain = computed(() => draft.value.some(m => Number(m.jersey_number) === 0 || !m.position));
const minMissing = computed(() =>
    Math.max(0, Number(squad.value?.min_roster ?? 0) - draft.value.length),
);
const atCapacity = computed(
    () => draft.value.length >= Number(squad.value?.max_roster ?? 0),
);
const rosterTitle = computed(() =>
    !squad.value?.is_open
        ? 'roster_closed_title'
        : ((
              {
                  not_submitted: 'roster_start_title',
                  draft: 'roster_saved_title',
                  submitted: 'roster_submitted_title',
                  approved: 'roster_approved_title',
                  returned: 'roster_returned_title',
              } as Record<string, string>
          )[rosterStatus.value] ?? 'roster_closed_title'),
);
const rosterHint = computed(() =>
    !squad.value?.is_open
        ? 'roster_closed_hint'
        : ((
              {
                  not_submitted: 'roster_start_hint',
                  draft: 'roster_saved_hint',
                  submitted: 'roster_pending_hint',
                  approved: 'roster_approved_hint_simple',
                  returned: 'roster_returned_hint',
              } as Record<string, string>
          )[rosterStatus.value] ?? 'roster_closed_hint'),
);
const rosterContext = computed(() =>
    [
        squad.value?.team_name,
        squad.value?.competition_name,
        squad.value?.season_name,
    ]
        .filter(Boolean)
        .join(' · '),
);
const rosterStatusKey = (status: string) =>
    status === 'submitted' ? 'awaiting_review' : status;
const countLabel = (key: string, count: number) =>
    t(key).replace(':count', String(count));
function startRevision() {
    if (!canRevise.value) return;
    open({
        title: 'edit_roster',
        hint: 'edit_roster_hint',
        mode: 'revision',
        fields: [],
        action: 'edit_roster',
        target: rosterContext.value,
    });
}
function submitRoster() {
    if (!editable.value || minMissing.value || incompleteCaptain.value || busy.value) return;
    open({
        title: 'submit_roster',
        hint: 'submit_roster_hint_simple',
        mode: 'submit',
        fields: [],
        action: 'submit_roster',
        target: rosterContext.value,
        detail: countLabel('roster_player_count', draft.value.length),
    });
}
function removeMember(index: number) {
    const row = draft.value[index];
    if (!editable.value || !row || busy.value || row.user_id===user.value?.id) return;
    open({
        title: 'remove_player_title',
        hint: 'remove_player_hint',
        mode: 'remove_member',
        index,
        fields: [],
        action: 'remove_player',
        target: row.full_name,
        detail: t('number') + ' ' + row.jersey_number + ' · ' + row.class_label,
    });
}
const positions = ['goalkeeper', 'defender', 'midfielder', 'forward'];
const memberMode = ref<'new'|'existing'>('new');
const memberSearch = ref('');
const selectedMember = ref<number|null>(null);
const eligibleMembers = computed(() => (d.value.eligible_players ?? []).filter(p => !draft.value.some(m=>m.player_id===p.id) && (p.name+' '+(p.username??'')).toLowerCase().includes(memberSearch.value.trim().toLowerCase())));
function memberForm(index?: number) {
    if (!editable.value || busy.value || (index === undefined && atCapacity.value)) return;
    const row = index === undefined ? undefined : draft.value[index];
    memberMode.value='new'; memberSearch.value=''; selectedMember.value=row?.player_id??null;
    open({
        title: row ? 'edit_player' : 'add_player',
        mode: 'member', index, action: 'save_to_draft', layout:'team',
        fields: [
            field('full_name','text',true,undefined,!!row && !row.can_edit_name),
            {...field('jersey_number','number'),label:'number'},
            field('position','select',true,positions.map(x=>({label:t(x),value:x}))),
        ],
    }, {full_name:row?.full_name,jersey_number:row?.jersey_number,position:row?.position});
}
function chooseMemberMode(mode:'new'|'existing'){
    memberMode.value=mode;selectedMember.value=null;form.value.full_name='';memberSearch.value='';errors.value={};
}
function chooseExisting(p:Row){selectedMember.value=p.id;form.value.full_name=p.name??'';delete errors.value.player_id;}
function saveMember() {
    const idx=modal.value?.index;
    const v=form.value;
    const member:Member={full_name:(v.full_name??'').trim(),player_id:selectedMember.value,user_id:idx===undefined?null:draft.value[idx]?.user_id,username:idx===undefined?null:draft.value[idx]?.username,can_edit_name:idx===undefined?1:draft.value[idx]?.can_edit_name,class_label:squad.value?.class_label??'',jersey_number:Number(v.jersey_number),position:v.position??''};
    errors.value={};
    if ((memberMode.value==='existing' && !selectedMember.value)) errors.value.player_id=t('player_not_eligible');
    if(!member.full_name||member.full_name.length>120)errors.value.full_name=t('roster_name_required');
    if(!Number.isInteger(member.jersey_number)||Number(member.jersey_number)<1||Number(member.jersey_number)>99)errors.value.jersey_number=t('roster_number_invalid');
    if(!positions.includes(member.position))errors.value.position=t('roster_position_required');
    if(member.player_id && draft.value.some((x,i)=>i!==idx&&x.player_id===member.player_id))errors.value.player_id=t('duplicate_identity');
    if(draft.value.some((x,i)=>i!==idx&&Number(x.jersey_number)===member.jersey_number))errors.value.jersey_number=t('duplicate_jersey');
    if(idx===undefined&&atCapacity.value)errors.value.general=t('roster_size');
    if(Object.keys(errors.value).length)return;
    const next=draft.value.map(row=>({...row}));
    if(idx===undefined)next.push(member);else next[idx]=member;
    persist(false,next);
}function persist(submit: boolean, members = draft.value, revision = false) {
    if (
        !squad.value ||
        busy.value ||
        (revision ? !canRevise.value : !editable.value)
    )
        return;
    const mode = modal.value?.mode;
    const idx = modal.value?.index ?? draft.value.length;
    busy.value = true;
    errors.value = {};
    rosterErrors.value = {};
    rosterRequest = true;
    try {
        router.post(
            '/my/rosters/' + squad.value.id,
            {
                version_id: squad.value.latest?.id ?? null,
                revision: squad.value.latest?.revision ?? null,
                submit,
                start_revision: revision,
                members: members.map(row => ({player_id:row.player_id??null,full_name:row.full_name,jersey_number:row.jersey_number,position:row.position})),
            },
            {
                preserveState: true,
                preserveScroll: true,
                onSuccess: () => {
                    form.value = {};
                    errors.value = {};
                    discardPrompt.value = false;
                    modal.value = null;
                },
                onError: (e) => {
                    const mapped: Record<string, string> = {};
                    for (const [key, message] of Object.entries(e)) {
                        const prefix = 'members.' + idx + '.';
                        mapped[
                            mode === 'member' && key.startsWith(prefix)
                                ? key.slice(prefix.length)
                                : key
                        ] = message;
                    }
                    errors.value = mapped;
                    if (e.general === t('stale_roster'))
                        staleModal.value = true;
                    toast.error(t('roster_save_failed'));
                },
                onFinish: () => (busy.value = false),
            },
        );
    } finally {
        rosterRequest = false;
    }
}
function decision(approve: boolean) {
    if (!squad.value || !d.value.version) return;
    confirmAction(
        approve ? 'approve_roster' : 'return_roster',
        approve ? 'approve_hint' : 'return_hint',
        rosterUrl(squad.value.id)+'/decision',
        {
            version_id: d.value.version.id,
            decision: approve ? 'approve' : 'return',
            reason: '',
        },
        approve ? [] : [field('reason', 'textarea')],
        approve ? 'approve_roster' : 'return_roster',
    );
}
interface PrintAccount {id:number;name:string;username:string;password?:string|null;state?:string}
const batchCredentials=ref<PrintAccount[]>([]);
const revealed=ref<number[]>([]);
const printRows=ref<PrintAccount[]|null>(null);
const printWithPasswords=ref(false);
const approvedView=computed(()=>d.value.version?.status==='approved'&&d.value.version?.id===squad.value?.current_roster_version_id);
const pendingAccounts=computed(()=> (d.value.members??[]).filter(m=>!m.user_id).length);
const canBatch=computed(()=>approvedView.value&&squad.value?.season_status==='registration'&&pendingAccounts.value>0);
const batchCount=computed(()=>batchCredentials.value.filter(r=>r.password).length);
function batchForm(){if(canBatch.value)open({title:'batch_create_title',mode:'batch',fields:[],layout:'team', action:'create_account'});}
async function createBatch(){
    if(!squad.value||!d.value.version||!canBatch.value||busy.value)return;
    busy.value=true;errors.value={};
    const token=document.cookie.split('; ').find(x=>x.startsWith('XSRF-TOKEN='))?.slice(11);
    try{
        const res=await fetch(rosterUrl(squad.value.id)+'/accounts',{method:'POST',credentials:'same-origin',cache:'no-store',headers:{'Accept':'application/json','Content-Type':'application/json','X-XSRF-TOKEN':decodeURIComponent(token??'')},body:JSON.stringify({version_id:d.value.version.id})});
        const json=await res.json();
        if(!res.ok)throw new Error(Object.values(json.errors??{}).flat()[0] as string || json.message || t('batch_failed'));
        batchCredentials.value=json.accounts;
        revealed.value=[];
        modal.value={title:'batch_created',mode:'batch_credentials',fields:[],layout:'team'};
        router.reload({only:['data'],onError:()=>toast.error(t('batch_failed'))});
    }catch(e){errors.value.general=e instanceof Error?e.message:t('batch_failed');}
    finally{busy.value=false;}
}
function printAccounts(withSecrets:boolean){
    printWithPasswords.value=withSecrets;
    printRows.value=withSecrets?batchCredentials.value.map(x=>({...x})):(d.value.print_rows??[]).filter(x=>x.username).map(x=>({id:x.id,name:x.name??'',username:x.username??'',state:accountState(x)}));
}
function accountState(r:Row){return r.archived_at?'archived':!r.user_id?'not_issued':!r.is_active?'inactive':r.must_change_password?'password_change_required':'active';}
function windowPrint(){window.print();} function closePrint(){printRows.value=null;printWithPasswords.value=false;}
function clearOneTime(){batchCredentials.value=[];revealed.value=[];closePrint();credential.value='';credentialUsername.value='';if(modal.value?.mode==='batch_credentials'||modal.value?.mode==='credential')modal.value=null;}
function doneBatch(){closePrint();batchCredentials.value=[];revealed.value=[];close(true);if(squad.value)router.get(rosterUrl(squad.value.id,true));}
function showPassword(id:number){revealed.value=revealed.value.includes(id)?revealed.value.filter(x=>x!==id):[...revealed.value,id];}
async function copyAccount(value:string){try{await navigator.clipboard.writeText(value);toast.success(baseT('copied'));}catch{toast.error(baseT('error'));}}
function managePlayer(row:Row){open({title:'manage_player_account',mode:'manage_player',layout:'team',fields:[],playerTarget:row});}function playerReset(id: number) {
    open({
        title: 'reset_password',
        hint: 'password_reset_warning',
        url: '/committee/players/' + id + '/password',
        credential: true,
        fields: [
            { ...field('password', 'password'), label: 'temporary_password' },
        ],
    });
}
function playerStatus(id: number, active: boolean) {
    confirmAction(
        active ? 'confirm_deactivate' : 'confirm_reactivate',
        active ? 'deactivate_warning' : 'reactivate_warning',
        '/committee/players/' + id + '/status',
        { is_active: active ? 0 : 1 },
    );
}
function publishCompetitionRoster(entry: Row) {
    if (!d.value.team?.is_open || !entry.current_roster_version_id || entry.latest?.status !== 'approved' || entry.competition_status === 'archived') return;
    confirmAction(
        'publish_roster',
        'publish_hint',
        '/committee/rosters/' + entry.id + '/publish',
        { version_id: entry.current_roster_version_id },
        [],
        'publish_roster',
    );
    if (modal.value) {
        modal.value.target = d.value.team.display_name_snapshot;
        modal.value.detail = entry.name;
    }
}
function publish() {
    if (squad.value?.current_roster_version_id)
        confirmAction(
            'publish_roster',
            'publish_hint',
            rosterUrl(squad.value.id)+'/publish',
            { version_id: squad.value.current_roster_version_id },
            [],
            'publish_roster',
        );
}
const badgeClass = (s?: string) =>
    ['approved', 'active', 'registration', 'published', 'registered'].includes(
        s ?? '',
    )
        ? 'positive'
        : ['submitted', 'returned', 'locked', 'draft', 'not_issued'].includes(
                s ?? '',
            )
          ? 'warning'
          : 'neutral';
const date = (s?: string) => s?.replace('T', ' ').slice(0, 16) ?? '—';
const formatSeasonDate = (s?: string) => s ? new Intl.DateTimeFormat(locale.value === 'my' ? 'my-MM' : 'en-GB', {day:'numeric',month:'short',year:'numeric',timeZone:'UTC'}).format(new Date(s.slice(0,10)+'T00:00:00Z')) : '-';
const seasonPeriod = (s: Row) => formatSeasonDate(s.starts_on) + ' – ' + formatSeasonDate(s.ends_on);
const formatDeadline = (s?: string) => s ? new Intl.DateTimeFormat(locale.value === 'my' ? 'my-MM' : 'en-GB', {day:'numeric',month:'short',year:'numeric',hour:'numeric',minute:'2-digit',hour12:true,timeZone:'UTC'}).format(new Date(s.replace(' ','T')+':00Z')) : '-';
function yangonTime(s?: string) {
    if (!s) return '-';
    const raw = s.replace(' ', 'T');
    const parsed = new Date(
        /(?:Z|[+-]\d{2}:\d{2})$/.test(raw) ? raw : raw + 'Z',
    );
    return Number.isNaN(parsed.getTime())
        ? '-'
        : new Intl.DateTimeFormat(locale.value === 'my' ? 'my-MM' : 'en-GB', {
              timeZone: 'Asia/Yangon',
              year: 'numeric',
              month: 'short',
              day: 'numeric',
              hour: 'numeric',
              minute: '2-digit',
              hour12: true,
          }).format(parsed);
}
const rosterState = (r: Row) => r.latest?.status ?? r.status ?? 'not_submitted';
const hasReview = computed(
    () =>
        d.value.version?.id === squad.value?.latest?.id &&
        d.value.version?.status === 'submitted' &&
        !!squad.value?.is_open,
);
</script>

<template>
    <Head :title="t(section)" />
    <WorkspaceLayout :section="section">
        <div class="s2" :class="{ 'cw-scoped': !!cw }">
            <div
                v-if="
                    (['season', 'team', 'review', 'my_roster'].includes(
                        screen,
                    ) || (screen==='accounts'&&squad))
                "
                class="s2-back"
            >
                <Link
                    :href="
                        screen === 'season'
                            ? '/committee/seasons'
                            : screen === 'team'
                            ? '/committee/teams'
                            : screen === 'competition'
                              ? '/committee/competitions'
                              : screen === 'review'
                                ? (cw?tabUrl('teams'):'/committee/teams/'+squad?.season_team_id)
                                : screen==='accounts'&&squad?'/committee/teams/'+squad.season_team_id:'/my/rosters'
                    "
                    class="fp-outline"
                    ><ArrowLeft :size="17" />{{screen==='review'&&cw?ct('back_entries'):screen==='accounts'&&cw?ct('back_roster'):t(screen === 'season' ? 'back_seasons' : screen === 'team' ? 'back_teams' : 'back')}}</Link
                >
            </div>
            <div v-if="screen!=='competition'" class="fp-page-head">
                <div>
                    <h1>
                        {{
                            screen === 'season'
                                ? d.selected?.name
                                : screen === 'team'
                                ? d.team?.display_name_snapshot
                                : screen === 'competition'
                                  ? d.competition?.name
                                  : screen === 'review'
                                    ? t(hasReview ? 'view_roster' : 'view_roster_readonly')
                                    : t(section)
                        }}
                    </h1>
                    <p v-if="screen === 'team'">
                        {{ d.team?.season_name }} · {{ d.team?.class_label }}
                    </p>
                    <p
                        v-else-if="
                            screen === 'my_roster' || screen === 'review'
                        "
                    >
                        {{ squad?.team_name }}<template v-if="!cw"> · {{ squad?.competition_name }} · {{ squad?.season_name }}</template>
                    </p>
                    <p v-else-if="['accounts','my_team','my_rosters'].includes(screen)">
                        {{
                            t(
                                (
                                    {
                                        seasons: 'season_intro',
                                        season: 'season_details',
                                        teams: 'team_intro',
                                        competitions: 'competition_intro',
                                        competition: 'competition_intro',
                                        rosters: 'review_intro',
                                        accounts: 'accounts_intro',
                                        my_team: 'my_team_hint',
                                        my_rosters: 'roster_how',
                                    } as Record<string, string>
                                )[screen] ?? 'registration',
                            )
                        }}
                    </p>
                </div>
                <button
                    v-if="screen === 'seasons'"
                    class="fp-primary"
                    @click="seasonForm()"
                >
                    <Plus :size="19" />{{ t('create_season') }}</button
                ><div v-if="screen === 'season' && d.selected" class="s2-season-actions">
                    <Link :href="'/committee/seasons/'+d.selected.id+'/records'" class="fp-outline">{{t('season_records')}} <ArrowRight :size="16"/></Link>
                    <span class="fp-badge" :class="badgeClass(d.selected.status)">{{ t(d.selected.can_archive ? 'season_ready_to_close' : d.selected.status === 'registration' ? 'season_registration_open' : d.selected.status ?? 'registration') }}</span>
                    <button v-if="d.selected.status === 'registration'" class="fp-outline" @click="seasonForm(d.selected)">{{ t('edit_season') }}</button>
                    <button v-if="d.selected.can_delete && d.selected.status !== 'archived'" class="fp-outline s2-delete" @click="seasonLifecycle(d.selected, true)">{{ t('delete_season') }}</button>
                    <button v-else-if="d.selected.status !== 'archived'" class="fp-outline" :disabled="!d.selected.can_archive" @click="seasonLifecycle(d.selected, false)">{{ t('archive_season') }}</button>
                </div><div v-if="screen === 'team' && d.team" class="s2-season-actions"><button v-if="d.team.is_open" class="fp-outline" @click="teamForm(d.team)"><Pencil :size="16"/>{{ t('edit_team') }}</button><span v-else class="fp-badge neutral">{{ t('archived') }}</span></div><button
                    v-if="screen === 'teams' && eligibleSeasons.length"
                    class="fp-primary"
                    @click="teamForm()"
                >
                    <Plus :size="19" />{{ t('create_team') }}</button
                ><button
                    v-if="screen === 'competitions' && eligibleSeasons.length"
                    class="fp-primary"
                    @click="competitionForm()"
                >
                    <Plus :size="19" />{{ t('create_competition') }}</button
                ><span
                    v-if="screen === 'review' && d.version"
                    class="fp-badge"
                    :class="badgeClass(d.version.status)"
                    >{{ t(rosterStatusKey(d.version.status ?? 'draft')) }}</span
                ><span
                    v-if="screen === 'my_roster' && squad"
                    class="fp-badge"
                    :class="badgeClass(rosterStatus)"
                    >{{ t(rosterStatusKey(rosterStatus)) }}</span
                >
            </div>
            <form
                v-if="
                    [
                        'seasons',
                        'teams',
                        'competitions',
                        'rosters',
                        'accounts',
                    ].includes(screen)
                "
                class="fp-filters s2-filters"
                @submit.prevent="filter()"
            >
                <div class="fp-search">
                    <Search :size="19" /><input
                        v-model="filterQ"
                        class="fp-input"
                        :placeholder="t('search')"
                        :aria-label="t('search')"
                    /><button
                        class="fp-outline small"
                        type="submit"
                        :aria-label="t('search')"
                    >
                        <Search :size="16" />
                    </button>
                </div>
                <select
                    v-if="d.seasons&&!cw&&!(screen==='accounts'&&squad)"
                    v-model="filterSeason"
                    class="fp-input"
                    @change="filter()"
                    :aria-label="t('season')"
                >
                    <option value="">{{ t('all_seasons') }}</option>
                    <option
                        v-for="s in d.seasons"
                        :key="s.id"
                        :value="String(s.id)"
                    >
                        {{ s.name }}
                    </option></select
                ><select
                    v-if="['teams', 'rosters','accounts'].includes(screen)"
                    v-model="filterStatus"
                    class="fp-input"
                    @change="filter()"
                    :aria-label="t('status')"
                >
                    <option value="">{{ t('all_statuses') }}</option>
                    <option
                        v-for="s in (screen==='accounts'?['active','inactive','password_change_required','archived','not_issued']:['draft','submitted','approved','returned'])"
                        :key="s"
                        :value="s"
                    >
                        {{ t(s) }}
                    </option></select
                ><select
                    v-if="screen === 'accounts'&&!cw&&!squad"
                    v-model="filterSquad"
                    class="fp-input"
                    @change="filter()"
                    :aria-label="t('team')"
                >
                    <option value="">{{ t('select_team') }}</option>
                    <option
                        v-for="s in d.squads"
                        :key="s.id"
                        :value="String(s.id)"
                    >
                        {{ s.name }}<template v-if="s.competition_name"> · {{ s.competition_name }}</template>
                    </option></select
                ><button
                    v-if="filterQ || filterSeason || filterStatus"
                    class="fp-outline small"
                    type="button"
                    @click="filter(true)"
                >
                    {{ t('reset_filters') }}
                </button>
            </form>
            <template v-if="screen === 'seasons'">
                <section class="fp-card">
                    <h2>{{ t('seasons') }}</h2>
                    <div v-if="rows.length" class="s2-table">
                        <table>
                            <thead>
                                <tr>
                                    <th>{{ t('season') }}</th>
                                    <th>{{ t('period') }}</th>
                                    <th>{{ t('status') }}</th>
                                    <th>{{ t('teams') }}</th>
                                    <th>{{ t('actions') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="s in rows" :key="s.id">
                                    <td :data-label="t('season')">
                                        <strong>{{ s.name }}</strong>
                                    </td>
                                    <td :data-label="t('period')">
                                        {{ s.starts_on }} – {{ s.ends_on }}
                                    </td>
                                    <td :data-label="t('status')">
                                        <span
                                            class="fp-badge"
                                            :class="badgeClass(s.status)"
                                            >{{
                                                t(s.status ?? 'registration')
                                            }}</span
                                        >
                                    </td>
                                    <td :data-label="t('teams')">
                                        {{ s.teams_count }}
                                    </td>
                                    <td :data-label="t('actions')">
                                        <Link
                                            :href="
                                                '/committee/seasons/' +
                                                s.id
                                            "
                                            class="fp-outline small"
                                            >{{ t('view_season') }}
                                            <ArrowRight :size="15"
                                        /></Link>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div v-else class="fp-empty">
                        <CalendarDays :size="34" />
                        <h3>{{ t('no_data') }}</h3>
                        <p>{{ t('no_data_hint') }}</p>
                    </div>
                </section>
            </template>
            <template v-if="screen === 'season' && d.selected">
                <div class="s2-stats">
                    <div class="fp-card s2-stat"><CalendarDays/><div><small>{{ t('season_period') }}</small><strong class="s2-date">{{ seasonPeriod(d.selected) }}</strong></div></div>
                    <div class="fp-card s2-stat"><Users/><div><small>{{ t('teams') }}</small><strong>{{ d.selected.teams_count }}</strong></div></div>
                    <div class="fp-card s2-stat"><Trophy/><div><small>{{ t('competitions') }}</small><strong>{{ d.selected.competitions_count }}</strong></div></div><div class="fp-card s2-stat"><UserRound/><div><small>{{ t('season_players') }}</small><strong>{{ d.selected.players_count }}</strong></div></div><div class="fp-card s2-stat"><Users/><div><small>{{ t('season_coaches') }}</small><strong>{{ d.selected.coaches_count }}</strong></div></div>
                </div>
                <section class="fp-card">
                    <div class="s2-title"><div><h2>{{ t('competitions') }}</h2><p class="s2-muted">{{ t('season_competitions_hint') }}</p></div>
                        <button v-if="d.selected.status === 'registration'" class="fp-primary" @click="competitionForm()"><Plus :size="17"/>{{ t('create_competition') }}</button>
                    </div>
                    <div v-if="d.competitions?.length" class="s2-table"><table><thead><tr><th>{{ t('competition') }}</th><th>{{ t('deadline') }}</th><th>{{ t('teams') }}</th><th>{{ t('status') }}</th><th>{{ t('actions') }}</th></tr></thead>
                        <tbody><tr v-for="c in d.competitions" :key="c.id">
                            <td :data-label="t('competition')"><strong>{{ c.name }}</strong><small>{{ c.players_per_side }} {{ t('players_per_side') }}</small></td>
                            <td :data-label="t('deadline')">{{ formatDeadline(c.deadline_local) }}</td>
                            <td :data-label="t('teams')">{{ c.entries_count }}</td>
                            <td :data-label="t('status')"><span class="fp-badge" :class="badgeClass(c.is_open ? 'registration' : c.status)">{{ t(c.is_open ? 'season_registration_open' : (['draft','registration'].includes(c.status ?? '') ? 'registration_closed' : c.status ?? 'draft')) }}</span></td>
                            <td :data-label="t('actions')"><Link :href="'/committee/competitions/' + c.id" class="fp-outline small">{{ ct('open_competition') }} <ArrowRight :size="15"/></Link></td>
                        </tr></tbody>
                    </table></div>
                    <div v-else class="fp-empty"><Trophy :size="32"/><h3>{{ t('no_competitions') }}</h3><p>{{ t(d.selected.status === 'registration' ? 'no_competitions_hint' : 'season_closed') }}</p></div>
                </section>
                <section class="fp-card s2-gap"><div class="s2-title s2-no-margin"><div><h2>{{ t('season_teams') }}</h2><p class="s2-muted">{{ d.teams?.length ? d.teams.map(x => x.display_name_snapshot).join(', ') : t('no_season_teams') }}</p></div>
                    <Link class="fp-outline" :href="'/committee/teams?season=' + d.selected.id">{{ t('view_teams') }} <ArrowRight :size="16"/></Link>
                </div></section>
                <div v-if="!d.selected.can_delete" class="fp-alert feedback-no-icon s2-gap s2-protection"><Info :size="20" aria-hidden="true"/><div><strong>{{ t('season_records_protected') }}</strong><p class="s2-muted">{{ t(d.selected.status === 'archived' ? 'season_archive_readonly' : d.selected.can_archive ? 'season_archive_ready' : 'season_archive_blocked') }}</p></div></div>
            </template>
            <template v-if="screen === 'teams'"
                ><div v-if="!eligibleSeasons.length" class="fp-alert feedback-no-icon s2-banner"><Info :size="20" aria-hidden="true"/><span>{{ t('team_no_open_season') }}</span><Link href="/committee/seasons" class="fp-outline">{{ t('go_seasons') }}</Link></div><div class="s2-stats">
                    <div class="fp-card s2-stat">
                        <Users />
                        <div>
                            <small>{{ t('teams') }}</small
                            ><strong>{{ pager?.total ?? 0 }}</strong>
                        </div>
                    </div>
                    <div class="fp-card s2-stat">
                        <UserRound />
                        <div>
                            <small
                                >{{ t('captain') }} · {{ t('showing') }}</small
                            ><strong>{{
                                rows.filter((r) => r.captain).length
                            }}</strong>
                        </div>
                    </div>
                    <div class="fp-card s2-stat">
                        <ClipboardList />
                        <div>
                            <small
                                >{{ t('submitted') }} ·
                                {{ t('showing') }}</small
                            ><strong>{{
                                rows.filter((r) =>
                                    r.entries?.some(
                                        (x) => x.latest?.status === 'submitted',
                                    ),
                                ).length
                            }}</strong>
                        </div>
                    </div>
                </div>
                <div v-if="rows.length" class="s2-table">
                    <table>
                        <thead>
                            <tr>
                                <th>{{ t('team') }}</th>
                                <th>{{ t('captain') }}</th>
                                <th>{{ t('coach') }}</th>
                                <th>{{ t('entries') }}</th>
                                <th>{{ t('actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="r in rows" :key="r.id">
                                <td :data-label="t('team')">
                                    <strong>{{
                                        r.display_name_snapshot
                                    }}</strong
                                    ><small
                                        >{{ r.class_label }} ·
                                        {{ r.season_name }}</small
                                    >
                                </td>
                                <td :data-label="t('captain')">
                                    {{ r.captain?.name ?? t('not_assigned') }}
                                </td>
                                <td :data-label="t('coach')">
                                    {{ r.coach?.name ?? t('not_assigned') }}
                                </td>
                                <td :data-label="t('entries')">
                                    <div
                                        v-for="e in r.entries"
                                        :key="e.id"
                                        class="s2-entry"
                                    >
                                        <small>{{ e.name }}</small
                                        ><span
                                            class="fp-badge"
                                            :class="badgeClass(rosterState(e))"
                                            >{{ t(rosterState(e)) }}</span
                                        >
                                    </div>
                                    <span v-if="!r.entries?.length">{{
                                        t('not_submitted')
                                    }}</span>
                                </td>
                                <td :data-label="t('actions')">
                                    <Link
                                        class="fp-outline small"
                                        :href="'/committee/teams/' + r.id"
                                        >{{ t('view_team') }}
                                        <ArrowRight :size="15"
                                    /></Link>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-else class="fp-card fp-empty">
                    <Users :size="36" />
                    <h3>{{ t('no_data') }}</h3>
                    <p>{{ t('no_data_hint') }}</p>
                </div></template
            >
            <template v-if="screen === 'team' && d.team">
                <div class="fp-grid-two s2-gap">
                    <section v-for="kind in (['captain', 'coach'] as const)" :key="kind" class="fp-card s2-leader-card">
                        <h2>{{ t(kind) }}</h2>
                        <div v-if="d.team[kind]" class="s2-leader-person">
                            <span class="fp-avatar"><UserRound :size="20" /></span>
                            <div class="s2-leader-identity">
                                <strong>{{ d.team[kind]?.name }}</strong>
                                <small>@{{ d.team[kind]?.username }}</small>
                            </div>
                            <span class="fp-badge" :class="d.team[kind]?.is_active ? 'positive' : 'inactive'">{{ t(d.team[kind]?.is_active ? 'active' : 'inactive') }}</span>
                        </div>
                        <p v-else>{{ t('not_assigned') }}</p>
                        <div v-if="d.team.is_open" class="s2-leader-footer">
                            <button v-if="d.team[kind]" type="button" class="fp-primary" @click="manageLeadership(kind)">{{ t(kind === 'captain' ? 'manage_captain' : 'manage_coach') }} <ArrowRight :size="16" /></button>
                            <button v-else-if="kind === 'captain'" type="button" class="fp-primary" @click="captainForm(d.team)">{{ t('assign_captain') }} <ArrowRight :size="16" /></button>
                            <button v-else-if="d.coaches?.length" type="button" class="fp-primary" @click="coachForm(d.team)">{{ t('assign_coach') }} <ArrowRight :size="16" /></button>
                            <div v-else class="fp-alert s2-leader-empty"><span>{{ t('no_active_coaches') }}</span><Link :href="'/committee/coaches?season=' + d.team.season_id" class="fp-outline small">{{ t('go_coaches') }}</Link></div>
                        </div>
                    </section>
                </div>
                <section class="fp-card s2-gap">
                    <div class="s2-title"><div><h2>{{t('team_roster')}}</h2><p v-if="d.teamLimitsReady" class="s2-note">{{t('roster_bounds')}}: {{d.team.min_roster}}–{{d.team.max_roster}}</p></div><Link :href="'/committee/teams/'+d.team.id+'/training'" class="fp-outline">{{(page.props.trainingCopy as Record<string,string>)?.training_summary}}</Link></div>
                    <div v-if="d.team.team_roster" class="s2-team-entry">
                        <div class="s2-row"><div><strong>{{t('player_list')}} · {{d.team.team_roster.member_count??0}}</strong><p class="s2-note">{{t(d.team.team_roster.locked?'team_roster_locked':rosterStatusKey(rosterState(d.team.team_roster)))}}</p></div><Link :href="'/committee/rosters/'+d.team.team_roster.id" class="fp-primary">{{t(d.team.team_roster.latest?.status==='submitted'?'view_roster':'view_roster_readonly')}} <ArrowRight :size="17"/></Link></div>
                        <div v-if="d.team.team_roster.current_roster_version_id" class="s2-row"><div><strong>{{t('accounts')}}</strong><p class="s2-note">{{d.team.team_roster.issued_count??0}} / {{d.team.team_roster.approved_member_count??0}} {{t('accounts_issued_step')}}</p></div><Link :href="'/committee/players?squad='+d.team.team_roster.id" class="fp-outline">{{t('manage_player_accounts')}} <ArrowRight :size="17"/></Link></div>
                    </div>
                    <p v-else class="s2-note">{{t('team_assign_first')}}</p>
                    <div class="s2-title s2-gap"><div><h2>{{t('entries')}}</h2></div></div>
                    <div
                        v-for="entry in d.team.entries"
                        :key="entry.id"
                        class="s2-team-entry"
                    >
                        <div class="s2-row"><div><strong>{{ entry.name }}</strong><p class="s2-note">{{ t('registered') }} · {{ t(entry.published_roster_version_id === entry.current_roster_version_id && entry.current_roster_version_id ? 'public_roster_published' : 'public_roster_unpublished') }}</p></div><div class="s2-row-actions"><button v-if="d.team.is_open && entry.competition_status !== 'archived' && entry.latest?.status === 'approved' && entry.current_roster_version_id && entry.published_roster_version_id !== entry.current_roster_version_id" class="fp-primary" @click="publishCompetitionRoster(entry)">{{t('publish_roster')}}</button><Link :href="'/committee/competitions/'+entry.competition_id" class="fp-outline">{{ct('open_competition')}} <ArrowRight :size="17"/></Link></div></div>
                    </div>
                    <p v-if="!d.team.entries?.length" class="s2-note">{{ t('no_team_entries') }}</p>
                </section></template
            >
            <template v-if="screen === 'competitions'">
                <div v-if="!eligibleSeasons.length" class="fp-alert feedback-no-icon s2-banner"><Info :size="20" aria-hidden="true"/><span>{{ t('no_open_season') }}</span><Link href="/committee/seasons" class="fp-outline">{{ t('go_seasons') }}</Link></div>
                <div v-if="rows.length" class="s2-table">
                    <table>
                        <thead>
                            <tr>
                                <th>{{ t('competition') }}</th>
                                <th>{{ t('season') }}</th>
                                <th>{{ t('deadline') }}</th>
                                <th>{{ t('status') }}</th>
                                <th>{{ t('actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="r in rows" :key="r.id">
                                <td :data-label="t('competition')">
                                    <strong>{{ r.name }}</strong>
                                </td>
                                <td :data-label="t('season')">
                                    {{ r.season_name }}
                                </td>
                                <td :data-label="t('deadline')">
                                    {{
                                        r.registration_deadline
                                            ? new Date(
                                                  r.registration_deadline.replace(
                                                      ' ',
                                                      'T',
                                                  ) + 'Z',
                                              ).toLocaleString('en-GB', {
                                                  timeZone: 'Asia/Yangon',
                                              })
                                            : '—'
                                    }}
                                </td>
                                <td :data-label="t('status')">
                                    <span
                                        class="fp-badge"
                                        :class="badgeClass(r.status)"
                                        >{{ t(r.status ?? 'draft') }}</span
                                    >
                                </td>
                                <td :data-label="t('actions')">
                                    <Link
                                        class="fp-outline small"
                                        :href="
                                            '/committee/competitions/' + r.id
                                        "
                                        >{{ ct('open_competition') }}</Link
                                    >
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-else class="fp-card fp-empty">
                    <Trophy :size="36" />
                    <h3>{{ t('no_data') }}</h3>
                </div></template
            >
            <template v-if="screen==='competition' && d.competition && cw">
<div v-if="cw.tab==='overview'" class="cw-body">
<div class="cw-metrics"><div v-for="m in [{key:'registered',value:cw.registered},{key:'published',value:cw.has_source?cw.published+' / '+cw.fixtures:'-'},{key:'workflow_lineup_total',value:cw.lineups_submitted+' / '+cw.lineup_slots},{key:'workflow_finalized_total',value:cw.finalized+' / '+cw.fixtures}]" :key="m.key" class="fp-card cw-metric"><span>{{ct(m.key)}}</span><strong>{{m.value}}</strong></div></div>
<div class="cw-overview-grid">
<section class="fp-card cw-info"><p class="fp-kicker">{{ct('workflow_next_action')}}</p><h2>{{ct(cw.next_action)}}</h2><p v-if="cw.next_action==='workflow_waiting'">{{ct(cw.next_lineups===2?'workflow_both_ready':'workflow_lineup_pending')}}. {{ct('workflow_start_at',{when:date(cw.next_kickoff??undefined)})}}</p><p v-else>{{ct(cw.next_action==='workflow_read_only'?'workflow_read_only_hint':'workflow_next_hint')}}</p>
<div v-if="cw.next_kickoff" class="cw-notice">{{date(cw.next_kickoff)}}<span v-if="cw.next_lineups!==null"> · {{ct('submitted_sides',{n:cw.next_lineups})}}</span></div>
<div class="cw-row" style="margin-top:16px"><Link v-if="cw.next!=='overview'" :href="cw.next_fixture_id?resultUrl(cw.next_fixture_id):(cw.next_action==='workflow_standings'?tabUrl('results')+'?section=standings':tabUrl(cw.next))" class="fp-primary">{{ct(cw.next==='results'?'workflow_open_results':cw.next_action)}}</Link></div></section>
<section class="fp-card cw-progress"><h2>{{ct('progress')}}</h2><p>{{ct('progress_hint')}}</p>
<div class="cw-progress-row"><span class="cw-step" :class="{done:cw.registered>0&&cw.approved===cw.registered,current:cw.next==='teams'}">{{cw.registered>0&&cw.approved===cw.registered?'✓':'1'}}</span><div><strong>{{ct('teams_rosters')}}</strong><p>{{cw.registered?ct('registered_hint',{registered:cw.registered,approved:cw.approved}):ct('register_hint')}}</p></div><Link :href="tabUrl('teams')" class="fp-outline">{{ct(cw.next==='teams'&&!cw.archived?'register_teams':'view_teams')}}</Link></div>
<div class="cw-progress-row"><span class="cw-step" :class="{done:cw.has_source&&!cw.awaiting_draw,current:cw.next==='rules'}">{{cw.has_source&&!cw.awaiting_draw?'✓':'2'}}</span><div><strong>{{ct('rules_draw')}}</strong><p>{{ct(cw.awaiting_draw?'awaiting_draw':cw.has_source?'rules_committed':cw.rules_available?'rules_available_hint':'rules_hint')}}</p></div><Link v-if="cw.rules_available" :href="tabUrl('rules')" class="fp-outline">{{ct(cw.awaiting_draw&&!cw.archived?'continue_draw':cw.has_source||cw.archived?'view_draw':'configure_rules')}}</Link><span v-else class="fp-badge">{{ct('not_started')}}</span></div>
<div class="cw-progress-row"><span class="cw-step" :class="{current:cw.next==='fixtures'&&!cw.archived,done:cw.has_source&&cw.fixtures>0&&cw.published===cw.fixtures}">{{cw.has_source&&cw.fixtures>0&&cw.published===cw.fixtures?'✓':'3'}}</span><div><strong>{{ct('fixtures_lineups')}}</strong><p>{{cw.has_source?ct('fixture_status_hint',{published:cw.published,ready:cw.ready,needs:cw.needs_schedule}):ct('fixture_hint')}}</p></div><Link v-if="cw.fixtures_available" :href="tabUrl('fixtures')" class="fp-outline">{{ct(cw.archived||cw.published===cw.fixtures?'view_fixtures':'schedule')}}</Link><span v-else class="fp-badge">{{ct('not_available')}}</span></div><div class="cw-progress-row"><span class="cw-step" :class="{current:cw.next==='results',done:cw.fixtures>0&&cw.finalized===cw.fixtures}">4</span><div><strong>{{ct('next_stage')}}</strong><p>{{ct('workflow_finalized_total')}}: {{cw.finalized}} / {{cw.fixtures}}</p></div><Link v-if="cw.has_source" :href="tabUrl('results')" class="fp-outline">{{ct('workflow_open_results')}}</Link></div></section>
<section class="fp-card cw-info" style="grid-column:1/-1"><div class="cw-row"><h2>{{ct('competition_info')}}</h2><button v-if="d.competition.is_open" class="fp-outline" @click="competitionForm(d.competition)"><Pencil :size="16"/>{{t('edit_competition')}}</button></div>
<dl class="fp-settings-list"><div><dt>{{t('season')}}</dt><dd>{{cw.season_name}}</dd></div><div><dt>{{t('deadline')}}</dt><dd>{{date(d.competition.deadline_local)}}</dd></div><template v-if="!d.teamLimitsReady"><div><dt>{{t('min_roster')}}</dt><dd>{{d.competition.min_roster}}</dd></div><div><dt>{{t('max_roster')}}</dt><dd>{{d.competition.max_roster}}</dd></div></template><div><dt>{{t('players_per_side')}}</dt><dd>{{d.competition.players_per_side}}</dd></div><div><dt>{{t('substitutes_limit')}}</dt><dd>{{d.competition.substitutes_limit}}</dd></div><div><dt>{{(page.props.matchCopy as Record<string,string>).duration}}</dt><dd>{{cw.duration===null?ct('set_in_rules'):cw.duration+' '+(page.props.matchCopy as Record<string,string>).minutes}}</dd></div></dl></section>
</div></div>
<div v-else class="cw-body">
<div class="cw-metrics"><div v-for="m in [{key:'registered',value:d.entryCounts?.total},{key:'approved',value:d.entryCounts?.approved},{key:'teams_accounts',value:d.entryCounts?.accounts}]" :key="m.key" class="fp-card cw-metric"><span>{{ct(m.key)}}</span><strong>{{m.value??0}}</strong></div></div>
<section class="fp-card cw-entry-card"><div class="cw-card-head"><div><h2>{{ct('competition_entries')}}</h2><p>{{ct('entries_hint')}}</p></div><button v-if="d.competition.is_open&&d.eligible?.length" class="fp-primary" @click="registerForm(d.competition)"><Plus :size="18"/>{{t('register_team')}}</button></div>
<form v-if="d.entryCounts?.total" class="cw-entry-filter" @submit.prevent="entryFilter()"><label class="fp-field"><span>{{ct('search_team')}}</span><input v-model="entryQ" class="fp-input" :placeholder="ct('search_team')"/></label><label class="fp-field"><span>{{ct('roster_status')}}</span><select v-model="entryStatus" class="fp-input" @change="entryFilter()"><option value="">{{t('all_statuses')}}</option><option v-for="status in ['not_submitted','draft','submitted','approved','returned']" :value="status" :key="status">{{t(status)}}</option></select></label><label class="fp-field"><span>{{t('accounts')}}</span><select v-model="entryAccounts" class="fp-input" @change="entryFilter()"><option value="">{{ct('all_accounts')}}</option><option value="ready">{{ct('accounts_ready')}}</option><option value="missing">{{ct('accounts_missing')}}</option></select></label><button class="fp-outline">{{(page.props.matchCopy as Record<string,string>).filter}}</button></form>
<div v-if="d.entryRows?.data.length" class="s2-table cw-entry-table"><table><thead><tr><th>{{t('team')}}</th><th>{{ct('roster_status')}}</th><th>{{t('roster_size_label')}}</th><th>{{t('accounts')}}</th><th>{{t('actions')}}</th></tr></thead><tbody>
<tr v-for="e in d.entryRows.data" :key="e.id"><td :data-label="t('team')"><strong>{{e.display_name_snapshot}}</strong><small>{{e.class_label}}</small></td><td :data-label="ct('roster_status')"><span class="fp-badge" :class="badgeClass(rosterState(e))">{{t(rosterState(e))}}</span></td><td :data-label="t('roster_size_label')">{{e.member_count??0}}<template v-if="!d.teamLimitsReady"> / {{d.competition.max_roster}}</template></td><td :data-label="t('accounts')"><span v-if="e.latest?.status==='approved'" class="fp-badge" :class="e.accounts_ready?'positive':'warning'">{{e.accounts_ready?ct('accounts_ready'):(e.issued_count??0)+' / '+(e.member_count??0)}}</span><span v-else class="s2-muted">—</span></td><td :data-label="t('actions')"><Link :href="'/committee/teams/'+e.season_team_id" class="fp-outline">{{t('view_team')}}</Link></td></tr>
</tbody></table></div>
<div v-else class="fp-empty cw-empty"><ClipboardList :size="32"/><h3>{{d.entryCounts?.total?ct('no_matching'):ct('no_registered')}}</h3><p v-if="!d.entryCounts?.total">{{ct('register_hint')}}</p><button v-if="d.entryCounts?.total" class="fp-outline" @click="entryFilter(true)">{{t('reset_filters')}}</button></div>
<div v-if="d.entryRows?.total" class="cw-page-footer"><span>{{(page.props.matchCopy as Record<string,string>).showing}} {{d.entryRows.from}}–{{d.entryRows.to}} {{(page.props.matchCopy as Record<string,string>).of}} {{d.entryRows.total}}</span><div class="cw-row"><Link v-if="d.entryRows.prev_page_url" :href="d.entryRows.prev_page_url" class="fp-outline">{{(page.props.matchCopy as Record<string,string>).previous}}</Link><button v-else class="fp-outline" disabled>{{(page.props.matchCopy as Record<string,string>).previous}}</button><span>{{d.entryRows.current_page}} / {{d.entryRows.last_page}}</span><Link v-if="d.entryRows.next_page_url" :href="d.entryRows.next_page_url" class="fp-outline">{{(page.props.matchCopy as Record<string,string>).next}}</Link><button v-else class="fp-outline" disabled>{{(page.props.matchCopy as Record<string,string>).next}}</button></div></div>
</section><div v-if="d.competition.is_open&&!d.eligible?.length" class="cw-notice cw-row"><span>{{t('approved_team_required')}}</span><Link :href="'/committee/teams?season='+d.competition.season_id" class="fp-outline">{{t('view_teams')}}</Link></div></div>
</template>
            <template v-if="screen === 'rosters' || screen === 'my_rosters'"
                ><div v-if="rows.length" class="s2-table">
                    <table>
                        <thead>
                            <tr>
                                <th>{{ t('team') }}</th>
                                <th>{{ t('competition') }}</th>
                                <th>{{ t('status') }}</th>
                                
                                <th>{{ t('actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="r in rows" :key="r.id">
                                <td :data-label="t('team')">
                                    <strong>{{ r.team_name }}</strong
                                    ><small>{{ r.season_name }}</small>
                                </td>
                                <td :data-label="t('competition')">
                                    {{ r.competition_name }}
                                </td>
                                <td :data-label="t('status')">
                                    <span
                                        class="fp-badge"
                                        :class="badgeClass(rosterState(r))"
                                        >{{
                                            t(
                                                screen === 'my_rosters'
                                                    ? rosterStatusKey(
                                                          rosterState(r),
                                                      )
                                                    : rosterState(r),
                                            )
                                        }}</span
                                    >
                                </td>
                                
                                <td :data-label="t('actions')">
                                    <Link
                                        class="fp-outline small"
                                        :href="
                                            (screen === 'rosters'
                                                ? '/committee/rosters/'
                                                : '/my/rosters/') + r.id
                                        "
                                        >{{
                                            t(
                                                screen === 'rosters'
                                                    ? 'view_roster'
                                                    : 'my_rosters',
                                            )
                                        }}
                                        <ArrowRight :size="15"
                                    /></Link>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-else class="fp-card fp-empty">
                    <ClipboardList :size="36" />
                    <h3>{{ t('no_data') }}</h3>
                    <p>{{ t('no_data_hint') }}</p>
                </div></template
            >

            <template v-if="screen === 'my_roster' && squad">
                <div class="roster-context-cards">
                    <div class="fp-card"><small>{{t('roster_size_label')}}</small><strong>{{draft.length}}</strong><span class="roster-meter"><span :style="{width:Math.min(100,draft.length/Math.max(1,Number(squad.max_roster))*100)+'%'}"></span></span><p v-if="d.teamLimitsReady">{{t('roster_bounds')}}: {{squad.min_roster}}–{{squad.max_roster}}</p><p v-else>{{t('team_roster')}}</p></div>
                    <div class="fp-card"><small>{{t('approval_status_label')}}</small><strong>{{t(squad.is_open?rosterStatusKey(rosterStatus):'read_only')}}</strong></div>
                    <div class="fp-card"><small>{{t(rosterStatus==='submitted'?'roster_submitted_at':'last_saved')}}</small><strong>{{squad.latest?.updated_at?yangonTime(rosterStatus==='submitted'?squad.latest.submitted_at:squad.latest.updated_at):'—'}}</strong></div>
                </div>
<div
                    class="fp-alert roster-notice"
                    :class="{
                        warn: !squad.is_open || rosterStatus === 'returned',
                        'feedback-success': squad.is_open && rosterStatus === 'approved',
                    }"
                >
                    <div class="roster-notice-copy">
                        <strong>{{ t(rosterTitle) }}</strong>
                        <p>{{ t(rosterHint) }}</p>
                        <p v-if="!squad.is_open && rosterStatus !== 'approved'">
                            {{
                                t(
                                    squad.current_roster_version_id
                                        ? 'roster_closed_changes_not_effective'
                                        : 'roster_closed_no_approved',
                                )
                            }}
                        </p>
                        <p v-if="editable && incompleteCaptain" class="roster-muted">{{t('captain_details_required')}}</p>
                        <p
                            v-if="editable && minMissing > 0"
                            class="roster-muted"
                        >
                            {{ countLabel('roster_need_more', minMissing) }}
                        </p>
                        <p
                            v-if="
                                rosterStatus === 'returned' &&
                                squad.latest?.decision_reason
                            "
                        >
                            <strong>{{ t('reason') }}:</strong>
                            {{ squad.latest.decision_reason }}
                        </p>
                        <p
                            v-if="
                                rosterStatus === 'submitted' &&
                                squad.latest?.submitted_at
                            "
                            class="roster-muted"
                        >
                            {{ t('roster_submitted_at') }}:
                            {{ yangonTime(squad.latest.submitted_at) }}
                        </p>
                    </div>
                    <button
                        v-if="editable"
                        class="fp-primary roster-primary"
                        :disabled="busy || minMissing > 0 || incompleteCaptain"
                        @click="submitRoster()"
                    >
                        {{ t('submit_roster') }}
                    </button>
                    <button
                        v-else-if="canRevise"
                        class="fp-primary roster-primary"
                        :disabled="busy"
                        @click="startRevision()"
                    >
                        {{
                            t(
                                'edit_roster',
                            )
                        }}
                    </button>
                </div>
                <section class="fp-card roster-card">
                    <div class="s2-title roster-head">
                        <div>
                            <h2>{{ t('player_list') }}</h2>
                            <small
                                v-if="
                                    editable && squad.latest?.status === 'draft'
                                "
                                class="roster-saved"
                                ><Check :size="14" />{{
                                    t('all_changes_saved')
                                }}
                                · {{ yangonTime(squad.latest.updated_at) }}</small
                            >
                            <small v-else-if="editable" class="roster-muted">{{
                                t('not_submitted')
                            }}</small>
                            <span v-else class="roster-muted">{{
                                t('read_only')
                            }}</span>
                        </div>
                        <button
                            v-if="editable"
                            :disabled="atCapacity || busy"
                            class="fp-outline"
                            @click="memberForm()"
                        >
                            <Plus :size="18" />{{ t('add_player') }}
                        </button>
                    </div>
<div
                        v-if="Object.keys(rosterErrors).length"
                        class="fp-alert feedback-error s2-errors"
                        role="alert"
                    >
                        <p v-for="(message, key) in rosterErrors" :key="key">
                            {{ message }}
                        </p>
                    </div>
                    <div v-if="draft.length" class="s2-table roster-list">
                        <table>
                            <thead><tr><th>{{t('number')}}</th><th>{{t('full_name')}}</th><th>{{t('position')}}</th><th v-if="editable">{{t('actions')}}</th></tr></thead>
                            <tbody><tr v-for="(m,i) in draft" :key="m.player_id??i">
                                <td :data-label="t('number')" class="roster-number">{{m.jersey_number || '—'}}</td>
                                <td :data-label="t('full_name')"><strong>{{m.full_name}} <span v-if="m.user_id===user?.id" class="fp-badge positive">{{t('captain')}}</span></strong><small>{{m.username?'@'+m.username:t('new_player')}}</small></td>
                                <td :data-label="t('position')">{{m.position?t(m.position):t('captain_details_required')}}</td>
                                <td v-if="editable" :data-label="t('actions')"><div class="s2-row-actions"><button class="fp-outline small" :disabled="busy" @click="memberForm(i)">{{t('edit')}}</button><button v-if="m.user_id!==user?.id" class="fp-outline small s2-delete" :disabled="busy" @click="removeMember(i)">{{t('remove')}}</button></div></td>
                            </tr></tbody>
                        </table>
                    </div>                    <div v-else class="fp-empty">
                        <Users :size="34" />
                        <h3>{{ t('roster_no_players') }}</h3>
                        <p>
                            {{
                                t(
                                    editable
                                        ? 'roster_add_first'
                                        : 'roster_no_players_locked',
                                )
                            }}
                        </p>
                    </div>
                    <div class="roster-footer" v-if="editable">
                        <strong>{{
                            incompleteCaptain ? t('captain_details_required') : minMissing > 0
                                ? countLabel('roster_need_more', minMissing)
                                : t('roster_ready')
                        }}</strong>
                        <p>
                            {{
                                incompleteCaptain ? t('roster_submit_disabled') : atCapacity
                                    ? t('roster_capacity_reached')
                                    : t(
                                          minMissing > 0
                                              ? 'roster_submit_disabled'
                                              : 'roster_ready_hint',
                                      )
                            }}
                        </p>
                    </div>
                </section>
            </template>
            <template v-if="screen === 'review' && squad"
                ><div v-if="!squad.is_open" class="fp-alert warn s2-banner">
                    {{ t('deadline_closed') }}
                </div>
                <div
                    v-if="d.version?.decision_reason"
                    class="fp-alert warn s2-banner"
                >
                    {{ t('reason') }}: {{ d.version.decision_reason }}
                </div>
                <div class="roster-context-cards"><div class="fp-card"><small>{{t('roster_size_label')}}</small><strong>{{d.members?.length??0}}</strong><span class="roster-meter"><span :style="{width:Math.min(100,(d.members?.length??0)/Math.max(1,Number(squad.max_roster))*100)+'%'}"></span></span><p v-if="d.teamLimitsReady && squad.team_roster">{{t('roster_bounds')}}: {{squad.min_roster}}–{{squad.max_roster}}</p><p v-else>{{t('team_roster')}}</p></div><div class="fp-card"><small>{{t('approval_status_label')}}</small><strong>{{t(rosterStatusKey(d.version?.status??'not_submitted'))}}</strong><p v-if="!squad.is_open">{{t('team_roster_locked')}}</p></div><div class="fp-card"><small>{{t('accounts')}}</small><strong>{{(d.members?.length??0)-pendingAccounts}} / {{d.members?.length??0}}</strong><p>{{countLabel('batch_missing_n',pendingAccounts)}}</p></div></div><div v-if="approvedView" class="fp-alert feedback-success s2-banner batch-notice">
                    <div><strong>{{t(pendingAccounts?'roster_approved':'all_accounts_ready')}}</strong><p>{{t(pendingAccounts?'batch_ready_hint':'all_accounts_hint').replace(':existing',String((d.members?.length??0)-pendingAccounts)).replace(':new',String(pendingAccounts))}}</p></div>
                    <button v-if="canBatch" class="fp-primary" @click="batchForm()">{{countLabel('batch_create_n',pendingAccounts)}}</button>
                </div>
                <div class="s2-review">
                    <section class="fp-card">
                        <div class="s2-title"><h2>{{t('submitted_players')}}</h2><span class="fp-badge">{{d.members?.length??0}}</span></div>
                        <div v-if="d.members?.length" class="s2-table s2-scroll"><table><thead><tr><th>{{t('number')}}</th><th>{{t('full_name')}}</th><th>{{t('position')}}</th><th>{{t('account_status')}}</th></tr></thead><tbody>
                        <tr v-for="m in d.members" :key="m.player_id??m.jersey_number"><td :data-label="t('number')">{{m.jersey_number}}</td><td :data-label="t('full_name')"><strong>{{m.full_name}}</strong><small v-if="m.username">@{{m.username}}</small></td><td :data-label="t('position')">{{t(m.position)}}</td><td :data-label="t('account_status')"><span class="fp-badge" :class="m.user_id?'positive':'warning'">{{t(m.user_id?'existing_linked':'not_issued')}}</span></td></tr>
                        </tbody></table></div><div v-else class="fp-empty"><ClipboardList :size="34"/><h3>{{t('no_data')}}</h3></div>
                    </section>
                    <div>
                        <section class="fp-card"><h2>{{t('review_checklist')}}</h2><div v-for="item in [{key:'check_size',pass:d.checks?.size},{key:'check_jersey',pass:d.checks?.jersey},{key:'check_season_eligibility',pass:d.checks?.eligible}]" :key="item.key" class="s2-row"><Check v-if="item.pass" :size="17" class="check-green"/><Info v-else :size="17"/><span>{{t(item.key)}}</span></div></section>
                        <section v-if="hasReview" class="fp-card s2-gap"><h2>{{t('decision')}}</h2><p>{{t('approve_hint')}}</p><div class="s2-stack"><button v-if="squad.is_open" class="fp-primary" @click="decision(true)"><Check :size="18"/>{{t('approve_roster')}}</button><button class="fp-outline" @click="decision(false)">{{t('return_roster')}}</button></div></section>
                        <section v-if="squad.current_roster_version_id" class="fp-card s2-gap"><h2>{{t('approved_roster')}}</h2><Link class="fp-primary" :href="rosterUrl(squad.id,true)">{{t('accounts')}} <ArrowRight :size="16"/></Link></section>
                        
                    </div>
                </div></template
            >            <template v-if="screen === 'accounts'">
                <div v-if="squad" class="fp-alert s2-banner batch-notice"><div><strong>{{t('account_list_hint')}}</strong><p>{{t('account_list_privacy')}}</p></div><div class="s2-row-actions"><button v-if="canBatch" class="fp-primary" @click="batchForm()">{{countLabel('batch_create_n',pendingAccounts)}}</button><button class="fp-outline" v-if="d.print_rows?.length" @click="printAccounts(false)">{{t('print_account_list')}}</button></div></div>
                <section v-if="rows.length" class="fp-card"><div class="s2-title"><h2>{{squad?.team_name}}<template v-if="!cw"> · {{squad?.competition_name}}</template></h2><Link v-if="squad&&!cw" :href="rosterUrl(squad.id)" class="fp-outline small">{{t('view_roster')}}</Link></div>
                <div class="s2-table"><table><thead><tr><th>{{t('full_name')}}</th><th>{{baseT('username')}}</th><th>{{t('account_status')}}</th><th>{{t('actions')}}</th></tr></thead><tbody>
                <tr v-for="r in rows" :key="r.id"><td :data-label="t('full_name')"><strong>{{r.name}}</strong><small>{{squad?.team_name}} · {{squad?.class_label}}</small></td><td :data-label="baseT('username')"><strong>{{r.username?'@'+r.username:'—'}}</strong></td><td :data-label="t('account_status')"><span class="fp-badge" :class="accountState(r)==='active'?'positive':'warning'">{{t(accountState(r))}}</span></td><td :data-label="t('actions')"><button v-if="r.user_id&&squad?.season_status!=='archived'&&!r.archived_at" class="fp-outline small" @click="managePlayer(r)">{{t('manage_player_account')}} <ArrowRight :size="15"/></button><span v-else-if="!r.user_id&&squad?.season_status==='registration'" class="s2-muted">{{t('not_issued')}}</span></td></tr>
                </tbody></table></div></section>
                <div v-else class="fp-card fp-empty"><UserRound :size="35"/><h3>{{t('no_data')}}</h3><p>{{t('not_approved')}}</p></div>
                <div class="s2-gap" v-if="squad&&cw"><section class="fp-card"><h2>{{t('public_rosters')}}</h2><p>{{t('publish_hint')}}</p><div class="s2-end"><Link v-if="squad.published_roster_version_id" :href="'/teams/rosters/'+squad.id" class="fp-outline">{{t('view')}}</Link><button v-if="squad.season_status!=='archived'&&squad.current_roster_version_id!==squad.published_roster_version_id" class="fp-primary" @click="publish()">{{t('publish_roster')}}</button><span v-else-if="squad.published_roster_version_id" class="fp-badge positive">{{t('published')}}</span></div></section></div>
            </template>            <template v-if="screen === 'my_team'"
                ><div v-if="d.teams?.length" class="s2-tabs">
                    <Link
                        v-for="team in d.teams"
                        :key="team.id"
                        :href="'/my/teams?team=' + team.id"
                        class="fp-outline"
                        :class="{ 's2-active': team.id === d.team?.id }"
                        >{{ team.name }} · {{ team.season_name }}</Link
                    >
                </div>
                <div v-if="d.team" class="s2-split">
                    <section class="fp-card">
                        <h2>{{ d.team.name }}</h2>
                        <p>
                            {{ d.team.class_label }} · {{ d.team.season_name }}
                        </p>
                        <div v-for="s in d.squads" :key="s.id" class="s2-row">
                            <div>
                                <strong>{{ s.name }}</strong>
                                <p>
                                    {{
                                        s.own
                                            ? t('approved_roster')
                                            : t('not_submitted')
                                    }}
                                </p>
                                <small v-if="s.own"
                                    >{{ t('number') }}
                                    {{ s.own.jersey_number }} ·
                                    {{ t(s.own.position) }}</small
                                >
                            </div>
                            <Link
                                v-if="s.is_captain"
                                :href="'/my/rosters/' + s.id"
                                class="fp-outline"
                                >{{ t('my_rosters') }}</Link
                            >
                        </div>
                    </section>
                    <section class="fp-card">
                        <h2>{{ t('team_leadership') }}</h2>
                        <div class="s2-row">
                            <span>{{ t('captain') }}</span
                            ><strong>{{
                                d.team.captain?.name ?? t('not_assigned')
                            }}</strong>
                        </div>
                        <div class="s2-row">
                            <span>{{ t('coach') }}</span
                            ><strong>{{
                                d.team.coach?.name ?? t('not_assigned')
                            }}</strong>
                        </div>
                    </section>
                </div>
                <div v-else class="fp-card fp-empty">
                    <Users :size="34" />
                    <h3>{{ t('no_membership') }}</h3>
                </div>
                <section
                    v-for="s in d.squads?.filter((s) => s.members?.length)"
                    :key="s.id"
                    class="fp-card s2-gap"
                >
                    <h2>{{ t('approved_teammates') }} · {{ s.name }}</h2>
                    <div class="s2-table s2-scroll">
                        <table>
                            <thead>
                                <tr>
                                    <th>{{ t('number') }}</th>
                                    <th>{{ t('full_name') }}</th>
                                    <th>{{ t('position') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="m in s.members"
                                    :key="m.jersey_number"
                                >
                                    <td :data-label="t('number')">
                                        {{ m.jersey_number }}
                                    </td>
                                    <td :data-label="t('full_name')">
                                        {{ m.name }}
                                    </td>
                                    <td :data-label="t('position')">
                                        {{ t(m.position ?? '') }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section></template
            >
            <div v-if="pager && (pager.total > 0 || !['seasons','competitions'].includes(screen))" class="fp-pagination s2-gap">
                <span
                    >{{ t('showing') }} {{ pager.from ?? 0 }}–{{
                        pager.to ?? 0
                    }}
                    {{ t('of') }} {{ pager.total }}</span
                >
                <div v-if="pager.last_page > 1 || !['seasons','competitions'].includes(screen)">
                    <Link
                        v-if="pager.prev_page_url"
                        :href="pager.prev_page_url"
                        class="fp-outline small"
                        >{{ t('previous') }}</Link
                    ><button v-else disabled class="fp-outline small">
                        {{ t('previous') }}</button
                    ><span class="fp-page-number">{{ pager.current_page }}</span
                    ><Link
                        v-if="pager.next_page_url"
                        :href="pager.next_page_url"
                        class="fp-outline small"
                        >{{ t('next') }}</Link
                    ><button v-else disabled class="fp-outline small">
                        {{ t('next') }}
                    </button>
                </div>
            </div>
        </div>
        <Dialog
            :open="!!modal"
            @update:open="
                (v) => {
                    if (!v) close();
                }
            "
            ><DialogContent class="fp-modal s2-modal" :class="{ 's2-season-modal': !!modal?.layout, 's2-competition-modal': modal?.layout === 'competition', 's2-archive-modal': modal?.action === 'archive_season', 's2-leadership-modal': modal?.mode === 'leadership', 'batch-credentials-modal': modal?.mode === 'batch_credentials', 'roster-member-modal':modal?.mode==='member' }" :show-close-button="!modal?.layout || modal?.action === 'archive_season' || modal?.mode === 'leadership'" @escape-key-down="(busy || printRows) && $event.preventDefault()" @interact-outside="(busy || printRows) && $event.preventDefault()"
                ><DialogHeader :class="{ 's2-modal-head': !!modal?.layout }"
                    ><DialogTitle>{{
                        t(modal?.title ?? 'confirm')
                    }}</DialogTitle
                    ><DialogDescription>{{
                        modal?.mode === 'leadership' && leaderPerson
                            ? leaderPerson.name + ' · @' + leaderPerson.username
                            : modal?.hint
                            ? t(modal.hint)
                            : modal?.mode === 'credential'
                              ? t('credential_once')
                              : ''
                    }}</DialogDescription></DialogHeader
                >
                <template v-if="modal?.mode === 'leadership' && d.team && modal?.leaderKind && leaderPerson">
                    <div class="s2-leadership-body">
                        <div class="s2-leadership-group">
                            <h3>{{ t('team_assignment_group') }}</h3>
                            <button v-if="modal.leaderKind === 'captain'" type="button" class="s2-leader-action" @click="captainForm(d.team)"><span class="s2-leader-icon"><ArrowLeftRight :size="19" /></span><span><strong>{{ t('replace_captain') }}</strong><small>{{ t('replace_captain_description') }}</small></span><ArrowRight :size="16" /></button>
                            <button v-else type="button" class="s2-leader-action" :disabled="!otherCoaches.length" @click="coachForm(d.team)"><span class="s2-leader-icon"><ArrowLeftRight :size="19" /></span><span><strong>{{ t('replace_coach') }}</strong><small>{{ t(otherCoaches.length ? 'change_coach_description' : 'no_other_coaches') }}</small></span><ArrowRight :size="16" /></button>
                            <button type="button" class="s2-leader-action s2-leader-danger" @click="removeLeadership(d.team, modal.leaderKind)"><span class="s2-leader-icon"><Minus :size="19" /></span><span><strong>{{ t(modal.leaderKind === 'captain' ? 'remove_captain_assignment' : 'remove_coach_assignment') }}</strong><small>{{ t('remove_assignment_description') }}</small></span><ArrowRight :size="16" /></button>
                        </div>
                        <div v-if="modal.leaderKind === 'coach' || leaderPerson.player_id" class="s2-leadership-group">
                            <h3>{{ t('account_access_group') }}</h3>
                            <template v-if="modal.leaderKind === 'captain' && leaderPerson.player_id">
                                <button type="button" class="s2-leader-action" @click="playerReset(leaderPerson.player_id)"><span class="s2-leader-icon"><KeyRound :size="19" /></span><span><strong>{{ baseT('reset_password') }}</strong><small>{{ t('reset_player_description') }}</small></span><ArrowRight :size="16" /></button>
                                <button type="button" class="s2-leader-action" :class="{ 's2-leader-danger': leaderPerson.is_active }" @click="playerStatus(leaderPerson.player_id, !!leaderPerson.is_active)"><span class="s2-leader-icon"><Ban v-if="leaderPerson.is_active" :size="19" /><Check v-else :size="19" /></span><span><strong>{{ t(leaderPerson.is_active ? 'deactivate_account_label' : 'reactivate_account_label') }}</strong><small>{{ t(leaderPerson.is_active ? 'deactivate_player_description' : 'reactivate_player_description') }}</small></span><ArrowRight :size="16" /></button>
                            </template>
                            <Link v-else :href="'/committee/coaches?season=' + d.team.season_id + '&q=' + encodeURIComponent(leaderPerson.username ?? '')" class="s2-leader-action" @click="close()"><span class="s2-leader-icon"><ExternalLink :size="19" /></span><span><strong>{{ t('manage_coach_account') }}</strong><small>{{ t('manage_coach_account_description') }}</small></span><ArrowRight :size="16" /></Link>
                        </div>
                    </div>
                    <div class="fp-modal-actions"><button type="button" class="fp-outline" @click="close()">{{ t('close') }}</button></div>
                </template>
                <template v-else-if="modal?.mode==='manage_player'&&modal.playerTarget">
                    <div class="s2-leadership-body"><div class="s2-leadership-group"><h3>{{modal.playerTarget.name}} · @{{modal.playerTarget.username}}</h3>
                    <button class="s2-leader-action" @click="playerReset(modal.playerTarget.id)"><KeyRound :size="19"/><span><strong>{{baseT('reset_password')}}</strong><small>{{t('password_reset_warning')}}</small></span></button>
                    <button class="s2-leader-action" @click="playerStatus(modal.playerTarget.id,!!modal.playerTarget.is_active)"><Ban :size="19"/><span><strong>{{baseT(modal.playerTarget.is_active?'deactivate':'reactivate')}}</strong><small>{{t(modal.playerTarget.is_active?'deactivate_warning':'reactivate_warning')}}</small></span></button></div></div>
                    <div class="fp-modal-actions"><button class="fp-outline" @click="close()">{{t('close')}}</button></div>
                </template>
                <template v-else-if="modal?.mode==='batch_credentials'">
                    <div class="s2-bounded-body batch-body"><div class="fp-alert feedback-success"><strong>{{countLabel('batch_created_n',batchCount)}}</strong><p>{{t('batch_print_hint')}}</p></div>
                    <div class="s2-table batch-table"><table><thead><tr><th>{{t('full_name')}}</th><th>{{baseT('username')}}</th><th>{{t('temporary_password')}}</th><th>{{t('actions')}}</th></tr></thead><tbody>
                    <tr v-for="r in batchCredentials.filter(x=>x.password)" :key="r.id"><td :data-label="t('full_name')">{{r.name}}</td><td :data-label="baseT('username')"><code>{{r.username}}</code></td><td :data-label="t('temporary_password')"><code>{{revealed.includes(r.id)?r.password:'••••••••'}}</code></td><td :data-label="t('actions')"><div class="s2-row-actions"><button class="fp-outline small" @click="showPassword(r.id)">{{t(revealed.includes(r.id)?'hide_password':'show_password')}}</button><button class="fp-outline small" @click="copyAccount(r.username+' / '+r.password)">{{t('copy_password')}}</button></div></td></tr></tbody></table></div><p class="s2-muted">{{t('batch_one_time')}}</p></div>
                    <div class="fp-modal-actions"><button class="fp-primary" @click="printAccounts(true)">{{countLabel('print_all_accounts',batchCredentials.length)}}</button><button class="fp-outline" @click="doneBatch()">{{t('done')}}</button></div>
                </template>                <template v-else-if="modal?.mode === 'credential'"
                    ><div class="fp-alert">{{ t('credential_once') }}</div>
                    <div v-if="credentialUsername" class="fp-field"><label>{{ baseT('username') }}</label><div class="fp-credential"><code>{{ credentialUsername }}</code><button type="button" class="fp-outline small" @click="copyUsername">{{ baseT('copy_username') }}</button></div></div>
                    <div class="fp-credential">
                        <code>{{ visiblePassword ? credential : String.fromCharCode(0x2022).repeat(credential.length) }}</code><button type="button" class="fp-outline small" @click="visiblePassword = !visiblePassword">{{ baseT(visiblePassword ? 'hide_password' : 'show_password') }}</button><button
                            type="button"
                            class="fp-outline small"
                            @click="copy"
                        >
                            {{ t('copy_password') }}
                        </button>
                    </div>
                    <button class="fp-primary" @click="close()">
                        {{ t('close') }}
                    </button></template
                >
                <form
                    v-else
                    class="fp-form compact"
                    :novalidate="!!modal?.layout || modal?.mode === 'member'"
                    :class="{ 'roster-member-form': modal?.mode === 'member', 's2-bounded-form': !!modal?.layout }"
                    @submit.prevent="remoteSubmit"
                >
                    <div class="s2-modal-body" :class="{ 's2-bounded-body': !!modal?.layout }">
                    <div v-if="modal?.mode==='member'" class="roster-dialog-target"><strong>{{squad?.team_name}} · {{squad?.competition_name}}</strong><small>{{squad?.season_name}} · {{squad?.class_label}}</small></div><template v-if="modal?.mode==='member' && modal.index===undefined">
                        <div class="s2-choice-row roster-field-wide"><button type="button" class="s2-choice" :class="{selected:memberMode==='new'}" @click="chooseMemberMode('new')">{{t('new_player')}}<small>{{t('new_player_hint')}}</small></button><button type="button" class="s2-choice" :class="{selected:memberMode==='existing'}" @click="chooseMemberMode('existing')">{{t('player_in_season')}}<small>{{t('player_in_season_hint')}}</small></button></div>
                        <div v-if="memberMode==='existing'" class="fp-field roster-field-wide"><label for="roster-player-search">{{t('find_current_player')}}</label><input id="roster-player-search" v-model="memberSearch" class="fp-input" :placeholder="t('search')"/><small>{{squad?.season_name}} · {{t('same_season_only')}}</small>
                            <div class="roster-picks"><button v-for="p in eligibleMembers" :key="p.id" type="button" class="s2-choice roster-pick" :class="{selected:selectedMember===p.id}" @click="chooseExisting(p)"><span><strong>{{p.name}}</strong><small>{{p.username?'@'+p.username:t('not_issued')}} · {{squad?.class_label}}</small></span><Check v-if="selectedMember===p.id" :size="18"/></button></div><p v-if="!eligibleMembers.length" class="s2-muted">{{t('no_eligible_players')}}</p><p v-if="errors.player_id" class="fp-error">{{errors.player_id}}</p>
                        </div>
                    </template>
                    <template v-if="modal?.mode==='batch'"><div class="roster-dialog-target"><strong>{{rosterContext}}</strong></div><div class="s2-confirm-counts"><div><span>{{t('new_accounts')}}</span><strong>{{pendingAccounts}}</strong></div><div><span>{{t('existing_accounts')}}</span><strong>{{(d.members?.length??0)-pendingAccounts}}</strong></div></div><div class="fp-alert">{{t('batch_setup_hint')}}</div></template>                    <div v-if="modal?.teamTarget" class="s2-season-target"><div><strong>{{ modal.teamTarget.display_name_snapshot }}</strong><small>{{ modal.teamTarget.season_name }} · {{ modal.teamTarget.class_label }}</small></div></div>
                    <div v-if="modal?.captainTarget" class="s2-choice-row">
                        <button type="button" class="s2-choice" :class="{selected:form.mode==='new'}" :aria-pressed="form.mode==='new'" :disabled="busy" @click="captainForm(modal.captainTarget,'new')">{{ t('new_captain') }}<small>{{ t('new_captain_hint') }}</small></button>
                        <button type="button" class="s2-choice" :class="{selected:form.mode==='existing'}" :aria-pressed="form.mode==='existing'" :disabled="busy" @click="captainForm(modal.captainTarget,'existing')">{{ t('existing_player') }}<small>{{ t('existing_player_hint') }}</small></button>
                    </div>
                    <div v-if="modal?.captainTarget && form.mode==='new'" class="fp-alert">{{ t('captain_auto_credentials') }}</div>
                    <div v-if="modal?.captainTarget && form.mode==='existing' && !d.players?.length" class="fp-alert">{{ t('no_eligible_players') }}</div>
                    <div v-if="modal?.captainTarget && form.mode==='existing' && d.players?.length" class="fp-field s2-field-wide"><label for="captain-search">{{ t('search') }}</label><input id="captain-search" v-model="playerSearch" class="fp-input" @input="form.player_id=''" /></div>
                    <template v-if="modal?.seasonTarget">
                        <div v-if="modal.action !== 'archive_season'" class="s2-season-target">
                            <div><strong>{{ modal.seasonTarget.name }}</strong><small>{{ seasonPeriod(modal.seasonTarget) }}</small></div>
                            <span class="fp-badge" :class="badgeClass(modal.seasonTarget.status)">{{ t(modal.seasonTarget.status === 'registration' ? 'season_registration_open' : modal.seasonTarget.status ?? 'registration') }}</span>
                        </div>
                        <div v-if="modal.action === 'archive_season'" class="s2-archive-context">{{ modal.seasonTarget.name }} · {{ t(modal.seasonTarget.competitions_count ? 'all_competitions_completed' : 'no_scheduled_competitions') }}</div><div class="s2-confirm-counts"><div><span>{{ t(modal.action === 'archive_season' ? 'completed_competitions' : 'competitions') }}</span><strong>{{ modal.seasonTarget.competitions_count ?? 0 }}</strong></div><div><span>{{ t('teams') }}</span><strong>{{ modal.seasonTarget.teams_count ?? 0 }}</strong></div><div><span>{{ t('season_players') }}</span><strong>{{ modal.seasonTarget.players_count ?? 0 }}</strong></div><div><span>{{ t('season_coaches') }}</span><strong>{{ modal.seasonTarget.coaches_count ?? 0 }}</strong></div></div>
                    </template>
                    <div v-if="modal?.target" class="roster-dialog-target">
                        <strong>{{ modal.target }}</strong
                        ><small v-if="modal.detail">{{ modal.detail }}</small>
                    </div>
                    <div
                        v-if="discardPrompt"
                        class="fp-alert warn"
                        role="alert"
                    >
                        <strong>{{ t('discard_changes_title') }}</strong>
                        <p>{{ t('discard_changes_hint') }}</p>
                        <div class="fp-modal-actions">
                            <button
                                type="button"
                                class="fp-outline"
                                @click="discardPrompt = false"
                            >
                                {{ t('continue_editing') }}</button
                            ><button
                                type="button"
                                class="fp-primary"
                                @click="close(true)"
                            >
                                {{ t('discard_changes') }}
                            </button>
                        </div>
                    </div>
                    <div v-if="errors.player_id && modal?.mode==='member' && memberMode!=='existing'" class="fp-error" role="alert">{{errors.player_id}}</div><div v-if="errors.general" class="fp-error" role="alert">
                        {{ errors.general }}
                    </div>
                    <div
                        v-for="f in (modal?.mode==='member'&&memberMode==='existing'?modal.fields.filter(x=>x.key!=='full_name'):modal?.fields)"
                        :key="f.key"
                        class="fp-field"
                        @input="delete errors[f.key]" @change="delete errors[f.key]"
                        :class="{
                            's2-field-wide': (modal?.layout === 'team' && modal?.mode !== 'member') || (modal?.layout === 'competition' ? f.key === 'registration_deadline' : modal?.layout === 'season' && f.key === 'name'),
                            'roster-field-wide': [
                                'full_name',
                                'school_email',
                            ].includes(f.key),
                        }"
                    >
                        <label :for="'s2-' + f.key">{{ t(f.label) }}</label
                        ><select
                            v-if="f.type === 'select'"
                            :id="'s2-' + f.key"
                            v-model="form[f.key]"
                            class="fp-input"
                            :required="f.required"
                            :disabled="f.readonly"
                            :aria-invalid="!!errors[f.key]"
                        >
                            <option value="">{{ t('select') }}</option>
                            <option
                                v-for="o in (modal?.captainTarget && f.key === 'player_id' ? filteredPlayers.map(p => ({value:String(p.id),label:p.name+' (@'+p.username+')'})) : f.options)"
                                :key="o.value"
                                :value="o.value"
                            >
                                {{ o.label }}
                            </option></select
                        ><textarea
                            v-else-if="f.type === 'textarea'"
                            :id="'s2-' + f.key"
                            v-model="form[f.key]"
                            class="fp-input s2-textarea"
                            :required="f.required"
                        ></textarea>
                        <div
                            v-else-if="f.type === 'password'"
                            class="s2-password"
                        >
                            <input
                                :id="'s2-' + f.key"
                                v-model="form[f.key]"
                                class="fp-input"
                                :type="visiblePassword ? 'text' : 'password'"
                                :required="f.required"
                                autocomplete="new-password"
                            /><button
                                type="button"
                                class="fp-outline small"
                                @click="visiblePassword = !visiblePassword"
                            >
                                {{
                                    baseT(
                                        visiblePassword
                                            ? 'hide_password'
                                            : 'show_password',
                                    )
                                }}</button
                            ><button
                                type="button"
                                class="fp-outline small"
                                @click="generate"
                            >
                                <KeyRound :size="15" />{{
                                    t('generate_password')
                                }}
                            </button>
                        </div>
                        <input
                            v-else
                            :id="'s2-' + f.key"
                            v-model="form[f.key]"
                            class="fp-input"
                            :type="f.type ?? 'text'"
                            :required="f.required"
                            :readonly="f.readonly"
                            :aria-invalid="!!errors[f.key]"
                        />
                        <p v-if="errors[f.key]" class="fp-error" role="alert">
                            {{ errors[f.key] }}
                        </p>
                    </div>
                    <p
                        v-for="(message, key) in Object.fromEntries(
                            Object.entries(errors).filter(
                                ([k]) =>
                                    k !== 'general' &&
                                    !modal?.fields.some((f) => f.key === k),
                            ),
                        )"
                        :key="key"
                        class="fp-error"
                        role="alert"
                    >
                        {{ message }}
                    </p>
                    <div v-if="modal?.warning" class="fp-alert s2-field-wide" :class="{ 's2-danger-notice': modal.destructive, warn: !modal.destructive }">{{ t(modal.warning) }}</div>
                    <div v-if="modal?.action === 'archive_season'" class="fp-alert s2-field-wide">{{ t('archive_history_retained') }}</div><div v-if="modal?.action === 'archive_season' && (modal.seasonTarget?.draft_awards_count??0)>0" class="fp-alert warning s2-field-wide">{{t('draft_awards_private')}}</div>
                    </div>
                    <div class="fp-modal-actions">
                        <button
                            type="button"
                            class="fp-outline"
                            :disabled="busy"
                            @click="close()"
                        >
                            {{ t('cancel') }}</button
                        ><button
                            type="submit"
                            class="fp-primary"
                            :class="{
                                'roster-danger':
                                    modal?.mode === 'remove_member' || modal?.destructive,
                            }"
                            :disabled="busy || discardPrompt || staleModal"
                        >
                            {{
                                busy
                                    ? t('processing')
                                    : t(
                                          modal?.action ??
                                              (modal?.fields.length
                                                  ? 'save'
                                                  : 'confirm'),
                                      )
                            }}
                        </button>
                    </div>
                </form></DialogContent
            ></Dialog
        >
    </WorkspaceLayout>    <Teleport to="body"><div v-if="printRows" class="fp-print-overlay"><div class="fp-print-toolbar"><div><strong>{{t('print_preview')}}</strong><p>{{t('print_private')}}</p></div><div class="s2-row-actions"><button class="fp-outline" @click="closePrint()">{{t('back')}}</button><button class="fp-primary" @click="windowPrint()">{{t('print')}}</button></div></div>
        <article class="fp-print-paper"><header><strong class="fp-print-brand">UCSH<br> FOOTBALL</strong><div><strong>{{t('sports_committee')}}</strong><p>{{t('print_private')}}</p></div></header><h1>{{t('account_list_hint')}}</h1><p>{{squad?.season_name}} · {{squad?.competition_name}} · {{squad?.class_label}}</p><h3>{{squad?.team_name}} · {{countLabel('roster_player_count',printRows.length)}}</h3><div class="fp-print-table"><table><thead><tr><th>{{t('serial_no')}}</th><th>{{t('full_name')}}</th><th>{{baseT('username')}}</th><th>{{t(printWithPasswords?'temporary_password':'account_status')}}</th></tr></thead><tbody><tr v-for="(r,i) in printRows" :key="r.id"><td>{{i+1}}</td><td>{{r.name}}</td><td>{{r.username}}</td><td>{{printWithPasswords?(r.password??t('previously_issued')):t(r.state??'active')}}</td></tr></tbody></table></div><aside>{{t(printWithPasswords?'batch_one_time':'account_list_privacy')}}</aside></article>
    </div></Teleport>
</template>
<style scoped>
.s2-modal-body:not(.s2-bounded-body) { display: contents; }
.s2-season-actions { display:flex; flex-wrap:wrap; gap:9px; align-items:center; }
.s2-delete { color:var(--fp-red); }
.s2-muted { color:var(--fp-muted); font-size:13px; margin-top:4px; overflow-wrap:anywhere; }
.s2-no-margin { margin-bottom:0; }
.s2-protection { display:flex; gap:12px; align-items:flex-start; }
.s2-protection svg { flex:none; color:var(--fp-accent); }

.s2 {
    min-width: 0;
}
.s2-back {
    margin-bottom: 16px;
}
.s2-gap {
    margin-top: 18px;
}
.s2-title {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 13px;
}
.s2-title h2 {
    margin: 0;
}
.s2-stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 20px;
}
.s2-stat {
    display: flex;
    align-items: center;
    gap: 15px;
    padding: 17px 20px;
    min-width: 0;
}
.s2-stat svg {
    color: var(--fp-accent);
    flex-shrink: 0;
}
.s2-stat small {
    display: block;
    color: var(--fp-muted);
    font-size: 13px;
}
.s2-stat strong {
    display: block;
    font-size: 25px;
    font-weight: 800;
    overflow-wrap: anywhere;
}
.s2-stat .s2-date {
    font-size: 19px;
}
.s2-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 12px 0;
    border-bottom: 1px solid var(--fp-border);
    flex-wrap: wrap;
    overflow-wrap: anywhere;
}
.s2-row:last-child {
    border-bottom: 0;
}
.s2-row p,
.s2-row small {
    font-size: 13px;
    color: var(--fp-muted);
}
.s2-row strong {
    font-weight: 700;
}
.s2-row svg {
    color: var(--fp-accent);
    flex-shrink: 0;
}
.s2-note {
    margin-top: 16px !important;
}
.s2-end {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    flex-wrap: wrap;
    margin-top: 18px;
}
.s2-stack {
    display: grid;
    gap: 10px;
    margin-top: 20px;
}
.s2-split,
.s2-review {
    display: grid;
    grid-template-columns: minmax(0, 1.45fr) minmax(0, 1fr);
    gap: 18px;
}
.s2-review {
    grid-template-columns: minmax(0, 1.8fr) minmax(0, 1fr);
}
.s2-banner {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 18px;
}
.s2-banner svg {
    flex-shrink: 0;
}
.s2-banner > span {
    flex: 1;
    min-width: 0;
    overflow-wrap: anywhere;
}
.s2-filters .fp-search {
    min-width: 0;
}
.s2-table {
    container: s2-list / inline-size;
    background: var(--fp-card);
    border: 1px solid var(--fp-border);
    border-radius: 10px;
    overflow: auto;
    min-width: 0;
}
.s2-table table {
    width: 100%;
    border-collapse: collapse;
    table-layout: auto;
    text-align: left;
}
.s2-table th {
    background: var(--fp-bg);
    font-size: 13px;
    font-weight: 740;
    padding: 12px 14px;
    text-align: left;
    overflow-wrap: anywhere;
}
.s2-table td {
    font-size: 14px;
    border-top: 1px solid var(--fp-border);
    padding: 14px;
    vertical-align: middle;
    overflow-wrap: anywhere;
}
.s2-table td strong {
    display: block;
    font-weight: 700;
}
.s2-table td small {
    display: block;
    color: var(--fp-muted);
    font-size: 12px;
    overflow-wrap: anywhere;
}
.s2-scroll {
    max-height: 470px;
    overflow: auto;
    scrollbar-gutter: stable;
}
.s2-scroll thead th {
    position: sticky;
    top: 0;
    z-index: 1;
}
.s2-row-actions {
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
}
.s2-entry {
    margin-bottom: 8px;
}
.s2-entry:last-child {
    margin-bottom: 0;
}
.s2-errors { margin: 12px 0; }
.s2-tabs {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 18px;
}
.s2-active {
    border-color: var(--fp-accent);
    color: var(--fp-accent);
}
.s2-modal {
    max-height: 90dvh;
    overflow: auto;
    max-width: min(520px, 95vw) !important;
}
.s2-password {
    display: flex;
    gap: 7px;
    flex-wrap: wrap;
}
.s2-password input {
    flex-basis: 100%;
}
.s2-textarea {
    min-height: 100px;
    padding: 10px;
}
.s2-modal .fp-form,
.s2-modal .fp-field {
    min-width: 0;
}
@container s2-list (max-width:740px) {
    .s2-table table,
    .s2-table tbody {
        display: block;
    }
    .s2-table thead {
        display: none;
    }
    .s2-table tr {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px 14px;
        padding: 14px;
        border-bottom: 1px solid var(--fp-border);
    }
    .s2-table tr:last-child {
        border-bottom: 0;
    }
    .s2-table td {
        border: 0;
        padding: 0;
        min-width: 0;
    }
    .s2-table td:before {
        content: attr(data-label);
        display: block;
        font-size: 12px;
        color: var(--fp-muted);
        margin-bottom: 4px;
    }
    .s2-table td:first-child,
    .s2-table td:last-child {
        grid-column: 1/-1;
    }
    .s2-table .fp-outline {
        max-width: 100%;
        white-space: normal;
    }
}
.s2-review .s2-table {
    container: s2-review-list / inline-size;
}
.s2-review .s2-row {
    justify-content: flex-start;
    flex-wrap: nowrap;
    align-items: flex-start;
}
@container s2-review-list (max-width:550px) {
    .s2-table table,
    .s2-table tbody {
        display: block;
    }
    .s2-table thead {
        display: none;
    }
    .s2-table tr {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px 14px;
        padding: 14px;
        border-bottom: 1px solid var(--fp-border);
    }
    .s2-table tr:last-child {
        border-bottom: 0;
    }
    .s2-table td {
        border: 0;
        padding: 0;
        min-width: 0;
    }
    .s2-table td:before {
        content: attr(data-label);
        display: block;
        font-size: 12px;
        color: var(--fp-muted);
        margin-bottom: 4px;
    }
    .s2-table td:first-child,
    .s2-table td:last-child {
        grid-column: 1/-1;
    }
    .s2-table .fp-outline {
        max-width: 100%;
        white-space: normal;
    }
}
@media (max-width: 1050px) {
    .s2-split,
    .s2-review {
        grid-template-columns: 1fr;
    }
    .s2-filters .fp-search {
        flex-basis: 100%;
        max-width: none;
    }
    .s2-stats {
        gap: 10px;
    }
    .s2-stat {
        padding: 14px;
    }
}
@media (max-width: 600px) {
    .s2-stats {
        grid-template-columns: 1fr;
    }
    .s2-stat {
        padding: 12px;
    }
    .s2-stat strong {
        font-size: 21px;
    }
    .s2-end {
        justify-content: stretch;
    }
    .s2-end > * {
        flex: 1 1 auto;
    }
    .s2-scroll {
        max-height: 560px;
    }
}

.roster-steps {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 18px;
    margin-bottom: 12px;
}
.roster-steps > div {
    display: flex;
    align-items: center;
    flex: 1;
    gap: 8px;
    color: var(--fp-muted);
    font-weight: 650;
    min-width: 0;
}
.roster-steps > div:not(:last-child)::after {
    content: '';
    flex: 1;
    height: 1px;
    background: var(--fp-border);
    margin: 0 8px;
}
.roster-step-dot {
    display: grid;
    place-items: center;
    flex-shrink: 0;
    border: 1px solid var(--fp-border);
    width: 26px;
    height: 26px;
    border-radius: 50%;
    font-size: 12px;
}
.roster-steps .roster-step-current {
    color: var(--fp-fg);
}
.roster-step-current .roster-step-dot {
    color: var(--fp-accent-ink);
    background: var(--fp-accent);
    border-color: var(--fp-accent);
}
.roster-steps .roster-step-done {
    color: var(--fp-positive-ink);
}
.roster-step-done .roster-step-dot {
    color: var(--fp-positive-ink);
    background: var(--fp-positive);
    border-color: transparent;
}
.roster-notice {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 14px;
}
.roster-notice > svg {
    flex-shrink: 0;
    align-self: flex-start;
}
.roster-notice-copy {
    min-width: 0;
    flex: 1;
    overflow-wrap: anywhere;
}
.roster-notice-copy > strong {
    display: block;
    margin-bottom: 3px;
}
.roster-notice-copy p {
    margin: 0;
}
.roster-primary {
    flex-shrink: 0;
    white-space: normal;
}
.roster-card {
    padding: 0;
    overflow: hidden;
}
.roster-head {
    padding: 18px 20px 10px;
    margin: 0;
}
.roster-saved {
    color: var(--fp-positive-ink);
    display: flex;
    align-items: center;
    gap: 5px;
    flex-wrap: nowrap;
    align-items: flex-start;
    font-size: 12px;
    margin-top: 4px;
}
.roster-saved svg {
    flex-shrink: 0;
    margin-top: 2px;
}
.roster-muted {
    color: var(--fp-muted);
    font-size: 12px;
}
.roster-meta {
    display: flex;
    gap: 10px 20px;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    padding: 11px 20px;
    border-bottom: 1px solid var(--fp-border);
    color: var(--fp-muted);
    font-size: 13px;
}
.roster-meta strong {
    color: var(--fp-fg);
}
.roster-count {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 7px;
}
.roster-meter {
    width: 76px;
    height: 6px;
    background: var(--fp-neutral);
    border-radius: 5px;
    overflow: hidden;
}
.roster-meter > span {
    display: block;
    height: 100%;
    background: var(--fp-accent);
    border-radius: 5px;
}
.roster-list {
    border: 0;
    border-radius: 0;
    overflow: visible;
}
.roster-list th {
    background: var(--fp-card);
    color: var(--fp-muted);
}
.roster-list td {
    padding: 9px 12px;
}
.roster-list .roster-number {
    color: var(--fp-accent);
    font-weight: 800;
    font-size: 18px;
}
.roster-list .fp-badge {
    font-size: 11px;
    vertical-align: middle;
}
.roster-footer {
    background: var(--fp-bg);
    border-top: 1px solid var(--fp-border);
    padding: 12px 20px;
    font-size: 13px;
}
.roster-footer p {
    color: var(--fp-muted);
    margin: 2px 0 0;
}
.roster-dialog-target {
    background: var(--fp-bg);
    border: 1px solid var(--fp-border);
    border-radius: 8px;
    padding: 12px;
    overflow-wrap: anywhere;
}
.roster-dialog-target small {
    display: block;
    color: var(--fp-muted);
}
.roster-member-form {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
}
.roster-member-form.s2-bounded-form { display:flex;flex-direction:column;gap:0; }
.roster-member-form > .s2-modal-body {grid-column:1/-1;width:100%;}
.roster-member-form > .s2-modal-body > :not(.fp-field),
.roster-member-form > .s2-modal-body > .roster-field-wide,
.roster-member-form > .fp-modal-actions {
    grid-column: 1/-1;
}
@media (max-width: 480px) {
    .roster-member-form {
        grid-template-columns: 1fr;
    }
}
.roster-danger {
    background: var(--fp-red) !important;
    color: #fff !important;
    border-color: var(--fp-red) !important;
}
@container s2-list (max-width:740px) {
    .roster-list tr {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px 12px;
        padding: 14px;
    }
    .roster-list td {
        font-size: 13px;
        min-width: 0;
    }
    .roster-list td:first-child { grid-column: 1; grid-row: 2; }
    .roster-list td:nth-child(2) { grid-column: 1 / -1; grid-row: 1; }
    .roster-list td:nth-child(3) { grid-column: 2; grid-row: 2; }
    .roster-list td:nth-child(4) { grid-column: 1 / -1; grid-row: 3; }
    .roster-list td::before {
        font-size: 11px;
        margin-bottom: 1px;
    }
}
@media (max-width: 760px) {
    .roster-steps {
        padding: 10px;
        gap: 6px;
        font-size: 11px;
    }
    .roster-steps > div {
        gap: 5px;
    }
    .roster-steps > div:not(:last-child)::after {
        display: none;
    }
    .roster-step-dot {
        width: 22px;
        height: 22px;
    }
    .roster-notice {
        flex-wrap: wrap;
        align-items: flex-start;
    }
    .roster-notice-copy {
        flex-basis: 100%;
    }
    .roster-primary {
        width: 100%;
    }
    .roster-head,
    .roster-meta,
    .roster-footer {
        padding: 12px;
    }
    .roster-card .roster-head h2 {
        font-size: 20px;
    }
}
</style>




