<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Customizable dashboard: earlier saved versions of a dashboard's layout, to look back and restore (last 30 kept). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dashboard_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('dashboard_id')->constrained('dashboards')->cascadeOnDelete();
            $t->json('snapshot');
            $t->string('summary', 190)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at')->nullable();
            $t->index(['dashboard_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dashboard_versions');
    }
};
