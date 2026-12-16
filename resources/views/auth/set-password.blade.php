<!DOCTYPE html>
<html lang="en" data-theme="light">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="referrer" content="no-referrer">
    <meta name="robots" content="noindex, nofollow">
    <title>Set your password | AttendX</title>

    <link rel="stylesheet" href="{{ asset('assets/css/style.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/toast.css') }}">
</head>

<body>
    <div class="login-page-wrapper">
        <div class="login-container">

            @if($valid)
            <div class="login-header">
                <h2>Set your password</h2>
                <p>Choose a new password for {{ $email }}</p>
            </div>

            <form action="{{ route('set-password.store', ['token' => $token]) }}" method="POST" autocomplete="off">
                @csrf

                <div class="input-group">
                    <label for="password">New password</label>
                    <input type="password" id="password" name="password" class="input-field" autocomplete="new-password" required>
                </div>

                <div class="input-group">
                    <label for="password_confirmation">Repeat the new password</label>
                    <input type="password" id="password_confirmation" name="password_confirmation" class="input-field" autocomplete="new-password" required>
                </div>

                <p style="font-size: 0.85rem; color: var(--text-secondary); margin-bottom: 12px;">
                    At least 12 characters. Do not use common words such as "password", and do not use your email name.
                </p>

                <button type="submit" class="login-btn">Save password</button>
            </form>
            @else
            <div class="login-header">
                <h2>This link cannot be used</h2>
                <p>It may have expired or already been used. Ask your HOD or the Super Admin to send you a new one.</p>
            </div>
            <a href="{{ route('login') }}" class="login-btn" style="display: block; text-align: center; text-decoration: none;">Go to sign in</a>
            @endif

        </div>
    </div>
    <script src="{{ asset('assets/js/main.js') }}"></script>
    @if($errors->any())
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            showToast('error', @json($errors->first()));
        });
    </script>
    @endif
</body>

</html>
