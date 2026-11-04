@extends('layouts.app')
@section('title', 'Departments')

@section('content')
<div style="display: flex; gap: 20px; flex-wrap: wrap; align-items: flex-start;">

    <!-- Left Side: Add Department -->
    <div class="custom-card" style="flex: 1; min-width: 300px;">
        <h3>Add Department / Course</h3>
        <form action="{{ route('departments.store') }}" method="POST" style="margin-top: 15px;">
            @csrf
            <div class="form-group">
                <input type="text" name="name" class="form-control" placeholder="Department name (e.g. BCA)" value="{{ old('name') }}" required>
            </div>
            <div class="form-group">
                <label>Short code (optional)</label>
                <input type="text" name="code" class="form-control" maxlength="20" placeholder="e.g. BCA" value="{{ old('code') }}">
            </div>
            <div class="form-group">
                <label>Course structure</label>
                <select name="structure_type" class="form-control">
                    <option value="semester" @selected(old('structure_type', 'semester') === 'semester')>Semester-based (2 per year)</option>
                    <option value="year" @selected(old('structure_type') === 'year')>Year-based (1 per year)</option>
                </select>
            </div>
            <div class="form-group">
                <label>Course length (years)</label>
                <input type="number" name="no_of_years" class="form-control" min="1" max="10" value="{{ old('no_of_years', 3) }}" required>
            </div>
            <button type="submit" class="btn-primary" style="width:100%;">Add Department</button>
        </form>
    </div>

    <!-- Right Side: Department List -->
    <div class="custom-card" style="flex: 3; min-width: 600px;">
        <h3>Departments</h3>
        <table style="width: 100%; border-collapse: collapse; margin-top: 15px;">
            <thead>
                <tr style="text-align: left; border-bottom: 2px solid var(--input-border);">
                    <th style="padding: 10px;">Name</th>
                    <th>Code</th>
                    <th>Structure</th>
                    <th>Years</th>
                    <th>Periods</th>
                    <th>HODs</th>
                    <th>Teachers</th>
                    <th>Active</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($departments as $dept)
                <tr style="border-bottom: 1px solid var(--input-border); {{ $dept->is_active ? '' : 'opacity: 0.6;' }}">
                    <td style="padding: 10px;">
                        <input form="dept-form-{{ $dept->id }}" type="text" name="name" class="form-control" value="{{ $dept->name }}" required>
                    </td>
                    <td style="width: 100px;">
                        <input form="dept-form-{{ $dept->id }}" type="text" name="code" class="form-control" maxlength="20" value="{{ $dept->code }}">
                    </td>
                    <td style="width: 130px;">
                        <select form="dept-form-{{ $dept->id }}" name="structure_type" class="form-control">
                            <option value="semester" @selected($dept->structure_type === 'semester')>Semester</option>
                            <option value="year" @selected($dept->structure_type === 'year')>Year</option>
                        </select>
                    </td>
                    <td style="width: 90px;">
                        <input form="dept-form-{{ $dept->id }}" type="number" name="no_of_years" class="form-control" min="1" max="10" value="{{ $dept->no_of_years }}" required>
                    </td>
                    <td>{{ $dept->periods }} {{ \Illuminate\Support\Str::plural($dept->period_label, $dept->periods) }}</td>
                    <td>{{ $dept->admin_count }}</td>
                    <td>{{ $dept->teacher_count }}</td>
                    <td>
                        <input form="dept-form-{{ $dept->id }}" type="hidden" name="is_active" value="0">
                        <input form="dept-form-{{ $dept->id }}" type="checkbox" name="is_active" value="1" @checked($dept->is_active)>
                    </td>
                    <td>
                        <button form="dept-form-{{ $dept->id }}" type="submit" class="btn-primary" style="padding: 6px 14px;">Save</button>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="9" style="padding: 15px; color: var(--text-secondary);">No departments yet. Add the first one on the left.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
        <p style="margin-top: 12px; font-size: 0.85rem; color: var(--text-secondary);">
            Inactive departments are kept but cannot be chosen when adding a new HOD.
        </p>

        <!-- One hidden form per row (inputs above point to them with the form="" attribute) -->
        @foreach($departments as $dept)
        <form id="dept-form-{{ $dept->id }}" action="{{ route('departments.update', $dept->id) }}" method="POST">
            @csrf
            @method('PUT')
        </form>
        @endforeach
    </div>

</div>
@endsection
