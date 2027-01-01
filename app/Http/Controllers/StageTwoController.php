<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccountSecurity;
use App\Services\CompetitionWorkspace;
use App\Services\FootballRoster;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

class StageTwoController extends Controller
{
    public function __construct(private FootballRoster $roster) {}

    /** @param array<string,mixed> $data */
    private function page(string $screen, array $data = []): Response
    {
        return Inertia::render('workspace/StageTwo', ['screen' => $screen, 'data' => [...$data, 'teamLimitsReady' => $this->roster->teamLimitsReady()], 'stageCopy' => trans('stage2'), 'competitionWorkspace' => $data['workspace'] ?? null]);
    }

    private function actor(Request $r): User
    {
        $actor = $r->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }

    private function success(string $key, ?string $url = null): RedirectResponse
    {
        return ($url ? redirect($url) : back())->with('message', __('stage2.'.$key));
    }

    /** @return array<string,mixed> */
    private function filters(Request $r): array
    {
        return $r->validate(['q' => ['nullable', 'string', 'max:100'], 'season' => ['nullable', 'integer', 'exists:seasons,id'], 'status' => ['nullable', Rule::in(['draft', 'submitted', 'approved', 'returned', 'registered', 'locked'])]]);
    }

    public function seasons(Request $r): Response|RedirectResponse
    {
        if ($r->filled('season')) {
            $id = (int) $r->validate(['season' => ['required', 'integer']])['season'];
            $this->roster->row('seasons', $id);

            return redirect('/committee/seasons/'.$id);
        }
        $f = $this->filters($r);
        $query = DB::table('seasons')->orderByDesc('starts_on')->orderByDesc('id');
        if ($r->filled('q')) {
            $query->where('name', 'like', '%'.trim((string) $f['q']).'%');
        }
        $seasons = $query->paginate(10)->withQueryString()->through(function ($s) {
            $s->teams_count = DB::table('season_teams')->where('season_id', $s->id)->count();

            return $s;
        });

        return $this->page('seasons', ['rows' => $seasons, 'filters' => $f]);
    }

    public function season(int $season): Response
    {
        $selected = $this->roster->row('seasons', $season);
        $teams = DB::table('season_teams')->where('season_id', $season)->orderBy('display_name_snapshot')->get(['id', 'display_name_snapshot']);
        $competitions = DB::table('competitions')->where('season_id', $season)->orderBy('name')->get()->map(function ($c) use ($selected) {
            $c->deadline_local = Carbon::parse($c->registration_deadline, 'UTC')->setTimezone('Asia/Yangon')->format('Y-m-d H:i');
            $c->entries_count = DB::table('squads')->where('competition_id', $c->id)->count();
            $c->is_open = $selected->status === 'registration' && in_array($c->status, ['draft', 'registration'], true) && now()->lt(Carbon::parse($c->registration_deadline, 'UTC'));

            return $c;
        });
        $selected->teams_count = $teams->count();
        $selected->competitions_count = $competitions->count();
        $selected->draft_awards_count = \Illuminate\Support\Facades\Schema::hasTable('season_awards') ? DB::table('season_awards')->where('season_id', $season)->where('status', 'draft')->count() : 0;
        $selected->players_count = User::where('season_id', $season)->where('role', 'player')->count();
        $selected->coaches_count = User::where('season_id', $season)->where('role', 'coach')->count();
        $selected->can_delete = $teams->isEmpty() && $competitions->isEmpty() && $selected->players_count === 0 && $selected->coaches_count === 0;
        $selected->can_archive = $selected->status !== 'archived' && ! $selected->can_delete && ! $competitions->contains(fn ($c) => ! in_array($c->status, ['completed', 'archived'], true));

        return $this->page('season', ['selected' => $selected, 'competitions' => $competitions, 'teams' => $teams]);
    }

    public function deleteSeason(Request $r, int $season): RedirectResponse
    {
        DB::transaction(function () use ($r, $season) {
            $old = $this->roster->row('seasons', $season, true);
            if ($old->status === 'archived') {
                $this->roster->fail('season_closed');
            }
            if (DB::table('season_teams')->where('season_id', $season)->exists() || DB::table('competitions')->where('season_id', $season)->exists() || User::where('season_id', $season)->exists()) {
                $this->roster->fail('season_delete_protected');
            }
            $this->roster->record($this->actor($r), 'season.deleted', 'season', $season);
            DB::table('seasons')->where('id', $season)->delete();
        }, 3);

        return $this->success('season_deleted', '/committee/seasons');
    }

    public function archiveSeason(Request $r, int $season): RedirectResponse
    {
        DB::transaction(function () use ($r, $season) {
            $s = $this->roster->row('seasons', $season, true);
            if ($s->status === 'archived') {
                return;
            }
            if (DB::table('competitions')->where('season_id', $season)->whereNotIn('status', ['completed', 'archived'])->exists()) {
                $this->roster->fail('season_archive_blocked');
            }
            if (! DB::table('season_teams')->where('season_id', $season)->exists() && ! DB::table('competitions')->where('season_id', $season)->exists() && ! User::where('season_id', $season)->exists()) {
                $this->roster->fail('season_archive_empty');
            }
            // New completed competitions are already frozen; legacy records are preserved when valid.
            foreach (DB::table('competitions')->where('season_id', $season)->whereIn('status', ['completed', 'archived'])->orderBy('id')->lockForUpdate()->get() as $competition) {
                app(\App\Services\CompetitionRecords::class)->freeze($competition, $this->actor($r), false);
            }
            DB::table('seasons')->where('id', $season)->update(['status' => 'archived', 'updated_at' => now()]);
            DB::table('competitions')->where('season_id', $season)->where('status', '!=', 'archived')->update(['status' => 'archived', 'archived_at' => now(), 'updated_at' => now()]);
            DB::table('season_teams')->where('season_id', $season)->update(['status' => 'archived', 'updated_at' => now()]);
            $security = app(AccountSecurity::class);
            foreach (User::where('season_id', $season)->whereIn('role', ['coach', 'player'])->lockForUpdate()->get() as $user) {
                $before = $security->state($user);
                $user->is_active = false;
                $user->archived_at = now();
                $security->revoke($user);
                $security->audit($this->actor($r), $user, 'account.season_archived', $before, $security->state($user));
            }
            $this->roster->record($this->actor($r), 'season.archived', 'season', $season);
        }, 3);

        return $this->success('season_archived', '/committee/seasons/'.$season);
    }

