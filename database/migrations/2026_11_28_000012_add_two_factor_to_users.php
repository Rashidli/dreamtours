<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Two-factor sign-in (CRM §24: MFA for high-privilege roles). Authenticator app codes (TOTP). Additive only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->text('two_factor_secret')->nullable();          // encrypted
            $t->text('two_factor_recovery_codes')->nullable();  // JSON of SHA-256 hashes; each code works once
            $t->timestamp('two_factor_confirmed_at')->nullable();
            $t->unsignedBigInteger('two_factor_last_step')->nullable(); // the last 30-second step used: a code never works twice
        });
        $now = now();
        DB::table('settings')->insertOrIgnore(['key' => 'mfa_required_roles', 'value' => 'superadmin,admin,Accountant', 'created_at' => $now, 'updated_at' => $now]);
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at', 'two_factor_last_step']));
        DB::table('settings')->where('key', 'mfa_required_roles')->delete();
    }
};
