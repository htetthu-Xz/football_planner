<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class MatchSchedule
{
    public function __construct(private FootballRoster $roster) {}

    public function fail(string $key, string $field = 'general'): never
    {
        throw ValidationException::withMessages([$field => __('stage4.'.$key)]);
    }

    /** @return array<string,mixed>|null */
    public function source(stdClass $c): ?array
    {
        $draw = $c->current_draw_version_id ? $this->roster->row('competition_draw_versions', (int) $c->current_draw_version_id) : null;
        $ruleId = $draw->rule_version_id ?? $c->current_rule_version_id;
        if (! $ruleId) {
            return null;
        }
        $rule = $this->roster->row('competition_rule_versions', (int) $ruleId);
        $rules = json_decode($rule->rules, true, 512, JSON_THROW_ON_ERROR);
        $fixtures = $draw ? json_decode($draw->fixtures, true, 512, JSON_THROW_ON_ERROR) : ($rules['fixtures'] ?? null);
        if ($fixtures === null) {
            return null;
        }

        return ['rule_id' => (int) $ruleId, 'draw_id' => $draw?->id, 'rules' => $rules, 'entrants' => json_decode($rule->entrants, true, 512, JSON_THROW_ON_ERROR), 'fixtures' => $fixtures];
    }

    public function materialize(int $competition): void
    {
        DB::transaction(function () use ($competition) {
            $c = $this->roster->row('competitions', $competition, true);
            $src = $this->source($c);
            if (! $src) {
                return;
            }
            $old = DB::table('fixtures')->where('competition_id', $competition)->where('rule_version_id', '!=', $src['rule_id'])->whereNull('superseded_at');
            if ((clone $old)->where(fn ($q) => $q->whereNotNull('started_at')->orWhere('status', '!=', 'scheduled'))->exists()) {
                $this->fail('locked');
            }
            $oldIds = (clone $old)->pluck('id');
            $old->update(['superseded_at' => now(), 'updated_at' => now()]);
            $oldNotices = DB::table('notifications')->where('source_type', 'fixture')->whereIn('source_id', $oldIds)->whereNull('superseded_at');
            $affected = (clone $oldNotices)->distinct()->pluck('recipient_id')->map(fn ($id) => (int) $id)->values()->all();
            $oldNotices->update(['superseded_at' => now()]);
            app(NoticeCenter::class)->signalMany(array_values($affected));
            foreach ($src['fixtures'] as $i => $f) {
                DB::table('fixtures')->insertOrIgnore(['competition_id' => $competition, 'rule_version_id' => $src['rule_id'], 'draw_version_id' => $src['draw_id'], 'source_index' => $i, 'source' => json_encode($f, JSON_THROW_ON_ERROR), 'home_squad_id' => $this->team($f['home']), 'away_squad_id' => $this->team($f['away']), 'duration_minutes' => $src['rules']['duration'], 'created_at' => now(), 'updated_at' => now()]);
            }
        }, 3);
    }

    private function team(mixed $side): ?int
    {
        return is_int($side) ? $side : (is_array($side) && isset($side['team']) ? (int) $side['team'] : null);
    }

    private function groupLabel(int $i): string
    {
        return __('stage4.group').' '.($i < 26 ? chr(65 + $i) : (string) ($i + 1));
    }

    private function placementLabel(string $name): string
    {
        if ($name === 'Final') {
            return __('stage3.final');
        }
        if (in_array($name, ['Third place', 'Third-place match'], true)) {
            return __('stage4.third_place');
        }
        if (preg_match('/^Semifinal (\d+)$/', $name, $m)) {
            return __('stage3.semi').' '.$m[1];
        }

        return $name;
    }

    /** @return array<string,mixed> */
    public function fixtureView(stdClass $f): array
    {
        return $this->fixtureViews([$f])[$f->id];
    }

    /**
     * Read-only fixture projection using a fresh batch of parents.
     * @param iterable<int,stdClass> $fixtures
     * @return array<int,array<string,mixed>>
     */
    public function fixtureViews(iterable $fixtures): array
    {
        $rows = collect($fixtures);
        if ($rows->isEmpty()) {
            return [];
        }
        $rules = DB::table('competition_rule_versions')->whereIn('id', $rows->pluck('rule_version_id')->unique())->get()->keyBy('id');
        $competitions = DB::table('competitions')->whereIn('id', $rows->pluck('competition_id')->unique())->get()->keyBy('id');
        $seasons = DB::table('seasons')->whereIn('id', $competitions->pluck('season_id')->unique())->get()->keyBy('id');

        return $rows->mapWithKeys(function ($f) use ($rules, $competitions, $seasons) {
            $c = $competitions->get($f->competition_id);
            $rule = $rules->get($f->rule_version_id);
            $season = $c ? $seasons->get($c->season_id) : null;
            abort_unless($c && $rule && $season, 404);

            return [$f->id => $this->projectFixture($f, $rule, $c, $season)];
        })->all();
    }

    public function phaseLabel(stdClass $f): string
    {
        $s = json_decode($f->source, true);
        return match ($s['kind']) {
            'group' => $this->groupLabel((int) $s['group']),
            'league' => __('stage4.league'),
            'placement' => $this->placementLabel($s['name']),
            'third_place' => __('stage4.third_place'),
            default => __('stage4.round').' '.$s['round'],
        };
    }

    /** @return array<string,mixed> */
    private function projectFixture(stdClass $f, stdClass $rule, stdClass $competition, stdClass $season): array
    {
        $entrants = array_column(json_decode($rule->entrants, true), 'name', 'id');
        $s = json_decode($f->source, true);
        $phase = $this->phaseLabel($f);
        $mutable = $this->mutableForView($f, $competition, $season);
        $side = function (mixed $v, ?int $id) use ($entrants, $rule): string {
            if ($id) {
                return $entrants[$id] ?? __('stage4.pending');
            }
            if (is_string($v)) {
                $p = explode(':', $v);
                if ($p[0] === 'g') {
                    return $this->groupLabel((int) $p[1]).' · '.__('stage4.rank').' '.$p[2];
                }
                $rules = json_decode($rule->rules, true);

                return __('stage4.'.($p[0] === 'w' ? 'winner' : 'loser')).' · '.$this->placementLabel($rules['matches'][(int) $p[1]]['name'] ?? __('stage4.match').' '.((int) $p[1] + 1));
            }

            return __('stage4.'.(isset($v['winner']) ? 'winner' : 'loser')).' · '.__('stage4.match').' '.((int) ($v['winner'] ?? $v['loser'] ?? 0) + 1);
        };
        $kickoff = $f->kickoff_at ? Carbon::parse($f->kickoff_at, 'UTC')->timezone('Asia/Yangon') : null;

        return ['id' => (int) $f->id, 'competition_id' => (int) $f->competition_id, 'competition_name' => $competition->name, 'phase' => $phase, 'phase_key' => match ($s['kind']) {
            'group' => 'group:'.$s['group'],'placement' => 'placement:'.$s['index'],'knockout' => 'knockout:'.$s['round'],default => $s['kind']
        }, 'number' => (int) $f->source_index + 1, 'home' => $side($s['home'], $f->home_squad_id === null ? null : (int) $f->home_squad_id), 'away' => $side($s['away'], $f->away_squad_id === null ? null : (int) $f->away_squad_id),
            'home_id' => $f->home_squad_id, 'away_id' => $f->away_squad_id, 'pending' => ! $f->home_squad_id || ! $f->away_squad_id, 'duration' => (int) $f->duration_minutes, 'kickoff' => $kickoff?->format('Y-m-d\TH:i'), 'venue' => $f->venue, 'published' => (bool) $f->published_at, 'revision' => (int) $f->revision, 'status' => $f->status, 'superseded' => (bool) $f->superseded_at,
            'ready' => ! $f->published_at && $kickoff !== null && $kickoff->isFuture() && $mutable, 'editable' => $mutable];
    }

    /** Read-only projection; mutation services must continue to use mutable() with fresh rows. */
    public function mutableForView(stdClass $f, stdClass $competition, stdClass $season): bool
    {
        return ! $f->superseded_at && ! $f->started_at && $f->status === 'scheduled'
            && in_array($competition->status, ['drawn', 'rules_published', 'live'], true)
            && ! $competition->archived_at && $season->status !== 'archived'
            && (! $f->published_at || ! $f->kickoff_at || Carbon::parse($f->kickoff_at, 'UTC')->isFuture());
    }

    public function mutable(stdClass $f): bool
    {
        $c = $this->roster->row('competitions', (int) $f->competition_id);

        return $this->mutableForView($f, $c, $this->roster->row('seasons', (int) $c->season_id));
    }

    /** @return list<int> */
    /**
     * @param  array<int,stdClass>  $rows
     * @return list<int>
     */
    private function dependencies(stdClass $f, array $rows): array
    {
        $s = json_decode($f->source, true);
        $out = [];
        foreach ([$s['home'], $s['away']] as $ref) {
            foreach ($rows as $r) {
                $x = json_decode($r->source, true);
                if (is_string($ref)) {
                    $p = explode(':', $ref);
                    if (($p[0] === 'g' && $x['kind'] === 'group' && $x['group'] == (int) $p[1]) || (in_array($p[0], ['w', 'l'], true) && $x['kind'] === 'placement' && $x['index'] == (int) $p[1])) {
                        $out[] = (int) $r->id;
                    }
                } elseif (is_array($ref) && isset($ref['winner']) && $r->source_index == $ref['winner'] || is_array($ref) && isset($ref['loser']) && $r->source_index == $ref['loser']) {
                    $out[] = (int) $r->id;
                }
            }
        }

        return array_values(array_unique($out));
    }

    private function validateOrder(int $competition): void
    {
        $rows = DB::table('fixtures')->where('competition_id', $competition)->whereNull('superseded_at')->get()->all();
        foreach ($rows as $f) {
            if (! $f->kickoff_at) {
                continue;
            }
            foreach ($this->dependencies($f, $rows) as $id) {
                $before = collect($rows)->firstWhere('id', $id);
                if ($before && $before->kickoff_at && Carbon::parse($before->kickoff_at, 'UTC')->addMinutes($before->duration_minutes)->greaterThan(Carbon::parse($f->kickoff_at, 'UTC'))) {
                    $this->fail('order', 'kickoff');
                }
            }
        }
    }

    /** @return array{min:string,max:string,available:bool} */
    public function scheduleBounds(stdClass $f): array
    {
        $c = $this->roster->row('competitions', (int) $f->competition_id);
        $s = $this->roster->row('seasons', (int) $c->season_id);
        $now = now('Asia/Yangon')->startOfMinute()->addMinute();
        $start = Carbon::parse($s->starts_on, 'Asia/Yangon')->startOfDay();
        $min = $now->greaterThan($start) ? $now : $start;
        $max = Carbon::parse($s->ends_on, 'Asia/Yangon')->endOfDay()->startOfMinute()->subMinutes($f->duration_minutes);
        return ['min' => $min->format('Y-m-d\TH:i'), 'max' => $max->format('Y-m-d\TH:i'), 'available' => $min->lte($max)];
    }

    public function schedule(int $id, User $actor, string $kickoff, string $venue, int $revision, ?string $reason): void
    {
        DB::transaction(function () use ($id, $actor, $kickoff, $venue, $revision, $reason) {
            $initial = $this->roster->row('fixtures', $id);
            $c = $this->roster->row('competitions', (int) $initial->competition_id, true);
            $f = $this->roster->row('fixtures', $id, true);
            if (! $this->mutable($f) || (int) $f->revision !== $revision) {
                $this->fail('stale');
            }
            $date = Carbon::createFromFormat('!Y-m-d\TH:i', $kickoff, 'Asia/Yangon');
            $season = $this->roster->row('seasons', (int) $c->season_id);
            if (! $date || ! $date->isFuture() || $date->toDateString() < $season->starts_on || $date->copy()->addMinutes($f->duration_minutes)->toDateString() > $season->ends_on) {
                $this->fail('date_invalid', 'kickoff');
            }
            $venue = trim($venue);
            if ($venue === '') {
                $this->fail('venue_required', 'venue');
            }
            $utc = $date->utc()->format('Y-m-d H:i:s');
            if ($f->kickoff_at === $utc && $f->venue === $venue) {
                return;
            }
            if ($f->published_at && trim($reason ?? '') === '') {
                $this->fail('reason_required', 'reason');
            }
            DB::table('fixtures')->where('id', $id)->update(['kickoff_at' => $utc, 'venue' => $venue, 'lineups_published_at' => null, 'revision' => $revision + 1, 'updated_at' => now()]);
            $this->validateOrder((int) $c->id);
            if ($f->published_at) {
                $this->publishVersion($this->roster->row('fixtures', $id), $actor, trim($reason));
            }
        }, 3);
    }

    /** @param list<array{id:int,revision:int}> $expected */
    public function publish(int $competition, User $actor, array $expected): int
    {
        return DB::transaction(function () use ($competition, $actor, $expected) {
            $this->roster->row('competitions', $competition, true);
            $this->validateOrder($competition);
            $rows = DB::table('fixtures')->where('competition_id', $competition)->whereNull('superseded_at')->whereIn('id', array_column($expected, 'id'))->lockForUpdate()->get()->keyBy('id');
            if ($rows->count() !== count($expected)) {
                $this->fail('stale');
            }
            $count = 0;
            foreach ($expected as $item) {
                $f = $rows->get($item['id']);
                if ($f === null) {
                    $this->fail('stale');
                }
                if ($f->published_at && (int) $f->revision === (int) $item['revision'] + 1) {
                    continue;
                }
                if ($f->published_at || (int) $f->revision !== (int) $item['revision'] || ! $f->kickoff_at || ! $f->venue) {
                    $this->fail('stale');
                }
                if (! $this->mutable($f) || ! Carbon::parse($f->kickoff_at, 'UTC')->isFuture()) {
                    $this->fail('date_invalid', 'general');
                }
                DB::table('fixtures')->where('id', $f->id)->update(['published_at' => now(), 'updated_at' => now(), 'revision' => $f->revision + 1]);
                $this->publishVersion($this->roster->row('fixtures', (int) $f->id), $actor, null);
                $count++;
            }

            return $count;
        }, 3);
    }

    /** @return list<int> */
    public function recipients(int $squad): array
    {
        $sq = $this->roster->row('squads', $squad);
        $rule = $this->source($this->roster->row('competitions', (int) $sq->competition_id));
        $entry = $this->entry($rule['entrants'] ?? [], $squad);
        $members = DB::table('roster_members as m')->join('player_profiles as p', 'p.id', '=', 'm.player_id')->where('m.roster_version_id', $entry['roster_id'] ?? 0)->pluck('p.user_id');
        $leaders = DB::table('team_assignments')->where('season_team_id', $sq->season_team_id)->where('active_slot', 1)->whereNull('revoked_at')->pluck('user_id');
        $season = $this->roster->row('season_teams', (int) $sq->season_team_id)->season_id;

        return array_values(DB::table('users')->whereIn('id', $members->merge($leaders)->filter()->unique())->where('season_id', $season)->whereIn('role', ['player', 'coach'])->where('is_active', true)->whereNull('archived_at')->pluck('id')->map(fn ($id) => (int) $id)->values()->all());
    }

    /** @param list<int> $recipients */
    private function inform(array $recipients, stdClass $f, string $kind, int $revision, string $target, ?int $squad = null): void
    {
        $records = [];
        $event = $squad === null ? "fixture:$kind:$f->id:$revision:$target" : "fixture:$kind:$f->id:$squad:$revision";
        $payload = ['fixture_id' => $f->id];
        if ($squad !== null) {
            $payload['squad_id'] = $squad;
        }
        foreach (array_unique($recipients) as $id) {
            $records[] = ['recipient_id' => $id, 'event_key' => $event, 'source_type' => 'fixture', 'source_id' => $f->id, 'source_revision' => $revision, 'title_key' => 'stage4.'.$kind, 'safe_payload_json' => json_encode($payload), 'target_ref' => $target, 'created_at' => now()];
        }
        app(NoticeCenter::class)->recordMany($records);
    }

    private function publishVersion(stdClass $f, User $actor, ?string $reason): void
    {
        DB::table('fixture_schedule_versions')->insert(['fixture_id' => $f->id, 'revision' => $f->revision, 'kickoff_at' => $f->kickoff_at, 'venue' => $f->venue, 'actor_id' => $actor->id, 'reason' => $reason, 'published_at' => now()]);
        $recipients = [];
        foreach ([$f->home_squad_id, $f->away_squad_id] as $sq) {
            if ($sq) {
                $recipients = array_merge($recipients, $this->recipients((int) $sq));
            }
        }
        $this->inform($recipients, $f, $reason ? 'schedule_changed' : 'schedule_published', (int) $f->revision, "/my/matches/$f->id");
    }

    /** @return list<int> */
    public function ownSquads(User $u): array
    {
        $ids = DB::table('squads as sq')->join('season_teams as st', 'st.id', '=', 'sq.season_team_id')->where('st.season_id', $u->season_id)->where('sq.context', 'internal')->where(function ($q) use ($u) {
            $q->whereExists(fn ($a) => $a->selectRaw('1')->from('team_assignments as a')->whereColumn('a.season_team_id', 'sq.season_team_id')->where('a.user_id', $u->id)->where('a.active_slot', 1)->where('a.kind', $u->role === 'coach' ? 'coach' : 'captain'));
            if ($u->role === 'player') {
                $q->orWhereExists(fn ($m) => $m->selectRaw('1')->from('roster_members as rm')->join('player_profiles as p', 'p.id', '=', 'rm.player_id')->whereColumn('rm.roster_version_id', 'sq.current_roster_version_id')->where('p.user_id', $u->id));
            }
        })->pluck('sq.id');

        return array_values($ids->map(fn ($id) => (int) $id)->values()->all());
    }

    /**
     * @param  list<array<string,mixed>>  $entrants
     * @return array<string,mixed>|null
     */
    private function entry(array $entrants, int $squad): ?array
    {
        foreach ($entrants as $entry) {
            if ((int) $entry['id'] === $squad) {
                return $entry;
            }
        }

        return null;
    }

    public function manages(User $u, int $squad): bool
    {
        $sq = $this->roster->row('squads', $squad);
        $st = $this->roster->row('season_teams', (int) $sq->season_team_id);

        return in_array($u->role, ['coach', 'player'], true) && $u->is_active && $u->archived_at === null && $u->season_id === (int) $st->season_id && $st->status === 'active' && DB::table('team_assignments')->where('season_team_id', $st->id)->where('user_id', $u->id)->where('kind', $u->role === 'coach' ? 'coach' : 'captain')->where('active_slot', 1)->exists();
    }

    /** @return array<string,mixed> */
    public function lineupView(stdClass $f, int $squad, User $u): array
    {
        abort_unless(in_array($squad, [(int) $f->home_squad_id, (int) $f->away_squad_id], true) && $squad > 0, 404);
        abort_unless($u->role === 'committee' || in_array($squad, $this->ownSquads($u), true), 403);
        $rule = $this->roster->row('competition_rule_versions', (int) $f->rule_version_id);
        $rules = json_decode($rule->rules, true);
        $entry = $this->entry(json_decode($rule->entrants, true), $squad);
        abort_unless($entry !== null, 404);
        $members = DB::table('roster_members as m')->join('player_profiles as p', 'p.id', '=', 'm.player_id')->leftJoin('users as u', 'u.id', '=', 'p.user_id')->where('m.roster_version_id', $entry['roster_id'])->orderBy('m.jersey_number')->get(['m.id', 'm.display_name_snapshot as name', 'm.jersey_number as jersey', 'm.position', 'p.user_id', 'p.season_id as profile_season', 'u.season_id as user_season', 'u.role', 'u.is_active', 'u.archived_at']);
        $line = DB::table('match_lineups')->where('fixture_id', $f->id)->where('squad_id', $squad)->first();
        $manage = $this->manages($u, $squad);
        $visible = $manage || $line?->status === 'submitted';
        $selection = $visible && $line ? json_decode($line->selection, true) : [];
        $selected = array_column($selection, 'selection', 'member_id');
        $canEdit = $manage && $f->published_at && ! $f->superseded_at && $f->home_squad_id && $f->away_squad_id && $this->mutable($f);

        return ['squad' => $squad, 'name' => $entry['name'], 'roster_id' => $entry['roster_id'], 'starter_limit' => $rules['players_per_side'], 'sub_limit' => $rules['substitutes_limit'], 'editable' => (bool) $canEdit, 'status' => $visible ? ($line->status ?? 'not_submitted') : 'not_submitted', 'revision' => $line->revision ?? 0,
            'members' => $members->filter(fn ($m) => $manage || ($visible && isset($selected[$m->id])))->map(fn ($m) => ['id' => $m->id, 'name' => $m->name, 'jersey' => $m->jersey, 'position' => $m->position, 'available' => $m->user_id === null || ($m->role === 'player' && (int) $m->user_season === (int) $m->profile_season && $m->is_active && ! $m->archived_at), 'selection' => $selected[$m->id] ?? 'none', 'self' => $m->user_id === $u->id])->values()->all()];
    }

    /** @param array<string,mixed> $data */
    public function saveLineup(int $id, int $squad, User $u, array $data): void
    {
        DB::transaction(function () use ($id, $squad, $u, $data) {
            $initial = $this->roster->row('fixtures', $id);
            $this->roster->row('competitions', (int) $initial->competition_id, true);
            $f = $this->roster->row('fixtures', $id, true);
            abort_unless($this->manages($u, $squad), 403);
            $view = $this->lineupView($f, $squad, $u);
            if (! $view['editable'] || $view['revision'] !== (int) $data['revision']) {
                $this->fail('stale');
            }
            $line = DB::table('match_lineups')->where('fixture_id', $id)->where('squad_id', $squad)->lockForUpdate()->first();
            $members = array_column($view['members'], null, 'id');
            $selection = [];
            $seen = [];
            $starters = 0;
            $subs = 0;
            foreach ($data['selection'] as $entry) {
                $mid = (int) $entry['member_id'];
                if (! isset($members[$mid]) || ! $members[$mid]['available'] || isset($seen[$mid])) {
                    $this->fail('invalid_member', 'selection');
                }
                $seen[$mid] = true;
                $selection[] = ['member_id' => $mid, 'name' => $members[$mid]['name'], 'jersey' => $members[$mid]['jersey'], 'position' => $members[$mid]['position'], 'selection' => $entry['selection']];
                if ($entry['selection'] === 'starting') {
                    $starters++;
                } else {
                    $subs++;
                }
            }
            $submit = (bool) $data['submit_lineup'];
            if ($starters > $view['starter_limit'] || $subs > $view['sub_limit'] || ($submit && $starters !== $view['starter_limit'])) {
                $this->fail('invalid_count', 'selection');
            }
            // An already submitted lineup remains official until a valid replacement is submitted.
            if ($line?->status === 'submitted' && ! $submit) {
                $this->fail('submit_replacement');
            }
            if ($line?->status === 'submitted' && $submit && array_column(json_decode($line->selection, true), 'selection', 'member_id') == array_column($selection, 'selection', 'member_id')) {
                return;
            }
            $revision = (int) $view['revision'] + 1;
            $values = ['roster_version_id' => $view['roster_id'], 'revision' => $revision, 'status' => $submit ? 'submitted' : 'draft', 'selection' => json_encode($selection, JSON_THROW_ON_ERROR), 'updated_by' => $u->id, 'submitted_at' => $submit ? now() : null, 'updated_at' => now()];
            if ($line) {
                DB::table('match_lineups')->where('id', $line->id)->update($values);
                $lineId = $line->id;
            } else {
                $lineId = DB::table('match_lineups')->insertGetId(['fixture_id' => $id, 'squad_id' => $squad, 'created_at' => now(), ...$values]);
            }
            if ($submit) {
                DB::table('match_lineup_versions')->insert(['match_lineup_id' => $lineId, 'revision' => $revision, 'selection' => $values['selection'], 'submitted_by' => $u->id, 'submitted_at' => now()]);
                $kind = $line?->status === 'submitted' ? 'lineup_updated' : 'lineup_submitted';
                $committee = DB::table('users')->where('role', 'committee')->where('is_active', true)->whereNull('archived_at')->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
                $this->inform($this->recipients($squad), $f, $kind, $revision, "/my/matches/$id", $squad);
                $this->inform(array_values($committee), $f, $kind, $revision, "/committee/competitions/$f->competition_id/fixtures/$id", $squad);
                $this->roster->record($u, 'lineup.submitted', 'match_lineup', (int) $lineId, $squad);
            }
        }, 3);
    }
}
