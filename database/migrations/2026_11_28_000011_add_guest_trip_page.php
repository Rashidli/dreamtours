<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Guest trip page (CRM §13, Journey D): a signed link per booking to the guest's own day plan.
 * trip_link_version is part of the signed link; raising it switches every older link off. Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $t) {
            $t->unsignedSmallInteger('trip_link_version')->default(1);
        });

        // Add the link to the trip-day templates, but only where staff have not edited them.
        $line = "\n\nYour trip page (times, pickup, seats — always up to date): {Trip Page Link}";
        $now = now();
        foreach (['stop_timing' => 2, 'trip_reminder' => 1, 'departure_reminder' => 1] as $key => $version) {
            $tpl = DB::table('message_templates')->where('key', $key)->where('version', $version)->first();
            if (!$tpl || str_contains((string) $tpl->body, '{Trip Page Link}')) {
                continue;
            }
            // Before the signature ("\n\nThank you," …) when there is one.
            $pos = strrpos($tpl->body, "\n\nThank you,");
            $body = $pos === false ? $tpl->body.$line : substr($tpl->body, 0, $pos).$line.substr($tpl->body, $pos);
            DB::table('message_templates')->where('id', $tpl->id)->update(['body' => $body, 'version' => $version + 1, 'updated_at' => $now]);
            DB::table('message_template_versions')->insertOrIgnore(['message_template_id' => $tpl->id, 'version' => $version + 1, 'subject' => $tpl->subject, 'body' => $body, 'created_at' => $now]);
        }
    }

    public function down(): void
    {
        Schema::table('bookings', fn (Blueprint $t) => $t->dropColumn('trip_link_version'));
    }
};
