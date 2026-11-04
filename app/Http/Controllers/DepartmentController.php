<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DepartmentController extends Controller
{
    // List all departments with the add form
    public function index()
    {
        $departments = DB::table('departments')
            ->leftJoin('users', function ($join) {
                $join->on('users.department_id', '=', 'departments.id')->where('users.role', '=', 'admin');
            })
            ->groupBy('departments.id', 'departments.name', 'departments.no_of_years')
            ->orderBy('departments.name')
            ->select('departments.id', 'departments.name', 'departments.no_of_years', DB::raw('COUNT(users.id) as admin_count'))
            ->get();

        return view('admin.departments', compact('departments'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255|unique:departments,name',
            'no_of_years' => 'required|integer|min:1|max:10',
        ]);

        DB::table('departments')->insert([
            'name' => $data['name'],
            'no_of_years' => $data['no_of_years'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->logActivity('Added department: ' . $data['name']);
        return back()->with('success', 'Department added.');
    }

    public function update(Request $request, $id)
    {
        abort_if(!DB::table('departments')->where('id', $id)->exists(), 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('departments', 'name')->ignore($id)],
            'no_of_years' => 'required|integer|min:1|max:10',
        ]);

        DB::table('departments')->where('id', $id)->update([
            'name' => $data['name'],
            'no_of_years' => $data['no_of_years'],
            'updated_at' => now(),
        ]);

        $this->logActivity('Updated department: ' . $data['name']);
        return back()->with('success', 'Department updated.');
    }
}
