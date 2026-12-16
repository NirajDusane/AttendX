<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\SetupController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\AcademicSessionController;
use App\Http\Controllers\ClassGroupController;
use App\Http\Controllers\MyClassController;
use App\Http\Controllers\ViceHodController;
use App\Http\Controllers\SetPasswordController;
use App\Http\Controllers\TeacherDashboardController;

// Login Page
Route::get('/', function () {
    return view('auth.adminLogin');
})->name('login');
Route::post('/login-check', [AuthController::class, 'login'])->middleware('throttle:5,1')->name('login.post');

// Emailed set-password link: open to anyone who holds a valid link (see PasswordSetupLinks)
Route::get('/set-password/{token}', [SetPasswordController::class, 'show'])->name('set-password.show');
Route::post('/set-password/{token}', [SetPasswordController::class, 'store'])->middleware('throttle:10,1')->name('set-password.store');

// Protected Routes (Only Logged In Users whose account is still active)
Route::middleware(['auth', 'active'])->group(function () {

    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Pages shared by Super Admin and Admin (HOD)
    Route::middleware('role:super_admin,admin')->group(function () {

        // Dashboard Route with Dynamic Check
        Route::get('/dashboard', function () {

            // Admin (HOD) has their own dashboard
            if (auth()->user()->role === 'admin') {
                return redirect()->route('admin.dashboard');
            }

            // Dynamic Check: Has the college been setup?
            $college = DB::table('college_settings')->first();
            if (!$college || !$college->setup_completed) {
                return redirect()->route('setup.form'); // Force them to setup first!
            }

            // If setup is done, show dashboard
            return view('dashboard.superAdmin');
        })->name('dashboard');

        Route::get('/activity-logs', [AdminController::class, 'activityLogs'])->name('admin.logs');

        // Vice HOD rights: only the Super Admin and the HOD (a Vice HOD can never give or change them)
        Route::get('/vice-hods', [ViceHodController::class, 'index'])->name('vice-hods.index');
        Route::post('/vice-hods', [ViceHodController::class, 'store'])->name('vice-hods.store');
        Route::post('/vice-hods/{id}/permissions', [ViceHodController::class, 'change'])->name('vice-hods.change');
        Route::post('/vice-hods/{id}/end', [ViceHodController::class, 'end'])->name('vice-hods.end');
    });

    // Class groups and class teachers. Super Admin and HOD as before; a teacher only with the matching Vice HOD
    // permission (dept.access). The controller still limits every action to the departments that permission covers.
    Route::middleware('role:super_admin,admin,teacher')->group(function () {
        Route::get('/class-groups', [ClassGroupController::class, 'index'])
            ->middleware('dept.access:manage_class_groups,assign_class_teachers')->name('class-groups.index');

        Route::middleware('dept.access:manage_class_groups')->group(function () {
            Route::post('/class-groups', [ClassGroupController::class, 'store'])->name('class-groups.store');
            Route::put('/class-groups/{id}', [ClassGroupController::class, 'update'])->name('class-groups.update');
            Route::post('/class-groups/{id}/toggle', [ClassGroupController::class, 'toggle'])->name('class-groups.toggle');
        });

        Route::middleware('dept.access:assign_class_teachers')->group(function () {
            Route::get('/class-groups/{id}/history', [ClassGroupController::class, 'history'])->name('class-groups.history');
            Route::post('/class-groups/{id}/teacher', [ClassGroupController::class, 'assign'])->name('class-groups.assign');
        });
    });

    // Read-only pages for teachers and students (own data only)
    Route::get('/teacher/dashboard', [TeacherDashboardController::class, 'index'])->middleware('role:teacher')->name('teacher.dashboard');
    Route::get('/my-class-groups', [MyClassController::class, 'teacher'])->middleware('role:teacher')->name('my-class-groups');
    Route::get('/my-class', [MyClassController::class, 'student'])->middleware('role:student')->name('my-class');

    // Super Admin only
    Route::middleware('role:super_admin')->group(function () {

        // Setup Routes
        Route::get('/setup', [SetupController::class, 'showSetupForm'])->name('setup.form');
        Route::post('/setup/save', [SetupController::class, 'saveSetup'])->name('setup.save');

        // Admin Management Routes
        Route::get('/manage-admins', [AdminController::class, 'manageAdmins'])->name('admin.manage');
        Route::post('/store-admin', [AdminController::class, 'storeAdmin'])->name('admin.store');
        Route::post('/upload-admins', [AdminController::class, 'uploadAdmins'])->name('admin.upload');
        Route::post('/reset-password/{id}', [AdminController::class, 'resetPassword'])->name('admin.reset');
        Route::delete('/delete-admin/{id}', [AdminController::class, 'deleteAdmin'])->name('admin.delete');

        // Email Templates
        Route::get('/templates', [AdminController::class, 'listTemplates'])->name('templates.index');
        Route::get('/templates/create', function () {
            return view('admin.templates.create');
        })->name('templates.create');
        Route::post('/templates/store', [AdminController::class, 'storeTemplate'])->name('templates.store');
        Route::get('/templates/edit/{id}', [AdminController::class, 'editTemplate'])->name('templates.edit');
        Route::post('/templates/update/{id}', [AdminController::class, 'updateTemplate'])->name('templates.update');
        Route::delete('/templates/delete/{id}', [AdminController::class, 'deleteTemplate'])->name('templates.destroy');

        // Departments
        Route::get('/departments', [DepartmentController::class, 'index'])->name('departments.index');
        Route::post('/departments', [DepartmentController::class, 'store'])->name('departments.store');
        Route::put('/departments/{id}', [DepartmentController::class, 'update'])->name('departments.update');

        // Academic Sessions
        Route::get('/academic-sessions', [AcademicSessionController::class, 'index'])->name('academic-sessions.index');
        Route::post('/academic-sessions', [AcademicSessionController::class, 'store'])->name('academic-sessions.store');
        Route::put('/academic-sessions/{id}', [AcademicSessionController::class, 'update'])->name('academic-sessions.update');
        Route::post('/academic-sessions/{id}/current', [AcademicSessionController::class, 'setCurrent'])->name('academic-sessions.current');
    });

    // Admin (HOD) only
    Route::middleware('role:admin')->group(function () {
        Route::get('/admin/dashboard', [AdminController::class, 'dashboard'])->name('admin.dashboard');
    });

    // Teacher management: the HOD (own department), or a teacher whose Vice HOD role gives manage_teachers
    Route::middleware(['role:admin,teacher', 'dept.access:manage_teachers'])->group(function () {
        Route::get('/manage-teachers', [AdminController::class, 'manageTeachers'])->name('teacher.manage');
        Route::post('/store-teacher', [AdminController::class, 'storeTeacher'])->name('teacher.store');
        Route::post('/upload-teachers', [AdminController::class, 'uploadTeachers'])->name('teacher.upload');
        Route::post('/teachers/reset-password/{id}', [AdminController::class, 'resetTeacherPassword'])->name('teacher.reset');
        Route::delete('/teachers/delete/{id}', [AdminController::class, 'deleteTeacher'])->name('teacher.delete');
    });
});
