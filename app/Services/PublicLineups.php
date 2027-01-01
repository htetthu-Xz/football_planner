<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class PublicLineups
{
    public function __construct(private FootballRoster $roster, private PublicMatchProjection $matches) {}

    private function validFixture(stdClass $f, stdClass $c): bool
    {
        $source = $this->matches->source($c);

        return (bool) ($source && $f->published_at && ! $f->superseded_at && $f->home_squad_id && $f->away_squad_id
            && (int) $f->home_squad_id !== (int) $f->away_squad_id
            && (int) $f->rule_version_id === (int) $source['rule_id'] && (int) ($f->draw_version_id ?? 0) === (int) ($source['draw_id'] ?? 0)
            && in_array($c->status, ['rules_published', 'drawn', 'live', 'completed', 'archived'], true));
    }

    private function kickoffReached(stdClass $f): bool
    {
        return (bool) ($f->kickoff_at && Carbon::parse($f->kickoff_at, 'UTC')->lessThanOrEqualTo(now()));
    }

    /** @return list<array<string,mixed>> */
    private function safeSelections(stdClass $f, ?string $releaseAt = null): array
    {
        $rule = DB::table('competition_rule_versions')->where('id', $f->rule_version_id)->firstOrFail();
        $decoded = json_decode($rule->entrants, true, 512, JSON_THROW_ON_ERROR);
        $entrants = is_array($decoded) ? array_column($decoded, null, 'id') : [];
        $result = [];
        foreach ([(int) $f->home_squad_id, (int) $f->away_squad_id] as $sq) {
            $entry = $entrants[$sq] ?? null;
            $line = DB::table('match_lineups')->where('fixture_id', $f->id)->where('squad_id', $sq)->where('status', 'submitted')->whereNotNull('submitted_at')->first();
            $safe = [];
            if ($line && $entry && (int) $line->roster_version_id === (int) $entry['roster_id'] && ($releaseAt === null || Carbon::parse($line->submitted_at, 'UTC')->lessThanOrEqualTo(Carbon::parse($releaseAt, 'UTC')))) {
                $rv = DB::table('roster_versions as v')->join('squads as sq', 'sq.published_roster_version_id', '=', 'v.id')
                    ->where('v.id', $line->roster_version_id)->where('v.squad_id', $sq)->where('sq.id', $sq)->whereNotNull('v.published_at')->where('v.status', 'approved')->exists();
                if ($rv) {
                    $decodedSelection = json_decode($line->selection, true, 512, JSON_THROW_ON_ERROR);
                    $selection = is_array($decodedSelection) ? array_column($decodedSelection, null, 'member_id') : [];
                    $members = DB::table('roster_members as m')->join('player_profiles as p', 'p.id', '=', 'm.player_id')
                        ->where('m.roster_version_id', $line->roster_version_id)->whereIn('m.id', array_keys($selection))
                        ->where('m.public_publishable', true)->where('p.publication_allowed', true)->orderBy('m.jersey_number')
                        ->get(['m.id', 'm.display_name_snapshot as name', 'm.jersey_number as jersey', 'm.position']);
                    foreach ($members as $m) {
                        $kind = $selection[$m->id]['selection'] ?? null;
                        if (in_array($kind, ['starting', 'substitute'], true)) {
                            $safe[] = ['name' => $m->name, 'jersey' => (int) $m->jersey, 'position' => $m->position, 'selection' => $kind];
                        }
                    }
                }
            }
            $result[] = ['name' => $entry['name'] ?? '', 'status' => count($safe) > 0 ? 'published' : 'unavailable', 'players' => $safe];
        }

        return $result;
    }

    /** @return array<string,mixed> */
    public function publicView(stdClass $f): array
    {
        $c = DB::table('competitions')->where('id', $f->competition_id)->firstOrFail();
        if (! $this->validFixture($f, $c)) {
            return ['state' => 'hidden', 'teams' => []];
        }
        if (! $this->kickoffReached($f)) {
            return ['state' => 'before_kickoff', 'teams' => []];
        }
        if (! ($f->lineups_published_at ?? null)) {
            return ['state' => 'hidden', 'teams' => []];
        }

        return ['state' => 'published', 'teams' => $this->safeSelections($f, $f->lineups_published_at)];
    }

    /** @return array<string,mixed> */
    public function committeeView(stdClass $f): array
    {
        $c = DB::table('competitions')->where('id', $f->competition_id)->firstOrFail();
        $season = DB::table('seasons')->where('id', $c->season_id)->firstOrFail();
        $valid = $this->validFixture($f, $c);
        $teams = $valid ? $this->safeSelections($f) : [];
        $published = (bool) ($f->lineups_published_at ?? null);
        $reached = $this->kickoffReached($f);
        $canManage = $valid && ! $c->archived_at && $c->status !== 'archived' && $season->status !== 'archived' && property_exists($f, 'lineups_published_at');

        return ['published' => $published, 'kickoff_reached' => $reached, 'kickoff_iso' => $f->kickoff_at ? Carbon::parse($f->kickoff_at, 'UTC')->toIso8601String() : null, 'server_now' => now()->toIso8601String(), 'can_manage' => $canManage, 'can_publish' => $canManage && $reached && collect($teams)->contains(fn ($t) => count($t['players']) > 0),
            'teams' => array_map(fn ($t) => ['name' => $t['name'], 'available' => $t['status'] === 'published', 'starting' => count(array_filter($t['players'], fn ($p) => $p['selection'] === 'starting')), 'substitutes' => count(array_filter($t['players'], fn ($p) => $p['selection'] === 'substitute'))], $teams)];
    }

    public function change(int $competition, int $fixture, User $actor, bool $publish): void
    {
        abort_unless($actor->role === 'committee' && $actor->is_active && ! $actor->archived_at, 403);
        DB::transaction(function () use ($competition, $fixture, $actor, $publish) {
            $this->roster->row('competitions', $competition, true);
            $f = $this->roster->row('fixtures', $fixture, true);
            abort_unless((int) $f->competition_id === $competition, 404);
            $state = $this->committeeView($f);
            if (! $state['can_manage'] || ($publish && ! $state['can_publish'])) {
                throw ValidationException::withMessages(['general' => __('stage4.public_lineup_unavailable')]);
            }
            if ($state['published'] === $publish) {
                return;
            }
            DB::table('fixtures')->where('id', $fixture)->update(['lineups_published_at' => $publish ? now() : null, 'updated_at' => now()]);
            $this->roster->record($actor, $publish ? 'lineup.public_published' : 'lineup.public_hidden', 'fixture', $fixture, $competition);
        }, 3);
    }
}
