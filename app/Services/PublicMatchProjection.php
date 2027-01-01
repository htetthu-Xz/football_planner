<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use stdClass;

class PublicMatchProjection
{
    public function __construct(private MatchSchedule $schedule, private MatchResults $results, private ResultProgression $progression) {}

    /** @return array<string,mixed>|null */
    public function source(stdClass $c): ?array
    {
        if (! $c->current_rule_version_id) {
            return null;
        }
        $source = $this->schedule->source($c);

        return $source && (int) $source['rule_id'] === (int) $c->current_rule_version_id ? $source : null;
    }

    /** @return list<array<string,mixed>> */
    public function fixtures(stdClass $c, ?int $id = null): array
    {
        $source = $this->source($c);
        if (! $source) {
            return [];
        }
        $q = DB::table('fixtures')->where('competition_id', $c->id)->where('rule_version_id', $source['rule_id'])
            ->whereNull('superseded_at')->whereNotNull('published_at');
        if ($source['draw_id'] === null) {
            $q->whereNull('draw_version_id');
        } else {
            $q->where('draw_version_id', $source['draw_id']);
        }
        if ($id !== null) {
            $q->where('id', $id);
        }
        $fixtures = $q->orderBy('source_index')->get();
        $views = $this->results->views($c, $fixtures);
        $rows = $fixtures->keyBy('id');

        return array_map(function ($v) use ($c, $rows) {
            $f = $rows->get($v['id']);
            $official = $v['status'] === 'finalized' ? $this->progression->report($f) : null;
            $score = $official ? [(int) $official['home'], (int) $official['away']] : (in_array($v['status'], ['live', 'awaiting_result'], true) && $v['live_home'] !== null && $v['live_away'] !== null ? [(int) $v['live_home'], (int) $v['live_away']] : null);
            $penalties = $official && $official['penalty_home'] !== null ? [(int) $official['penalty_home'], (int) $official['penalty_away']] : null;

            return ['id' => $v['id'], 'index' => (int) $f->source_index, 'competition_id' => (int) $c->id, 'competition' => $c->name, 'phase' => $v['phase'],
                'home' => $v['home'], 'away' => $v['away'], 'home_id' => $v['home_id'] ? (int) $v['home_id'] : null, 'away_id' => $v['away_id'] ? (int) $v['away_id'] : null,
                'kickoff' => $v['kickoff'], 'kickoff_iso' => $v['kickoff_iso'], 'venue' => $v['venue'], 'status' => $v['status'], 'score' => $score, 'penalties' => $penalties];
        }, $views);
    }

    public function publicCompetition(int $id): stdClass
    {
        $c = DB::table('competitions')->where('id', $id)->whereNotNull('current_rule_version_id')->whereIn('status', ['rules_published', 'drawn', 'live', 'completed', 'archived'])->first();
        abort_unless($c !== null, 404);

        return $c;
    }

    /** @return array<string,mixed> */
    public function match(int $id): array
    {
        $f = DB::table('fixtures')->where('id', $id)->whereNotNull('published_at')->whereNull('superseded_at')->first();
        abort_unless($f !== null, 404);
        $matches = $this->fixtures($this->publicCompetition((int) $f->competition_id), $id);
        abort_unless(count($matches) === 1, 404);

        return $matches[0];
    }
}
