<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use stdClass;

class FootballRoster
{
    public const POSITIONS = ['goalkeeper', 'defender', 'midfielder', 'forward'];

    private ?bool $teamLimitsAvailable = null;

    public function teamLimitsReady(): bool
    {
        return $this->teamLimitsAvailable ??= Schema::hasColumns('season_teams', ['min_roster', 'max_roster']);
    }

    /** @return array{min_roster:int,max_roster:int} */
    public function teamLimits(stdClass $team): array
    {
        return ['min_roster' => (int) ($team->min_roster ?? 1), 'max_roster' => (int) ($team->max_roster ?? 99)];
    }

    public function fail(string $key, string $field = 'general'): never
    {
        throw ValidationException::withMessages([$field => __('stage2.'.$key)]);
    }

    public function row(string $table, int $id, bool $lock = false): stdClass
    {
        $q = DB::table($table)->where('id', $id);
        if ($lock) {
            $q->lockForUpdate();
        }
        $row = $q->first();
        abort_unless($row !== null, 404);

        return $row;
    }

    public function record(User $actor, string $action, string $type, int $id, ?int $scope = null): void
    {
        DB::table('audit_events')->insert(['actor_id' => $actor->id, 'action_key' => $action, 'entity_type' => $type, 'entity_id' => $id, 'scope_id' => $scope, 'occurred_at' => now()]);
    }

    /** @param iterable<int, int> $recipients */
    public function inform(iterable $recipients, string $kind, int $version, int $squad, string $target): void
    {
        $records = [];
        foreach ($recipients as $recipient) {
            $records[] = ['recipient_id' => $recipient, 'event_key' => "roster:$kind:$version", 'source_type' => 'roster_version', 'source_id' => $version, 'source_revision' => 1, 'title_key' => "stage2.roster_$kind", 'safe_payload_json' => json_encode(['squad_id' => $squad], JSON_THROW_ON_ERROR), 'target_ref' => $target, 'created_at' => now()];
        }
        app(NoticeCenter::class)->recordMany($records);
    }

    public function assignment(int $team, string $kind): ?stdClass
    {
        return DB::table('team_assignments')->where('season_team_id', $team)->where('kind', $kind)->where('active_slot', 1)->first();
    }

    public function captain(User $actor, stdClass $squad): void
    {
        abort_unless($actor->role === 'player' && $actor->season_id === (int) $this->row('season_teams', (int) $squad->season_team_id)->season_id && DB::table('team_assignments')->where('season_team_id', $squad->season_team_id)->where('user_id', $actor->id)->where('kind', 'captain')->where('active_slot', 1)->exists(), 403);
    }

    /** A season team has one canonical roster, independent of competition entries. */
    public function teamRoster(int $teamId): ?stdClass
    {
        return DB::table('squads')->where('scope_key', 'team:'.$teamId)->first();
    }

    public function teamRosterLocked(int $teamId): bool
    {
        return DB::table('squads')->where('season_team_id', $teamId)->whereNotNull('competition_id')->exists();
    }

    public function teamRosterOpen(stdClass $squad): bool
    {
        $team = $this->row('season_teams', (int) $squad->season_team_id);

        return $squad->competition_id === null && $team->status === 'active'
            && $this->row('seasons', (int) $team->season_id)->status === 'registration'
            && ! $this->teamRosterLocked((int) $team->id);
    }

    private function rosterRules(stdClass $squad): stdClass
    {
        if ($squad->competition_id !== null) {
            $this->fail('team_roster_locked');
        }
        if (! $this->teamRosterOpen($squad)) {
            $this->fail('team_roster_locked');
        }

        return (object) ['id' => 0, ...$this->teamLimits($this->row('season_teams', (int) $squad->season_team_id)), 'status' => 'registration'];
    }

