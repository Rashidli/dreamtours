<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint notes 12/15 (deposit or full payment chosen at checkout) and 13/17 (registrations that stop after the
 * contact details were entered are kept as incomplete attempts, followed up as leads).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('payment_choice', 10)->nullable()->after('deposit_amount'); // deposit | full
        });
        Schema::create('booking_attempts', function (Blueprint $table) {
            $table->id();
            $table->string('submission_token', 64)->unique();
            $table->foreignId('tour_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('tour_departure_id')->nullable()->constrained()->nullOnDelete();
            $table->string('first_name', 100)->nullable();
            $table->string('last_name', 100)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 50)->nullable();
            $table->unsignedSmallInteger('guests')->nullable();
            $table->string('stage', 60)->nullable();       // the step reached
            $table->text('last_error')->nullable();         // what stopped it, when known
            $table->string('status', 12)->default('open');  // open | completed | followed_up
            $table->foreignId('booking_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ip', 45)->nullable();
            $table->timestamps();
            $table->index(['status', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_attempts');
        Schema::table('bookings', fn (Blueprint $table) => $table->dropColumn('payment_choice'));
    }
};
