@extends('layouts.app')
@section('title', 'Manage Admins')

@section('content')
<div style="display: flex; gap: 20px; flex-wrap: wrap;">

    <!-- Left Side: Manual Add Form -->
    <div class="custom-card" style="flex: 1; min-width: 350px;">
        <h3>Add New Admin (HOD)</h3>
        <form action="{{ route('admin.store') }}" method="POST" style="margin-top: 15px;">
            @csrf
            <div class="form-group">
                <input type="text" name="first_name" class="form-control" placeholder="First Name" required>
            </div>
            <div class="form-group">
                <input type="text" name="middle_name" class="form-control" placeholder="Middle Name">
            </div>
            <div class="form-group">
                <input type="text" name="last_name" class="form-control" placeholder="Last Name" required>
            </div>
            <div class="form-group">
                <input type="email" name="email" class="form-control" placeholder="Email Address" required>
            </div>
            <div class="form-group">
                <input type="text" name="mobile" class="form-control" placeholder="Mobile Number">
            </div>
            <div class="form-group">
                <label>Assign Department</label>
                <select name="department_id" class="form-control" required>
                    <option value="">Select Department</option>
                    @foreach($departments as $dept)
                    <option value="{{ $dept->id }}">{{ $dept->name }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn-primary" style="width:100%;">Add Admin & Send Mail</button>
        </form>

        <hr style="margin: 20px 0; border: 0; border-top: 1px solid var(--input-border);">

        <!-- Bulk CSV Upload Area -->
        <!-- Bulk Upload (CSV) Section -->
        <div style="margin-top: 30px; border-top: 1px solid var(--input-border); padding-top: 20px;">
            <h3>Bulk Upload (CSV / Excel)</h3>
            <p style="font-size: 0.8rem; color: var(--text-secondary); margin-bottom: 10px;">
                * File must have columns: First Name, Middle Name, Last Name, Mobile, Email, <strong>Department Name</strong>
            </p>

            <form action="{{ route('admin.upload') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <!-- Removed Department Dropdown from here! -->
                <input type="file" name="csv_file" accept=".csv,.xlsx,.xls" class="form-control" style="margin-bottom: 15px;" required>

                <button type="submit" class="btn-primary" style="background: #64748b; width: 100%;">Upload & Auto-Process CSV</button>
            </form>
        </div>
    </div>

    <!-- Right Side: Admins List -->
    <div class="custom-card" style="flex: 2; min-width: 500px;">
        <h3>Existing Admins</h3>
        <table style="width: 100%; border-collapse: collapse; margin-top: 15px;">
            <thead>
                <tr style="text-align: left; border-bottom: 2px solid var(--input-border);">
                    <th style="padding: 10px;">Name</th>
                    <th>Email</th>
                    <th>Dept</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach($admins as $admin)
                <tr style="border-bottom: 1px solid var(--input-border);">
                    <td style="padding: 10px;">{{ $admin->first_name }} {{ $admin->last_name }}</td>
                    <td>{{ $admin->email }}</td>
                    <td>{{ $admin->department_name ?? 'N/A' }}</td>
                    <td style="white-space: nowrap;">
                        <form action="{{ route('admin.reset', $admin->id) }}" method="POST" style="display: inline;" onsubmit="return confirm('Send a new password to this admin?')">
                            @csrf
                            <button type="submit" title="Reset Password" style="background: none; border: none; cursor: pointer; color: var(--primary-color); margin-right: 10px;">🔄</button>
                        </form>
                        <form action="{{ route('admin.delete', $admin->id) }}" method="POST" style="display: inline;" onsubmit="return confirm('Are you sure?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" title="Delete" style="background: none; border: none; cursor: pointer; color: #ef4444;">🗑️</button>
                        </form>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>

</div>
@endsection