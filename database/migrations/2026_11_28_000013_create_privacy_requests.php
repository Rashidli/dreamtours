<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CRM §24: data access / correction / deletion requests with an administrative workflow (PIPEDA: answer within
 * 30 days). Deletion anonymises personal details; financial history is kept. Additive only.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['manage-privacy-requests'];

    public function up(): void
    {
        Schema::create('privacy_requests', function (Blueprint $t) {
            $t->id();
            $t->string('reference', 20)->unique();
            $t->string('type', 20);                 // access | correction | deletion
            $t->string('status', 20)->default('new'); // new | verified | completed | rejected
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name', 150);
            $t->string('email', 255)->nullable();
            $t->string('phone', 50)->nullable();
            $t->text('details')->nullable();
            $t->string('source', 20)->default('website'); // website | staff
            $t->date('due_on');
            $t->string('verification_note', 255)->nullable();
            $t->timestamp('verified_at')->nullable();
            $t->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $t->text('outcome')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['status', 'due_on']);
        });
        Schema::table('customers', function (Blueprint $t) {
            $t->timestamp('anonymized_at')->nullable();
        });

        $now = now();
        foreach (self::PERMISSIONS as $name) {
            DB::table('permissions')->insertOrIgnore(['name' => $name, 'guard_name' => 'web', 'group_name' => 'Customers', 'created_at' => $now, 'updated_at' => $now]);
        }
        if ($roleId = DB::table('roles')->where(['name' => 'admin', 'guard_name' => 'web'])->value('id')) {
            foreach (DB::table('permissions')->whereIn('name', self::PERMISSIONS)->pluck('id') as $permissionId) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId]);
            }
        }
        app()->make(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('privacy_requests');
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn('anonymized_at'));
        DB::table('permissions')->whereIn('name', self::PERMISSIONS)->delete();
    }
};
