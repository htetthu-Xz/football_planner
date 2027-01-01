<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Resolve legacy rows before MySQL DDL (which implicitly commits).
        // An explicit mapping is supplied by the operator only for unassigned users.
        $overrides = json_decode((string) (getenv('FOOTBALL_LEGACY_SEASON_MAP') ?: '{}'), true, 512, JSON_THROW_ON_ERROR);
        $map = [];
        foreach (DB::table('users')->whereIn('role', ['coach', 'player'])->get(['id', 'role']) as $user) {
            $assigned = DB::table('team_assignments as a')->join('season_teams as st', 'st.id', '=', 'a.season_team_id')->where('a.user_id', $user->id)->pluck('st.season_id');
            $rostered = DB::table('player_profiles as p')->join('roster_members as m', 'm.player_id', '=', 'p.id')->join('roster_versions as v', 'v.id', '=', 'm.roster_version_id')->join('squads as sq', 'sq.id', '=', 'v.squad_id')->join('season_teams as st', 'st.id', '=', 'sq.season_team_id')->where('p.user_id', $user->id)->pluck('st.season_id');
            $choices = $assigned->merge($rostered)->map(fn ($id) => (int) $id)->unique()->values();
            $override = $overrides[$user->id] ?? null;
            if ($choices->count() > 1 || ($choices->count() === 1 && $override !== null && (int) $override !== $choices->first())) {
                throw new RuntimeException("Ambiguous season history for user {$user->id}; migration stopped before DDL.");
            }
            $season = $choices->first() ?? $override;
            if (! $season || ! DB::table('seasons')->where('id', $season)->exists()) {
                throw new RuntimeException("Explicit season mapping required for user {$user->id}; migration stopped before DDL.");
            }
            $map[$user->id] = (int) $season;
        }
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('season_id')->nullable()->constrained('seasons')->restrictOnDelete();
            $table->timestamp('archived_at')->nullable();
            $table->index(['season_id', 'role', 'archived_at']);
        });
        DB::transaction(function () use ($map) {
            foreach ($map as $id => $season) {
                DB::table('users')->where('id', $id)->update(['season_id' => $season]);
                if (DB::table('seasons')->where('id', $season)->where('status', 'archived')->exists()) {
                    DB::table('users')->where('id', $id)->update(['archived_at' => now(), 'is_active' => false, 'auth_version' => DB::raw('auth_version + 1'), 'remember_token' => null]);
                    DB::table('sessions')->where('user_id', $id)->delete();
                }
            }
        });
    }

    public function down(): void
    {
        // Removing this field would erase archive and identity scope; do not silently downgrade.
        throw new RuntimeException('Season account lifecycle requires an explicit reviewed rollback.');
    }
};
