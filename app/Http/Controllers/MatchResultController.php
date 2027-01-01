<?php

namespace App\Http\Controllers;

use App\Services\CompetitionWorkspace;
use App\Services\FootballRoster;
use App\Services\MatchResults;
use App\Services\MatchSchedule;
use App\Services\ResultProgression;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class MatchResultController extends Controller
{
    public function __construct(private MatchResults $results, private ResultProgression $progression, private FootballRoster $roster, private CompetitionWorkspace $workspace, private MatchSchedule $schedule) {}

    public function index(Request $r, int $competition): Response
    {
        $c = $this->roster->row('competitions', $competition);
        $rows = collect($this->results->views($c, $this->progression->fixtures($competition)));
        $filter = $r->query('status', '');
        $search = trim((string) $r->query('search', ''));
        $phase = (string) $r->query('phase', '');
        $phases = $rows->unique('phase_key')->map(fn ($f) => ['key' => $f['phase_key'], 'label' => $f['phase']])->values();
        $rows = $rows->sortBy(fn ($f) => match ($f['status']) {
            'live' => 0,'awaiting_result' => 1,'finalized' => 2,default => 3
        })->values();
        $filtered = $rows->filter(fn ($f) => (! $filter || ($filter === 'pending' ? $f['pending'] : ($filter === 'unpublished' ? ! $f['published'] : $f['status'] === $filter))) && (! $phase || $f['phase_key'] === $phase) && (! $search || str_contains(mb_strtolower($f['home'].' '.$f['away'].' M'.str_pad((string) $f['number'], 2, '0', STR_PAD_LEFT)), mb_strtolower($search))));
        $page = min(max(1, $r->integer('page', 1)), max(1, (int) ceil($filtered->count() / 10)));

        return Inertia::render('workspace/Results', ['competitionWorkspace' => $this->workspace->context($competition, 'results'), 'rows' => new LengthAwarePaginator($filtered->forPage($page, 10)->values(), $filtered->count(), 10, $page, ['path' => "/committee/competitions/$competition/results", 'query' => $r->query()]), 'counts' => ['total' => $rows->count(), 'pending' => $rows->where('pending', true)->count(), 'live' => $rows->where('status', 'live')->count(), 'awaiting_result' => $rows->where('status', 'awaiting_result')->count(), 'finalized' => $rows->where('status', 'finalized')->count()], 'projection' => $this->progression->calculate($competition), 'filter' => $filter, 'search' => $search, 'phase' => $phase, 'phases' => $phases, 'writable' => $this->results->writable($c)]);
    }

    public function show(Request $r, int $competition, int $fixture): Response
    {
        $this->workspace->assertFixture($competition, $fixture);
        $f = $this->roster->row('fixtures', $fixture);
        $source = $this->schedule->source($this->roster->row('competitions', $competition));

        return Inertia::render('workspace/ResultDetail', ['competitionWorkspace' => $this->workspace->context($competition, 'results'), 'fixture' => $this->results->view($f), 'teams' => $this->results->eligible($f), 'report' => $this->progression->report($f), 'draft' => $f->report_draft ? json_decode($f->report_draft, true) : null, 'rules' => $source['rules'] ?? [], 'kind' => json_decode($f->source, true)['kind'], 'history' => DB::table('match_result_versions')->where('fixture_id', $fixture)->orderByDesc('revision')->get(['revision', 'reason', 'finalized_at', 'report'])->map(fn ($v) => ['revision' => $v->revision, 'reason' => $v->reason, 'time' => $v->finalized_at, 'score' => array_intersect_key(json_decode($v->report, true), array_flip(['home', 'away', 'penalty_home', 'penalty_away']))])]);
    }

    /** @return array<string,mixed> */
    private function validateReport(Request $r): array
    {
        return $r->validate(['revision' => 'required|integer|min:0', 'home' => 'required|integer|min:0|max:999', 'away' => 'required|integer|min:0|max:999', 'penalty_home' => 'nullable|integer|min:0|max:999', 'penalty_away' => 'nullable|integer|min:0|max:999', 'unknown_home' => 'required|integer|min:0|max:999', 'unknown_away' => 'required|integer|min:0|max:999', 'unknown_reason' => 'nullable|string|max:1000', 'reference' => 'nullable|string|max:160', 'reason' => 'nullable|string|max:1000', 'confirmed' => 'nullable|boolean', 'players' => 'present|array|list', 'players.*.id' => 'required|integer|distinct', 'players.*.participation' => 'required|in:none,starting,substitute', 'players.*.goals' => 'required|integer|min:0|max:999', 'players.*.own_goals' => 'required|integer|min:0|max:999', 'players.*.yellow' => 'required|integer|min:0|max:2', 'players.*.red' => 'required|integer|min:0|max:1']);
    }

    public function act(Request $r, int $competition, int $fixture, string $action): RedirectResponse
    {
        $this->workspace->assertFixture($competition, $fixture);
        $data = in_array($action, ['draft', 'finalize', 'correct'], true) ? $this->validateReport($r) : $r->validate(['revision' => 'required|integer|min:0', 'home' => 'required_if:action,score|nullable|integer|min:0|max:999', 'away' => 'nullable|integer|min:0|max:999', 'confirmed' => 'nullable|boolean']);
        if (in_array($action, ['score', 'end'], true)) {
            $data = array_merge($data, $r->validate(['home' => 'required|integer|min:0|max:999', 'away' => 'required|integer|min:0|max:999']));
        }
        $this->results->act($competition, $fixture, $r->user(), $action, $data);

        return redirect($this->workspace->contextualUrl("/committee/competitions/$competition/results/$fixture", $r))->with('message', __('stage5.saved'));
    }

    public function preview(Request $r, int $competition, int $fixture): JsonResponse
    {
        $this->workspace->assertFixture($competition, $fixture);
        $f = $this->roster->row('fixtures', $fixture);
        if (! $this->results->writable($this->roster->row('competitions', $competition)) || ! $this->results->ready($f) || ! in_array($f->status, ['awaiting_result', 'finalized'], true)) {
            $this->results->fail('locked');
        }
        $d = $this->validateReport($r);
        if ((int) $f->revision !== (int) $d['revision']) {
            $this->results->fail('stale');
        }
        $report = $this->results->report($f, $d, true);

        return response()->json($this->progression->calculate($competition, $fixture, $report));
    }

    public function resolve(Request $r, int $competition): RedirectResponse
    {
        $d = $r->validate(['key' => 'required|string|max:32', 'fingerprint' => 'required|string|size:64', 'ranking' => 'required|array|list', 'ranking.*' => 'required|integer|distinct', 'evidence' => 'required|string|max:1000']);
        $this->results->resolve($competition, $r->user(), $d['key'], $d['fingerprint'], array_values(array_map('intval', $d['ranking'])), $d['evidence']);

        return redirect("/committee/competitions/$competition/results?section=standings")->with('message', __('stage5.saved'));
    }

    public function complete(Request $r, int $competition): RedirectResponse
    {
        $r->validate(['confirmed' => 'accepted']);
        $this->results->complete($competition, $r->user());

        return redirect("/committee/competitions/$competition/results?section=standings")->with('message', __('stage5.saved'));
    }

    public function publicResults(int $competition): JsonResponse
    {
        $c = $this->roster->row('competitions', $competition);
        abort_unless($c->current_rule_version_id, 404);
        $rows = collect($this->progression->fixtures($competition))->filter(fn ($f) => $f->published_at)->map(function ($f) {
            $v = $this->results->view($f);

            return array_intersect_key($v, array_flip(['id', 'phase', 'number', 'home', 'away', 'kickoff', 'venue', 'status', 'official', 'official_revision', 'live_home', 'live_away']));
        })->values();
        $p = $this->progression->calculate($competition);
        $tables = array_map(fn ($t) => array_diff_key($t, ['ties' => true]), $p['tables']);

        return response()->json(['name' => $c->name, 'status' => $c->status, 'fixtures' => $rows, 'tables' => $tables, 'champion' => $p['champion']])->header('Cache-Control', 'no-store');
    }
}
