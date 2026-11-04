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
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            
            // Who did it? (Nullable if it was a system auto-action)
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            
            // E.g., "Teacher generated QR", "Super Admin added new HOD"
            $table->string('action');
            
            // Device IP
            $table->string('ip_address')->nullable();
            
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
    }
};
