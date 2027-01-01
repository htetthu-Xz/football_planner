<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('competition_rule_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('competition_id')->constrained()->restrictOnDelete();
            $t->unsignedInteger('version_no');
            $t->foreignId('published_by')->constrained('users')->restrictOnDelete();
            $t->json('rules');
            $t->json('entrants');
            $t->text('revision_reason')->nullable();
            $t->timestamp('published_at');
            $t->unique(['competition_id', 'version_no']);
        });
        Schema::create('competition_draw_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('competition_id')->constrained()->restrictOnDelete();
            $t->foreignId('rule_version_id')->unique()->constrained('competition_rule_versions')->restrictOnDelete();
            $t->unsignedInteger('version_no');
            $t->foreignId('drawn_by')->constrained('users')->restrictOnDelete();
            $t->json('allocation');
            $t->json('fixtures');
            $t->timestamp('drawn_at');
            $t->unique(['competition_id', 'version_no']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('competition_draw_versions');
        Schema::dropIfExists('competition_rule_versions');
    }
};
