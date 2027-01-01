import { useFootball } from './useFootball';
export interface Entrant {
    id: number;
    name: string;
    roster_id?: number;
}
export interface Path {
    name: string;
    home: string;
    away: string;
}
export interface Rules {
    format: string;
    rounds: number;
    groups: number[];
    matches: Path[];
    points: Record<string, number | null>;
    tiebreak: string[];
    final_resolution: string | null;
    knockout_tie: string | null;
    third_place: boolean;
    duration: number | null;
    players_per_side: number;
    substitutes_limit: number;
    registration_deadline?: string;
    min_roster?: number;
    max_roster?: number;
}
export interface Version {
    id: number;
    number: number;
    rules: Rules;
    entrants: Entrant[];
    reason: string | null;
    published_at: string;
}
export interface Draw {
    id: number;
    number: number;
    rule_id: number;
    allocation: {
        groups: number[][];
        slots: { home: number | null; away: number | null }[];
        byes: number[];
    };
    fixtures: unknown[];
    drawn_at: string;
}
export interface Competition {
    id: number;
    name: string;
    status: string;
    current_rule_version_id: number | null;
    current_draw_version_id: number | null;
    players_per_side?: number;
    substitutes_limit?: number;
    registration_deadline?: string;
    min_roster?: number;
    max_roster?: number;
    season_name?: string;
}
export function useCompetitionDraw() {
    const { page, locale } = useFootball();
    const tr = (key: string) =>
        (page.props.drawCopy as Record<string, string>)?.[key] ?? key;
    const groupName = (i: number) =>
        tr('group_label') +
        ' ' +
        (i < 26 ? String.fromCharCode(65 + i) : String(i + 1));
    const time = (v: string) =>
        new Intl.DateTimeFormat(locale.value === 'my' ? 'my-MM' : 'en-GB', {
            dateStyle: 'medium',
            timeStyle: 'medium',
            timeZone: 'Asia/Yangon',
        }).format(new Date(v.replace(' ', 'T') + 'Z'));
    const pathName = (name: string) =>
        name === 'Final'
            ? tr('final')
            : name === 'Third-place match'
              ? tr('third')
              : name
                    .replace(
                        /^Semifinal (\d+)$/,
                        (_, n) => tr('semi') + ' ' + n,
                    )
                    .replace(
                        /^Round (\d+) · (\d+)$/,
                        (_, r, n) => tr('round') + ' ' + r + ' · ' + n,
                    );
    const label = (v: string, paths: Path[]) => {
        const [k, a, b] = v.split(':');
        return !v
            ? tr('select')
            : k === 'g'
              ? groupName(Number(a)) + ' · ' + tr('rank') + ' ' + b
              : tr(k === 'w' ? 'winner' : 'loser') +
                ' · ' +
                pathName(paths[Number(a)]?.name ?? '');
    };
    const matchCount = (r: Rules, n: number) =>
        r.format === 'league'
            ? ((n * (n - 1)) / 2) * r.rounds
            : r.format === 'knockout'
              ? n - 1 + (r.third_place && n >= 4 ? 1 : 0)
              : r.groups.reduce(
                    (s, c) => s + ((c * (c - 1)) / 2) * r.rounds,
                    0,
                ) + r.matches.length;
    return { tr, groupName, time, label, matchCount, pathName };
}
