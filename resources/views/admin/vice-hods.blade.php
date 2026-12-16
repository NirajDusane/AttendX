@extends('layouts.app')
@section('title', 'Vice HODs')

@php
    $ist = fn ($date) => $date ? $date->copy()->timezone('Asia/Kolkata')->format('d-m-Y H:i') : '-';
    // An end is stored as the moment the rights stop. People think in "the last day", so show that day.
    $lastDay = fn ($date) => $date->copy()->timezone('Asia/Kolkata')->subSecond()->format('d-m-Y');
    $showDepartment = $departments->count() > 1;
@endphp

@section('content')
<div style="display: flex; gap: 20px; flex-wrap: wrap; align-items: flex-start;">

    <!-- Left Side: give rights -->
    <div class="custom-card" style="flex: 1; min-width: 320px;">
        <h3>Give Vice HOD Rights</h3>
        <p style="font-size: 0.85rem; color: var(--text-secondary); margin-top: 6px;">
            A Vice HOD stays a teacher. They get only the permissions you tick, only in this department, and only for the dates you set.
        </p>
        <form action="{{ route('vice-hods.store') }}" method="POST" style="margin-top: 15px;">
            @csrf

            <div class="form-group">
                <label>Department</label>
                @if($isSuperAdmin)
                    <select name="department_id" class="form-control" required>
                        <option value="">Choose department</option>
                        @foreach($departments->where('is_active', true) as $dept)
                            <option value="{{ $dept->id }}" @selected((string) old('department_id', $filterId) === (string) $dept->id)>{{ $dept->name }}</option>
                        @endforeach
                    </select>
                @else
                    <input type="text" class="form-control" value="{{ $departments->first()?->name }}" disabled>
                @endif
            </div>

            <div class="form-group">
                <label>Teacher</label>
                <select name="teacher_id" class="form-control">
                    <option value="">Choose a teacher</option>
                    @foreach($teachers as $teacher)
                        <option value="{{ $teacher->id }}" @selected((string) old('teacher_id') === (string) $teacher->id)>
                            {{ $teacher->first_name }} {{ $teacher->last_name }} ({{ $teacher->email }}){{ $isSuperAdmin && $teacher->department_name ? ' - ' . $teacher->department_name : '' }}
                        </option>
                    @endforeach
                </select>
                <p style="font-size: 0.8rem; color: var(--text-secondary); margin: 8px 0 4px;">
                    @if($isSuperAdmin) Or type the exact email of a teacher. @else For a teacher from another department, leave the list empty and type their exact email. @endif
                </p>
                <input type="email" name="teacher_email" class="form-control" placeholder="teacher@example.com" value="{{ old('teacher_email') }}">
            </div>

            <div class="form-group">
                <label>Permissions (tick at least one)</label>
                @foreach($labels as $name => [$label, $hasScreen])
                    <label style="display: block; font-weight: normal; margin: 6px 0;">
                        <input type="checkbox" name="permissions[]" value="{{ $name }}" @checked(in_array($name, (array) old('permissions', []), true))>
                        {{ $label }}
                        @unless($hasScreen)<span style="font-size: 0.75rem; color: var(--text-secondary);">(screen not built yet)</span>@endunless
                    </label>
                @endforeach
            </div>

            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                <div class="form-group" style="flex: 1; min-width: 140px;">
                    <label>First day (optional)</label>
                    <input type="date" name="starts_on" class="form-control" value="{{ old('starts_on') }}">
                </div>
                <div class="form-group" style="flex: 1; min-width: 140px;">
                    <label>Last day (optional)</label>
                    <input type="date" name="ends_on" class="form-control" value="{{ old('ends_on') }}">
                </div>
            </div>
            <p style="font-size: 0.8rem; color: var(--text-secondary); margin-bottom: 12px;">
                Leave the first day empty to start now. Leave the last day empty for no end. The last day is included. Dates are in IST.
            </p>

            <button type="submit" class="btn-primary" style="width:100%;">Give Rights</button>
        </form>
    </div>

    <!-- Right Side: lists -->
    <div style="flex: 3; min-width: 600px; display: flex; flex-direction: column; gap: 20px;">

        @if($isSuperAdmin)
        <div class="custom-card">
            <form method="GET" action="{{ route('vice-hods.index') }}" style="display: flex; gap: 10px; align-items: flex-end;">
                <div>
                    <label style="font-size: 0.85rem;">Show department</label>
                    <select name="department_id" class="form-control">
                        <option value="">All</option>
                        @foreach($departments as $dept)
                            <option value="{{ $dept->id }}" @selected($filterId === (int) $dept->id)>{{ $dept->name }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="btn-primary" style="padding: 8px 16px;">Filter</button>
                <a href="{{ route('vice-hods.index') }}" style="padding: 8px 4px;">Clear</a>
            </form>
        </div>
        @endif

        @foreach([['Current Vice HODs', $current, 'current', 'No Vice HOD has rights right now.'], ['Upcoming', $upcoming, 'upcoming', 'No role is waiting to start.']] as [$title, $rows, $kind, $emptyText])
        <div class="custom-card">
            <h3>{{ $title }}</h3>
            <table style="width: 100%; border-collapse: collapse; margin-top: 15px;">
                <thead>
                    <tr style="text-align: left; border-bottom: 2px solid var(--input-border);">
                        <th style="padding: 10px;">Teacher</th>
                        @if($showDepartment)<th>Department</th>@endif
                        <th>Permissions</th>
                        <th>Period (IST)</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $role)
                    <tr style="border-bottom: 1px solid var(--input-border); vertical-align: top;">
                        <td style="padding: 10px;">
                            <strong>{{ $role->user->first_name }} {{ $role->user->last_name }}</strong><br>
                            <span style="font-size: 0.8rem; color: var(--text-secondary);">{{ $role->user->email }}</span>
                        </td>
                        @if($showDepartment)<td>{{ $role->department->name }}</td>@endif
                        <td style="font-size: 0.85rem;">
                            @foreach($role->permissionNames() as $name)
                                <div>{{ $labels[$name][0] ?? $name }}</div>
                            @endforeach
                        </td>
                        <td style="font-size: 0.85rem; white-space: nowrap;">
                            From {{ $ist($role->starts_at) }}<br>
                            @if($role->ended_at) Last day {{ $lastDay($role->ended_at) }} @else No end date @endif
                        </td>
                        <td style="min-width: 230px;">
                            <details>
                                <summary style="cursor: pointer;">Change permissions</summary>
                                <form action="{{ route('vice-hods.change', $role->id) }}" method="POST" style="margin-top: 8px;">
                                    @csrf
                                    @php $has = $role->permissionNames(); @endphp
                                    @foreach($labels as $name => [$label, $hasScreen])
                                        <label style="display: block; font-weight: normal; font-size: 0.85rem; margin: 4px 0;">
                                            <input type="checkbox" name="permissions[]" value="{{ $name }}" @checked(in_array($name, $has, true))> {{ $label }}
                                        </label>
                                    @endforeach
                                    <button type="submit" class="btn-primary" style="padding: 6px 12px; margin-top: 6px;">Save</button>
                                </form>
                            </details>
                            <details style="margin-top: 6px;">
                                <summary style="cursor: pointer;">{{ $kind === 'upcoming' ? 'Cancel' : 'End rights' }}</summary>
                                <form action="{{ route('vice-hods.end', $role->id) }}" method="POST" style="margin-top: 8px;" onsubmit="return confirm('End these Vice HOD rights?')">
                                    @csrf
                                    <label style="display: block; font-weight: normal; font-size: 0.85rem;"><input type="radio" name="when" value="now" checked> {{ $kind === 'upcoming' ? 'Cancel it' : 'End now' }}</label>
                                    @if($kind === 'current')
                                    <label style="display: block; font-weight: normal; font-size: 0.85rem; margin-top: 4px;"><input type="radio" name="when" value="date"> After this last day:</label>
                                    <input type="date" name="ends_on" class="form-control" style="margin-top: 4px;">
                                    @endif
                                    <button type="submit" class="btn-primary" style="padding: 6px 12px; margin-top: 6px; background: #ef4444;">Confirm</button>
                                </form>
                            </details>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="{{ $showDepartment ? 5 : 4 }}" style="padding: 15px; color: var(--text-secondary);">{{ $emptyText }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @endforeach

        <div class="custom-card">
            <h3>History (ended roles)</h3>
            <p style="font-size: 0.85rem; color: var(--text-secondary);">Ended roles are kept for the record and are never deleted.</p>
            <table style="width: 100%; border-collapse: collapse; margin-top: 15px;">
                <thead>
                    <tr style="text-align: left; border-bottom: 2px solid var(--input-border);">
                        <th style="padding: 10px;">Teacher</th>
                        @if($showDepartment)<th>Department</th>@endif
                        <th>Permissions</th>
                        <th>From</th>
                        <th>Ended</th>
                        <th>Given by / ended by</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($ended as $role)
                    <tr style="border-bottom: 1px solid var(--input-border); vertical-align: top; opacity: 0.85;">
                        <td style="padding: 10px;">{{ $role->user->first_name }} {{ $role->user->last_name }}<br><span style="font-size: 0.8rem; color: var(--text-secondary);">{{ $role->user->email }}</span></td>
                        @if($showDepartment)<td>{{ $role->department->name }}</td>@endif
                        <td style="font-size: 0.85rem;">{{ collect($role->permissionNames())->map(fn ($n) => $labels[$n][0] ?? $n)->implode(', ') }}</td>
                        <td style="font-size: 0.85rem; white-space: nowrap;">{{ $ist($role->starts_at) }}</td>
                        <td style="font-size: 0.85rem; white-space: nowrap;">{{ $ist($role->ended_at) }}</td>
                        <td style="font-size: 0.85rem;">
                            {{ $role->grantedBy ? trim($role->grantedBy->first_name . ' ' . $role->grantedBy->last_name) : '-' }}
                            /
                            {{ $role->endedBy ? trim($role->endedBy->first_name . ' ' . $role->endedBy->last_name) : '-' }}
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="{{ $showDepartment ? 6 : 5 }}" style="padding: 15px; color: var(--text-secondary);">Nothing here yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
