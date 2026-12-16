@extends('layouts.app')
@section('title', 'Manage Teachers')

@section('content')
<!-- 🔥 Added align-items: stretch to make both cards equal height -->
<div style="display: flex; gap: 20px; flex-wrap: wrap; align-items: stretch;">

    <!-- Left Side: Manual & Upload Forms -->
    <div class="custom-card" style="flex: 1; min-width: 350px;">
        <h3>Add Teacher</h3>
        <form action="{{ route('teacher.store') }}" method="POST" style="margin-top: 15px;">
            @csrf
            @if($departments->isNotEmpty())<input type="hidden" name="department_id" value="{{ $department->id }}">@endif
            <!-- 🔥 Added Middle Name -->
            <div style="display: flex; gap: 10px; margin-bottom: 15px;">
                <input type="text" name="first_name" class="form-control" placeholder="First Name" required>
                <input type="text" name="middle_name" class="form-control" placeholder="Middle Name">
            </div>
            <div style="display: flex; gap: 10px; margin-bottom: 15px;">
                <input type="text" name="last_name" class="form-control" placeholder="Last Name" required>
                <input type="email" name="email" class="form-control" placeholder="Email Address" required>
            </div>
            <div style="display: flex; gap: 10px; margin-bottom: 15px;">
                <input type="tel" name="mobile" class="form-control" placeholder="Mobile (optional)" value="{{ old('mobile') }}">
            </div>
            <p style="font-size: 0.8rem; color: var(--text-secondary); margin-bottom: 8px;">Class teacher only: fill the semester (and division) to assign a class. Leave both empty for a subject teacher.</p>
            <div style="display: flex; gap: 10px; margin-bottom: 15px;">
                <input type="number" name="semester_number" class="form-control" placeholder="Semester (optional)" min="1" value="{{ old('semester_number') }}">
                <input type="text" name="division" class="form-control" placeholder="Division (optional)" value="{{ old('division') }}">
            </div>
            <button type="submit" class="btn-primary" style="width:100%;">Add Teacher & Send Mail</button>
        </form>

        <hr style="margin: 20px 0; border-top: 1px solid var(--input-border);">

        <!-- Bulk Upload Area -->
        <h3>Bulk Upload (CSV / Excel)</h3>
        <p style="font-size: 0.8rem; color: var(--text-secondary);">Columns: First Name, Middle Name, Last Name, Semester, Division, Email, Mobile (Semester and Division may be empty)</p>
        <form action="{{ route('teacher.upload') }}" method="POST" enctype="multipart/form-data">
            @csrf
            @if($departments->isNotEmpty())<input type="hidden" name="department_id" value="{{ $department->id }}">@endif
            <!-- 🔥 Changed name to upload_file and added Excel accept formats -->
            <input type="file" name="upload_file" accept=".csv, application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, application/vnd.ms-excel" class="form-control" style="margin: 10px 0;" required>
            <button type="submit" class="btn-primary" style="background: #64748b; width: 100%;">Upload & Auto-Process</button>
        </form>
    </div>

    <!-- Right Side: Existing Teachers List -->
    <div class="custom-card" style="flex: 2; min-width: 500px;">
        <h3>My Department Teachers</h3>
        @if($departments->isNotEmpty())
        <!-- A Vice HOD with rights in several departments chooses which one to work on -->
        <form method="GET" action="{{ route('teacher.manage') }}" style="display: flex; gap: 10px; align-items: flex-end; margin-top: 10px;">
            <div>
                <label style="font-size: 0.85rem;">Department</label>
                <select name="department_id" class="form-control">
                    @foreach($departments as $option)
                        <option value="{{ $option->id }}" @selected((int) $option->id === (int) $department->id)>{{ $option->name }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn-primary" style="padding: 8px 16px;">Show</button>
        </form>
        @endif
        <table style="width: 100%; border-collapse: collapse; margin-top: 15px;">
            <thead>
                <tr style="text-align: left; border-bottom: 2px solid var(--input-border);">
                    <th style="padding: 10px;">Name</th>
                    <th>Email</th>
                    <th>Class Assigned</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach($teachers as $teacher)
                <tr style="border-bottom: 1px solid var(--input-border);">
                    <td style="padding: 10px; font-weight: bold;">
                        {{ $teacher->first_name }} {{ $teacher->middle_name }} {{ $teacher->last_name }}
                    </td>
                    <td>{{ $teacher->email }}</td>
                    <td>
                        @if($teacher->semester_number)
                        <span style="background: var(--input-bg); padding: 4px 8px; border-radius: 4px; font-size: 0.85rem;">
                            Sem {{ $teacher->semester_number }} {{ $teacher->division ? '- Div '.$teacher->division : '' }}
                        </span>
                        @else
                        <span style="color: var(--text-secondary); font-size: 0.85rem;">Not a class teacher</span>
                        @endif
                    </td>
                    <td style="white-space: nowrap;">
                        @if(in_array($teacher->id, $protectedIds, true))
                        <span style="color: var(--text-secondary); font-size: 0.85rem;">Vice HOD (HOD only)</span>
                        @else
                        <form action="{{ route('teacher.reset', $teacher->id) }}" method="POST" style="display: inline;" onsubmit="return confirm('Send a new password to this teacher?')">
                            @csrf
                            <button type="submit" title="Reset Password" style="background: none; border: none; cursor: pointer; color: var(--primary-color); margin-right: 10px;">🔄</button>
                        </form>
                        <form action="{{ route('teacher.delete', $teacher->id) }}" method="POST" style="display: inline;" onsubmit="return confirm('Are you sure?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" title="Delete" style="background: none; border: none; cursor: pointer; color: #ef4444;">🗑️</button>
                        </form>
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection