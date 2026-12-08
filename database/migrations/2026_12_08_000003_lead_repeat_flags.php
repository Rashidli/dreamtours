<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint notes 11, 12, 16, 34: a repeat request is flagged; a returning customer is recognised. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->foreignId('duplicate_of_id')->nullable()->after('customer_id')->constrained('leads')->nullOnDelete();
            $table->boolean('returning_customer')->default(false)->after('duplicate_of_id');
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropConstrainedForeignId('duplicate_of_id');
            $table->dropColumn('returning_customer');
        });
    }
};
