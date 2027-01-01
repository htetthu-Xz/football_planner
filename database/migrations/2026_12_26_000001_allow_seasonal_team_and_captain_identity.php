<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Legacy identity values remain intact, but new Captain profiles have no ID or email.
        Schema::table('player_profiles', function (Blueprint $table) {
            $table->string('student_key', 80)->nullable()->change();
            $table->string('school_email')->nullable()->change();
        });
        // season_teams retains its unique season/name constraint; each new team gets its own identity.
        Schema::table('teams', function (Blueprint $table) {
            $table->dropUnique(['type', 'name']);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Do not discard season-specific identities via rollback.');
    }
};
