<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 40)->nullable()->unique();
            // Retain historic email for the separately gated roster migration.
            $table->string('email')->nullable()->change();
        });

        // Only username changes. No password, role, timestamps, or relationships are modified.
        DB::transaction(function () {
            $used = [];
            foreach (DB::table('users')->orderBy('id')->lockForUpdate()->get(['id', 'email', 'name']) as $user) {
                $source = $user->email ? Str::before($user->email, '@') : $user->name;
                $base = trim(preg_replace('/[^a-z0-9._]+/', '.', Str::lower(Str::ascii($source))) ?? '', '._');
                $base = substr(strlen($base) >= 3 ? $base : 'user.'.$user->id, 0, 30);
                $candidate = $base;
                $suffix = 1;
                while (isset($used[$candidate])) {
                    $candidate = $base.'.'.$suffix++;
                }
                DB::table('users')->where('id', $user->id)->update(['username' => $candidate]);
                $used[$candidate] = true;
            }
        });
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 40)->nullable(false)->change();
        });
    }

    public function down(): void
    {
        // Never silently strand accounts created under username-only authentication.
        if (DB::table('users')->whereNull('email')->exists()) {
            throw new RuntimeException('Rollback would break username-only users; retain schema and plan a verified data migration.');
        }
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn('username');
            $table->string('email')->nullable(false)->change();
        });
    }
};
