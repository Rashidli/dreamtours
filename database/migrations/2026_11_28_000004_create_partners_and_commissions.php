<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Referral / agent partners and their commissions (CRM §17). Additive only.
 *
 *  partners                     the partner, its code (public referral link ?ref=CODE) and payout details
 *  partner_commission_rules     flat amount per passenger: by tour, by price band, or default; per partner or for all
 *  partner_commissions          the ledger: pending → eligible → approved → paid, or reversed; clawbacks are negative rows
 *  partner_payouts              money paid to a partner, with evidence; a commission row can be in one payout only
 */
return new class extends Migration
{
    private const PERMISSIONS = ['list-partners', 'edit-partners', 'approve-commissions', 'pay-commissions', 'assign-partners', 'view-partner-portal'];

    private const GRANTS = [
        'admin' => ['list-partners', 'edit-partners', 'approve-commissions', 'pay-commissions', 'assign-partners'],
        'Accountant' => ['list-partners', 'approve-commissions', 'pay-commissions'],
        'Sales Manager' => ['list-partners', 'assign-partners'],
        'Referral Partner' => ['view-partner-portal'],
    ];

    public function up(): void
    {
        Schema::create('partners', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->string('name', 150);
            $t->string('company', 150)->nullable();
            $t->string('email')->nullable();
            $t->string('phone', 40)->nullable();
            $t->string('status', 20)->default('active')->index(); // active | paused | inactive
            $t->text('payout_instructions')->nullable();
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('partner_commission_rules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('partner_id')->nullable()->constrained()->cascadeOnDelete(); // null = every partner
            $t->foreignId('tour_id')->nullable()->constrained()->cascadeOnDelete();
            $t->decimal('min_price', 10, 2)->nullable(); // price band on the per-person fare
            $t->decimal('max_price', 10, 2)->nullable();
            $t->decimal('amount_per_passenger', 10, 2);
            $t->boolean('is_active')->default(true);
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('partner_payouts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('partner_id')->constrained()->restrictOnDelete();
            $t->decimal('amount', 10, 2);
            $t->string('currency', 3)->default('CAD');
            $t->date('paid_on');
            $t->string('method', 40);
            $t->string('reference', 120)->nullable();
            $t->string('evidence_path')->nullable(); // private storage
            $t->string('note', 500)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('partner_commissions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('partner_id')->constrained()->restrictOnDelete();
            $t->foreignId('booking_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kind', 20)->default('commission'); // commission | adjustment (clawback or top-up of a paid commission)
            $t->foreignId('rule_id')->nullable()->constrained('partner_commission_rules')->nullOnDelete();
            $t->json('rule_snapshot')->nullable(); // the rule exactly as applied (rate, band, tour) — later edits do not change it
            $t->decimal('rate', 10, 2);
            $t->integer('quantity');
            $t->decimal('amount', 10, 2);
            $t->string('currency', 3)->default('CAD');
            $t->string('status', 20)->default('pending')->index(); // pending | eligible | approved | paid | reversed
            $t->string('note', 500)->nullable();
            $t->timestamp('eligible_at')->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('payout_id')->nullable()->constrained('partner_payouts')->nullOnDelete();
            $t->timestamp('paid_at')->nullable();
            $t->timestamp('reversed_at')->nullable();
            $t->string('reversed_reason')->nullable();
            $t->timestamps();
            $t->index(['booking_id', 'status']);
        });

        Schema::table('bookings', function (Blueprint $t) {
            $t->foreignId('partner_id')->nullable()->after('registration_link_id')->constrained()->nullOnDelete();
        });
        Schema::table('customers', function (Blueprint $t) {
            $t->foreignId('partner_id')->nullable()->constrained()->nullOnDelete();
        });
        Schema::table('leads', function (Blueprint $t) {
            $t->foreignId('partner_id')->nullable()->constrained()->nullOnDelete();
        });
        Schema::table('registration_links', function (Blueprint $t) {
            $t->foreignId('partner_id')->nullable()->after('customer_id')->constrained()->nullOnDelete();
        });
        Schema::table('users', function (Blueprint $t) {
            $t->foreignId('partner_id')->nullable()->constrained()->nullOnDelete(); // a partner's portal login
        });

        $now = now();
        DB::table('roles')->insertOrIgnore(['name' => 'Referral Partner', 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
        foreach (self::PERMISSIONS as $name) {
            DB::table('permissions')->insertOrIgnore(['name' => $name, 'guard_name' => 'web', 'group_name' => 'Partners', 'created_at' => $now, 'updated_at' => $now]);
        }
        foreach (self::GRANTS as $role => $permissions) {
            if ($roleId = DB::table('roles')->where(['name' => $role, 'guard_name' => 'web'])->value('id')) {
                foreach (DB::table('permissions')->whereIn('name', $permissions)->pluck('id') as $permissionId) {
                    DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $roleId]);
                }
            }
        }
        // Default for every partner (§17 example): CAD 5 per passenger. Staff change it or add tour / price-band rules.
        DB::table('partner_commission_rules')->insert(['partner_id' => null, 'tour_id' => null, 'min_price' => null, 'max_price' => null, 'amount_per_passenger' => '5.00', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('settings')->insertOrIgnore(['key' => 'partner_referral_days', 'value' => '30', 'created_at' => $now, 'updated_at' => $now]);
        app()->make(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        foreach (['users', 'registration_links', 'leads', 'customers', 'bookings'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropConstrainedForeignId('partner_id'));
        }
        Schema::dropIfExists('partner_commissions');
        Schema::dropIfExists('partner_payouts');
        Schema::dropIfExists('partner_commission_rules');
        Schema::dropIfExists('partners');
        DB::table('permissions')->whereIn('name', self::PERMISSIONS)->delete();
        DB::table('roles')->where('name', 'Referral Partner')->delete();
        DB::table('settings')->where('key', 'partner_referral_days')->delete();
    }
};
