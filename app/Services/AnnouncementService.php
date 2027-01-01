<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class AnnouncementService
{
    public function __construct(private Training $training, private FootballRoster $roster, private NoticeCenter $notices) {}

    public function fail(string $key, string $field = 'general'): never
    {
        throw ValidationException::withMessages([$field => __('stage8.'.$key)]);
    }

    /** @return list<int> */
    public function eligibleTeams(User $u, int $season, bool $write = false): array
    {
        if ($u->role === 'committee') {
            $ids = DB::table('season_teams as st')->join('teams as t', 't.id', '=', 'st.team_id')->where('st.season_id', $season)->where('t.type', 'internal')->where('st.status', 'active')->pluck('st.id');

            return array_values($ids->map(fn ($id) => (int) $id)->all());
        }
        if (! in_array($u->role, ['player', 'coach'], true) || (int) $u->season_id !== $season) {
            return [];
        }

        return array_values(array_map(fn ($t) => (int) $t['id'], array_filter($this->training->teams($u), fn ($t) => $t['active'] && (! $write || $t['coach'] || $t['captain']))));
    }

    /** @return list<int> */
    public function teams(stdClass $a): array
    {
        return array_values(array_map('intval', json_decode($a->team_ids, true) ?? []));
    }

    public function canManage(User $u, stdClass $a): bool
    {
        if ($this->roster->row('seasons', (int) $a->season_id)->status === 'archived') {
            return false;
        }
        if ($u->role === 'committee') {
            return true;
        }
        $allowed = $this->eligibleTeams($u, (int) $a->season_id, true);

        return (int) $a->author_id === $u->id && $a->audience === 'selected' && count($this->teams($a)) === 1 && count(array_intersect($this->teams($a), $allowed)) === 1;
    }

    public function canView(User $u, stdClass $a): bool
    {
        if ($a->status === 'discarded') {
            return false;
        }
        if ($u->role === 'committee') {
            return true;
        }
        if ($a->status !== 'published') {
            return $this->canManage($u, $a);
        }
        if ($a->audience === 'public') {
            return in_array($u->role, ['coach', 'player'], true);
        }

        return (int) $a->season_id === (int) $u->season_id && in_array($u->id, $this->recipients((int) $a->season_id, $this->teams($a), 0), true);
    }

    /**
     * @param  list<int>  $teams
     * @return list<int>
     */
    private function recipients(int $season, array $teams, int $author): array
    {
        $teams = DB::table('season_teams')->whereIn('id', $teams)->where('season_id', $season)->where('status', 'active')->pluck('id')->all();
        $members = DB::table('squads as sq')->join('roster_versions as v', 'v.id', '=', 'sq.current_roster_version_id')->join('roster_members as m', 'm.roster_version_id', '=', 'v.id')->join('player_profiles as p', 'p.id', '=', 'm.player_id')->whereIn('sq.season_team_id', $teams)->where('sq.context', 'internal')->where('v.status', 'approved')->where('p.season_id', $season)
            ->where(fn ($q) => $q->whereNull('sq.competition_id')->orWhereNotExists(fn ($canonical) => $canonical->selectRaw('1')->from('squads as current')->whereColumn('current.season_team_id', 'sq.season_team_id')->where('current.context', 'internal')->whereNull('current.competition_id')))
            ->pluck('p.user_id');
        $leaders = DB::table('team_assignments')->whereIn('season_team_id', $teams)->where('active_slot', 1)->whereNull('revoked_at')->pluck('user_id');

        return array_values(DB::table('users')->whereIn('id', $members->merge($leaders)->filter()->unique())->where('id', '!=', $author)->where('season_id', $season)->whereIn('role', ['coach', 'player'])->where('is_active', true)->whereNull('archived_at')->orderBy('id')->pluck('id')->map(fn ($i) => (int) $i)->all());
    }

    /**
     * @param  array<string,mixed>  $d
     * @return array{data:array<string,mixed>,recipients:list<int>,signature:string,count:int}
     */
    public function prepare(User $u, array $d, ?stdClass $a = null): array
    {
        $season = (int) $d['season_id'];
        $s = $this->roster->row('seasons', $season);
        if ($s->status === 'archived') {
            $this->fail('locked');
        }
        if ($a && (! $this->canManage($u, $a) || (int) $a->season_id !== $season)) {
            abort(403);
        }
        $allowed = $this->eligibleTeams($u, $season, true);
        $teamIds = array_values(array_unique(array_map('intval', $d['team_ids'] ?? [])));
        sort($teamIds);
        $audience = $d['audience'];
        $notify = (bool) ($d['notify_public'] ?? false);
        if ($u->role !== 'committee' && ($audience !== 'selected' || count($teamIds) !== 1 || ! in_array($teamIds[0], $allowed, true))) {
            abort(403);
        }
        if ($audience === 'selected' && (! $teamIds || array_diff($teamIds, $allowed))) {
            $this->fail('invalid_audience', 'team_ids');
        }
        if ($audience === 'all' || $audience === 'public') {
            $teamIds = $allowed;
            sort($teamIds);
        }
        if ($audience !== 'public' && ! $teamIds) {
            $this->fail('invalid_audience', 'team_ids');
        }
        if ($a && $a->status === 'published') {
            if ($audience !== $a->audience || ($audience === 'selected' && $teamIds !== $this->teams($a)) || $notify !== (bool) $a->notify_public) {
                $this->fail('audience_locked', 'audience');
            }
            $teamIds = $this->teams($a);
        }
        if ($audience !== 'public') {
            $notify = false;
        }
        $title = trim($d['title']);
        $body = trim($d['body']);
        if ($title === '') {
            $this->fail('required', 'title');
        }if ($body === '') {
            $this->fail('required', 'body');
        }
        $data = ['season_id' => $season, 'title' => $title, 'body' => $body, 'audience' => $audience, 'team_ids' => json_encode($teamIds, JSON_THROW_ON_ERROR), 'notify_public' => $notify];
        $recipients = $audience === 'public' && ! $notify ? [] : $this->recipients($season, array_values(array_intersect($teamIds, $allowed)), $u->id);
        $signature = hash_hmac('sha256', json_encode([$data, $recipients, $a?->id, $a?->revision, $a->request_key ?? $d['request_key']], JSON_THROW_ON_ERROR), (string) config('app.key'));

        return ['data' => $data, 'recipients' => $recipients, 'signature' => $signature, 'count' => count($recipients)];
    }

    /** @param array<string,mixed> $d */
    public function save(User $u, array $d, ?int $id = null): int
    {
        return DB::transaction(function () use ($u, $d, $id) {
            $season = DB::table('seasons')->where('id', $d['season_id'])->lockForUpdate()->first();
            abort_unless($season !== null, 404);
            if ($season->status === 'archived') {
                $this->fail('locked');
            }
            $a = $id ? DB::table('announcements')->where('id', $id)->lockForUpdate()->first() : null;
            if ($id) {
                abort_unless($a !== null && $this->canManage($u, $a), 404);
            }
            if ($a && ((int) $a->revision !== (int) ($d['revision'] ?? 0) || ! in_array($a->status, ['draft', 'published'], true))) {
                $this->fail('stale');
            }
            if (! $id) {
                $existing = DB::table('announcements')->where('author_id', $u->id)->where('request_key', $d['request_key'])->first();
                if ($existing) {
                    return (int) $existing->id;
                }
            }
            $p = $this->prepare($u, $d, $a);
            $publish = (bool) $d['publish'];
            $revision = $a ? (int) $a->revision + 1 : 1;
            if ($a && $a->status === 'published' && (! $publish || trim($d['reason'] ?? '') === '')) {
                $this->fail('reason_required', 'reason');
            }
            if ($a && $a->status === 'published' && $a->title === $p['data']['title'] && $a->body === $p['data']['body']) {
                $this->fail('no_change');
            }
            if ($publish && ! hash_equals($p['signature'], (string) ($d['signature'] ?? ''))) {
                $this->fail('preview_changed');
            }
            $status = $publish ? 'published' : 'draft';
            $reason = trim($d['reason'] ?? '') ?: null;
            $values = [...$p['data'], 'status' => $status, 'revision' => $revision, 'reason' => $reason, 'updated_at' => now()];
            if ($publish) {
                $values['published_at'] = $a->published_at ?? now();
            }
            if ($id) {
                DB::table('announcements')->where('id', $id)->update($values);
            } else {
                $id = DB::table('announcements')->insertGetId([...$values, 'author_id' => $u->id, 'request_key' => $d['request_key'], 'created_at' => now()]);
            }
            if ($publish) {
                $kind = $a && $a->status === 'published' ? 'revised' : 'published';
                $this->version($u, $id, $revision, $kind, $reason);
                $this->notify($id, $revision, $kind, $p['recipients']);
            }

            return (int) $id;
        }, 3);
    }

    public function close(User $u, int $id, int $rev, string $reason): void
    {
        DB::transaction(function () use ($u, $id, $rev, $reason) {
            $a = DB::table('announcements')->where('id', $id)->lockForUpdate()->first();
            abort_unless($a !== null && $this->canManage($u, $a), 404);
            if ((int) $a->revision !== $rev || ! in_array($a->status, ['draft', 'published'], true)) {
                $this->fail('stale');
            }
            $published = $a->status === 'published';
            if ($published && trim($reason) === '') {
                $this->fail('reason_required', 'reason');
            }
            DB::table('announcements')->where('id', $id)->update(['status' => $published ? 'withdrawn' : 'discarded', 'revision' => $rev + 1, 'reason' => trim($reason) ?: null, 'withdrawn_at' => now(), 'updated_at' => now()]);
            if ($published) {
                $this->version($u, $id, $rev + 1, 'withdrawn', $reason);
                $past = DB::table('notifications')->where('source_type', 'announcement')->where('source_id', $id)->distinct()->pluck('recipient_id')->map(fn ($v) => (int) $v)->all();
                $active = $this->recipients((int) $a->season_id, $this->teams($a), $u->id);
                $this->notify($id, $rev + 1, 'withdrawn', array_values(array_intersect($past, $active)));
            }
        }, 3);
    }

    private function version(User $u, int $id, int $rev, string $action, ?string $reason): void
    {
        $a = $this->roster->row('announcements', $id);
        DB::table('announcement_versions')->insert(['announcement_id' => $id, 'actor_id' => $u->id, 'revision' => $rev, 'action' => $action, 'snapshot' => json_encode(['title' => $a->title, 'body' => $a->body, 'audience' => $a->audience, 'team_ids' => $this->teams($a), 'status' => $a->status, 'notify_public' => (bool) $a->notify_public], JSON_THROW_ON_ERROR), 'reason' => $reason, 'created_at' => now()]);
    }

    /** @param list<int> $recipients */
    private function notify(int $id, int $rev, string $kind, array $recipients): void
    {
        $previous = DB::table('notifications')->where('source_type', 'announcement')->where('source_id', $id)->whereNull('superseded_at');
        $affected = (clone $previous)->distinct()->pluck('recipient_id')->map(fn ($recipient) => (int) $recipient)->all();
        $previous->update(['superseded_at' => now()]);
        $this->notices->signalMany(array_values(array_diff($affected, $recipients)));
        $records = [];
        foreach ($recipients as $recipient) {
            $records[] = ['recipient_id' => $recipient, 'event_key' => "announcement:$kind:$id:$rev", 'source_type' => 'announcement', 'source_id' => $id, 'source_revision' => $rev, 'title_key' => 'stage8.announcement_'.$kind, 'safe_payload_json' => json_encode(['announcement_id' => $id]), 'target_ref' => "/announcements/$id", 'created_at' => now()];
        }
        $this->notices->recordMany($records);
    }

    /** @return array<string,mixed> */
    public function view(User $u, stdClass $a, bool $detail = false): array
    {
        $manage = $this->canManage($u, $a);

        return ['id' => (int) $a->id, 'season_id' => (int) $a->season_id, 'season' => DB::table('seasons')->where('id', $a->season_id)->value('name'), 'title' => $a->title, 'body' => $detail ? $a->body : null, 'audience' => $a->audience, 'team_ids' => $manage ? $this->teams($a) : [], 'team_names' => $manage ? DB::table('season_teams')->whereIn('id', $this->teams($a))->pluck('display_name_snapshot')->all() : [], 'notify_public' => (bool) $a->notify_public, 'status' => $a->status, 'revision' => (int) $a->revision, 'author' => DB::table('users')->where('id', $a->author_id)->value('name'), 'published' => $a->published_at ? Carbon::parse($a->published_at, 'UTC')->timezone('Asia/Yangon')->format('Y-m-d H:i') : null, 'updated' => Carbon::parse($a->updated_at, 'UTC')->timezone('Asia/Yangon')->format('Y-m-d H:i'), 'reason' => $manage ? $a->reason : null, 'manage' => $manage, 'history' => $detail && $manage ? DB::table('announcement_versions')->where('announcement_id', $a->id)->orderByDesc('revision')->get(['revision', 'action', 'reason', 'created_at'])->map(fn ($h) => ['revision' => $h->revision, 'action' => $h->action, 'reason' => $h->reason, 'when' => Carbon::parse($h->created_at, 'UTC')->timezone('Asia/Yangon')->format('Y-m-d H:i')])->all() : []];
    }
}
