@extends('layouts.app')
@section('title', 'Class Teacher')

@section('content')
@php
    $active = $assignments->first(fn ($a) => $a->ended_at === null);
    $ist = fn ($date) => $date ? $date->timezone('Asia/Kolkata')->format('d-m-Y H:i') : '-';
@endphp
<div style="display: flex; gap: 20px; flex-wrap: wrap; align-items: flex-start;">

    <!-- Left Side: Current class teacher and assign form -->
    <div class="custom-card" style="flex: 1; min-width: 300px;">
        <h3>{{ $group->department->name }} - {{ $group->label() }}</h3>
        <p style="color: var(--text-secondary); margin-top: 5px;">
            Session {{ $group->academicSession->name }} &middot; {{ $group->is_active ? 'Active' : 'Inactive' }}
        </p>

        <p style="margin-top: 15px;">
            <strong>Current class teacher:</strong><br>
            @if($active)
                {{ $active->teacher->first_name }} {{ $active->teacher->last_name }}
            @else
                <span style="color: var(--text-secondary);">Not assigned</span>
            @endif
        </p>

        <form action="{{ route('class-groups.assign', $group->id) }}" method="POST" style="margin-top: 15px;">
            @csrf
            <div class="form-group">
                <label>{{ $active ? 'Replace class teacher with' : 'Assign class teacher' }}</label>
                <select name="teacher_id" class="form-control" required>
                    <option value="">Choose teacher</option>
                    @foreach($eligibleTeachers as $teacher)
                        <option value="{{ $teacher->id }}">{{ $teacher->first_name }} {{ $teacher->last_name }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn-primary" style="width:100%;" @disabled(!$group->is_active)>
                {{ $active ? 'Replace Class Teacher' : 'Assign Class Teacher' }}
            </button>
            @unless($group->is_active)
                <p style="margin-top: 8px; font-size: 0.85rem; color: var(--text-secondary);">Activate this class group to change its class teacher.</p>
            @endunless
            @if($eligibleTeachers->isEmpty())
                <p style="margin-top: 8px; font-size: 0.85rem; color: var(--text-secondary);">No other active teacher found in this department.</p>
            @endif
        </form>

        <p style="margin-top: 15px;"><a href="{{ route('class-groups.index') }}">&larr; Back to class groups</a></p>
    </div>

    <!-- Right Side: History -->
    <div class="custom-card" style="flex: 3; min-width: 500px;">
        <h3>Class Teacher History</h3>
        <table style="width: 100%; border-collapse: collapse; margin-top: 15px;">
            <thead>
                <tr style="text-align: left; border-bottom: 2px solid var(--input-border);">
                    <th style="padding: 10px;">Teacher</th>
                    <th>Assigned</th>
                    <th>Ended</th>
                    <th>Status</th>
                    <th>Changed by</th>
                </tr>
            </thead>
            <tbody>
                @forelse($assignments as $assignment)
                <tr style="border-bottom: 1px solid var(--input-border);">
                    <td style="padding: 10px;">{{ $assignment->teacher->first_name }} {{ $assignment->teacher->last_name }}</td>
                    <td>{{ $ist($assignment->assigned_at) }}</td>
                    <td>{{ $ist($assignment->ended_at) }}</td>
                    <td>{{ $assignment->ended_at === null ? 'Active' : 'Previous' }}</td>
                    <td>
                        @if($assignment->assignedBy)
                            {{ $assignment->assignedBy->first_name }} {{ $assignment->assignedBy->last_name }}
                        @else
                            -
                        @endif
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="5" style="padding: 15px; color: var(--text-secondary);">No class teacher has been assigned yet.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
        <p style="margin-top: 12px; font-size: 0.85rem; color: var(--text-secondary);">
            Times are in IST. Old assignments are kept for good; replacing a teacher only ends the earlier one.
        </p>
    </div>

</div>
@endsection
