<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Secure short-lived registration links (CRM §18). Only a hash of the token is searchable; the token itself is
 * kept encrypted so staff can copy an active link again. Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registration_links', function (Blueprint $t) {
            $t->id();
            $t->char('token_hash', 64)->unique();
            $t->text('token_encrypted');
            $t->foreignId('tour_departure_id')->constrained()->cascadeOnDelete();
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->string('source', 60)->nullable();
            $t->string('note')->nullable();
            $t->boolean('single_use')->default(true);
            $t->timestamp('expires_at');
            $t->timestamp('opened_at')->nullable();
            $t->unsignedInteger('uses')->default(0);
            $t->timestamp('used_at')->nullable();
            $t->foreignId('booking_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('revoked_at')->nullable();
            $t->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('replaced_by')->nullable()->constrained('registration_links')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['tour_departure_id', 'expires_at']);
        });
        Schema::table('bookings', function (Blueprint $t) {
            $t->foreignId('registration_link_id')->nullable()->after('source')->constrained()->nullOnDelete();
        });

        $now = now();
        DB::table('settings')->insertOrIgnore([
            ['key' => 'registration_link_minutes', 'value' => '15', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'registration_link_grace_minutes', 'value' => '30', 'created_at' => $now, 'updated_at' => $now],
        ]);
        DB::table('permissions')->insertOrIgnore(['name' => 'manage-registration-links', 'guard_name' => 'web', 'group_name' => 'Tours & CRM', 'created_at' => $now, 'updated_at' => $now]);
        $permission = DB::table('permissions')->where('name', 'manage-registration-links')->value('id');
        foreach (['admin', 'Sales Manager'] as $role) {
            if ($roleId = DB::table('roles')->where(['name' => $role, 'guard_name' => 'web'])->value('id')) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permission, 'role_id' => $roleId]);
            }
        }
        app()->make(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('bookings', fn (Blueprint $t) => $t->dropConstrainedForeignId('registration_link_id'));
        Schema::dropIfExists('registration_links');
        DB::table('settings')->whereIn('key', ['registration_link_minutes', 'registration_link_grace_minutes'])->delete();
        DB::table('permissions')->where('name', 'manage-registration-links')->delete();
    }
};
