<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class CompetitionRecords
{
    public function __construct(private CompetitionDraw $draw, private MatchSchedule $matches, private ResultProgression $progression) {}

    /**
     * Read only; snapshots are never regenerated on a GET.
     * @return array<string,mixed>
     */
    public function read(stdClass $competition): array
    {
        $archive = DB::table('competition_archives')->where('competition_id', $competition->id)->first();
        if ($archive) {
            return [...json_decode($archive->records_json, true, 512, JSON_THROW_ON_ERROR), 'frozen' => true, 'integrity_warning' => false];
        }
        $data = $this->build($competition);
        unset($data['references']);
        $closed = in_array($competition->status, ['completed', 'archived'], true);

        return [...$data, 'frozen' => false, 'integrity_warning' => $closed && ! $data['complete']];
    }

    /**
     * Freeze only validated completed records; caller locks the competition inside its transaction.
     * Legacy incomplete history is not fabricated. A strict new completion must succeed atomically.
     */
    public function freeze(stdClass $competition, ?User $actor, bool $strict = true): bool
    {
        if (DB::table('competition_archives')->where('competition_id', $competition->id)->exists()) {
            return true;
        }
        $data = $this->build($competition);
        $refs = $data['references'];
        if (! $data['complete'] || ! $refs['rule_id'] || ! in_array($competition->status, ['completed', 'archived'], true)) {
            if ($strict) {
                throw ValidationException::withMessages(['general' => __('stage9.incomplete_records')]);
            }

            return false;
        }
        unset($data['references']);
        DB::table('competition_archives')->insert([
            'competition_id' => $competition->id, 'rule_version_id' => $refs['rule_id'], 'draw_version_id' => $refs['draw_id'],
            'frozen_by' => $actor?->id, 'references_json' => json_encode($refs, JSON_THROW_ON_ERROR),
            'records_json' => json_encode($data, JSON_THROW_ON_ERROR), 'frozen_at' => now(),
        ]);

        return true;
    }

    /** @return array<string,mixed> */
    private function build(stdClass $competition): array
    {
        $id = (int) $competition->id;
        $source = $this->matches->source($competition);
        $entrants = $source['entrants'] ?? $this->draw->entrants($id);
        $ids = array_column($entrants, 'id');
        $squads = DB::table('squads')->whereIn('id', $ids)->where('competition_id', $id)->get(['id', 'season_team_id'])->keyBy('id');
        $teams = [];
        $rosterIds = [];
        foreach ($entrants as $entrant) {
            $sq = $squads->get($entrant['id']);
            if (! $sq) {
                continue;
            }
            $rosterIds[(int) $entrant['id']] = (int) $entrant['roster_id'];
            $teams[(int) $entrant['id']] = ['id' => (int) $entrant['id'], 'season_team_id' => (int) $sq->season_team_id, 'name' => $entrant['name'], 'rank' => null,
                'p' => 0, 'w' => 0, 'd' => 0, 'l' => 0, 'gf' => 0, 'ga' => 0];
        }
        $versions = DB::table('roster_versions')->whereIn('id', array_values($rosterIds))->get(['id', 'squad_id'])->keyBy('id');
        $valid = count($teams) === count($entrants);
        foreach ($rosterIds as $sq => $rv) {
            $valid = $valid && (int) ($versions->get($rv)->squad_id ?? 0) === $sq;
        }
        $players = [];
        $playerRows = DB::table('roster_members')->whereIn('roster_version_id', array_values($rosterIds))
            ->get(['id', 'roster_version_id', 'player_id', 'display_name_snapshot', 'jersey_number', 'position']);
        $byRoster = array_flip($rosterIds);
        foreach ($playerRows as $member) {
            $teamId = $byRoster[(int) $member->roster_version_id] ?? null;
            if ($teamId === null || ! isset($teams[$teamId])) {
                $valid = false;
                continue;
            }
            $players[(int) $member->id] = ['id' => (int) $member->id, 'player_id' => $member->player_id === null ? null : (int) $member->player_id,
                'team_id' => $teamId, 'team' => $teams[$teamId]['name'], 'season_team_id' => $teams[$teamId]['season_team_id'],
                'name' => $member->display_name_snapshot, 'jersey' => (int) $member->jersey_number, 'position' => $member->position,
                'apps' => 0, 'goals' => 0, 'yellow' => 0, 'red' => 0];
        }

        $fixtures = $this->progression->fixtures($id);
        $fixtureIds = array_map(fn ($f) => (int) $f->id, array_values($fixtures));
        $reports = DB::table('match_result_versions')->whereIn('fixture_id', $fixtureIds)
            ->whereIn('revision', array_values(array_unique(array_map(fn ($f) => (int) $f->official_revision, $fixtures))))
            ->get(['id', 'fixture_id', 'revision', 'report'])->keyBy(fn ($v) => $v->fixture_id.':'.$v->revision);
        $resultIds = [];
        $totalGoals = 0;
        $scores = [];
        foreach ($fixtures as $f) {
            if (! $source || (int) $f->rule_version_id !== $source['rule_id'] || (int) ($f->draw_version_id ?? 0) !== (int) ($source['draw_id'] ?? 0)) {
                $valid = false;
                continue;
            }
            if ($f->status !== 'finalized') {
                continue;
            }
            $record = $reports->get($f->id.':'.$f->official_revision);
            $home = (int) $f->home_squad_id;
            $away = (int) $f->away_squad_id;
            if (! $f->published_at || ! $record || ! isset($teams[$home], $teams[$away]) || $home === $away) {
                $valid = false;
                continue;
            }
            $r = json_decode($record->report, true, 512, JSON_THROW_ON_ERROR);
            $h = (int) $r['home']; $a = (int) $r['away'];
            $resultIds[(int) $f->id] = (int) $record->id;
            $scores[(int) $f->id] = ['home' => $teams[$home]['name'], 'away' => $teams[$away]['name'], 'score' => [$h, $a], 'penalties' => $r['penalty_home'] !== null ? [(int) $r['penalty_home'], (int) $r['penalty_away']] : null];
            $totalGoals += $h + $a;
            foreach ([[$home, $h, $a], [$away, $a, $h]] as [$team, $gf, $ga]) {
                if (! isset($teams[$team])) {
                    $valid = false;
                    continue;
                }
                $row = $teams[$team];
                $row['p']++;
                $row['gf'] += $gf; $row['ga'] += $ga;
                if ($gf > $ga) {
                    $row['w']++;
                } elseif ($gf === $ga) {
                    $row['d']++;
                } else {
                    $row['l']++;
                }
                $teams[$team] = $row;
            }
            $seen = [];
            foreach ($r['players'] as $p) {
                $member = (int) $p['id'];
                if (! isset($players[$member]) || isset($seen[$member]) || $players[$member]['team_id'] !== (int) $p['team']
                    || ! in_array((int) $p['team'], [$home, $away], true)) {
                    $valid = false;
                    continue;
                }
                $seen[$member] = true;
                if (in_array($p['participation'], ['starting', 'substitute'], true)) {
                    $players[$member]['apps']++;
                    $players[$member]['goals'] += (int) $p['goals'];
                }
                $players[$member]['yellow'] += (int) $p['yellow'];
                $players[$member]['red'] += (int) $p['red'];
            }
        }
        $projection = $this->progression->calculate($id);
        $complete = $valid && $projection['complete'] && ! $projection['impacts']
            && $source !== null && count($source['fixtures']) === count($fixtures) && count($resultIds) === count($fixtures);
        if ($complete) {
            foreach ($projection['placements'] as $rank => $teamId) {
                if (isset($teams[$teamId])) {
                    $teams[$teamId]['rank'] = (int) $rank;
                }
            }
        }
        $teams = array_values($teams);
        usort($teams, fn ($a, $b) => ($a['rank'] ?? PHP_INT_MAX) <=> ($b['rank'] ?? PHP_INT_MAX) ?: strnatcasecmp($a['name'], $b['name']));
        $players = array_values($players);
        usort($players, fn ($a, $b) => $b['goals'] <=> $a['goals'] ?: $b['apps'] <=> $a['apps'] ?: strnatcasecmp($a['name'], $b['name']));
        return ['teams' => $teams, 'players' => $players, 'complete' => $complete, 'champion' => $complete ? $projection['champion'] : null,
            'final' => $complete && $projection['final_match_id'] !== null ? ($scores[$projection['final_match_id']] ?? null) : null,
            'match_count' => count($fixtures), 'finalized_count' => count($resultIds), 'total_goals' => $totalGoals,
            'format' => $source['rules']['format'] ?? null, 'standings' => $projection['tables'],
            'references' => ['rule_id' => $source['rule_id'] ?? null, 'draw_id' => $source['draw_id'] ?? null, 'roster_versions' => $rosterIds,
                'result_versions' => $resultIds, 'tie_resolutions' => $projection['resolution_ids']],
        ];
    }

    /** @return list<array<string,mixed>> */
    public function seasonCompetitions(int $season): array
    {
        // Scope is deliberately one academic year, normally one or two competitions.
        return array_values(DB::table('competitions')->where('season_id', $season)->orderBy('name')->get()
            ->map(function ($c) {
                $r = $this->read($c);
                return ['id' => (int) $c->id, 'name' => $c->name, 'status' => $c->status, 'champion' => $r['champion'],
                    'format' => $r['format'], 'match_count' => $r['match_count'], 'finalized_count' => $r['finalized_count'],
                    'integrity_warning' => $r['integrity_warning']];
            })->all());
    }
}
