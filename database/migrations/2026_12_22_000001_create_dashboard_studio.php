<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Customizable dashboard (owner's "Customizable Dashboard" guide, Dec 2026). Layout and configuration only:
 * removing a dashboard, section or widget never touches bookings, payments, customers or tours.
 *
 *  dashboards                saved dashboards (organization ones have owner_user_id null; personal ones belong to a user);
 *                            settings = the 13 general preferences (guide §3 table 2, kept on the dashboard row)
 *  dashboard_sections        titled, collapsible groups of widgets
 *  dashboard_widgets         widget instances (any catalog widget, any number of times, each with its own filters)
 *  dashboard_quick_actions   the shortcut buttons
 *  dashboard_charts          chart definitions (Statistics & Charts studio)
 *  dashboard_alert_rules     configurable alert rules; dashboard_alert_events = their open / resolved occurrences
 *  dashboard_role_access     role × domain access matrix (Roles & Visibility)
 *  dashboard_user_prefs      each person's chosen dashboard and last filters
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dashboards', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->string('purpose')->nullable();
            $t->string('preset_key', 40)->nullable();
            $t->boolean('is_default')->default(false);
            $t->foreignId('owner_user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $t->json('shared_roles')->nullable();
            $t->json('shared_users')->nullable();
            $t->json('settings')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['owner_user_id', 'is_default']);
        });

        Schema::create('dashboard_sections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('dashboard_id')->constrained()->cascadeOnDelete();
            $t->string('key', 60);
            $t->string('title', 120);
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->boolean('is_collapsed')->default(false);
            $t->boolean('is_visible')->default(true);
            $t->timestamps();
            $t->index(['dashboard_id', 'sort_order']);
        });

        Schema::create('dashboard_widgets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('dashboard_id')->constrained()->cascadeOnDelete();
            $t->foreignId('section_id')->nullable()->constrained('dashboard_sections')->nullOnDelete();
            $t->string('type_key', 80);
            $t->boolean('enabled')->default(true);
            $t->string('title', 120)->nullable();
            $t->string('display', 30)->default('number_card');
            $t->string('date_basis', 30)->nullable();
            $t->string('date_range', 30)->default('default');
            $t->json('filters')->nullable();
            $t->boolean('show_customer_count')->default(false);
            $t->boolean('show_comparison')->default(true);
            $t->string('comparison_period', 30)->default('previous_period');
            $t->string('colour', 20)->nullable();
            $t->string('width', 10)->default('w-sm');
            $t->string('click_url')->nullable();
            $t->json('visible_roles')->nullable();
            $t->unsignedInteger('position')->default(0);
            $t->unsignedInteger('mobile_position')->nullable();
            $t->boolean('mobile_hidden')->default(false);
            $t->boolean('is_locked')->default(false);
            $t->timestamps();
            $t->index(['dashboard_id', 'position']);
        });

        Schema::create('dashboard_quick_actions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('dashboard_id')->constrained()->cascadeOnDelete();
            $t->string('action_key', 60);
            $t->string('label', 60);
            $t->boolean('enabled')->default(true);
            $t->string('colour', 20)->nullable();
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->timestamps();
            $t->unique(['dashboard_id', 'action_key']);
        });

        Schema::create('dashboard_charts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('dashboard_id')->constrained()->cascadeOnDelete();
            $t->string('template_key', 60)->nullable();
            $t->string('name', 120);
            $t->string('source', 40);
            $t->string('metric', 40);
            $t->string('group_by', 40);
            $t->string('chart_type', 20)->default('bar');
            $t->string('date_range', 30)->default('this_year');
            $t->string('compare_with', 30)->default('none');
            $t->unsignedBigInteger('category_id')->nullable();
            $t->string('booking_status', 30)->default('all');
            $t->boolean('show_values')->default(false);
            $t->boolean('show_percentages')->default(false);
            $t->boolean('show_legend')->default(true);
            $t->string('colour_scheme', 40)->default('dreamtour');
            $t->string('width', 10)->default('w-lg');
            $t->boolean('enabled')->default(true);
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->timestamps();
        });

        Schema::create('dashboard_alert_rules', function (Blueprint $t) {
            $t->id();
            $t->string('key', 60)->nullable()->unique();
            $t->string('name', 120);
            $t->string('module', 40);
            $t->unsignedBigInteger('category_id')->nullable();
            $t->string('priority', 10)->default('medium');
            $t->string('colour', 20)->nullable();
            $t->boolean('enabled')->default(true);
            $t->boolean('show_on_dashboard')->default(true);
            $t->boolean('show_sidebar_badge')->default(true);
            $t->boolean('email_notification')->default(false);
            $t->json('recipients')->nullable();
            $t->string('repeat_frequency', 20)->default('daily');
            $t->boolean('stop_when_resolved')->default(true);
            $t->json('conditions')->nullable();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('dashboard_alert_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('rule_id')->constrained('dashboard_alert_rules')->cascadeOnDelete();
            $t->string('subject_type', 60)->nullable();
            $t->unsignedBigInteger('subject_id')->nullable();
            // Set while the event is open and cleared when it resolves, so one subject has at most one open event per rule.
            $t->string('open_key', 150)->nullable()->unique();
            $t->string('label')->nullable();
            $t->string('message');
            $t->string('url')->nullable();
            $t->decimal('current_value', 12, 2)->nullable();
            $t->decimal('threshold_value', 12, 2)->nullable();
            $t->string('status', 12)->default('active');
            $t->timestamp('first_triggered_at')->nullable();
            $t->timestamp('last_seen_at')->nullable();
            $t->timestamp('last_notified_at')->nullable();
            $t->timestamp('resolved_at')->nullable();
            $t->foreignId('dismissed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['status', 'rule_id']);
        });

        Schema::create('dashboard_role_access', function (Blueprint $t) {
            $t->id();
            $t->string('role_name', 60);
            $t->string('domain', 40);
            $t->string('access', 12);
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['role_name', 'domain']);
        });

        Schema::create('dashboard_user_prefs', function (Blueprint $t) {
            $t->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $t->foreignId('dashboard_id')->nullable()->constrained()->nullOnDelete();
            $t->json('filters')->nullable();
            $t->timestamps();
        });

        // manage-dashboards: change organization dashboards, alert rules and the access matrix. Everyone with the
        // dashboard can still make personal dashboards.
        $now = now();
        DB::table('permissions')->insertOrIgnore(['name' => 'manage-dashboards', 'guard_name' => 'web', 'group_name' => 'Settings', 'created_at' => $now, 'updated_at' => $now]);
        $permission = DB::table('permissions')->where(['name' => 'manage-dashboards', 'guard_name' => 'web'])->value('id');
        foreach (DB::table('roles')->whereIn('name', ['admin'])->pluck('id') as $role) {
            DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permission, 'role_id' => $role]);
        }
        app()->make(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('dashboard_user_prefs');
        Schema::dropIfExists('dashboard_role_access');
        Schema::dropIfExists('dashboard_alert_events');
        Schema::dropIfExists('dashboard_alert_rules');
        Schema::dropIfExists('dashboard_charts');
        Schema::dropIfExists('dashboard_quick_actions');
        Schema::dropIfExists('dashboard_widgets');
        Schema::dropIfExists('dashboard_sections');
        Schema::dropIfExists('dashboards');
        DB::table('permissions')->where('name', 'manage-dashboards')->delete();
    }
};
