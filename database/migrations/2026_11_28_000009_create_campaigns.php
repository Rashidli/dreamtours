<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Email campaigns to a segment (CRM §19). Each recipient is a row in `messages` (source campaign:{id}). Additive only. */
return new class extends Migration
{
    private const PERMISSIONS = ['list-campaigns', 'edit-campaigns', 'send-campaigns'];

    private const GRANTS = ['admin' => self::PERMISSIONS, 'Sales Manager' => ['list-campaigns', 'edit-campaigns']];

    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $t) {
            $t->id();
            $t->string('name', 150);
            $t->foreignId('segment_id')->nullable()->constrained()->nullOnDelete();
            $t->json('segment_snapshot')->nullable(); // the rules exactly as used when it was sent
            $t->string('channel', 10)->default('email');
            $t->string('subject', 200)->nullable();
            $t->text('body')->nullable();
            $t->string('status', 12)->default('draft')->index(); // draft | scheduled | sending | sent | cancelled
            $t->timestamp('scheduled_at')->nullable();
            $t->timestamp('started_at')->nullable();
            $t->unsignedInteger('audience_count')->default(0);
            $t->unsignedSmallInteger('rate_per_minute')->default(60);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        $now = now();
        DB::table('settings')->insertOrIgnore(['key' => 'campaign_rate_per_minute', 'value' => '60', 'created_at' => $now, 'updated_at' => $now]);
        foreach (self::PERMISSIONS as $name) {
            DB::table('permissions')->insertOrIgnore(['name' => $name, 'guard_name' => 'web', 'group_name' => 'Marketing', 'created_at' => $now, 'updated_at' => $now]);
        }
        foreach (self::GRANTS as $role => $permissions) {
            if ($roleId = DB::table('roles')->where(['name' => $role, 'guard_name' => 'web'])->value('id')) {
                foreach (DB::table('permissions')->whereIn('name', $permissions)->pluck('id') as $permissionId) {
                    DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId]);
                }
            }
        }
        app()->make(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('campaigns');
        DB::table('settings')->where('key', 'campaign_rate_per_minute')->delete();
        DB::table('permissions')->whereIn('name', self::PERMISSIONS)->delete();
    }
};
