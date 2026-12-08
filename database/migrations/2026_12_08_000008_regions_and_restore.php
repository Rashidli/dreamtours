<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Sprint note 46 (restore deleted records) and 47 (regional managers limited to their destinations and tours). */
return new class extends Migration
{
    private const REGIONAL = ['list-tours', 'list-tour-departures', 'list-assigned-departures', 'list-bookings', 'edit-bookings', 'create-bookings', 'list-customers', 'create-customers', 'edit-customers',
        'list-leads', 'create-leads', 'edit-leads', 'list-payments', 'record-payments', 'list-messages', 'send-messages', 'manage-registration-links', 'edit-trip-times'];

    public function up(): void
    {
        Schema::create('user_destinations', function (Blueprint $t) {
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('destination_id')->constrained()->cascadeOnDelete();
            $t->primary(['user_id', 'destination_id']);
        });
        Schema::create('user_tours', function (Blueprint $t) {
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('tour_id')->constrained()->cascadeOnDelete();
            $t->primary(['user_id', 'tour_id']);
        });

        $now = now();
        DB::table('permissions')->insertOrIgnore(['name' => 'restore-deleted', 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
        if ($admin = DB::table('roles')->where(['name' => 'admin', 'guard_name' => 'web'])->value('id')) {
            DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => DB::table('permissions')->where('name', 'restore-deleted')->value('id'), 'role_id' => $admin]);
        }
        DB::table('roles')->insertOrIgnore(['name' => 'Regional Manager', 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
        $role = DB::table('roles')->where(['name' => 'Regional Manager', 'guard_name' => 'web'])->value('id');
        foreach (DB::table('permissions')->whereIn('name', self::REGIONAL)->pluck('id') as $permissionId) {
            DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $role]);
        }
        app()->make(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('user_tours');
        Schema::dropIfExists('user_destinations');
        DB::table('permissions')->where('name', 'restore-deleted')->delete();
        app()->make(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
