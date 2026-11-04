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
        Schema::create('lectures', function (Blueprint $table) {
            $table->id();
            
            // Foreign Keys
            $table->foreignId('teacher_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->cascadeOnDelete();
            
            // Optional: If lecture is only for a specific batch (Practical)
            $table->foreignId('batch_id')->nullable()->constrained('batches')->cascadeOnDelete();
            
            // Date & Time
            $table->date('date');
            $table->time('start_time');
            $table->time('end_time')->nullable();
            
            // Live Status Flag (Important for Student App UI)
            // 'pending' -> 'active' (lecture running) -> 'completed'
            $table->enum('status', ['pending', 'active', 'completed'])->default('pending');
            
            // 5-Sec Dynamic PIN (Auto updates every 5 sec)
            $table->string('current_pin', 4)->nullable();
            
            // College Geolocation Limits (Latitude & Longitude)
            $table->decimal('location_lat', 10, 8)->nullable();
            $table->decimal('location_lng', 11, 8)->nullable();
            
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lectures');
    }
};
