@php
    $dashboardUser = auth()->user();
    $dashboardName = $dashboardUser->name;
    $dashboardInitial = mb_strtoupper(mb_substr($dashboardName, 0, 1));
    $dashboardRole = $dashboardUser->role;
    $dashboardRoleLabel = [
        'admin' => 'Administrator',
        'emergency' => 'Emergency staff',
        'health' => 'Health staff',
        'finance' => 'Finance staff',
        'pending' => 'Access pending',
        'resident' => 'Resident',
    ][$dashboardRole] ?? 'Staff member';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#173d35">
    <title>@yield('title', 'Overview') · BIBMS</title>
    @vite(['resources/sass/app.scss', 'resources/js/app.js'])
    <link rel="stylesheet" href="{{ asset('css/bibms-dashboard.css').'?v='.filemtime(public_path('css/bibms-dashboard.css')) }}">
    @can('access-notifications')
        <link rel="stylesheet" href="{{ asset('css/bibms-notifications.css') }}">
        <script src="{{ asset('js/bibms-notifications.js') }}" defer></script>
    @endcan
    <script src="{{ asset('js/bibms-dashboard.js') }}" defer></script>
    @can('access-messages')
        <script src="{{ asset('js/bibms-messages.js') }}" defer></script>
    @endcan
    <link rel="stylesheet" href="{{ asset('css/bibms-portal.css').'?v='.filemtime(public_path('css/bibms-portal.css')) }}">
    @if (request()->routeIs('puroks.*', 'households.*', 'residents.*'))
        <link rel="stylesheet" href="{{ asset('css/bibms-registry.css').'?v='.filemtime(public_path('css/bibms-registry.css')) }}">
    @endif
    @stack('styles')
