<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('role', 24)->default('player')->index();
            $t->boolean('is_active')->default(true)->index();
            $t->boolean('must_change_password')->default(true);
            $t->unsignedInteger('auth_version')->default(1);
            $t->string('locale', 8)->default('en');
            $t->string('theme', 8)->default('light');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropIndex(['role']);
            $t->dropIndex(['is_active']);
            $t->dropColumn(['role', 'is_active', 'must_change_password', 'auth_version', 'locale', 'theme']);
        });
    }
};
