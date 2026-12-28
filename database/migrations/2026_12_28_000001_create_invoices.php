<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Invoices for bookings. Everything printed on one is frozen in `snapshot` when it is issued, so later changes
 * to the booking or to the invoice template never alter an invoice a customer already has.
 */
return new class extends Migration
{
    private const SETTINGS = [
        'invoice_title' => 'INVOICE',
        'invoice_business_name' => 'DreamTour',
        'invoice_address' => '',
        'invoice_tax_number' => '',
        'invoice_intro' => '',
        'invoice_payment_instructions' => '',
        'invoice_footer' => 'Thank you for travelling with DreamTour!',
        'invoice_show_passengers' => '1',
        'invoice_show_payments' => '1',
    ];

    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->string('number', 20)->unique(); // INV-2026-00001
            $t->foreignId('booking_id')->constrained();
            $t->date('issued_on');
            $t->date('due_on')->nullable();
            $t->char('currency', 3)->default('CAD');
            $t->decimal('total', 10, 2);
            $t->decimal('balance', 10, 2); // still to pay when it was issued
            $t->string('status', 10)->default('issued'); // issued | voided
            $t->string('void_reason')->nullable();
            $t->json('snapshot');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        foreach (self::SETTINGS as $key => $value) {
            DB::table('settings')->insertOrIgnore(['key' => $key, 'value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        }
        Cache::forget('settings');
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
        DB::table('settings')->whereIn('key', array_keys(self::SETTINGS))->delete();
        Cache::forget('settings');
    }
};
