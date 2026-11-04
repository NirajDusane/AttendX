<!DOCTYPE html>
<html lang="en" data-theme="light">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Login | Attendance Pro</title>

    <!-- Link to our separate CSS file using Laravel's asset() helper -->
    <link rel="stylesheet" href="{{ asset('assets/css/style.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/toast.css') }}">
</head>

<body>
    <div class="login-page-wrapper">
        <div class="login-container">

            <!-- Dark/Light Mode Toggle Button -->
            <button id="theme-toggle" class="theme-toggle-btn" title="Toggle Theme">
                <!-- Sun/Moon SVG Icon -->
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" width="24" height="24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.72 9.72 0 0 1 18 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 0 0 3 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 0 0 9.002-5.998Z" />
                </svg>
            </button>

            <div class="login-header">
                <h2>Welcome Back</h2>
                <p>Enter your credentials to access the system</p>
            </div>

            <!-- Form Setup (Action will be added later when we write PHP backend) -->
            <!-- We use the route name we defined in web.php -->
            <form action="{{ route('login.post') }}" method="POST">

                <!-- @csrf is MANDATORY in Laravel for security against hackers -->
                @csrf

                <!-- Email Input -->
                <div class="input-group">
                    <label for="email">Email Address</label>
                    <!-- SVG Icon here (keep your old SVG code) -->
                    <input type="email" id="email" name="email" class="input-field" placeholder="admin@college.com" value="{{ old('email') }}" required>
                </div>

                <!-- Password Input -->
                <div class="input-group">
                    <label for="password">Password</label>
                    <!-- SVG Icon here (keep your old SVG code) -->
                    <input type="password" id="password" name="password" class="input-field" placeholder="••••••••" required>
                </div>

                <button type="submit" class="login-btn">Login to Dashboard</button>
            </form>

        </div>
    </div>
    <!-- Link to our separate JS file -->
    <script src="{{ asset('assets/js/main.js') }}"></script>
</body>
<!-- Check if Laravel backend sent any errors -->
@if($errors->any())
<script>
    // Wait for page to load, then show the beautiful toast!
    document.addEventListener('DOMContentLoaded', () => {
        showToast('error', @json($errors->first()));
    });
</script>
@endif

<!-- Check for success messages (we will use this later) -->
@if(session('success'))
<script>
    document.addEventListener('DOMContentLoaded', () => {
        showToast('success', @json(session('success')));
    });
</script>
@endif

</html>