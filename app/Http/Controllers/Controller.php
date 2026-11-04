<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;

abstract class Controller
{
    // Helper function to log activities
    protected function logActivity($action)
    {
        DB::table('activity_logs')->insert([
            'user_id' => auth()->id() ?? null,
            'action' => $action,
            'ip_address' => request()->ip(),
            'created_at' => now()
        ]);
    }
}
