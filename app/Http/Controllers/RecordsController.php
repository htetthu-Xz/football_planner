<?php

namespace App\Http\Controllers;

use App\Services\AwardRecords;
use App\Services\CompetitionRecords;
use App\Services\FootballRoster;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class RecordsController extends Controller
{
    public function __construct(private FootballRoster $roster, private CompetitionRecords $records, private AwardRecords $awards) {}

    public function competition(Request $r, int $competition): Response
    {
        $c = $this->roster->row('competitions', $competition);
        $s = $this->roster->row('seasons', (int) $c->season_id);
        $tab = in_array($r->query('tab'), ['players', 'awards'], true) ? $r->query('tab') : 'teams';
        $data = $this->records->read($c);
        $canManage = $this->awards->manageable($s, $c);
        $base = "/committee/competitions/$competition/records";
        $query = $r->query('q', '');
        $q = is_string($query) ? mb_substr(trim($query), 0, 100) : '';
        $team = $r->integer('team');
        $filtered = collect(is_array($data['players']) ? $data['players'] : [])->filter(fn ($p) => (! $q || str_contains(mb_strtolower($p['name'].' '.$p['jersey']), mb_strtolower($q))) && (! $team || $team === $p['team_id']))->values();
        $page = min(max(1, $r->integer('page', 1)), max(1, (int) ceil($filtered->count() / 10)));
        $players = new LengthAwarePaginator($filtered->forPage($page, 10)->values(), $filtered->count(), 10, $page, ['path' => $base, 'query' => ['tab' => 'players', 'team' => $team, 'q' => $q, ...($r->query('from') === 'season' ? ['from' => 'season'] : [])]]);
        // The frozen standings are available for the later public projection, not duplicated as page payload.
        unset($data['players'], $data['standings']);

        return Inertia::render('workspace/FootballRecords', [
            'mode' => 'competition', 'tab' => $tab, 'base' => $base, 'awardsBase' => "/committee/competitions/$competition/awards",
            'back' => $r->query('from') === 'season' ? "/committee/seasons/$s->id/records" : "/committee/competitions/$competition/results?section=standings",
            'season' => ['id' => (int) $s->id, 'name' => $s->name, 'status' => $s->status],
            'competition' => ['id' => $competition, 'name' => $c->name, 'status' => $c->status],
            'records' => $data, 'players' => $tab === 'players' ? $players : null,
            'filters' => ['q' => $q, 'team' => $team], 'canManage' => $canManage,
            'awards' => $tab === 'awards' ? $this->awards->list($s, $c) : [],
            'candidates' => $tab === 'awards' && $canManage ? $this->awards->candidates($s, $c) : [],
            'categories' => AwardRecords::CATEGORIES, 'recordsCopy' => trans('stage9'),
        ]);
    }

    public function season(Request $r, int $season): Response
    {
        $s = $this->roster->row('seasons', $season);
        $tab = $r->query('tab') === 'awards' || $r->is('committee/seasons/*/awards') ? 'awards' : 'history';
        $competitions = $this->records->seasonCompetitions($season);
        $canManage = $this->awards->manageable($s, null);

        return Inertia::render('workspace/FootballRecords', [
            'mode' => 'season', 'tab' => $tab, 'base' => "/committee/seasons/$season/records", 'awardsBase' => "/committee/seasons/$season/awards",
            'back' => "/committee/seasons/$season", 'season' => ['id' => $season, 'name' => $s->name, 'status' => $s->status],
            'competition' => null, 'competitions' => $competitions, 'seasonTeams' => DB::table('season_teams')->where('season_id', $season)->count(),
            'publishedCount' => count($this->awards->published($season, null)), 'canManage' => $canManage,
            'awards' => $tab === 'awards' ? $this->awards->list($s, null) : [],
            'candidates' => $tab === 'awards' && $canManage ? $this->awards->candidates($s, null) : [],
            'categories' => AwardRecords::CATEGORIES, 'recordsCopy' => trans('stage9'),
        ]);
    }

    /** @return array<string,mixed> */
    private function awardData(Request $r, bool $editing): array
    {
        return $r->validate([
            'category' => ['required', Rule::in(AwardRecords::CATEGORIES)],
            'custom_title' => 'nullable|string|max:120', 'recipient' => 'required|integer|min:1',
            'note' => 'nullable|string|max:500', 'publish' => 'required|boolean',
            'revision' => $editing ? 'required|integer|min:1' : 'prohibited',
        ]);
    }

    public function saveCompetitionAward(Request $r, int $competition, ?int $award = null): RedirectResponse
    {
        $c = $this->roster->row('competitions', $competition);
        $this->awards->save($r->user(), (int) $c->season_id, $competition, $this->awardData($r, $award !== null), $award);
        return redirect("/committee/competitions/$competition/records?tab=awards".($r->query('from') === 'season' ? '&from=season' : ''))->with('message', __('stage9.award_saved'));
    }

    public function saveSeasonAward(Request $r, int $season, ?int $award = null): RedirectResponse
    {
        $this->awards->save($r->user(), $season, null, $this->awardData($r, $award !== null), $award);
        return redirect("/committee/seasons/$season/records?tab=awards")->with('message', __('stage9.award_saved'));
    }

    public function competitionAwardAction(Request $r, int $competition, int $award, string $action): RedirectResponse
    {
        $c = $this->roster->row('competitions', $competition);
        $d = $r->validate(['revision' => 'required|integer|min:1', 'reason' => 'nullable|string|max:500']);
        $this->awards->transition($r->user(), (int) $c->season_id, $competition, $award, $action, (int) $d['revision'], $d['reason'] ?? null);
        return redirect("/committee/competitions/$competition/records?tab=awards".($r->query('from') === 'season' ? '&from=season' : ''))->with('message', __('stage9.'.match ($action) {'publish' => 'award_published', 'discard' => 'award_discarded', default => 'award_withdrawn'}));
    }

    public function seasonAwardAction(Request $r, int $season, int $award, string $action): RedirectResponse
    {
        $d = $r->validate(['revision' => 'required|integer|min:1', 'reason' => 'nullable|string|max:500']);
        $this->awards->transition($r->user(), $season, null, $award, $action, (int) $d['revision'], $d['reason'] ?? null);
        return redirect("/committee/seasons/$season/records?tab=awards")->with('message', __('stage9.'.match ($action) {'publish' => 'award_published', 'discard' => 'award_discarded', default => 'award_withdrawn'}));
    }
}
