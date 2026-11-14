<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#173d35">
    <meta name="description" content="Sign in to the Balutakay Integrated Barangay Management System.">
    <title>@yield('title', 'Sign in') · BIBMS</title>
    @vite(['resources/sass/app.scss', 'resources/js/app.js'])
    <link rel="stylesheet" href="{{ asset('css/bibms-dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('css/bibms-auth.css') }}">
    <script src="{{ asset('js/bibms-login.js') }}" defer></script>
</head>
<body class="bibms-dashboard bibms-auth">
    <a class="dash-skip-link" href="#sign-in">Skip to sign in</a>
    <div class="auth-page">
        <div class="auth-shell">
            <aside class="auth-story" aria-label="Barangay Balutakay workspace">
                <a class="dash-brand auth-brand" href="{{ route('login') }}" aria-label="BIBMS sign in">
                    <span class="dash-brand-mark"><x-bibms-icon name="brand" /></span>
                    <span>
                        <span class="dash-brand-name">BIBMS<span class="dash-brand-dot">.</span></span>
                        <span class="dash-brand-place">Barangay Balutakay</span>
                    </span>
                </a>

                <div class="auth-story-copy">
                    <span class="auth-community-label"><span></span> Our barangay. Our community.</span>
                    <h2>Good service.<br>A stronger<br><span>community.</span></h2>
                    <p>A shared space for residents and the people serving Barangay Balutakay.</p>
                </div>

                <div class="auth-community-art" aria-hidden="true">
                    <div class="auth-art-orbit auth-art-orbit-one"></div>
                    <div class="auth-art-orbit auth-art-orbit-two"></div>
                    <svg class="auth-village" viewBox="0 0 420 210" fill="none" focusable="false">
                        <circle cx="324" cy="44" r="22" fill="#bacc8f" fill-opacity=".14"/>
                        <path d="M30 182h360" stroke="#9fb89f" stroke-opacity=".4"/>
                        <path d="m53 113 58-45 58 45" stroke="#b9cfb2" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M64 105v77h95v-77" fill="#436950" fill-opacity=".55" stroke="#b9cfb2" stroke-opacity=".55" stroke-width="1.5"/>
                        <path d="M99 182v-39h25v39" fill="#a7bf91" fill-opacity=".2" stroke="#b9cfb2" stroke-opacity=".5"/>
                        <path d="M79 124h12v12H79zM132 124h12v12h-12z" fill="#c7d8a9" fill-opacity=".55"/>
                        <path d="m144 80 67-52 67 52" stroke="#d0dfb9" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M157 70v112h109V70" fill="#547a59" fill-opacity=".55" stroke="#d0dfb9" stroke-opacity=".65" stroke-width="1.5"/>
                        <path d="M198 182v-48h27v48" fill="#c7d8a9" fill-opacity=".25" stroke="#d0dfb9" stroke-opacity=".7"/>
                        <path d="M176 93h16v18h-16zM231 93h16v18h-16z" fill="#d0dfb9" fill-opacity=".7"/>
                        <path d="m260 119 49-39 49 39" stroke="#b9cfb2" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M270 111v71h77v-71" fill="#436950" fill-opacity=".55" stroke="#b9cfb2" stroke-opacity=".55" stroke-width="1.5"/>
                        <path d="M299 182v-32h21v32" fill="#a7bf91" fill-opacity=".2" stroke="#b9cfb2" stroke-opacity=".5"/>
                        <path d="M282 127h11v12h-11zM324 127h11v12h-11z" fill="#c7d8a9" fill-opacity=".5"/>
                        <path d="M40 182v-33m0 17-10-10m10 2 10-11M375 182v-40m0 24-11-13m11 3 10-12" stroke="#b2c799" stroke-width="2" stroke-linecap="round"/>
                        <path d="M190 199h44" stroke="#bacc8f" stroke-opacity=".45" stroke-linecap="round"/>
                        <circle cx="52" cy="51" r="3" fill="#bdce9a" fill-opacity=".6"/>
                        <circle cx="370" cy="95" r="2" fill="#bdce9a" fill-opacity=".65"/>
                    </svg>
                </div>

                <div class="auth-story-footer">
                    <span class="auth-footer-leaf"><x-bibms-icon name="leaf" /></span>
                    <p>Rooted in community.<br><strong>Built for better public service.</strong></p>
                </div>
            </aside>

            <main class="auth-main" id="sign-in" tabindex="-1">
                @yield('content')
            </main>
        </div>
        <footer class="auth-page-footer">
            <span>Balutakay Integrated Barangay Management System</span>
            <span>Barangay Balutakay · {{ now('Asia/Manila')->format('Y') }}</span>
        </footer>
    </div>
    @stack('scripts')
</body>
</html>