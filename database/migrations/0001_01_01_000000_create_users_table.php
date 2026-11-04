<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            
            // Basic User Information
            $table->string('first_name');
            $table->string('middle_name')->nullable(); // Optional field
            $table->string('last_name');
            $table->string('email')->unique();
            $table->string('mobile')->unique()->nullable();
            
            // Passwords & Auth
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            
            // Role & Status Management (The Core of our System)
            // Roles: super_admin (Principal), admin (HOD), teacher, student
            $table->enum('role', ['super_admin', 'admin', 'teacher', 'student'])->default('student');
            
            // Status: active (current), alumni (passed out), blacklisted (caught doing proxy)
            $table->enum('status', ['active', 'alumni', 'blacklisted'])->default('active');
            
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
