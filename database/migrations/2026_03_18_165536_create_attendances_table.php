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
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            
            // Link Lecture and Student
            $table->foreignId('lecture_id')->constrained('lectures')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            
            // Present or Absent
            $table->enum('status', ['present', 'absent'])->default('absent');
            
            // Future-Proof Enum: How was attendance marked?
            $table->enum('marked_via', ['pin', 'manual_board', 'nfc_tap', 'qr_scan'])->nullable();
            
            // JSON column to store GPS, IP, or NFC Card ID (Great for catching proxies)
            $table->json('device_metadata')->nullable();
            
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('attendances');
    }
};