</head>
<body class="bibms-dashboard">
    <a class="dash-skip-link" href="#main-content">Skip to content</a>
    <button class="dash-backdrop" type="button" data-sidebar-close
            aria-label="Close navigation" tabindex="-1" hidden></button>

    <aside class="dash-sidebar" id="dashboard-sidebar" aria-label="Main navigation">
        <div class="dash-brand-row">
            <a class="dash-brand" href="{{ route('home') }}" aria-label="BIBMS overview">
                <span class="dash-brand-mark"><x-bibms-icon name="brand" /></span>
                <span>
                    <span class="dash-brand-name">BIBMS<span class="dash-brand-dot">.</span></span>
                    <span class="dash-brand-place">Barangay Balutakay</span>
                </span>
            </a>
            <button class="dash-icon-button dash-sidebar-close" type="button"
                    data-sidebar-close aria-label="Close navigation">
                <x-bibms-icon name="close" />
            </button>
        </div>

        <div class="dash-workspace-label"><span></span> {{ $dashboardRole === 'resident' ? 'Resident portal' : 'Barangay workspace' }}</div>

        <nav class="dash-nav">
            <p class="dash-nav-caption">Workspace</p>
            <a class="dash-nav-item{{ request()->routeIs('home', 'portal.index', 'portal.projects.show') ? ' is-active' : '' }}"
               href="{{ route('home') }}"
               aria-current="{{ request()->routeIs('home', 'portal.index', 'portal.projects.show') ? 'page' : 'false' }}">
                <x-bibms-icon name="overview" /><span>Overview</span>
            </a>
            @can('access-messages')
                <a class="dash-nav-item{{ request()->routeIs('messages.*') ? ' is-active' : '' }}" href="{{ route('messages.index') }}" aria-current="{{ request()->routeIs('messages.*') ? 'page' : 'false' }}"><x-bibms-icon name="mail" /><span>Messages</span><span class="badge rounded-pill bg-light text-dark ms-auto" data-message-unread="{{ route('messages.unread') }}" hidden></span></a>
            @endcan
            @can('access-portal')
                @foreach (['portal.emergencies.index' => ['shield', 'My emergency reports', 'portal.emergencies.*'], 'portal.appointments.index' => ['heart', 'Health appointments', 'portal.appointments.*'], 'portal.evacuations.index' => ['household', 'Evacuation centers', 'portal.evacuations.*'], 'portal.maps' => ['pin', 'Maps', 'portal.maps'], 'portal.account' => ['settings', 'My account', 'portal.account']] as $route => [$icon, $label, $pattern])
                    <a class="dash-nav-item{{ request()->routeIs($pattern) ? ' is-active' : '' }}" href="{{ route($route) }}" aria-current="{{ request()->routeIs($pattern) ? 'page' : 'false' }}"><x-bibms-icon :name="$icon" /><span>{{ $label }}</span></a>
                @endforeach
            @endcan
            @can('view-announcements')
                <a class="dash-nav-item{{ request()->routeIs('announcements.*') ? ' is-active' : '' }}" href="{{ route('announcements.index') }}" aria-current="{{ request()->routeIs('announcements.*') ? 'page' : 'false' }}"><x-bibms-icon name="document" /><span>Announcements</span></a>
            @endcan
            @can('view-activities')
                <a class="dash-nav-item{{ request()->routeIs('activities.*') ? ' is-active' : '' }}" href="{{ route('activities.index') }}" aria-current="{{ request()->routeIs('activities.*') ? 'page' : 'false' }}"><x-bibms-icon name="calendar" /><span>Community activities</span></a>
            @endcan
            @can('view-households')
                <a class="dash-nav-item{{ request()->routeIs('puroks.*') ? ' is-active' : '' }}"
                   href="{{ route('puroks.index') }}"
                   aria-current="{{ request()->routeIs('puroks.*') ? 'page' : 'false' }}">
                    <x-bibms-icon name="pin" /><span>Puroks</span>
                </a>
                <a class="dash-nav-item{{ request()->routeIs('households.*') ? ' is-active' : '' }}"
                   href="{{ route('households.index') }}"
                   aria-current="{{ request()->routeIs('households.*') ? 'page' : 'false' }}">
                    <x-bibms-icon name="household" /><span>Households</span>
                </a>
            @endcan
            @can('view-residents')
                <a class="dash-nav-item{{ request()->routeIs('residents.*') ? ' is-active' : '' }}"
                   href="{{ route('residents.index') }}"
                   aria-current="{{ request()->routeIs('residents.*') ? 'page' : 'false' }}">
                    <x-bibms-icon name="people" /><span>Residents</span>
                </a>
            @endcan

            @canany(['access-emergency', 'access-health', 'access-finance'])
                <p class="dash-nav-caption dash-nav-caption-spaced">Barangay operations</p>
                @can('access-emergency')
                    <a class="dash-nav-item{{ request()->routeIs('evacuations.*') ? ' is-active' : '' }}" href="{{ route('evacuations.index') }}" aria-current="{{ request()->routeIs('evacuations.*') ? 'page' : 'false' }}">
                        <x-bibms-icon name="household" /><span>Evacuations</span>
                    </a>
                    <a class="dash-nav-item{{ request()->routeIs('emergency.*') ? ' is-active' : '' }}" href="{{ route('emergency.index') }}"
                       aria-current="{{ request()->routeIs('emergency.*') ? 'page' : 'false' }}">
                        <x-bibms-icon name="shield" /><span>Emergency</span>
                    </a>
                @endcan
                @can('access-health')
                    <a class="dash-nav-item{{ request()->routeIs('health.*', 'appointments.*') ? ' is-active' : '' }}" href="{{ route('health.index') }}"
                       aria-current="{{ request()->routeIs('health.*', 'appointments.*') ? 'page' : 'false' }}">
                        <x-bibms-icon name="heart" /><span>Health services</span>
                    </a>
                @endcan
                @can('access-finance')
                    <a class="dash-nav-item{{ request()->routeIs('finance.*', 'projects.*') ? ' is-active' : '' }}" href="{{ route('finance.index') }}"
                       aria-current="{{ request()->routeIs('finance.*', 'projects.*') ? 'page' : 'false' }}">
                        <x-bibms-icon name="wallet" /><span>Finance &amp; budget</span>
                    </a>
                @endcan
            @endcanany

            @can('access-imports')
                <a class="dash-nav-item{{ request()->routeIs('imports.*') ? ' is-active' : '' }}" href="{{ route('imports.index') }}" aria-current="{{ request()->routeIs('imports.*') ? 'page' : 'false' }}"><x-bibms-icon name="document" /><span>Quick data import</span></a>
            @endcan

            @can('view-reports')
                <a class="dash-nav-item{{ request()->routeIs('reports.*') ? ' is-active' : '' }}" href="{{ route('reports.index') }}"
                   aria-current="{{ request()->routeIs('reports.*') ? 'page' : 'false' }}">
                    <x-bibms-icon name="document" /><span>Reports</span>
                </a>
            @endcan

            @if ($dashboardRole === 'admin')
                <p class="dash-nav-caption dash-nav-caption-spaced">Administration</p>
                @can('manage-users')
                    <a class="dash-nav-item{{ request()->routeIs('users.*') ? ' is-active' : '' }}" href="{{ route('users.index') }}"
                       aria-current="{{ request()->routeIs('users.*') ? 'page' : 'false' }}">
                        <x-bibms-icon name="settings" /><span>User management</span>
                    </a>
                @endcan
            @endif
        </nav>

        <div class="dash-sidebar-bottom">
            <div class="dash-support-card">
                <span class="dash-support-icon"><x-bibms-icon name="leaf" /></span>
                <p>Good service.<br><strong>A stronger community.</strong></p>
                <button type="button" data-guide-open>
                    Workspace guide <x-bibms-icon name="arrow-up-right" />
                </button>
            </div>
            <div class="dash-sidebar-account">
                <span class="dash-avatar dash-avatar-sidebar">{{ $dashboardInitial }}</span>
                <span class="dash-account-copy">
                    <strong>{{ $dashboardName }}</strong>
                    <span>{{ $dashboardRoleLabel }}</span>
                </span>
            </div>
            <form action="{{ route('logout') }}" method="POST" class="dash-logout-form">
                @csrf
                <button type="submit" class="dash-logout-button">
                    <x-bibms-icon name="logout" /><span>Logout</span>
                    <x-bibms-icon name="arrow-right" class="dash-logout-arrow" />
                </button>
            </form>
        </div>
    </aside>

    <div class="dash-shell" id="dashboard-shell">
        <header class="dash-topbar">
            <div class="dash-topbar-left">
                <button class="dash-icon-button dash-menu-toggle" type="button"
                        data-sidebar-open aria-label="Open navigation"
                        aria-controls="dashboard-sidebar" aria-expanded="false">
                    <x-bibms-icon name="menu" />
                </button>
                <span class="dash-breadcrumb">
                    <x-bibms-icon name="overview" />
                    <span>Workspace</span>
                    <span class="dash-breadcrumb-separator">/</span>
                    <strong>@yield('breadcrumb', 'Overview')</strong>
                </span>
            </div>
            <div class="dash-topbar-right">
                @can('access-notifications')
                    @include('notifications._bell')
                @endcan
                <span class="dash-date">
                    <x-bibms-icon name="calendar" />
                    <span data-manila-date>{{ now('Asia/Manila')->format('D, M j, Y') }}</span>
                </span>
                <span class="dash-topbar-divider"></span>
                <details class="dash-user-menu">
                    <summary aria-label="Account menu">
                        <span class="dash-avatar">{{ $dashboardInitial }}</span>
                        <span class="dash-topbar-account">
                            <strong>{{ $dashboardName }}</strong>
                            <span>{{ $dashboardRoleLabel }}</span>
                        </span>
                        <x-bibms-icon name="chevron-down" class="dash-user-chevron" />
                    </summary>
                    <div class="dash-account-popover">
                        <span class="dash-popover-caption">Signed in as</span>
                        <strong>{{ $dashboardName }}</strong>
                        <span class="dash-popover-role">{{ $dashboardRoleLabel }}</span>
                        <form action="{{ route('logout') }}" method="POST" class="dash-logout-form">
                            @csrf
                            <button type="submit">
                                <x-bibms-icon name="logout" /> Logout
                            </button>
                        </form>
                    </div>
                </details>
            </div>
        </header>

        <main class="dash-content" id="main-content" tabindex="-1">
            @yield('content')
        </main>

        <footer class="dash-footer">
            <span><strong>BIBMS</strong> · Serving Balutakay, together.</span>
            <span>Barangay Balutakay <span class="dash-footer-dot">·</span> {{ now('Asia/Manila')->format('Y') }}</span>
        </footer>
    </div>

    <dialog class="dash-guide-dialog" id="workspace-guide" aria-labelledby="guide-title">
        <form method="dialog">
            <button class="dash-icon-button dash-guide-close" aria-label="Close guide">
                <x-bibms-icon name="close" />
            </button>
        </form>
        <span class="dash-guide-mark"><x-bibms-icon name="brand" /></span>
        <p class="dash-eyebrow">A more connected barangay</p>
        <h2 id="guide-title">Your workspace, at a glance.</h2>
        @can('access-portal')
            <p>Use your resident portal to submit emergency reports, request health appointments, and view published barangay projects. Replies and status updates are available on your request pages.</p>
        @else
        <p>Start in Puroks to see households and residents by area.</p>
        <ul>
            <li>Open a purok or use <strong>Households</strong> for the entire barangay.</li>
            <li>Administrators can add a purok, then register each house using its unique survey number.</li>
            <li>Use <strong>Residents</strong> to find profiles and household members. Administrators can register residents and update their details.</li>
            @can('access-imports')
                <li>Use <strong>Quick data import</strong> to download a template, upload a spreadsheet, and review records before registration.</li>
            @endcan

            @can('view-reports')
                <li>Use <strong>Reports</strong> to filter records by date, print summaries, and download CSV files for your permitted modules.</li>
            @endcan
            <li>Ask your barangay administrator about changes to your access.</li>
        </ul>
        @endcan
        <form method="dialog"><button class="dash-button dash-button-primary">Got it</button></form>
    </dialog>
    <div class="dash-toast" id="dashboard-toast" role="status" aria-live="polite" hidden></div>
    @stack('scripts')
</body>
</html>
