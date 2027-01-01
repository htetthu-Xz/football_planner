<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class CompetitionDraw
{
    public function __construct(private FootballRoster $roster) {}

    private function fail(string $key, string $field = 'general'): never
    {
        throw ValidationException::withMessages([$field => __('stage3.'.$key)]);
    }

    /** @return list<array{id:int,name:string,roster_id:int}> */
    public function entrants(int $id): array
    {
        return array_values(DB::table('squads as sq')
            ->join('season_teams as st', 'st.id', '=', 'sq.season_team_id')
            ->join('competitions as c', 'c.id', '=', 'sq.competition_id')
            ->join('roster_versions as v', 'v.id', '=', 'sq.current_roster_version_id')
            ->where('sq.competition_id', $id)->where('sq.context', 'internal')
            ->whereColumn('v.squad_id', 'sq.id')->whereColumn('st.season_id', 'c.season_id')
            ->where('st.status', 'active')->where('v.status', 'approved')
            ->orderBy('st.display_name_snapshot')->orderBy('sq.id')
            ->get(['sq.id', 'st.display_name_snapshot as name', 'v.id as roster_id'])
            ->map(fn ($r) => ['id' => (int) $r->id, 'name' => (string) $r->name, 'roster_id' => (int) $r->roster_id])->all());
    }

    public function editable(stdClass $c): bool
    {
        return in_array($c->status, ['draft', 'registration', 'rules_published', 'drawn'], true)
            && $this->roster->row('seasons', (int) $c->season_id)->status === 'registration';
    }

    /** @param array<string,mixed> $r */
    public function validateStructure(array $r, int $n): void
    {
        if ($n < 2) {
            $this->fail('need_entrants', 'entrants');
        }
        if ($r['format'] !== 'group') {
            return;
        }
        $sizes = $r['groups'];
        if (count($sizes) < 2 || min($sizes) < 2 || array_sum($sizes) !== $n) {
            $this->fail('capacity_error', 'groups');
        }
        $used = [];
        $matches = $r['matches'];
        if (! count($matches)) {
            $this->fail('paths_error', 'matches');
        }
        $names = [];
        foreach ($matches as $i => $match) {
            $name = mb_strtolower(trim($match['name']));
            if ($name === '' || isset($names[$name])) {
                $this->fail('paths_error', 'matches');
            }
            $names[$name] = true;
            foreach ([$match['home'], $match['away']] as $source) {
                if (isset($used[$source])) {
                    $this->fail('paths_error', 'matches');
                }
                if (preg_match('/^g:(0|[1-9]\d*):([1-9]\d*)$/D', $source, $m)) {
                    if (! isset($sizes[(int) $m[1]]) || (int) $m[2] < 1 || (int) $m[2] > $sizes[(int) $m[1]]) {
                        $this->fail('paths_error', 'matches');
                    }
                } elseif (preg_match('/^[wl]:(0|[1-9]\d*)$/D', $source, $m)) {
                    if ((int) $m[1] >= $i) {
                        $this->fail('paths_error', 'matches');
                    }
                } else {
                    $this->fail('paths_error', 'matches');
                }
                $used[$source] = true;
            }
        }
        // All group winners must lead to one final winner; independent consolation branches are allowed.
        $championship = [];
        foreach ($matches as $i => $match) {
            $championship[$i] = false;
            foreach ([$match['home'], $match['away']] as $source) {
                if (preg_match('/^g:\d+:1$/D', $source) || (preg_match('/^w:(\d+)$/D', $source, $m) && $championship[(int) $m[1]])) {
                    $championship[$i] = true;
                }
            }
        }
        $terminal = 0;
        foreach ($championship as $i => $qualifying) {
            if ($qualifying && ! isset($used["w:$i"])) {
                $terminal++;
            }
        }
        if ($terminal !== 1) {
            $this->fail('paths_error', 'matches');
        }
        // Each group winner participates; advancing a lower rank may not skip a higher rank.
        foreach ($sizes as $i => $size) {
            if (! isset($used["g:$i:1"])) {
                $this->fail('paths_error', 'matches');
            }
            $gap = false;
            for ($rank = 1; $rank <= $size; $rank++) {
                if (! isset($used["g:$i:$rank"])) {
                    $gap = true;
                } elseif ($gap) {
                    $this->fail('paths_error', 'matches');
                }
            }
        }
    }

    /**
     * @param  array<string,mixed>  $data
     * @param  list<array{id:int,name:string,roster_id:int}>  $entrants
     * @return array<string,mixed>
     */
    public function rulesFromRequest(array $data, array $entrants, stdClass $c): array
    {
        $r = ['format' => $data['format'], 'rounds' => (int) ($data['rounds'] ?? 1),
            'groups' => array_map('intval', $data['groups'] ?? []),
            'matches' => array_map(fn ($m) => ['name' => trim($m['name']), 'home' => $m['home'], 'away' => $m['away']], $data['matches'] ?? []), 'points' => isset($data['points']) ? array_map('intval', $data['points']) : [],
            'tiebreak' => $data['tiebreak'] ?? [], 'final_resolution' => $data['final_resolution'] ?? null,
            'knockout_tie' => $data['knockout_tie'] ?? null, 'third_place' => (bool) ($data['third_place'] ?? false),
            'duration' => (int) $data['duration'], 'players_per_side' => (int) $c->players_per_side,
            'substitutes_limit' => (int) $c->substitutes_limit,
            'registration_deadline' => $c->registration_deadline, 'min_roster' => (int) $c->min_roster, 'max_roster' => (int) $c->max_roster];
        if ($r['format'] !== 'group') {
            $r['groups'] = [];
            $r['matches'] = [];
        }
        if ($r['format'] !== 'knockout') {
            if (! isset($r['points']['win'],$r['points']['draw'],$r['points']['loss'])
                || $r['points']['win'] <= $r['points']['draw'] || $r['points']['draw'] < $r['points']['loss']
                || count($r['tiebreak']) !== 2 || count(array_unique($r['tiebreak'])) !== 2
                || ! $r['final_resolution']) {
                $this->fail('ranking_error', 'points');
            }
        } else {
            $r['points'] = [];
            $r['tiebreak'] = [];
            $r['final_resolution'] = null;
            $r['rounds'] = 1;
        }
        if ($r['format'] !== 'league' && ! $r['knockout_tie']) {
            $this->fail('ranking_error', 'knockout_tie');
        }
        if ($r['format'] === 'league') {
            $r['knockout_tie'] = null;
            $r['third_place'] = false;
        }
        if ($r['format'] === 'knockout' && count($entrants) < 4) {
            $r['third_place'] = false;
        }
        if ($r['format'] === 'group') {
            $r['third_place'] = false;
        }
        $this->validateStructure($r, count($entrants));
        if ($r['format'] === 'league') {
            $r['fixtures'] = array_map(fn ($f) => [...$f, 'kind' => 'league'], $this->roundRobin(array_column($entrants, 'id'), $r['rounds'], 0));
        }

        return $r;
    }

    /** @param array<string,mixed> $data */
    public function publish(int $id, User $actor, array $data): void
    {
        DB::transaction(function () use ($id, $actor, $data) {
            $c = $this->roster->row('competitions', $id, true);
            if (! $this->editable($c)) {
                $this->fail('locked');
            }
            // Lock version state; an identical browser replay cannot publish another revision.
            $expected = $data['expected_rule_id'] ?? null;
            if (($c->current_rule_version_id ? (int) $c->current_rule_version_id : null) !== ($expected === null ? null : (int) $expected)) {
                $this->fail('stale');
            }
            $reason = trim($data['reason'] ?? '');
            if ($c->current_rule_version_id && ($c->status !== 'drawn' || $reason === '')) {
                $this->fail('reason_required', 'reason');
            }
            if (! $c->current_rule_version_id && $reason !== '') {
                $this->fail('reason_required', 'reason');
            }
            $entrants = $this->entrants($id);
            if (array_map('intval', $data['entrant_ids']) !== array_column($entrants, 'id')) {
                $this->fail('entrants_changed', 'entrants');
            }
            $r = $this->rulesFromRequest($data, $entrants, $c);
            if ($c->current_rule_version_id) {
                $old = $this->roster->row('competition_rule_versions', (int) $c->current_rule_version_id);
                if (json_decode($old->rules, true)['format'] === 'league' || $r['format'] === 'league') {
                    $this->fail('locked');
                }
            }
            $number = (int) DB::table('competition_rule_versions')->where('competition_id', $id)->max('version_no') + 1;
            $ruleId = DB::table('competition_rule_versions')->insertGetId(['competition_id' => $id, 'version_no' => $number,
                'published_by' => $actor->id, 'rules' => json_encode($r, JSON_THROW_ON_ERROR), 'entrants' => json_encode($entrants, JSON_THROW_ON_ERROR),
                'revision_reason' => $reason ?: null, 'published_at' => now()]);
            DB::table('competitions')->where('id', $id)->update(['current_rule_version_id' => $ruleId,
                'status' => $r['format'] === 'league' ? 'drawn' : 'rules_published', 'updated_at' => now()]);
            if ($r['format'] === 'league') {
                app(MatchSchedule::class)->materialize($id);
            }
            $this->roster->record($actor, 'competition.rules_published', 'competition', (int) $id);
        }, 3);
    }

    /**
     * @param  list<int>  $values
     * @return list<int>
     */
    private function shuffle(array $values): array
    {
        for ($i = count($values) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$values[$i],$values[$j]] = [$values[$j], $values[$i]];
        }

        return array_values($values);
    }

    /**
     * @param  list<int>  $ids
     * @return list<array<string,mixed>>
     */
    private function roundRobin(array $ids, int $rounds, int $group): array
    {
        $fixtures = [];
        for ($r = 0; $r < $rounds; $r++) {
            for ($i = 0; $i < count($ids); $i++) {
                for ($j = $i + 1; $j < count($ids); $j++) {
                    $fixtures[] = ['kind' => 'group', 'group' => $group, 'round' => $r + 1, 'home' => ($r % 2 ? $ids[$j] : $ids[$i]), 'away' => ($r % 2 ? $ids[$i] : $ids[$j])];
                }
            }
        }

        return $fixtures;
    }

    /**
     * @param  array<string,mixed>  $rules
     * @param  list<array{id:int}>  $entrants
     * @return array<string,mixed>
     */
    public function allocate(array $rules, array $entrants): array
    {
        $ids = $this->shuffle(array_column($entrants, 'id'));
        $groups = [];
        $fixtures = [];
        $byes = [];
        $slots = [];
        if ($rules['format'] === 'group') {
            $offset = 0;
            foreach ($rules['groups'] as $i => $size) {
                $groups[$i] = array_slice($ids, $offset, $size);
                $offset += $size;
                $fixtures = array_merge($fixtures, $this->roundRobin($groups[$i], $rules['rounds'], $i));
            }
            foreach ($rules['matches'] as $i => $match) {
                $fixtures[] = ['kind' => 'placement', 'index' => $i, ...$match];
            }
        } else {
            $n = count($ids);
            $capacity = 2;
            while ($capacity < $n) {
                $capacity *= 2;
            }
            $byeCount = $capacity - $n;
            // Exactly one bye in each selected opening pair. Select pairs uniformly, then positions uniformly.
            $byePairs = array_slice($this->shuffle(range(0, intdiv($capacity, 2) - 1)), 0, $byeCount);
            $cursor = 0;
            $next = [];
            for ($p = 0; $p < $capacity / 2; $p++) {
                if (in_array($p, $byePairs, true)) {
                    $team = $ids[$cursor++];
                    $byes[] = $team;
                    $slots[] = ['home' => $team, 'away' => null];
                    if (random_int(0, 1)) {
                        $slots[count($slots) - 1] = ['home' => null, 'away' => $team];
                    }
                    $next[] = ['team' => $team];
                } else {
                    $home = $ids[$cursor++];
                    $away = $ids[$cursor++];
                    $idx = count($fixtures);
                    $slots[] = ['home' => $home, 'away' => $away];
                    $fixtures[] = ['kind' => 'knockout', 'round' => 1, 'index' => $idx, 'home' => ['team' => $home], 'away' => ['team' => $away]];
                    $next[] = ['winner' => $idx];
                }
            }
            $round = 2;
            while (count($next) > 1) {
                $following = [];
                $semi = [];
                for ($p = 0; $p < count($next); $p += 2) {
                    $idx = count($fixtures);
                    $fixtures[] = ['kind' => 'knockout', 'round' => $round, 'index' => $idx, 'home' => $next[$p], 'away' => $next[$p + 1]];
                    $following[] = ['winner' => $idx];
                    $semi[] = $idx;
                }
                if (count($following) === 2 && $rules['third_place']) {
                    $third = $semi;
                }
                $next = $following;
                $round++;
            }
            if ($rules['third_place'] && $n >= 4) {
                // For a four-slot bracket the opening matches are the semifinals.
                if (! isset($third)) {
                    $third = [0, 1];
                }
                $fixtures[] = ['kind' => 'third_place', 'round' => $round - 1, 'index' => count($fixtures), 'home' => ['loser' => $third[0]], 'away' => ['loser' => $third[1]]];
            }
        }

        return ['allocation' => ['groups' => $groups, 'slots' => $slots, 'byes' => $byes], 'fixtures' => $fixtures];
    }

    public function draw(int $id, User $actor, int $ruleId): void
    {
        DB::transaction(function () use ($id, $actor, $ruleId) {
            $c = $this->roster->row('competitions', $id, true);
            if (! $this->editable($c) || (int) $c->current_rule_version_id !== $ruleId) {
                $this->fail('stale');
            }
            if (DB::table('competition_draw_versions')->where('rule_version_id', $ruleId)->exists()) {
                return;
            }
            if ($c->status !== 'rules_published') {
                $this->fail('locked');
            }
            $rule = $this->roster->row('competition_rule_versions', $ruleId);
            $rules = json_decode($rule->rules, true);
            $entrants = json_decode($rule->entrants, true);
            if ($rules['format'] === 'league') {
                $this->fail('locked');
            }
            $result = $this->allocate($rules, $entrants);
            $number = (int) DB::table('competition_draw_versions')->where('competition_id', $id)->max('version_no') + 1;
            $drawId = DB::table('competition_draw_versions')->insertGetId(['competition_id' => $id, 'rule_version_id' => $ruleId,
                'version_no' => $number, 'drawn_by' => $actor->id, 'allocation' => json_encode($result['allocation'], JSON_THROW_ON_ERROR),
                'fixtures' => json_encode($result['fixtures'], JSON_THROW_ON_ERROR), 'drawn_at' => now()]);
            DB::table('competitions')->where('id', $id)->update(['current_draw_version_id' => $drawId, 'status' => 'drawn', 'updated_at' => now()]);
            app(MatchSchedule::class)->materialize($id);
            $this->roster->record($actor, 'competition.draw_committed', 'competition', $id);
        }, 3);
    }

    /** @return array<string,mixed> */
    public function versions(int $id): array
    {
        // Public projection excludes actor IDs, roster IDs and any private account information.
        $rules = DB::table('competition_rule_versions')->where('competition_id', $id)->orderByDesc('version_no')->get()
            ->map(fn ($v) => ['id' => (int) $v->id, 'number' => (int) $v->version_no, 'rules' => json_decode($v->rules, true),
                'entrants' => array_map(fn ($e) => ['id' => $e['id'], 'name' => $e['name']], json_decode($v->entrants, true)),
                'reason' => $v->revision_reason, 'published_at' => $v->published_at])->all();
        $draws = DB::table('competition_draw_versions')->where('competition_id', $id)->orderByDesc('version_no')->get()
            ->map(fn ($v) => ['id' => (int) $v->id, 'number' => (int) $v->version_no, 'rule_id' => (int) $v->rule_version_id,
                'allocation' => json_decode($v->allocation, true), 'fixtures' => json_decode($v->fixtures, true), 'drawn_at' => $v->drawn_at])->all();

        return ['versions' => $rules, 'draws' => $draws];
    }
}
