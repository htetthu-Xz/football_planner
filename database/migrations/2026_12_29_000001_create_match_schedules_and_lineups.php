<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fixtures', function (Blueprint $t) {
            $t->id();
            $t->foreignId('competition_id')->constrained()->restrictOnDelete();
            $t->foreignId('rule_version_id')->constrained('competition_rule_versions')->restrictOnDelete();
            $t->foreignId('draw_version_id')->nullable()->constrained('competition_draw_versions')->restrictOnDelete();
            $t->unsignedInteger('source_index');
            $t->json('source');
            $t->foreignId('home_squad_id')->nullable()->constrained('squads')->restrictOnDelete();
            $t->foreignId('away_squad_id')->nullable()->constrained('squads')->restrictOnDelete();
            $t->unsignedSmallInteger('duration_minutes');
            $t->timestamp('kickoff_at')->nullable();
            $t->string('venue', 160)->nullable();
            $t->timestamp('published_at')->nullable();
            $t->timestamp('superseded_at')->nullable();
            $t->timestamp('started_at')->nullable();
            $t->string('status', 24)->default('scheduled');
            $t->unsignedInteger('revision')->default(0);
            $t->timestamps();
            $t->unique(['rule_version_id', 'source_index']);
            $t->index(['competition_id', 'superseded_at', 'kickoff_at']);
        });
        Schema::create('fixture_schedule_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('fixture_id')->constrained()->restrictOnDelete();
            $t->unsignedInteger('revision');
            $t->timestamp('kickoff_at');
            $t->string('venue', 160);
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->text('reason')->nullable();
            $t->timestamp('published_at');
            $t->unique(['fixture_id', 'revision']);
        });
        Schema::create('match_lineups', function (Blueprint $t) {
            $t->id();
            $t->foreignId('fixture_id')->constrained()->restrictOnDelete();
            $t->foreignId('squad_id')->constrained()->restrictOnDelete();
            $t->foreignId('roster_version_id')->constrained()->restrictOnDelete();
            $t->unsignedInteger('revision')->default(0);
            $t->string('status', 24)->default('draft');
            $t->json('selection');
            $t->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $t->timestamp('submitted_at')->nullable();
            $t->timestamps();
            $t->unique(['fixture_id', 'squad_id']);
        });
        Schema::create('match_lineup_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('match_lineup_id')->constrained()->restrictOnDelete();
            $t->unsignedInteger('revision');
            $t->json('selection');
            $t->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $t->timestamp('submitted_at');
            $t->unique(['match_lineup_id', 'revision']);
        });
    }

    public function down(): void
    {
        foreach (['match_lineup_versions', 'match_lineups', 'fixture_schedule_versions', 'fixtures'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
