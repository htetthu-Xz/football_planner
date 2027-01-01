<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class MatchResults
{
    public function __construct(private FootballRoster $roster, private MatchSchedule $schedule, private ResultProgression $progression) {}

    public function fail(string $key, string $field = 'general'): never
    {
        throw ValidationException::withMessages([$field => __('stage5.'.$key)]);
    }

    public function writable(stdClass $c): bool
    {
        return in_array($c->status, ['drawn', 'live'], true) && ! $c->archived_at && $this->roster->row('seasons', (int) $c->season_id)->status !== 'archived';
    }

    public function ready(stdClass $f): bool
    {
        return ! $f->superseded_at && $f->published_at && $f->home_squad_id && $f->away_squad_id && $f->home_squad_id !== $f->away_squad_id && $f->kickoff_at && Carbon::parse($f->kickoff_at, 'UTC')->lte(now());
    }

    /** @return array<string,mixed> */
    public function view(stdClass $f): array
    {
        $r = $this->progression->report($f);
        $c = $this->roster->row('competitions', (int) $f->competition_id);
        $submitted = DB::table('match_lineups')->where('fixture_id', $f->id)->where('status', 'submitted')->whereIn('squad_id', array_filter([$f->home_squad_id, $f->away_squad_id]))->pluck('squad_id')->map(fn ($id) => (int) $id)->all();

        return $this->projectView($f, $this->schedule->fixtureView($f), $this->writable($c), $r, $submitted);
    }

    /**
     * Read-only result listing; keep write and correction checks on the original fresh-row path.
     * @param iterable<int,stdClass> $fixtures
     * @return list<array<string,mixed>>
     */
    public function views(stdClass $competition, iterable $fixtures): array
    {
        $rows = collect($fixtures);
        if ($rows->isEmpty()) {
            return [];
        }
        $ids = $rows->pluck('id')->all();
        $fixtureViews = $this->schedule->fixtureViews($rows);
        $writable = $this->writable($competition);
        $lineups = DB::table('match_lineups')->whereIn('fixture_id', $ids)->where('status', 'submitted')->get(['fixture_id', 'squad_id'])->groupBy('fixture_id');
        $reports = DB::table('match_result_versions')->whereIn('fixture_id', $ids)->whereIn('revision', $rows->pluck('official_revision')->filter()->unique())->get(['fixture_id', 'revision', 'report'])->keyBy(fn ($v) => $v->fixture_id.':'.$v->revision);

        return array_values($rows->map(function ($f) use ($fixtureViews, $writable, $lineups, $reports) {
            $submitted = $lineups->get($f->id, collect())->pluck('squad_id')->map(fn ($id) => (int) $id)->all();
            $report = $reports->get($f->id.':'.$f->official_revision)?->report;
            $r = $report ? json_decode($report, true, 512, JSON_THROW_ON_ERROR) : null;

            return $this->projectView($f, $fixtureViews[$f->id], $writable, $r, $submitted);
        })->all());
    }

    /**
     * @param array<string,mixed> $fixtureView
     * @param array<string,mixed>|null $r
     * @param array<int,int> $submitted
     * @return array<string,mixed>
     */
    private function projectView(stdClass $f, array $fixtureView, bool $writable, ?array $r, array $submitted): array
    {
        $ready = $this->ready($f);
        $state = ! $writable || $f->superseded_at ? 'workflow_read_only'
            : (! $f->published_at ? 'workflow_unpublished' : (! $f->home_squad_id || ! $f->away_squad_id || $f->home_squad_id === $f->away_squad_id ? 'workflow_progression'
            : (! $ready ? 'workflow_waiting' : match ($f->status) {'live' => 'workflow_live', 'awaiting_result' => 'workflow_report', 'finalized' => 'workflow_finalized', default => 'workflow_start'})));
        return [...$fixtureView, 'live_home' => $f->live_home, 'live_away' => $f->live_away, 'official' => $r ? [$r['home'], $r['away']] : null, 'official_revision' => $f->official_revision, 'can_start' => $writable && $ready && $f->status === 'scheduled', 'can_write' => $writable && $ready,
            'workflow_state' => $state, 'home_lineup_submitted' => in_array((int) $f->home_squad_id, $submitted, true), 'away_lineup_submitted' => in_array((int) $f->away_squad_id, $submitted, true),
            'kickoff_iso' => $f->kickoff_at ? Carbon::parse($f->kickoff_at, 'UTC')->toIso8601String() : null, 'server_now' => now()->toIso8601String()];
    }

    /** @return list<array<string,mixed>> */
    public function eligible(stdClass $f): array
    {
        $rule = $this->roster->row('competition_rule_versions', (int) $f->rule_version_id);
        $entries = array_column(json_decode($rule->entrants, true), null, 'id');
        $teams = [];
        foreach ([$f->home_squad_id, $f->away_squad_id] as $id) {
            if (! $id || ! isset($entries[$id])) {
                continue;
            }
            $entry = $entries[$id];
            $line = DB::table('match_lineups')->where('fixture_id', $f->id)->where('squad_id', $id)->where('status', 'submitted')->first();
            $suggestions = $line ? array_column(json_decode($line->selection, true), 'selection', 'member_id') : [];
            $members = DB::table('roster_members')->where('roster_version_id', $entry['roster_id'])->orderBy('jersey_number')->get(['id', 'display_name_snapshot as name', 'jersey_number as jersey', 'position'])->map(fn ($m) => ['id' => (int) $m->id, 'name' => $m->name, 'jersey' => $m->jersey, 'position' => $m->position, 'suggestion' => $suggestions[$m->id] ?? 'none'])->all();
            $teams[] = ['id' => (int) $id, 'name' => $entry['name'], 'members' => $members];
        }

        return $teams;
    }

    /**
     * @param  array<string,mixed>  $data
     * @return array<string,mixed>
     */
    public function report(stdClass $f, array $data, bool $final): array
    {
        $rule = $this->roster->row('competition_rule_versions', (int) $f->rule_version_id);
        $rules = json_decode($rule->rules, true);
        $s = json_decode($f->source, true);
        $knockout = ! in_array($s['kind'], ['group', 'league'], true);
        $teams = $this->eligible($f);
        $members = [];
        $count = [];
        $normal = [0, 0];
        $own = [0, 0];
        $players = [];
        foreach ($teams as $i => $team) {
            foreach ($team['members'] as $m) {
                $members[$m['id']] = [$i, $m];
            }$count[$i] = ['starting' => 0, 'substitute' => 0];
        }
        foreach ($data['players'] ?? [] as $p) {
            $id = (int) $p['id'];
            if (! isset($members[$id]) || isset($players[$id])) {
                $this->fail('invalid_player', 'players');
            }
            [$side,$m] = $members[$id];
            $role = $p['participation'];
            $g = (int) $p['goals'];
            $o = (int) $p['own_goals'];
            $y = (int) $p['yellow'];
            $red = (int) $p['red'];
            if (($role === 'none' && ($g || $o)) || $y > 2 || $red > 1 || ($y === 2 && $red !== 1)) {
                $this->fail('invalid_player', 'players');
            }
            if ($role !== 'none') {
                $count[$side][$role]++;
            }
            $normal[$side] += $g;
            $own[1 - $side] += $o;
            $players[$id] = ['id' => $id, 'team' => $teams[$side]['id'], 'name' => $m['name'], 'jersey' => $m['jersey'], 'participation' => $role, 'goals' => $g, 'own_goals' => $o, 'yellow' => $y, 'red' => $red];
        }
        $home = (int) $data['home'];
        $away = (int) $data['away'];
        $unknown = [(int) ($data['unknown_home'] ?? 0), (int) ($data['unknown_away'] ?? 0)];
        $reason = trim($data['unknown_reason'] ?? '');
        $ph = isset($data['penalty_home']) ? (int) $data['penalty_home'] : null;
        $pa = isset($data['penalty_away']) ? (int) $data['penalty_away'] : null;
        if ($final) {
            foreach ($count as $v) {
                if ($v['starting'] !== $rules['players_per_side'] || $v['substitute'] > $rules['substitutes_limit']) {
                    $this->fail('participation', 'players');
                }
            }
            if ($home !== $normal[0] + $own[0] + $unknown[0] || $away !== $normal[1] + $own[1] + $unknown[1] || (($unknown[0] || $unknown[1]) && $reason === '')) {
                $this->fail('reconcile', 'players');
            }
            if ($knockout && $home === $away) {
                if ($rules['knockout_tie'] !== 'penalties' || $ph === null || $pa === null || $ph === $pa) {
                    $this->fail('winner_required', 'penalty_home');
                }
            } elseif ($ph !== null || $pa !== null) {
                $this->fail('penalties_invalid', 'penalty_home');
            }
        }

        return ['home' => $home, 'away' => $away, 'players' => array_values($players), 'unknown_home' => $unknown[0], 'unknown_away' => $unknown[1], 'unknown_reason' => $reason, 'reference' => trim($data['reference'] ?? ''), 'penalty_home' => $ph, 'penalty_away' => $pa];
    }

    /** @param array<string,mixed> $data */
    public function act(int $competition, int $id, User $actor, string $action, array $data): void
    {
        DB::transaction(function () use ($competition, $id, $actor, $action, $data) {
            $c = $this->roster->row('competitions', $competition, true);
            $f = $this->roster->row('fixtures', $id, true);
            abort_unless((int) $f->competition_id === $competition, 404);
            if (! $this->writable($c) || ! $this->ready($f) || (int) $f->revision !== (int) $data['revision']) {
                $this->fail('stale');
            }
            $change = ['revision' => $f->revision + 1, 'updated_at' => now()];
            switch ($action) {
                case 'start':
                case 'direct':
                    if ($f->status !== 'scheduled' || ! ($data['confirmed'] ?? false)) {
                        $this->fail('locked');
                    }
                    $change += ['started_at' => now(), 'status' => $action === 'start' ? 'live' : 'awaiting_result', 'live_home' => $action === 'start' ? 0 : null, 'live_away' => $action === 'start' ? 0 : null];
                    if ($action === 'direct') {
                        $change['ended_at'] = now();
                    }
                    DB::table('competitions')->where('id', $competition)->update(['status' => 'live', 'updated_at' => now()]);
                    break;
                case 'score':
                case 'end':
                    if ($f->status !== 'live' || ($action === 'end' && ! ($data['confirmed'] ?? false))) {
                        $this->fail('locked');
                    }
                    $change += ['live_home' => (int) $data['home'], 'live_away' => (int) $data['away']];
                    if ($action === 'end') {
                        $change += ['status' => 'awaiting_result', 'ended_at' => now()];
                    }
                    break;
                case 'draft':
                case 'finalize':
                case 'correct':
                    if (($action === 'correct' && $f->status !== 'finalized') || ($action !== 'correct' && $f->status !== 'awaiting_result')) {
                        $this->fail('locked');
                    }
                    $report = $this->report($f, $data, $action !== 'draft');
                    if ($action === 'draft') {
                        $change['report_draft'] = json_encode($report, JSON_THROW_ON_ERROR);
                        break;
                    }
                    if (! ($data['confirmed'] ?? false)) {
                        $this->fail('confirm');
                    }
                    $reason = trim($data['reason'] ?? '');
                    if ($action === 'correct' && $reason === '') {
                        $this->fail('reason_required', 'reason');
                    }
                    $projected = $this->progression->calculate($competition, $id, $report);
                    if (collect($projected['impacts'])->contains(fn ($i) => $i['blocked'])) {
                        $this->fail('blocked');
                    }
                    DB::table('match_result_versions')->insert(['fixture_id' => $id, 'revision' => $f->official_revision + 1, 'report' => json_encode($report, JSON_THROW_ON_ERROR), 'actor_id' => $actor->id, 'reason' => $reason ?: null, 'finalized_at' => now()]);
                    $change += ['official_revision' => $f->official_revision + 1, 'status' => 'finalized', 'report_draft' => null];
                    $this->applyImpacts($projected, $actor);
                    $this->notify($f, $action === 'correct' ? 'result_corrected' : 'result_finalized', $f->revision + 1);
                    break;
                default:abort(404);
            }
            DB::table('fixtures')->where('id', $id)->update($change);
            $this->roster->record($actor, 'result.'.$action, 'fixture', $id);
        }, 3);
    }

    /** @param array<string,mixed> $projection */
    private function applyImpacts(array $projection, User $actor): void
    {
        foreach ($projection['impacts'] as $i) {
            if ($i['blocked']) {
                $this->fail('blocked');
            }
            $f = $this->roster->row('fixtures', $i['id'], true);
            $new = array_filter([$i['home_id'], $i['away_id']]);
            $removed = array_diff(array_filter([$f->home_squad_id, $f->away_squad_id]), $new);
            if ($removed && $f->published_at) {
                foreach ($removed as $squad) {
                    $old = clone $f;
                    $old->home_squad_id = $squad;
                    $old->away_squad_id = null;
                    $this->notify($old, 'participant_removed', $f->revision + 1);
                }
            }
            DB::table('match_lineups')->where('fixture_id', $f->id)->whereNotIn('squad_id', $new)->update(['status' => 'superseded', 'revision' => DB::raw('revision + 1'), 'selection' => '[]', 'updated_by' => $actor->id, 'updated_at' => now()]);
            DB::table('fixtures')->where('id', $f->id)->update(['home_squad_id' => $i['home_id'], 'away_squad_id' => $i['away_id'], 'lineups_published_at' => null, 'revision' => $f->revision + 1, 'updated_at' => now()]);
            $this->notify($this->roster->row('fixtures', (int) $f->id), 'participants_resolved', $f->revision + 1);
        }
    }

    private function notify(stdClass $f, string $kind, int $revision): void
    {
        $records = [];
        if (! $f->published_at) {
            return;
        }
        foreach (array_filter([$f->home_squad_id, $f->away_squad_id]) as $sq) {
            foreach ($this->schedule->recipients((int) $sq) as $u) {
                $records[] = ['recipient_id' => $u, 'event_key' => "result:$kind:$f->id:$revision", 'source_type' => 'fixture', 'source_id' => $f->id, 'source_revision' => $revision, 'title_key' => 'stage5.'.$kind, 'safe_payload_json' => json_encode(['fixture_id' => $f->id]), 'target_ref' => $kind === 'participant_removed' ? '/my/matches' : "/my/matches/$f->id", 'created_at' => now()];
            }
        }
        app(NoticeCenter::class)->recordMany($records);
    }

    /** @param list<int> $ranking */
    public function resolve(int $competition, User $actor, string $key, string $fingerprint, array $ranking, string $evidence): void
    {
        DB::transaction(function () use ($competition, $actor, $key, $fingerprint, $ranking, $evidence) {
            $c = $this->roster->row('competitions', $competition, true);
            if (! $this->writable($c)) {
                $this->fail('locked');
            }
            $p = $this->progression->calculate($competition);
            $table = collect($p['tables'])->firstWhere('key', $key);
            $tie = collect(is_array($table['ties'] ?? null) ? $table['ties'] : [])->firstWhere('fingerprint', $fingerprint);
            if (! $tie) {
                $this->fail('stale');
            }$ids = array_column($tie['teams'], 'id');
            $actual = $ranking;
            sort($ids);
            sort($actual);
            if ($ids !== $actual || trim($evidence) === '') {
                $this->fail('tie_invalid');
            }
            DB::table('competition_tie_resolutions')->insert(['competition_id' => $competition, 'rule_version_id' => $c->current_rule_version_id, 'group_key' => $key, 'fingerprint' => $fingerprint, 'ranking' => json_encode($ranking), 'evidence' => trim($evidence), 'actor_id' => $actor->id, 'resolved_at' => now()]);
            $this->applyImpacts($this->progression->calculate($competition), $actor);
        }, 3);
    }

    public function complete(int $id, User $actor): void
    {
        DB::transaction(function () use ($id, $actor) {
            $c = $this->roster->row('competitions', $id, true);
            if (! $this->writable($c) || ! $this->progression->calculate($id)['complete']) {
                $this->fail('incomplete');
            }DB::table('competitions')->where('id', $id)->update(['status' => 'completed', 'updated_at' => now()]);
            $c->status = 'completed';
            app(CompetitionRecords::class)->freeze($c, $actor);
            $this->roster->record($actor, 'competition.completed', 'competition', $id);
        }, 3);
    }
}
