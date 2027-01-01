<?php

namespace App\Http\Controllers;

use App\Services\FootballRoster;
use App\Services\NoticeCenter;
use App\Services\Training;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class TrainingController extends Controller
{
    public function __construct(private Training $training, private FootballRoster $roster) {}

    public function index(Request $r, ?int $team = null): Response
    {
        $u = $r->user();
        $teams = $this->training->teams($u);
        $chosen = $team ?? ($r->integer('team', 0) ?: ($teams[0]['id'] ?? 0));
        $t = $chosen ? $this->training->team($chosen) : null;
        if ($t) {
            $this->training->access($u, $t);
        }
        $section = $r->query('section') === 'history' ? 'history' : 'upcoming';
        $status = (string) $r->query('status', '');
        $allowedStatuses = $section === 'history' ? ['finalized', 'cancelled'] : ['scheduled', 'open', 'closed'];
        $status = in_array($status, $allowedStatuses, true) ? $status : '';
        $rows = $t ? DB::table('training_sessions')->where('season_team_id', $t->id)->orderByDesc('starts_at')->get()->map(fn ($s) => $this->training->view($u, $s)) : collect();
        $counts = ['upcoming' => $rows->where('status', 'scheduled')->count(), 'open' => $rows->where('status', 'open')->count(), 'closed' => $rows->where('status', 'closed')->count(), 'finalized' => $rows->where('status', 'finalized')->count()];
        $filtered = $rows->filter(fn ($v) => ($section === 'history' ? in_array($v['status'], ['finalized', 'cancelled'], true) : ! in_array($v['status'], ['finalized', 'cancelled'], true)) && (! $status || $v['status'] === $status))->values();
        $page = max(1, $r->integer('page', 1));
        $base = $u->role === 'committee' && $chosen ? "/committee/teams/$chosen/training" : '/my/training';

        return Inertia::render('workspace/TrainingList', ['teams' => $teams, 'team' => $chosen, 'teamName' => $t?->display_name_snapshot, 'section' => $section, 'status' => $status, 'counts' => $counts, 'rows' => new LengthAwarePaginator($filtered->forPage($page, 10), $filtered->count(), 10, $page, ['path' => $base, 'query' => ['team' => $chosen, 'section' => $section, 'status' => $status]]), 'canPlan' => $t && $this->training->active($t) && ($this->training->coach($u, $t) || $this->training->captain($u, $t)), 'committee' => $u->role === 'committee']);
    }

    public function show(Request $r, int $session): Response
    {
        $f = $this->roster->row('training_sessions', $session);
        $v = $this->training->view($r->user(), $f);

        return Inertia::render('workspace/TrainingDetail', ['training' => $v, 'scan' => $r->routeIs('training.scan'), 'committee' => false]);
    }

    public function committeeShow(Request $r, int $team, int $session): Response
    {
        $f = $this->roster->row('training_sessions', $session);
        abort_unless((int) $f->season_team_id === $team, 404);

        return Inertia::render('workspace/TrainingDetail', ['training' => $this->training->view($r->user(), $f), 'scan' => false, 'committee' => true]);
    }

    /** @return array<string,mixed> */
    private function scheduleData(Request $r): array
    {
        return $r->validate(['title' => 'required|string|max:120', 'venue' => 'required|string|max:160', 'instructions' => 'nullable|string|max:2000', 'start' => 'required|date_format:Y-m-d\TH:i', 'end' => 'required|date_format:Y-m-d\TH:i', 'revision' => 'nullable|integer|min:0', 'reason' => 'nullable|string|max:1000']);
    }

    public function create(Request $r): RedirectResponse
    {
        $team = $r->validate(['team' => 'required|integer'])['team'];
        $id = $this->training->schedule($r->user(), (int) $team, $this->scheduleData($r));

        return redirect("/my/training/$id")->with('message', __('stage7.saved'));
    }

    public function update(Request $r, int $session): RedirectResponse
    {
        $f = $this->roster->row('training_sessions', $session);
        $this->training->schedule($r->user(), (int) $f->season_team_id, $this->scheduleData($r), $session);

        return redirect("/my/training/$session")->with('message', __('stage7.saved'));
    }

    public function act(Request $r, int $session, string $action): RedirectResponse
    {
        $rules = ['revision' => 'required|integer|min:0'];
        $rules += match ($action) {
            'open' => ['roster' => 'required|integer', 'minutes' => 'required|integer|in:5,10,15'],
            'cancel' => ['reason' => 'required|string|max:1000'],
            'manual' => ['member' => 'required|integer', 'reason' => 'required|string|max:1000'],
            'review','finalize' => ['marks' => 'present|array|list', 'marks.*.id' => 'required|integer|distinct', 'marks.*.mark' => 'required|in:none,present,absent,excused', 'confirmed' => 'nullable|boolean'],
            'correct' => ['member' => 'required|integer', 'mark' => 'required|in:present,absent,excused', 'reason' => 'required|string|max:1000', 'confirmed' => 'accepted'],default => [],
        };
        $d = $r->validate($rules);
        $this->training->act($r->user(), $session, $action, $d);

        return redirect("/my/training/$session")->with('message', __('stage7.saved'));
    }

    public function qr(Request $r, int $session): JsonResponse
    {
        $t = $this->training->token($r->user(), $session);
        $url = url("/my/training/$session/scan").'#token='.$t['token'];
        $writer = new Writer(new ImageRenderer(new RendererStyle(340, 4), new SvgImageBackEnd));

        return response()->json(['image' => 'data:image/svg+xml;base64,'.base64_encode($writer->writeString($url)), 'expires' => $t['expires'], 'server_time' => now()->getTimestamp(), 'checked' => DB::table('training_attendance')->where('training_session_id', $session)->whereNotNull('checked_in_at')->count(), 'recent' => DB::table('training_attendance')->where('training_session_id', $session)->whereNotNull('checked_in_at')->latest('checked_in_at')->limit(5)->get(['id', 'name_snapshot as name', 'source', 'checked_in_at'])->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'source' => $r->source, 'checked' => Carbon::parse($r->checked_in_at, 'UTC')->timezone('Asia/Yangon')->format('Y-m-d H:i')])])->header('Cache-Control', 'no-store, private');
    }

    public function check(Request $r, int $session): RedirectResponse
    {
        $d = $r->validate(['token' => 'required|string|max:120']);
        $state = $this->training->check($r->user(), $session, $d['token']);

        return redirect("/my/training/$session")->with('message', __('stage7.'.$state));
    }

    public function readNotice(Request $r, int $notice): RedirectResponse
    {
        $n = DB::table('notifications')->where('recipient_id', $r->user()->id)->where('source_type', 'training')->whereNull('superseded_at')->where('id', $notice)->first();
        abort_unless($n !== null, 404);
        $s = $this->roster->row('training_sessions', (int) $n->source_id);
        $this->training->access($r->user(), $this->training->team((int) $s->season_team_id));
        app(NoticeCenter::class)->mark($r->user(), $notice);

        return redirect('/my/training/'.$s->id);
    }
}
