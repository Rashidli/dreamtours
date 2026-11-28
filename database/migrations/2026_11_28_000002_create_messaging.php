<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Message centre (CRM §14): templates with versions, a log of every message attempt, reminder rules,
 * and a pause switch per booking / customer. Additive only. Reminder rules start switched off.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['list-messages', 'send-messages', 'edit-message-templates'];

    private const GRANTS = ['admin' => self::PERMISSIONS, 'Sales Manager' => ['list-messages', 'send-messages']];

    public function up(): void
    {
        Schema::create('message_templates', function (Blueprint $t) {
            $t->id();
            $t->string('key', 60)->unique();
            $t->string('name', 120);
            $t->string('description')->nullable();
            $t->string('channel', 20)->default('email');
            $t->string('subject')->nullable();
            $t->text('body');
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('version')->default(1);
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('message_template_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('message_template_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('version');
            $t->string('subject')->nullable();
            $t->text('body');
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('created_at')->nullable();
            $t->unique(['message_template_id', 'version']);
        });

        Schema::create('messages', function (Blueprint $t) {
            $t->id();
            $t->string('channel', 20)->default('email');
            $t->foreignId('message_template_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedInteger('template_version')->nullable();
            $t->string('source', 60)->index(); // manual | rule:payment_reminder | system:BookingConfirmed …
            $t->string('recipient');
            $t->string('recipient_name')->nullable();
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('booking_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('tour_departure_id')->nullable()->constrained()->nullOnDelete();
            $t->string('subject')->nullable();
            $t->longText('body')->nullable();
            $t->string('status', 20)->default('queued')->index(); // queued | sent | delivered | read | failed | cancelled
            $t->string('provider', 30)->nullable();
            $t->string('provider_id')->nullable();
            $t->string('failure_reason', 500)->nullable();
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->string('dedupe_key', 150)->nullable()->unique(); // a rule never sends the same reminder twice
            $t->foreignId('resend_of')->nullable()->constrained('messages')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('delivered_at')->nullable();
            $t->timestamp('failed_at')->nullable();
            $t->timestamps();
            $t->index('created_at');
        });

        Schema::create('message_rules', function (Blueprint $t) {
            $t->id();
            $t->string('key', 60)->unique();
            $t->string('name', 120);
            $t->foreignId('message_template_id')->nullable()->constrained()->nullOnDelete();
            $t->json('days_before')->nullable(); // days before departure, e.g. [14, 7, 3, 1]
            $t->boolean('on_due_date')->default(false);
            $t->boolean('is_active')->default(false);
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::table('bookings', function (Blueprint $t) {
            $t->timestamp('messages_paused_at')->nullable();
        });
        Schema::table('customers', function (Blueprint $t) {
            $t->timestamp('messages_paused_at')->nullable();
        });

        $now = now();
        foreach (self::templates() as $key => [$name, $description, $subject, $body]) {
            $id = DB::table('message_templates')->insertGetId(['key' => $key, 'name' => $name, 'description' => $description, 'channel' => 'email', 'subject' => $subject, 'body' => $body, 'is_active' => true, 'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('message_template_versions')->insert(['message_template_id' => $id, 'version' => 1, 'subject' => $subject, 'body' => $body, 'created_at' => $now]);
        }
        DB::table('message_rules')->insert([
            'key' => 'payment_reminder',
            'name' => 'Balance reminders',
            'message_template_id' => DB::table('message_templates')->where('key', 'balance_due')->value('id'),
            'days_before' => json_encode([14, 7, 3, 1]),
            'on_due_date' => true,
            'is_active' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        foreach (self::PERMISSIONS as $name) {
            DB::table('permissions')->insertOrIgnore(['name' => $name, 'guard_name' => 'web', 'group_name' => 'Tours & CRM', 'created_at' => $now, 'updated_at' => $now]);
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

    /** Starting texts (§14 operational templates); the office edits them in Messages › Templates. */
    private static function templates(): array
    {
        $sign = "\n\nThank you,\nDreamTour\n{DreamTour Phone} · {DreamTour Email}";

        return [
            'balance_due' => ['Balance reminder', 'Sent by the balance reminder rule, or by hand.', 'Balance reminder: {Tour Name} on {Tour Date}',
                "Hello {Customer First Name},\n\nYour remaining balance for {Tour Name} on {Tour Date} is {Remaining Balance}. Please pay by {Payment Deadline}.\n\nBooking: {Booking Reference}\nTotal: {Total}\nPaid so far: {Amount Paid}\n\n{Payment Instructions}".$sign],
            'deposit_recorded' => ['Deposit received', 'After a deposit is confirmed.', 'We received your deposit for {Tour Name}',
                "Hello {Customer First Name},\n\nThank you — we received your payment for {Tour Name} on {Tour Date}.\n\nPaid so far: {Amount Paid}\nRemaining balance: {Remaining Balance}, due by {Payment Deadline}.\n\nBooking: {Booking Reference}".$sign],
            'fully_paid' => ['Fully paid', 'When the booking is paid in full.', 'Your trip to {Tour Name} is fully paid',
                "Hello {Customer First Name},\n\nYour booking {Booking Reference} for {Tour Name} on {Tour Date} is now fully paid. We look forward to travelling with you!".$sign],
            'booking_confirmation' => ['Booking confirmation (manual)', 'For bookings made by staff.', 'Your booking for {Tour Name} is confirmed',
                "Hello {Customer First Name},\n\nYour booking {Booking Reference} for {Tour Name} on {Tour Date} is confirmed.\n\nPassengers: {Passenger Names}\nPickup: {Pickup Point}, {Pickup Address}\nDeparture: {Departure Time}\n\nTotal: {Total}\nPaid: {Amount Paid}\nBalance: {Remaining Balance}".$sign],
            'itinerary_available' => ['Itinerary available', 'When the trip plan is ready.', 'Your itinerary for {Tour Name}',
                "Hello {Customer First Name},\n\nThe itinerary for {Tour Name} on {Tour Date} is ready: {Itinerary Link}".$sign],
            'seat_ready' => ['Seat numbers ready', 'Seat numbers for the trip.', 'Your seats for {Tour Name}',
                "Hello {Customer First Name},\n\nYour seats for {Tour Name} on {Tour Date}: {Seats}.\n\nPickup: {Pickup Point}, {Pickup Address} — departure {Departure Time}.".$sign],
            'pickup_changed' => ['Pickup changed', 'When the pickup place or time changes.', 'Pickup update for {Tour Name}',
                "Hello {Customer First Name},\n\nPlease note your pickup for {Tour Name} on {Tour Date}: {Pickup Point}, {Pickup Address}. Departure {Departure Time}.".$sign],
            'trip_reminder' => ['Trip reminder', 'A day or two before the trip.', 'See you soon: {Tour Name} on {Tour Date}',
                "Hello {Customer First Name},\n\nA reminder that {Tour Name} departs on {Tour Date} at {Departure Time}.\n\nPickup: {Pickup Point}, {Pickup Address}\nSeats: {Seats}\nYour tour leader: {Leader Name} {Leader Phone}\n\nPlease arrive 10 minutes early.".$sign],
            'stop_timing' => ['Trip-day time update', 'Changed meeting / return-to-bus time on the day.', 'Time update: {Tour Name}',
                "Hello {Customer First Name},\n\nA time on today's trip has changed. Please check with your tour leader {Leader Name} {Leader Phone}.".$sign],
            'trip_changed' => ['Trip cancelled or rescheduled', 'When a date is cancelled or moved.', 'Important: change to {Tour Name} on {Tour Date}',
                "Hello {Customer First Name},\n\nWe need to let you know about a change to {Tour Name} on {Tour Date}. We will contact you about the options for booking {Booking Reference}.".$sign],
            'general' => ['General message', 'A blank message for anything else.', 'A message about {Tour Name}',
                "Hello {Customer First Name},\n\n".$sign],
        ];
    }

    public function down(): void
    {
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn('messages_paused_at'));
        Schema::table('bookings', fn (Blueprint $t) => $t->dropColumn('messages_paused_at'));
        Schema::dropIfExists('message_rules');
        Schema::dropIfExists('messages');
        Schema::dropIfExists('message_template_versions');
        Schema::dropIfExists('message_templates');
        DB::table('permissions')->whereIn('name', self::PERMISSIONS)->delete();
    }
};
