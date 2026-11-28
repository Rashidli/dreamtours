<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tour-day plan and timed guest alerts (CRM §13). Additive only.
 *
 *  departure_stops          the real, dated schedule of one departure (built from the tour itinerary, then edited)
 *  departure_stop_changes   every time change: old, new, who, when, why, and the guests it was sent to
 *  tour_departures.trip_alerts_on   per-date switch for automatic return-to-bus / departure reminders (off by default)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departure_stops', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tour_departure_id')->constrained()->cascadeOnDelete();
            $t->foreignId('tour_itinerary_item_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedSmallInteger('day_number')->default(1);
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->string('name', 150);
            $t->string('meeting_place', 200)->nullable();
            $t->timestamp('arrive_at')->nullable();
            $t->timestamp('return_at')->nullable(); // back on the bus / leave this stop
            $t->text('instructions')->nullable();   // for guests
            $t->text('leader_notes')->nullable();   // staff only
            $t->string('map_url', 500)->nullable();
            $t->boolean('is_cancelled')->default(false);
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['tour_departure_id', 'arrive_at']);
        });

        Schema::create('departure_stop_changes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('departure_stop_id')->constrained()->cascadeOnDelete();
            $t->string('field', 20); // arrive_at | return_at | cancelled
            $t->timestamp('old_value')->nullable();
            $t->timestamp('new_value')->nullable();
            $t->string('reason', 255)->nullable();
            $t->boolean('notified')->default(false);
            $t->unsignedInteger('recipients')->default(0);
            $t->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at')->nullable();
        });

        Schema::table('tour_departures', function (Blueprint $t) {
            $t->boolean('trip_alerts_on')->default(false);
        });

        $now = now();
        DB::table('settings')->insertOrIgnore([
            ['key' => 'trip_return_reminder_minutes', 'value' => '30,15', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'trip_departure_reminder_minutes', 'value' => '120', 'created_at' => $now, 'updated_at' => $now],
        ]);

        // Message templates for the day. The generic "Trip-day time update" gets the stop details (only if nobody edited it).
        $sign = "\n\nThank you,\nDreamTour\n{DreamTour Phone}";
        $stopBody = "Hello {Customer First Name},\n\nA time on today's trip has changed.\n\n{Stop Name}: {Time Label} is now {New Time} (was {Old Time}).\nMeeting place: {Meeting Place}\n\n{Stop Instructions}\n\nQuestions? Your tour leader: {Leader Name} {Leader Phone}".$sign;
        $tpl = DB::table('message_templates')->where('key', 'stop_timing')->first();
        if ($tpl && (int) $tpl->version === 1) {
            DB::table('message_templates')->where('id', $tpl->id)->update(['subject' => 'Time change: {Stop Name} is now {New Time}', 'body' => $stopBody, 'version' => 2, 'description' => 'Sent when a leader or the office changes a stop time on the day.', 'updated_at' => $now]);
            DB::table('message_template_versions')->insertOrIgnore(['message_template_id' => $tpl->id, 'version' => 2, 'subject' => 'Time change: {Stop Name} is now {New Time}', 'body' => $stopBody, 'created_at' => $now]);
        }
        foreach ([
            'return_reminder' => ['Back-to-bus reminder', 'Automatic: minutes before the bus leaves a stop.', 'Bus leaves {Stop Name} at {Return Time}',
                "Hello {Customer First Name},\n\nA reminder: the bus leaves {Stop Name} at {Return Time}. Please be back at {Meeting Place} a few minutes early.\n\nYour tour leader: {Leader Name} {Leader Phone}".$sign],
            'departure_reminder' => ['Departure reminder', 'Automatic: before the trip leaves.', 'Today: {Tour Name} leaves at {Departure Time}',
                "Hello {Customer First Name},\n\n{Tour Name} leaves today at {Departure Time}.\nPickup: {Pickup Point}, {Pickup Address}\nSeats: {Seats}\n\nYour tour leader: {Leader Name} {Leader Phone}".$sign],
        ] as $key => [$name, $description, $subject, $body]) {
            if (!DB::table('message_templates')->where('key', $key)->exists()) {
                $id = DB::table('message_templates')->insertGetId(['key' => $key, 'name' => $name, 'description' => $description, 'channel' => 'email', 'subject' => $subject, 'body' => $body, 'is_active' => true, 'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
                DB::table('message_template_versions')->insert(['message_template_id' => $id, 'version' => 1, 'subject' => $subject, 'body' => $body, 'created_at' => $now]);
            }
        }

        DB::table('permissions')->insertOrIgnore(['name' => 'edit-trip-times', 'guard_name' => 'web', 'group_name' => 'Tours & CRM', 'created_at' => $now, 'updated_at' => $now]);
        $permission = DB::table('permissions')->where('name', 'edit-trip-times')->value('id');
        foreach (['admin', 'Sales Manager', 'Tour Leader'] as $role) {
            if ($roleId = DB::table('roles')->where(['name' => $role, 'guard_name' => 'web'])->value('id')) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permission, 'role_id' => $roleId]);
            }
        }
        app()->make(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('tour_departures', fn (Blueprint $t) => $t->dropColumn('trip_alerts_on'));
        Schema::dropIfExists('departure_stop_changes');
        Schema::dropIfExists('departure_stops');
        DB::table('message_templates')->whereIn('key', ['return_reminder', 'departure_reminder'])->delete();
        DB::table('settings')->whereIn('key', ['trip_return_reminder_minutes', 'trip_departure_reminder_minutes'])->delete();
        DB::table('permissions')->where('name', 'edit-trip-times')->delete();
    }
};
