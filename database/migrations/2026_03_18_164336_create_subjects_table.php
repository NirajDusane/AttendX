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
        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            
            // Foreign Keys
            $table->foreignId('department_id')->constrained('departments')->cascadeOnDelete();
            $table->foreignId('teacher_id')->nullable()->constrained('users')->nullOnDelete();
            
            // Subject Details
            $table->integer('semester_number'); // e.g., 1, 2, 3
            $table->string('name'); // e.g., "Advanced PHP"
            
            // Type of subject
            $table->enum('type', ['theory', 'practical'])->default('theory');
            
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subjects');
    }
};
