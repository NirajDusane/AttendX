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
        Schema::create('college_settings', function (Blueprint $table) {
            $table->id();
            
            // College Details
            $table->string('college_name')->nullable();
            $table->text('address')->nullable();
            $table->string('logo_path')->nullable();
            
            // System Initialization Flag
            $table->boolean('setup_completed')->default(false);
            
            // Future-Proof Attendance Settings (JSON format)
            // e.g., ["pin", "manual", "qr", "nfc"]
            $table->json('allowed_attendance_methods')->nullable();
            
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('college_settings');
    }
};
