<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            foreach (DB::table('season_teams as st')->join('seasons as s', 's.id', '=', 'st.season_id')->where('s.status', 'registration')->select('st.*')->get() as $team) {
                if (DB::table('squads')->where('scope_key', 'team:'.$team->id)->exists()) {
                    continue;
                }
                $entries = DB::table('squads')->where('season_team_id', $team->id)->whereNotNull('competition_id')->where('context', 'internal')->get();
                $source = null;
                $signature = null;
                foreach ($entries as $entry) {
                    $v = DB::table('roster_versions')->where('id', $entry->current_roster_version_id)->where('status', 'approved')->first();
                    if (! $v) {
                        throw new RuntimeException('Unapproved historical competition entry: resolve team '.$team->id.' before backfill.');
                    }
                    $rows = DB::table('roster_members')->where('roster_version_id', $v->id)->orderBy('player_id')->get(['player_id', 'jersey_number', 'position']);
                    $current = json_encode($rows, JSON_THROW_ON_ERROR);
                    if ($signature !== null && $signature !== $current) {
                        throw new RuntimeException('Conflicting approved historical rosters: review team '.$team->id.' before backfill.');
                    }
                    $signature = $current;
                    $source = $v;
                }
                $captain = DB::table('team_assignments as a')->join('player_profiles as p', 'p.user_id', '=', 'a.user_id')->where('a.season_team_id', $team->id)->where('a.kind', 'captain')->where('a.active_slot', 1)->first(['p.*']);
                if ($source && $captain && ! DB::table('roster_members')->where('roster_version_id', $source->id)->where('player_id', $captain->id)->exists()) {
                    throw new RuntimeException('Assigned Captain absent from legacy approved roster: review team '.$team->id.' before backfill.');
                }
                if (! $source && ! $captain) {
                    continue;
                }
                $id = DB::table('squads')->insertGetId(['season_team_id' => $team->id, 'competition_id' => null, 'context' => 'internal', 'scope_key' => 'team:'.$team->id, 'status' => $source ? 'approved' : 'registered', 'created_at' => now(), 'updated_at' => now()]);
                if ($source) {
                    $version = DB::table('roster_versions')->insertGetId(['squad_id' => $id, 'version_no' => 1, 'revision' => 1, 'status' => 'approved', 'submitted_by' => $source->submitted_by, 'submitted_at' => $source->submitted_at, 'decided_by' => $source->decided_by, 'decided_at' => $source->decided_at, 'created_at' => now(), 'updated_at' => now()]);
                    foreach (DB::table('roster_members')->where('roster_version_id', $source->id)->get(['player_id', 'student_key_snapshot', 'school_email_snapshot', 'class_label_snapshot', 'display_name_snapshot', 'jersey_number', 'position', 'public_publishable']) as $member) {
                        DB::table('roster_members')->insert([...(array) $member, 'roster_version_id' => $version, 'created_at' => now(), 'updated_at' => now()]);
                    }
                    DB::table('squads')->where('id', $id)->update(['current_roster_version_id' => $version]);
                } else {
                    $version = DB::table('roster_versions')->insertGetId(['squad_id' => $id, 'version_no' => 1, 'revision' => 1, 'status' => 'draft', 'created_at' => now(), 'updated_at' => now()]);
                    DB::table('roster_members')->insert(['roster_version_id' => $version, 'player_id' => $captain->id, 'student_key_snapshot' => $captain->student_key, 'school_email_snapshot' => $captain->school_email, 'class_label_snapshot' => $team->class_label, 'display_name_snapshot' => $captain->full_name, 'jersey_number' => 0, 'position' => '', 'public_publishable' => $captain->publication_allowed, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        });
    }

    public function down(): void
    {
        if (DB::table('squads')->where('scope_key', 'like', 'team:%')->exists()) {
            throw new RuntimeException('Team roster data must not be removed by rollback.');
        }
    }
};
