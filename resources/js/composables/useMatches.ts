import { usePage } from '@inertiajs/vue3';
export interface Fixture {
    id: number;
    competition_id: number; lineup_count?:number|null;
    competition_name: string;
    phase: string;
    number: number;
    home: string;
    away: string;
    home_id: number | null;
    away_id: number | null;
    pending: boolean;
    duration: number;
    kickoff: string | null;
    venue: string | null;
    published: boolean;
    ready: boolean;
    revision: number;
    status: string;
    live_home?: number|null;
    live_away?: number|null;
    official?: number[]|null;
    official_revision?: number;
    superseded: boolean;
    editable: boolean;
    workflow_state?:string;
    home_lineup_submitted?:boolean;
    away_lineup_submitted?:boolean;
    kickoff_iso?:string|null;
    server_now?:string;
}
export interface MatchMember {
    id: number;
    name: string;
    jersey: number;
    position: string;
    available: boolean;
    selection: 'none' | 'starting' | 'substitute';
    self: boolean;
}
export interface Lineup {
    squad: number;
    name: string;
    roster_id: number;
    starter_limit: number;
    sub_limit: number;
    editable: boolean;
    status: string;
    live_home?: number|null;
    live_away?: number|null;
    official?: number[]|null;
    official_revision?: number;
    revision: number;
    members: MatchMember[];
}
export function useMatches() {
    const page = usePage();
    const tr = (key: string) =>
        (page.props.matchCopy as Record<string, string> | undefined)?.[key] ??
        (page.props.resultCopy as Record<string,string> | undefined)?.[key] ?? key;
    const pos = (key: string) =>
        (page.props.stageCopy as Record<string, string> | undefined)?.[key] ??
        (page.props.resultCopy as Record<string,string> | undefined)?.[key] ?? key;
    const date = (s: string | null) =>
        s ? s.replace('T', ' · ') : tr('no_schedule');
    const state = (f: Fixture) =>
        f.superseded
            ? 'superseded'
            : f.published
              ? (f.status === 'scheduled' ? 'published' : f.status)
              : f.ready
                ? 'ready'
                : 'unscheduled';
    return { tr, pos, date, state };
}
