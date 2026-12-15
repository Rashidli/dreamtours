<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tour settings brief (Dec 2026): hotels, flights, room / cabin options and instalments on
 * the tour; fuller cruise information; the payment plan a customer accepted. Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tours', function (Blueprint $table) {
            $table->json('hotels')->nullable()->after('activity_level');
            $table->json('flights')->nullable()->after('hotels');
            // Room and cabin codes offered at registration, e.g. ["double","triple","room_5","cabin_b_2"].
            $table->json('room_options')->nullable()->after('flights');
            $table->boolean('instalments_enabled')->default(false)->after('balance_due_days');
        });

        Schema::table('cruise_details', function (Blueprint $table) {
            $table->string('ship_name')->nullable()->after('company');
            $table->json('ship_photos')->nullable()->after('ship_name');
            $table->dateTime('embark_at')->nullable()->after('departure_port');
            $table->string('arrival_port')->nullable()->after('embark_at');
            $table->dateTime('disembark_at')->nullable()->after('arrival_port');
            $table->unsignedSmallInteger('cruise_nights')->nullable()->after('disembark_at');
            $table->unsignedSmallInteger('sea_days')->nullable()->after('cruise_nights');
            $table->json('ports')->nullable()->after('sea_days');
            $table->text('amenities')->nullable()->after('ports');
            $table->text('dining')->nullable()->after('amenities');
            $table->json('itinerary')->nullable()->after('dining');
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->json('payment_plan')->nullable()->after('payment_choice');
            $table->timestamp('payment_plan_sent_at')->nullable()->after('payment_plan');
        });

        // The two trip types the brief adds; hidden on the website until staff switch them on.
        $now = now();
        $order = (int) DB::table('tour_categories')->max('sort_order');
        foreach (['vacation-package' => 'Vacation Package', 'all-inclusive' => 'All-Inclusive Resort'] as $slug => $name) {
            if (DB::table('tour_category_translations')->where('slug', $slug)->exists()) {
                continue;
            }
            $id = DB::table('tour_categories')->insertGetId(['type' => 'tour', 'is_active' => false, 'sort_order' => ++$order, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('tour_category_translations')->insert(['tour_category_id' => $id, 'locale' => 'en', 'name' => $name, 'slug' => $slug]);
        }
    }

    public function down(): void
    {
        // Additive on a live site: nothing is dropped.
    }
};
