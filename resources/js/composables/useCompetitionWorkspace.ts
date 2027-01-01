import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
export type WorkspaceTab = 'overview' | 'teams' | 'rules' | 'fixtures' | 'results';
export interface CompetitionContext {
    id: number;
    name: string;
    season_name: string;
    status: string;
    archived: boolean;
    registration_open: boolean;
    tab: WorkspaceTab;
    rules_available: boolean;
    fixtures_available: boolean;
    has_rules: boolean;
    has_source: boolean;
    awaiting_draw: boolean;
    next: WorkspaceTab;
    next_action: string;
    next_fixture_id: number | null;
    next_kickoff: string | null;
    next_lineups: number | null;
    lineups_submitted: number;
    lineup_slots: number;
    finalized: number;
    registered: number;
    approved: number;
    fixtures: number;
    published: number;
    ready: number;
    needs_schedule: number;
    duration: number | null;
    deadline_local: string;
}
export function useCompetitionWorkspace() {
    const page = usePage();
    const context = computed(
        () =>
            page.props.competitionWorkspace as
                | CompetitionContext
                | null
                | undefined,
    );
    const tr = (key: string, replace: Record<string, string | number> = {}) =>
        Object.entries(replace).reduce(
            (out, [k, v]) => out.replace(':' + k, String(v)),
            (page.props.workspaceCopy as Record<string, string> | undefined)?.[
                key
            ] ?? key,
        );
    const base = computed(() =>
        context.value
            ? '/committee/competitions/' + context.value.id
            : '/committee/competitions',
    );
    const tabUrl = (tab: WorkspaceTab) =>
        base.value +
        {
            overview: '',
            teams: '/entries',
            rules: '/builder',
            fixtures: '/fixtures',
            results: '/results',
        }[tab];
    const rosterUrl = (squad: number, accounts = false) =>
        context.value
            ? base.value + '/rosters/' + squad + (accounts ? '/accounts' : '')
            : accounts
              ? '/committee/players?squad=' + squad
              : '/committee/rosters/' + squad;
    const withListContext = (path: string) => {
        const input = new URLSearchParams(page.url.split('?')[1] ?? '');
        const output = new URLSearchParams();
        for (const key of ['search', 'phase', 'status', 'page']) {
            const value = input.get(key);
            if (value) output.set(key, value);
        }
        return path + (output.size ? '?' + output.toString() : '');
    };
    const listUrl = (tab: WorkspaceTab) => withListContext(tabUrl(tab));
    const fixtureUrl = (id: number, edit = false) =>
        withListContext(base.value + '/fixtures/' + id + (edit ? '/edit' : ''));
    const resultUrl = (id: number) => base.value + '/results/' + id;
    return { context, tr, base, tabUrl, rosterUrl, fixtureUrl, resultUrl, listUrl, withListContext };
}
