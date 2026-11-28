<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Destination guide library (CRM §16–§17 table, Phase 2): guides for staff and guests, with files. Additive only. */
return new class extends Migration
{
    private const PERMISSIONS = ['list-guides', 'create-guides', 'edit-guides', 'delete-guides'];

    private const GRANTS = ['admin' => self::PERMISSIONS, 'Content Manager' => self::PERMISSIONS, 'Sales Manager' => ['list-guides']];

    public function up(): void
    {
        Schema::create('guides', function (Blueprint $t) {
            $t->id();
            $t->string('title', 180);
            $t->string('slug', 200)->unique();
            $t->foreignId('destination_id')->nullable()->constrained()->nullOnDelete();
            $t->string('audience', 10)->default('staff'); // staff | guests
            $t->boolean('is_published')->default(false); // guests: shown on the website and in messages
            $t->string('summary', 500)->nullable();
            $t->longText('body')->nullable();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('guide_files', function (Blueprint $t) {
            $t->id();
            $t->foreignId('guide_id')->constrained()->cascadeOnDelete();
            $t->string('path');
            $t->string('original_name');
            $t->string('mime', 100)->nullable();
            $t->unsignedInteger('size')->default(0);
            $t->timestamps();
        });
        Schema::create('guide_tour', function (Blueprint $t) {
            $t->foreignId('guide_id')->constrained()->cascadeOnDelete();
            $t->foreignId('tour_id')->constrained()->cascadeOnDelete();
            $t->primary(['guide_id', 'tour_id']);
        });

        $now = now();
        foreach (self::PERMISSIONS as $name) {
            DB::table('permissions')->insertOrIgnore(['name' => $name, 'guard_name' => 'web', 'group_name' => 'Content', 'created_at' => $now, 'updated_at' => $now]);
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
        Schema::dropIfExists('guide_tour');
        Schema::dropIfExists('guide_files');
        Schema::dropIfExists('guides');
        DB::table('permissions')->whereIn('name', self::PERMISSIONS)->delete();
    }
};
