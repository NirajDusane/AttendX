<!-- We extend the Master Layout we just created -->
@extends('layouts.app')

@section('title', 'College Setup')

@section('content')
<div style="max-width: 600px; margin: 0 auto;">
    <div class="custom-card">
        <h2 style="margin-bottom: 20px;">Welcome, Super Admin! 🚀</h2>
        <p style="color: var(--text-secondary); margin-bottom: 30px;">
            Please enter your college details to complete the system initialization. This name will be displayed across the entire system.
        </p>

        <form action="{{ route('setup.save') }}" method="POST">
            @csrf

            <div class="form-group">
                <label for="college_name">Official College Name</label>
                <input type="text" id="college_name" name="college_name" class="form-control" placeholder="e.g. Modern College of Arts & Science" required>
            </div>

            <div class="form-group">
                <label for="address">College Address</label>
                <textarea id="address" name="address" class="form-control" rows="3" placeholder="Enter full address..." required></textarea>
            </div>

            <button type="submit" class="btn-primary" style="width: 100%;">Complete Setup & Go to Dashboard</button>
        </form>
    </div>
</div>
@endsection