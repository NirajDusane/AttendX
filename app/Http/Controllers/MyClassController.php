<?php

namespace App\Http\Controllers;

use App\Models\AcademicSession;
use App\Models\ClassGroup;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Read-only class information for teachers and students. Nothing here can change data,
 * and each person only ever sees their own information.
 */
class MyClassController extends Controller
{
    /**
     * Teacher: class groups of their own department, with only THEIR OWN assignments.
     * Other teachers' names are never loaded.
     */
    public function teacher()
    {
        $teacher = Auth::user();

        $classGroups = $teacher->department_id === null
            ? collect()
            : ClassGroup::query()
                ->with([
                    'department',
                    'academicSession',
                    'assignments' => fn ($q) => $q->where('teacher_id', $teacher->id)->orderByDesc('assigned_at'),
                ])
                ->where('department_id', $teacher->department_id)
                ->orderByDesc('academic_session_id')
                ->orderBy('period_number')
                ->orderBy('division')
                ->get();

        return view('teacher.my-class-groups', compact('classGroups'));
    }

    /**
     * Student: the class group that matches their own student record in the current session,
     * and its active class teacher.
     */
    public function student()
    {
        $student = Auth::user();
        $group = null;

        $details = DB::table('student_details')->where('user_id', $student->id)->first();
        $session = AcademicSession::current();

        if ($details && $session) {
            $group = ClassGroup::query()
                ->with(['department', 'academicSession', 'activeAssignment.teacher'])
                ->where('department_id', $details->department_id)
                ->where('academic_session_id', $session->id)
                ->where('period_number', $details->current_semester_number)
                ->whereRaw("COALESCE(division, '') = ?", [ClassGroup::normalizeDivision($details->division) ?? ''])
                ->first();
        }

        return view('student.my-class', compact('group'));
    }
}
