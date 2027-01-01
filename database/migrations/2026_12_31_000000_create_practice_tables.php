<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clients', function (Blueprint $t) {
            $t->id();
            $t->foreignId('firm_id')->constrained()->cascadeOnDelete();
            $t->string('code', 20);
            $t->string('name', 160);
            $t->string('industry', 80)->nullable();
            $t->string('contact_name', 120)->nullable();
            $t->string('email', 190)->nullable();
            $t->string('phone', 40)->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['firm_id', 'code']);
        });
        Schema::create('service_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('firm_id')->constrained()->cascadeOnDelete();
            $t->string('name', 80);
            // [{"name": "Planning", "share": 15}, ...] The usual phases and their share of the hours.
            $t->json('phases');
            $t->timestamps();
            $t->unique(['firm_id', 'name']);
        });
        Schema::create('engagements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('firm_id')->constrained()->cascadeOnDelete();
            $t->foreignId('client_id')->constrained()->restrictOnDelete();
            $t->foreignId('service_line_id')->constrained()->restrictOnDelete();
            $t->foreignId('partner_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('manager_id')->constrained('users')->restrictOnDelete();
            $t->string('code', 30);
            $t->string('name', 160);
            $t->date('period_end')->nullable();
            $t->date('due_on');
            $t->decimal('fee', 14, 2)->default(0);
            $t->string('stage', 20)->default('planning');
            $t->timestamps();
            $t->unique(['firm_id', 'code']);
            $t->index(['firm_id', 'stage']);
        });
        Schema::create('phases', function (Blueprint $t) {
            $t->id();
            $t->foreignId('firm_id')->constrained()->cascadeOnDelete();
            $t->foreignId('engagement_id')->constrained()->cascadeOnDelete();
            $t->string('name', 80);
            $t->unsignedSmallInteger('position')->default(0);
            $t->decimal('budget_hours', 8, 2)->default(0);
            $t->unsignedTinyInteger('progress')->default(0);
            $t->timestamps();
        });
        Schema::create('engagement_user', function (Blueprint $t) {
            $t->foreignId('engagement_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->primary(['engagement_id', 'user_id']);
        });
        Schema::create('timesheets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('firm_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->date('week_start');
            $t->string('status', 20)->default('draft');
            $t->timestamp('submitted_at')->nullable();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->string('review_note', 500)->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'week_start']);
            $t->index(['firm_id', 'status']);
        });
        Schema::create('time_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('firm_id')->constrained()->cascadeOnDelete();
            $t->foreignId('timesheet_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            // Restrict, so that a phase or job with time on it can never be deleted with its history.
            $t->foreignId('phase_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('internal', 20)->nullable();
            $t->date('worked_on');
            $t->decimal('hours', 5, 2);
            $t->string('note', 300)->nullable();
            // The person's rates when the time was recorded, so later rate changes don't rewrite history.
            $t->decimal('charge_rate', 10, 2);
            $t->decimal('cost_rate', 10, 2);
            $t->timestamps();
            $t->index(['firm_id', 'worked_on']);
        });
        Schema::create('activities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('firm_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('summary', 400);
            $t->timestamp('created_at')->useCurrent();
            $t->index(['firm_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['activities', 'time_entries', 'timesheets', 'engagement_user', 'phases', 'engagements', 'service_lines', 'clients'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
