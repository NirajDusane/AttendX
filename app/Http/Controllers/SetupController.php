<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SetupController extends Controller
{
    // Show the setup form
    public function showSetupForm()
    {
        return view('setup.college');
    }

    // Save the data to DB
    public function saveSetup(Request $request)
    {
        $request->validate([
            'college_name' => 'required|string|max:255',
            'address' => 'required|string',
        ]);

        $data = [
            'college_name' => $request->college_name,
            'address' => $request->address,
            'setup_completed' => true, // Flag changed!
            'updated_at' => now(),
        ];

        // There is only ever one settings row; create it if it is missing
        $existing = DB::table('college_settings')->first();

        if ($existing) {
            DB::table('college_settings')->where('id', $existing->id)->update($data);
        } else {
            DB::table('college_settings')->insert($data + ['created_at' => now()]);
        }

        return redirect()->route('dashboard')->with('success', 'College Setup Completed Successfully!');
    }
}
