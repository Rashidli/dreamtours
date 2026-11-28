<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Offline check-in (CRM §11): marks made without signal are sent later.
 * client_id makes a resent mark count once; marked_at is when the leader actually tapped it.
 * Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('passenger_attendance_events', function (Blueprint $t) {
            $t->string('client_id', 36)->nullable()->unique()->after('user_id');
            $t->timestamp('marked_at')->nullable()->after('client_id');
        });
    }

    public function down(): void
    {
        Schema::table('passenger_attendance_events', function (Blueprint $t) {
            $t->dropUnique(['client_id']);
            $t->dropColumn(['client_id', 'marked_at']);
        });
    }
};
