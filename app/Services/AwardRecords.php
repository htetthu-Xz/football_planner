<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class AwardRecords
{
    public const CATEGORIES = ['best_forward', 'best_midfielder', 'best_defender', 'best_goalkeeper', 'custom'];

    public function __construct(private FootballRoster $roster, private CompetitionRecords $records) {}

    private function fail(string $key, string $field = 'general'): never
    {
        throw ValidationException::withMessages([$field => __('stage9.'.$key)]);
    }

    /**
     * Published awards only, with an explicit safe projection for the later public stage.
     * @return list<array<string,mixed>>
     */
    public function published(int $season, ?int $competition): array
    {
        return array_values($this->query($season, $competition)->where('status', 'published')->orderBy('category')->orderBy('player_name')
            ->get(['category', 'custom_title', 'player_name', 'team_name', 'note'])->map(fn ($a) => (array) $a)->all());
    }

    private function query(int $season, ?int $competition): \Illuminate\Database\Query\Builder
    {
        return DB::table('season_awards')->where('season_id', $season)
            ->when($competition !== null, fn ($q) => $q->where('competition_id', $competition), fn ($q) => $q->whereNull('competition_id'));
    }

    public function manageable(stdClass $season, ?stdClass $competition): bool
    {
        if ($season->status === 'archived') {
            return false;
        }
        if ($competition) {
            return (int) $competition->season_id === (int) $season->id
                && $competition->status === 'completed' && ! $competition->archived_at && $this->records->read($competition)['complete'];
        }
        $competitions = DB::table('competitions')->where('season_id', $season->id)->get();
        return $competitions->isNotEmpty() && $competitions->every(fn ($c) => $c->status === 'completed' && $this->records->read($c)['complete']);
    }

    /** @return list<array<string,mixed>> */
    public function candidates(stdClass $season, ?stdClass $competition): array
    {
        if ($competition) {
            return array_values(array_filter($this->records->read($competition)['players'], fn ($p) => $p['player_id'] !== null));
        }
        return array_values(DB::table('squads as sq')->join('season_teams as st', 'st.id', '=', 'sq.season_team_id')
            ->join('roster_versions as r', 'r.id', '=', 'sq.current_roster_version_id')
            ->join('roster_members as m', 'm.roster_version_id', '=', 'r.id')
            ->join('player_profiles as p', 'p.id', '=', 'm.player_id')
            ->where('st.season_id', $season->id)->where('p.season_id', $season->id)
            ->where('sq.context', 'internal')->whereNull('sq.competition_id')->whereColumn('r.squad_id', 'sq.id')
            ->where('st.status', 'active')->where('r.status', 'approved')
            ->orderBy('st.display_name_snapshot')->orderBy('m.jersey_number')
            ->get(['m.id', 'm.player_id', 'st.id as season_team_id', 'st.display_name_snapshot as team', 'm.display_name_snapshot as name', 'm.jersey_number as jersey', 'm.position'])
            ->map(fn ($r) => (array) $r)->all());
    }

    /** @return list<array<string,mixed>> */
    public function list(stdClass $season, ?stdClass $competition): array
    {
        return array_values($this->query((int) $season->id, $competition ? (int) $competition->id : null)
            ->where('status', '!=', 'discarded')->when($season->status === 'archived' || ($competition && $competition->status === 'archived'), fn ($q) => $q->where('status', 'published'))
            ->orderByRaw("CASE status WHEN 'draft' THEN 0 WHEN 'published' THEN 1 ELSE 2 END")->orderByDesc('id')
            ->get(['id', 'revision', 'category', 'custom_title', 'player_name', 'team_name', 'roster_member_id', 'jersey', 'note', 'status', 'withdraw_reason'])
            ->map(fn ($r) => (array) $r)->all());
    }

    /** @return array{0:stdClass,1:stdClass|null} */
    private function lockedScope(User $actor, int $seasonId, ?int $competitionId): array
    {
        abort_unless($actor->role === 'committee' && $actor->is_active && ! $actor->archived_at, 403);
        $season = $this->roster->row('seasons', $seasonId, true);
        $competition = $competitionId === null ? null : $this->roster->row('competitions', $competitionId, true);
        abort_unless(! $competition || (int) $competition->season_id === $seasonId, 404);
        if (! $this->manageable($season, $competition)) {
            $this->fail('awards_locked');
        }
        if ($competition) {
            $this->records->freeze($competition, $actor);
        }
        return [$season, $competition];
    }

    /** @param array<string,mixed> $data */
    public function save(User $actor, int $seasonId, ?int $competitionId, array $data, ?int $awardId = null): void
    {
        DB::transaction(function () use ($actor, $seasonId, $competitionId, $data, $awardId) {
            [$season, $competition] = $this->lockedScope($actor, $seasonId, $competitionId);
            $existing = $awardId === null ? null : $this->query($seasonId, $competitionId)->where('id', $awardId)->lockForUpdate()->first();
            if ($awardId !== null) {
                abort_unless($existing !== null, 404);
                if ($existing->status !== 'draft' || (int) $existing->revision !== (int) ($data['revision'] ?? 0)) {
                    $this->fail('stale');
                }
            }
            $category = (string) $data['category'];
            if (! in_array($category, self::CATEGORIES, true)) {
                $this->fail('invalid_category', 'category');
            }
            $title = $category === 'custom' ? trim((string) ($data['custom_title'] ?? '')) : null;
            if ($category === 'custom') {
                if (! $title) {
                    $this->fail('title_required', 'custom_title');
                }
                // First/second/third/consolation are official placements, never duplicable awards.
                $reserved = ['champion', 'runner-up', 'runner up', 'first prize', 'second prize', 'third prize', 'third place', 'fourth place', 'consolation prize'];
                foreach (['first_prize', 'second_prize', 'third_prize', 'consolation_prize'] as $key) {
                    foreach (['en', 'my'] as $locale) {
                        $reserved[] = mb_strtolower((string) trans('stage9.'.$key, [], $locale));
                    }
                }
                if (in_array(mb_strtolower($title), $reserved, true)) {
                    $this->fail('official_placement_only', 'custom_title');
                }
            }
            $candidate = collect($this->candidates($season, $competition))->first(fn ($p) => (int) $p['id'] === (int) $data['recipient']);
            if (! $candidate || ! $candidate['player_id']) {
                $this->fail('invalid_recipient', 'recipient');
            }
            $key = hash('sha256', json_encode([$seasonId, $competitionId, $category, mb_strtolower($title ?? ''), (int) $candidate['player_id']], JSON_THROW_ON_ERROR));
            if ($this->query($seasonId, $competitionId)->where('active_key', $key)->when($awardId !== null, fn ($q) => $q->where('id', '!=', $awardId))->exists()) {
                $this->fail('duplicate_award', 'recipient');
            }
            $publish = (bool) ($data['publish'] ?? false);
            $values = ['category' => $category, 'custom_title' => $title, 'player_id' => $candidate['player_id'],
                'roster_member_id' => $candidate['id'], 'season_team_id' => $candidate['season_team_id'],
                'player_name' => $candidate['name'], 'team_name' => $candidate['team'], 'jersey' => $candidate['jersey'],
                'note' => trim((string) ($data['note'] ?? '')) ?: null, 'active_key' => $key, 'status' => $publish ? 'published' : 'draft',
                'revision' => ($existing->revision ?? 0) + 1, 'published_at' => $publish ? now() : null,
                'published_by' => $publish ? $actor->id : null, 'updated_at' => now()];
            if ($existing) {
                DB::table('season_awards')->where('id', $existing->id)->update($values);
                $award = (int) $existing->id;
            } else {
                $award = (int) DB::table('season_awards')->insertGetId([...$values, 'season_id' => $seasonId, 'competition_id' => $competitionId, 'created_by' => $actor->id, 'created_at' => now()]);
            }
            $this->roster->record($actor, $publish ? 'award.published' : 'award.draft_saved', 'season_award', $award, $seasonId);
        }, 3);
    }

    public function transition(User $actor, int $seasonId, ?int $competitionId, int $awardId, string $action, int $revision, ?string $reason): void
    {
        DB::transaction(function () use ($actor, $seasonId, $competitionId, $awardId, $action, $revision, $reason) {
            [$season, $competition] = $this->lockedScope($actor, $seasonId, $competitionId);
            $award = $this->query($seasonId, $competitionId)->where('id', $awardId)->lockForUpdate()->first();
            abort_unless($award !== null, 404);
            if ((int) $award->revision !== $revision) {
                $this->fail('stale');
            }
            $values = ['revision' => $revision + 1, 'updated_at' => now()];
            if ($action === 'publish' && $award->status === 'draft') {
                $eligible = collect($this->candidates($season, $competition))->contains(fn ($p) => (int) $p['id'] === (int) $award->roster_member_id && (int) $p['player_id'] === (int) $award->player_id);
                if (! $eligible) {
                    $this->fail('invalid_recipient', 'recipient');
                }
                $values += ['status' => 'published', 'published_by' => $actor->id, 'published_at' => now()];
            } elseif ($action === 'discard' && $award->status === 'draft') {
                $values += ['status' => 'discarded', 'active_key' => null];
            } elseif ($action === 'withdraw' && $award->status === 'published') {
                if (! trim((string) $reason)) {
                    $this->fail('reason_required', 'reason');
                }
                $values += ['status' => 'withdrawn', 'active_key' => null, 'withdrawn_at' => now(),
                    'withdraw_reason' => trim((string) $reason), 'withdrawn_by' => $actor->id];
            } else {
                $this->fail('stale');
            }
            DB::table('season_awards')->where('id', $awardId)->update($values);
            $this->roster->record($actor, 'award.'.$action, 'season_award', $awardId, $seasonId);
        }, 3);
    }
}
