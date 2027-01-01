<?php

namespace App\Http\Controllers;

use App\Services\CompetitionWorkspace;
use App\Services\FootballRoster;
use App\Services\MatchResults;
use App\Services\MatchSchedule;
use App\Services\NoticeCenter;
use App\Services\PublicLineups;
use App\Services\Training;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class FixtureController extends Controller
{
    public function __construct(private MatchSchedule $matches, private FootballRoster $roster) {}

    public function index(Request $r, ?int $competitionId = null): Response|RedirectResponse
    {
        $id = $competitionId ?? $r->integer('competition');
        if (! $id) {
            return redirect('/committee/competitions');
        }
        $competition = DB::table('competitions as c')->join('seasons as s', 's.id', '=', 'c.season_id')->where('c.id', $id)->first(['c.id', 'c.name', 'c.status', 's.name as season']);
        abort_unless($competition !== null, 404);
        $competitions = [$competition];
        $fixtures = DB::table('fixtures')->where('competition_id', $id)->whereNull('superseded_at')->orderBy('source_index')->get();
        $views = $this->matches->fixtureViews($fixtures);
        $lineupCounts = DB::table('match_lineups as l')->join('fixtures as f', 'f.id', '=', 'l.fixture_id')
            ->whereIn('f.id', $fixtures->pluck('id'))->where('l.status', 'submitted')
            ->where(fn ($q) => $q->whereColumn('l.squad_id', 'f.home_squad_id')->orWhereColumn('l.squad_id', 'f.away_squad_id'))
            ->groupBy('l.fixture_id')->select('l.fixture_id')->selectRaw('COUNT(*) as total')->pluck('total', 'fixture_id');
        $rows = $fixtures->map(function ($f) use ($views, $lineupCounts) {
            $view = $views[$f->id];
            $view['lineup_count'] = $f->published_at && $f->home_squad_id && $f->away_squad_id ? (int) ($lineupCounts[$f->id] ?? 0) : null;

            return $view;
        });
        $counts = ['total' => $rows->count(), 'ready' => $rows->filter(fn ($f) => $f['ready'])->count(), 'unscheduled' => $rows->filter(fn ($f) => ! $f['published'] && ! $f['ready'])->count(), 'pending' => $rows->where('pending', true)->count()];
        $ready = $rows->filter(fn ($f) => $f['ready'])->values();
        $phase = (string) $r->query('phase', '');
        $status = (string) $r->query('status', '');
        $search = trim((string) $r->query('search', ''));
        $phases = $rows->unique('phase_key')->map(fn ($f) => ['key' => $f['phase_key'], 'label' => $f['phase']])->values();
        $filtered = $rows->filter(fn ($f) => (! $phase || $f['phase_key'] === $phase) && (! $search || str_contains(mb_strtolower($f['home'].' '.$f['away'].' '.$f['phase'].' '.$f['venue']), mb_strtolower($search))) && match ($status) {
            'ready' => $f['ready'],'unscheduled' => ! $f['published'] && ! $f['ready'],'published' => $f['published'],'pending' => $f['pending'],default => true
        });
        $page = min(max(1, (int) $r->query('page', 1)), max(1, (int) ceil($filtered->count() / 10)));
        $pagination = new LengthAwarePaginator($filtered->forPage($page, 10)->values(), $filtered->count(), 10, $page, ['path' => '/committee/competitions/'.$id.'/fixtures', 'query' => $r->except('competition')]);
        $source = $this->matches->source($this->roster->row('competitions', $id));

        return Inertia::render('workspace/Fixtures', ['competitionWorkspace' => app(CompetitionWorkspace::class)->context($id, 'fixtures'), 'competitions' => $competitions, 'competition' => $competition, 'counts' => $counts, 'rows' => $pagination, 'ready' => $ready, 'phases' => $phases, 'filters' => ['search' => $search, 'phase' => $phase, 'status' => $status], 'canPrepare' => $source !== null && $rows->isEmpty() && in_array($competition->status, ['drawn', 'rules_published'], true), 'my' => false]);
    }

    public function prepare(Request $r, int $competition): RedirectResponse
    {
        $c = $this->roster->row('competitions', $competition);
        abort_unless(in_array($c->status, ['drawn', 'rules_published'], true) && ! $c->archived_at, 403);
        $this->matches->materialize($competition);

        return redirect(app(CompetitionWorkspace::class)->contextualUrl('/committee/competitions/'.$competition.'/fixtures', $r));
    }

    public function showScoped(Request $r, int $competition, int $fixture): Response
    {
        app(CompetitionWorkspace::class)->assertFixture($competition, $fixture);

        return $this->show($r, $fixture);
    }

    public function saveScoped(Request $r, int $competition, int $fixture): RedirectResponse
    {
        app(CompetitionWorkspace::class)->assertFixture($competition, $fixture);
        $this->save($r, $fixture);

        return redirect(app(CompetitionWorkspace::class)->contextualUrl("/committee/competitions/$competition/fixtures/$fixture", $r))->with('message', __('stage4.saved'));
    }

    public function show(Request $r, int $fixture): Response
    {
        $f = $this->roster->row('fixtures', $fixture);
        $my = $r->user()->role !== 'committee';
        $squads = array_values(array_filter([(int) $f->home_squad_id, (int) $f->away_squad_id]));
        if ($my) {
            abort_unless($f->published_at && ! $f->superseded_at, 404);
            $squads = array_values(array_intersect($squads, $this->matches->ownSquads($r->user())));
            abort_unless(count($squads) > 0, 403);
        }
        $competition = $this->roster->row('competitions', (int) $f->competition_id);
        $lineups = array_map(fn ($sq) => $this->matches->lineupView($f, $sq, $r->user()), $squads);
        $history = DB::table('fixture_schedule_versions')->where('fixture_id', $fixture)->orderByDesc('revision')->get(['revision', 'kickoff_at', 'venue', 'reason', 'published_at'])->map(fn ($v) => ['revision' => $v->revision, 'kickoff' => Carbon::parse($v->kickoff_at, 'UTC')->timezone('Asia/Yangon')->format('Y-m-d\TH:i'), 'venue' => $v->venue, 'reason' => $v->reason]);

        return Inertia::render('workspace/FixtureDetail', ['fixture' => array_merge($this->matches->fixtureView($f), array_intersect_key(app(MatchResults::class)->view($f), array_flip(['live_home', 'live_away', 'official', 'official_revision']))), 'competition' => ['id' => $competition->id, 'name' => $competition->name], 'lineups' => $lineups, 'publicLineups' => ! $my ? app(PublicLineups::class)->committeeView($f) : null, 'history' => $history, 'my' => $my, 'competitionWorkspace' => ! $my ? app(CompetitionWorkspace::class)->context((int) $f->competition_id, 'fixtures') : null, 'editing' => ! $my && $r->routeIs('fixtures.edit', 'competition.fixtures.edit'), 'scheduleBounds' => ! $my ? $this->matches->scheduleBounds($f) : null]);
    }

    public function publicLineups(Request $r, int $competition, int $fixture): RedirectResponse
    {
        $data = $r->validate(['publish' => 'required|boolean']);
        app(PublicLineups::class)->change($competition, $fixture, $r->user(), (bool) $data['publish']);

        return redirect(app(CompetitionWorkspace::class)->contextualUrl("/committee/competitions/$competition/fixtures/$fixture", $r))
            ->with('message', __('stage4.'.($data['publish'] ? 'public_lineups_published' : 'public_lineups_hidden')));
    }

    public function save(Request $r, int $fixture): RedirectResponse
    {
        $data = $r->validate(['kickoff' => 'required|date_format:Y-m-d\TH:i', 'venue' => 'required|string|max:160', 'revision' => 'required|integer|min:0', 'reason' => 'nullable|string|max:1000']);
        $this->matches->schedule($fixture, $r->user(), $data['kickoff'], $data['venue'], (int) $data['revision'], $data['reason'] ?? null);

        return redirect('/committee/fixtures/'.$fixture)->with('message', __('stage4.saved'));
    }

    public function publish(Request $r, int $competition): RedirectResponse
    {
        $data = $r->validate(['expected' => 'present|array|list', 'expected.*.id' => 'required|integer|distinct', 'expected.*.revision' => 'required|integer|min:0']);
        $this->matches->publish($competition, $r->user(), $data['expected']);

        return redirect(app(CompetitionWorkspace::class)->contextualUrl('/committee/competitions/'.$competition.'/fixtures', $r))->with('message', __('stage4.schedule_published'));
    }

    public function my(Request $r): Response
    {
        $squads = $this->matches->ownSquads($r->user());
        $query = DB::table('fixtures')->whereNotNull('published_at')->whereNull('superseded_at')->where(fn ($q) => $q->whereIn('home_squad_id', $squads)->orWhereIn('away_squad_id', $squads))->orderByRaw('CASE WHEN kickoff_at >= UTC_TIMESTAMP() THEN 0 ELSE 1 END')->orderBy('kickoff_at');
        $rows = $query->paginate(10)->through(fn ($f) => array_merge($this->matches->fixtureView($f), array_intersect_key(app(MatchResults::class)->view($f), array_flip(['live_home', 'live_away', 'official', 'official_revision']))));

        return Inertia::render('workspace/Fixtures', ['my' => true, 'rows' => $rows, 'competitions' => [], 'competition' => null, 'counts' => [], 'ready' => [], 'phases' => [], 'filters' => [], 'canPrepare' => false]);
    }

    public function lineup(Request $r, int $fixture, int $squad): RedirectResponse
    {
        $data = $r->validate(['revision' => 'required|integer|min:0', 'submit_lineup' => 'required|boolean', 'selection' => 'present|array|list', 'selection.*.member_id' => 'required|integer|distinct', 'selection.*.selection' => 'required|in:starting,substitute']);
        $this->matches->saveLineup($fixture, $squad, $r->user(), $data);

        return redirect("/my/matches/$fixture")->with('message', __('stage4.'.($data['submit_lineup'] ? 'lineup_submitted' : 'saved')));
    }

    public function dashboard(Request $r): Response
    {
        $u = $r->user();
        $upcoming = null;
        $upcomingAction = 'view';
        $recentMatches = [];
        $notifications = [];
        if (in_array($u->role, ['player', 'coach'], true)) {
            $squads = $this->matches->ownSquads($u);
            $upcomingRows = DB::table('fixtures')->whereNotNull('published_at')->whereNull('superseded_at')->where('kickoff_at', '>', now())->where(fn ($q) => $q->whereIn('home_squad_id', $squads)->orWhereIn('away_squad_id', $squads))->orderBy('kickoff_at')->limit(3)->get();
            $f = $upcomingRows->first();
            $recentMatches = $upcomingRows->map(fn ($row) => $this->matches->fixtureView($row));
            $upcoming = $f ? $this->matches->fixtureView($f) : null;
            if ($f && $f->home_squad_id && $f->away_squad_id) {
                foreach (array_intersect($squads, [(int) $f->home_squad_id, (int) $f->away_squad_id]) as $sq) {
                    if ($this->matches->manages($u, $sq)) {
                        $line = DB::table('match_lineups')->where('fixture_id', $f->id)->where('squad_id', $sq)->value('status');
                        $upcomingAction = $line === 'submitted' ? 'open_lineup' : 'prepare_lineup';
                    }
                }
            }
            $notifications = DB::table('notifications')->where('recipient_id', $u->id)->where('source_type', 'fixture')->whereNull('superseded_at')->latest('created_at')->limit(5)->get(['id', 'source_id', 'title_key', 'target_ref', 'created_at', 'read_at'])->map(function ($n) use ($squads) {
                $f = $this->roster->row('fixtures', (int) $n->source_id);
                if (! $f->published_at || $f->superseded_at || ($n->title_key !== 'stage5.participant_removed' && ! array_intersect($squads, [(int) $f->home_squad_id, (int) $f->away_squad_id]))) {
                    return null;
                }
                $v = $this->matches->fixtureView($f);

                return ['id' => $n->id, 'title' => __($n->title_key), 'target' => $n->target_ref, 'read' => (bool) $n->read_at, 'context' => $n->title_key === 'stage5.participant_removed' ? $v['competition_name'].' · M'.$v['number'] : $v['home'].' vs '.$v['away'], 'kickoff' => $v['kickoff'], 'when' => Carbon::parse($n->created_at, 'UTC')->timezone('Asia/Yangon')->format('Y-m-d H:i')];
            })->filter()->values();
        }

        if (in_array($u->role, ['player', 'coach'], true)) {
            $training = app(Training::class);
            $allowed = array_column($training->teams($u), 'id');
            $trainingNotices = DB::table('notifications as n')->join('training_sessions as ts', 'ts.id', '=', 'n.source_id')->where('n.recipient_id', $u->id)->where('n.source_type', 'training')->whereNull('n.superseded_at')->whereIn('ts.season_team_id', $allowed)->latest('n.created_at')->limit(5)->get(['n.id', 'n.title_key', 'n.target_ref', 'n.created_at', 'n.read_at', 'ts.title'])->map(fn ($n) => ['id' => $n->id, 'title' => __($n->title_key), 'target' => $n->target_ref, 'read' => (bool) $n->read_at, 'context' => $n->title, 'kickoff' => null, 'when' => Carbon::parse($n->created_at, 'UTC')->timezone('Asia/Yangon')->format('Y-m-d H:i'), 'source' => 'training']);
            $notifications = collect($notifications)->merge($trainingNotices)->sortByDesc('when')->take(5)->values();
        }

        return Inertia::render('workspace/Dashboard', ['upcoming' => $upcoming, 'upcomingAction' => $upcomingAction, 'recentMatches' => $recentMatches, 'matchNotices' => $notifications]);
    }

    public function readNotice(Request $r, int $notice): RedirectResponse
    {
        $n = DB::table('notifications')->where('recipient_id', $r->user()->id)->where('source_type', 'fixture')->whereNull('superseded_at')->where('id', $notice)->first();
        abort_unless($n !== null, 404);
        $f = $this->roster->row('fixtures', (int) $n->source_id);
        $squads = $this->matches->ownSquads($r->user());
        abort_unless($f->published_at && ! $f->superseded_at && ($n->title_key === 'stage5.participant_removed' || array_intersect($squads, [(int) $f->home_squad_id, (int) $f->away_squad_id])), 403);
        app(NoticeCenter::class)->mark($r->user(), $notice);

        return redirect($n->title_key === 'stage5.participant_removed' ? '/my/matches' : '/my/matches/'.$f->id);
    }
}
