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
        Schema::create('blacklists', function (Blueprint $table) {
            $table->id();
            
            // Which student is blacklisted?
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            
            // Which teacher caught them?
            $table->foreignId('blacklisted_by')->constrained('users')->cascadeOnDelete();
            
            // E.g., "Caught using proxy pin from home"
            $table->text('reason')->nullable();
            
            // Did the student apologize and teacher removed the blacklist?
            $table->boolean('is_resolved')->default(false);
            $table->timestamp('resolved_at')->nullable();
            
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('blacklists');
    }
};
