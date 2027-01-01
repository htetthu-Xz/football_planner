<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('season_teams', function (Blueprint $table) {
            $table->unsignedSmallInteger('min_roster')->default(1);
            $table->unsignedSmallInteger('max_roster')->default(99);
        });

        // Preserve existing roster eligibility. Teams without prior competition entries
        // retain the historical team-wide 1–99 limits. Existing entries provide the
        // widest historically accepted range, expanded to include the current roster.
        DB::table('season_teams')->orderBy('id')->chunkById(100, function ($teams) {
            foreach ($teams as $team) {
                $bounds = DB::table('squads as sq')->join('competitions as c', 'c.id', '=', 'sq.competition_id')
                    ->where('sq.season_team_id', $team->id)->selectRaw('MIN(c.min_roster) AS minimum, MAX(c.max_roster) AS maximum')->first();
                if ($bounds->minimum === null || $bounds->maximum === null) {
                    continue;
                }
                $latest = DB::table('roster_versions as v')->join('squads as sq', 'sq.id', '=', 'v.squad_id')
                    ->where('sq.season_team_id', $team->id)->whereNull('sq.competition_id')->orderByDesc('v.version_no')->first(['v.id']);
                $count = $latest ? DB::table('roster_members')->where('roster_version_id', $latest->id)->count() : 0;
                DB::table('season_teams')->where('id', $team->id)->update([
                    'min_roster' => max(1, $count > 0 ? min((int) $bounds->minimum, $count) : (int) $bounds->minimum),
                    'max_roster' => min(99, max((int) $bounds->maximum, $count)),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('season_teams', fn (Blueprint $table) => $table->dropColumn(['min_roster', 'max_roster']));
    }
};
