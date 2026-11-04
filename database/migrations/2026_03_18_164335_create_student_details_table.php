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
        Schema::create('student_details', function (Blueprint $table) {
            $table->id();
            
            // Foreign Keys mapping
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('department_id')->constrained('departments')->cascadeOnDelete();
            
            // Academic Details
            $table->integer('current_semester_number'); // e.g., 1, 2, 3...
            $table->string('division')->nullable(); // e.g., 'A', 'B'
            $table->string('roll_number')->nullable();
            $table->string('prn_number')->unique()->nullable(); // University Number
            
            // Parents Info
            $table->string('parent_mobile')->nullable();
            
            // Future Hardware Integration (NFC, Biometrics)
            $table->string('nfc_uid')->unique()->nullable(); // For ID Card Taps
            $table->string('biometric_id')->unique()->nullable(); // For Fingerprint/FaceID
            
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('student_details');
    }
};
