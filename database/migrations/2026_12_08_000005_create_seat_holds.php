<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint note 24: seats held for a named person until a deadline. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seat_holds', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 12)->unique();
            $table->foreignId('tour_departure_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 150);
            $table->string('email')->nullable();
            $table->string('phone', 50)->nullable();
            $table->unsignedSmallInteger('seats');
            $table->timestamp('expires_at');
            $table->string('status', 12)->default('active'); // active | expired | released | booked
            $table->string('note', 500)->nullable();
            $table->string('proof_path')->nullable();       // payment screenshot sent by the customer
            $table->timestamp('proof_at')->nullable();
            $table->timestamp('proof_verified_at')->nullable();
            $table->foreignId('proof_verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seat_holds');
    }
};
