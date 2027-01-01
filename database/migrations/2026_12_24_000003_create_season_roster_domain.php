<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('player_profiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->unique()->constrained('users')->restrictOnDelete();
            $t->string('student_key', 80)->unique();
            $t->string('school_email')->unique();
            $t->string('full_name', 120);
            $t->string('class_label', 80);
            $t->string('public_display_name', 120);
            $t->boolean('publication_allowed')->default(true);
            $t->timestamps();
        });
        Schema::create('seasons', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100)->unique();
            $t->date('starts_on');
            $t->date('ends_on');
            $t->string('status', 30)->default('registration');
            $t->timestamps();
        });
        Schema::create('teams', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->string('type', 20)->default('internal');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['type', 'name']);
        });
        Schema::create('season_teams', function (Blueprint $t) {
            $t->id();
            $t->foreignId('season_id')->constrained()->restrictOnDelete();
            $t->foreignId('team_id')->constrained()->restrictOnDelete();
            $t->string('display_name_snapshot', 120);
            $t->string('class_label', 80)->nullable();
            $t->string('status', 30)->default('active');
            $t->timestamps();
            $t->unique(['season_id', 'team_id']);
            $t->unique(['season_id', 'display_name_snapshot']);
        });
        Schema::create('team_assignments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('season_team_id')->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->string('kind', 20);
            $t->foreignId('granted_by')->constrained('users')->restrictOnDelete();
            $t->timestamp('starts_at');
            $t->timestamp('revoked_at')->nullable();
            $t->unsignedTinyInteger('active_slot')->nullable()->default(1);
            $t->unique(['season_team_id', 'kind', 'active_slot']);
            $t->index(['user_id', 'kind', 'active_slot']);
            $t->timestamps();
        });
        Schema::create('competitions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('season_id')->constrained()->restrictOnDelete();
            $t->string('name', 120);
            $t->string('status', 30)->default('draft');
            $t->timestamp('registration_deadline');
            $t->unsignedSmallInteger('min_roster');
            $t->unsignedSmallInteger('max_roster');
            $t->unsignedTinyInteger('players_per_side');
            $t->unsignedTinyInteger('substitutes_limit');
            $t->unsignedBigInteger('current_rule_version_id')->nullable();
            $t->unsignedBigInteger('current_draw_version_id')->nullable();
            $t->timestamp('archived_at')->nullable();
            $t->timestamps();
            $t->unique(['season_id', 'name']);
        });
        Schema::create('squads', function (Blueprint $t) {
            $t->id();
            $t->foreignId('season_team_id')->constrained()->restrictOnDelete();
            $t->foreignId('competition_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('context', 20)->default('internal');
            $t->string('scope_key', 100)->unique();
            $t->unsignedBigInteger('current_roster_version_id')->nullable();
            $t->unsignedBigInteger('published_roster_version_id')->nullable();
            $t->string('status', 30)->default('registered');
            $t->timestamps();
            $t->unique(['season_team_id', 'competition_id']);
        });
        Schema::create('roster_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('squad_id')->constrained()->restrictOnDelete();
            $t->unsignedInteger('version_no');
            $t->unsignedInteger('revision')->default(1);
            $t->string('status', 30)->default('draft');
            $t->foreignId('submitted_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('submitted_at')->nullable();
            $t->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->text('decision_reason')->nullable();
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
            $t->unique(['squad_id', 'version_no']);
            $t->index(['status', 'submitted_at']);
        });
        Schema::create('roster_members', function (Blueprint $t) {
            $t->id();
            $t->foreignId('roster_version_id')->constrained()->restrictOnDelete();
            $t->foreignId('player_id')->nullable()->constrained('player_profiles')->restrictOnDelete();
            $t->string('student_key_snapshot', 80);
            $t->string('school_email_snapshot');
            $t->string('class_label_snapshot', 80);
            $t->string('display_name_snapshot', 120);
            $t->unsignedSmallInteger('jersey_number');
            $t->string('position', 30);
            $t->boolean('public_publishable')->default(true);
            $t->timestamps();
            $t->unique(['roster_version_id', 'student_key_snapshot']);
            $t->unique(['roster_version_id', 'school_email_snapshot']);
            $t->unique(['roster_version_id', 'jersey_number']);
            $t->unique(['roster_version_id', 'player_id']);
        });
        Schema::create('internal_eligibility_claims', function (Blueprint $t) {
            $t->id();
            $t->foreignId('competition_id')->constrained()->restrictOnDelete();
            $t->foreignId('squad_id')->constrained()->restrictOnDelete();
            $t->foreignId('player_id')->constrained('player_profiles')->restrictOnDelete();
            $t->foreignId('roster_member_id')->constrained()->restrictOnDelete();
            $t->unique(['competition_id', 'player_id']);
            $t->unique('roster_member_id');
            $t->index('squad_id');
        });
        Schema::table('squads', function (Blueprint $t) {
            $t->foreign('current_roster_version_id')->references('id')->on('roster_versions')->restrictOnDelete();
            $t->foreign('published_roster_version_id')->references('id')->on('roster_versions')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('squads', function (Blueprint $t) {
            $t->dropForeign(['current_roster_version_id']);
            $t->dropForeign(['published_roster_version_id']);
        });
        foreach (['internal_eligibility_claims', 'roster_members', 'roster_versions', 'squads', 'competitions', 'team_assignments', 'season_teams', 'teams', 'seasons', 'player_profiles'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
