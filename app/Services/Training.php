<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class Training
{
    public function __construct(private FootballRoster $roster) {}

    public function fail(string $key, string $field = 'general'): never
    {
        throw ValidationException::withMessages([$field => __('stage7.'.$key)]);
    }

    public function active(stdClass $t): bool
    {
        return $t->status === 'active' && $this->roster->row('seasons', (int) $t->season_id)->status !== 'archived';
    }

    public function assignment(User $u, int $team, string $kind): ?stdClass
    {
        return DB::table('team_assignments')->where('season_team_id', $team)->where('kind', $kind)->where('user_id', $u->id)->where('active_slot', 1)->whereNull('revoked_at')->first();
    }

    public function coach(User $u, stdClass $t): bool
    {
        return $u->role === 'coach' && $u->is_active && ! $u->archived_at && (int) $u->season_id === (int) $t->season_id && $this->assignment($u, (int) $t->id, 'coach') !== null;
    }

    public function captain(User $u, stdClass $t): bool
    {
        return $u->role === 'player' && $u->is_active && ! $u->archived_at && (int) $u->season_id === (int) $t->season_id && $this->assignment($u, (int) $t->id, 'captain') !== null;
    }

    public function member(User $u, stdClass $t): bool
    {
        return $u->role === 'player' && $u->is_active && ! $u->archived_at && (int) $u->season_id === (int) $t->season_id && ($this->captain($u, $t) || DB::table('squads as sq')->join('roster_versions as v', 'v.id', '=', 'sq.current_roster_version_id')->join('roster_members as m', 'm.roster_version_id', '=', 'v.id')->join('player_profiles as p', 'p.id', '=', 'm.player_id')->where('sq.season_team_id', $t->id)->where('sq.context', 'internal')->where('v.status', 'approved')->where('p.user_id', $u->id)->exists());
    }

    public function team(int $id): stdClass
    {
        $t = DB::table('season_teams as st')->join('teams as t', 't.id', '=', 'st.team_id')->where('st.id', $id)->where('t.type', 'internal')->first(['st.*']);
        abort_unless($t !== null, 404);

        return $t;
    }

    public function access(User $u, stdClass $t): void
    {
        abort_unless($u->role === 'committee' || $this->coach($u, $t) || $this->member($u, $t), 403);
    }

    /** @return list<array<string,mixed>> */
    public function teams(User $u): array
    {
        return array_values(DB::table('season_teams as st')->join('teams as t', 't.id', '=', 'st.team_id')->join('seasons as s', 's.id', '=', 'st.season_id')->where('t.type', 'internal')->when($u->role !== 'committee', fn ($q) => $q->where('st.season_id', $u->season_id))->get(['st.*', 's.name as season_name'])->filter(fn ($t) => $u->role === 'committee' || $this->coach($u, $t) || $this->member($u, $t))->map(fn ($t) => ['id' => (int) $t->id, 'name' => $t->display_name_snapshot, 'season' => $t->season_name, 'active' => $this->active($t), 'coach' => $this->coach($u, $t), 'captain' => $this->captain($u, $t)])->all());
    }

    /** @return list<array<string,mixed>> */
    public function rosters(stdClass $t): array
    {
        return array_values(DB::table('squads as sq')->join('roster_versions as v', 'v.id', '=', 'sq.current_roster_version_id')->leftJoin('competitions as c', 'c.id', '=', 'sq.competition_id')->where('sq.season_team_id', $t->id)->where('sq.context', 'internal')->when(app(FootballRoster::class)->teamRoster((int) $t->id), fn ($q) => $q->whereNull('sq.competition_id'))->where('v.status', 'approved')->whereNull('c.archived_at')->orderBy('c.name')->get(['v.id', 'c.name'])->map(fn ($r) => ['id' => (int) $r->id, 'label' => $r->name ?? __('stage2.team_roster'), 'count' => $this->eligible($t, (int) $r->id)->count()])->values()->all());
    }

    /** @return Collection<int,stdClass> */
    private function eligible(stdClass $t, int $roster): Collection
    {
        return DB::table('roster_members as m')->join('player_profiles as p', 'p.id', '=', 'm.player_id')->join('users as u', 'u.id', '=', 'p.user_id')->where('m.roster_version_id', $roster)->where('p.season_id', $t->season_id)->where('u.season_id', $t->season_id)->where('u.role', 'player')->where('u.is_active', true)->whereNull('u.archived_at')->orderBy('m.jersey_number')->get(['m.id', 'm.display_name_snapshot as name', 'm.jersey_number as jersey', 'u.id as user_id']);
    }

    public function status(stdClass $s): string
    {
        return $s->status === 'open' && Carbon::parse($s->closes_at, 'UTC')->lte(now()) ? 'closed' : $s->status;
    }

    public function collector(User $u, stdClass $t, stdClass $s): bool
    {
        return $this->active($t) && $this->status($s) === 'open' && ($this->coach($u, $t) || ($this->captain($u, $t) && $s->delegate_assignment_id && (int) $this->assignment($u, (int) $t->id, 'captain')?->id === (int) $s->delegate_assignment_id));
    }

    /** @return array<string,mixed> */
    public function view(User $u, stdClass $s): array
    {
        $t = $this->team((int) $s->season_team_id);
        $this->access($u, $t);
        $status = $this->status($s);
        $coach = $this->coach($u, $t);
        $captain = $this->captain($u, $t);
        $collector = $this->collector($u, $t, $s);
        $marks = DB::table('training_attendance')->where('training_session_id', $s->id);
        $counts = ['eligible' => (clone $marks)->count(), 'checked' => (clone $marks)->whereNotNull('checked_in_at')->count(), 'present' => (clone $marks)->where('mark', 'present')->count(), 'absent' => (clone $marks)->where('mark', 'absent')->count(), 'excused' => (clone $marks)->where('mark', 'excused')->count(), 'not_recorded' => (clone $marks)->whereNull('mark')->count()];
        // Draft marks are never exposed to ordinary players or Committee as official marks.
        $mine = $u->role === 'player' ? (clone $marks)->where('user_id', $u->id)->first() : null;
        $privileged = $coach || $collector;
        $rows = $privileged ? (clone $marks)->orderBy('jersey')->get(['id', 'name_snapshot as name', 'jersey', 'checked_in_at', 'source', 'manual_reason', 'mark'])->map(fn ($r) => ['id' => (int) $r->id, 'name' => $r->name, 'jersey' => $r->jersey, 'checked' => $r->checked_in_at ? Carbon::parse($r->checked_in_at, 'UTC')->timezone('Asia/Yangon')->format('Y-m-d H:i') : null, 'source' => $r->source, 'reason' => $r->manual_reason, 'mark' => $coach ? $r->mark : null])->all() : [];
        if (! $coach && $status !== 'finalized') {
            $counts['present'] = $counts['absent'] = $counts['excused'] = 0;
            $counts['not_recorded'] = $counts['eligible'];
        }
        if ($u->role === 'player' && ! $collector && ! $coach) {
            $counts = array_fill_keys(array_keys($counts), 0);
        }
        $delegate = $s->delegate_assignment_id ? DB::table('team_assignments as a')->join('users as u', 'u.id', '=', 'a.user_id')->where('a.id', $s->delegate_assignment_id)->where('a.active_slot', 1)->whereNull('a.revoked_at')->where('u.is_active', true)->whereNull('u.archived_at')->value('u.name') : null;
        $candidate = DB::table('team_assignments as a')->join('users as u', 'u.id', '=', 'a.user_id')->where('a.season_team_id', $t->id)->where('a.kind', 'captain')->where('a.active_slot', 1)->whereNull('a.revoked_at')->where('u.is_active', true)->whereNull('u.archived_at')->value('u.name');

        return ['id' => (int) $s->id, 'team_id' => (int) $t->id, 'team' => $t->display_name_snapshot, 'title' => $s->title, 'venue' => $s->venue, 'instructions' => $s->instructions, 'start' => Carbon::parse($s->starts_at, 'UTC')->timezone('Asia/Yangon')->format('Y-m-d\TH:i'), 'end' => Carbon::parse($s->ends_at, 'UTC')->timezone('Asia/Yangon')->format('Y-m-d\TH:i'), 'status' => $status, 'revision' => (int) $s->revision, 'coach' => $coach, 'captain' => $captain, 'collector' => $collector, 'mutable' => $this->active($t), 'can_schedule' => $this->active($t) && ($coach || $captain) && $status === 'scheduled' && Carbon::parse($s->starts_at, 'UTC')->isFuture(), 'can_open' => $this->active($t) && $coach && $status === 'scheduled' && now()->gte(Carbon::parse($s->starts_at, 'UTC')->subMinutes(30)) && now()->lt(Carbon::parse($s->ends_at, 'UTC')), 'rosters' => $coach && $status === 'scheduled' ? $this->rosters($t) : [], 'delegate' => $delegate, 'candidate' => $coach ? $candidate : null, 'closes' => $s->closes_at ? Carbon::parse($s->closes_at, 'UTC')->getTimestamp() : null, 'counts' => $counts, 'rows' => $rows, 'mine' => $mine ? ['checked' => $mine->checked_in_at ? Carbon::parse($mine->checked_in_at, 'UTC')->timezone('Asia/Yangon')->format('Y-m-d H:i') : null, 'mark' => $status === 'finalized' ? $mine->mark : null] : null, 'can_scan' => $this->active($t) && $status === 'open' && $mine !== null && ! $mine->checked_in_at && $this->member($u, $t), 'official_revision' => (int) $s->official_revision, 'reason' => $s->change_reason, 'history' => $coach && $status === 'finalized' ? DB::table('training_attendance_versions')->where('training_session_id', $s->id)->orderByDesc('revision')->get(['revision', 'reason', 'finalized_at'])->map(fn ($h) => ['revision' => $h->revision, 'reason' => $h->reason, 'finalized_at' => Carbon::parse($h->finalized_at, 'UTC')->timezone('Asia/Yangon')->format('Y-m-d H:i')])->all() : []];
    }

    /** @param array<string,mixed> $data */
    public function schedule(User $u, int $team, array $data, ?int $id = null): int
    {
        return DB::transaction(function () use ($u, $team, $data, $id) {
            DB::table('season_teams')->where('id', $team)->lockForUpdate()->first();
            $t = $this->team($team);
            abort_unless($this->coach($u, $t) || $this->captain($u, $t), 403);
            if (! $this->active($t)) {
                $this->fail('locked');
            }
            $start = Carbon::createFromFormat('!Y-m-d\TH:i', $data['start'], 'Asia/Yangon');
            $end = Carbon::createFromFormat('!Y-m-d\TH:i', $data['end'], 'Asia/Yangon');
            $season = $this->roster->row('seasons', (int) $t->season_id);
            if (! $start || ! $end || ! $start->isFuture() || $end->lte($start) || $start->toDateString() < $season->starts_on || $end->toDateString() > $season->ends_on) {
                $this->fail('date_invalid', 'start');
            }
            $values = ['title' => trim($data['title']), 'venue' => trim($data['venue']), 'instructions' => $data['instructions'] ?? null, 'starts_at' => $start->utc()->format('Y-m-d H:i:s'), 'ends_at' => $end->utc()->format('Y-m-d H:i:s'), 'updated_at' => now()];
            if (! $values['title'] || ! $values['venue']) {
                $this->fail('required');
            }
            if ($id) {
                $s = $this->roster->row('training_sessions', $id, true);
                abort_unless((int) $s->season_team_id === $team, 404);
                if ($s->status !== 'scheduled' || Carbon::parse($s->starts_at, 'UTC')->lte(now()) || (int) $s->revision !== (int) $data['revision']) {
                    $this->fail('stale');
                }
                if (trim($data['reason'] ?? '') === '') {
                    $this->fail('reason_required', 'reason');
                }
                DB::table('training_sessions')->where('id', $id)->update([...$values, 'revision' => $s->revision + 1, 'change_reason' => trim($data['reason'])]);
                $kind = 'changed';
                $rev = $s->revision + 1;
            } else {
                if (DB::table('training_sessions')->where('season_team_id', $team)->where('starts_at', $values['starts_at'])->where('title', $values['title'])->where('status', '!=', 'cancelled')->exists()) {
                    $this->fail('duplicate_session');
                }
                $id = DB::table('training_sessions')->insertGetId([...$values, 'season_team_id' => $team, 'created_by' => $u->id, 'created_at' => now()]);
                $kind = 'scheduled';
                $rev = 0;
            }
            $this->notice($t, $id, $kind, $rev);
            $this->roster->record($u, 'training.'.$kind, 'training_session', $id, $team);

            return $id;
        }, 3);
    }

    private function notice(stdClass $t, int $id, string $kind, int $rev): void
    {
        $records = [];
        $members = DB::table('squads as sq')->join('roster_versions as v', 'v.id', '=', 'sq.current_roster_version_id')->join('roster_members as m', 'm.roster_version_id', '=', 'v.id')->join('player_profiles as p', 'p.id', '=', 'm.player_id')->where('sq.season_team_id', $t->id)->where('sq.context', 'internal')->where('v.status', 'approved')->pluck('p.user_id');
        $leaders = DB::table('team_assignments')->where('season_team_id', $t->id)->where('active_slot', 1)->whereNull('revoked_at')->pluck('user_id');
        foreach (DB::table('users')->whereIn('id', $members->merge($leaders)->filter()->unique())->where('season_id', $t->season_id)->where('is_active', true)->whereNull('archived_at')->pluck('id') as $u) {
            $records[] = ['recipient_id' => $u, 'event_key' => "training:$kind:$id:$rev", 'source_type' => 'training', 'source_id' => $id, 'source_revision' => $rev, 'title_key' => 'stage7.'.($kind === 'scheduled' ? 'training_scheduled' : $kind), 'safe_payload_json' => json_encode(['training_id' => $id]), 'target_ref' => "/my/training/$id", 'created_at' => now()];
        }
        app(NoticeCenter::class)->recordMany($records);
    }

    /** @param array<string,mixed> $data */
    public function act(User $u, int $id, string $action, array $data): void
    {
        DB::transaction(function () use ($u, $id, $action, $data) {
            $s = $this->roster->row('training_sessions', $id, true);
            $t = $this->team((int) $s->season_team_id);
            $this->access($u, $t);
            if (! $this->active($t)) {
                $this->fail('locked');
            }$coach = $this->coach($u, $t);
            $status = $this->status($s);
            if ((int) $s->revision !== (int) $data['revision']) {
                $this->fail('stale');
            }
            $change = ['updated_at' => now(), 'revision' => $s->revision + 1];
            if ($action === 'cancel') {
                abort_unless($coach || $this->captain($u, $t), 403);
                if ($status !== 'scheduled' || Carbon::parse($s->starts_at, 'UTC')->lte(now())) {
                    $this->fail('locked');
                }
                if (trim($data['reason'] ?? '') === '') {
                    $this->fail('reason_required', 'reason');
                }
                $change += ['status' => 'cancelled', 'change_reason' => trim($data['reason'])];
                $this->notice($t, $id, 'cancelled', $s->revision + 1);
            } elseif ($action === 'manual') {
                abort_unless($this->collector($u, $t, $s) || ($coach && $status === 'closed'), 403);
                $m = DB::table('training_attendance')->where('training_session_id', $id)->where('id', $data['member'])->lockForUpdate()->first();
                if (! $m || ! DB::table('users')->where('id', $m->user_id)->where('is_active', true)->whereNull('archived_at')->exists()) {
                    $this->fail('invalid_member');
                }
                if ($m->checked_in_at) {
                    $this->fail('already_checked');
                }
                if (trim($data['reason'] ?? '') === '') {
                    $this->fail('reason_required', 'reason');
                }
                DB::table('training_attendance')->where('id', $m->id)->update(['checked_in_at' => now(), 'source' => 'manual', 'collector_id' => $u->id, 'manual_reason' => trim($data['reason']), 'updated_at' => now()]);
            } else {
                abort_unless($coach, 403);
                switch ($action) {
                    case 'delegate':
                        if (! in_array($status, ['scheduled', 'open'], true)) {
                            $this->fail('locked');
                        }
                        $a = DB::table('team_assignments as a')->join('users as u', 'u.id', '=', 'a.user_id')->where('a.season_team_id', $t->id)->where('a.kind', 'captain')->where('a.active_slot', 1)->whereNull('a.revoked_at')->where('u.is_active', true)->whereNull('u.archived_at')->where('u.season_id', $t->season_id)->first(['a.id']);
                        if (! $a) {
                            $this->fail('no_captain');
                        }
                        $change['delegate_assignment_id'] = $a->id;
                        break;
                    case 'revoke':
                        if (! in_array($status, ['scheduled', 'open'], true)) {
                            $this->fail('locked');
                        }
                        $change['delegate_assignment_id'] = null;
                        if ($status === 'open') {
                            $change['window_revision'] = $s->window_revision + 1;
                        }
                        break;
                    case 'open':
                        if ($status !== 'scheduled' || now()->lt(Carbon::parse($s->starts_at, 'UTC')->subMinutes(30)) || now()->gte(Carbon::parse($s->ends_at, 'UTC'))) {
                            $this->fail('not_time');
                        }
                        $rid = (int) $data['roster'];
                        if (! in_array($rid, array_column($this->rosters($t), 'id'), true)) {
                            $this->fail('no_roster', 'roster');
                        }
                        $ms = $this->eligible($t, $rid);
                        if ($ms->isEmpty()) {
                            $this->fail('no_roster', 'roster');
                        }
                        foreach ($ms as $m) {
                            DB::table('training_attendance')->insert(['training_session_id' => $id, 'roster_member_id' => $m->id, 'user_id' => $m->user_id, 'name_snapshot' => $m->name, 'jersey' => $m->jersey, 'created_at' => now(), 'updated_at' => now()]);
                        }
                        $change += ['status' => 'open', 'roster_version_id' => $rid, 'window_revision' => $s->window_revision + 1, 'opened_at' => now(), 'closes_at' => min(now()->addMinutes((int) $data['minutes']), Carbon::parse($s->ends_at, 'UTC'))];
                        break;
                    case 'close':
                        if ($status !== 'open' && $status !== 'closed') {
                            $this->fail('locked');
                        }
                        $change += ['status' => 'closed', 'closed_at' => now(), 'delegate_assignment_id' => null, 'window_revision' => $s->window_revision + 1];
                        break;
                    case 'review':
                    case 'finalize':
                        if ($status !== 'closed') {
                            $this->fail('locked');
                        }
                        $rows = DB::table('training_attendance')->where('training_session_id', $id)->lockForUpdate()->get()->keyBy('id');
                        foreach ($data['marks'] as $m) {
                            if (! $rows->has((int) $m['id'])) {
                                $this->fail('invalid_member');
                            }DB::table('training_attendance')->where('id', $m['id'])->update(['mark' => $m['mark'] === 'none' ? null : $m['mark'], 'updated_at' => now()]);
                        }
                        if ($action === 'finalize') {
                            if (! ($data['confirmed'] ?? false) || DB::table('training_attendance')->where('training_session_id', $id)->whereNull('mark')->exists()) {
                                $this->fail('unresolved');
                            }
                            $this->version($s, $u, null);
                            $change += ['status' => 'finalized', 'finalized_at' => now(), 'finalized_by' => $u->id, 'official_revision' => $s->official_revision + 1, 'delegate_assignment_id' => null];
                        } else {
                            $change += ['status' => 'closed', 'closed_at' => $s->closed_at ?? now(), 'delegate_assignment_id' => null];
                        }break;
                    case 'correct':
                        if ($status !== 'finalized' || ! ($data['confirmed'] ?? false)) {
                            $this->fail('locked');
                        }if (trim($data['reason'] ?? '') === '') {
                            $this->fail('reason_required', 'reason');
                        }
                        $m = DB::table('training_attendance')->where('training_session_id', $id)->where('id', $data['member'])->first();
                        if (! $m) {
                            $this->fail('invalid_member');
                        }
                        if ($m->mark === $data['mark']) {
                            $this->fail('no_change');
                        }
                        DB::table('training_attendance')->where('id', $m->id)->update(['mark' => $data['mark'], 'updated_at' => now()]);
                        $this->version($s, $u, trim($data['reason']));
                        $change['official_revision'] = $s->official_revision + 1;
                        break;
                    default:abort(404);
                }
            }
            DB::table('training_sessions')->where('id', $id)->update($change);
            $this->roster->record($u, 'training.'.$action, 'training_session', $id, (int) $t->id);
        }, 3);
    }

    private function version(stdClass $s, User $u, ?string $reason): void
    {
        $marks = DB::table('training_attendance')->where('training_session_id', $s->id)->orderBy('id')->get(['id', 'user_id', 'name_snapshot', 'mark', 'source', 'checked_in_at']);
        DB::table('training_attendance_versions')->insert(['training_session_id' => $s->id, 'revision' => $s->official_revision + 1, 'marks' => $marks->toJson(), 'actor_id' => $u->id, 'reason' => $reason, 'finalized_at' => now()]);
    }

    private function signature(stdClass $s, int $bucket): string
    {
        return hash_hmac('sha256', "training:{$s->id}:{$s->window_revision}:$bucket", (string) config('app.key'));
    }

    /** @return array{token:string,expires:int} */
    public function token(User $u, int $id): array
    {
        $s = $this->roster->row('training_sessions', $id);
        $t = $this->team((int) $s->season_team_id);
        abort_unless($this->collector($u, $t, $s), 403);
        $bucket = intdiv(now()->getTimestamp(), 30);

        return ['token' => $bucket.'.'.$this->signature($s, $bucket), 'expires' => min(($bucket + 1) * 30, Carbon::parse($s->closes_at, 'UTC')->getTimestamp())];
    }

    public function check(User $u, int $id, string $token): string
    {
        return DB::transaction(function () use ($u, $id, $token) {
            $s = $this->roster->row('training_sessions', $id, true);
            $t = $this->team((int) $s->season_team_id);
            abort_unless($this->member($u, $t), 403);
            $m = DB::table('training_attendance')->where('training_session_id', $id)->where('user_id', $u->id)->lockForUpdate()->first();
            if (! $m) {
                $this->fail('invalid_member');
            }
            if ($m->checked_in_at) {
                return 'already_checked';
            }
            if (! $this->active($t) || $this->status($s) !== 'open') {
                $this->fail('window_closed');
            }
            $bucket = intdiv(now()->getTimestamp(), 30);
            if (! hash_equals($bucket.'.'.$this->signature($s, $bucket), $token)) {
                $this->fail('expired');
            }
            DB::table('training_attendance')->where('id', $m->id)->update(['checked_in_at' => now(), 'source' => 'qr', 'collector_id' => $u->id, 'updated_at' => now()]);
            // Check-in updates evidence; do not invalidate unrelated collector form revisions.
            $this->roster->record($u, 'training.check_in', 'training_session', $id, (int) $t->id);

            return 'checked_in';
        }, 3);
    }

}
