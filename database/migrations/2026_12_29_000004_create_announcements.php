<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('announcements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('season_id')->constrained('seasons')->restrictOnDelete();
            $t->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $t->uuid('request_key');
            $t->unique(['author_id', 'request_key']);
            $t->string('title', 150);
            $t->text('body');
            $t->string('audience', 20);
            $t->json('team_ids');
            $t->boolean('notify_public')->default(false);
            $t->string('status', 20)->default('draft');
            $t->unsignedInteger('revision')->default(1);
            $t->timestamp('published_at')->nullable();
            $t->timestamp('withdrawn_at')->nullable();
            $t->text('reason')->nullable();
            $t->timestamps();
            $t->index(['season_id', 'status', 'published_at']);
        });
        Schema::create('announcement_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('announcement_id')->constrained('announcements')->restrictOnDelete();
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->unsignedInteger('revision');
            $t->string('action', 20);
            $t->json('snapshot');
            $t->text('reason')->nullable();
            $t->timestamp('created_at');
            $t->unique(['announcement_id', 'revision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcement_versions');
        Schema::dropIfExists('announcements');
    }
};
