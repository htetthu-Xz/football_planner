<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use stdClass;
use Throwable;

class NoticeCenter
{
    /** @param array<string,mixed> $record */
    public function record(array $record): void
    {
        $this->recordMany([$record]);
    }

    /** @param list<array<string,mixed>> $records */
    public function recordMany(array $records): void
    {
        $recipients = [];
        foreach ($records as $record) {
            if (DB::table('notifications')->insertOrIgnore($record)) {
                $recipients[] = (int) $record['recipient_id'];
            }
        }
        $this->signalMany($recipients);
    }

    public function signal(int $recipient): void
    {
        $this->signalMany([$recipient]);
    }

    /** @param list<int> $recipients */
    public function signalMany(array $recipients): void
    {
        if (! $recipients || config('broadcasting.default') !== 'reverb') {
            return;
        }
        $send = static function () use ($recipients) {
            try {
                $channels = [];
                foreach (User::whereIn('id', array_unique($recipients))->where('is_active', true)->get() as $u) {
                    if ($u->seasonAccessAllowed()) {
                        $channels[] = 'private-notices.'.$u->id.'.'.$u->auth_version;
                    }
                }
                if ($channels) {
                    Broadcast::connection('reverb')->broadcast($channels, 'notices.changed', ['changed' => true]);
                }
            } catch (Throwable) {
                Log::warning('Stage 8 realtime notice delivery unavailable; durable inbox retained.');
            }
        };
        if (DB::transactionLevel() > 0) {
            DB::afterCommit($send);
        } else {
            $send();
        }
    }

    public function count(User $u): int
    {
        return DB::table('notifications')->where('recipient_id', $u->id)->whereNull('superseded_at')->whereNull('read_at')->count();
    }

    /** @return array{url:string|null,context:string,type:string} */
    public function target(User $u, stdClass $n): array
    {
        $type = (string) $n->source_type;
        $id = (int) $n->source_id;
        $unavailable = ['url' => null, 'context' => (string) __('stage8.unavailable'), 'type' => $type];
        if ($n->superseded_at || ! $u->is_active || $u->archived_at || ! $u->seasonAccessAllowed()) {
            return $unavailable;
        }
        if ($type === 'announcement') {
            $a = DB::table('announcements')->where('id', $id)->first();
            if (! $a || $a->status !== 'published' || ! app(AnnouncementService::class)->canView($u, $a)) {
                return $unavailable;
            }

            return ['url' => "/announcements/$id", 'context' => $a->title, 'type' => $type];
        }
        if ($type === 'training') {
            $s = DB::table('training_sessions')->where('id', $id)->first();
            if (! $s || ! in_array($u->role, ['player', 'coach'], true) || ! in_array((int) $s->season_team_id, array_column(app(Training::class)->teams($u), 'id'), true)) {
                return $unavailable;
            }

            return ['url' => "/my/training/$id", 'context' => $s->title, 'type' => $type];
        }
        if ($type === 'fixture') {
            $f = DB::table('fixtures')->where('id', $id)->first();
            if (! $f || ! $f->published_at || $f->superseded_at) {
                return $unavailable;
            }
            $matches = app(MatchSchedule::class);
            $lineup = in_array($n->title_key, ['stage4.lineup_submitted', 'stage4.lineup_updated'], true);
            $payload = json_decode($n->safe_payload_json ?? '{}', true);
            $squad = (int) ($payload['squad_id'] ?? 0);
            if ($lineup && $squad && ! in_array($squad, [(int) $f->home_squad_id, (int) $f->away_squad_id], true)) {
                return $unavailable;
            }
            if ($u->role === 'committee') {
                if (! $lineup || ! $squad) {
                    return $unavailable;
                }
                $v = $matches->fixtureView($f);
                $team = $squad === (int) $f->home_squad_id ? $v['home'] : $v['away'];

                return ['url' => "/committee/competitions/$f->competition_id/fixtures/$id", 'context' => $team.' · '.$v['home'].' vs '.$v['away'], 'type' => $type];
            }
            if (! in_array($u->role, ['player', 'coach'], true)) {
                return $unavailable;
            }
            if ($n->title_key === 'stage5.participant_removed') {
                return ['url' => '/my/matches', 'context' => (string) __('stage8.match_update'), 'type' => $type];
            }
            if (! array_intersect($matches->ownSquads($u), $lineup && $squad ? [$squad] : [(int) $f->home_squad_id, (int) $f->away_squad_id])) {
                return $unavailable;
            }
            $v = $matches->fixtureView($f);

            return ['url' => "/my/matches/$id", 'context' => $v['home'].' vs '.$v['away'], 'type' => $type];
        }
        if ($type === 'roster_version') {
            $v = DB::table('roster_versions')->where('id', $id)->first();
            $sq = $v ? DB::table('squads')->where('id', $v->squad_id)->first() : null;
            $t = $sq ? DB::table('season_teams')->where('id', $sq->season_team_id)->first() : null;
            if (! $t || $sq->context !== 'internal') {
                return $unavailable;
            }
            if ($u->role === 'committee') {
                $canonical = app(FootballRoster::class)->teamRoster((int) $t->id);

                return ['url' => '/committee/rosters/'.($canonical->id ?? $sq->id), 'context' => $t->display_name_snapshot, 'type' => $type];
            }
            if (! in_array($u->role, ['player', 'coach'], true) || (int) $u->season_id !== (int) $t->season_id) {
                return $unavailable;
            }
            $training = app(Training::class);
            $team = $training->team((int) $t->id);
            if (! $training->coach($u, $team) && ! $training->member($u, $team)) {
                return $unavailable;
            }

            return ['url' => $training->captain($u, $team) ? "/my/rosters/$sq->id" : '/my/teams', 'context' => $t->display_name_snapshot, 'type' => $type];
        }

        return $unavailable;
    }