    /** Called inside the team transaction, with the team already locked. */
    private function ensureCaptainRoster(stdClass $team, User $captain): void
    {
        $profile = DB::table('player_profiles')->where('user_id', $captain->id)->firstOrFail();
        $sq = $this->teamRoster((int) $team->id);
        if ($this->teamRosterLocked((int) $team->id)) {
            if (! $sq || ! $sq->current_roster_version_id || ! DB::table('roster_members')->where('roster_version_id', $sq->current_roster_version_id)->where('player_id', $profile->id)->exists()) {
                $this->fail('team_roster_locked', 'player_id');
            }

            return;
        }
        if (! $sq) {
            $id = DB::table('squads')->insertGetId(['season_team_id' => $team->id, 'competition_id' => null, 'context' => 'internal', 'scope_key' => 'team:'.$team->id, 'status' => 'registered', 'created_at' => now(), 'updated_at' => now()]);
            $sq = $this->row('squads', (int) $id, true);
        }
        $latest = $this->latest((int) $sq->id);
        if ($latest && DB::table('roster_members')->where('roster_version_id', $latest->id)->where('player_id', $profile->id)->exists()) {
            return;
        }
        if (! $latest || $latest->status !== 'draft') {
            $versionId = DB::table('roster_versions')->insertGetId(['squad_id' => $sq->id, 'version_no' => ($latest->version_no ?? 0) + 1, 'revision' => 1, 'status' => 'draft', 'created_at' => now(), 'updated_at' => now()]);
            if ($latest) {
                $this->copyMembers((int) $latest->id, (int) $versionId);
            }
        } else {
            $versionId = $latest->id;
            DB::table('roster_versions')->where('id', $versionId)->increment('revision', 1, ['updated_at' => now()]);
        }
        // Only an incomplete placeholder can be replaced automatically; actual players remain.
        DB::table('roster_members')->where('roster_version_id', $versionId)->where('jersey_number', 0)->delete();
        DB::table('roster_members')->insert(['roster_version_id' => $versionId, 'player_id' => $profile->id, 'student_key_snapshot' => $profile->student_key, 'school_email_snapshot' => $profile->school_email, 'class_label_snapshot' => $team->class_label, 'display_name_snapshot' => $profile->full_name, 'jersey_number' => 0, 'position' => '', 'public_publishable' => $profile->publication_allowed, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function copyMembers(int $source, int $destination): void
    {
        foreach (DB::table('roster_members')->where('roster_version_id', $source)->get(['player_id', 'student_key_snapshot', 'school_email_snapshot', 'class_label_snapshot', 'display_name_snapshot', 'jersey_number', 'position', 'public_publishable']) as $member) {
            DB::table('roster_members')->insert([...(array) $member, 'roster_version_id' => $destination, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** Only the current, fully approved, compatible canonical roster may enter. */
    public function eligibleTeamRoster(int $teamId, stdClass $competition): ?stdClass
    {
        $sq = $this->teamRoster($teamId);
        if (! $sq || ! $sq->current_roster_version_id) {
            return null;
        }
        $v = $this->latest((int) $sq->id);
        if (! $v || $v->status !== 'approved' || (int) $v->id !== (int) $sq->current_roster_version_id) {
            return null;
        }
        $members = DB::table('roster_members')->where('roster_version_id', $v->id);
        $count = (clone $members)->count();
        $captain = $this->assignment($teamId, 'captain');
        $limits = $this->teamLimits($this->row('season_teams', $teamId));
        if ($count < $limits['min_roster'] || $count > $limits['max_roster'] || $count < $competition->players_per_side
            || $count < $competition->min_roster || $count > $competition->max_roster || ! $captain
            || ! User::whereKey($captain->user_id)->where('is_active', true)->exists()
            || ! (clone $members)->join('player_profiles as p', 'p.id', '=', 'roster_members.player_id')->where('p.user_id', $captain->user_id)->exists()
            || (clone $members)->whereIn('player_id', DB::table('internal_eligibility_claims')->where('competition_id', $competition->id)->select('player_id'))->exists()) {
            return null;
        }

        return $v;
    }

    public function enterTeam(stdClass $team, stdClass $competition, User $actor): int
    {
        $v = $this->eligibleTeamRoster((int) $team->id, $competition);
        if (! $v) {
            $this->fail('approved_team_required', 'season_team_id');
        }
        $id = DB::table('squads')->insertGetId(['season_team_id' => $team->id, 'competition_id' => $competition->id, 'context' => 'internal', 'scope_key' => "internal:$competition->id:$team->id", 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $version = DB::table('roster_versions')->insertGetId(['squad_id' => $id, 'version_no' => 1, 'revision' => 1, 'status' => 'approved', 'submitted_by' => $v->submitted_by, 'submitted_at' => $v->submitted_at, 'decided_by' => $v->decided_by, 'decided_at' => $v->decided_at, 'created_at' => now(), 'updated_at' => now()]);
        $this->copyMembers((int) $v->id, (int) $version);
        DB::table('squads')->where('id', $id)->update(['current_roster_version_id' => $version]);
        foreach (DB::table('roster_members')->where('roster_version_id', $version)->get(['id', 'player_id']) as $member) {
            DB::table('internal_eligibility_claims')->insert(['competition_id' => $competition->id, 'squad_id' => $id, 'player_id' => $member->player_id, 'roster_member_id' => $member->id]);
        }
        $this->record($actor, 'competition.team_registered', 'squad', (int) $id, (int) $competition->id);

        return (int) $id;
    }

    public function open(stdClass $competition): void
    {
        if (! in_array($competition->status, ['draft', 'registration'], true) || now()->greaterThanOrEqualTo(Carbon::parse($competition->registration_deadline, 'UTC'))) {
            $this->fail('deadline_closed');
        }
        $season = $this->row('seasons', (int) $competition->season_id);
        if ($season->status !== 'registration') {
            $this->fail('season_closed');
        }
    }

    /** @return Builder */
    private function eligibleProfilesQuery(stdClass $team)
    {
        return DB::table('player_profiles as p')->leftJoin('users as u', 'u.id', '=', 'p.user_id')
            ->where('p.season_id', $team->season_id)->where('p.class_label', $team->class_label)
            ->where(fn ($q) => $q->whereNull('p.user_id')->orWhere(fn ($q) => $q->where('u.role', 'player')->where('u.season_id', $team->season_id)->where('u.is_active', true)->whereNull('u.archived_at')))
            ->where(fn ($q) => $q->whereExists(fn ($q) => $q->selectRaw('1')->from('roster_members as m')
                ->join('roster_versions as v', 'v.id', '=', 'm.roster_version_id')->join('squads as sq', 'sq.id', '=', 'v.squad_id')
                ->whereColumn('m.player_id', 'p.id')->where('sq.season_team_id', $team->id))
                ->orWhereExists(fn ($q) => $q->selectRaw('1')->from('team_assignments as a')
                    ->whereColumn('a.user_id', 'p.user_id')->where('a.season_team_id', $team->id)->where('a.kind', 'captain')->where('a.active_slot', 1)));
    }

    /** @return Collection<int,stdClass> */
    public function eligiblePlayers(stdClass $team, int $competitionId, int $squadId): Collection
    {
        return $this->eligibleProfilesQuery($team)
            ->whereNotIn('p.id', DB::table('internal_eligibility_claims')->where('competition_id', $competitionId)->where('squad_id', '!=', $squadId)->select('player_id'))
            ->orderBy('p.full_name')->orderBy('p.id')->get(['p.id', 'p.full_name as name', 'u.username']);
    }

    private function rosterProfile(stdClass $team, stdClass $competition, int $squadId, ?int $profileId, string $name, ?stdClass $latest, string $field): stdClass
    {
        if ($profileId === null) {
            $id = DB::table('player_profiles')->insertGetId(['season_id' => $team->season_id, 'full_name' => $name, 'class_label' => $team->class_label,
                'public_display_name' => $name, 'publication_allowed' => true, 'created_at' => now(), 'updated_at' => now()]);

            return $this->row('player_profiles', (int) $id, true);
        }
        $profile = $this->row('player_profiles', $profileId, true);
        if (! $this->eligiblePlayers($team, (int) $competition->id, $squadId)->contains('id', $profileId)) {
            $this->fail('player_not_eligible', $field);
        }
        if ($profile->full_name !== $name) {
            $onlyDraft = $latest && $latest->status === 'draft' && $profile->user_id === null
                && DB::table('roster_members')->where('player_id', $profileId)->where('roster_version_id', $latest->id)->exists()
                && ! DB::table('roster_members as m')->join('roster_versions as v', 'v.id', '=', 'm.roster_version_id')->where('m.player_id', $profileId)->where(fn ($q) => $q->where('v.squad_id', '!=', $squadId)->orWhereIn('v.status', ['approved', 'superseded']))->exists();
            if (! $onlyDraft) {
                $this->fail('player_not_eligible', $field);
            }
            DB::table('player_profiles')->where('id', $profileId)->update(['full_name' => $name, 'public_display_name' => $name, 'updated_at' => now()]);
            $profile->full_name = $name;
        }

        return $profile;
    }

    public function issue(stdClass $profile, User $actor, ?string $password, int $seasonId): User
    {
        if ($profile->user_id !== null) {
            $user = User::lockForUpdate()->findOrFail((int) $profile->user_id);
            if ($user->role !== 'player' || $user->season_id !== $seasonId || ! $user->seasonAccessAllowed()) {
                $this->fail('identity_conflict');
            }

            return $user;
        }
        if ($password === null || $password === '') {
            $this->fail('temporary_required', 'password');
        }
        $user = User::create(['name' => $profile->full_name, 'username' => Username::forPlayer($profile->full_name), 'email' => null, 'password' => $password, 'role' => 'player', 'season_id' => $seasonId, 'is_active' => true, 'must_change_password' => true, 'locale' => 'en', 'theme' => 'light']);
        DB::table('player_profiles')->where('id', $profile->id)->update(['user_id' => $user->id, 'updated_at' => now()]);
        $security = app(AccountSecurity::class);
        $security->audit($actor, $user, 'player.account_created', null, $security->state($user));

        return $user;
    }

    /** @return Collection<int, stdClass> */
    public function eligibleCaptains(int $teamId, int $seasonId, string $class): Collection
    {
        return DB::table('users as u')->join('player_profiles as p', 'p.user_id', '=', 'u.id')
            ->where('u.role', 'player')->where('u.season_id', $seasonId)->where('u.is_active', true)->whereNull('u.archived_at')
            ->where('p.class_label', $class)
            ->whereNotIn('p.id', DB::table('squads as sq')->join('roster_members as m', 'm.roster_version_id', '=', 'sq.current_roster_version_id')->where('sq.season_team_id', '!=', $teamId)->select('m.player_id'))
            ->whereNotIn('u.id', DB::table('team_assignments as a')->join('season_teams as st', 'st.id', '=', 'a.season_team_id')
                ->where('st.season_id', $seasonId)->where('a.kind', 'captain')->where('a.active_slot', 1)->where('st.id', '!=', $teamId)->select('a.user_id'))
            ->orderBy('u.name')->orderBy('u.username')->get(['u.id', 'u.name', 'u.username']);
    }

    public function assignSeasonCaptain(int $teamId, User $actor, ?int $playerId, ?string $name, ?string $password): ?string
    {
        try {
            return DB::transaction(function () use ($teamId, $actor, $playerId, $name, $password) {
                $team = $this->row('season_teams', $teamId, true);
                $season = $this->row('seasons', (int) $team->season_id, true);
                if ($season->status !== 'registration' || $team->status !== 'active' || $this->row('teams', (int) $team->team_id)->type !== 'internal') {
                    $this->fail('season_closed');
                }
                if ($playerId !== null) {
                    $user = User::lockForUpdate()->findOrFail($playerId);
                    $profile = DB::table('player_profiles')->where('user_id', $user->id)->first();
                    if ($user->role !== 'player' || $user->season_id !== (int) $team->season_id || ! $user->is_active || ! $user->seasonAccessAllowed() || ! $profile || $profile->class_label !== $team->class_label) {
                        $this->fail('captain_unavailable', 'player_id');
                    }
                    if (! $this->eligibleCaptains($teamId, (int) $team->season_id, $team->class_label)->contains('id', $user->id)) {
                        $this->fail('captain_conflict', 'player_id');
                    }
                } else {
                    if ($name === null || trim($name) === '' || $password === null) {
                        $this->fail('captain_name_required', 'full_name');
                    }
                    $name = trim($name);
                    $user = User::create(['name' => $name, 'username' => Username::forPlayer($name), 'email' => null, 'password' => $password, 'role' => 'player', 'season_id' => $team->season_id, 'is_active' => true, 'must_change_password' => true, 'locale' => 'en', 'theme' => 'light']);
                    DB::table('player_profiles')->insert(['user_id' => $user->id, 'season_id' => $team->season_id, 'full_name' => $name, 'class_label' => $team->class_label, 'public_display_name' => $name, 'publication_allowed' => true, 'created_at' => now(), 'updated_at' => now()]);
                    $security = app(AccountSecurity::class);
                    $security->audit($actor, $user, 'player.account_created', null, $security->state($user));
                }
                $this->ensureCaptainRoster($team, $user);
                $this->replaceAssignment($teamId, $user->id, 'captain', $actor);

                return $playerId === null ? $user->username : null;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            $this->fail('identity_conflict');
        }
    }

    public function assignCoach(int $teamId, User $actor, int $coach): void
    {
        DB::transaction(function () use ($teamId, $actor, $coach) {
            $team = $this->row('season_teams', $teamId, true);
            $season = $this->row('seasons', (int) $team->season_id, true);
            if ($season->status !== 'registration' || $team->status !== 'active') {
                $this->fail('season_closed');
            }
            $user = User::lockForUpdate()->findOrFail($coach);
            if ($user->role !== 'coach' || ! $user->is_active || $user->season_id !== (int) $team->season_id || ! $user->seasonAccessAllowed()) {
                $this->fail('coach_unavailable', 'coach_id');
            }
            $this->replaceAssignment($teamId, $coach, 'coach', $actor);
        }, 3);
    }

    public function revokeAssignment(int $teamId, User $actor, string $kind): void
    {
        DB::transaction(function () use ($teamId, $actor, $kind) {
            $team = $this->row('season_teams', $teamId, true);
            if ($this->row('seasons', (int) $team->season_id, true)->status !== 'registration' || $team->status !== 'active') {
                $this->fail('season_closed');
            }
            $active = $this->assignment($teamId, $kind);
            if ($active) {
                DB::table('team_assignments')->where('id', $active->id)->update(['active_slot' => null, 'revoked_at' => now(), 'updated_at' => now()]);
                $this->record($actor, 'assignment.revoked', 'team_assignment', (int) $active->id, $teamId);
            }
        }, 3);
    }

    private function replaceAssignment(int $teamId, int $userId, string $kind, User $actor): void
    {
        $old = $this->assignment($teamId, $kind);
        if ($old && (int) $old->user_id === $userId) {
            return;
        }
        if ($old) {
            DB::table('team_assignments')->where('id', $old->id)->update(['active_slot' => null, 'revoked_at' => now(), 'updated_at' => now()]);
            $this->record($actor, 'assignment.revoked', 'team_assignment', (int) $old->id, $teamId);
        }
        $new = DB::table('team_assignments')->insertGetId(['season_team_id' => $teamId, 'user_id' => $userId, 'kind' => $kind, 'granted_by' => $actor->id, 'starts_at' => now(), 'active_slot' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->record($actor, 'assignment.granted', 'team_assignment', (int) $new, $teamId);
    }

    public function latest(int $squad): ?stdClass
    {
        return DB::table('roster_versions')->where('squad_id', $squad)->orderByDesc('version_no')->first();
    }

    /** @param list<array<string,mixed>> $rows */
    public function saveRoster(int $squadId, User $actor, array $rows, ?int $versionId, ?int $revision, bool $submit, bool $startRevision = false): void
    {
        try {
            DB::transaction(function () use ($squadId, $actor, $rows, $versionId, $revision, $submit, $startRevision) {
                $squad = $this->row('squads', $squadId, true);
                $team = $this->row('season_teams', (int) $squad->season_team_id, true);
                $this->captain($actor, $squad);
                $competition = $this->rosterRules($squad);
                $latest = $this->latest($squadId);
                if (($latest ? (int) $latest->id : null) !== $versionId || ($latest ? (int) $latest->revision : null) !== $revision) {
                    $this->fail('stale_roster');
                }
                if ($latest && $latest->status === 'submitted') {
                    $this->fail('already_submitted');
                }
                if ($startRevision) {
                    if ($submit || $rows !== [] || ! $latest || ! in_array($latest->status, ['approved', 'returned'], true)) {
                        $this->fail('revision_unavailable');
                    }
                    $id = (int) DB::table('roster_versions')->insertGetId(['squad_id' => $squadId, 'version_no' => $latest->version_no + 1, 'revision' => 1, 'status' => 'draft', 'created_at' => now(), 'updated_at' => now()]);
                    $members = DB::table('roster_members')->where('roster_version_id', $latest->id)->get(['player_id', 'student_key_snapshot', 'school_email_snapshot', 'class_label_snapshot', 'display_name_snapshot', 'jersey_number', 'position', 'public_publishable']);
                    foreach ($members as $member) {
                        DB::table('roster_members')->insert([...(array) $member, 'roster_version_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
                    }
                    $this->record($actor, 'roster.revision_started', 'roster_version', $id, $squadId);

                    return;
                }
                if ($latest && $latest->status !== 'draft') {
                    $this->fail('revision_required');
                }
                if (count($rows) > $competition->max_roster || ($submit && count($rows) < $competition->min_roster)) {
                    $this->fail('roster_size', 'members');
                }
                $captainProfile = DB::table('player_profiles')->where('user_id', $actor->id)->value('id');
                if (! $captainProfile || ! in_array((int) $captainProfile, array_map(fn ($r) => (int) ($r['player_id'] ?? 0), $rows), true)) {
                    $this->fail('captain_required', 'members');
                }
                $ids = [];
                $numbers = [];
                $members = [];
                foreach ($rows as $i => $row) {
                    $name = trim((string) $row['full_name']);
                    $number = (int) $row['jersey_number'];
                    $requestedId = isset($row['player_id']) ? (int) $row['player_id'] : null;
                    if ($number < 1 || ! in_array($row['position'], self::POSITIONS, true)) {
                        if ($submit || $requestedId !== (int) $captainProfile || $number !== 0 || $row['position'] !== '') {
                            $this->fail('captain_details_required', $number < 1 ? "members.$i.jersey_number" : "members.$i.position");
                        }
                    }
                    if ($requestedId !== null && isset($ids[$requestedId])) {
                        $this->fail('duplicate_identity', "members.$i.player_id");
                    }
                    if (isset($numbers[$number])) {
                        $this->fail('duplicate_jersey', "members.$i.jersey_number");
                    }
                    $profile = $this->rosterProfile($team, $competition, $squadId, $requestedId, $name, $latest, "members.$i.player_id");
                    $ids[$profile->id] = true;
                    $numbers[$number] = true;
                    $members[] = ['player_id' => $profile->id, 'student_key_snapshot' => $profile->student_key, 'school_email_snapshot' => $profile->school_email,
                        'class_label_snapshot' => $team->class_label, 'display_name_snapshot' => $profile->full_name,
                        'jersey_number' => $number, 'position' => $row['position'], 'public_publishable' => $profile->publication_allowed, 'created_at' => now(), 'updated_at' => now()];
                }
                if ($latest && $latest->status === 'draft') {
                    $id = (int) $latest->id;
                    DB::table('roster_members')->where('roster_version_id', $id)->delete();
                    DB::table('roster_versions')->where('id', $id)->update(['revision' => $latest->revision + 1, 'updated_at' => now()]);
                } else {
                    $id = (int) DB::table('roster_versions')->insertGetId(['squad_id' => $squadId, 'version_no' => 1, 'revision' => 1, 'status' => 'draft', 'created_at' => now(), 'updated_at' => now()]);
                }
                foreach ($members as $member) {
                    DB::table('roster_members')->insert([...$member, 'roster_version_id' => $id]);
                }
                if ($submit) {
                    DB::table('roster_versions')->where('id', $id)->update(['status' => 'submitted', 'submitted_by' => $actor->id, 'submitted_at' => now(), 'updated_at' => now()]);
                    $this->record($actor, 'roster.submitted', 'roster_version', $id, $squadId);
                    $this->inform(User::where('role', 'committee')->where('is_active', true)->pluck('id')->all(), 'submitted', $id, $squadId, "/committee/rosters/$squadId");
                } else {
                    $this->record($actor, 'roster.draft_saved', 'roster_version', $id, $squadId);
                }
            }, 3);
        } catch (UniqueConstraintViolationException) {
            $this->fail('identity_conflict', 'members');
        }
    }

    public function decide(int $squadId, User $actor, int $version, string $decision, ?string $reason): void
    {
        try {
            DB::transaction(function () use ($squadId, $actor, $version, $decision, $reason) {
                $squad = $this->row('squads', $squadId, true);
                $competition = $this->rosterRules($squad);
                $v = $this->latest($squadId);
                if (! $v || (int) $v->id !== $version || $v->status !== 'submitted') {
                    $this->fail('stale_roster');
                }
                if ($decision === 'approve') {
                    $members = DB::table('roster_members')->where('roster_version_id', $version)->orderBy('player_id')->get();
                    if ($members->count() < $competition->min_roster || $members->count() > $competition->max_roster) {
                        $this->fail('roster_size');
                    }
                    $team = $this->row('season_teams', (int) $squad->season_team_id, true);
                    $active = $this->assignment((int) $team->id, 'captain');
                    if (! $active || (int) $active->user_id !== (int) $v->submitted_by || ! User::whereKey($active->user_id)->where('is_active', true)->exists()) {
                        $this->fail('captain_changed');
                    }
                    if (! $members->contains(fn ($m) => (int) $this->row('player_profiles', (int) $m->player_id)->user_id === (int) $active->user_id) ||
                        $members->contains(fn ($m) => $m->jersey_number < 1 || ! in_array($m->position, self::POSITIONS, true))) {
                        $this->fail('captain_details_required');
                    }
                    foreach ($members as $m) {
                        $profile = $this->row('player_profiles', (int) $m->player_id, true);
                        if ((int) $profile->season_id !== (int) $team->season_id || $profile->class_label !== $team->class_label ||
                            $m->class_label_snapshot !== $team->class_label || ! $this->eligibleProfilesQuery($team)->where('p.id', $profile->id)->exists()) {
                            $this->fail('player_not_eligible');
                        }
                        if (DB::table('squads as other')->join('roster_members as rm', 'rm.roster_version_id', '=', 'other.current_roster_version_id')->where('other.season_team_id', '!=', $team->id)->where('rm.player_id', $profile->id)->exists()) {
                            $this->fail('competing_team');
                        }
                        DB::table('roster_members')->where('id', $m->id)->update(['player_id' => $profile->id, 'public_publishable' => $profile->publication_allowed, 'updated_at' => now()]);
                    }
                    if ($squad->current_roster_version_id) {
                        DB::table('roster_versions')->where('id', $squad->current_roster_version_id)->update(['status' => 'superseded', 'updated_at' => now()]);
                    }
                    DB::table('squads')->where('id', $squadId)->update(['current_roster_version_id' => $version, 'status' => 'approved', 'updated_at' => now()]);
                } elseif ($reason === null || trim($reason) === '') {
                    $this->fail('reason_required', 'reason');
                }
                $status = $decision === 'approve' ? 'approved' : 'returned';
                DB::table('roster_versions')->where('id', $version)->update(['status' => $status, 'decided_by' => $actor->id, 'decided_at' => now(), 'decision_reason' => $decision === 'return' ? $reason : null, 'updated_at' => now()]);
                $this->record($actor, 'roster.'.$status, 'roster_version', $version, $squadId);
                $recipients = [$v->submitted_by];
                if ($status === 'approved') {
                    $recipients = array_merge($recipients, DB::table('roster_members as m')->join('player_profiles as p', 'm.player_id', '=', 'p.id')->where('m.roster_version_id', $version)->whereNotNull('p.user_id')->pluck('p.user_id')->all());
                }
                $this->inform(array_unique(array_map('intval', $recipients)), $status, $version, $squadId, '/my/teams');
            }, 3);
        } catch (UniqueConstraintViolationException) {
            $this->fail('competing_team');
        }
    }

    /** @return array<int, array{id:int,name:string,username:string,password:?string}> */
    public function provisionBatch(int $squadId, User $actor, int $version): array
    {
        try {
            return DB::transaction(function () use ($squadId, $actor, $version) {
                $squad = $this->row('squads', $squadId, true);
                $team = $this->row('season_teams', (int) $squad->season_team_id, true);
                $season = $this->row('seasons', (int) $team->season_id, true);
                if ($season->status !== 'registration' || $team->status !== 'active') {
                    $this->fail('season_closed');
                }
                if ((int) $squad->current_roster_version_id !== $version || $this->row('roster_versions', $version, true)->status !== 'approved') {
                    $this->fail('stale_roster');
                }
                $members = DB::table('roster_members')->where('roster_version_id', $version)->orderBy('player_id')->get();
                $result = [];
                $created = 0;
                foreach ($members as $member) {
                    $profile = $this->row('player_profiles', (int) $member->player_id, true);
                    if ((int) $profile->season_id !== (int) $season->id || $profile->class_label !== $team->class_label) {
                        $this->fail('player_not_eligible');
                    }
                    $password = $profile->user_id === null ? AccountSecurity::temporaryPassword() : null;
                    $user = $this->issue($profile, $actor, $password, (int) $season->id);
                    $created += $password !== null ? 1 : 0;
                    $result[] = ['id' => (int) $profile->id, 'name' => $member->display_name_snapshot, 'username' => $user->username, 'password' => $password];
                }
                if ($created === 0) {
                    $this->fail('account_exists');
                }
                $this->record($actor, 'roster.accounts_created', 'roster_version', $version, $squadId);

                return $result;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            $this->fail('identity_conflict');
        }
    }

    public function publish(int $squadId, User $actor, int $version): void
    {
        DB::transaction(function () use ($squadId, $actor, $version) {
            $squad = $this->row('squads', $squadId, true);
            if ($squad->competition_id === null) {
                $this->fail('team_roster_locked');
            }
            if ($this->row('seasons', (int) $this->row('season_teams', (int) $squad->season_team_id)->season_id, true)->status === 'archived') {
                $this->fail('season_closed');
            }
            if ((int) $squad->current_roster_version_id !== $version) {
                $this->fail('stale_roster');
            }
            $v = $this->row('roster_versions', $version, true);
            if ($v->status !== 'approved') {
                $this->fail('not_approved');
            }
            if ((int) $squad->published_roster_version_id === $version) {
                return;
            }
            DB::table('roster_versions')->where('id', $version)->update(['published_at' => now(), 'updated_at' => now()]);
            DB::table('squads')->where('id', $squadId)->update(['published_roster_version_id' => $version, 'updated_at' => now()]);
            $this->record($actor, 'roster.published', 'roster_version', $version, $squadId);
        }, 3);
    }
}
