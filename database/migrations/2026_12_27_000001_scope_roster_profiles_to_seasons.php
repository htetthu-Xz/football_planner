<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $mapping = [];
        foreach (DB::table('player_profiles')->get() as $profile) {
            $seasons = DB::table('roster_members as m')->join('roster_versions as v', 'v.id', '=', 'm.roster_version_id')
                ->join('squads as sq', 'sq.id', '=', 'v.squad_id')->join('season_teams as st', 'st.id', '=', 'sq.season_team_id')
                ->where('m.player_id', $profile->id)->pluck('st.season_id')->all();
            if ($profile->user_id !== null) {
                $user = DB::table('users')->where('id', $profile->user_id)->first();
                if (! $user || $user->role !== 'player' || $user->season_id === null) {
                    throw new RuntimeException('Legacy player account must have an explicit season.');
                }
                $seasons[] = $user->season_id;
            }
            $seasons = array_unique(array_map('intval', $seasons));
            if (count($seasons) !== 1) {
                throw new RuntimeException('Ambiguous legacy player season: profile '.$profile->id);
            }
            $mapping[$profile->id] = reset($seasons);
        }
        if (DB::table('roster_members')->whereNull('player_id')->exists()) {
            throw new RuntimeException('Legacy unlinked roster entries require explicit identity mapping before migration.');
        }
        Schema::table('player_profiles', function (Blueprint $t) {
            $t->foreignId('season_id')->nullable()->constrained('seasons')->restrictOnDelete();
        });
        foreach ($mapping as $id => $season) {
            DB::table('player_profiles')->where('id', $id)->update(['season_id' => $season]);
        }
        Schema::table('player_profiles', function (Blueprint $t) {
            $t->unsignedBigInteger('season_id')->nullable(false)->change();
        });
        Schema::table('roster_members', function (Blueprint $t) {
            $t->string('student_key_snapshot', 80)->nullable()->change();
            $t->string('school_email_snapshot')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('roster_members')->whereNull('student_key_snapshot')->orWhereNull('school_email_snapshot')->exists()) {
            throw new RuntimeException('Seasonal roster entries cannot be converted to legacy identity fields.');
        }
        Schema::table('roster_members', function (Blueprint $t) {
            $t->string('student_key_snapshot', 80)->nullable(false)->change();
            $t->string('school_email_snapshot')->nullable(false)->change();
        });
        Schema::table('player_profiles', function (Blueprint $t) {
            $t->dropConstrainedForeignId('season_id');
        });
    }
};
