<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Accounting (CRM §21): expenses for a departure, shared across departures, or business-wide overhead.
 * Expenses are never deleted — a wrong one is voided with a reason. Additive only.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['list-expenses', 'create-expenses', 'approve-expenses', 'view-finance-dashboard', 'manage-expense-categories'];

    private const GRANTS = ['admin' => self::PERMISSIONS, 'Accountant' => self::PERMISSIONS];

    /** §21 default categories: key => [name, sort] */
    private const CATEGORIES = [
        'vehicle' => 'Coach / vehicle rental', 'fuel' => 'Fuel', 'parking' => 'Parking', 'tolls' => 'Tolls',
        'admissions' => 'Admissions / attractions', 'food' => 'Food, snacks & water', 'wages' => 'Staff / driver / leader wages',
        'guide_fees' => 'Guide fees', 'commissions' => 'Referrals / commissions (manual)', 'marketing' => 'Marketing / ads',
        'payment_fees' => 'Payment processing fees', 'lodging' => 'Lodging', 'refunds' => 'Refunds / credits', 'overhead' => 'Office & overhead', 'other' => 'Other',
    ];

    public function up(): void
    {
        Schema::create('expense_categories', function (Blueprint $t) {
            $t->id();
            $t->string('key', 40)->nullable()->unique();
            $t->string('name', 100);
            $t->boolean('is_active')->default(true);
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->timestamps();
        });

        Schema::create('expenses', function (Blueprint $t) {
            $t->id();
            $t->date('spent_on');
            $t->string('payee', 150);
            $t->foreignId('expense_category_id')->constrained()->restrictOnDelete();
            $t->string('scope', 12)->default('departure'); // departure | shared | overhead
            $t->foreignId('tour_departure_id')->nullable()->constrained()->nullOnDelete(); // scope = departure
            $t->string('allocation', 12)->nullable(); // shared: equal | passengers
            $t->string('description', 500)->nullable();
            $t->decimal('amount', 10, 2); // total paid, tax included
            $t->decimal('tax_amount', 10, 2)->default(0);
            $t->string('currency', 3)->default('CAD');
            $t->string('method', 30);
            $t->string('reference', 120)->nullable();
            $t->string('receipt_path')->nullable(); // private storage
            $t->string('status', 12)->default('pending')->index(); // pending | approved | rejected | void
            $t->string('status_reason')->nullable();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['spent_on', 'status']);
        });

        // A shared expense split over several departures; the parts always add up to the expense amount.
        Schema::create('expense_allocations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('expense_id')->constrained()->cascadeOnDelete();
            $t->foreignId('tour_departure_id')->constrained()->cascadeOnDelete();
            $t->decimal('amount', 10, 2);
            $t->unique(['expense_id', 'tour_departure_id']);
        });

        $now = now();
        $i = 0;
        foreach (self::CATEGORIES as $key => $name) {
            DB::table('expense_categories')->insertOrIgnore(['key' => $key, 'name' => $name, 'is_active' => true, 'sort_order' => ++$i, 'created_at' => $now, 'updated_at' => $now]);
        }
        foreach (self::PERMISSIONS as $name) {
            DB::table('permissions')->insertOrIgnore(['name' => $name, 'guard_name' => 'web', 'group_name' => 'Accounting', 'created_at' => $now, 'updated_at' => $now]);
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
        Schema::dropIfExists('expense_allocations');
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('expense_categories');
        DB::table('permissions')->whereIn('name', self::PERMISSIONS)->delete();
    }
};
