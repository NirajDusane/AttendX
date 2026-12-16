<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Vice HOD is not a login role. It is a teacher who has been given some department rights for a period.
     *
     *  - department_role_assignments: "this teacher is Vice HOD of this department from ... to ...".
     *  - department_role_permissions: which permissions that assignment gives.
     *
     * Rows are never deleted: ending a role sets ended_at. RESTRICT keeps a teacher or a department
     * with such history from being deleted. Permission names are checked in the application (see
     * App\Support\DepartmentAccess::PERMISSIONS), so adding a name later needs no migration.
     */
    public function up(): void
    {
        Schema::create('department_role_assignments', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();

            // Only one kind of role exists today; a CHECK below refuses anything else.
            $table->string('role', 20)->default('vice_hod');

            // Stored in UTC like every other timestamp in the project, shown in IST.
            // The role is in effect from starts_at until ended_at (null = no end). ended_at may be a future date.
            $table->dateTime('starts_at');
            $table->dateTime('ended_at')->nullable();

            // Who made the change. If that account is deleted later the history row stays.
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // 1 while the role has no end date, NULL once an end date is set. The UNIQUE index lets the
            // database refuse a second open-ended role for the same teacher in the same department.
            // (Roles with a future end date are kept from overlapping by ViceHodRoles, inside a locked transaction.)
            $table->unsignedTinyInteger('open_key')->nullable()
                ->storedAs('IF(`ended_at` IS NULL, 1, NULL)');

            $table->unique(['user_id', 'department_id', 'open_key'], 'dept_role_one_open_per_user_and_department');
            $table->index(['department_id', 'ended_at']);
            $table->index(['user_id', 'ended_at']);
        });

        DB::statement("ALTER TABLE department_role_assignments ADD CONSTRAINT department_role_assignments_role_known CHECK (role IN ('vice_hod'))");
        DB::statement('ALTER TABLE department_role_assignments ADD CONSTRAINT department_role_assignments_dates_ordered CHECK (ended_at IS NULL OR ended_at >= starts_at)');

        Schema::create('department_role_permissions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('assignment_id')->constrained('department_role_assignments')->restrictOnDelete();
            $table->string('permission', 50);
            $table->timestamps();

            $table->unique(['assignment_id', 'permission']);
            $table->index('permission');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('department_role_permissions');
        Schema::dropIfExists('department_role_assignments');
    }
};
