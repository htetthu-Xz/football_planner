<?php

namespace App\Http\Controllers;

use App\Services\AnnouncementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class AnnouncementController extends Controller
{
    public function __construct(private AnnouncementService $announcements) {}

    public function index(Request $r): Response
    {
        $u = $r->user();
        $committee = $u->role === 'committee';
        $seasons = DB::table('seasons')->when(! $committee, fn ($q) => $q->where('id', $u->season_id))->orderByDesc('id')->get(['id', 'name', 'status']);
        $season = $r->integer('season') ?: $seasons->first()?->id;
        if ($season) {
            abort_unless($seasons->contains(fn ($s) => (int) $s->id === (int) $season), 404);
        }
        $status = (string) $r->query('status', '');
        $search = trim((string) $r->query('search', ''));
        $teams = $season ? $this->announcements->eligibleTeams($u, (int) $season, true) : [];
        $canCreate = $season && $seasons->contains(fn ($s) => (int) $s->id === (int) $season && $s->status !== 'archived') && ($committee || count($teams) > 0);
        $all = DB::table('announcements')->where('status', '!=', 'discarded')->when($season, fn ($q) => $q->where('season_id', $season))->when($status && in_array($status, ['published', 'draft', 'withdrawn'], true), fn ($q) => $q->where('status', $status))->when($search, fn ($q) => $q->where('title', 'like', '%'.$search.'%'))->latest('updated_at')->get()->filter(fn ($a) => $this->announcements->canView($u, $a));
        $page = max(1, $r->integer('page', 1));
        $rows = new LengthAwarePaginator($all->forPage($page, 10)->values()->map(fn ($a) => $this->announcements->view($u, $a)), $all->count(), 10, $page, ['path' => '/announcements', 'query' => $r->query()]);

        return Inertia::render('workspace/Announcements', ['rows' => $rows, 'seasons' => $seasons, 'season' => $season, 'status' => $status, 'search' => $search, 'canCreate' => (bool) $canCreate, 'committee' => $committee]);
    }

    public function detail(Request $r, int $id): Response
    {
        $a = DB::table('announcements')->where('id', $id)->first();
        abort_unless($a && $this->announcements->canView($r->user(), $a), 404);

        return Inertia::render('workspace/AnnouncementDetail', ['announcement' => $this->announcements->view($r->user(), $a, true)]);
    }

    public function composer(Request $r, ?int $id = null): Response
    {
        $u = $r->user();
        $a = $id ? DB::table('announcements')->where('id', $id)->first() : null;
        if ($id) {
            abort_unless($a && $this->announcements->canManage($u, $a) && in_array($a->status, ['draft', 'published'], true), 404);
        }
        $season = $a->season_id ?? ($r->integer('season') ?: ($u->season_id ?? DB::table('seasons')->where('status', '!=', 'archived')->latest('id')->value('id')));
        $s = DB::table('seasons')->where('id', $season)->first();
        abort_unless($s && $s->status !== 'archived', 404);
        $allowed = $this->announcements->eligibleTeams($u, (int) $season, true);
        abort_unless($u->role === 'committee' || count($allowed) > 0, 403);

        return Inertia::render('workspace/AnnouncementCompose', ['announcement' => $a ? $this->announcements->view($u, $a, true) : null, 'season' => $s, 'teams' => DB::table('season_teams')->whereIn('id', $allowed)->orderBy('display_name_snapshot')->get(['id', 'display_name_snapshot as name']), 'committee' => $u->role === 'committee', 'requestKey' => (string) Str::uuid()]);
    }

    /** @return array<string,mixed> */
    private function data(Request $r): array
    {
        return $r->validate(['season_id' => 'required|integer|min:1', 'title' => 'required|string|max:150', 'body' => 'required|string|max:3000', 'audience' => 'required|in:public,all,selected', 'team_ids' => 'present|array|list|max:200', 'team_ids.*' => 'integer|min:1|distinct', 'notify_public' => 'required|boolean', 'publish' => 'required|boolean', 'reason' => 'nullable|string|max:300', 'signature' => 'nullable|string|max:64', 'revision' => 'nullable|integer|min:1', 'request_key' => 'required|uuid']);
    }

    public function preview(Request $r, ?int $id = null): JsonResponse
    {
        $a = $id ? DB::table('announcements')->where('id', $id)->first() : null;
        if ($id) {
            abort_unless($a && $this->announcements->canManage($r->user(), $a) && in_array($a->status, ['draft', 'published'], true), 404);
        }
        $d = $this->data($r);
        if ($a && (int) $a->revision !== (int) $d['revision']) {
            $this->announcements->fail('stale');
        }
        $p = $this->announcements->prepare($r->user(), $d, $a);

        return response()->json(['signature' => $p['signature'], 'count' => $p['count']]);
    }

    public function save(Request $r, ?int $id = null): RedirectResponse
    {
        $n = $this->announcements->save($r->user(), $this->data($r), $id);

        return redirect("/announcements/$n")->with('message', __('stage8.saved'));
    }

    public function close(Request $r, int $id): RedirectResponse
    {
        $d = $r->validate(['revision' => 'required|integer|min:1', 'reason' => 'nullable|string|max:300']);
        $this->announcements->close($r->user(), $id, $d['revision'], $d['reason'] ?? '');

        return redirect('/announcements')->with('message', __('stage8.saved'));
    }
}
