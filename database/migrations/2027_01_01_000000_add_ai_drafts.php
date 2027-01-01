<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('firms', function (Blueprint $t) {
            $t->boolean('ai_enabled')->default(false);
            $t->text('ai_key')->nullable();
            $t->boolean('ai_hide_clients')->default(true);
            $t->unsignedInteger('ai_monthly_limit')->default(300);
        });
        // One row per request, for the monthly limit. What people typed is never kept.
        Schema::create('ai_drafts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('firm_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('tokens')->default(0);
            $t->timestamps();
            $t->index(['firm_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_drafts');
        Schema::table('firms', fn (Blueprint $t) => $t->dropColumn(['ai_enabled', 'ai_key', 'ai_hide_clients', 'ai_monthly_limit']));
    }
};