    public function saveSeason(Request $r, ?int $season = null): RedirectResponse
    {
        $d = $r->validate(['name' => ['required', 'string', 'max:100', Rule::unique('seasons', 'name')->ignore($season)], 'starts_on' => ['required', 'date_format:Y-m-d'], 'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on']]);
        try {
            $id = DB::transaction(function () use ($r, $d, $season) {
                if ($season) {
                    $old = $this->roster->row('seasons', $season, true);
                    if ($old->status !== 'registration') {
                        $this->roster->fail('season_closed');
                    }
                    $start = Carbon::parse($d['starts_on'], 'Asia/Yangon')->startOfDay()->utc();
                    $end = Carbon::parse($d['ends_on'], 'Asia/Yangon')->endOfDay()->utc();
                    if (DB::table('competitions')->where('season_id', $season)->where(fn ($q) => $q->where('registration_deadline', '<', $start)->orWhere('registration_deadline', '>', $end))->exists()) {
                        $this->roster->fail('season_competition_dates', 'ends_on');
                    }
                    DB::table('seasons')->where('id', $season)->update([...$d, 'updated_at' => now()]);
                    $id = $season;
                } else {
                    $id = (int) DB::table('seasons')->insertGetId([...$d, 'status' => 'registration', 'created_at' => now(), 'updated_at' => now()]);
                }
                $this->roster->record($this->actor($r), $season ? 'season.updated' : 'season.created', 'season', $id);

                return $id;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            $this->roster->fail('duplicate_season', 'name');
        }

        return $this->success('saved', "/committee/seasons/$id");
    }

    /** @return Collection<int,stdClass> */
    private function seasonOptions()
    {
        return DB::table('seasons')->select('id', 'name', 'status')->orderByDesc('starts_on')->get();
    }

    public function teams(Request $r): Response
    {
        $f = $this->filters($r);
        $query = DB::table('season_teams as st')->join('teams as t', 'st.team_id', '=', 't.id')->join('seasons as s', 'st.season_id', '=', 's.id')->where('t.type', 'internal')->select('st.id', 'st.team_id', 'st.season_id', 'st.display_name_snapshot', 'st.class_label', 'st.status', 's.name as season_name');
        if ($this->roster->teamLimitsReady()) {
            $query->addSelect('st.min_roster', 'st.max_roster');
        }
        if ($r->filled('q')) {
            $query->where(fn ($q) => $q->where('st.display_name_snapshot', 'like', '%'.$f['q'].'%')->orWhere('st.class_label', 'like', '%'.$f['q'].'%'));
        }
        if ($r->filled('season')) {
            $query->where('st.season_id', $f['season']);
        }
        if ($r->filled('status')) {
            $query->whereExists(function ($q) use ($f) {
                $q->selectRaw('1')->from('squads as sq')->join('roster_versions as rv', 'rv.squad_id', '=', 'sq.id')->whereColumn('sq.season_team_id', 'st.id')->where('rv.status', $f['status'])->whereRaw('rv.version_no = (select max(v2.version_no) from roster_versions v2 where v2.squad_id=sq.id)');
            });
        }
        $rows = $query->orderByDesc('st.season_id')->orderBy('st.display_name_snapshot')->paginate(10)->withQueryString();
        $rows->setCollection($this->teamSummaries($rows->getCollection()));

        return $this->page('teams', ['rows' => $rows, 'seasons' => $this->seasonOptions(), 'filters' => $f]);
    }

    private function teamSummary(stdClass $t): stdClass
    {
        return $this->teamSummaries(collect([$t]))->sole();
    }

    /**
     * Batch read-only summaries for the current page; no cross-request cache.
     * @param Collection<int,stdClass> $teams
     * @return Collection<int,stdClass>
     */
    private function teamSummaries(Collection $teams): Collection
    {
        if ($teams->isEmpty()) {
            return $teams;
        }

        $teamIds = $teams->pluck('id')->all();
        $assignments = DB::table('team_assignments as a')->join('users as u', 'a.user_id', '=', 'u.id')
            ->whereIn('a.season_team_id', $teamIds)->whereIn('a.kind', ['captain', 'coach'])->where('a.active_slot', 1)
            ->leftJoin('player_profiles as p', 'p.user_id', '=', 'u.id')
            ->get(['a.season_team_id', 'a.kind', 'u.id', 'u.name', 'u.username', 'u.is_active', 'u.must_change_password', 'p.id as player_id'])
            ->keyBy(fn ($a) => $a->season_team_id.':'.$a->kind);
        $entries = DB::table('squads as sq')->join('competitions as c', 'sq.competition_id', '=', 'c.id')
            ->whereIn('sq.season_team_id', $teamIds)->orderBy('sq.id')
            ->get(['sq.season_team_id', 'sq.id', 'c.id as competition_id', 'c.name', 'sq.current_roster_version_id', 'sq.published_roster_version_id', 'c.registration_deadline', 'c.status as competition_status']);
        $canonical = DB::table('squads')->whereIn('scope_key', array_map(fn ($id) => 'team:'.$id, $teamIds))->get()->keyBy('scope_key');
        $squadIds = $entries->pluck('id')->merge($canonical->pluck('id'))->unique()->all();
        $latestNumbers = DB::table('roster_versions')->whereIn('squad_id', $squadIds)->select('squad_id')->selectRaw('MAX(version_no) as latest_no')->groupBy('squad_id');
        $latest = DB::table('roster_versions as v')->joinSub($latestNumbers, 'latest', fn ($j) => $j->on('v.squad_id', '=', 'latest.squad_id')->on('v.version_no', '=', 'latest.latest_no'))
            ->get(['v.*'])->keyBy('squad_id');
        $versionIds = $latest->pluck('id')->merge($canonical->pluck('current_roster_version_id'))->filter()->unique()->all();
        $counts = DB::table('roster_members as m')->leftJoin('player_profiles as p', 'p.id', '=', 'm.player_id')
            ->whereIn('m.roster_version_id', $versionIds)->groupBy('m.roster_version_id')
            ->select('m.roster_version_id')->selectRaw('COUNT(*) as member_count, COUNT(p.user_id) as issued_count')->get()->keyBy('roster_version_id');
        $entriesByTeam = $entries->groupBy('season_team_id');

        return $teams->map(function ($t) use ($assignments, $entriesByTeam, $canonical, $latest, $counts) {
            foreach (['captain', 'coach'] as $kind) {
                $assignment = $assignments->get($t->id.':'.$kind);
                $t->{$kind} = $assignment ? (object) array_diff_key((array) $assignment, ['season_team_id' => true, 'kind' => true]) : null;
            }
            $teamEntries = $entriesByTeam->get($t->id, collect());
            $t->entries = $teamEntries->map(function ($entry) use ($latest, $counts) {
                unset($entry->season_team_id);
                $entry->latest = $latest->get($entry->id);
                $entry->deadline_local = Carbon::parse($entry->registration_deadline, 'UTC')->setTimezone('Asia/Yangon')->format('Y-m-d H:i');
                $count = $counts->get($entry->latest?->id);
                $entry->member_count = (int) ($count->member_count ?? 0);
                $entry->issued_count = $entry->latest?->status === 'approved' ? (int) ($count->issued_count ?? 0) : 0;

                return $entry;
            });
            $t->team_roster = $canonical->get('team:'.$t->id);
            if ($t->team_roster) {
                $v = $latest->get($t->team_roster->id);
                $t->team_roster->latest = $v;
                $t->team_roster->member_count = (int) ($counts->get($v?->id)->member_count ?? 0);
                $approved = $counts->get($t->team_roster->current_roster_version_id);
                $t->team_roster->approved_member_count = (int) ($approved->member_count ?? 0);
                $t->team_roster->issued_count = (int) ($approved->issued_count ?? 0);
                $t->team_roster->locked = $teamEntries->isNotEmpty();
            }

            return $t;
        });
    }

    public function team(int $team): Response
    {
        $t = $this->roster->row('season_teams', $team);
        $base = $this->roster->row('teams', (int) $t->team_id);
        abort_unless($base->type === 'internal', 404);
        $season = $this->roster->row('seasons', (int) $t->season_id);
        $t->season_name = $season->name;
        $t->is_open = $season->status === 'registration' && $t->status === 'active';
        $t->limits_locked = $this->roster->teamRosterLocked($team);
        $t->class_locked = DB::table('team_assignments')->where('season_team_id', $team)->exists() || DB::table('squads')->where('season_team_id', $team)->exists();
        $t = $this->teamSummary($t);

        return $this->page('team', ['team' => $t, 'coaches' => User::where('role', 'coach')->where('season_id', $t->season_id)->whereNull('archived_at')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'username']), 'players' => $t->is_open ? $this->roster->eligibleCaptains($team, (int) $t->season_id, $t->class_label) : [], 'competitions' => $t->is_open ? DB::table('competitions')->where('season_id', $t->season_id)->whereIn('status', ['draft', 'registration'])->where('registration_deadline', '>', now())->whereNotIn('id', DB::table('squads')->where('season_team_id', $team)->select('competition_id'))->orderBy('registration_deadline')->get(['id', 'name', 'registration_deadline']) : []]);
    }

    public function saveTeam(Request $r, ?int $team = null): RedirectResponse
    {
        $d = $r->validate(['season_id' => ['required', 'integer', 'exists:seasons,id'], 'name' => ['required', 'string', 'max:120'], 'class_label' => ['required', 'string', 'max:80'], 'existing_team_id' => ['prohibited'], 'min_roster' => $this->roster->teamLimitsReady() ? ['required', 'integer', 'min:1', 'max:99'] : ['prohibited'], 'max_roster' => $this->roster->teamLimitsReady() ? ['required', 'integer', 'gte:min_roster', 'max:99'] : ['prohibited']]);
        try {
            $id = DB::transaction(function () use ($d, $team, $r) {
                $s = $this->roster->row('seasons', (int) $d['season_id'], true);
                if ($s->status !== 'registration') {
                    $this->roster->fail('season_closed');
                }
                $name = trim($d['name']);
                $class = trim($d['class_label']);
                $limits = $this->roster->teamLimitsReady() ? ['min_roster' => (int) $d['min_roster'], 'max_roster' => (int) $d['max_roster']] : [];
                if ($team) {
                    $st = $this->roster->row('season_teams', $team, true);
                    abort_unless((int) $st->season_id === (int) $s->id && $st->status === 'active' && $this->roster->row('teams', (int) $st->team_id)->type === 'internal', 403);
                    if ($class !== $st->class_label && (DB::table('team_assignments')->where('season_team_id', $team)->exists() || DB::table('squads')->where('season_team_id', $team)->exists())) {
                        $this->roster->fail('team_class_locked', 'class_label');
                    }
                    if ($limits && $limits !== $this->roster->teamLimits($st)) {
                        if ($this->roster->teamRosterLocked($team)) {
                            $this->roster->fail('team_limits_locked', 'min_roster');
                        }
                        $sq = $this->roster->teamRoster($team);
                        $versions = $sq ? array_values(array_unique(array_filter([$sq->current_roster_version_id, $this->roster->latest((int) $sq->id)?->id]))) : [];
                        foreach ($versions as $version) {
                            $v = $this->roster->row('roster_versions', (int) $version);
                            $count = DB::table('roster_members')->where('roster_version_id', $version)->count();
                            if ($count > $limits['max_roster'] || (in_array($v->status, ['submitted', 'approved'], true) && $count < $limits['min_roster'])) {
                                $this->roster->fail('team_limits_conflict', 'min_roster');
                            }
                        }
                    }
                    DB::table('season_teams')->where('id', $team)->update(['display_name_snapshot' => $name, 'class_label' => $class, ...$limits, 'updated_at' => now()]);
                    $id = $team;
                } else {
                    $baseId = DB::table('teams')->insertGetId(['name' => $name, 'type' => 'internal', 'created_at' => now(), 'updated_at' => now()]);
                    $id = (int) DB::table('season_teams')->insertGetId(['season_id' => $s->id, 'team_id' => $baseId, 'display_name_snapshot' => $name, 'class_label' => $class, ...$limits, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
                }
                $this->roster->record($this->actor($r), $team ? 'team.updated' : 'team.created', 'season_team', $id, (int) $s->id);

                return $id;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            $this->roster->fail('duplicate_team', 'name');
        }

        return $this->success('saved', "/committee/teams/$id");
    }

    public function captain(Request $r, int $team): RedirectResponse
    {
        $d = $r->validate([
            'mode' => ['required', Rule::in(['new', 'existing'])],
            'full_name' => ['required_if:mode,new', 'prohibited_if:mode,existing', 'nullable', 'string', 'max:120'],
            'player_id' => ['required_if:mode,existing', 'prohibited_if:mode,new', 'nullable', 'integer', 'exists:users,id'],
            'password' => ['required_if:mode,new', 'prohibited_if:mode,existing', 'nullable', ...array_slice(AccountSecurity::rules(), 1)],
            'student_key' => ['prohibited'], 'school_email' => ['prohibited'],
        ]);
        $username = $this->roster->assignSeasonCaptain($team, $this->actor($r), $d['mode'] === 'existing' ? (int) $d['player_id'] : null, $d['full_name'] ?? null, $d['password'] ?? null);

        return $this->success('captain_assigned')->with('credential_issued', $username !== null)->with('credential_username', $username);
    }

    public function coach(Request $r, int $team): RedirectResponse
    {
        $d = $r->validate(['coach_id' => ['required', 'integer', 'exists:users,id']]);
        $this->roster->assignCoach($team, $this->actor($r), (int) $d['coach_id']);

        return $this->success('coach_assigned');
    }

    public function revoke(Request $r, int $team): RedirectResponse
    {
        $d = $r->validate(['kind' => ['required', Rule::in(['captain', 'coach'])]]);
        $this->roster->revokeAssignment($team, $this->actor($r), $d['kind']);

        return $this->success('assignment_revoked');
    }

    public function competitions(Request $r): Response
    {
        $f = $this->filters($r);
        $q = DB::table('competitions as c')->join('seasons as s', 's.id', '=', 'c.season_id')->select('c.*', 's.name as season_name');
        if ($r->filled('season')) {
            $q->where('c.season_id', $f['season']);
        }
        if ($r->filled('q')) {
            $q->where('c.name', 'like', '%'.$f['q'].'%');
        }

        return $this->page('competitions', ['rows' => $q->orderByDesc('c.id')->paginate(10)->withQueryString(), 'seasons' => $this->seasonOptions(), 'filters' => $f]);
    }

    public function competition(Request $r, int $competition): Response
    {
        $c = $this->roster->row('competitions', $competition);
        $c->deadline_local = Carbon::parse($c->registration_deadline, 'UTC')->setTimezone('Asia/Yangon')->format('Y-m-d\TH:i');
        $c->is_open = $this->roster->row('seasons', (int) $c->season_id)->status === 'registration' && in_array($c->status, ['draft', 'registration'], true) && now()->lt(Carbon::parse($c->registration_deadline, 'UTC'));
        $ws = app(CompetitionWorkspace::class);
        $tab = $r->routeIs('competition.entries') ? 'teams' : 'overview';
        $entries = $ws->entries($competition);
        $context = $ws->context($competition, $tab);
        $filter = $r->validate(['q' => 'nullable|string|max:100', 'status' => 'nullable|in:not_submitted,draft,submitted,approved,returned', 'accounts' => 'nullable|in:ready,missing']);
        $all = collect($entries);
        $filtered = $all->filter(function ($entry) use ($filter) {
            $status = $entry->latest->status ?? 'not_submitted';
            $query = trim($filter['q'] ?? '');

            return ($query === '' || str_contains(mb_strtolower($entry->display_name_snapshot.' '.$entry->class_label), mb_strtolower($query)))
                && (empty($filter['status']) || $status === $filter['status'])
                && (empty($filter['accounts']) || ($filter['accounts'] === 'ready' ? $entry->accounts_ready : ! $entry->accounts_ready));
        });
        $page = max(1, $r->integer('page', 1));
        $entryRows = new LengthAwarePaginator($filtered->forPage($page, 10)->values(), $filtered->count(), 10, $page, ['path' => "/committee/competitions/$competition/entries", 'query' => $r->query()]);
        $entryCounts = ['total' => $all->count(), 'approved' => $all->filter(fn ($e) => ($e->latest->status ?? null) === 'approved')->count(), 'awaiting' => $all->filter(fn ($e) => ($e->latest->status ?? null) === 'submitted')->count(), 'accounts' => $all->where('accounts_ready', true)->count()];
        $eligible = DB::table('season_teams as st')->join('teams as t', 't.id', '=', 'st.team_id')->where('st.season_id', $c->season_id)->where('t.type', 'internal')->where('st.status', 'active')->whereNotIn('st.id', DB::table('squads')->where('competition_id', $competition)->select('season_team_id'))->select('st.id', 'st.display_name_snapshot as name')->orderBy('name')->get()->filter(fn ($t) => $this->roster->eligibleTeamRoster((int) $t->id, $c) !== null)->values();

        return $this->page('competition', ['competition' => $c, 'seasons' => $this->seasonOptions(), 'entries' => $entries, 'eligible' => $eligible, 'workspace' => $context, 'entryRows' => $entryRows, 'entryCounts' => $entryCounts, 'entryFilters' => $filter]);
    }

    public function saveCompetition(Request $r, ?int $competition = null): RedirectResponse
    {
        $teamLimits = $this->roster->teamLimitsReady();
        $d = $r->validate(['season_id' => ['required', 'integer', 'exists:seasons,id'], 'name' => ['required', 'string', 'max:120'], 'registration_deadline' => ['required', 'date_format:Y-m-d\TH:i'], 'min_roster' => $teamLimits ? ['prohibited'] : ['required', 'integer', 'min:1', 'max:99'], 'max_roster' => $teamLimits ? ['prohibited'] : ['required', 'integer', 'gte:min_roster', 'max:99'], 'players_per_side' => $teamLimits ? ['required', 'integer', 'min:1', 'max:11'] : ['required', 'integer', 'min:1', 'lte:min_roster', 'max:11'], 'substitutes_limit' => ['required', 'integer', 'min:0', 'max:30']]);
        if ($teamLimits) {
            // Keep legacy columns for stored rule snapshots, but new competitions
            // only require enough players to start the match, not separate squad limits.
            $d['min_roster'] = (int) $d['players_per_side'];
            $d['max_roster'] = 99;
        }
        $deadline = Carbon::createFromFormat('Y-m-d\TH:i', $d['registration_deadline'], 'Asia/Yangon');
        if (! $deadline || $deadline->lessThanOrEqualTo(now())) {
            $this->roster->fail('deadline_future', 'registration_deadline');
        }
        if ((int) $d['players_per_side'] + (int) $d['substitutes_limit'] > (int) $d['max_roster']) {
            $this->roster->fail('invalid_limits', 'substitutes_limit');
        }
        $d['registration_deadline'] = $deadline->utc()->toDateTimeString();
        try {
            $id = DB::transaction(function () use ($d, $competition, $r, $deadline) {
                $s = $this->roster->row('seasons', (int) $d['season_id'], true);
                if ($s->status !== 'registration') {
                    $this->roster->fail('season_closed');
                }
                $local = $deadline->copy()->setTimezone('Asia/Yangon')->toDateString();
                if ($local < $s->starts_on || $local > $s->ends_on) {
                    $this->roster->fail('deadline_outside_season', 'registration_deadline');
                }
                if ($competition) {
                    $old = $this->roster->row('competitions', $competition, true);
                    $this->roster->open($old);
                    abort_unless((int) $old->season_id === (int) $s->id, 403);
                    $versions = DB::table('roster_versions as v')->join('squads as sq', 'sq.id', '=', 'v.squad_id')->where('sq.competition_id', $competition)->whereIn('v.status', ['submitted', 'approved'])->select('v.id', 'v.submitted_at')->get();
                    foreach ($versions as $v) {
                        $size = DB::table('roster_members')->where('roster_version_id', $v->id)->count();
                        if ($size < (int) $d['min_roster'] || $size > (int) $d['max_roster'] || $v->submitted_at >= $d['registration_deadline']) {
                            $this->roster->fail('rules_conflict');
                        }
                    }
                    DB::table('competitions')->where('id', $competition)->update([...$d, 'updated_at' => now()]);
                    $id = $competition;
                } else {
                    $id = (int) DB::table('competitions')->insertGetId([...$d, 'status' => 'draft', 'created_at' => now(), 'updated_at' => now()]);
                }
                $this->roster->record($this->actor($r), $competition ? 'competition.registration_updated' : 'competition.created', 'competition', $id, (int) $s->id);

                return $id;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            $this->roster->fail('duplicate_competition', 'name');
        }

        return $this->success('saved', "/committee/competitions/$id");
    }

    public function registerFromTeam(Request $r, int $team): RedirectResponse
    {
        $d = $r->validate(['competition_id' => ['required', 'integer', 'exists:competitions,id']]);
        $r->merge(['season_team_id' => $team]);

        return $this->register($r, (int) $d['competition_id']);
    }

    public function register(Request $r, int $competition): RedirectResponse
    {
        $d = $r->validate(['season_team_id' => ['required', 'integer', 'exists:season_teams,id']]);
        try {
            DB::transaction(function () use ($competition, $d, $r) {
                $c = $this->roster->row('competitions', $competition, true);
                $this->roster->open($c);
                $t = $this->roster->row('season_teams', (int) $d['season_team_id'], true);
                $base = $this->roster->row('teams', (int) $t->team_id);
                if ((int) $t->season_id !== (int) $c->season_id || $t->status !== 'active' || $base->type !== 'internal') {
                    $this->roster->fail('team_ineligible', 'season_team_id');
                }
                if (DB::table('squads')->where('season_team_id', $t->id)->where('competition_id', $competition)->exists()) {
                    $this->roster->fail('duplicate_entry', 'season_team_id');
                }
                $this->roster->enterTeam($t, $c, $this->actor($r));
            }, 3);
        } catch (UniqueConstraintViolationException) {
            $this->roster->fail('duplicate_entry', 'season_team_id');
        }

        return $this->success('registration_saved');
    }

    private function squad(int $id): stdClass
    {
        $s = DB::table('squads as sq')->join('season_teams as st', 'st.id', '=', 'sq.season_team_id')->leftJoin('competitions as c', 'c.id', '=', 'sq.competition_id')->join('seasons as se', 'se.id', '=', 'st.season_id')->where('sq.id', $id)->where('sq.context', 'internal')->select('sq.*', 'st.display_name_snapshot as team_name', 'st.class_label', 'se.name as season_name', 'se.status as season_status', 'st.season_id', 'se.ends_on', 'c.name as competition_name', 'c.registration_deadline', 'c.status as competition_status', 'c.min_roster', 'c.max_roster')->first();
        abort_unless($s !== null, 404);
        $s->team_roster = $s->competition_id === null;
        $s->deadline_local = $s->registration_deadline ? Carbon::parse($s->registration_deadline, 'UTC')->setTimezone('Asia/Yangon')->format('Y-m-d H:i') : null;
        if ($s->team_roster) {
            $s->competition_name = __('stage2.team_roster');
            $limits = $this->roster->teamLimits($this->roster->row('season_teams', (int) $s->season_team_id));
            $s->min_roster = $limits['min_roster'];
            $s->max_roster = $limits['max_roster'];
        }
        $s->is_open = $this->roster->teamRosterOpen($s);
        $s->latest = $this->roster->latest($id);

        return $s;
    }

    public function rosters(Request $r): Response
    {
        $f = $this->filters($r);
        $q = DB::table('squads as sq')->join('season_teams as st', 'st.id', '=', 'sq.season_team_id')->join('competitions as c', 'c.id', '=', 'sq.competition_id')->join('seasons as se', 'se.id', '=', 'st.season_id')->leftJoin('roster_versions as v', fn ($join) => $join->on('v.squad_id', '=', 'sq.id')->whereRaw('v.version_no=(select max(v2.version_no) from roster_versions v2 where v2.squad_id=sq.id)'))->select('sq.id', 'st.display_name_snapshot as team_name', 'se.name as season_name', 'c.name as competition_name', 'v.status', 'v.version_no', 'v.submitted_at', 'sq.current_roster_version_id');
        if ($r->filled('q')) {
            $q->where(fn ($x) => $x->where('st.display_name_snapshot', 'like', '%'.$f['q'].'%')->orWhere('c.name', 'like', '%'.$f['q'].'%'));
        }
        if ($r->filled('season')) {
            $q->where('st.season_id', $f['season']);
        }
        if ($r->filled('status')) {
            $q->where('v.status', $f['status']);
        }

        return $this->page('rosters', ['rows' => $q->orderByRaw("CASE WHEN v.status='submitted' THEN 0 ELSE 1 END")->orderByDesc('v.submitted_at')->orderBy('sq.id')->paginate(10)->withQueryString(), 'seasons' => $this->seasonOptions(), 'filters' => $f]);
    }

    public function reviewScoped(Request $r, int $competition, int $squad): Response
    {
        app(CompetitionWorkspace::class)->assertSquad($competition, $squad);

        return $this->review($r, $squad);
    }

    public function review(Request $r, int $squad): Response
    {
        $s = $this->squad($squad);
        $version = $r->integer('version') ?: $s->latest?->id;
        $v = $version ? DB::table('roster_versions')->where('squad_id', $squad)->where('id', $version)->first() : null;
        if ($version && ! $v) {
            abort(404);
        }

        $members = $v ? $this->members((int) $v->id) : collect();
        $eligible = $this->roster->eligiblePlayers($this->roster->row('season_teams', (int) $s->season_team_id), (int) $s->competition_id, $squad);

        return $this->page('review', ['workspace' => $s->competition_id ? app(CompetitionWorkspace::class)->context((int) $s->competition_id, 'teams') : null, 'squad' => $s, 'version' => $v, 'members' => $members, 'checks' => ['size' => $members->count() >= $s->min_roster && $members->count() <= $s->max_roster, 'jersey' => $members->pluck('jersey_number')->unique()->count() === $members->count(), 'eligible' => $members->isNotEmpty() && $members->every(fn ($m) => $m->class_label === $s->class_label && $eligible->contains('id', $m->player_id))], 'versions' => DB::table('roster_versions')->where('squad_id', $squad)->orderByDesc('version_no')->get()]);
    }

    /** @return Collection<int,stdClass> */
    private function members(int $v)
    {
        return DB::table('roster_members as m')->join('player_profiles as p', 'p.id', '=', 'm.player_id')->leftJoin('users as u', 'u.id', '=', 'p.user_id')
            ->where('m.roster_version_id', $v)->orderBy('m.jersey_number')
            ->select('m.id', 'm.player_id', 'm.display_name_snapshot as full_name', 'm.class_label_snapshot as class_label',
                'm.jersey_number', 'm.position', 'p.user_id', 'u.username')
            ->selectRaw('CASE WHEN p.user_id IS NULL AND NOT EXISTS (SELECT 1 FROM roster_members other JOIN roster_versions ov ON ov.id=other.roster_version_id JOIN roster_versions cv ON cv.id=m.roster_version_id WHERE other.player_id = p.id AND (ov.squad_id != cv.squad_id OR ov.status IN (\'approved\',\'superseded\'))) THEN 1 ELSE 0 END as can_edit_name')
            ->get();
    }

    public function decideScoped(Request $r, int $competition, int $squad): RedirectResponse
    {
        app(CompetitionWorkspace::class)->assertSquad($competition, $squad);
        $this->decide($r, $squad);

        return redirect("/committee/competitions/$competition/rosters/$squad")->with('message', $r->input('decision') === 'approve' ? __('stage2.roster_approved') : __('stage2.roster_returned'));
    }

    public function batchAccountsScoped(Request $r, int $competition, int $squad): JsonResponse
    {
        app(CompetitionWorkspace::class)->assertSquad($competition, $squad);

        return $this->batchAccounts($r, $squad);
    }

    public function publishScoped(Request $r, int $competition, int $squad): RedirectResponse
    {
        app(CompetitionWorkspace::class)->assertSquad($competition, $squad);

        return $this->publish($r, $squad);
    }

    public function decide(Request $r, int $squad): RedirectResponse
    {
        $d = $r->validate(['version_id' => ['required', 'integer'], 'decision' => ['required', Rule::in(['approve', 'return'])], 'reason' => ['required_if:decision,return', 'nullable', 'string', 'max:1000']]);
        $this->roster->decide($squad, $this->actor($r), (int) $d['version_id'], $d['decision'], $d['reason'] ?? null);

        return $this->success($d['decision'] === 'approve' ? 'roster_approved' : 'roster_returned', "/committee/rosters/$squad");
    }

    public function accountsScoped(Request $r, int $competition, int $squad): Response
    {
        app(CompetitionWorkspace::class)->assertSquad($competition, $squad);
        $r->attributes->set('competition_workspace_id', $competition);
        $r->merge(['squad' => $squad, 'season' => null]);

        return $this->accounts($r);
    }

    public function accounts(Request $r): Response
    {
        $selected = $r->validate(['squad' => ['nullable', 'integer', 'exists:squads,id'], 'season' => ['nullable', 'integer', 'exists:seasons,id'], 'status' => ['nullable', Rule::in(['active', 'inactive', 'password_change_required', 'archived', 'not_issued'])], 'q' => ['nullable', 'string', 'max:100']]);
        $scope = $r->attributes->get('competition_workspace_id');
        $choicesQuery = DB::table('squads as sq')->join('season_teams as st', 'st.id', '=', 'sq.season_team_id')->leftJoin('competitions as c', 'c.id', '=', 'sq.competition_id')->join('seasons as se', 'se.id', '=', 'st.season_id')->whereNotNull('sq.current_roster_version_id');
        if ($scope === null) {
            $choicesQuery->whereNull('sq.competition_id');
        }
        if ($r->filled('season')) {
            $choicesQuery->where('st.season_id', $selected['season']);
        }
        if ($scope !== null) {
            $choicesQuery->where('sq.competition_id', (int) $scope);
        } $choices = $choicesQuery->orderByRaw("CASE WHEN se.status='registration' THEN 0 ELSE 1 END")->orderByDesc('se.starts_on')->orderBy('st.display_name_snapshot')->get(['sq.id', 'st.display_name_snapshot as name', 'c.name as competition_name']);
        $requested = (int) ($selected['squad'] ?? 0);
        if ($scope === null && $requested && ! $choices->contains('id', $requested)) {
            $legacy = DB::table('squads')->where('id', $requested)->first();
            $requested = $legacy ? (int) ($this->roster->teamRoster((int) $legacy->season_team_id)->id ?? 0) : 0;
            abort_unless($requested && $choices->contains('id', $requested), 404);
        }
        $id = $choices->contains('id', $requested) ? $requested : $choices->first()?->id;
        if ($scope !== null && (int) $id !== (int) $selected['squad']) {
            abort(404);
        } $s = $id ? $this->squad((int) $id) : null;
        if ($s && ! $s->current_roster_version_id) {
            abort(404);
        }
        $query = DB::table('roster_members as m')->join('player_profiles as p', 'p.id', '=', 'm.player_id')->leftJoin('users as u', 'u.id', '=', 'p.user_id')->where('m.roster_version_id', $s->current_roster_version_id ?? 0)->select('p.id', 'm.display_name_snapshot as name', 'p.user_id', 'u.username', 'u.must_change_password', 'u.is_active', 'u.archived_at', 'm.jersey_number');
        if ($r->filled('q')) {
            $query->where(fn ($q) => $q->where('m.display_name_snapshot', 'like', '%'.$selected['q'].'%')->orWhere('u.username', 'like', '%'.$selected['q'].'%'));
        }

        if ($r->filled('status')) {
            match ($selected['status']) {
                'active' => $query->where('u.is_active', true)->where('u.must_change_password', false)->whereNull('u.archived_at'),
                'inactive' => $query->where('u.is_active', false)->whereNull('u.archived_at'),
                'password_change_required' => $query->where('u.is_active', true)->where('u.must_change_password', true)->whereNull('u.archived_at'),
                'archived' => $query->whereNotNull('u.archived_at'),
                'not_issued' => $query->whereNull('p.user_id'),
                default => abort(422),
            };
        }

        return $this->page('accounts', ['workspace' => $scope !== null ? app(CompetitionWorkspace::class)->context((int) $scope, 'teams') : null, 'seasons' => $this->seasonOptions(), 'squads' => $choices, 'squad' => $s, 'version' => $s?->current_roster_version_id ? $this->roster->row('roster_versions', (int) $s->current_roster_version_id) : null, 'members' => $s?->current_roster_version_id ? $this->members((int) $s->current_roster_version_id) : [], 'filters' => $selected, 'print_rows' => (clone $query)->whereNotNull('p.user_id')->orderBy('m.jersey_number')->get(), 'rows' => $query->orderBy('m.jersey_number')->paginate(10)->withQueryString()]);
    }

    public function batchAccounts(Request $r, int $squad): JsonResponse
    {
        $d = $r->validate(['version_id' => ['required', 'integer']]);
        $rows = $this->roster->provisionBatch($squad, $this->actor($r), (int) $d['version_id']);

        return response()->json(['accounts' => $rows], 201, ['Cache-Control' => 'no-store, private']);
    }

    public function playerStatus(Request $r, int $player): RedirectResponse
    {
        $d = $r->validate(['is_active' => ['required', 'boolean']]);
        DB::transaction(function () use ($r, $player, $d) {
            $u = $this->managedPlayer($player);
            if ($u->is_active === (bool) $d['is_active']) {
                return;
            }
            $security = app(AccountSecurity::class);
            $before = $security->state($u);
            $u->is_active = (bool) $d['is_active'];
            $security->revoke($u);
            $security->audit($this->actor($r), $u, 'player.status_updated', $before, $security->state($u));
        }, 3);

        return back()->with('message', __('football.status_updated'));
    }

    public function playerReset(Request $r, int $player): RedirectResponse
    {
        $d = $r->validate(['password' => AccountSecurity::rules()]);
        DB::transaction(function () use ($r, $player, $d) {
            $u = $this->managedPlayer($player);
            if (Hash::check($d['password'], $u->password)) {
                $this->roster->fail('same_password', 'password');
            }
            $security = app(AccountSecurity::class);
            $before = $security->state($u);
            $u->password = $d['password'];
            $u->must_change_password = true;
            $security->revoke($u);
            $security->audit($this->actor($r), $u, 'player.password_reset', $before, $security->state($u));
        }, 3);

        $username = User::whereKey($this->roster->row('player_profiles', $player)->user_id)->value('username');

        return back()->with('message', __('football.password_reset'))->with('credential_issued', true)->with('credential_username', $username);
    }

    private function managedPlayer(int $id): User
    {
        $p = $this->roster->row('player_profiles', $id, true);
        abort_unless($p->user_id !== null, 404);
        $user = User::lockForUpdate()->findOrFail((int) $p->user_id);
        abort_unless($user->role === 'player' && $user->season_id === (int) $p->season_id, 403);
        if (! $user->seasonAccessAllowed()) {
            $this->roster->fail('season_closed');
        }

        return $user;
    }

    public function publish(Request $r, int $squad): RedirectResponse
    {
        $d = $r->validate(['version_id' => ['required', 'integer']]);
        $this->roster->publish($squad, $this->actor($r), (int) $d['version_id']);

        return $this->success('roster_published');
    }

    public function myRosters(Request $r): Response
    {
        $actor = $this->actor($r);
        $ids = DB::table('squads as sq')->join('team_assignments as ta', 'ta.season_team_id', '=', 'sq.season_team_id')->where('ta.user_id', $actor->id)->where('ta.kind', 'captain')->where('ta.active_slot', 1)->where('sq.context', 'internal')->whereNull('sq.competition_id')->pluck('sq.id');

        return $this->page('my_rosters', ['rows' => $ids->map(fn ($id) => $this->squad((int) $id))]);
    }

    public function myRoster(Request $r, int $squad): Response
    {
        $s = $this->squad($squad);
        $this->roster->captain($this->actor($r), $s);

        return $this->page('my_roster', ['squad' => $s, 'members' => $s->latest ? $this->members((int) $s->latest->id) : [], 'eligible_players' => $s->is_open ? $this->roster->eligiblePlayers($this->roster->row('season_teams', (int) $s->season_team_id), (int) $s->competition_id, $squad) : []]);
    }

    public function saveRoster(Request $r, int $squad): RedirectResponse
    {
        $s = $this->squad($squad);
        $actor = $this->actor($r);
        $this->roster->captain($actor, $s);
        $d = $r->validate(['version_id' => ['nullable', 'integer'], 'revision' => ['nullable', 'integer'], 'submit' => ['required', 'boolean'], 'start_revision' => ['sometimes', 'boolean'], 'members' => ['present', 'array', 'max:99'], 'members.*.player_id' => ['nullable', 'integer', 'exists:player_profiles,id'], 'members.*.student_key' => ['prohibited'], 'members.*.school_email' => ['prohibited'], 'members.*.full_name' => ['required', 'string', 'max:120'], 'members.*.jersey_number' => ['required', 'integer', 'min:0', 'max:99'], 'members.*.position' => ['present', 'nullable', Rule::in(FootballRoster::POSITIONS)]]);
        $members = array_map(fn ($m) => [...$m, 'position' => $m['position'] ?? ''], array_values($d['members']));
        $this->roster->saveRoster($squad, $actor, $members, isset($d['version_id']) ? (int) $d['version_id'] : null, isset($d['revision']) ? (int) $d['revision'] : null, (bool) $d['submit'], (bool) ($d['start_revision'] ?? false));

        return $this->success(($d['start_revision'] ?? false) ? 'revision_started' : ($d['submit'] ? 'roster_submitted' : 'draft_saved'), "/my/rosters/$squad");
    }

    public function myTeams(Request $r): Response
    {
        $actor = $this->actor($r);
        $assignmentIds = DB::table('team_assignments')->where('user_id', $actor->id)->where('active_slot', 1)->where('kind', $actor->role === 'coach' ? 'coach' : 'captain')->pluck('season_team_id');
        $membershipIds = DB::table('roster_members as m')->join('player_profiles as p', 'p.id', '=', 'm.player_id')->join('squads as sq', 'sq.current_roster_version_id', '=', 'm.roster_version_id')->where('p.user_id', $actor->id)->pluck('sq.season_team_id');
        $allowed = $assignmentIds->merge($membershipIds)->unique()->values();
        $teams = DB::table('season_teams as st')->join('seasons as s', 's.id', '=', 'st.season_id')->whereIn('st.id', $allowed)->where('st.season_id', $actor->season_id)->select('st.id', 'st.display_name_snapshot as name', 'st.class_label', 's.name as season_name')->orderByDesc('st.season_id')->get();
        $teamId = $r->integer('team') ?: $teams->first()?->id;
        if ($teamId && ! $teams->contains('id', $teamId)) {
            abort(403);
        }
        $team = $teamId ? $teams->firstWhere('id', $teamId) : null;
        $squads = [];
        if ($team) {
            $squads = DB::table('squads as sq')->leftJoin('competitions as c', 'c.id', '=', 'sq.competition_id')->where('sq.season_team_id', $teamId)->when($this->roster->teamRoster((int) $teamId), fn ($q) => $q->whereNull('sq.competition_id'))->select('sq.id', 'c.name', 'sq.current_roster_version_id', 'sq.published_roster_version_id')->get()->map(function ($s) use ($actor, $teamId) {
                $s->name ??= __('stage2.team_roster');
                $s->is_captain = $actor->role === 'player' && DB::table('team_assignments')->where('season_team_id', $teamId)->where('user_id', $actor->id)->where('kind', 'captain')->where('active_slot', 1)->exists();
                $own = $s->current_roster_version_id ? DB::table('roster_members as m')->join('player_profiles as p', 'p.id', '=', 'm.player_id')->where('m.roster_version_id', $s->current_roster_version_id)->where('p.user_id', $actor->id)->select('m.jersey_number', 'm.position')->first() : null;
                $s->own = $own;
                $assigned = $s->is_captain;
                $s->status = $s->current_roster_version_id ? 'approved' : 'not_submitted';
                if ($actor->role === 'coach') {
                    $s->status = 'published';
                    $s->members = $s->current_roster_version_id ? DB::table('roster_members as m')->join('player_profiles as p', 'p.id', '=', 'm.player_id')->where('m.roster_version_id', $s->current_roster_version_id)->where('m.public_publishable', true)->where('p.publication_allowed', true)->orderBy('m.jersey_number')->get(['m.display_name_snapshot as name', 'm.jersey_number', 'm.position']) : [];
                } else {
                    $s->members = ($own || $assigned) && $s->current_roster_version_id ? DB::table('roster_members')->where('roster_version_id', $s->current_roster_version_id)->orderBy('jersey_number')->get(['display_name_snapshot as name', 'jersey_number', 'position']) : [];
                }

                return $s;
            })->filter(fn ($s) => $s->own || $s->is_captain || ($actor->role === 'coach' && $s->current_roster_version_id))->values()->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'own' => $s->own, 'is_captain' => $s->is_captain, 'status' => $s->status, 'members' => $s->members]);
            foreach (['captain', 'coach'] as $kind) {
                $team->{$kind} = DB::table('team_assignments as a')->join('users as u', 'u.id', '=', 'a.user_id')->where('a.season_team_id', $teamId)->where('a.kind', $kind)->where('a.active_slot', 1)->select('u.name')->first();
            }
        }

        return $this->page('my_team', ['teams' => $teams, 'team' => $team, 'squads' => $squads]);
    }

    public function publicRoster(int $squad): Response
    {
        $s = DB::table('squads as sq')->join('season_teams as st', 'st.id', '=', 'sq.season_team_id')->join('competitions as c', 'c.id', '=', 'sq.competition_id')->join('roster_versions as v', 'v.id', '=', 'sq.published_roster_version_id')->where('sq.id', $squad)->whereColumn('v.squad_id', 'sq.id')->whereNotNull('v.published_at')->select('st.display_name_snapshot as team_name', 'c.name as competition_name', 'v.id as version_id')->first();
        abort_unless($s !== null, 404);

        return Inertia::render('PublicRoster', ['stageCopy' => trans('stage2'), 'teamName' => $s->team_name, 'competitionName' => $s->competition_name, 'players' => DB::table('roster_members as m')->join('player_profiles as p', 'p.id', '=', 'm.player_id')->where('m.roster_version_id', $s->version_id)->where('m.public_publishable', true)->where('p.publication_allowed', true)->orderBy('m.jersey_number')->get(['m.display_name_snapshot as name', 'm.jersey_number', 'm.position'])]);
    }

    public function publicRosters(): Response
    {
        return Inertia::render('PublicRosters', ['stageCopy' => trans('stage2'), 'rows' => DB::table('squads as sq')->join('season_teams as st', 'st.id', '=', 'sq.season_team_id')->join('competitions as c', 'c.id', '=', 'sq.competition_id')->join('roster_versions as v', 'v.id', '=', 'sq.published_roster_version_id')->whereColumn('v.squad_id', 'sq.id')->whereNotNull('v.published_at')->select('sq.id', 'st.display_name_snapshot as team_name', 'c.name as competition_name')->orderBy('st.display_name_snapshot')->paginate(10)]);
    }
}
