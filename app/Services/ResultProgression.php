<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use stdClass;

class ResultProgression
{
    public function __construct(private FootballRoster $roster, private MatchSchedule $schedule) {}

    /** @return array<int,stdClass> */
    public function fixtures(int $competition): array
    {
        return DB::table('fixtures')->where('competition_id', $competition)->whereNull('superseded_at')->orderBy('source_index')->get()->keyBy('source_index')->all();
    }

    /** @return array<string,mixed>|null */
    public function report(stdClass $f): ?array
    {
        if (! $f->official_revision) {
            return null;
        }
        $json = DB::table('match_result_versions')->where('fixture_id', $f->id)->where('revision', $f->official_revision)->value('report');

        return $json ? json_decode($json, true, 512, JSON_THROW_ON_ERROR) : null;
    }

    /**
     * @param  array<string,mixed>|null  $replacement
     * @return array{tables:list<array<string,mixed>>,matches:list<array<string,mixed>>,impacts:list<array<string,mixed>>,complete:bool,champion:string|null,placements:array<int,int>,final_match_id:int|null,resolution_ids:list<int>}
     */
    public function calculate(int $id, ?int $replaceId = null, ?array $replacement = null): array
    {
        $c = $this->roster->row('competitions', $id);
        $source = $this->schedule->source($c);
        $rows = $this->fixtures($id);
        if (! $source) {
            return ['tables' => [], 'matches' => [], 'impacts' => [], 'complete' => false, 'champion' => null, 'placements' => [], 'final_match_id' => null, 'resolution_ids' => []];
        }
        $rules = $source['rules'];
        $names = array_column($source['entrants'], 'name', 'id');
        $reports = [];
        foreach ($rows as $index => $f) {
            $reports[$index] = $replaceId === (int) $f->id ? $replacement : $this->report($f);
        }
        $groups = [];
        if ($rules['format'] === 'league') {
            $groups['league'] = array_keys($names);
        }
        if ($rules['format'] === 'group') {
            $draw = $this->roster->row('competition_draw_versions', (int) $source['draw_id']);
            foreach (json_decode($draw->allocation, true)['groups'] as $i => $members) {
                $groups['group:'.$i] = $members;
            }
        }
        $tables = [];
        $ranked = [];
        $resolutionIds = [];
        $unresolved = false;
        foreach ($groups as $key => $members) {
            $table = [];
            foreach ($members as $sq) {
                $table[(int) $sq] = ['id' => (int) $sq, 'name' => $names[$sq], 'p' => 0, 'w' => 0, 'd' => 0, 'l' => 0, 'gf' => 0, 'ga' => 0, 'gd' => 0, 'pts' => 0];
            }
            $done = true;
            foreach ($rows as $index => $f) {
                $s = json_decode($f->source, true);
                if ($key !== ($s['kind'] === 'league' ? 'league' : ($s['kind'] === 'group' ? 'group:'.$s['group'] : 'other'))) {
                    continue;
                }
                $r = $reports[$index];
                if (! $r) {
                    $done = false;

                    continue;
                }
                $h = (int) $f->home_squad_id;
                $a = (int) $f->away_squad_id;
                foreach ([[$h, $r['home'], $r['away']], [$a, $r['away'], $r['home']]] as [$team,$gf,$ga]) {
                    $t = &$table[$team];
                    $t['p']++;
                    $t['gf'] += $gf;
                    $t['ga'] += $ga;
                    $t['gd'] += $gf - $ga;
                    $outcome = $gf > $ga ? 'win' : ($gf === $ga ? 'draw' : 'loss');
                    $t[$outcome[0]]++;
                    $t['pts'] += $rules['points'][$outcome];
                    unset($t);
                }
            }
            $criteria = ['pts', ...array_map(fn ($v) => $v === 'gs' ? 'gf' : $v, $rules['tiebreak'])];
            $signature = fn ($x) => implode(':', array_map(fn ($k) => $x[$k], $criteria));
            $sorted = array_values($table);
            usort($sorted, function ($a, $b) use ($criteria) {
                foreach ($criteria as $k) {
                    if ($a[$k] !== $b[$k]) {
                        return $b[$k] <=> $a[$k];
                    }
                }

                return 0;
            });
            $blocks = [];
            foreach ($sorted as $t) {
                $blocks[$signature($t)][] = $t;
            }
            $ties = [];
            $ordered = [];
            $rank = 1;
            foreach ($blocks as $block) {
                $ids = array_column($block, 'id');
                sort($ids);
                $fingerprint = hash('sha256', json_encode([$ids, array_map(fn ($x) => [$x['id'], $x['p'], $x['w'], $x['d'], $x['l'], $x['gf'], $x['ga'], $x['pts']], array_values(array_intersect_key($table, array_flip($ids))))], JSON_THROW_ON_ERROR));
                $resolution = $done && count($block) > 1 ? DB::table('competition_tie_resolutions')->where('rule_version_id', $source['rule_id'])->where('group_key', $key)->where('fingerprint', $fingerprint)->first() : null;
                if ($done && count($block) > 1 && ! $resolution) {
                    $ties[] = ['fingerprint' => $fingerprint, 'teams' => $block, 'rank' => $rank, 'method' => $rules['final_resolution']];
                    $unresolved = true;
                }
                if ($resolution) {
                    $resolutionIds[] = (int) $resolution->id;
                    $order = json_decode($resolution->ranking, true);
                    usort($block, fn ($a, $b) => array_search($a['id'], $order) <=> array_search($b['id'], $order));
                }
                foreach ($block as $i => $entry) {
                    $place = count($block) === 1 || $resolution ? $rank + $i : null;
                    $ordered[] = [...$entry, 'rank' => $place];
                    if ($done && $place !== null) {
                        $ranked[$key][$place] = $entry['id'];
                    }
                }
                $rank += count($block);
            }
            $tables[] = ['key' => $key, 'complete' => $done, 'rows' => $ordered, 'ties' => $ties];
        }
        $resolved = [];
        $impacts = [];
        $matches = [];
        $terminal = [];
        $winnerUsed = [];
        foreach ($rows as $index => $f) {
            $s = json_decode($f->source, true);
            if ($s['kind'] === 'placement') {
                foreach ([$s['home'], $s['away']] as $ref) {
                    if (str_starts_with($ref, 'w:')) {
                        $winnerUsed[(int) substr($ref, 2)] = true;
                    }
                }
            }
        }
        $champion = null;
        $runnerUp = null;
        $finalMatchId = null;
        $third = null;
        $fourth = null;
        $thirdCandidates = [];
        $usedPlacement = [];
        foreach ($rows as $f) {
            $spec = json_decode($f->source, true);
            if ($spec['kind'] === 'placement') {
                foreach ([$spec['home'], $spec['away']] as $ref) {
                    if (str_starts_with($ref, 'w:') || str_starts_with($ref, 'l:')) {
                        $usedPlacement[(int) substr($ref, 2)] = true;
                    }
                }
            }
        }
        $all = count($rows) > 0;
        foreach ($rows as $index => $f) {
            $s = json_decode($f->source, true);
            $side = function ($ref) use ($ranked, &$resolved, $rows): ?int {
                if (is_int($ref)) {
                    return $ref;
                }
                if (is_array($ref)) {
                    if (isset($ref['team'])) {
                        return (int) $ref['team'];
                    }

                    return $resolved[$ref['winner'] ?? $ref['loser']][isset($ref['winner']) ? 'winner' : 'loser'] ?? null;
                }
                $p = explode(':', $ref);
                if ($p[0] === 'g') {
                    return $ranked['group:'.$p[1]][(int) $p[2]] ?? null;
                }
                foreach ($rows as $j => $before) {
                    $bs = json_decode($before->source, true);
                    if ($bs['kind'] === 'placement' && $bs['index'] == (int) $p[1]) {
                        return $resolved[$j][$p[0] === 'w' ? 'winner' : 'loser'] ?? null;
                    }
                }

                return null;
            };
            $h = $side($s['home']);
            $a = $side($s['away']);
            if ($h !== (isset($f->home_squad_id) ? (int) $f->home_squad_id : null) || $a !== (isset($f->away_squad_id) ? (int) $f->away_squad_id : null)) {
                $impacts[] = ['id' => (int) $f->id, 'number' => $index + 1, 'home_id' => $h, 'away_id' => $a, 'home' => $names[$h] ?? null, 'away' => $names[$a] ?? null, 'before_home' => $names[$f->home_squad_id] ?? null, 'before_away' => $names[$f->away_squad_id] ?? null, 'blocked' => (bool) $f->started_at || $f->status !== 'scheduled'];
            }
            $r = $reports[$index];
            $winner = null;
            $loser = null;
            if ($r && $h && $a) {
                $win = $r['home'] <=> $r['away'];
                if (! $win && $r['penalty_home'] !== null) {
                    $win = $r['penalty_home'] <=> $r['penalty_away'];
                }
                if ($win) {
                    $winner = $win > 0 ? $h : $a;
                    $loser = $win > 0 ? $a : $h;
                }
                $resolved[$index] = ['winner' => $winner, 'loser' => $loser];
            } else {
                $all = false;
            }
            if ($rules['format'] === 'knockout' && $s['kind'] === 'knockout') {
                $champion = $winner;
                $runnerUp = $loser;
                $finalMatchId = (int) $f->id;
            }
            if ($rules['format'] === 'knockout' && $s['kind'] === 'third_place') {
                $third = $winner;
                $fourth = $loser;
            }
            if ($s['kind'] === 'placement') {
                // Only the branch containing group winners can determine the championship.
                $terminal[$s['index']] = str_starts_with($s['home'], 'g:') && str_ends_with($s['home'], ':1') || str_starts_with($s['away'], 'g:') && str_ends_with($s['away'], ':1');
                foreach ([$s['home'], $s['away']] as $ref) {
                    if (str_starts_with($ref, 'w:') && ($terminal[(int) substr($ref, 2)] ?? false)) {
                        $terminal[$s['index']] = true;
                    }
                }
                if (! $terminal[$s['index']] && ! isset($usedPlacement[$s['index']])
                    && (preg_match('/^(?:third|3rd)[ -]place(?: match)?$/i', trim((string) $s['name'])) || trim((string) $s['name']) === trans('stage9.third_prize', [], 'my'))) {
                    $thirdCandidates[] = [$winner, $loser];
                }
                if ($terminal[$s['index']] && ! isset($winnerUsed[$s['index']])) {
                    $champion = $winner;
                    $runnerUp = $loser;
                    $finalMatchId = (int) $f->id;
                }
            }
            $matches[] = ['id' => (int) $f->id, 'number' => $index + 1, 'home' => $names[$h] ?? null, 'away' => $names[$a] ?? null, 'winner' => $names[$winner] ?? null, 'score' => $r ? [$r['home'], $r['away']] : null, 'kind' => $s['kind'], 'phase' => $this->schedule->phaseLabel($f)];
        }
        if ($rules['format'] === 'league') {
            $champion = $ranked['league'][1] ?? null;
        }

        $complete = $all && ! $unresolved && $champion !== null;
        $placements = [];
        if ($complete) {
            if ($rules['format'] === 'league') {
                foreach ($ranked['league'] ?? [] as $rank => $team) {
                    $placements[(int) $rank] = (int) $team;
                }
            } else {
                if ($rules['format'] === 'group' && count($thirdCandidates) === 1) {
                    [$third, $fourth] = $thirdCandidates[0];
                }
                foreach ([1 => $champion, 2 => $runnerUp, 3 => $third, 4 => $fourth] as $rank => $team) {
                    if ($team !== null && ! in_array((int) $team, $placements, true)) {
                        $placements[$rank] = (int) $team;
                    }
                }
            }
        }

        return ['tables' => $tables, 'matches' => $matches, 'impacts' => $impacts, 'complete' => $complete, 'champion' => $names[$champion] ?? null, 'placements' => $placements, 'final_match_id' => $complete ? $finalMatchId : null, 'resolution_ids' => $resolutionIds];
    }
}
