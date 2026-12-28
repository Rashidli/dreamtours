<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The text the balance reminder rule uses for bookings on monthly instalments: it asks for the instalment, not the whole balance. */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('message_templates')->where('key', 'instalment_due')->exists()) {
            return;
        }
        $now = now();
        $subject = 'Instalment reminder: {Tour Name} on {Tour Date}';
        $body = "Hello {Customer First Name},\n\nThis is a reminder about your payment plan for {Tour Name} on {Tour Date}. The amount due now is {Instalment Amount} (due {Instalment Due Date}).\n\n"
            ."Booking: {Booking Reference}\nTotal: {Total}\nPaid so far: {Amount Paid}\nRemaining balance on your plan: {Remaining Balance}\n\n{Payment Instructions}\n\nThank you,\nDreamTour\n{DreamTour Phone} · {DreamTour Email}";
        $id = DB::table('message_templates')->insertGetId(['key' => 'instalment_due', 'name' => 'Instalment reminder', 'description' => 'Sent by the balance reminder rule to bookings on monthly instalments.', 'channel' => 'email', 'subject' => $subject, 'body' => $body, 'is_active' => true, 'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('message_template_versions')->insert(['message_template_id' => $id, 'version' => 1, 'subject' => $subject, 'body' => $body, 'created_at' => $now]);
    }

    public function down(): void
    {
        DB::table('message_templates')->where('key', 'instalment_due')->delete();
    }
};
