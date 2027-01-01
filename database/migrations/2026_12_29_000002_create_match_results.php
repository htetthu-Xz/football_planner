<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fixtures', function (Blueprint $t) {
            $t->unsignedSmallInteger('live_home')->nullable();
            $t->unsignedSmallInteger('live_away')->nullable();
            $t->timestamp('ended_at')->nullable();
            $t->unsignedInteger('official_revision')->default(0);
            $t->json('report_draft')->nullable();
        });
        Schema::create('match_result_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('fixture_id')->constrained()->restrictOnDelete();
            $t->unsignedInteger('revision');
            $t->json('report');
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->text('reason')->nullable();
            $t->timestamp('finalized_at');
            $t->unique(['fixture_id', 'revision']);
        });
        Schema::create('competition_tie_resolutions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('competition_id')->constrained()->restrictOnDelete();
            $t->foreignId('rule_version_id')->constrained('competition_rule_versions')->restrictOnDelete();
            $t->string('group_key', 32);
            $t->string('fingerprint', 64);
            $t->json('ranking');
            $t->text('evidence');
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->timestamp('resolved_at');
            $t->unique(['rule_version_id', 'group_key', 'fingerprint'], 'tie_resolution_key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('competition_tie_resolutions');
        Schema::dropIfExists('match_result_versions');
        Schema::table('fixtures', fn (Blueprint $t) => $t->dropColumn(['live_home', 'live_away', 'ended_at', 'official_revision', 'report_draft']));
    }
};
