@extends('layouts.app')
@section('title', 'Teacher Dashboard')

@section('content')
@php
    $ist = fn ($date) => $date->copy()->timezone('Asia/Kolkata')->format('d-m-Y');
    $lastDay = fn ($date) => $date->copy()->timezone('Asia/Kolkata')->subSecond()->format('d-m-Y');
@endphp
<div class="custom-card" style="max-width: 700px;">
    <h3>Welcome, {{ $teacher->first_name }} {{ $teacher->last_name }}</h3>
    <p style="margin-top: 15px;">
        <strong>Department:</strong>
        @if($department)
            {{ $department->name }}
        @else
            <span style="color: var(--text-secondary);">No department assigned yet. Please contact your HOD.</span>
        @endif
    </p>
    <p style="margin-top: 15px;">
        <a href="{{ route('my-class-groups') }}" class="btn-primary" style="text-decoration: none; display: inline-block; padding: 8px 14px;">My Class Groups</a>
    </p>
</div>

<div class="custom-card" style="max-width: 700px; margin-top: 20px;">
    <h3>My Vice HOD roles</h3>
    @forelse($roles as $role)
        <div style="margin-top: 15px; padding-bottom: 12px; border-bottom: 1px solid var(--input-border);">
            <p>
                <strong>{{ $role->department }}</strong>
                @if($role->in_effect)
                    <span style="color: #16a34a;">- In effect</span>
                @else
                    <span style="color: var(--text-secondary);">- Starts on {{ $ist($role->starts_at) }}</span>
                @endif
            </p>
            <p style="font-size: 0.85rem; color: var(--text-secondary);">
                From {{ $ist($role->starts_at) }}
                @if($role->ended_at) to {{ $lastDay($role->ended_at) }} @else (no end date) @endif
            </p>
            <ul style="margin: 6px 0 0 18px;">
                @foreach($role->permissions as $label)
                    <li>{{ $label }}</li>
                @endforeach
            </ul>
        </div>
    @empty
        <p style="margin-top: 15px; color: var(--text-secondary);">You do not hold any Vice HOD role.</p>
    @endforelse
</div>
@endsection
