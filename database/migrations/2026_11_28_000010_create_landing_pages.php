<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Campaign landing pages (CRM §20): section-based pages at /lp/{slug} whose requests become tagged leads. Additive only. */
return new class extends Migration
{
    private const PERMISSIONS = ['list-landing-pages', 'edit-landing-pages', 'publish-landing-pages'];

    private const GRANTS = ['admin' => self::PERMISSIONS, 'Content Manager' => self::PERMISSIONS, 'Sales Manager' => ['list-landing-pages']];

    public function up(): void
    {
        Schema::create('landing_pages', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 120)->unique();
            $t->string('name', 150); // staff name
            $t->string('kind', 10)->default('single'); // single | multi | promo
            $t->string('status', 10)->default('draft')->index(); // draft | published | archived
            $t->foreignId('tour_id')->nullable()->constrained()->nullOnDelete();
            $t->json('tour_ids')->nullable(); // multi-tour comparison
            $t->foreignId('tour_departure_id')->nullable()->constrained()->nullOnDelete(); // a featured date
            $t->string('headline', 200)->nullable();
            $t->string('subtitle', 300)->nullable();
            $t->string('hero_image')->nullable();
            $t->string('hero_image_mobile')->nullable();
            $t->decimal('promo_price', 10, 2)->nullable(); // display only — never changes a booking price
            $t->string('promo_label', 120)->nullable();
            $t->json('sections')->nullable();
            $t->string('campaign_name', 150)->nullable();
            $t->string('utm_source', 100)->nullable();
            $t->string('utm_medium', 100)->nullable();
            $t->string('utm_campaign', 150)->nullable();
            $t->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete(); // sales employee for its leads
            $t->string('conversion_send_to', 120)->nullable(); // Google Ads "AW-123456789/AbCdEf"
            $t->string('seo_title', 200)->nullable();
            $t->string('seo_description', 300)->nullable();
            $t->boolean('noindex')->default(true); // ad pages stay out of search by default
            $t->timestamp('published_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::table('leads', function (Blueprint $t) {
            $t->foreignId('landing_page_id')->nullable()->constrained()->nullOnDelete();
            $t->string('campaign_name', 150)->nullable();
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
        Schema::table('leads', function (Blueprint $t) {
            $t->dropConstrainedForeignId('landing_page_id');
            $t->dropColumn('campaign_name');
        });
        Schema::dropIfExists('landing_pages');
        DB::table('permissions')->whereIn('name', self::PERMISSIONS)->delete();
    }
};
