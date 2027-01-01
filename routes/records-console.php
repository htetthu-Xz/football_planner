<?php

use App\Services\CompetitionRecords;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

Artisan::command('football:backfill-archives {--apply : Explicitly persist verified competition archives}', function () {
    if (! Schema::hasTable('competition_archives')) {
        $this->error('Apply the additive Stage 9A migration first.');
        return 1;
    }
    $apply = (bool) $this->option('apply');
    $records = app(CompetitionRecords::class);
    $counts = ['existing' => 0, 'eligible' => 0, 'incomplete' => 0, 'created' => 0];
    foreach (DB::table('competitions')->whereIn('status', ['completed', 'archived'])->orderBy('id')->pluck('id') as $id) {
        if (DB::table('competition_archives')->where('competition_id', $id)->exists()) {
            $counts['existing']++;
            continue;
        }
        $c = DB::table('competitions')->find($id);
        if (! $c instanceof \stdClass || ! $records->read($c)['complete']) {
            $counts['incomplete']++;
            continue;
        }
        $counts['eligible']++;
        if ($apply) {
            $done = DB::transaction(function () use ($id, $records) {
                $c = DB::table('competitions')->where('id', $id)->lockForUpdate()->first();
                if (! $c || DB::table('competition_archives')->where('competition_id', $id)->exists()) {
                    return false;
                }
                return $records->freeze($c, null, false);
            }, 3);
            if ($done) {
                $counts['created']++;
            } else {
                $counts['incomplete']++;
            }
        }
    }
    $this->line(($apply ? 'Applied' : 'Dry run').': '.json_encode($counts, JSON_THROW_ON_ERROR));
    return 0;
})->purpose('Verify or backfill immutable records from finalized historical competition data.');
