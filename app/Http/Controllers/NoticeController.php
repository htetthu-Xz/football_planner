<?php

namespace App\Http\Controllers;

use App\Services\NoticeCenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class NoticeController extends Controller
{
    public function __construct(private NoticeCenter $notices) {}

    public function index(Request $r): Response
    {
        return Inertia::render('workspace/Notifications', ['filter' => $r->query('filter') === 'unread' ? 'unread' : 'all']);
    }

    public function feed(Request $r): JsonResponse
    {
        return response()->json($this->notices->inbox($r->user(), $r->query('filter') === 'unread', max(1, min(10000, $r->integer('page', 1))), $r->boolean('recent') ? 5 : 15));
    }

    public function open(Request $r, int $notice): RedirectResponse
    {
        $u = $r->user();
        $n = DB::table('notifications')->where('recipient_id', $u->id)->where('id', $notice)->first();
        abort_unless($n !== null, 404);
        $target = $this->notices->target($u, $n);
        $this->notices->mark($u, $notice);

        return redirect($target['url'] ?? '/notifications?unavailable=1');
    }

    public function markAll(Request $r): JsonResponse
    {
        $this->notices->markAll($r->user());

        return response()->json(['unread' => $this->notices->count($r->user())]);
    }
}
