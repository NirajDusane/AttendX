@extends('layouts.app')
@section('title', 'Academic Sessions')

@section('content')
<div style="display: flex; gap: 20px; flex-wrap: wrap; align-items: flex-start;">

    <!-- Left Side: Add Academic Session -->
    <div class="custom-card" style="flex: 1; min-width: 300px;">
        <h3>Add Academic Session</h3>
        <form action="{{ route('academic-sessions.store') }}" method="POST" style="margin-top: 15px;">
            @csrf
            <div class="form-group">
                <label>Name</label>
                <input type="text" name="name" class="form-control" maxlength="50" placeholder="e.g. 2025-2026" value="{{ old('name') }}" required>
            </div>
            <div class="form-group">
                <label>Start date</label>
                <input type="date" name="start_date" class="form-control" value="{{ old('start_date') }}" required>
            </div>
            <div class="form-group">
                <label>End date</label>
                <input type="date" name="end_date" class="form-control" value="{{ old('end_date') }}" required>
            </div>
            <div class="form-group">
                <input type="hidden" name="make_current" value="0">
                <label style="display: flex; gap: 8px; align-items: center;">
                    <input type="checkbox" name="make_current" value="1" @checked(old('make_current'))> Make this the current session
                </label>
            </div>
            <button type="submit" class="btn-primary" style="width:100%;">Add Session</button>
        </form>
    </div>

    <!-- Right Side: Session List -->
    <div class="custom-card" style="flex: 3; min-width: 600px;">
        <h3>Academic Sessions</h3>
        <table style="width: 100%; border-collapse: collapse; margin-top: 15px;">
            <thead>
                <tr style="text-align: left; border-bottom: 2px solid var(--input-border);">
                    <th style="padding: 10px;">Name</th>
                    <th>Start date</th>
                    <th>End date</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($sessions as $session)
                <tr style="border-bottom: 1px solid var(--input-border);">
                    <td style="padding: 10px;">
                        <input form="session-form-{{ $session->id }}" type="text" name="name" class="form-control" maxlength="50" value="{{ $session->name }}" required>
                    </td>
                    <td>
                        <input form="session-form-{{ $session->id }}" type="date" name="start_date" class="form-control" value="{{ $session->start_date?->format('Y-m-d') }}" required>
                    </td>
                    <td>
                        <input form="session-form-{{ $session->id }}" type="date" name="end_date" class="form-control" value="{{ $session->end_date?->format('Y-m-d') }}" required>
                    </td>
                    <td>
                        @if($session->is_current)
                            <strong>Current</strong>
                        @else
                            <button form="session-current-{{ $session->id }}" type="submit" class="btn-primary" style="padding: 6px 14px; background: #64748b;">Set current</button>
                        @endif
                    </td>
                    <td>
                        <button form="session-form-{{ $session->id }}" type="submit" class="btn-primary" style="padding: 6px 14px;">Save</button>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="5" style="padding: 15px; color: var(--text-secondary);">No academic sessions yet. Add the first one on the left.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
        <p style="margin-top: 12px; font-size: 0.85rem; color: var(--text-secondary);">
            Only one session is current at a time. Sessions cannot overlap. Changing the current session does not change any past records.
        </p>

        <!-- Hidden forms (inputs and buttons above point to them with the form="" attribute) -->
        @foreach($sessions as $session)
        <form id="session-form-{{ $session->id }}" action="{{ route('academic-sessions.update', $session->id) }}" method="POST">
            @csrf
            @method('PUT')
        </form>
        <form id="session-current-{{ $session->id }}" action="{{ route('academic-sessions.current', $session->id) }}" method="POST">
            @csrf
        </form>
        @endforeach
    </div>

</div>
@endsection
