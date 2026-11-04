@extends('layouts.app')
@section('title', 'Admin Dashboard')

@section('content')
<div class="custom-card">
    <div style="display: flex; justify-content: space-between; align-items: center;">
        <div>
            <h2 style="color: var(--primary-color);">Welcome, {{ Auth::user()->first_name }}! 👋</h2>
            <p style="color: var(--text-secondary);">HOD of <strong>{{ $deptName ?? 'N/A' }}</strong></p>
        </div>

        <!-- 🔥 100% DYNAMIC SESSION DISPLAY -->
        <div style="background: var(--input-bg); padding: 10px 20px; border-radius: 8px; border: 1px solid var(--primary-color);">
            <span style="font-weight: bold; color: var(--primary-color);">
                Academic Session: {{ $currentSession->name ?? 'Not Set' }}
            </span>
        </div>
    </div>

    <!-- Stats Row (Remains the same, already dynamic) -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-top: 30px;">
        <div class="custom-card" style="background: #0ea5e915; border-left: 5px solid #0ea5e9; text-align: center;">
            <h4 style="color: var(--text-secondary); font-size: 0.9rem;">My Teachers</h4>
            <h2 style="font-size: 2rem; margin-top: 10px;">{{ $teacherCount }}</h2>
        </div>
        <div class="custom-card" style="background: #10b98115; border-left: 5px solid #10b981; text-align: center;">
            <h4 style="color: var(--text-secondary); font-size: 0.9rem;">My Students</h4>
            <h2 style="font-size: 2rem; margin-top: 10px;">{{ $studentCount }}</h2>
        </div>
        <div class="custom-card" style="background: #f59e0b15; border-left: 5px solid #f59e0b; text-align: center;">
            <h4 style="color: var(--text-secondary); font-size: 0.9rem;">Total Subjects</h4>
            <h2 style="font-size: 2rem; margin-top: 10px;">0</h2>
        </div>
    </div>
</div>
<div class="custom-card" style="margin-top: 20px;">
    <h3>Recent Activities in {{ $deptName }}</h3>
    <p style="color: var(--text-secondary); margin-top: 10px;">No recent activity to show.</p>
</div>
@endsection