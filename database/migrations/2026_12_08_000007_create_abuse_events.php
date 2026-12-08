<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint notes 43–44: refused or suspicious public form submissions, for Admin › Spam protection. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('abuse_events', function (Blueprint $t) {
            $t->id();
            $t->string('ip', 45)->index();
            $t->string('route', 100)->nullable();
            $t->string('reason', 30)->index(); // honeypot | too_fast | no_token | duplicate | rate_limited | blocked_ip
            $t->string('email')->nullable();
            $t->string('user_agent', 255)->nullable();
            $t->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('abuse_events');
    }
};
