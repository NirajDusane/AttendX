<?php

namespace App\Http\Controllers;

use App\Models\Department;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DepartmentController extends Controller
{
    // List all departments (courses) with the add form
    public function index()
    {
        $columns = ['departments.id', 'departments.name', 'departments.code', 'departments.no_of_years', 'departments.structure_type', 'departments.is_active'];

        $departments = DB::table('departments')
            ->leftJoin('users', function ($join) {
                $join->on('users.department_id', '=', 'departments.id')->whereIn('users.role', ['admin', 'teacher']);
            })
            ->groupBy($columns)
            ->orderBy('departments.name')
            ->select(array_merge($columns, [
                DB::raw("COALESCE(SUM(users.role = 'admin'), 0) as admin_count"),
                DB::raw("COALESCE(SUM(users.role = 'teacher'), 0) as teacher_count"),
            ]))
            ->get()
            ->map(function ($dept) {
                $dept->periods = Department::periodCountFor($dept->structure_type, (int) $dept->no_of_years);
                $dept->period_label = Department::periodLabelFor($dept->structure_type);
                return $dept;
            });

        return view('admin.departments', compact('departments'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255|unique:departments,name',
            'code' => 'nullable|string|max:20|unique:departments,code',
            'no_of_years' => 'required|integer|min:1|max:10',
            'structure_type' => ['nullable', Rule::in(Department::STRUCTURES)],
        ]);

        Department::create([
            'name' => $data['name'],
            'code' => filled($data['code'] ?? null) ? strtoupper(trim($data['code'])) : null,
            'no_of_years' => $data['no_of_years'],
            'structure_type' => $data['structure_type'] ?? 'semester',
            'is_active' => true,
        ]);

        $this->logActivity('Added department: ' . $data['name']);
        return back()->with('success', 'Department added.');
    }

    public function update(Request $request, $id)
    {
        $department = Department::findOrFail($id);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('departments', 'name')->ignore($id)],
            'code' => ['nullable', 'string', 'max:20', Rule::unique('departments', 'code')->ignore($id)],
            'no_of_years' => 'required|integer|min:1|max:10',
            'structure_type' => ['sometimes', Rule::in(Department::STRUCTURES)],
            'is_active' => 'sometimes|boolean',
        ]);

        $wasActive = $department->is_active;

        $department->update([
            'name' => $data['name'],
            'code' => filled($data['code'] ?? null) ? strtoupper(trim($data['code'])) : null,
            'no_of_years' => $data['no_of_years'],
            'structure_type' => $data['structure_type'] ?? $department->structure_type,
            // a form that does not send the flag leaves it as it was
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $wasActive,
        ]);

        $this->logActivity('Updated department: ' . $data['name']);

        if ($wasActive !== $department->is_active) {
            $this->logActivity(($department->is_active ? 'Activated' : 'Deactivated') . ' department: ' . $data['name']);
        }

        return back()->with('success', 'Department updated.');
    }
}
