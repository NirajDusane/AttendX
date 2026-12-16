<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * This seeder no longer creates any user. A Super Admin is created with
     * `php artisan app:create-super-admin`, which asks for the password with hidden input.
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

        $this->command->info('Default college settings and academic session created.');
        $this->command->warn('No user was created. Create the first Super Admin with: php artisan app:create-super-admin');
    }
}
