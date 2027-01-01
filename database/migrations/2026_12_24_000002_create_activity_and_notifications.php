<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->string('action_key', 80);
            $t->string('entity_type', 80);
            $t->unsignedBigInteger('entity_id');
            $t->unsignedBigInteger('scope_id')->nullable();
            $t->string('request_key', 100)->nullable();
            $t->json('before_safe_json')->nullable();
            $t->json('after_safe_json')->nullable();
            $t->text('reason')->nullable();
            $t->timestamp('occurred_at');
            $t->index(['entity_type', 'entity_id', 'occurred_at']);
        });
        Schema::create('notifications', function (Blueprint $t) {
            $t->id();
            $t->foreignId('recipient_id')->constrained('users')->restrictOnDelete();
            $t->string('event_key', 160);
            $t->string('source_type', 80);
            $t->unsignedBigInteger('source_id');
            $t->unsignedInteger('source_revision')->default(1);
            $t->string('title_key', 100);
            $t->json('safe_payload_json')->nullable();
            $t->string('target_ref', 200)->nullable();
            $t->timestamp('created_at');
            $t->timestamp('read_at')->nullable();
            $t->timestamp('superseded_at')->nullable();
            $t->unique(['recipient_id', 'event_key']);
            $t->index(['recipient_id', 'read_at', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('audit_events');
    }
};
