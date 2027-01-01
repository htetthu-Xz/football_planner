<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('training_sessions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('season_team_id')->constrained()->restrictOnDelete();
            $t->string('title', 120);
            $t->string('venue', 160);
            $t->text('instructions')->nullable();
            $t->timestamp('starts_at');
            $t->timestamp('ends_at');
            $t->string('status', 24)->default('scheduled');
            $t->unsignedInteger('revision')->default(0);
            $t->unsignedInteger('window_revision')->default(0);
            $t->foreignId('roster_version_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('delegate_assignment_id')->nullable()->constrained('team_assignments')->restrictOnDelete();
            $t->timestamp('opened_at')->nullable();
            $t->timestamp('closes_at')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->foreignId('finalized_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('finalized_at')->nullable();
            $t->unsignedInteger('official_revision')->default(0);
            $t->text('change_reason')->nullable();
            $t->timestamps();
            $t->index(['season_team_id', 'starts_at']);
        });
        Schema::create('training_attendance', function (Blueprint $t) {
            $t->id();
            $t->foreignId('training_session_id')->constrained()->restrictOnDelete();
            $t->foreignId('roster_member_id')->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->string('name_snapshot', 120);
            $t->unsignedSmallInteger('jersey');
            $t->timestamp('checked_in_at')->nullable();
            $t->string('source', 16)->nullable();
            $t->foreignId('collector_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->text('manual_reason')->nullable();
            $t->string('mark', 16)->nullable();
            $t->timestamps();
            $t->unique(['training_session_id', 'user_id']);
            $t->unique(['training_session_id', 'roster_member_id']);
        });
        Schema::create('training_attendance_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('training_session_id')->constrained()->restrictOnDelete();
            $t->unsignedInteger('revision');
            $t->json('marks');
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->text('reason')->nullable();
            $t->timestamp('finalized_at');
            $t->unique(['training_session_id', 'revision']);
        });
        Schema::create('team_availabilities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('season_team_id')->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->string('status', 24);
            $t->date('starts_on');
            $t->date('ends_on');
            $t->unsignedInteger('revision')->default(1);
            $t->timestamps();
            $t->unique(['season_team_id', 'user_id']);
        });
    }

    public function down(): void
    {
        foreach (['team_availabilities', 'training_attendance_versions', 'training_attendance', 'training_sessions'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