    /** @return array<string,mixed> */
    public function describe(User $u, stdClass $n): array
    {
        $target = $this->target($u, $n);
        $date = Carbon::parse($n->created_at, 'UTC')->timezone('Asia/Yangon');
        $title = __($n->title_key);
        if ($title === $n->title_key) {
            $title = __('stage8.notification');
        }

        return ['id' => (int) $n->id, 'title' => $target['url'] || $n->title_key === 'stage8.announcement_withdrawn' ? $title : __('stage8.update_unavailable'), 'context' => $target['context'], 'type' => $target['type'], 'read' => (bool) $n->read_at, 'when' => $date->format('Y-m-d H:i'), 'today' => $date->isToday(), 'time' => $date->isToday() ? $date->format('H:i') : $date->format('d M · H:i')];
    }

    /** @return array<string,mixed> */
    public function inbox(User $u, bool $unread, int $page, int $limit = 15): array
    {
        $q = DB::table('notifications')->where('recipient_id', $u->id)->whereNull('superseded_at');
        if ($unread) {
            $q->whereNull('read_at');
        }
        $total = (clone $q)->count();
        $lastPage = max(1, (int) ceil($total / $limit));
        $page = min($page, $lastPage);
        $rows = $q->orderByDesc('created_at')->orderByDesc('id')->forPage($page, $limit)->get()->map(fn ($n) => $this->describe($u, $n))->all();

        return ['rows' => $rows, 'unread' => $this->count($u), 'page' => $page, 'last_page' => $lastPage];
    }

    public function mark(User $u, int $id): void
    {
        $changed = DB::table('notifications')->where('recipient_id', $u->id)->where('id', $id)->whereNull('read_at')->update(['read_at' => now()]);
        if ($changed) {
            $this->signal($u->id);
        }
    }

    public function markAll(User $u): void
    {
        $changed = DB::table('notifications')->where('recipient_id', $u->id)->whereNull('superseded_at')->whereNull('read_at')->update(['read_at' => now()]);
        if ($changed) {
            $this->signal($u->id);
        }
    }
}
