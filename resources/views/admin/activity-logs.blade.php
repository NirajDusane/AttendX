@extends('layouts.app')
@section('title', 'Activity Logs')

@section('content')
<div class="custom-card">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
        <h2>System Activity Logs</h2>
        <p style="color: var(--text-secondary); font-size: 0.85rem;">Tracking every move for security</p>
    </div>

    <div style="overflow-x: auto;">
        <table style="width: 100%; border-collapse: collapse;">
            <thead>
                <tr style="text-align: left; border-bottom: 2px solid var(--input-border); color: var(--text-secondary); font-size: 0.9rem;">
                    <th style="padding: 12px;">User</th>
                    <th>Action</th>
                    <th>IP Address</th>
                    <th>Date & Time</th>
                </tr>
            </thead>
            <tbody>
                @foreach($logs as $log)
                <tr style="border-bottom: 1px solid var(--input-border); font-size: 0.9rem;">
                    <td style="padding: 15px;">
                        <div style="display: flex; flex-direction: column;">
                            <span style="font-weight: bold; color: var(--text-primary);">
                                {{ $log->first_name ? $log->first_name . ' ' . $log->last_name : 'System' }}
                            </span>
                            <span style="font-size: 0.75rem; color: var(--primary-color);">{{ strtoupper($log->role ?? 'AUTO') }}</span>
                        </div>
                    </td>
                    <td style="color: var(--text-primary);">
                        <code style="background: var(--input-bg); padding: 4px 8px; border-radius: 4px;">{{ $log->action }}</code>
                    </td>
                    <td>
                        <span style="color: var(--text-secondary); font-family: monospace;">{{ $log->ip_address }}</span>
                    </td>
                    <td style="color: var(--text-secondary);">
                        {{ \Carbon\Carbon::parse($log->created_at)->format('d M Y, h:i A') }}
                        <br>
                        <small style="font-size: 0.7rem;">({{ \Carbon\Carbon::parse($log->created_at)->diffForHumans() }})</small>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <!-- Pagination Links -->
    <div style="margin-top: 20px;">
        {{ $logs->links() }}
    </div>
</div>
@endsection