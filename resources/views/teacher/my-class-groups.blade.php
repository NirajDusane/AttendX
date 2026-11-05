@extends('layouts.app')
@section('title', 'My Class Groups')

@section('content')
<div class="custom-card">
    <h3>Class Groups in My Department</h3>
    <table style="width: 100%; border-collapse: collapse; margin-top: 15px;">
        <thead>
            <tr style="text-align: left; border-bottom: 2px solid var(--input-border);">
                <th style="padding: 10px;">Class</th>
                <th>Session</th>
                <th>Status</th>
                <th>My class teacher assignment</th>
            </tr>
        </thead>
        <tbody>
            @forelse($classGroups as $group)
            <tr style="border-bottom: 1px solid var(--input-border);">
                <td style="padding: 10px;">{{ $group->department->name }} - {{ $group->label() }}</td>
                <td>{{ $group->academicSession->name }}</td>
                <td>{{ $group->is_active ? 'Active' : 'Inactive' }}</td>
                <td>
                    @forelse($group->assignments as $assignment)
                        <div>
                            {{ $assignment->assigned_at->timezone('Asia/Kolkata')->format('d-m-Y') }}
                            to
                            {{ $assignment->ended_at ? $assignment->ended_at->timezone('Asia/Kolkata')->format('d-m-Y') : 'now' }}
                            ({{ $assignment->ended_at === null ? 'Active' : 'Previous' }})
                        </div>
                    @empty
                        <span style="color: var(--text-secondary);">-</span>
                    @endforelse
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="4" style="padding: 15px; color: var(--text-secondary);">No class groups found for your department.</td>
            </tr>
            @endforelse
        </tbody>
    </table>
    <p style="margin-top: 12px; font-size: 0.85rem; color: var(--text-secondary);">This page is read-only.</p>
</div>
@endsection
