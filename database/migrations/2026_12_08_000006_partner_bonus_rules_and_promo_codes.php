<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint note 35: rates for one trip date, volume (booster) bonuses, and partner promo codes. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partner_commission_rules', function (Blueprint $t) {
            $t->string('kind', 10)->default('rate')->after('id'); // rate | booster
            $t->foreignId('tour_departure_id')->nullable()->after('tour_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('min_passengers')->nullable()->after('max_price'); // booster: from this many sold on one date
        });
        Schema::table('partner_commissions', function (Blueprint $t) {
            $t->foreignId('tour_departure_id')->nullable()->after('booking_id')->constrained()->nullOnDelete(); // booster rows
        });
        Schema::create('partner_promo_codes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('partner_id')->constrained()->cascadeOnDelete();
            $t->string('code', 40)->unique();
            $t->foreignId('tour_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('tour_departure_id')->nullable()->constrained()->cascadeOnDelete();
            $t->boolean('is_active')->default(true);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_promo_codes');
        Schema::table('partner_commissions', fn (Blueprint $t) => $t->dropConstrainedForeignId('tour_departure_id'));
        Schema::table('partner_commission_rules', function (Blueprint $t) {
            $t->dropConstrainedForeignId('tour_departure_id');
            $t->dropColumn(['kind', 'min_passengers']);
        });
    }
};
