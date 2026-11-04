@extends('layouts.app')
@section('title', 'Departments')

@section('content')
<div style="display: flex; gap: 20px; flex-wrap: wrap; align-items: flex-start;">

    <!-- Left Side: Add Department -->
    <div class="custom-card" style="flex: 1; min-width: 300px;">
        <h3>Add Department</h3>
        <form action="{{ route('departments.store') }}" method="POST" style="margin-top: 15px;">
            @csrf
            <div class="form-group">
                <input type="text" name="name" class="form-control" placeholder="Department name (e.g. BCA)" value="{{ old('name') }}" required>
            </div>
            <div class="form-group">
                <label>Course length (years)</label>
                <input type="number" name="no_of_years" class="form-control" min="1" max="10" value="{{ old('no_of_years', 3) }}" required>
            </div>
            <button type="submit" class="btn-primary" style="width:100%;">Add Department</button>
        </form>
    </div>

    <!-- Right Side: Department List -->
    <div class="custom-card" style="flex: 2; min-width: 500px;">
        <h3>Departments</h3>
        <table style="width: 100%; border-collapse: collapse; margin-top: 15px;">
            <thead>
                <tr style="text-align: left; border-bottom: 2px solid var(--input-border);">
                    <th style="padding: 10px;">Name</th>
                    <th>Years</th>
                    <th>Admins</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($departments as $dept)
                <tr style="border-bottom: 1px solid var(--input-border);">
                    <td style="padding: 10px;">
                        <input form="dept-form-{{ $dept->id }}" type="text" name="name" class="form-control" value="{{ $dept->name }}" required>
                    </td>
                    <td style="width: 110px;">
                        <input form="dept-form-{{ $dept->id }}" type="number" name="no_of_years" class="form-control" min="1" max="10" value="{{ $dept->no_of_years }}" required>
                    </td>
                    <td>{{ $dept->admin_count }}</td>
                    <td>
                        <button form="dept-form-{{ $dept->id }}" type="submit" class="btn-primary" style="padding: 6px 14px;">Save</button>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="4" style="padding: 15px; color: var(--text-secondary);">No departments yet. Add the first one on the left.</td>
                </tr>
                @endforelse
            </tbody>
        </table>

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
