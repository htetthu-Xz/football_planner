<?php

namespace App\Http\Controllers;

use App\Services\CompetitionDraw;
use App\Services\CompetitionWorkspace;
use App\Services\FootballRoster;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class CompetitionDrawController extends Controller
{
    public function __construct(private CompetitionDraw $draw, private FootballRoster $roster) {}

    public function show(int $competition): Response
    {
        $c = $this->roster->row('competitions', $competition);

        return Inertia::render('workspace/CompetitionBuilder', [
            'competitionWorkspace' => app(CompetitionWorkspace::class)->context($competition, 'rules'), 'competition' => $c, 'entrants' => $this->draw->entrants($competition),
            'entryCount' => DB::table('squads')->where('competition_id', $competition)->count(),
            'editable' => $this->draw->editable($c), ...$this->draw->versions($competition)]);
    }

    public function publish(Request $r, int $competition): RedirectResponse
    {
        $data = $r->validate([
            'format' => 'required|in:league,knockout,group', 'entrant_ids' => 'required|array|list|min:2', 'entrant_ids.*' => 'integer|distinct',
            'expected_rule_id' => 'nullable|integer', 'reason' => 'nullable|string|max:1000',
            'duration' => 'required|integer|min:1|max:180', 'rounds' => 'nullable|integer|in:1,2',
            'groups' => 'nullable|array|list', 'groups.*' => 'integer|min:2',
            'matches' => 'nullable|array|list', 'matches.*.name' => 'required|string|max:80', 'matches.*.home' => 'required|string|max:40', 'matches.*.away' => 'required|string|max:40',
            'points' => 'nullable|array:win,draw,loss', 'points.*' => 'integer|min:0|max:100',
            'tiebreak' => 'nullable|array|list', 'tiebreak.*' => 'in:gd,gs|distinct',
            'final_resolution' => 'nullable|in:playoff,penalties', 'knockout_tie' => 'nullable|in:penalties,extra_time',
            'third_place' => 'nullable|boolean',
        ]);
        $this->draw->publish($competition, $r->user(), $data);

        return redirect("/committee/competitions/$competition/builder")->with('message', __('stage3.published'));
    }

    public function run(Request $r, int $competition): RedirectResponse
    {
        $data = $r->validate(['rule_id' => 'required|integer']);
        $this->draw->draw($competition, $r->user(), (int) $data['rule_id']);

        return redirect("/committee/competitions/$competition/builder")->with('message', __('stage3.committed'));
    }

    public function index(): Response
    {
        return Inertia::render('PublicCompetitions', ['rows' => DB::table('competitions as c')->join('seasons as s', 's.id', '=', 'c.season_id')
            ->whereNotNull('c.current_rule_version_id')->orderByDesc('c.id')->select('c.id', 'c.name', 's.name as season_name', 'c.status')->paginate(10)]);
    }

    public function publicShow(int $competition): Response
    {
        $c = $this->roster->row('competitions', $competition);
        abort_unless($c->current_rule_version_id, 404);

        return Inertia::render('PublicDraw', ['competition' => ['id' => $c->id, 'name' => $c->name, 'status' => $c->status,
            'season_name' => $this->roster->row('seasons', (int) $c->season_id)->name, 'current_rule_version_id' => $c->current_rule_version_id,
            'current_draw_version_id' => $c->current_draw_version_id], ...$this->draw->versions($competition)]);
    }
}
