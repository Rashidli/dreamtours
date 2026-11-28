<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** CRM §25 resilience: error reporting, scheduled-job / queue heartbeats, backups. Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        // One row per distinct error (same class + file + line), counted — not one row per occurrence.
        Schema::create('system_errors', function (Blueprint $t) {
            $t->id();
            $t->string('fingerprint', 40)->unique();
            $t->string('class', 255);
            $t->text('message');
            $t->string('file', 500)->nullable();
            $t->unsignedInteger('line')->nullable();
            $t->string('url', 500)->nullable();
            $t->unsignedInteger('count')->default(1);
            $t->timestamp('first_seen_at');
            $t->timestamp('last_seen_at')->index();
            $t->timestamp('resolved_at')->nullable();
            $t->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
        });
        // Last success / failure of the scheduler, each scheduled command, the queue worker and the backup.
        Schema::create('system_heartbeats', function (Blueprint $t) {
            $t->id();
            $t->string('key', 120)->unique();
            $t->timestamp('last_ok_at')->nullable();
            $t->timestamp('last_failed_at')->nullable();
            $t->text('last_error')->nullable();
            $t->json('meta')->nullable();
            $t->timestamp('updated_at')->nullable();
        });
        $now = now();
        DB::table('permissions')->insertOrIgnore(['name' => 'view-system-health', 'guard_name' => 'web', 'group_name' => 'Settings', 'created_at' => $now, 'updated_at' => $now]);
        app()->make(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('system_errors');
        Schema::dropIfExists('system_heartbeats');
        DB::table('permissions')->where('name', 'view-system-health')->delete();
    }
};
