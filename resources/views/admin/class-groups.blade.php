@extends('layouts.app')
@section('title', 'Class Groups')

@section('content')
<div style="display: flex; gap: 20px; flex-wrap: wrap; align-items: flex-start;">

    {{-- Left side: add a class group (only for people who may manage class groups) --}}
    @if($manageIds === null || $manageDepartments->isNotEmpty())
    <div class="custom-card" style="flex: 1; min-width: 300px;">
        <h3>Add Class Group</h3>
        <form action="{{ route('class-groups.store') }}" method="POST" style="margin-top: 15px;">
            @csrf
            <div class="form-group">
                <label>Department</label>
                @if($manageIds !== null && count($manageIds) <= 1)
                    <input type="text" class="form-control" value="{{ $manageDepartments->first()?->name }}" disabled>
                @else
                    <select name="department_id" class="form-control" required>
                        <option value="">Choose department</option>
                        @foreach($manageDepartments->where('is_active', true) as $dept)
                            <option value="{{ $dept->id }}" @selected((string) old('department_id') === (string) $dept->id)>
                                {{ $dept->name }} ({{ $dept->periodLabel() }} 1-{{ $dept->periodCount() }})
                            </option>
                        @endforeach
                    </select>
                @endif
            </div>
            <div class="form-group">
                <label>Academic session</label>
                <select name="academic_session_id" class="form-control" required>
                    @forelse($openSessions as $session)
                        <option value="{{ $session->id }}" @selected((string) old('academic_session_id', $session->is_current ? $session->id : '') === (string) $session->id)>
                            {{ $session->name }}{{ $session->is_current ? ' (current)' : '' }}
                        </option>
                    @empty
                        <option value="">No open session available</option>
                    @endforelse
                </select>
            </div>
            <div class="form-group">
                <label>Semester / Year number</label>
                <input type="number" name="period_number" class="form-control" min="1" value="{{ old('period_number') }}" required>
            </div>
            <div class="form-group">
                <label>Division (optional)</label>
                <input type="text" name="division" class="form-control" maxlength="10" placeholder="e.g. A (leave empty if none)" value="{{ old('division') }}">
            </div>
            <button type="submit" class="btn-primary" style="width:100%;">Add Class Group</button>
        </form>
    </div>
    @endif

    <!-- Right Side: Filters and list -->
    <div class="custom-card" style="flex: 3; min-width: 600px;">
        <h3>Class Groups</h3>

        <form method="GET" action="{{ route('class-groups.index') }}" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: flex-end; margin-top: 15px;">
            @if($showDepartmentFilter)
            <div>
                <label style="font-size: 0.85rem;">Department</label>
                <select name="department_id" class="form-control">
                    <option value="">All</option>
                    @foreach($departments as $dept)
                        <option value="{{ $dept->id }}" @selected((string) $filters['department_id'] === (string) $dept->id)>{{ $dept->name }}</option>
                    @endforeach
                </select>
            </div>
            @endif
            <div>
                <label style="font-size: 0.85rem;">Session</label>
                <select name="academic_session_id" class="form-control">
                    <option value="">All</option>
                    @foreach($sessions as $session)
                        <option value="{{ $session->id }}" @selected((string) $filters['academic_session_id'] === (string) $session->id)>{{ $session->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label style="font-size: 0.85rem;">Semester / Year</label>
                <input type="number" name="period_number" class="form-control" min="1" style="width: 90px;" value="{{ $filters['period_number'] }}">
            </div>
            <div>
                <label style="font-size: 0.85rem;">Division</label>
                <select name="division" class="form-control">
                    <option value="">All</option>
                    <option value="none" @selected($filters['division'] === 'none')>No division</option>
                    @foreach($divisions as $division)
                        <option value="{{ $division }}" @selected($filters['division'] === $division)>{{ $division }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn-primary" style="padding: 8px 16px;">Filter</button>
            <a href="{{ route('class-groups.index') }}" style="padding: 8px 4px;">Clear</a>
        </form>

        <table style="width: 100%; border-collapse: collapse; margin-top: 15px;">
            <thead>
                <tr style="text-align: left; border-bottom: 2px solid var(--input-border);">
                    <th style="padding: 10px;">Department</th>
                    <th>Session</th>
                    <th>Sem / Year</th>
                    <th>Division</th>
                    <th>Class Teacher</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($classGroups as $group)
                @php
                    $canManage = $manageIds === null || in_array((int) $group->department_id, $manageIds, true);
                    $canAssign = $assignIds === null || in_array((int) $group->department_id, $assignIds, true);
                    $teacher = $group->activeAssignment?->teacher;
                    // open sessions, plus this group's own session if it has since ended (concat returns a new collection)
                    $rowSessions = $openSessions->contains('id', $group->academic_session_id)
                        ? $openSessions
                        : $openSessions->concat([$group->academicSession])->sortByDesc('id');
                @endphp
                <tr style="border-bottom: 1px solid var(--input-border); {{ $group->is_active ? '' : 'opacity: 0.6;' }}">
                    <td style="padding: 10px;">{{ $group->department->name }}</td>
                    @if($canManage)
                    <td style="width: 150px;">
                        <select form="group-form-{{ $group->id }}" name="academic_session_id" class="form-control">
                            @foreach($rowSessions as $session)
                                <option value="{{ $session->id }}" @selected((int) $session->id === (int) $group->academic_session_id)>{{ $session->name }}</option>
                            @endforeach
                        </select>
                    </td>
                    <td style="width: 90px;">
                        <input form="group-form-{{ $group->id }}" type="number" name="period_number" class="form-control" min="1" max="{{ $group->department->periodCount() }}" value="{{ $group->period_number }}" required>
                    </td>
                    <td style="width: 90px;">
                        <input form="group-form-{{ $group->id }}" type="text" name="division" class="form-control" maxlength="10" value="{{ $group->division }}">
                    </td>
                    @else
                    <td>{{ $group->academicSession->name }}</td>
                    <td>{{ $group->period_number }}</td>
                    <td>{{ $group->division }}</td>
                    @endif
                    <td>
                        @if($teacher)
                            {{ $teacher->first_name }} {{ $teacher->last_name }}
                            <span style="font-size: 0.8rem; color: var(--text-secondary);">(since {{ $group->activeAssignment->assigned_at->timezone('Asia/Kolkata')->format('d-m-Y') }})</span>
                        @else
                            <span style="color: var(--text-secondary);">Not assigned</span>
                        @endif
                    </td>
                    <td>{{ $group->is_active ? 'Active' : 'Inactive' }}</td>
                    <td style="white-space: nowrap;">
                        @if($canManage)
                        <button form="group-form-{{ $group->id }}" type="submit" class="btn-primary" style="padding: 6px 12px;">Save</button>
                        @endif
                        @if($canAssign)
                        <a href="{{ route('class-groups.history', $group->id) }}" class="btn-primary" style="padding: 6px 12px; text-decoration: none; display: inline-block;">Teacher</a>
                        @endif
                        @if($canManage)
                        <button form="toggle-form-{{ $group->id }}" type="submit" class="btn-primary" style="padding: 6px 12px;">{{ $group->is_active ? 'Deactivate' : 'Activate' }}</button>
                        @endif
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="7" style="padding: 15px; color: var(--text-secondary);">No class groups found. Add one on the left.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
        <p style="margin-top: 12px; font-size: 0.85rem; color: var(--text-secondary);">
            The department of a class group cannot be changed after it is created. Deactivating a class group keeps its class teacher history.
        </p>

        <!-- One hidden form per row (inputs and buttons above point to them with the form="" attribute) -->
        @foreach($classGroups as $group)
        @continue(!($manageIds === null || in_array((int) $group->department_id, $manageIds, true)))
        <form id="group-form-{{ $group->id }}" action="{{ route('class-groups.update', $group->id) }}" method="POST">
            @csrf
            @method('PUT')
        </form>
        <form id="toggle-form-{{ $group->id }}" action="{{ route('class-groups.toggle', $group->id) }}" method="POST">
            @csrf
        </form>
        @endforeach
    </div>

</div>
@endsection
