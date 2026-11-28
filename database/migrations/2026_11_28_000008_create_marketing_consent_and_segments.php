<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Marketing consent (CRM §19, §24 / CASL), the do-not-contact list, and saved audience segments. Additive only.
 *
 * customers.marketing_opt_in stays the email permission; SMS and WhatsApp get their own. Every change is a row
 * in marketing_consents (who/what/when/where from), so the current state can always be explained.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['list-segments', 'edit-segments', 'manage-suppressions'];

    private const GRANTS = ['admin' => self::PERMISSIONS, 'Sales Manager' => ['list-segments', 'edit-segments']];

    public function up(): void
    {
        Schema::table('customers', function (Blueprint $t) {
            $t->boolean('sms_opt_in')->default(false);
            $t->boolean('whatsapp_opt_in')->default(false);
        });

        Schema::create('marketing_consents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $t->string('channel', 10); // email | sms | whatsapp
            $t->string('status', 10); // granted | withdrawn
            $t->string('purpose', 40)->default('promotions'); // offers, newsletters, upcoming tours
            $t->string('source', 190); // "Booking DT-…", "Unsubscribe link", "Recorded by Jenn", "Import …"
            $t->string('ip', 45)->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('created_at')->nullable();
            $t->index(['customer_id', 'channel', 'id']);
        });

        // Do-not-contact: an address or number that never gets marketing, customer or not.
        Schema::create('marketing_suppressions', function (Blueprint $t) {
            $t->id();
            $t->string('value', 190)->unique(); // lower-case email or digits-only phone
            $t->string('kind', 10); // email | phone
            $t->string('reason', 255)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('segments', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->string('match', 3)->default('all'); // all (AND) | any (OR)
            $t->json('rules');
            $t->string('description', 255)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        // History for consent given before this table existed.
        DB::table('customers')->where('marketing_opt_in', true)->orderBy('id')->each(function ($c) {
            DB::table('marketing_consents')->insert(['customer_id' => $c->id, 'channel' => 'email', 'status' => 'granted', 'purpose' => 'promotions', 'source' => mb_substr((string) ($c->marketing_opt_in_source ?: 'Recorded before consent history'), 0, 190), 'created_at' => $c->marketing_opt_in_at ?? $c->created_at]);
        });

        $now = now();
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
        Schema::dropIfExists('segments');
        Schema::dropIfExists('marketing_suppressions');
        Schema::dropIfExists('marketing_consents');
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn(['sms_opt_in', 'whatsapp_opt_in']));
        DB::table('permissions')->whereIn('name', self::PERMISSIONS)->delete();
    }
};
