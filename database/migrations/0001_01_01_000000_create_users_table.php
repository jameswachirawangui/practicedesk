<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('firms', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->string('slug', 60)->unique();
            $t->string('domain', 190)->nullable()->unique();
            $t->string('color', 7)->default('#0B4F5C');
            $t->string('logo_path')->nullable();
            $t->string('currency', 3)->default('KES');
            $t->timestamps();
        });
        Schema::create('grades', function (Blueprint $t) {
            $t->id();
            $t->foreignId('firm_id')->constrained()->cascadeOnDelete();
            $t->string('name', 60);
            $t->decimal('charge_rate', 10, 2);
            $t->decimal('cost_rate', 10, 2);
            $t->timestamps();
            $t->unique(['firm_id', 'name']);
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->foreignId('firm_id')->constrained()->cascadeOnDelete();
            $t->foreignId('grade_id')->constrained()->restrictOnDelete();
            $t->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('name', 120);
            $t->string('email', 190)->unique();
            $t->string('password')->nullable();
            $t->string('role', 20);
            $t->decimal('weekly_hours', 5, 2)->default(40);
            $t->boolean('active')->default(true);
            $t->rememberToken();
            $t->timestamps();
        });
        Schema::create('password_reset_tokens', function (Blueprint $t) {
            $t->string('email', 190)->primary();
            $t->string('token');
            $t->timestamp('created_at')->nullable();
        });
        Schema::create('sessions', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->foreignId('user_id')->nullable()->index();
            $t->string('ip_address', 45)->nullable();
            $t->text('user_agent')->nullable();
            $t->longText('payload');
            $t->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        foreach (['sessions', 'password_reset_tokens', 'users', 'grades', 'firms'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
