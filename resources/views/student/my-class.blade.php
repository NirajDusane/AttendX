@extends('layouts.app')
@section('title', 'My Class')

@section('content')
<div class="custom-card" style="max-width: 500px;">
    <h3>My Class</h3>
    @if($group)
        <p style="margin-top: 15px;"><strong>Course:</strong> {{ $group->department->name }}</p>
        <p><strong>Class:</strong> {{ $group->label() }}</p>
        <p><strong>Session:</strong> {{ $group->academicSession->name }}</p>
        <p>
            <strong>Class teacher:</strong>
            @if($group->activeAssignment)
                {{ $group->activeAssignment->teacher->first_name }} {{ $group->activeAssignment->teacher->last_name }}
            @else
                <span style="color: var(--text-secondary);">Not assigned yet</span>
            @endif
        </p>
    @else
        <p style="margin-top: 15px; color: var(--text-secondary);">You are not in a class group yet. Your class will appear here once your HOD adds you to one.</p>
    @endif
</div>
@endsection
