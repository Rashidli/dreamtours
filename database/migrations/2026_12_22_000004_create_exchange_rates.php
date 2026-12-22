<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Dated exchange rates for showing figures in USD / EUR / GBP (amounts stay CAD in the database).
 * Daily from the Central Bank of Azerbaijan (CBAR, via AZN), or entered by staff.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exchange_rates', function (Blueprint $t) {
            $t->id();
            $t->date('rate_date');
            $t->char('currency', 3);
            $t->decimal('per_cad', 18, 8); // 1 CAD = per_cad units of the currency
            $t->string('source', 20); // cbar, valyuta, manual
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['rate_date', 'currency', 'source']);
            $t->index(['currency', 'rate_date']);
        });

        // Rates staff already typed in (Settings → dashboard_fx_rates) are kept as manual rates.
        $raw = DB::table('settings')->where('key', 'dashboard_fx_rates')->value('value');
        foreach ((array) json_decode((string) $raw, true) as $code => $r) {
            if (is_array($r) && (float) ($r['rate'] ?? 0) > 0 && in_array($code, ['USD', 'EUR', 'GBP'], true)) {
                DB::table('exchange_rates')->insertOrIgnore(['rate_date' => $r['date'] ?? now()->toDateString(), 'currency' => $code, 'per_cad' => (float) $r['rate'], 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('exchange_rates');
    }
};
