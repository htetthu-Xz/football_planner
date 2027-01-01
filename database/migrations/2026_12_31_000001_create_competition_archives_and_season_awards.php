<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('competition_archives', function (Blueprint $t) {
            $t->id();
            $t->foreignId('competition_id')->unique()->constrained('competitions')->restrictOnDelete();
            $t->foreignId('rule_version_id')->constrained('competition_rule_versions')->restrictOnDelete();
            $t->foreignId('draw_version_id')->nullable()->constrained('competition_draw_versions')->restrictOnDelete();
            $t->foreignId('frozen_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->json('references_json');
            $t->json('records_json');
            $t->timestamp('frozen_at');
        });
        Schema::create('season_awards', function (Blueprint $t) {
            $t->id();
            $t->foreignId('season_id')->constrained('seasons')->restrictOnDelete();
            $t->foreignId('competition_id')->nullable()->constrained('competitions')->restrictOnDelete();
            $t->foreignId('player_id')->constrained('player_profiles')->restrictOnDelete();
            $t->foreignId('roster_member_id')->constrained('roster_members')->restrictOnDelete();
            $t->foreignId('season_team_id')->constrained('season_teams')->restrictOnDelete();
            $t->string('player_name', 120);
            $t->string('team_name', 120);
            $t->unsignedSmallInteger('jersey');
            $t->string('category', 40);
            $t->string('custom_title', 120)->nullable();
            $t->text('note')->nullable();
            $t->string('status', 16)->default('draft');
            $t->char('active_key', 64)->nullable()->unique();
            $t->unsignedInteger('revision')->default(1);
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->foreignId('published_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->foreignId('withdrawn_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('published_at')->nullable();
            $t->timestamp('withdrawn_at')->nullable();
            $t->text('withdraw_reason')->nullable();
            $t->timestamps();
            $t->index(['season_id', 'competition_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('season_awards');
        Schema::dropIfExists('competition_archives');
    }
};
