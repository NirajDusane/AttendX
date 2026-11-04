<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Carbon\Carbon;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $now = Carbon::now();

        // 1. Create Default College Settings (Setup not completed yet)
        // This triggers the "First Time Setup Wizard" when admin logs in.
        DB::table('college_settings')->insert([
            'college_name' => null,
            'address' => null,
            'setup_completed' => false, // Important Flag
            'allowed_attendance_methods' => json_encode(['pin', 'manual_board', 'qr_scan']),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // 2. Create the First Academic Session
        DB::table('academic_sessions')->insert([
            'name' => '2024-2025',
            'is_current' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // 3. Create the SUPER ADMIN (Principal / System Owner)
        // You will use these credentials to login for the first time.
        DB::table('users')->insert([
            'first_name' => 'Super',
            'middle_name' => null,
            'last_name' => 'Admin',
            'email' => 'admin@college.com',
            'mobile' => '7410763418',
            'password' => Hash::make('123'), // Securely Hashed Password
            'role' => 'super_admin',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        
        // Console success message
        $this->command->info('Super Admin created successfully! Email: admin@college.com | Password: 123');
    }
}