<!DOCTYPE html>
<html lang="en" data-theme="light">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'AttendX')</title>

    <!-- Unified CSS -->
    <link rel="stylesheet" href="{{ asset('assets/css/toast.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/style.css') }}">
</head>

<body>

    <!-- SIDEBAR -->
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-logo">
            <!-- Show "SA" when collapsed, "SUPER ADMIN" when open -->
            <span class="sidebar-text" style="margin-left: 10px;">{{ strtoupper(Auth::user()->role) }}</span>
        </div>

        <!-- 🏠 Dashboard (Common for All) -->
        @if(\App\Support\SidebarMenu::showDashboard(Auth::user()))
        <a href="{{ route(\App\Support\SidebarMenu::homeRoute(Auth::user())) }}"
            class="nav-item {{ request()->routeIs('dashboard') || request()->routeIs('admin.dashboard') || request()->routeIs('teacher.dashboard') ? 'active' : '' }}">
            <svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12l8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25" />
            </svg>
            <span class="sidebar-text">Dashboard</span>
        </a>
        @endif

        <!-- Teacher: own class groups (read-only) -->
        @if(Auth::user()->role === 'teacher')
        <a href="{{ route('my-class-groups') }}" class="nav-item {{ request()->routeIs('my-class-groups') ? 'active' : '' }}">
            <svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 0 0 3.741-.479 3 3 0 0 0-4.682-2.72m.94 3.198.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0 1 12 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 0 1 6 18.719m12 0a5.971 5.971 0 0 0-.941-3.197m0 0A5.995 5.995 0 0 0 12 12.75a5.995 5.995 0 0 0-5.058 2.772m0 0a3 3 0 0 0-4.681 2.72 8.986 8.986 0 0 0 3.74.477m.94-3.197a5.971 5.971 0 0 0-.94 3.197M15 6.75a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm6 3a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Zm-13.5 0a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Z" />
            </svg>
            <span class="sidebar-text">My Class Groups</span>
        </a>
        @endif

        <!-- Student: own class (read-only) -->
        @if(Auth::user()->role === 'student')
        <a href="{{ route('my-class') }}" class="nav-item {{ request()->routeIs('my-class') ? 'active' : '' }}">
            <svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 0 0 3.741-.479 3 3 0 0 0-4.682-2.72m.94 3.198.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0 1 12 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 0 1 6 18.719m12 0a5.971 5.971 0 0 0-.941-3.197m0 0A5.995 5.995 0 0 0 12 12.75a5.995 5.995 0 0 0-5.058 2.772m0 0a3 3 0 0 0-4.681 2.72 8.986 8.986 0 0 0 3.74.477m.94-3.197a5.971 5.971 0 0 0-.94 3.197M15 6.75a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm6 3a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Zm-13.5 0a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Z" />
            </svg>
            <span class="sidebar-text">My Class</span>
        </a>
        @endif
        <!-- ⭐ SUPER ADMIN ONLY LINKS -->
        @if(Auth::user()->role === 'super_admin')

        <!-- Manage Admins (HODs) -->
        <a href="{{ route('admin.manage') }}" class="nav-item {{ request()->routeIs('admin.manage') ? 'active' : '' }}">
            <svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-2.123-7.674 4.125 4.125 0 0 0-2.123 7.674 9.337 9.337 0 0 0-4.121-.952 9.38 9.38 0 0 0-2.625.372M6.75 6.75a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0ZM10.5 9a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0ZM13.5 7.5a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Z" />
            </svg>
            <span class="sidebar-text">Manage Admins</span>
        </a>

        <!-- Email Templates -->
        <a href="{{ route('templates.index') }}" class="nav-item {{ request()->routeIs('templates.*') ? 'active' : '' }}">
            <svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75" />
            </svg>
            <span class="sidebar-text">Email Templates</span>
        </a>

        <!-- Departments -->
        <a href="{{ route('departments.index') }}" class="nav-item {{ request()->routeIs('departments.*') ? 'active' : '' }}">
            <svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 21h19.5m-18-18v18m10.5-18v18m6-13.5V21M6.75 6.75h.75m-.75 3h.75m-.75 3h.75m3-6h.75m-.75 3h.75m-.75 3h.75M6.75 21v-3.375c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21M3 3h12m-.75 4.5H21m-3.75 3.75h.008v.008h-.008v-.008Zm0 3h.008v.008h-.008v-.008Zm0 3h.008v.008h-.008v-.008Z" />
            </svg>
            <span class="sidebar-text">Departments</span>
        </a>

        <!-- Academic Sessions -->
        <a href="{{ route('academic-sessions.index') }}" class="nav-item {{ request()->routeIs('academic-sessions.*') ? 'active' : '' }}">
            <svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5" />
            </svg>
            <span class="sidebar-text">Academic Sessions</span>
        </a>

        @endif

        <!-- ⭐ ADMIN (HOD) ONLY LINKS -->
        @if(\App\Support\SidebarMenu::showManageTeachers(Auth::user()))

        <!-- Manage Teachers (HOD, or a Vice HOD whose role in effect has manage_teachers) -->
        <a href="{{ route('teacher.manage') }}" class="nav-item {{ request()->routeIs('teacher.*') ? 'active' : '' }}">
            <svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4.26 10.147a60.436 60.436 0 00-.491 6.347A48.627 48.627 0 0112 20.904a48.627 48.627 0 018.232-4.41 60.46 60.46 0 00-.491-6.347m-15.482 0a50.57 50.57 0 00-2.658-.813A59.905 59.905 0 0112 3.493a59.902 59.902 0 0110.399 5.84c-.896.248-1.783.52-2.658.814m-15.482 0A50.697 50.697 0 0112 13.489a50.702 50.702 0 017.74-3.342M6.75 15a.75.75 0 100-1.5.75.75 0 000 1.5zm0 0v-3.675A55.378 55.378 0 0112 8.443m-7.007 11.55A5.981 5.981 0 006.75 15.75v-1.5" />
            </svg>
            <span class="sidebar-text">Manage Teachers</span>
        </a>

        @endif

        @if(Auth::user()->role === 'admin')
        <!-- Manage Students (Upcoming) -->
        <a href="#" class="nav-item">
            <svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" />
            </svg>
            <span class="sidebar-text">Manage Students</span>
        </a>

        @endif

        <!-- Class Groups (Super Admin, HOD, or a Vice HOD whose role in effect allows it) -->
        @if(\App\Support\SidebarMenu::showClassGroups(Auth::user()))
        <a href="{{ route('class-groups.index') }}" class="nav-item {{ request()->routeIs('class-groups.*') ? 'active' : '' }}">
            <svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 0 0 3.741-.479 3 3 0 0 0-4.682-2.72m.94 3.198.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0 1 12 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 0 1 6 18.719m12 0a5.971 5.971 0 0 0-.941-3.197m0 0A5.995 5.995 0 0 0 12 12.75a5.995 5.995 0 0 0-5.058 2.772m0 0a3 3 0 0 0-4.681 2.72 8.986 8.986 0 0 0 3.74.477m.94-3.197a5.971 5.971 0 0 0-.94 3.197M15 6.75a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm6 3a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Zm-13.5 0a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Z" />
            </svg>
            <span class="sidebar-text">Class Groups</span>
        </a>

        @endif

        @if(\App\Support\SidebarMenu::isAdminSide(Auth::user()))
        <!-- Vice HODs (Super Admin and HOD give and end Vice HOD rights) -->
        <a href="{{ route('vice-hods.index') }}" class="nav-item {{ request()->routeIs('vice-hods.*') ? 'active' : '' }}">
            <svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285Z" />
            </svg>
            <span class="sidebar-text">Vice HODs</span>
        </a>
        @endif

        <!-- 🕒 Activity Logs (Super Admin and HOD only) -->
        @if(\App\Support\SidebarMenu::isAdminSide(Auth::user()))
        <a href="{{ route('admin.logs') }}" class="nav-item {{ request()->routeIs('admin.logs') ? 'active' : '' }}">
            <svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
            </svg>
            <span class="sidebar-text">Activity Logs</span>
        </a>
        @endif
        <div class="sidebar-footer">
            <span class="sidebar-text">Crafted by Nirnayakk</span>
        </div>
    </aside>

    <!-- MAIN WRAPPER -->
    <div class="main-wrapper" id="main-wrapper">

        <!-- HEADER -->
        <header class="top-header">
            <div style="display: flex; align-items: center;">
                <!-- Hamburger Menu Button -->
                <button id="sidebar-toggle" class="hamburger-btn">
                    <svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" width="28" height="28">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
                    </svg>
                </button>

                <div class="header-college-name">
                    @php $college = \Illuminate\Support\Facades\DB::table('college_settings')->first(); @endphp
                    {{ $college->college_name ?? 'System Setup Pending...' }}
                </div>
            </div>

            <div style="display: flex; gap: 15px; align-items: center;">
                <button id="theme-toggle" class="theme-toggle-btn">
                    <svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" width="24" height="24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.72 9.72 0 0 1 18 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 0 0 3 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 0 0 9.002-5.998Z" />
                    </svg>
                </button>

                <form action="{{ route('logout') }}" method="POST">
                    @csrf
                    <button type="submit" style="background:none; border:none; color: var(--text-primary); cursor:pointer; font-weight:bold;">Logout</button>
                </form>
            </div>
        </header>

        <!-- CONTENT AREA -->
        <main class="content-area">
            @yield('content')
        </main>

    </div>

    <!-- Unified JS -->
    <script src="{{ asset('assets/js/main.js') }}"></script>

    @if(session('success')) <script>
        document.addEventListener('DOMContentLoaded', () => {
            showToast('success', @json(session('success')));
        });
    </script> @endif
    @if(session('warning')) <script>
        document.addEventListener('DOMContentLoaded', () => {
            showToast('warning', @json(session('warning')));
        });
    </script> @endif
    @if(session('error')) <script>
        document.addEventListener('DOMContentLoaded', () => {
            showToast('error', @json(session('error')));
        });
    </script> @endif
    @if($errors->any()) <script>
        document.addEventListener('DOMContentLoaded', () => {
            showToast('error', @json($errors->first()));
        });
    </script> @endif

</body>

</html>